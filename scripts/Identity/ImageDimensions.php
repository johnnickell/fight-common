<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Identity;

use RuntimeException;

/**
 * Class ImageDimensions
 */
final class ImageDimensions
{
    /**
     * Checks PNG structure, CRCs and encoding and returns its dimensions
     *
     * @return array{int, int}
     */
    public static function png(string $data, string $name): array
    {
        if (!str_starts_with($data, AssetFiles::PNG_SIGNATURE)) {
            throw new RuntimeException("Invalid PNG signature in $name");
        }
        $foundHeader = false;
        $foundEnd = false;
        $width = 0;
        $height = 0;
        $size = strlen($data);
        for ($offset = 8; $offset < $size;) {
            if ($offset + 12 > $size) {
                throw new RuntimeException("Truncated PNG chunk in $name");
            }
            $length = (int) unpack('N', $data, $offset)[1];
            if ($offset + 12 + $length > $size) {
                throw new RuntimeException("Truncated PNG chunk in $name");
            }
            $kind = substr($data, $offset + 4, 4);
            $payload = substr($data, $offset + 8, $length);
            $checksum = substr($data, $offset + 8 + $length, 4);
            if ($checksum !== pack('N', crc32($kind.$payload))) {
                throw new RuntimeException("Invalid PNG checksum in $name");
            }
            $offset += 12 + $length;
            if ($kind === 'IHDR') {
                if ($length !== 13) {
                    throw new RuntimeException("Invalid PNG header in $name");
                }
                if (substr($payload, 8) !== "\x08\x02\x00\x00\x00") {
                    throw new RuntimeException("Unexpected PNG encoding in $name");
                }
                $header = unpack('Nwidth/Nheight', $payload);
                $width = (int) $header['width'];
                $height = (int) $header['height'];
                $foundHeader = true;
            } elseif ($kind === 'IEND') {
                $foundEnd = true;
                if ($offset !== $size) {
                    throw new RuntimeException("Trailing PNG content in $name");
                }
            } elseif ($kind !== 'IDAT') {
                throw new RuntimeException("Unexpected PNG metadata in $name");
            }
        }
        if (!$foundHeader || !$foundEnd || $width <= 0 || $height <= 0) {
            throw new RuntimeException("Incomplete PNG in $name");
        }

        return [$width, $height];
    }

    /**
     * Checks the ICO directory and its two embedded PNG images
     *
     * @return list<array{int, int}>
     */
    public static function icon(string $data, string $name): array
    {
        if (strlen($data) < 38) {
            throw new RuntimeException("Truncated icon in $name");
        }
        if (substr($data, 0, 6) !== pack('vvv', 0, 1, 2)) {
            throw new RuntimeException("Icon must contain exactly 16px and 32px images in $name");
        }
        $dimensions = [];
        foreach ([6, 22] as $entryOffset) {
            $entry = unpack('Cwidth/Cheight/Ccolors/Creserved/vplanes/vdepth/Vsize/Voffset', $data, $entryOffset);
            $width = $entry['width'] ?: 256;
            $height = $entry['height'] ?: 256;
            if (
                $entry['colors'] !== 0 || $entry['reserved'] !== 0
                || $entry['planes'] !== 1 || $entry['depth'] !== 32
            ) {
                throw new RuntimeException("Invalid icon directory entry in $name");
            }
            $payload = substr($data, (int) $entry['offset'], (int) $entry['size']);
            if (self::png($payload, $name) !== [$width, $height]) {
                throw new RuntimeException("Icon directory dimensions disagree with embedded PNG in $name");
            }
            $dimensions[] = [$width, $height];
        }
        if ($dimensions !== [[16, 16], [32, 32]]) {
            throw new RuntimeException("Icon must contain exactly 16px and 32px images in $name");
        }

        return $dimensions;
    }
}
