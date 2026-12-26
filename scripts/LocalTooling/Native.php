<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use Closure;
use RuntimeException;

/**
 * Class Native
 */
final class Native
{
    /**
     * Requires an observed precondition before continuing
     *
     * @phpstan-assert true $condition
     */
    public static function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    /**
     * Runs a native command and returns its actual exit status
     *
     * @phpstan-param non-empty-list<string> $command
     * @phpstan-param array<string, string>|null $environment
     * @phpstan-param resource|null $output
     * @phpstan-param resource|null $lock
     * @phpstan-param resource|null $log
     * @phpstan-param resource|null $errors
     */
    public static function status(
        array $command,
        string $directory,
        ?array $environment = null,
        ?int $timeout = null,
        mixed $output = null,
        bool $detached = false,
        mixed $lock = null,
        mixed $log = null,
        bool $pending = false,
        mixed $errors = null,
        bool $noInput = false
    ): int {
        $descriptors = $noInput ? [0 => ['file', '/dev/null', 'r']] : [];
        if ($output !== null) {
            $descriptors[1] = $output;
            $descriptors[2] = $errors ?? ['file', '/dev/null', 'w'];
        }
        if ($log !== null) {
            $descriptors[1] = ['pipe', 'w'];
            $descriptors[2] = ['redirect', 1];
        }
        if ($lock !== null) {
            $descriptors[3] = $lock;
        }
        $prefix = array_slice($command, 0, 3);
        if ($detached) {
            $ini = php_ini_loaded_file() === false && php_ini_scanned_files() === false ? ['-n'] : [];
            $mode = $pending ? 'pending' : 'plain';
            $command = [PHP_BINARY, ...$ini, '-f', __DIR__.'/child.php', '--', $mode, ...$command];
        }
        $process = @proc_open($command, $descriptors, $pipes, $directory, $environment);
        if ($process === false && $pending) {
            // No client process was created.
            self::unlink($directory.'/'.Admission::PENDING);
        }
        self::require($process !== false, 'Could not launch: '.implode(' ', $prefix));
        $pipe = $pipes[1] ?? null;
        if ($pipe !== null) {
            stream_set_blocking($pipe, false);
        }
        $started = hrtime(true);
        try {
            do {
                if ($pipe !== null && $log !== null) {
                    self::drainLog($pipe, $log);
                }
                $status = proc_get_status($process);
                if ($status['running'] && $timeout !== null && hrtime(true) - $started >= $timeout * 1_000_000_000) {
                    proc_terminate($process, SIGKILL);
                    throw new RuntimeException('Command timed out: '.implode(' ', $prefix));
                }
                if ($status['running']) {
                    usleep(20_000);
                }
            } while ($status['running']);
            if ($pipe !== null && $log !== null) {
                stream_set_blocking($pipe, true);
                self::drainLog($pipe, $log);
                self::require(feof($pipe), 'Could not finish reading build output');
            }
        } finally {
            if ($pipe !== null) {
                fclose($pipe);
            }
            proc_close($process);
        }

        return $status['signaled'] ? 128 + $status['termsig'] : $status['exitcode'];
    }

    /**
     * Runs a command with a bounded wait and safe diagnostics
     *
     * @phpstan-param non-empty-list<string> $command
     * @phpstan-param array<string, string>|null $environment
     */
    public static function run(
        array $command,
        string $directory,
        ?array $environment = null,
        bool $capture = false,
        int $timeout = 1800
    ): string {
        $output = null;
        if ($capture) {
            $output = @tmpfile();
            self::require($output !== false, 'Cannot capture command output');
        }
        try {
            $status = self::status($command, $directory, $environment, $timeout, $output);
            $label = implode(' ', array_slice($command, 0, 3));
            self::require($status === 0, 'Command failed (exit '.$status.'): '.$label);
            if ($output === null) {
                return '';
            }
            rewind($output);
            $text = stream_get_contents($output);
            self::require($text !== false, 'Cannot read command output');

            // Do not strip NUL separators or leading/trailing spaces in filesystem names.
            return rtrim($text, "\r\n");
        } finally {
            if ($output !== null) {
                fclose($output);
            }
        }
    }

    /**
     * Returns a noninteractive command result and captured diagnostics
     *
     * @phpstan-param non-empty-list<string> $command
     *
     * @return array{int, string, string}
     */
    public static function observe(array $command, string $directory, int $timeout): array
    {
        $output = @tmpfile();
        self::require($output !== false, 'Cannot capture command output');
        try {
            $errors = @tmpfile();
            self::require($errors !== false, 'Cannot capture command diagnostics');
            try {
                $status = self::status(
                    $command,
                    $directory,
                    timeout: $timeout,
                    output: $output,
                    errors: $errors,
                    noInput: true
                );
                rewind($output);
                rewind($errors);
                $text = stream_get_contents($output);
                $diagnostics = stream_get_contents($errors);
                self::require($text !== false && $diagnostics !== false, 'Cannot read command result');

                return [$status, $text, $diagnostics];
            } finally {
                fclose($errors);
            }
        } finally {
            fclose($output);
        }
    }

    /**
     * Encodes structured native evidence
     */
    public static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Decodes a JSON object or list for native adapters
     *
     * @return array<mixed>
     */
    public static function decode(string $content): array
    {
        $value = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        self::require(is_array($value), 'Expected a JSON object or list');

        return $value;
    }

    /**
     * Reads structured command output without emitting private settings
     *
     * @phpstan-param non-empty-list<string> $command
     * @phpstan-param array<string, string>|null $environment
     *
     * @return array<mixed>
     */
    public static function query(array $command, string $directory, ?array $environment = null): array
    {
        return self::decode(self::run($command, $directory, $environment, capture: true));
    }

    /**
     * Reads a required file
     */
    public static function read(string $path): string
    {
        $content = @file_get_contents($path);
        self::require($content !== false, 'Cannot read '.$path);

        return $content;
    }

    /**
     * Resolves an existing path or its nearest existing parent
     */
    public static function physical(string $path): string
    {
        $resolved = realpath($path);
        if ($resolved !== false) {
            return $resolved;
        }
        self::require(str_starts_with($path, '/') && !is_link($path), 'Cannot resolve '.$path);
        $parent = dirname($path);
        self::require($parent !== $path, 'Cannot resolve '.$path);
        $base = self::physical($parent);

        return match (basename($path)) {
            '.'     => $base,
            '..'    => dirname($base),
            default => rtrim($base, '/').'/'.basename($path)
        };
    }

    /**
     * Tests physical path containment at a component boundary
     */
    public static function contains(string $base, string $path): bool
    {
        return $path === $base || str_starts_with($path, rtrim($base, '/').'/');
    }

    /**
     * Creates an owned directory if it does not exist
     */
    public static function directory(string $path, int $mode = 0700): void
    {
        self::require(is_dir($path) || @mkdir($path, $mode, true) || is_dir($path), 'Cannot create '.$path);
    }

    /**
     * Removes only the named file if present
     */
    public static function unlink(string $path): void
    {
        clearstatcache(true, $path);
        self::require(@unlink($path) || (!file_exists($path) && !is_link($path)), 'Cannot remove '.$path);
    }

    /**
     * Replaces private state atomically after staging completes
     *
     * @phpstan-param (Closure(string): void)|null $beforeReplace
     */
    public static function privateFile(
        string $path,
        string $content,
        ?Closure $beforeReplace = null,
        ?string $stagingDirectory = null
    ): void {
        self::require(!is_link($path), 'Refusing aliased state: '.$path);
        $directory = dirname($path);
        self::directory($directory);
        $prefix = '.'.basename($path).'.';
        if ($stagingDirectory !== null) {
            $stage = @stat($stagingDirectory);
            $destination = @stat($directory);
            self::require(
                $stage !== false && $destination !== false && $stage['dev'] === $destination['dev'],
                'Cannot stage private state on a different or unavailable filesystem: '.$path
            );
            $prefix = '.'.basename($directory).$prefix;
        }
        $stagingDirectory ??= $directory;
        $temporary = @tempnam($stagingDirectory, $prefix);
        self::require($temporary !== false, 'Cannot stage '.$path);
        try {
            self::require(dirname($temporary) === $stagingDirectory, 'Cannot stage '.$path);
            self::require(@chmod($temporary, 0600), 'Cannot protect '.$path);
            self::require(@file_put_contents($temporary, $content) === strlen($content), 'Cannot write '.$path);
            if ($beforeReplace !== null) {
                $beforeReplace($temporary);
            }
            self::require(@rename($temporary, $path), 'Cannot replace '.$path);
        } finally {
            @unlink($temporary);
        }
    }

    /**
     * Writes available output to the terminal and the original build log
     *
     * @phpstan-param resource $pipe
     * @phpstan-param resource $log
     */
    private static function drainLog(mixed $pipe, mixed $log): void
    {
        while (($chunk = fread($pipe, 8192)) !== false && $chunk !== '') {
            // A closed output consumer must not prevent recording the gate's actual exit.
            @fwrite(STDOUT, $chunk);
            self::require(fwrite($log, $chunk) === strlen($chunk), 'Cannot record build output');
        }
    }
}
