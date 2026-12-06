<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Messaging\CodeIgniter;

use Fight\Common\Domain\Messaging\MessageType;
use InvalidArgumentException;
use JsonException;

/**
 * Class QueuedMessagePayload
 *
 * @internal
 */
final class QueuedMessagePayload
{
    /**
     * Encodes the Fight envelope while preserving Queue's native rejection path
     *
     * @phpstan-param array<array-key, mixed> $serializedMessage
     * @phpstan-return array{kind: string, message_json: string}|array{kind: string, message: array<array-key, mixed>}
     */
    public static function encode(MessageType $messageType, array $serializedMessage): array
    {
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        try {
            return [
                'kind'         => $messageType->value,
                'message_json' => json_encode($serializedMessage, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)
            ];
        } catch (JsonException) {
            // Let Queue validate routing and reject the original data as before.
            return [
                'kind'    => $messageType->value,
                'message' => $serializedMessage
            ];
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }

    /**
     * Decodes a current or legacy Fight envelope
     *
     * @phpstan-param array<array-key, mixed> $queueData
     * @phpstan-return array<array-key, mixed>
     */
    public static function decode(array $queueData): array
    {
        if (array_key_exists('message_json', $queueData)) {
            $encodedMessage = $queueData['message_json'];

            if (!is_string($encodedMessage)) {
                throw new InvalidArgumentException('Queued payload message_json must be a JSON string.');
            }

            try {
                $serializedMessage = json_decode($encodedMessage, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $error) {
                throw new InvalidArgumentException('Queued payload message_json contains invalid JSON.', 0, $error);
            }
        } else {
            $serializedMessage = $queueData['message'] ?? null;
        }

        if (!is_array($serializedMessage)) {
            throw new InvalidArgumentException('Queued payload message must be an array.');
        }

        return $serializedMessage;
    }
}
