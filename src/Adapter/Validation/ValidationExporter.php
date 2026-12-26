<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Validation;

use Closure;
use RuntimeException;

/**
 * Class ValidationExporter
 */
final class ValidationExporter
{
    /**
     * Exports a complete private generation for the supplied Action classes
     *
     * @phpstan-param iterable<class-string> $actions
     *
     * @throws RuntimeException When the declaration or output cannot be published
     */
    public static function export(iterable $actions, string $directory = 'var/storage/validations'): void
    {
        $files = SchemaProjection::generate($actions);
        $directory = self::outputDirectory($directory);
        $parent = dirname($directory);
        self::requireOperation(
            is_dir($parent) || @mkdir($parent, 0777, true) || is_dir($parent),
            sprintf('Cannot create validation output parent "%s".', $parent)
        );

        self::lock($parent, LOCK_EX, static function () use ($directory, $files): void {
            self::publish($directory, $files, self::files($directory));
        });
    }

    /**
     * Reports missing, stale or extra form files without writing to disk
     *
     * @phpstan-param iterable<class-string> $actions
     *
     * @throws RuntimeException When the output differs from the expected generation
     */
    public static function check(iterable $actions, string $directory = 'var/storage/validations'): void
    {
        $expected = SchemaProjection::generate($actions);
        $directory = self::outputDirectory($directory);
        $parent = dirname($directory);
        if (!is_dir($parent)) {
            throw new RuntimeException(
                sprintf('Missing validation output directory "%s". Run export.', $directory)
            );
        }

        self::lock($parent, LOCK_SH, static function () use ($directory, $expected): void {
            $actual = self::files($directory);
            if ($actual === null) {
                throw new RuntimeException(
                    sprintf('Missing validation output directory "%s". Run export.', $directory)
                );
            }

            $differences = [];
            foreach ($expected as $file => $contents) {
                if (!in_array($file, $actual, true)) {
                    $differences[] = 'missing '.$file;
                } elseif (@file_get_contents($directory.'/'.$file) !== $contents) {
                    $differences[] = 'stale '.$file;
                }
            }
            foreach (array_diff($actual, array_keys($expected)) as $file) {
                $differences[] = 'extra '.$file;
            }
            if ($differences !== []) {
                throw new RuntimeException('Validation output differs: '.implode(', ', $differences).'. Run export.');
            }
        });
    }

    /**
     * Gets the path of a dedicated output directory
     */
    private static function outputDirectory(string $directory): string
    {
        $directory = rtrim($directory, '/');
        if (in_array(basename($directory), ['', '.', '..'], true)) {
            throw new RuntimeException('Choose a dedicated validation output directory.');
        }

        return $directory;
    }

    /**
     * Synchronizes exporter operations without creating anything during a check
     *
     * @phpstan-param Closure(): void $operation
     */
    private static function lock(string $parent, int $mode, Closure $operation): void
    {
        $handle = @fopen($parent, 'rb');
        self::requireOperation($handle !== false, sprintf('Cannot open validation output parent "%s".', $parent));
        try {
            self::requireOperation(
                @flock($handle, $mode),
                sprintf('Cannot lock validation output parent "%s".', $parent)
            );
            clearstatcache();
            $operation();
        } finally {
            fclose($handle);
        }
    }

    /**
     * Lists managed files in an existing dedicated directory
     *
     * @return list<string>|null
     */
    private static function files(string $directory): ?array
    {
        if (is_link($directory) || (file_exists($directory) && !is_dir($directory))) {
            throw new RuntimeException(sprintf('Validation output "%s" must be a directory.', $directory));
        }
        if (!is_dir($directory)) {
            return null;
        }

        $entries = @scandir($directory);
        self::requireOperation($entries !== false, sprintf('Cannot list validation output "%s".', $directory));
        $files = [];
        foreach (array_diff($entries, ['.', '..']) as $file) {
            $path = $directory.'/'.$file;
            if (
                !str_ends_with($file, SchemaProjection::FILE_SUFFIX)
                || !SchemaProjection::identifier(substr($file, 0, -strlen(SchemaProjection::FILE_SUFFIX)))
                || is_link($path) || !is_file($path)
            ) {
                throw new RuntimeException(sprintf('Unexpected file "%s" in dedicated validation output.', $path));
            }
            $files[] = $file;
        }

        return $files;
    }

    /**
     * Stages all files before replacing the previous generation
     *
     * @phpstan-param array<string, string> $files
     * @phpstan-param list<string>|null $previousFiles
     */
    private static function publish(string $directory, array $files, ?array $previousFiles): void
    {
        $stage = dirname($directory).'/.validation-'.bin2hex(random_bytes(8));
        self::requireOperation(@mkdir($stage), sprintf('Cannot stage validation output beside "%s".', $directory));

        $backup = $stage.'.previous';
        try {
            foreach ($files as $file => $contents) {
                self::requireOperation(
                    @file_put_contents($stage.'/'.$file, $contents) === strlen($contents),
                    sprintf('Cannot write validation file "%s".', $file)
                );
            }

            if ($previousFiles !== null) {
                self::requireOperation(
                    @rename($directory, $backup),
                    sprintf('Cannot move previous validation output "%s".', $directory)
                );
            }
            self::requireOperation(@rename($stage, $directory), sprintf('Cannot publish output "%s".', $directory));
        } finally {
            self::discard($stage, array_keys($files));
            if ($previousFiles !== null && is_dir($backup)) {
                self::requireOperation(
                    is_dir($directory) || @rename($backup, $directory),
                    sprintf('Previous validation output remains at "%s".', $backup)
                );
                self::discard($backup, $previousFiles);
            }
        }
    }

    /**
     * Reports a filesystem operation failure
     *
     * @phpstan-assert true $succeeded
     */
    private static function requireOperation(bool $succeeded, string $message): void
    {
        if (!$succeeded) {
            throw new RuntimeException($message);
        }
    }

    /**
     * Removes temporary artifacts owned by this export
     *
     * @phpstan-param list<string> $files
     */
    private static function discard(string $directory, array $files): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach ($files as $file) {
            @unlink($directory.'/'.$file);
        }
        @rmdir($directory);
    }
}
