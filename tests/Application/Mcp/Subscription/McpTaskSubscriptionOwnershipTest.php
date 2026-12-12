<?php

declare(strict_types=1);

namespace Fight\Test\Common\Application\Mcp\Subscription;

use Closure;
use Fight\Common\Application\Mcp\McpDiagnostics;
use Fight\Common\Application\Mcp\Protocol\McpRequestDecoder;
use Fight\Common\Application\Mcp\Subscription\McpSubscriptionAdmission;
use Fight\Common\Application\Mcp\Subscription\McpSubscriptionExecution;
use Fight\Common\Application\Mcp\Subscription\McpSubscriptionFilter;
use Fight\Common\Application\Mcp\Subscription\McpSubscriptionStore;
use Fight\Common\Application\Mcp\Subscription\McpTaskDisclosureGuard;
use Fight\Common\Application\Mcp\Task\McpTasks;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Mcp\Notice\Notice;
use Fight\Common\Domain\Mcp\Notice\NoticeSelection;
use Fight\Common\Domain\Mcp\Task\Query\GetTask;
use Fight\Common\Domain\Value\Basic\StrictJson;
use Fight\Test\Common\TestCase\Mcp\Task\TaskFixture;
use Fight\Test\Common\TestCase\Mcp\Task\TaskLiveFixture;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use RuntimeException;

#[CoversClass(McpSubscriptionExecution::class)]
final class McpTaskSubscriptionOwnershipTest extends UnitTestCase
{
    #[DataProvider('ownershipLosses')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_that_ownership_loss_during_task_sourcing_stops_delivery(bool $remove): void
    {
        // Neither the stream deadline nor the tracking lease may mask an ownership failure.
        require dirname(__DIR__, 3).'/Fixture/Mcp/subscription-execution-clock.php';

        $frames = [];
        $expectedFrames = [['notifications/subscriptions/acknowledged', null, true]];
        if ($remove) {
            $expectedFrames[] = ['notifications/tasks', 'working', true];
        }
        $registration = 'absent';
        $lostOwnership = new RuntimeException('Subscription ownership lost.');
        $store = $this->mock(McpSubscriptionStore::class);
        $store->shouldReceive('open')->once()->andReturnUsing(static function () use (&$registration): void {
            $registration = 'open';
        });
        $store->shouldReceive('heartbeat')->andReturnUsing(static function () use (&$registration, $lostOwnership): void {
            if ($registration !== 'open') {
                throw $lostOwnership;
            }
        });
        $store->shouldReceive('close')->once();

        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('fetch')->with(GetTask::class)->andReturnUsing(static function () use (&$frames, $expectedFrames, &$registration, $remove): StrictJson {
            $targetReached = count($frames) >= count($expectedFrames);
            if ($targetReached && $registration === 'open') {
                $registration = 'closed';
                if ($remove) {
                    $registration = 'removed';
                }
            }

            $failed = $remove && $targetReached;
            $state = $failed ? ['status' => 'failed', 'error' => (object) ['code' => -32603, 'message' => 'Internal error']] : ['status' => 'working'];

            return StrictJson::fromObject([
                'id' => TaskFixture::ID,
                'state' => (object) $state,
                'created_at' => 100000,
                'updated_at' => $failed ? 101000 : 100000,
                'revision' => (object) ['scope' => 'task-view', 'value' => $failed ? 2 : 1]
            ]);
        });
        $commandBus = $this->mock(CommandBus::class);
        $commandBus->shouldNotReceive('execute');
        $admission = new class implements McpSubscriptionAdmission, McpTaskDisclosureGuard {
            public bool $guarded = false;

            public function subscriber(): string
            {
                return 'task-subscriber';
            }

            public function allows(string $subscriber, string $filter, ?string $uri, ?Notice $notice): bool
            {
                return true;
            }

            public function run(string $subscriber, array $states, Closure $disclose): void
            {
                $this->guarded = true;
                try {
                    $disclose();
                } finally {
                    $this->guarded = false;
                }
            }
        };
        $diagnostics = $this->mock(McpDiagnostics::class);
        $diagnostics->shouldReceive('record')->once()->with($lostOwnership);
        $request = (new McpRequestDecoder())->decode((string) TaskLiveFixture::request()->getBody());
        $execution = new McpSubscriptionExecution(
            $request->id(),
            McpSubscriptionFilter::fromRequest($request),
            ['taskIds'],
            $queryBus,
            $store,
            $admission,
            NoticeSelection::create(['scope']),
            lifetimeSeconds: 1,
            waitMicroseconds: 0,
            maxFrameBytes: 65536,
            taskCapability: new McpTasks($queryBus, $commandBus, 'scope', 'caller'),
            taskDisclosureGuard: $admission
        );

        $execution->run(static function (string $frame) use (&$frames, $admission): void {
            if ($frame !== ": keepalive\n\n") {
                $message = json_decode(substr($frame, strlen('data: ')), true, flags: JSON_THROW_ON_ERROR);
                $frames[] = [$message['method'] ?? null, $message['params']['status'] ?? null, $admission->guarded];
            }
        }, $diagnostics);

        self::assertSame($remove ? 'removed' : 'closed', $registration);
        self::assertSame($expectedFrames, $frames);
        self::assertFalse($admission->guarded);
    }

    public static function ownershipLosses(): iterable
    {
        yield 'closed before baseline' => [false];
        yield 'closed and removed before update' => [true];
    }
}
