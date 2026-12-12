<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use JsonException;
use RuntimeException;
use stdClass;
use TypeError;
use ValueError;

/**
 * Class LegacyDatabaseReceipt
 */
final readonly class LegacyDatabaseReceipt
{
    private const string CREATOR = '/bin/.disposable-database-lifecycle.py';

    /**
     * Constructs LegacyDatabaseReceipt
     */
    private function __construct(private string $path)
    {
    }

    /**
     * Handles only receipts from the exact selected checkout in historical order
     */
    public static function recoverCheckout(Checkout $checkout): void
    {
        $directory = $checkout->safe.'/.runs/database-runs';
        if (!file_exists($directory) && !is_link($directory)) {
            return;
        }
        Native::require(is_dir($directory) && !is_link($directory), 'Cannot inspect historical database receipts');
        $entries = @scandir($directory, SCANDIR_SORT_NONE);
        Native::require($entries !== false, 'Cannot inspect historical database receipts');
        sort($entries, SORT_STRING);
        foreach ($entries as $entry) {
            if (!str_ends_with($entry, '.json')) {
                continue;
            }
            $receipt = new self($directory.'/'.$entry);
            try {
                // Do not acquire a lock or write progress for a foreign creator.
                if ($receipt->source($receipt->read()) === $checkout->path.self::CREATOR) {
                    $receipt->recover($checkout->path, $checkout->safe, 'docker');
                }
            } catch (RuntimeException | JsonException | TypeError | ValueError $exception) {
                throw new RuntimeException($entry.': '.$exception->getMessage(), previous: $exception);
            }
        }
    }

    /**
     * Handles one receipt for the invoking or explicitly selected checkout
     *
     * @phpstan-param list<string> $arguments
     */
    public static function recoverOne(string $root, array $arguments): void
    {
        $options = ['--receipt' => null, '--docker' => null, '--worktree' => null];
        for ($index = 0; $index < count($arguments); $index++) {
            [$name, $value] = array_pad(explode('=', $arguments[$index], 2), 2, null);
            Native::require(
                array_key_exists($name, $options) && $options[$name] === null,
                'Unexpected recovery option'
            );
            $value ??= $arguments[++$index] ?? '';
            Native::require($value !== '' && !str_starts_with($value, '--'), 'Missing value for '.$name);
            $options[$name] = $value;
        }
        $path = $options['--receipt'];
        Native::require(
            is_string($path) && str_starts_with($path, '/') && !str_ends_with($path, '/'),
            'Expected --receipt /absolute/path/to/receipt.json'
        );
        $checkout = $root;
        if ($options['--worktree'] !== null) {
            $checkout = Checkout::resolve(
                $root,
                $options['--worktree'],
                removed: true,
                retiredLocatorRequired: true
            )->path;
        }
        // Resolve only the parent so the receipt itself still has to pass the final-link guard.
        $parent = realpath(dirname($path));
        Native::require($parent !== false, 'Cannot resolve historical receipt directory');
        new self(rtrim($parent, '/').'/'.basename($path))->recover($checkout, $root, $options['--docker'] ?? 'docker');
    }

    /**
     * Reads JSON without losing object/list shape or rounding oversized integers
     */
    public static function decode(string $content): mixed
    {
        $value = json_decode($content, flags: JSON_THROW_ON_ERROR);
        $withLargeIntegers = json_decode($content, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        Native::require(
            Native::encode($value) === Native::encode($withLargeIntegers),
            'Historical evidence contains an unsupported numeric value'
        );

        return $value;
    }

    /**
     * Writes the current journal atomically before guarded effects continue
     */
    public function save(stdClass $state): void
    {
        $directory = @fopen(dirname($this->path), 'rb');
        Native::require($directory !== false, 'Cannot open historical receipt directory');
        try {
            $this->fileIdentity($this->path, 'Receipt ownership/permissions changed');
            $content = json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION);
            Native::privateFile($this->path, $content.PHP_EOL, static function (string $temporary): void {
                $file = @fopen($temporary, 'r+b');
                Native::require($file !== false, 'Cannot sync historical receipt');
                try {
                    Native::require(@fsync($file), 'Cannot sync historical receipt');
                } finally {
                    fclose($file);
                }
            });
            Native::require(@fsync($directory), 'Cannot sync historical receipt directory');
        } finally {
            fclose($directory);
        }
    }

    /**
     * Reads the exact recorded creator without requiring the retired script to exist
     */
    private function source(stdClass $state): string
    {
        Native::require(is_string($state->source ?? null) && $state->source !== '', 'Missing recorded receipt creator');

        return $state->source;
    }

    /**
     * Reads a regular non-aliased receipt
     */
    private function read(): stdClass
    {
        clearstatcache(true, $this->path);
        Native::require(is_file($this->path) && !is_link($this->path), 'Receipt must be a regular owned private file');
        $state = self::decode(Native::read($this->path));
        Native::require($state instanceof stdClass, 'Expected a historical receipt object');

        return $state;
    }

    /**
     * Requires the original sidecar lock and recorded creator before recovery
     */
    private function recover(string $checkout, string $directory, string $docker): void
    {
        $previousPrecision = ini_set('serialize_precision', '-1');
        Native::require($previousPrecision !== false, 'Cannot qualify historical receipt serialization');
        $previousUmask = umask(0077);
        try {
            $this->fileIdentity($this->path, 'Receipt ownership/permissions changed');
            $creator = $checkout.self::CREATOR;
            $wrongCreator = 'Historical receipt has another creator checkout';
            Native::require($this->source($this->read()) === $creator, $wrongCreator);
            $basename = basename($this->path);
            $suffix = strrpos($basename, '.');
            $stem = $suffix === false || $suffix === 0 ? $basename : substr($basename, 0, $suffix);
            $lockPath = dirname($this->path).'/'.$stem.'.lock';
            $mode = 'x+b';
            if (file_exists($lockPath) || is_link($lockPath)) {
                $this->fileIdentity($lockPath, 'Receipt lock ownership/permissions changed');
                $mode = 'r+b';
            }
            $lock = @fopen($lockPath, $mode);
            Native::require($lock !== false, 'Cannot open historical receipt lock');
            try {
                Native::require(@flock($lock, LOCK_EX | LOCK_NB), 'Historical receipt already locked');
                $identity = fstat($lock);
                $currentLock = $this->fileIdentity($lockPath, 'Receipt lock ownership/permissions changed');
                Native::require(
                    $identity !== false && [$identity['dev'], $identity['ino']] === $currentLock,
                    'Historical receipt lock changed'
                );
                $this->fileIdentity($this->path, 'Receipt ownership/permissions changed');
                $state = $this->read();
                Native::require($this->source($state) === $creator, $wrongCreator);
                new LegacyDatabaseRecovery($this, $state, $directory, $docker)->cleanup();
            } finally {
                fclose($lock);
            }
        } finally {
            umask($previousUmask);
            ini_set('serialize_precision', $previousPrecision);
        }
    }

    /**
     * Requires a regular private file owned by the real caller
     *
     * @return array{int, int}
     */
    private function fileIdentity(string $path, string $message): array
    {
        clearstatcache(true, $path);
        $identity = @lstat($path);
        Native::require(
            $identity !== false && ($identity['mode'] & 0170777) === 0100600
                && $identity['uid'] === posix_getuid() && $identity['nlink'] === 1,
            $message
        );

        return [$identity['dev'], $identity['ino']];
    }
}
