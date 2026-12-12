<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use stdClass;

/**
 * Class LegacyDatabaseIdentity
 */
final class LegacyDatabaseIdentity
{
    /**
     * Returns the fingerprint recorded by the original Docker container reader
     */
    public static function container(stdClass $observation): string
    {
        $identity = new stdClass();
        foreach (['Id', 'Name', 'Created', 'Image', 'Config', 'HostConfig', 'Mounts'] as $key) {
            Native::require(property_exists($observation, $key), 'Incomplete container identity');
            $identity->{$key} = $observation->{$key};
        }
        $host = $observation->HostConfig ?? null;
        Native::require($host instanceof stdClass, 'Incomplete container configuration');
        $identity->HostConfig = clone $host;
        // Docker can change unset OOM-kill protection from false to null on first start.
        $identity->HostConfig->OomKillDisable ??= false;

        return self::digest($identity);
    }

    /**
     * Returns the fingerprint recorded by the original Docker volume reader
     */
    public static function volume(stdClass $observation): string
    {
        $identity = new stdClass();
        foreach (['Name', 'CreatedAt', 'Driver', 'Mountpoint', 'Labels', 'Options', 'Scope'] as $key) {
            $identity->{$key} = $observation->{$key} ?? null;
        }
        Native::require(
            is_string($identity->Name) && is_string($identity->Driver) && is_string($identity->Mountpoint),
            'Incomplete volume identity'
        );

        return self::digest($identity);
    }

    /**
     * Returns the digest of Python JSON used by version-one receipts
     */
    public static function digest(mixed $value): string
    {
        return hash('sha256', self::encode($value));
    }

    /**
     * Encodes a recursively sorted value with Python JSON separators and ASCII escaping
     */
    private static function encode(mixed $value): string
    {
        if ($value instanceof stdClass) {
            $properties = get_object_vars($value);
            ksort($properties, SORT_STRING);
            $entries = [];
            foreach ($properties as $key => $property) {
                $entries[] = self::encode((string) $key).': '.self::encode($property);
            }

            return '{'.implode(', ', $entries).'}';
        }
        if (is_array($value)) {
            return '['.implode(', ', array_map(self::encode(...), $value)).']';
        }
        $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if (!is_float($value)) {
            return str_replace("\x7f", '\u007f', $json);
        }
        if (str_contains($json, 'e')) {
            [$mantissa, $exponent] = explode('e', $json, 2);
            $mantissa = str_ends_with($mantissa, '.0') ? substr($mantissa, 0, -2) : $mantissa;

            return $mantissa.sprintf('e%+03d', (int) $exponent);
        }
        // PHP keeps a 17-digit integral float in fixed notation; Python switches at 1e16.
        if (abs($value) >= 1e16) {
            $digits = rtrim(str_replace(['-', '.'], '', $json), '0');
            $fraction = strlen($digits) > 1 ? '.'.substr($digits, 1) : '';

            return ($value < 0 ? '-' : '').$digits[0].$fraction.'e+16';
        }

        return $json;
    }
}
