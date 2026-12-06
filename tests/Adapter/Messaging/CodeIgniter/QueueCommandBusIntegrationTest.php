<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\CodeIgniter;

use CodeIgniter\Config\Services;
use CodeIgniter\Entity\Exceptions\CastException;
use CodeIgniter\Queue\Exceptions\QueueException;
use CodeIgniter\Queue\Interfaces\QueueInterface;
use CodeIgniter\Queue\QueuePushResult;
use DateTimeImmutable;
use Fight\Common\Adapter\Messaging\CodeIgniter\CommandMessageJob;
use Fight\Common\Adapter\Messaging\CodeIgniter\QueueCommandBus;
use Fight\Common\Adapter\Messaging\Handler\CommandMessageHandler;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use Fight\Test\Common\TestCase\UnitTestCase;
use InvalidArgumentException;
use JsonSerializable;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Throwable;

#[CoversNothing]
final class QueueCommandBusIntegrationTest extends UnitTestCase
{
    public function test_that_command_producer_and_job_failures_remain_visible(): void
    {
        $queue = $this->mock(QueueInterface::class);
        $queue->shouldReceive('push')->once()->andReturn(QueuePushResult::success(73));
        (new QueueCommandBus($queue, 'commands', 'fight-command'))->execute(
            new QueueCommandBusIntegrationCommand('command-73', 3)
        );

        $failedQueue = $this->mock(QueueInterface::class);
        $failedQueue->shouldReceive('push')->once()->andReturn(QueuePushResult::failure());

        try {
            (new QueueCommandBus($failedQueue, 'commands', 'fight-command'))->execute(
                new QueueCommandBusIntegrationCommand('command-73', 3)
            );
            self::fail('Expected the Queue push failure to escape.');
        } catch (RuntimeException $failure) {
            self::assertSame(
                'CodeIgniter Queue could not submit command message: unknown queue failure',
                $failure->getMessage()
            );
        }

        try {
            (new CommandMessageJob(['kind' => 'command', 'message' => 'invalid']))->process();
            self::fail('Expected a non-array command message to be rejected.');
        } catch (InvalidArgumentException $failure) {
            self::assertSame('Queued payload message must be an array.', $failure->getMessage());
        }

        Services::override(CommandMessageJob::HANDLER_SERVICE, new \stdClass());

        try {
            (new CommandMessageJob(['kind' => 'command', 'message' => []]))->process();
            self::fail('Expected an invalid command handler service to be rejected.');
        } catch (RuntimeException $failure) {
            self::assertSame(
                'CodeIgniter service "fightCommandMessageHandler" must resolve to '.CommandMessageHandler::class.'.',
                $failure->getMessage()
            );
        } finally {
            Services::reset(false);
        }
    }

    /** @param class-string<Throwable> $expectedException */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith(['fight-command', CastException::class], 'registered alias')]
    #[TestWith(['not-registered', QueueException::class], 'unregistered alias')]
    public function test_that_database_queue_keeps_native_rejection_for_an_unencodable_command(string $jobAlias, string $expectedException): void
    {
        $fixture = DatabaseQueueFixture::boot(['fight-command' => CommandMessageJob::class]);
        $message = CommandMessage::create(new QueueCommandBusIntegrationCommand('command-73', 3))
            ->withMeta(Meta::create(['amount' => INF]));

        $this->expectException($expectedException);
        try {
            (new QueueCommandBus($fixture->queue, 'commands', $jobAlias))->dispatch($message);
        } finally {
            try {
                self::assertSame(0, $fixture->countQueuedJobs());
            } finally {
                $fixture->close();
            }
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith(['fight-command', 1], 'registered alias')]
    #[TestWith(['not-registered', 0], 'unregistered alias')]
    public function test_that_database_queue_routes_before_serializing_a_command(string $jobAlias, int $expectedCalls): void
    {
        $fixture = DatabaseQueueFixture::boot(['fight-command' => CommandMessageJob::class]);
        $failure = new LogicException('payload serializer failed');
        $value = new class ($failure) implements JsonSerializable {
            public int $calls = 0;

            public function __construct(private readonly LogicException $failure)
            {
            }

            public function jsonSerialize(): never
            {
                $this->calls++;
                throw $this->failure;
            }
        };
        $command = $this->mock(Command::class);
        $command->shouldReceive('toArray')->once()->andReturn(['value' => $value]);

        try {
            try {
                (new QueueCommandBus($fixture->queue, 'commands', $jobAlias))->execute($command);
                self::fail('Expected the submission to fail.');
            } catch (QueueException | LogicException $error) {
                if ($expectedCalls === 0) {
                    self::assertInstanceOf(QueueException::class, $error);
                } else {
                    self::assertSame($failure, $error);
                }
            }
            self::assertSame($expectedCalls, $value->calls);
            self::assertSame(0, $fixture->countQueuedJobs());
        } finally {
            $fixture->close();
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_that_database_queue_retries_the_exact_command_message_through_the_native_lifecycle(): void
    {
        $this->assertCommandLifecycle(false, 'command-73');
    }

    #[Group('server-database')]
    #[DataProvider('mysqlPayloads')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_that_mysql_queue_delivers_and_retries_the_exact_large_command(string $reference): void
    {
        $this->assertCommandLifecycle(true, $reference);
    }

    /** @return array<string, array{string}> */
    public static function mysqlPayloads(): array
    {
        return [
            'unicode'               => [str_repeat('é', 10000)],
            'quotes and backslashes' => [str_repeat('"\\', 15000)],
        ];
    }

    private function assertCommandLifecycle(bool $mysql, string $reference): void
    {
        $recordingBus = new QueueCommandBusRecordingSynchronousBus();
        Services::override(
            CommandMessageJob::HANDLER_SERVICE,
            new CommandMessageHandler($recordingBus),
        );
        $fixture = DatabaseQueueFixture::boot([
            'fight-command' => CommandMessageJob::class,
        ], $mysql);

        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '3');

        try {
            $message = new CommandMessage(
                MessageId::fromString('018c0f69-c5a4-7a7d-9bc7-6abddda6cb2e'),
                new DateTimeImmutable('2026-08-29 12:34:56.123456+00:00'),
                new QueueCommandBusIntegrationCommand($reference, 1.2345678901234567, [1.0, 1]),
                Meta::create(['trace_id' => 'trace-73', 'numbers' => [1.0, 1, -0.0, PHP_INT_MAX, 123.45678901234567]]),
            );
            $commandBus = new QueueCommandBus($fixture->queue, 'commands', 'fight-command');

            $commandBus->dispatch($message);
            $first = $fixture->queue->pop('commands', ['default']);

            self::assertNotNull($first);
            self::assertSame('fight-command', $first->payload['job']);
            self::assertSame('command', $first->payload['data']['kind']);
            (new CommandMessageJob($first->payload['data']))->process();
            self::assertTrue($fixture->queue->done($first));
            self::assertSame([$message->arraySerialize()], array_map(
                static fn (CommandMessage $handled): array => $handled->arraySerialize(),
                $recordingBus->messages,
            ));

            $handlerFailure = new RuntimeException('synchronous handler failed');
            Services::override(
                CommandMessageJob::HANDLER_SERVICE,
                new CommandMessageHandler(new QueueCommandBusFailingSynchronousBus($handlerFailure)),
            );
            $commandBus->dispatch($message);
            $failed = $fixture->queue->pop('commands', ['default']);

            self::assertNotNull($failed);
            try {
                (new CommandMessageJob($failed->payload['data']))->process();
                self::fail('Expected the synchronous command handler failure to escape for native retry handling.');
            } catch (Throwable $error) {
                self::assertSame($handlerFailure, $error);
                self::assertTrue($fixture->queue->failed($failed, $error, true));
            }

            $failedJobs = $fixture->queue->listFailed('commands');
            self::assertCount(1, $failedJobs);
            self::assertSame('fight-command', $failedJobs[0]->payload['job']);
            self::assertSame($first->payload['data'], $failedJobs[0]->payload['data']);
            self::assertSame(1, $fixture->queue->retry(null, 'commands'));

            Services::override(
                CommandMessageJob::HANDLER_SERVICE,
                new CommandMessageHandler($recordingBus),
            );
            $retry = $fixture->queue->pop('commands', ['default']);

            self::assertNotNull($retry);
            self::assertSame('fight-command', $retry->payload['job']);
            (new CommandMessageJob($retry->payload['data']))->process();
            self::assertTrue($fixture->queue->done($retry));
            self::assertSame([], $fixture->queue->listFailed('commands'));
            self::assertSame([
                $message->arraySerialize(),
                $message->arraySerialize(),
            ], array_map(
                static fn (CommandMessage $handled): array => $handled->arraySerialize(),
                $recordingBus->messages,
            ));

            $legacyMessage = CommandMessage::create(new QueueCommandBusIntegrationCommand('legacy-command', 1));
            self::assertTrue($fixture->queue->push('commands', 'fight-command', [
                'kind'    => 'command',
                'message' => $legacyMessage->arraySerialize(),
            ])->getStatus());
            $legacy = $fixture->queue->pop('commands', ['default']);
            self::assertNotNull($legacy);
            (new CommandMessageJob($legacy->payload['data']))->process();
            self::assertTrue($fixture->queue->done($legacy));
            self::assertSame($legacyMessage->arraySerialize(), $recordingBus->messages[2]->arraySerialize());

            try {
                (new CommandMessageJob([
                    'kind'    => 'event',
                    'message' => $message->arraySerialize(),
                ]))->process();
                self::fail('Expected a non-command queued payload to escape from the job.');
            } catch (InvalidArgumentException $error) {
                self::assertSame('Queued payload kind must be command.', $error->getMessage());
            }
        } finally {
            ini_set('serialize_precision', $precision);
            Services::reset(false);
            $fixture->close();
        }
    }
}

final readonly class QueueCommandBusIntegrationCommand implements Command
{
    /** @param list<int|float> $numbers */
    public function __construct(private string $reference, private int|float $quantity, private array $numbers = [])
    {
    }

    public static function fromArray(array $data): static
    {
        return new static($data['reference'], $data['quantity'], $data['numbers'] ?? []);
    }

    public function toArray(): array
    {
        return ['reference' => $this->reference, 'quantity' => $this->quantity, 'numbers' => $this->numbers];
    }
}

final class QueueCommandBusRecordingSynchronousBus implements SynchronousCommandBus
{
    /** @var list<CommandMessage> */
    public array $messages = [];

    public function execute(Command $command): void
    {
        $this->dispatch(CommandMessage::create($command));
    }

    public function dispatch(CommandMessage $commandMessage): void
    {
        $this->messages[] = $commandMessage;
    }
}

final readonly class QueueCommandBusFailingSynchronousBus implements SynchronousCommandBus
{
    public function __construct(private RuntimeException $failure)
    {
    }

    public function execute(Command $command): void
    {
        throw $this->failure;
    }

    public function dispatch(CommandMessage $commandMessage): void
    {
        throw $this->failure;
    }
}
