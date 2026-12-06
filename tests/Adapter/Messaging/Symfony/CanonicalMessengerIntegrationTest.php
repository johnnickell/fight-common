<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\Symfony;

use DateTimeImmutable;
use Fight\Common\Adapter\Messaging\Handler\CommandMessageHandler;
use Fight\Common\Adapter\Messaging\Handler\EventMessageHandler;
use Fight\Common\Adapter\Messaging\Symfony\MessengerCommandBus;
use Fight\Common\Adapter\Messaging\Symfony\MessengerEventDispatcher;
use Fight\Common\Adapter\Messaging\Symfony\Serializer\SymfonyMessageSerializer;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Event\EventSubscriber;
use Fight\Common\Application\Messaging\Event\SynchronousEventDispatcher;
use Fight\Common\Application\Serialization\JsonSerializer;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Messenger\DependencyInjection\MessengerPass;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\BusNameStamp;
use Symfony\Component\Messenger\Transport\Sender\SenderInterface;

#[CoversNothing]
final class CanonicalMessengerIntegrationTest extends UnitTestCase
{
    public function test_that_real_symfony_messenger_registration_wires_neutral_handlers_to_the_explicit_buses(): void
    {
        $commandBus = $this->mock(SynchronousCommandBus::class);
        $eventDispatcher = $this->mock(SynchronousEventDispatcher::class);
        $container = new ContainerBuilder();
        $container->register(CommandMessageHandler::class, CommandMessageHandler::class)
            ->setArguments([$commandBus])
            ->addTag('messenger.message_handler', ['bus' => 'canonical.command']);
        $container->register(EventMessageHandler::class, EventMessageHandler::class)
            ->setArguments([$eventDispatcher])
            ->addTag('messenger.message_handler', ['bus' => 'canonical.event']);

        foreach (['canonical.command', 'canonical.event'] as $busServiceId) {
            $container->register($busServiceId)->addTag('messenger.bus');
        }

        (new MessengerPass())->process($container);

        foreach ([
            CommandMessageHandler::class,
            EventMessageHandler::class,
        ] as $handler) {
            self::assertSame([], (new \ReflectionClass($handler))->getAttributes(AsMessageHandler::class));
            self::assertArrayHasKey('messenger.message_handler', $container->getDefinition($handler)->getTags());
        }

        self::assertSame(
            [CommandMessage::class],
            array_keys($this->registeredMessageTypes($container, 'canonical.command')),
        );
        self::assertSame(
            [EventMessage::class],
            array_keys($this->registeredMessageTypes($container, 'canonical.event')),
        );
    }

    public function test_that_canonical_messenger_buses_preserve_complete_envelopes_for_the_same_transport(): void
    {
        $command = self::commandMessage();
        $event = self::eventMessage();
        $sender = $this->mock(SenderInterface::class);
        $sender->shouldReceive('send')->twice()->andReturnUsing(
            static function (Envelope $envelope) use ($command, $event): Envelope {
                self::assertTrue($envelope->getMessage() === $command || $envelope->getMessage() === $event);

                return $envelope;
            }
        );

        (new MessengerCommandBus($sender))->dispatch($command);
        (new MessengerEventDispatcher($sender))->dispatch($event);
    }

    public function test_that_canonical_command_bus_execute_wraps_and_sends_the_command(): void
    {
        $command = new CanonicalMessengerCommand('command-value');
        $sender = $this->mock(SenderInterface::class);
        $sender->shouldReceive('send')->once()->andReturnUsing(
            static function (Envelope $envelope) use ($command): Envelope {
                $message = $envelope->getMessage();

                self::assertInstanceOf(CommandMessage::class, $message);
                self::assertSame($command, $message->payload());

                return $envelope;
            }
        );

        (new MessengerCommandBus($sender))->execute($command);
    }

    public function test_that_canonical_event_dispatcher_trigger_wraps_and_sends_the_event(): void
    {
        $event = new CanonicalMessengerEvent('event-value');
        $sender = $this->mock(SenderInterface::class);
        $sender->shouldReceive('send')->once()->andReturnUsing(
            static function (Envelope $envelope) use ($event): Envelope {
                $message = $envelope->getMessage();

                self::assertInstanceOf(EventMessage::class, $message);
                self::assertSame($event, $message->payload());

                return $envelope;
            }
        );

        (new MessengerEventDispatcher($sender))->trigger($event);
    }

    public function test_that_canonical_event_dispatcher_registers_and_unregisters_no_local_subscribers(): void
    {
        $sender = $this->mock(SenderInterface::class);
        $eventDispatcher = new MessengerEventDispatcher($sender);
        $subscriber = new class implements EventSubscriber {
            public static function eventRegistration(): array
            {
                return [CanonicalMessengerEvent::class => 'handle'];
            }
        };

        $eventDispatcher->register($subscriber);
        $eventDispatcher->unregister($subscriber);

        self::assertFalse($eventDispatcher->hasHandlers());
        self::assertSame([], $eventDispatcher->getHandlers());
    }

    public function test_that_canonical_event_dispatcher_keeps_handler_operations_as_no_ops(): void
    {
        $sender = $this->mock(SenderInterface::class);
        $eventDispatcher = new MessengerEventDispatcher($sender);
        $handler = static function (): void {
        };

        $eventDispatcher->addHandler(CanonicalMessengerEvent::class, $handler, 100);

        self::assertFalse($eventDispatcher->hasHandlers());
        self::assertFalse($eventDispatcher->hasHandlers(CanonicalMessengerEvent::class));
        self::assertSame([], $eventDispatcher->getHandlers());
        self::assertSame([], $eventDispatcher->getHandlers(CanonicalMessengerEvent::class));

        $eventDispatcher->removeHandler(CanonicalMessengerEvent::class, $handler);

        self::assertFalse($eventDispatcher->hasHandlers(CanonicalMessengerEvent::class));
    }

    public function test_that_canonical_serializer_unserialize_callback_throws_message_decoding_failed_exception(): void
    {
        $this->expectException(MessageDecodingFailedException::class);
        $this->expectExceptionMessage('Message class "NonExistentCanonicalClassAbc" not found during decoding');

        SymfonyMessageSerializer::handleUnserializeCallback('NonExistentCanonicalClassAbc');
    }

    public static function envelopes(): iterable
    {
        yield 'command' => [self::commandMessage(), 'commands'];
        yield 'event' => [self::eventMessage(), 'events'];
    }

    #[DataProvider('envelopes')]
    public function test_that_canonical_serializer_round_trips_complete_envelopes_with_numeric_types(
        CommandMessage|EventMessage $message,
        string $busName,
    ): void {
        $envelope = new Envelope($message, [new BusNameStamp($busName)]);
        $serializer = new SymfonyMessageSerializer(new JsonSerializer());

        $decoded = $serializer->decode($serializer->encode($envelope));

        self::assertSame($message->toArray(), $decoded->getMessage()->toArray());
        self::assertSame(
            $message->timestamp()->format('Y-m-d\\TH:i:s.uP'),
            $decoded->getMessage()->timestamp()->format('Y-m-d\\TH:i:s.uP'),
        );
        self::assertSame($busName, $decoded->last(BusNameStamp::class)?->getBusName());
    }

    public function test_that_canonical_serializer_decodes_legacy_json_numbers_as_written(): void
    {
        $body = <<<'JSON'
        {"@":"Fight.Common.Domain.Messaging.Command.CommandMessage","$":{
            "id":"6ba7b842-9dad-11d1-80b4-00c04fd430c8","type":"command","timestamp":"1787574896.123456",
            "payload_type":"Fight.Test.Common.Adapter.Messaging.Symfony.CanonicalMessengerCommand",
            "payload":{"value":[1,1.25]},"meta":{"attempt":2}
        }}
        JSON;
        $serializer = new SymfonyMessageSerializer(new JsonSerializer());

        $message = $serializer->decode(['body' => $body])->getMessage();

        self::assertInstanceOf(CommandMessage::class, $message);
        self::assertSame(['value' => [1, 1.25]], $message->payload()->toArray());
        self::assertSame(['attempt' => 2], $message->meta()->toArray());
    }

    private static function commandMessage(): CommandMessage
    {
        return new CommandMessage(
            MessageId::generate(),
            new DateTimeImmutable('2026-08-24 12:34:56.123456+00:00'),
            new CanonicalMessengerCommand([1.0, 1, 1.25]),
            Meta::create(['trace_id' => 'command-trace', 'attempt' => 2, 'delay' => 2.0]),
        );
    }

    private static function eventMessage(): EventMessage
    {
        return new EventMessage(
            MessageId::generate(),
            new DateTimeImmutable('2026-08-24 12:34:56.123456+00:00'),
            new CanonicalMessengerEvent([1.0, 1, 1.25]),
            Meta::create(['trace_id' => 'event-trace', 'attempt' => 2, 'delay' => 2.0]),
        );
    }

    /** @return array<string, mixed> */
    private function registeredMessageTypes(ContainerBuilder $container, string $busServiceId): array
    {
        return $container->getDefinition($busServiceId.'.messenger.handlers_locator')->getArgument(0);
    }
}

final readonly class CanonicalMessengerCommand implements Command
{
    /** @param string|list<int|float> $value */
    public function __construct(private string|array $value)
    {
    }

    public static function fromArray(array $data): static
    {
        return new static($data['value']);
    }

    public function toArray(): array
    {
        return ['value' => $this->value];
    }
}

final readonly class CanonicalMessengerEvent implements Event
{
    /** @param string|list<int|float> $value */
    public function __construct(private string|array $value)
    {
    }

    public static function fromArray(array $data): static
    {
        return new static($data['value']);
    }

    public function toArray(): array
    {
        return ['value' => $this->value];
    }
}
