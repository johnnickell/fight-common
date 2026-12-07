<?php

declare(strict_types=1);

namespace Fight\Common\Tooling;

use Closure;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

/**
 * Class QualityRunner
 */
final class QualityRunner
{
    /**
     * Runs the PHP quality gate in fail-fast order
     */
    public function run(bool $serial = false): int
    {
        $stages = [
            'Composer validation' => [['composer', 'validate', '--strict', '--no-interaction']],
            'PHP syntax'          => [$this->lint(...)],
            'PHPCS'               => [[PHP_BINARY, 'vendor/bin/phpcs']],
            'PHPStan'             => [[PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--memory-limit=512M']],
            'Architecture'        => [
                [PHP_BINARY, 'vendor/bin/deptrac', '--fail-on-uncovered', '--report-uncovered', '--report-skipped'],
                [PHP_BINARY, 'vendor/bin/deptrac', 'debug:unassigned', '--no-cache']
            ],
            'Rector dry-run'      => [[
                PHP_BINARY, 'vendor/bin/rector', 'process', 'src/', 'release/src/', 'release/scripts/',
                'release/consumer/', 'scripts/', '--dry-run'
            ]],
            'PHPUnit'             => [['sh', 'scripts/quality-tests.sh', $serial ? 'serial' : 'parallel']]
        ];

        foreach ($stages as $stage => $checks) {
            printf('[quality] %s'.PHP_EOL, $stage);
            foreach ($checks as $check) {
                $status = $check instanceof Closure ? $check() : $this->execute($check);
                if ($status !== 0) {
                    return $status;
                }
            }
        }

        return 0;
    }

    /**
     * Checks project PHP syntax in stable path order
     */
    private function lint(): int
    {
        try {
            $paths = $this->phpPaths();
        } catch (UnexpectedValueException $unexpectedValueException) {
            fwrite(STDERR, $unexpectedValueException->getMessage().PHP_EOL);

            return 1;
        }

        foreach (array_chunk($paths, 128) as $batch) {
            $command = [PHP_BINARY, '-l', ...$batch];
            $status = $this->execute($command, quiet: true);
            if ($status !== 0) {
                // Repeat visibly without replacing the original failure status.
                $this->execute($command);

                return $status;
            }
        }

        return 0;
    }

    /**
     * Returns the ordered PHP lint paths
     *
     * @phpstan-return list<string>
     */
    private function phpPaths(): array
    {
        $paths = $this->files(new FilesystemIterator('.'));
        foreach (['src', 'tests', 'release', 'scripts', 'etc/docker/php'] as $directory) {
            $paths = array_merge($paths, $this->files(new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
            )));
        }

        sort($paths, SORT_STRING);

        return $paths;
    }

    /**
     * Collects regular PHP files without following symbolic links
     *
     * @phpstan-param iterable<SplFileInfo> $entries
     * @phpstan-return list<string>
     */
    private function files(iterable $entries): array
    {
        $paths = [];
        foreach ($entries as $entry) {
            if (!$entry->isLink() && $entry->isFile() && $entry->getExtension() === 'php') {
                $path = $entry->getPathname();
                // Keep paths distinct from PHP CLI options, even for names starting with a dash.
                $paths[] = str_starts_with($path, './') ? $path : './'.$path;
            }
        }

        return $paths;
    }

    /**
     * Executes a command with the current input and output streams
     *
     * @phpstan-param non-empty-list<string> $command
     */
    private function execute(array $command, bool $quiet = false): int
    {
        $descriptors = $quiet ? [1 => ['file', '/dev/null', 'w']] : [];
        // Forward arguments as data; the shell wait preserves conventional command and signal exits.
        $process = proc_open(['sh', '-c', '"$@"; exit $?', 'quality', ...$command], $descriptors, $pipes);
        if ($process === false) {
            return 1;
        }

        return proc_close($process);
    }
}
