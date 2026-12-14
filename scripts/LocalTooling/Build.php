<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\LocalTooling;

use Closure;
use JsonException;
use RuntimeException;
use TypeError;
use ValueError;

/**
 * Class Build
 */
final readonly class Build
{
    /**
     * Constructs Build
     *
     * @phpstan-param array<mixed> $configuration
     */
    private function __construct(private string $root, private array $configuration)
    {
    }

    /**
     * Validates planning freshly under checkout admission before reuse or execution
     *
     * @phpstan-param list<string> $arguments
     */
    public static function run(string $root, array $arguments): int
    {
        foreach (['_', 'SHLVL', 'OLDPWD', 'CODEX_TOOL_CALL_ID'] as $name) {
            putenv($name);
        }
        $configuration = Checkout::configuration($root);
        $options = ['--force', ...($configuration['build_options'] ?? [])];
        Native::require(array_diff($arguments, $options) === [], 'Usage: ./bin/build [--force]');
        $force = in_array('--force', $arguments, true);
        $build = new self($root, $configuration);

        return Admission::run(
            $root,
            static fn ($lock, Closure $checkpoint): int => $build->execute($force, $lock, $checkpoint)
        );
    }

    /**
     * Qualifies a previous result or executes the complete gate
     *
     * @phpstan-param resource $lock
     * @phpstan-param Closure(): void $checkpoint
     */
    private function execute(bool $force, mixed $lock, Closure $checkpoint): int
    {
        $cache = $this->root.'/var/build.json';
        if ($force) {
            Native::unlink($cache);
        }
        $planning = Fingerprint::tree($this->root.'/planning');
        Native::run([$this->root.'/bin/planning-check', '--build-host'], $this->root);
        $checkpoint();
        $this->checkPlanning($planning, 'during validation');
        $reason = $force ? 'Explicit --force' : 'No qualifying successful receipt';
        if (!$force && is_file($cache)) {
            $check = 'cache pointer and original receipt';
            try {
                $receipt = $this->qualify($cache, $planning, $check);
            } catch (RuntimeException | JsonException | TypeError | ValueError) {
                // Qualification failures can contain private path, runtime or probe arguments.
                $receipt = null;
                $reason = 'Cache qualification failed: '.$check;
            }
            if ($receipt !== null) {
                $checkpoint();
                echo 'Planning validated freshly. Application gate reused: '.$receipt.PHP_EOL;

                return 0;
            }
        }
        $checkpoint();
        Native::unlink($cache);
        echo 'Build cache miss: '.$reason.PHP_EOL;
        if (!empty($this->configuration['build_prepare'])) {
            $status = Native::status(
                $this->configuration['build_prepare'],
                $this->root,
                timeout: 1800,
                detached: true,
                lock: $lock
            );
            $checkpoint();
            Native::require($status === 0, 'Build preparation failed (exit '.$status.')');
        }

        return $this->fresh($reason, $cache, $planning, $lock, $checkpoint);
    }

    /**
     * Checks the saved receipt, log, artifacts and stable current inputs
     */
    private function qualify(string $cache, string $planning, string &$check): string
    {
        Native::require(!is_link($cache), 'Invalid cache pointer');
        $pointer = Native::decode(Native::read($cache));
        Native::require(
            ($pointer['schema'] ?? null) === 1 && is_string($pointer['receipt'] ?? null),
            'Invalid cache pointer'
        );
        $receipt = $this->root.'/'.$pointer['receipt'];
        Native::require(
            realpath($receipt) === $receipt && str_starts_with($receipt, $this->root.'/.runs/build/'),
            'Invalid receipt path'
        );
        $evidence = Native::decode(Native::read($receipt));
        Native::require(($evidence['exit'] ?? null) === 0 && ($evidence['verification_exit'] ?? null) === 0
            && ($evidence['cacheable'] ?? null) === true, 'Invalid original receipt');
        $digest = Fingerprint::tree($receipt);
        Native::require(($pointer['receipt_sha256'] ?? null) === $digest, 'Original receipt changed');
        $check = 'runtime fingerprint';
        [, $runtime] = Fingerprint::runtime($this->root, $this->configuration);
        $check = 'source fingerprint';
        $source = $this->source();
        Native::require(($evidence['source'] ?? null) === $source, 'Source/dependencies/instructions changed');
        $check = 'runtime fingerprint';
        Native::require(($evidence['runtime'] ?? null) === $runtime, 'Runtime/environment/database changed');
        $check = 'generated artifacts and original log';
        $outputs = $this->artifacts();
        $log = Fingerprint::tree(dirname($receipt).'/build.log');
        Native::require(($evidence['outputs'] ?? null) === $outputs, 'Generated artifacts changed or missing');
        Native::require(($evidence['log_sha256'] ?? null) === $log, 'Original evidence changed');
        $check = 'input stability during reuse';
        Native::require(
            $source === $this->source() && $runtime === Fingerprint::runtime($this->root, $this->configuration)[1],
            'Inputs changed during reuse checks'
        );
        $this->checkPlanning($planning, 'during reuse checks');

        return $receipt;
    }

    /**
     * Runs the gate even without initial fingerprints and publishes only complete evidence
     *
     * @phpstan-param resource $lock
     * @phpstan-param Closure(): void $checkpoint
     */
    private function fresh(string $reason, string $cache, string $planning, mixed $lock, Closure $checkpoint): int
    {
        $source = null;
        $runtime = null;
        $receipt = ['schema' => 1, 'command' => $this->configuration['gate'], 'cache_miss' => $reason];
        $input = 'source';
        try {
            $source = $this->source();
            $input = 'runtime';
            [$runtime] = Fingerprint::runtime($this->root, $this->configuration);
        } catch (RuntimeException | JsonException | TypeError | ValueError $exception) {
            $receipt['verification_error'] = 'Initial '.$input.' fingerprint failed ('.$exception::class.')';
            fwrite(STDERR, 'Build verification incomplete: '.$receipt['verification_error'].PHP_EOL);
            fwrite(STDERR, 'Executing full gate without reusable evidence'.PHP_EOL);
        }
        $checkpoint();
        $parent = $this->root.'/.runs/build';
        Native::require(Native::physical($parent) === $parent, 'Build evidence directory alias refused');
        Native::directory($parent);
        $directory = $parent.'/'.gmdate('Ymd\THis\Z').'-'.getmypid();
        Native::require(@mkdir($directory, 0700), 'Cannot create build evidence directory');
        $receiptPath = $directory.'/receipt.json';
        $receipt['started'] = microtime(true);
        $receipt['exit'] = null;
        Native::privateFile($receiptPath, Native::encode($receipt).PHP_EOL);
        $logPath = $directory.'/build.log';
        $log = @fopen($logPath, 'xb');
        Native::require($log !== false, 'Cannot create build log');
        try {
            $status = Native::status($this->configuration['gate'], $this->root, detached: true, lock: $lock, log: $log);
        } finally {
            fclose($log);
        }
        $checkpoint();
        $receipt['exit'] = $status;
        $receipt['finished'] = microtime(true);
        $cacheable = $status === 0 && $source !== null && $runtime !== null;
        if ($cacheable) {
            try {
                $receipt = [...$receipt, ...$this->verifyFresh($planning, $source, $runtime, $logPath)];
            } catch (RuntimeException | JsonException | TypeError | ValueError $exception) {
                $receipt['verification_error'] = 'Final input or artifact verification failed ('.$exception::class.')';
                fwrite(STDERR, 'Build verification incomplete: '.$receipt['verification_error'].PHP_EOL);
                $cacheable = false;
            }
        }
        $checkpoint();
        $verification = $status !== 0 ? $status : (int) isset($receipt['verification_error']);
        $receipt['verification_exit'] = $verification;
        $receipt['cacheable'] = $cacheable;
        $publish = function (string $staged) use ($cache, $receiptPath, $checkpoint): void {
            $checkpoint();
            // The pointer cannot qualify until the staged success replaces the pending receipt.
            Native::privateFile($cache, Native::encode([
                'schema'         => 1,
                'receipt'        => substr($receiptPath, strlen($this->root) + 1),
                'receipt_sha256' => Fingerprint::tree($staged)
            ]).PHP_EOL);
            $checkpoint();
        };
        Native::privateFile($receiptPath, Native::encode($receipt).PHP_EOL, $cacheable ? $publish : null);
        echo 'Build receipt: '.$receiptPath.PHP_EOL;

        return $verification;
    }

    /**
     * Verifies the successful gate against its inputs, final fixture data and artifacts
     *
     * @return array{source: string, runtime: string, outputs: array<string, string>, log_sha256: string}
     */
    private function verifyFresh(string $planning, string $source, string $runtime, string $log): array
    {
        Native::require($source === $this->source(), 'Build inputs changed during execution');
        $this->checkPlanning($planning, 'during execution');
        $outputs = $this->artifacts();
        $logDigest = Fingerprint::tree($log);
        [$finalConfiguration, $finalRuntime] = Fingerprint::runtime($this->root, $this->configuration);
        Native::require($runtime === $finalConfiguration, 'Runtime changed during execution');

        return ['source' => $source, 'runtime' => $finalRuntime, 'outputs' => $outputs, 'log_sha256' => $logDigest];
    }

    /**
     * Rejects concurrent planning edits within a verification invocation
     */
    private function checkPlanning(string $planning, string $when): void
    {
        Native::require($planning === Fingerprint::tree($this->root.'/planning'), 'Planning changed '.$when);
    }

    /**
     * Computes the fingerprint of checkout and installed gate inputs
     */
    private function source(): string
    {
        return Fingerprint::source($this->root, $this->configuration['outputs'] ?? []);
    }

    /**
     * Computes fingerprints of the required output paths
     *
     * @return array<string, string>
     */
    private function artifacts(): array
    {
        return Fingerprint::artifacts(Checkout::resolve($this->root, null), $this->configuration['outputs'] ?? []);
    }
}
