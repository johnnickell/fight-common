<?php

declare(strict_types=1);

namespace Fight\Common\Application\Validation\Data;

use Fight\Common\Application\Error\Exception\InvalidInput;
use JsonException;
use SensitiveParameter;
use stdClass;

/**
 * Class JsonObjectDecoder
 */
final class JsonObjectDecoder
{
    /**
     * Decodes an already bounded flat JSON object with unique field names
     *
     * @phpstan-return array<string, mixed>
     * @throws InvalidInput When the body cannot be represented as a flat field map
     */
    public static function decode(#[SensitiveParameter] string $body): array
    {
        try {
            $object = json_decode($body, false, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidInput();
        }

        if (!$object instanceof stdClass) {
            throw new InvalidInput();
        }

        $input = get_object_vars($object);
        // PHP discards repeated keys, including escaped equivalents, so count source member names.
        $stringToken = <<<'REGEX'
            ~"(?:[^"\\]++|\\.)*+"(\s*:)?~s
            REGEX;
        if (
            preg_match_all($stringToken, $body, $tokens) === false
            || count(array_filter($tokens[1])) !== count($input)
            || array_filter(array_keys($input), is_int(...)) !== []
        ) {
            throw new InvalidInput();
        }

        return $input;
    }
}
