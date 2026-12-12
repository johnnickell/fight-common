<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Planning;

/**
 * Class PlanningFiles
 */
final readonly class PlanningFiles
{
    /**
     * @var array<string, string>
     */
    private array $sources;

    /**
     * Constructs PlanningFiles
     *
     * The optional moves and rewrites describe the proposed archive.
     *
     * @phpstan-param array<string, string> $moves
     * @phpstan-param array<string, string> $rewrites
     */
    public function __construct(private array $moves = [], private array $rewrites = [])
    {
        $this->sources = array_flip($moves);
    }

    /**
     * Resolves a link or a prospective path in a not-yet-created archive directory
     */
    public static function normalize(string $path): string
    {
        $resolved = realpath($path);
        if ($resolved !== false) {
            return $resolved;
        }
        $parent = self::normalize(dirname($path));

        return match (basename($path)) {
            '.' => $parent,
            '..' => dirname($parent),
            default => rtrim($parent, '/').'/'.basename($path),
        };
    }

    /**
     * Lists Markdown at its resulting paths
     *
     * @phpstan-return list<string>
     */
    public function paths(string $directory, string $prefix = ''): array
    {
        $paths = Markdown::paths($directory, $prefix);
        foreach ($paths as &$path) {
            $path = $this->moves[$path] ?? $path;
        }
        unset($path);
        if ($this->moves !== []) {
            sort($paths, SORT_STRING);
        }

        return $paths;
    }

    /**
     * Reads the resulting Markdown text
     */
    public function read(string $path): string
    {
        return $this->rewrites[$path] ?? Markdown::read($this->sources[$path] ?? $path);
    }

    /**
     * Resolves an existing file or directory after the proposed moves
     */
    public function resolve(string $path): string|false
    {
        if ($this->moves === []) {
            return realpath($path);
        }
        $normalized = self::normalize($path);
        if (isset($this->moves[$normalized])) {
            return false;
        }

        return isset($this->sources[$normalized]) ? $normalized : realpath($path);
    }

    /**
     * Reports whether the resulting path refers to a file
     */
    public function isFile(string $path): bool
    {
        $resolved = $this->resolve($path);

        return $resolved !== false && is_file($this->sources[$resolved] ?? $resolved);
    }

    /**
     * Checks the actual file for a requested planning write
     */
    public function canWrite(string $path, string $planning): bool
    {
        $source = realpath($this->sources[$path] ?? $path);

        return $source !== false && str_starts_with($source, $planning.'/') && is_writable($source);
    }
}
