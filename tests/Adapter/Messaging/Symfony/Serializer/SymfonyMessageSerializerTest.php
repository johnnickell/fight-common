<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\Symfony\Serializer;

use Fight\Common\Adapter\Messaging\Symfony\Serializer\SymfonyMessageSerializer;
use Fight\Common\Application\Serialization\JsonSerializer;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Test\Common\Adapter\Messaging\Symfony\Serializer\Fixture\Destination\LabelStamp as DestinationLabelStamp;
use Fight\Test\Common\Adapter\Messaging\Symfony\Serializer\Fixture\Origin\LabelStamp as OriginLabelStamp;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Stamp\BusNameStamp;

#[CoversClass(SymfonyMessageSerializer::class)]
final class SymfonyMessageSerializerTest extends UnitTestCase
{
    public function test_that_encodes_and_decodes_the_complete_messenger_envelope(): void
    {
        $serializer = new SymfonyMessageSerializer(new JsonSerializer());
        $envelope = new Envelope(CommandMessage::create(new SymfonyMessageSerializerTestCommand('command-73')));

        $decoded = $serializer->decode($serializer->encode($envelope));

        self::assertInstanceOf(CommandMessage::class, $decoded->getMessage());
    }

    public function test_that_round_trip_preserves_stamps_with_the_same_basename(): void
    {
        $serializer = new SymfonyMessageSerializer(new JsonSerializer());
        $message = CommandMessage::create(new SymfonyMessageSerializerTestCommand('command-73'));
        $originStamps = [new OriginLabelStamp('source'), new OriginLabelStamp('relay')];
        $destinationStamps = [new DestinationLabelStamp('target')];
        $envelope = new Envelope($message, [$originStamps[0], $destinationStamps[0], $originStamps[1]]);

        $decoded = $serializer->decode($serializer->encode($envelope));

        self::assertEquals($originStamps, $decoded->all(OriginLabelStamp::class));
        self::assertEquals($destinationStamps, $decoded->all(DestinationLabelStamp::class));
    }

    public function test_that_encoding_a_single_stamp_class_preserves_the_existing_header(): void
    {
        $serializer = new SymfonyMessageSerializer(new JsonSerializer());
        $message = CommandMessage::create(new SymfonyMessageSerializerTestCommand('command-73'));
        $busStamp = new BusNameStamp("worker's\\queue");

        $encoded = $serializer->encode(new Envelope($message, [$busStamp]));

        self::assertSame([
            'X-Message-Stamp-BusNameStamp' => addslashes(serialize([$busStamp])),
        ], $encoded['headers']);
    }

    public function test_that_rejects_unknown_unserialized_classes(): void
    {
        $this->expectException(MessageDecodingFailedException::class);
        SymfonyMessageSerializer::handleUnserializeCallback('NotAnAvailableMessageClass');
    }
}

final readonly class SymfonyMessageSerializerTestCommand implements Command
{
    public function __construct(private string $reference)
    {
    }

    public static function fromArray(array $data): static
    {
        return new static($data['reference']);
    }

    public function toArray(): array
    {
        return ['reference' => $this->reference];
    }
}
