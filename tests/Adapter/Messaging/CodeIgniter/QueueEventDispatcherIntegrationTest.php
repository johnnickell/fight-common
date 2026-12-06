<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\CodeIgniter;

use CodeIgniter\Config\Services;
use CodeIgniter\Entity\Exceptions\CastException;
use CodeIgniter\Queue\Exceptions\QueueException;
use CodeIgniter\Queue\Interfaces\QueueInterface;
use CodeIgniter\Queue\QueuePushResult;
use Fight\Common\Adapter\Messaging\CodeIgniter\EventMessageJob;
use Fight\Common\Adapter\Messaging\CodeIgniter\QueueEventDispatcher;
use Fight\Common\Adapter\Messaging\Event\Sync\SimpleEventDispatcher;
use Fight\Common\Adapter\Messaging\Handler\EventMessageHandler;
use Fight\Common\Application\Messaging\Event\EventDispatchFailed;
use Fight\Common\Application\Messaging\Event\EventSubscriber;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use Fight\Common\Domain\Utility\ClassName;
use Fight\Test\Common\TestCase\UnitTestCase;
use DateTimeImmutable;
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
final class QueueEventDispatcherIntegrationTest extends UnitTestCase
{
    public function test_that_event_producer_contract_and_job_failures_remain_visible(): void
    {
        $queue = $this->mock(QueueInterface::class);
        $queue->shouldReceive('push')->once()->andReturn(QueuePushResult::success(73));
        $eventDispatcher = new QueueEventDispatcher($queue, 'events', 'fight-event');
        $eventDispatcher->trigger(new QueueEventDispatcherIntegrationEvent('event-73', 3));

        $subscriber = new class implements EventSubscriber {
            public static function eventRegistration(): array
            {
                return [];
            }
        };
        $handler = static function (): void {
        };
        $eventDispatcher->register($subscriber);
        $eventDispatcher->unregister($subscriber);
        $eventDispatcher->addHandler('event', $handler);
        self::assertSame([], $eventDispatcher->getHandlers());
        self::assertFalse($eventDispatcher->hasHandlers());
        $eventDispatcher->removeHandler('event', $handler);

        $failedQueue = $this->mock(QueueInterface::class);
        $failedQueue->shouldReceive('push')->once()->andReturn(QueuePushResult::failure());

        try {
            (new QueueEventDispatcher($failedQueue, 'events', 'fight-event'))->trigger(
                new QueueEventDispatcherIntegrationEvent('event-73', 3)
            );
            self::fail('Expected the Queue push failure to escape.');
        } catch (RuntimeException $failure) {
            self::assertSame(
                'CodeIgniter Queue could not submit event message: unknown queue failure',
                $failure->getMessage()
            );
        }

        foreach (
            [
                ['data' => ['kind' => 'command', 'message' => []], 'message' => 'Queued payload kind must be event.'],
                ['data' => ['kind' => 'event', 'message' => 'invalid'], 'message' => 'Queued payload message must be an array.']
            ] as $case
        ) {
            try {
                (new EventMessageJob($case['data']))->process();
                self::fail('Expected the invalid event job payload to be rejected.');
            } catch (InvalidArgumentException $failure) {
                self::assertSame($case['message'], $failure->getMessage());
            }
        }

        Services::override(EventMessageJob::HANDLER_SERVICE, new \stdClass());

        try {
            (new EventMessageJob(['kind' => 'event', 'message' => []]))->process();
            self::fail('Expected an invalid event handler service to be rejected.');
        } catch (RuntimeException $failure) {
            self::assertSame(
                'CodeIgniter service "fightEventMessageHandler" must resolve to '.EventMessageHandler::class.'.',
                $failure->getMessage()
            );
        } finally {
            Services::reset(false);
        }
    }

    /** @param class-string<Throwable> $expectedException */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith(['fight-event', CastException::class], 'registered alias')]
    #[TestWith(['not-registered', QueueException::class], 'unregistered alias')]
    public function test_that_database_queue_keeps_native_rejection_for_an_unencodable_event(string $jobAlias, string $expectedException): void
    {
        $fixture = DatabaseQueueFixture::boot(['fight-event' => EventMessageJob::class]);
        $message = EventMessage::create(new QueueEventDispatcherIntegrationEvent('event-73', INF));

        $this->expectException($expectedException);
        try {
            (new QueueEventDispatcher($fixture->queue, 'events', $jobAlias))->dispatch($message);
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
    #[TestWith(['fight-event', 1], 'registered alias')]
    #[TestWith(['not-registered', 0], 'unregistered alias')]
    public function test_that_database_queue_routes_before_serializing_an_event(string $jobAlias, int $expectedCalls): void
    {
        $fixture = DatabaseQueueFixture::boot(['fight-event' => EventMessageJob::class]);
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
        $event = $this->mock(Event::class);
        $event->shouldReceive('toArray')->once()->andReturn(['value' => $value]);

        try {
            try {
                (new QueueEventDispatcher($fixture->queue, 'events', $jobAlias))->trigger($event);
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
    public function test_that_database_queue_retries_the_exact_event_message_through_complete_ordered_fan_out(): void
    {
        $this->assertEventLifecycle(false, 'event-73', [1.0, 1]);
    }

    #[Group('server-database')]
    #[DataProvider('mysqlPayloads')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_that_mysql_queue_delivers_and_retries_the_exact_large_event(string $reference, bool $manyFloats): void
    {
        $numbers = $manyFloats ? [1.0, 1, ...array_fill(0, 30000, 1.0234567890123456)] : [1.0, 1];
        $this->assertEventLifecycle(true, $reference, $numbers);
    }

    /** @return array<string, array{string, bool}> */
    public static function mysqlPayloads(): array
    {
        return [
            'near the TEXT limit' => [str_repeat('x', 65090), false],
            'precise floats'      => ['event-73', true],
        ];
    }

    /** @param list<int|float> $numbers */
    private function assertEventLifecycle(bool $mysql, string $reference, array $numbers): void
    {
        $fixture = DatabaseQueueFixture::boot([
            'fight-event' => EventMessageJob::class,
        ], $mysql);

        $calls = [];
        $failFirstAttempt = true;
        $fanOutFailure = new RuntimeException('first fan-out attempt fails after delivery');
        $eventDispatcher = new SimpleEventDispatcher();
        $eventDispatcher->addHandler(ClassName::underscore(QueueEventDispatcherIntegrationEvent::class), static function (EventMessage $message) use (&$calls): void {
            $calls[] = ['high', $message->arraySerialize()];
        }, 100);
        $eventDispatcher->addHandler(ClassName::underscore(QueueEventDispatcherIntegrationEvent::class), static function (EventMessage $message) use (&$calls, &$failFirstAttempt, $fanOutFailure): void {
            $calls[] = ['low', $message->arraySerialize()];
            if ($failFirstAttempt) {
                $failFirstAttempt = false;

                throw $fanOutFailure;
            }
        });
        $eventDispatcher->addHandler(ClassName::underscore(\Fight\Common\Domain\Messaging\Event\AllEvents::class), static function (EventMessage $message) use (&$calls): void {
            $calls[] = ['all', $message->arraySerialize()];
        });
        Services::override(EventMessageJob::HANDLER_SERVICE, new EventMessageHandler($eventDispatcher));

        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '1');

        try {
            $message = new EventMessage(
                MessageId::fromString('018c0f69-c5a4-7a7d-9bc7-6abddda6cb2e'),
                new DateTimeImmutable('2026-08-29 12:34:56.123456+00:00'),
                new QueueEventDispatcherIntegrationEvent($reference, 1.2345678901234567, $numbers),
                Meta::create(['trace_id' => 'trace-73', 'numbers' => [1.0, 1, -0.0, PHP_INT_MAX, 123.45678901234567]]),
            );

            (new QueueEventDispatcher($fixture->queue, 'events', 'fight-event'))->dispatch($message);
            $first = $fixture->queue->pop('events', ['default']);
            self::assertNotNull($first);
            self::assertSame('fight-event', $first->payload['job']);
            self::assertSame('event', $first->payload['data']['kind']);

            try {
                (new EventMessageJob($first->payload['data']))->process();
                self::fail('Expected the first synchronous fan-out attempt to escape from the job.');
            } catch (Throwable $failure) {
                self::assertInstanceOf(EventDispatchFailed::class, $failure);
                self::assertTrue($fixture->queue->failed($first, $failure, true));
            }

            $failedJobs = $fixture->queue->listFailed('events');
            self::assertCount(1, $failedJobs);
            self::assertSame('fight-event', $failedJobs[0]->payload['job']);
            self::assertSame($first->payload['data'], $failedJobs[0]->payload['data']);
            self::assertSame(1, $fixture->queue->retry(null, 'events'));

            $retry = $fixture->queue->pop('events', ['default']);
            self::assertNotNull($retry);
            self::assertSame('fight-event', $retry->payload['job']);
            (new EventMessageJob($retry->payload['data']))->process();
            self::assertTrue($fixture->queue->done($retry));

            self::assertSame([], $fixture->queue->listFailed('events'));
            self::assertSame([
                ['high', $message->arraySerialize()], ['low', $message->arraySerialize()], ['all', $message->arraySerialize()],
                ['high', $message->arraySerialize()], ['low', $message->arraySerialize()], ['all', $message->arraySerialize()],
            ], $calls);

            $legacyMessage = EventMessage::create(new QueueEventDispatcherIntegrationEvent('legacy-event', 1));
            self::assertTrue($fixture->queue->push('events', 'fight-event', [
                'kind'    => 'event',
                'message' => $legacyMessage->arraySerialize(),
            ])->getStatus());
            $legacy = $fixture->queue->pop('events', ['default']);
            self::assertNotNull($legacy);
            (new EventMessageJob($legacy->payload['data']))->process();
            self::assertTrue($fixture->queue->done($legacy));
            self::assertSame([
                ['high', $legacyMessage->arraySerialize()],
                ['low', $legacyMessage->arraySerialize()],
                ['all', $legacyMessage->arraySerialize()],
            ], array_slice($calls, 6));
        } finally {
            ini_set('serialize_precision', $precision);
            Services::reset(false);
            $fixture->close();
        }
    }
}

final readonly class QueueEventDispatcherIntegrationEvent implements Event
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
