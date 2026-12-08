<?php

declare(strict_types=1);

namespace Fight\Common\Application\Mcp\Protocol;

use JsonException;

/**
 * Class McpTaskWireJson
 *
 * @internal
 */
final class McpTaskWireJson
{
    /**
     * Encodes Task wire messages without rounding or collapsing whole-valued floats
     *
     * @param array<string, mixed> $message
     *
     * @throws JsonException When the message cannot be encoded
     */
    public static function encode(array $message): string
    {
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        try {
            return json_encode($message, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }
}
