<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use RuntimeException;

/**
 * Class ReleaseHandoff
 */
final class ReleaseHandoff
{
    /**
     * Creates the final handoff atomically under the destination parent's lock
     *
     * @phpstan-param non-empty-list<string> $checkoutGuard
     */
    public static function place(string $staged, string $destination, array $checkoutGuard): int
    {
        Native::require(
            str_starts_with($staged, '/') && is_dir($staged),
            'Expected an absolute staged handoff directory'
        );
        Native::require(str_starts_with($destination, '/'), 'Expected an absolute handoff destination');
        $checkout = Native::physical('.');
        $parent = dirname($destination);
        // Lock the directory itself so no lock file is left behind or unlinked while a contender waits.
        $lock = @fopen($parent, 'r');
        Native::require($lock !== false, 'Cannot open the handoff parent: '.$parent);
        try {
            Native::require(flock($lock, LOCK_EX), 'Cannot lock the handoff parent: '.$parent);
            self::requireVacant($destination);
            // Copy onto the destination filesystem; only the final rename exposes the handoff.
            $transfer = $parent.'/.certification-'.bin2hex(random_bytes(12));
            Native::require(@mkdir($transfer, 0700), 'Cannot stage the certification handoff at '.$transfer);
            $installed = false;
            try {
                Native::run(['cp', '-pR', $staged.'/.', $transfer], $checkout);
                $status = Native::status($checkoutGuard, $checkout);
                if ($status !== 0) {
                    return $status;
                }
                self::requireVacant($destination);
                $installed = @rename($transfer, $destination);
                Native::require($installed, 'Cannot place the certification handoff at '.$destination);

                return 0;
            } finally {
                if (!$installed) {
                    self::retireTransfer($transfer, $checkout);
                }
            }
        } finally {
            fclose($lock);
        }
    }

    /**
     * Rejects existing handoffs, including dangling links
     */
    private static function requireVacant(string $destination): void
    {
        clearstatcache(true, $destination);
        Native::require(
            !file_exists($destination) && !is_link($destination),
            'Certification handoff already exists: '.$destination
        );
    }

    /**
     * Removes only this run's private transfer without masking a placement failure
     */
    private static function retireTransfer(string $transfer, string $checkout): void
    {
        try {
            Native::run(['find', $transfer, '-depth', '-delete'], $checkout);
        } catch (RuntimeException) {
            fwrite(STDERR, 'bin/release: handoff staging cleanup incomplete; inspect '.$transfer.PHP_EOL);
        }
    }
}
