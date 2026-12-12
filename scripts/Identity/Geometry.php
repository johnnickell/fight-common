<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Identity;

use DomainException;

/**
 * Class Geometry
 */
final class Geometry
{
    /**
     * Returns whitespace-separated values
     *
     * @return list<string>
     */
    public static function words(string $value): array
    {
        return preg_split('/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Parses finite polygon coordinates
     *
     * @return list<array{float, float}>
     */
    public static function polygon(string $value): array
    {
        $points = [];
        foreach (self::words($value) as $pair) {
            $coordinates = explode(',', $pair);
            if (count($coordinates) !== 2 || !is_numeric($coordinates[0]) || !is_numeric($coordinates[1])) {
                throw new DomainException('Invalid polygon coordinate pair');
            }
            $point = [(float) $coordinates[0], (float) $coordinates[1]];
            if (!is_finite($point[0]) || !is_finite($point[1])) {
                throw new DomainException('Polygon coordinates must be finite');
            }
            $points[] = $point;
        }
        if (count($points) < 3) {
            throw new DomainException('Polygon must contain at least three points');
        }

        return $points;
    }

    /**
     * Parses closed polygonal contours using absolute M, L, and Z commands
     *
     * @return list<list<array{float, float}>>
     */
    public static function path(string $value): array
    {
        if ($value === '' || preg_match('/[^MLZ0-9.,+\-\s]/u', $value) !== 0) {
            throw new DomainException('Paths must use absolute M, L, and Z commands only');
        }
        preg_match_all('/[MLZ]|[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)/', $value, $matches);
        $tokens = $matches[0];
        $contours = [];
        $current = [];
        $command = '';
        for ($index = 0; $index < count($tokens); $index++) {
            $token = $tokens[$index];
            if ($token === 'M') {
                if ($current !== [] || $command !== '' || !isset($tokens[$index + 2])) {
                    throw new DomainException('Every contour must close with Z before the next M');
                }
                $command = 'M';
                continue;
            }
            if ($token === 'L') {
                if ($current === [] || $command === 'L' || !isset($tokens[$index + 2])) {
                    throw new DomainException('L must follow a contour point and precede a coordinate pair');
                }
                $command = 'L';
                continue;
            }
            if ($token === 'Z') {
                if ($command !== '' || count($current) < 3) {
                    throw new DomainException('Z must close a polygonal contour with at least three points');
                }
                $contours[] = $current;
                $current = [];
                continue;
            }
            if ($current === [] && $command !== 'M') {
                throw new DomainException('Every contour must begin with M');
            }
            $y = $tokens[++$index] ?? '';
            if (!is_numeric($y)) {
                throw new DomainException('Path coordinates must occur in finite pairs');
            }
            $point = [(float) $token, (float) $y];
            if (!is_finite($point[0]) || !is_finite($point[1])) {
                throw new DomainException('Path coordinates must be finite');
            }
            $current[] = $point;
            $command = '';
        }
        if ($current !== [] || $command !== '' || $contours === []) {
            throw new DomainException('Every contour must explicitly close with Z');
        }

        return $contours;
    }
}
