<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Messaging\CodeIgniter;

use Fight\Common\Domain\Messaging\MessageType;
use InvalidArgumentException;
use JsonException;
use JsonSerializable;

/**
 * Class QueuedMessagePayload
 *
 * @internal
 */
final readonly class QueuedMessagePayload implements JsonSerializable
{
    // The native 512-level cast used two levels for the Queue payload and its data array.
    private const int ENVELOPE_JSON_DEPTH = 510;

    /**
     * Constructs QueuedMessagePayload
     *
     * @phpstan-param array<array-key, mixed> $serializedMessage
     */
    private function __construct(private array $serializedMessage)
    {
    }

    /**
     * Creates the queue data without encoding the envelope before routing
     *
     * @phpstan-param array<array-key, mixed> $serializedMessage
     * @phpstan-return array{kind: string, message_json: self}
     */
    public static function forSubmission(MessageType $messageType, array $serializedMessage): array
    {
        return [
            'kind'         => $messageType->value,
            'message_json' => new self($serializedMessage)
        ];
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

    /**
     * Encodes the envelope inside Queue's native JSON cast so it also handles failures
     */
    public function jsonSerialize(): string
    {
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        try {
            return json_encode(
                $this->serializedMessage,
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
                self::ENVELOPE_JSON_DEPTH
            );
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }
}
