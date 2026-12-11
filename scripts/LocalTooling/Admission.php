<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use Closure;

/**
 * Class Admission
 */
final class Admission
{
    public const string PENDING = 'var/build.pending';

    /**
     * Acquires checkout admission while any detached writer drains
     *
     * @phpstan-param Closure(resource, Closure(): void): int $operation
     */
    public static function run(string $root, Closure $operation): int
    {
        Native::require(Native::physical($root.'/var') === $root.'/var', 'Checkout lock directory alias refused');
        Native::directory($root.'/var');
        $path = $root.'/var/build.lock';
        Native::require(!is_link($path), 'Checkout lock alias refused');
        $lock = @fopen($path, 'a');
        Native::require($lock !== false, 'Cannot open checkout lock');
        try {
            Native::require(
                flock($lock, LOCK_EX | LOCK_NB),
                'Another build or quality command owns this checkout; retry once it exits'
            );
            $marker = $root.'/'.self::PENDING;
            Native::require(
                !file_exists($marker) && !is_link($marker),
                'Previous Docker work may still own this checkout; see var/build.pending and Local Tooling'
            );
            $interrupted = false;
            $previous = [];
            $asynchronous = pcntl_async_signals(true);
            foreach ([SIGINT, SIGHUP, SIGTERM] as $signal) {
                $previous[$signal] = pcntl_signal_get_handler($signal);
                pcntl_signal($signal, static function () use (&$interrupted): void {
                    $interrupted = true;
                });
            }
            try {
                return $operation($lock, static function () use (&$interrupted): void {
                    Native::require(!$interrupted, 'Interrupted; the current build step has returned');
                });
            } finally {
                foreach ($previous as $signal => $handler) {
                    pcntl_signal($signal, $handler);
                }
                pcntl_async_signals($asynchronous);
            }
        } finally {
            // Close only our descriptor. An inherited descriptor can still own the lock.
            fclose($lock);
        }
    }

    /**
     * Records the hold at dispatch and clears it only on positive completion
     *
     * @phpstan-param non-empty-list<string> $command
     * @phpstan-param array<string, string>|null $environment
     */
    public static function dockerPhase(
        string $root,
        string $phase,
        array $command,
        ?array $environment = null,
        bool $containerCompletion = false,
        ?int $timeout = null
    ): int {
        $marker = $root.'/'.self::PENDING;
        Native::require(
            Native::physical(dirname($marker)) === dirname($marker),
            'Checkout marker directory alias refused'
        );
        $pending = @fopen($marker, 'x');
        Native::require($pending !== false, 'Docker dispatch held; see var/build.pending');
        try {
            Native::require(fwrite($pending, $phase.PHP_EOL) === strlen($phase) + 1, 'Cannot record Docker dispatch');
        } finally {
            fclose($pending);
        }
        $status = Native::status($command, $root, $environment, $timeout, detached: true, pending: true);
        if ($status === 0) {
            if (!$containerCompletion) {
                Native::unlink($marker);
            }
            clearstatcache(true, $marker);
            Native::require(
                !file_exists($marker) && !is_link($marker),
                'Missing Docker completion; see var/build.pending'
            );
        }

        return $status;
    }
}
