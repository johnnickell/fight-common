<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Readme;

use Dom\HTMLDocument;
use RuntimeException;

/**
 * Class Markdown
 */
final class Markdown
{
    /**
     * Renders Markdown with the same engine and extensions as the original README check
     */
    public static function render(string $path): string
    {
        $process = proc_open(
            ['python', '-m', 'markdown', '-x', 'fenced_code', '-x', 'tables', '-x', 'toc', $path],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes
        );
        if ($process === false) {
            throw new RuntimeException("Could not start Python-Markdown for $path");
        }
        $html = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0 || $html === false) {
            throw new RuntimeException("Could not render Markdown: $path");
        }

        return $html;
    }

    /**
     * Parses rendered HTML as UTF-8 without fetching remote resources
     */
    public static function document(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString('<!doctype html>'.$html, LIBXML_NOERROR, 'UTF-8');
    }

    /**
     * Returns heading IDs assigned by the actual Markdown render
     *
     * @phpstan-return list<string>
     */
    public static function headingIds(HTMLDocument $document): array
    {
        $ids = [];
        foreach ($document->getElementsByTagName('*') as $element) {
            if (preg_match('/^h[1-6]$/', $element->localName) === 1 && $element->id !== '') {
                $ids[] = $element->id;
            }
        }

        return $ids;
    }

    /**
     * Returns a linked Markdown file's rendered heading IDs
     *
     * @phpstan-return list<string>
     */
    public static function fileHeadingIds(string $path): array
    {
        if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['md', 'markdown'], true)) {
            return [];
        }

        return self::headingIds(self::document(self::render($path)));
    }
}
