<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Identity;

use JsonException;
use RuntimeException;
use stdClass;

/**
 * Class Validator
 */
final class Validator
{
    private const array EXPECTED_FILES = [
        'apple-touch-icon.png',
        'favicon-16.png',
        'favicon-32.png',
        'favicon.ico',
        'favicon.svg',
        'fight-avatar-512.png',
        'fight-common-horizontal-dark.svg',
        'fight-common-horizontal-light.svg',
        'fight-common-horizontal-one-color-dark.svg',
        'fight-common-horizontal-one-color-light.svg',
        'fight-common-horizontal-reversed.svg',
        'fight-common-readme-dark.svg',
        'fight-common-readme-light.svg',
        'fight-common-social-1280x640.png',
        'fight-common-stacked-dark.svg',
        'fight-common-stacked-light.svg',
        'fight-common-stacked-one-color-dark.svg',
        'fight-common-stacked-one-color-light.svg',
        'fight-common-stacked-reversed.svg',
        'fight-family-horizontal-dark.svg',
        'fight-family-horizontal-light.svg',
        'fight-family-horizontal-one-color-dark.svg',
        'fight-family-horizontal-one-color-light.svg',
        'fight-family-horizontal-reversed.svg',
        'fight-mark-dark.svg',
        'fight-mark-full-color.svg',
        'fight-mark-light.svg',
        'fight-mark-one-color-dark.svg',
        'fight-mark-one-color-light.svg',
        'fight-mark-reversed.svg',
        'identity-specimen.png',
        'identity-specimen.svg',
        AssetFiles::SOURCE
    ];
    private const array APPROVED_COLORS = [
        '#101619', '#182126', '#7E8B91', '#C2410C', '#F4F6F7', '#AAB7BD', '#EEF2F3', '#FF7A45', '#FFFFFF', '#CBD3D7'
    ];

    /**
     * Checks an asset directory independently of the generator
     */
    public function validate(string $directory): void
    {
        // Strip trailing separators and dot components without following the supplied root.
        $assetRoot = rtrim($directory, '/');
        while (str_ends_with($assetRoot, '/.')) {
            $assetRoot = rtrim(substr($assetRoot, 0, -2), '/');
        }
        if (is_link($assetRoot) || !is_dir($directory)) {
            throw new RuntimeException("Identity asset directory is missing or unsafe: $directory");
        }
        $paths = AssetFiles::entries($directory);
        foreach ($paths as $relative) {
            if (is_link($directory.'/'.$relative)) {
                throw new RuntimeException("Identity asset family contains symbolic link: $relative");
            }
        }
        $expected = [...self::EXPECTED_FILES, 'manifest.json'];
        sort($expected, SORT_STRING);
        if ($paths !== $expected) {
            $missing = $this->display(array_values(array_diff($expected, $paths)));
            $extra = $this->display(array_values(array_diff($paths, $expected)));
            throw new RuntimeException("Identity asset inventory differs; missing=$missing; extra=$extra");
        }
        $files = $this->manifest($directory.'/manifest.json');
        foreach ($files as $name => $expectedDimensions) {
            $file = basename($name);
            $data = AssetFiles::read($directory.'/'.$name);
            $dimensions = match (pathinfo($name, PATHINFO_EXTENSION)) {
                'svg'   => SvgDimensions::read($data, $file, self::APPROVED_COLORS),
                'png'   => ImageDimensions::png($data, $file),
                'ico'   => ImageDimensions::icon($data, $file),
                default => throw new RuntimeException("Unsupported identity asset format: $name"),
            };
            if ($dimensions !== $expectedDimensions) {
                $actual = $this->display($dimensions);
                $expected = $this->display($expectedDimensions);
                throw new RuntimeException("Manifest dimensions disagree for $name: $actual != $expected");
            }
        }
    }

    /**
     * Checks manifest structure and palette and returns the listed dimensions
     *
     * @return array<string, mixed>
     */
    private function manifest(string $path): array
    {
        try {
            $manifest = json_decode(AssetFiles::read($path), flags: JSON_THROW_ON_ERROR);
        } catch (JsonException | RuntimeException $error) {
            throw new RuntimeException('Identity manifest is malformed: '.$error->getMessage(), previous: $error);
        }
        if (!$manifest instanceof stdClass || ($manifest->schema ?? null) !== 1) {
            throw new RuntimeException('Identity manifest schema must be 1');
        }
        if (($manifest->source ?? null) !== AssetFiles::SOURCE) {
            throw new RuntimeException('Identity manifest must name the editable source');
        }
        if (($manifest->generator ?? null) !== AssetFiles::GENERATOR) {
            throw new RuntimeException('Identity manifest must name the repository generator');
        }
        if (!($manifest->files ?? null) instanceof stdClass) {
            throw new RuntimeException('Identity manifest inventory differs from committed assets');
        }
        $files = get_object_vars($manifest->files);
        $names = array_keys($files);
        sort($names, SORT_STRING);
        if ($names !== self::EXPECTED_FILES) {
            throw new RuntimeException('Identity manifest inventory differs from committed assets');
        }
        if (!($manifest->palette ?? null) instanceof stdClass) {
            throw new RuntimeException('Identity manifest contains an unapproved palette');
        }
        $palette = get_object_vars($manifest->palette);
        foreach ($palette as $color) {
            if (!in_array($color, self::APPROVED_COLORS, true)) {
                throw new RuntimeException('Identity manifest contains an unapproved palette');
            }
        }
        $this->validateContrast($palette);

        return $files;
    }

    /**
     * Checks the original role-specific contrast thresholds
     *
     * @param array<string, string> $palette
     */
    private function validateContrast(array $palette): void
    {
        $required = [
            ['structure_light', 'canvas_light', 7.0],
            ['steel_light', 'canvas_light', 3.0],
            ['kiln_light', 'canvas_light', 4.5],
            ['structure_dark', 'canvas_dark', 7.0],
            ['steel_dark', 'canvas_dark', 3.0],
            ['kiln_dark', 'canvas_dark', 4.5]
        ];
        foreach ($required as [$foreground, $background, $minimum]) {
            foreach ([$foreground, $background] as $role) {
                if (!isset($palette[$role])) {
                    throw new RuntimeException("Identity manifest palette is missing $role");
                }
            }
            $first = $this->luminance($palette[$foreground]);
            $second = $this->luminance($palette[$background]);
            $ratio = (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
            if ($ratio < $minimum) {
                $message = sprintf(
                    'Palette contrast fails for %s on %s: %.2F:1 is below %.1F:1',
                    $foreground,
                    $background,
                    $ratio,
                    $minimum
                );
                throw new RuntimeException($message);
            }
        }
    }

    /**
     * Returns the relative luminance of an approved sRGB color
     */
    private function luminance(string $color): float
    {
        $linear = [];
        foreach ([1, 3, 5] as $offset) {
            $channel = hexdec(substr($color, $offset, 2)) / 255;
            $linear[] = $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    /**
     * Formats diagnostic data even when a directory entry is not UTF-8
     */
    private function display(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    }
}
