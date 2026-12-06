<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\CodeIgniter;

use Fight\Common\Adapter\Messaging\CodeIgniter\QueuedMessagePayload;
use Fight\Common\Domain\Messaging\MessageType;
use Fight\Test\Common\TestCase\UnitTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(QueuedMessagePayload::class)]
final class QueuedMessagePayloadTest extends UnitTestCase
{
    public function test_that_payload_round_trip_preserves_numeric_types(): void
    {
        $serializedMessage = ['payload' => ['numbers' => [1.0, 1, -0.0, PHP_INT_MAX, 1.2345678901234567]]];

        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '3');
        try {
            $decodedMessage = QueuedMessagePayload::decode(QueuedMessagePayload::encode(
                MessageType::COMMAND,
                $serializedMessage,
            ));
            self::assertSame('3', ini_get('serialize_precision'));
        } finally {
            ini_set('serialize_precision', $precision);
        }

        self::assertSame($serializedMessage, $decodedMessage);
        self::assertSame(-INF, fdiv(1, $decodedMessage['payload']['numbers'][2]));
    }

    public function test_that_payload_reads_the_legacy_array_as_stored(): void
    {
        $storedMessage = ['payload' => ['numbers' => [1, 2.5]]];

        self::assertSame($storedMessage, QueuedMessagePayload::decode(['message' => $storedMessage]));
    }

    public function test_that_payload_keeps_an_unencodable_envelope_for_native_rejection(): void
    {
        $serializedMessage = ['payload' => ['number' => INF]];
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '3');
        try {
            $queueData = QueuedMessagePayload::encode(MessageType::EVENT, $serializedMessage);
            self::assertSame('3', ini_get('serialize_precision'));
        } finally {
            ini_set('serialize_precision', $precision);
        }

        self::assertSame(['kind' => 'event', 'message' => $serializedMessage], $queueData);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidPayloads(): iterable
    {
        yield 'wrong field type' => [['message_json' => []], 'Queued payload message_json must be a JSON string.'];
        yield 'invalid JSON' => [['message_json' => '{'], 'Queued payload message_json contains invalid JSON.'];
        yield 'scalar JSON' => [['message_json' => '1'], 'Queued payload message must be an array.'];
        yield 'missing envelope' => [[], 'Queued payload message must be an array.'];
    }

    /** @param array<string, mixed> $queueData */
    #[DataProvider('invalidPayloads')]
    public function test_that_payload_rejects_invalid_envelopes(array $queueData, string $errorMessage): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($errorMessage);

        QueuedMessagePayload::decode($queueData);
    }
}
