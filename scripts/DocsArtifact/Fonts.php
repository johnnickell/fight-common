<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\DocsArtifact;

use RuntimeException;
use stdClass;

/**
 * Class Fonts
 */
final class Fonts
{
    /**
     * Checks the release-pinned font and license distribution
     */
    public static function validate(Artifact $artifact): void
    {
        $manifest = $artifact->json('assets/fonts/manifest.json', 'Generated font manifest');
        if (($manifest->schema_version ?? null) !== 1) {
            throw new RuntimeException('Generated font manifest must declare schema version 1');
        }
        if (!self::hasKeys($manifest, ['schema_version', 'fonts']) || !is_array($manifest->fonts)) {
            throw new RuntimeException('Generated font manifest must contain only schema_version and fonts');
        }
        $expected = array_column(Contract::EXPECTED_FONT_DISTRIBUTIONS, null, 'family');
        if (count($manifest->fonts) !== count($expected)) {
            throw new RuntimeException('Generated font manifest does not declare the complete release-pinned font set');
        }
        $seen = [];
        foreach ($manifest->fonts as $font) {
            if (!$font instanceof stdClass || !self::hasKeys($font, Contract::FONT_ENTRY_KEYS)) {
                throw new RuntimeException('Generated font manifest entry has an invalid schema');
            }
            $family = $font->family;
            if (!is_string($family) || isset($seen[$family])) {
                throw new RuntimeException('Generated font manifest has a missing or duplicate font family');
            }
            $seen[$family] = true;
            $file = self::safePath($font->file, '~\A[a-z0-9]+(?:-[a-z0-9]+)*-v[0-9]+-latin\.woff2\z~', 'file');
            $license = $font->license;
            if (!$license instanceof stdClass || !self::hasKeys($license, Contract::FONT_LICENSE_KEYS)) {
                throw new RuntimeException("Generated font manifest has invalid license metadata for $family");
            }
            $licenseFile = self::safePath(
                $license->file,
                '~\Alicenses/[a-z0-9]+(?:-[a-z0-9]+)*-v[0-9]+-ofl-1\.1\.txt\z~',
                'license file'
            );
            $pin = $expected[$family] ?? null;
            if ($pin === null || !self::matches($license, $pin['license'])) {
                throw new RuntimeException("Generated font manifest metadata differs from the release pin: $family");
            }
            $fontFields = clone $font;
            unset($fontFields->license);
            self::validateFont($artifact, $fontFields, $pin, $file, $licenseFile, $family);
        }
    }

    /**
     * Checks all scalar and list values without coercion or requiring JSON key order
     *
     * @phpstan-param array<string, mixed> $expected
     */
    private static function matches(stdClass $object, array $expected): bool
    {
        return array_all(
            $expected,
            static fn(mixed $value, string $key): bool => property_exists($object, $key) && $object->{$key} === $value
        );
    }

    /**
     * Checks that an object's keys match a closed schema
     *
     * @phpstan-param list<string> $keys
     */
    private static function hasKeys(stdClass $object, array $keys): bool
    {
        $actual = array_keys(get_object_vars($object));

        return count($actual) === count($keys) && array_diff($keys, $actual) === [];
    }

    /**
     * Rejects paths outside the approved distribution naming format
     */
    private static function safePath(mixed $value, string $pattern, string $description): string
    {
        if (!is_string($value) || preg_match($pattern, $value) !== 1) {
            $shown = is_string($value) ? $value : get_debug_type($value);
            throw new RuntimeException("Generated font manifest has an unsafe $description path: $shown");
        }

        return $value;
    }

    /**
     * Checks metadata and verifies both file digests against the release pin
     *
     * @phpstan-param array{sha256: string, license: array{sha256: string, ...}, ...} $pin
     */
    private static function validateFont(
        Artifact $artifact,
        stdClass $font,
        array $pin,
        string $file,
        string $licenseFile,
        string $family
    ): void {
        $fontPin = $pin;
        unset($fontPin['license']);
        if (!self::matches($font, $fontPin)) {
            throw new RuntimeException("Generated font manifest metadata differs from the release pin: $family");
        }
        self::validateDigest($artifact, $file, $pin['sha256'], 'distributed font', 'font');
        self::validateDigest($artifact, $licenseFile, $pin['license']['sha256'], 'font license', 'font license');
    }

    /**
     * Checks the local file's SHA-256 digest
     */
    private static function validateDigest(
        Artifact $artifact,
        string $file,
        string $digest,
        string $asset,
        string $label
    ): void {
        $path = $artifact->path('assets/fonts/'.$file);
        if (!is_file($path) || is_link($path)) {
            throw new RuntimeException("Generated artifact is missing a safe $asset: $file");
        }
        if (@hash_file('sha256', $path) !== $digest) {
            throw new RuntimeException("Generated $label digest does not match manifest: $file");
        }
    }
}
