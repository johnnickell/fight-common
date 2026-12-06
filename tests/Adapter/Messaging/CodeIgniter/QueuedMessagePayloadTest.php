<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\CodeIgniter;

use Fight\Common\Adapter\Messaging\CodeIgniter\QueuedMessagePayload;
use Fight\Common\Domain\Messaging\MessageType;
use Fight\Test\Common\TestCase\UnitTestCase;
use InvalidArgumentException;
use JsonException;
use JsonSerializable;
use stdClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(QueuedMessagePayload::class)]
final class QueuedMessagePayloadTest extends UnitTestCase
{
    public function test_that_payload_round_trip_preserves_numeric_types(): void
    {
        $serializedMessage = [
            'payload' => ['numbers' => [1.0, 1, -0.0, PHP_INT_MAX, 1.2345678901234567]],
            'meta'    => ['mixed' => ['value', true, false, null]],
        ];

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

    public function test_that_payload_rejects_serializable_objects_without_running_callbacks(): void
    {
        $value = $this->mock(JsonSerializable::class);
        $value->shouldNotReceive('jsonSerialize');
        $queueData = QueuedMessagePayload::forSubmission(MessageType::EVENT, ['payload' => ['value' => $value]]);

        $this->expectException(JsonException::class);
        $this->expectExceptionCode(JSON_ERROR_UNSUPPORTED_TYPE);
        json_encode($queueData, JSON_THROW_ON_ERROR);
    }

    public function test_that_payload_rejects_plain_objects_inside_metadata(): void
    {
        $queueData = QueuedMessagePayload::forSubmission(MessageType::EVENT, ['meta' => ['value' => new stdClass()]]);

        $this->expectException(JsonException::class);
        $this->expectExceptionCode(JSON_ERROR_UNSUPPORTED_TYPE);
        json_encode($queueData, JSON_THROW_ON_ERROR);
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
        yield 'missing envelope' => [[], 'Queued payload message_json must be a JSON string.'];
        yield 'legacy array' => [['message' => ['payload' => ['numbers' => [1, 2.5]]]], 'Legacy queued messages are not supported.'];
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
