<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\CodeIgniter;

use Fight\Common\Adapter\Messaging\CodeIgniter\QueuedMessagePayload;
use Fight\Common\Domain\Messaging\MessageType;
use Fight\Test\Common\TestCase\UnitTestCase;
use InvalidArgumentException;
use JsonException;
use JsonSerializable;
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
            $queueData = QueuedMessagePayload::forSubmission(MessageType::COMMAND, $serializedMessage);
            $storedData = json_decode(json_encode($queueData, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            $decodedMessage = QueuedMessagePayload::decode($storedData);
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

    public function test_that_payload_restores_precision_on_json_failure(): void
    {
        $queueData = QueuedMessagePayload::forSubmission(MessageType::EVENT, ['payload' => ['number' => INF]]);
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '3');
        $this->expectException(JsonException::class);
        $this->expectExceptionCode(JSON_ERROR_INF_OR_NAN);
        try {
            json_encode($queueData, JSON_THROW_ON_ERROR);
        } finally {
            try {
                self::assertSame('3', ini_get('serialize_precision'));
            } finally {
                ini_set('serialize_precision', $precision);
            }
        }
    }

    public function test_that_payload_serializes_numbers_from_consumer_callbacks_once(): void
    {
        $value = $this->mock(JsonSerializable::class);
        $value->shouldReceive('jsonSerialize')->once()->andReturn([1.0, 1]);
        $queueData = QueuedMessagePayload::forSubmission(MessageType::EVENT, ['payload' => ['value' => $value]]);

        $storedData = json_decode(json_encode($queueData, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['payload' => ['value' => [1.0, 1]]], QueuedMessagePayload::decode($storedData));
    }

    public function test_that_payload_keeps_the_native_envelope_nesting_limit(): void
    {
        $envelope = [1.0];
        for ($depth = 1; $depth < 510; $depth++) {
            $envelope = [$envelope];
        }
        $queueData = QueuedMessagePayload::forSubmission(MessageType::COMMAND, $envelope);
        $storedData = json_decode(json_encode($queueData, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($envelope, QueuedMessagePayload::decode($storedData));

        $this->expectException(JsonException::class);
        $this->expectExceptionCode(JSON_ERROR_DEPTH);
        json_encode(QueuedMessagePayload::forSubmission(MessageType::COMMAND, [$envelope]), JSON_THROW_ON_ERROR);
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
