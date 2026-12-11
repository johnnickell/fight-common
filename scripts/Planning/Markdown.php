<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Planning;

use RuntimeException;
use UnexpectedValueException;

/**
 * Class Markdown
 */
final readonly class Markdown
{
    public const string LINK = '~!?\[[^\]]*\]\(([^\s)]+)\)~u';
    public const string MAP_LABEL = '~^\*\*Label:\*\*.*wayfinder:map~m';

    /**
     * Reads UTF-8 Markdown with the baseline's universal newline handling
     */
    public static function read(string $path): string
    {
        $text = file_get_contents($path);
        if ($text === false || preg_match('//u', $text) !== 1) {
            throw new RuntimeException('Cannot read UTF-8 Markdown: '.$path);
        }

        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * Lists Markdown files without descending into symlinked directories
     *
     * @phpstan-return list<string>
     */
    public static function paths(string $directory, string $prefix = ''): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $names = scandir($directory);
        if ($names === false) {
            throw new RuntimeException('Cannot list Markdown: '.$directory);
        }

        $paths = [];
        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $directory.'/'.$name;
            if (is_dir($path) && !is_link($path)) {
                array_push($paths, ...self::paths($path, $prefix));
            } elseif (str_starts_with($name, $prefix) && str_ends_with($name, '.md')) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * Returns a record header and body
     *
     * @phpstan-return array{string, string}
     */
    public static function splitHeader(string $text): array
    {
        $parts = explode("\n---\n", substr($text, 4), 2);
        if (!str_starts_with($text, "---\n") || !isset($parts[1])) {
            throw new UnexpectedValueException('missing frontmatter');
        }

        return [$parts[0], $parts[1]];
    }

    /**
     * Returns the fields of a record
     *
     * @phpstan-return array<string, string>
     */
    public static function frontmatter(string $path): array
    {
        [$header] = self::splitHeader(self::read($path));
        $fields = [];
        $lines  = preg_split('/[\n\v\f\x{1c}-\x{1e}\x{85}\x{2028}\x{2029}]/u', $header) ?: [];
        if (end($lines) === '') {
            array_pop($lines);
        }
        foreach ($lines as $line) {
            $parts = explode(':', $line, 2);
            $key   = self::trim($parts[0]);
            if (!isset($parts[1]) || isset($fields[$key])) {
                throw new UnexpectedValueException('invalid or duplicate frontmatter field: '.$line);
            }
            $fields[$key] = self::trim($parts[1]);
        }

        return $fields;
    }

    /**
     * Removes surrounding whitespace from Markdown metadata
     */
    public static function trim(string $value): string
    {
        return preg_replace('/^[\s\x{1c}-\x{1f}]+|[\s\x{1c}-\x{1f}]+$/u', '', $value) ?? $value;
    }

    /**
     * Returns an inline Wayfinder field
     */
    public static function metadata(string $text, string $field): string
    {
        preg_match('~^\*\*'.preg_quote($field, '~').':\*\*\s*(.*?)$~mu', $text, $matches);

        return self::trim($matches[1] ?? '');
    }

    /**
     * Returns the linked destinations in order of appearance
     *
     * @phpstan-return list<string>
     */
    public static function links(string $text): array
    {
        preg_match_all(self::LINK, $text, $matches);

        return $matches[1];
    }

    /**
     * Formats a Markdown table cell
     */
    public static function cell(string $value): string
    {
        return $value === '' ? '—' : str_replace(['|', "\n"], ['&#124;', ' '], $value);
    }

    /**
     * Creates a relative link without resolving the displayed file path
     */
    public static function linked(string $source, string $target, string $label): string
    {
        $from = explode('/', dirname($source));
        $to   = explode('/', $target);
        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            array_shift($from);
            array_shift($to);
        }

        return '['.self::cell($label).']('.str_repeat('../', count($from)).implode('/', $to).')';
    }

    /**
     * Renders a generated table
     *
     * @phpstan-param non-empty-list<string> $headers
     * @phpstan-param list<list<string>>      $rows
     */
    public static function table(array $headers, array $rows): string
    {
        if ($rows === []) {
            $rows[] = ['None', ...array_fill(0, count($headers) - 1, '—')];
        }
        $lines = ['| '.implode(' | ', $headers).' |', '|'.str_repeat('---|', count($headers))];
        foreach ($rows as $row) {
            $lines[] = '| '.implode(' | ', $row).' |';
        }

        return implode("\n", $lines);
    }
}
