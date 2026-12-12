<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\DocsArtifact;

use DOMDocument;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use stdClass;

/**
 * Class Artifact
 *
 * @phpstan-type UrlParts array{scheme?: string, host?: string, port?: int, user?: string, pass?: string,
 *     path?: string, query?: string, fragment?: string}
 */
final readonly class Artifact
{
    public const string ROOT = 'https://johnnickell.github.io/fight-common/';

    private string $directory;

    /**
     * Constructs Artifact
     */
    public function __construct(string $directory)
    {
        $input = rtrim($directory, '/');
        while (str_ends_with($input, '/.')) {
            $input = rtrim(substr($input, 0, -2), '/');
        }
        $resolved = realpath($directory);
        if ($resolved === false || !is_dir($directory) || is_link($input)) {
            throw new RuntimeException("Generated site directory is missing or unsafe: $directory");
        }
        $this->directory = rtrim($resolved, '/');
    }

    /**
     * Parses a JSON object without conflating arrays and objects
     */
    public static function jsonObject(string $source, string $description): stdClass
    {
        try {
            $value = json_decode($source, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new RuntimeException(
                $description.' is malformed: '.$jsonException->getMessage(),
                previous: $jsonException
            );
        }
        if (!$value instanceof stdClass) {
            throw new RuntimeException($description.' is malformed: expected a JSON object');
        }

        return $value;
    }

    /**
     * Parses a URL without rewriting its encoded path or fragment
     *
     * @phpstan-return UrlParts
     */
    public static function urlParts(string $url): array
    {
        $parts = parse_url(str_replace(["\r", "\n", "\t"], '', ltrim($url, "\x00..\x20")));
        if ($parts === false || str_contains($url, "\0")) {
            throw new RuntimeException("Generated artifact contains malformed URL: $url");
        }

        return $parts;
    }

    /**
     * Returns the normalized scheme and original authority used to match published routes
     *
     * @phpstan-param UrlParts $parts
     */
    public static function origin(array $parts): string
    {
        $authority = $parts['host'] ?? '';
        if (isset($parts['port'])) {
            $authority .= ':'.$parts['port'];
        }
        if (isset($parts['user'])) {
            $credentials = $parts['user'].(isset($parts['pass']) ? ':'.$parts['pass'] : '');
            $authority = "$credentials@$authority";
        }

        return strtolower($parts['scheme'] ?? '').'://'.$authority;
    }

    /**
     * Returns artifact paths after checking for unsafe entries
     *
     * @return list<string>
     */
    public function files(): array
    {
        $files = [];
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->directory.'/', RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($entries as $entry) {
            $relative = substr($entry->getPathname(), strlen($this->directory) + 1);
            if ($entry->isLink()) {
                throw new RuntimeException("Generated artifact contains symbolic link: $relative");
            }
            if (in_array('overrides', explode('/', $relative), true)) {
                throw new RuntimeException("Generated artifact contains source-only overrides path: $relative");
            }
            if ($entry->isFile()) {
                $files[] = $relative;
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * Returns the physical path for an artifact-relative file
     */
    public function path(string $file): string
    {
        return $this->directory.'/'.$file;
    }

    /**
     * Reads a UTF-8 artifact file
     */
    public function read(string $file): string
    {
        $contents = @file_get_contents($this->path($file));
        if ($contents === false) {
            throw new RuntimeException("Generated artifact cannot read file: $file");
        }
        if (preg_match('//u', $contents) !== 1) {
            throw new RuntimeException("Generated artifact file is not valid UTF-8: $file");
        }

        return $contents;
    }

    /**
     * Parses a JSON object at the requested artifact path
     */
    public function json(string $file, string $description): stdClass
    {
        return self::jsonObject($this->read($file), $description);
    }

    /**
     * Parses XML without loading external resources or accepting a document type
     */
    public function xml(string $file, string $description): DOMDocument
    {
        $xml = new DOMDocument();
        $source = $this->read($file);
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (
                $source === '' || str_contains($source, "\0")
                || !$xml->loadXML($source, LIBXML_NONET) || $xml->doctype !== null
            ) {
                throw new RuntimeException("$description is malformed: $file");
            }
            foreach (libxml_get_errors() as $error) {
                if ($error->level >= LIBXML_ERR_ERROR) {
                    throw new RuntimeException("$description is malformed: $file: ".trim($error->message));
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $xml;
    }

    /**
     * Resolves a local reference after URL decoding and normalizing path components
     *
     * @return array{string, string}|null
     */
    public function reference(string $document, string $url, bool $hyperlink): ?array
    {
        $parsed = self::urlParts($url);
        $scheme = strtolower($parsed['scheme'] ?? '');
        if ($hyperlink && ($scheme !== '' || isset($parsed['host']))) {
            if (!in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
                $scheme = $scheme === '' ? 'protocol-relative' : $scheme;
                $message = 'Generated document uses an unsupported hyperlink scheme';
                throw new RuntimeException("$message: $document: $scheme");
            }
            if (self::origin($parsed) !== 'https://johnnickell.github.io') {
                return null;
            }
        } elseif (!$hyperlink && ($scheme !== '' || isset($parsed['host']))) {
            return null;
        }
        $path = rawurldecode($parsed['path'] ?? '');
        $fragment = rawurldecode($parsed['fragment'] ?? '');
        if ($scheme !== '' || str_starts_with($path, '/')) {
            if (!str_starts_with($path, '/fight-common/')) {
                if ($hyperlink) {
                    $message = 'Generated document links outside production docs base';
                    throw new RuntimeException("$message: $document: $url");
                }

                return null;
            }
            $path = substr($path, strlen('/fight-common/'));
            if (str_starts_with($path, '/')) {
                throw self::escapingReference($document, $url, $hyperlink);
            }
        } else {
            if ($path === '' && (!$hyperlink || $fragment === '')) {
                return null;
            }
            $path = dirname($document).'/'.$path;
        }
        $relative = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '.' || $part === '') {
                continue;
            }
            if ($part === '..') {
                if (array_pop($relative) === null) {
                    throw self::escapingReference($document, $url, $hyperlink);
                }
                continue;
            }
            $relative[] = $part;
        }
        $target = implode('/', $relative);
        if ($hyperlink && is_dir($this->path($target))) {
            $target = $target === '' ? 'index.html' : $target.'/index.html';
        }

        return [$target, $fragment];
    }

    /**
     * Creates the diagnostic for a reference that escapes the artifact
     */
    private static function escapingReference(string $document, string $url, bool $hyperlink): RuntimeException
    {
        $description = 'Static asset escapes the artifact';
        if ($hyperlink) {
            $description = "Generated document link escapes the artifact: $document";
        }

        return new RuntimeException("$description: $url");
    }
}
