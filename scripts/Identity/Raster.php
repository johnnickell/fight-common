<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Identity;

use RoundingMode;
use RuntimeException;

/**
 * Class Raster
 *
 * @phpstan-type Point array{float, float}
 * @phpstan-type Shape array{list<list<Point>>, string}
 */
final class Raster
{
    /**
     * Renders RGB PNG bytes using the original 4 × 4 sample grid and even-odd fill
     *
     * @phpstan-param list<Shape> $shapes
     */
    public static function png(int $width, int $height, string $background, array $shapes): string
    {
        $pixels = str_repeat(pack('H*', substr($background, 1)), $width * $height);
        $offsets = [0.125, 0.375, 0.625, 0.875];
        foreach ($shapes as [$contours, $color]) {
            $rgb = pack('H*', substr($color, 1));
            $points = array_merge(...$contours);
            $columns = array_column($points, 0);
            $rows = array_column($points, 1);
            $left = max(0, (int) floor(min($columns)));
            $right = min($width, (int) ceil(max($columns)));
            $top = max(0, (int) floor(min($rows)));
            $bottom = min($height, (int) ceil(max($rows)));
            if ($left >= $right || $top >= $bottom) {
                continue;
            }
            if (
                count($contours) === 1 && count($points) === 4
                && self::integerEdges($columns) && self::integerEdges($rows)
            ) {
                $row = str_repeat($rgb, $right - $left);
                for ($y = $top; $y < $bottom; $y++) {
                    $pixels = substr_replace($pixels, $row, ($y * $width + $left) * 3, strlen($row));
                }
                continue;
            }
            for ($y = $top; $y < $bottom; $y++) {
                for ($x = $left; $x < $right; $x++) {
                    $covered = 0;
                    foreach ($offsets as $dx) {
                        foreach ($offsets as $dy) {
                            $inside = false;
                            foreach ($contours as $contour) {
                                if (self::contains($x + $dx, $y + $dy, $contour)) {
                                    $inside = !$inside;
                                }
                            }
                            $covered += (int) $inside;
                        }
                    }
                    if ($covered === 0) {
                        continue;
                    }
                    $alpha = $covered / 16;
                    $pixel = ($y * $width + $x) * 3;
                    for ($channel = 0; $channel < 3; $channel++) {
                        $backgroundChannel = ord($pixels[$pixel + $channel]);
                        $blended = ord($rgb[$channel]) * $alpha + $backgroundChannel * (1 - $alpha);
                        // Python's round() uses ties-to-even; PHP's default rounds ties away from zero.
                        $pixels[$pixel + $channel] = chr((int) round($blended, 0, RoundingMode::HalfEven));
                    }
                }
            }
        }
        $stride = $width * 3;
        $scanlines = '';
        for ($offset = 0; $offset < strlen($pixels); $offset += $stride) {
            $scanlines .= "\x00".substr($pixels, $offset, $stride);
        }
        // Match Python zlib.compress: PHP's one-shot gzcompress uses memory level 9, not 8.
        $compressor = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9, 'memory' => 8]);
        if ($compressor === false) {
            throw new RuntimeException('Cannot initialize identity PNG compression');
        }
        $compressed = deflate_add($compressor, $scanlines, ZLIB_FINISH);
        if ($compressed === false) {
            throw new RuntimeException('Cannot compress identity PNG scanlines');
        }

        $header = self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0));

        return AssetFiles::PNG_SIGNATURE.$header.self::chunk('IDAT', $compressed).self::chunk('IEND', '');
    }

    /**
     * Creates an ICO directory with embedded PNG images
     *
     * @param array<int, string> $images
     */
    public static function icon(array $images): string
    {
        $directory = pack('vvv', 0, 1, count($images));
        $offset = 6 + 16 * count($images);
        foreach ($images as $size => $data) {
            $directory .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($data), $offset);
            $offset += strlen($data);
        }

        return $directory.implode('', $images);
    }

    /**
     * Checks that all coordinates lie on two distinct integer edges
     *
     * @phpstan-param list<float> $coordinates
     */
    private static function integerEdges(array $coordinates): bool
    {
        $edges = array_unique($coordinates);

        return count($edges) === 2
            && fmod(min($edges), 1.0) === 0.0
            && fmod(max($edges), 1.0) === 0.0;
    }

    /**
     * Checks whether the sample lies inside a contour
     *
     * @phpstan-param list<Point> $contour
     */
    private static function contains(float $x, float $y, array $contour): bool
    {
        $inside = false;
        [$previousX, $previousY] = $contour[count($contour) - 1];
        foreach ($contour as [$currentX, $currentY]) {
            if (($currentY > $y) !== ($previousY > $y)) {
                $crossing = ($previousX - $currentX) * ($y - $currentY) / ($previousY - $currentY) + $currentX;
                if ($x < $crossing) {
                    $inside = !$inside;
                }
            }
            $previousX = $currentX;
            $previousY = $currentY;
        }

        return $inside;
    }

    /**
     * Creates a PNG chunk with its checksum
     */
    private static function chunk(string $kind, string $payload): string
    {
        return pack('N', strlen($payload)).$kind.$payload.pack('N', crc32($kind.$payload));
    }
}
