<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Phpcs;

use JsonException;
use RuntimeException;

/**
 * Class EnforcementQualification
 */
final readonly class EnforcementQualification
{
    private const string COMPLIANT = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace Fight\Common;

        /**
         * Class PhpcsEnforcementProbe
         */
        final class PhpcsEnforcementProbe
        {
            /**
             * @inheritDoc
             */
            public function handle(): void
            {
            }
        }

        PHP;
    private const string INHERITED_DOCBLOCK = "/**\n     * @inheritDoc\n     */";
    private const string INLINE_DOCBLOCK = '/** @inheritDoc */';
    private const string CONTENT_AFTER_OPEN = 'Generic.Commenting.DocComment.ContentAfterOpen';
    private const string CONTENT_BEFORE_CLOSE = 'Generic.Commenting.DocComment.ContentBeforeClose';

    /**
     * Constructs EnforcementQualification
     */
    public function __construct(private string $checkout)
    {
    }

    /**
     * Runs standalone qualification without changing the checkout
     */
    public function run(): int
    {
        $scenarios = [
            'suppression annotations' => $this->checkSuppressionAnnotations(...),
            'compliant source'        => $this->checkCompliantSource(...),
            'inline documentation'    => $this->checkInlineDocumentation(...),
            'line length warning'     => $this->checkLineLength(...),
            'nested documentation'    => $this->checkNestedDocumentation(...)
        ];
        $failed = false;
        foreach ($scenarios as $name => $qualify) {
            try {
                $qualify();
                printf("PASS: %s\n", $name);
            } catch (RuntimeException | JsonException $exception) {
                fwrite(STDERR, sprintf("FAIL: %s: %s\n", $name, $exception->getMessage()));
                $failed = true;
            }
        }

        return $failed ? 1 : 0;
    }

    /**
     * Checks that the baseline source passes the scan
     */
    private function checkCompliantSource(): void
    {
        $this->requireClean(self::COMPLIANT);
    }

    /**
     * Checks inline inherited docblock diagnostics
     */
    private function checkInlineDocumentation(): void
    {
        $source = str_replace(self::INHERITED_DOCBLOCK, self::INLINE_DOCBLOCK, self::COMPLIANT);
        $this->requireDiagnostics($source, self::CONTENT_AFTER_OPEN, self::CONTENT_BEFORE_CLOSE);
    }

    /**
     * Checks alignment diagnostics and exact, repeatable fixer output
     */
    private function checkNestedDocumentation(): void
    {
        $nested = <<<'PHP'
                public function handle(): void
                {
                    $errors = [];
                    new readonly class ($errors) {
                        /**
             * @param array<string, mixed> $errors
            */
                        public function __construct(private array $errors)
                        {
                        }

                        /**
             * @return array<string, mixed>
            */
                        public function toArray(): array
                        {
                            return $this->errors;
                        }
                    };
                }
            PHP;
        $source = str_replace("    public function handle(): void\n    {\n    }", $nested, self::COMPLIANT);
        $this->requireDiagnostics($source, 'Squiz.Commenting.DocCommentAlignment.SpaceBeforeStar');
        $corrected = str_replace(["\n * @", "\n*/"], ["\n             * @", "\n             */"], $source);
        $this->requireClean($corrected);
        $this->requireFixed($source, $corrected, 'misaligned source');
        $inline = str_replace(
            [
                "/**\n             * @param array<string, mixed> \$errors\n             */",
                "/**\n             * @return array<string, mixed>\n             */"
            ],
            ['/** @param array<string, mixed> $errors */', '/** @return array<string, mixed> */'],
            $corrected
        );
        $this->requireFixed($inline, $corrected, 'inline source');
        $this->requireFixed($corrected, $corrected, 'corrected source');
    }

    /**
     * Checks that a line-length warning fails the scan
     */
    private function checkLineLength(): void
    {
        $constant = "    private const string LABEL = '".str_repeat('x', 100)."';\n\n";
        $source = str_replace('    /**', $constant.'    /**', self::COMPLIANT);
        $this->requireDiagnostics($source, 'Generic.Files.LineLength.TooLong');
    }

    /**
     * Checks that each suppression annotation leaves the diagnostic visible
     */
    private function checkSuppressionAnnotations(): void
    {
        $annotations = [
            '// phpcs:ignoreFile',
            '// phpcs:disable',
            '// phpcs:disable Generic.Commenting.DocComment',
            '// phpcs:ignore Generic.Commenting.DocComment'
        ];
        $failures = [];
        foreach ($annotations as $annotation) {
            $inline = $annotation."\n    ".self::INLINE_DOCBLOCK;
            $source = str_replace(self::INHERITED_DOCBLOCK, $inline, self::COMPLIANT);
            try {
                $this->requireDiagnostics($source, self::CONTENT_AFTER_OPEN);
            } catch (RuntimeException | JsonException $exception) {
                $failures[] = $annotation.': '.$exception->getMessage();
            }
        }
        if ($failures !== []) {
            throw new RuntimeException(implode("\n", $failures));
        }
    }

    /**
     * Checks that PHPCS reports no diagnostics and exits zero
     */
    private function requireClean(string $source): void
    {
        [$status, $diagnostics] = $this->scan($source);
        if ($status !== 0 || $diagnostics !== []) {
            throw new RuntimeException(sprintf(
                'Expected clean PHPCS output; exit %d, IDs: %s',
                $status,
                implode(', ', $diagnostics)
            ));
        }
    }

    /**
     * Checks that PHPCS rejects the input and emits the specified diagnostic IDs
     */
    private function requireDiagnostics(string $source, string ...$expected): void
    {
        [$status, $diagnostics] = $this->scan($source);
        if ($status === 0 || array_diff($expected, $diagnostics) !== []) {
            throw new RuntimeException(sprintf(
                'Expected a nonzero PHPCS exit and IDs %s; got exit %d, IDs: %s',
                implode(', ', $expected),
                $status,
                implode(', ', $diagnostics)
            ));
        }
    }

    /**
     * Reads the native PHPCS exit and the source IDs from its single-file JSON report
     *
     * @phpstan-return array{int, list<string>}
     */
    private function scan(string $source): array
    {
        [$status, $stdout, $stderr] = $this->runDocker('phpcs', $source, ['--report=json']);
        if (!in_array($status, [0, 1, 2, 3], true)) {
            throw new RuntimeException(sprintf('PHPCS exited %d: %s%s', $status, $stderr, $stdout));
        }
        $report = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
        $files = $report['files'] ?? null;
        if (!is_array($files) || count($files) !== 1) {
            throw new RuntimeException('Expected exactly one file in the PHPCS report.');
        }
        $messages = reset($files)['messages'] ?? null;
        if (!is_array($messages) || !array_is_list($messages)) {
            throw new RuntimeException('Expected a message list in the PHPCS report.');
        }
        $diagnostics = [];
        foreach ($messages as $message) {
            $identifier = $message['source'] ?? null;
            if (!is_string($identifier)) {
                throw new RuntimeException('Missing PHPCS diagnostic source ID.');
            }
            $diagnostics[] = $identifier;
        }

        return [$status, $diagnostics];
    }

    /**
     * Checks formatter bytes without newline conversion or trimming
     */
    private function requireFixed(string $source, string $expected, string $scenario): void
    {
        [$status, $stdout, $stderr] = $this->runDocker('phpcbf', $source);
        if ($status !== 0) {
            throw new RuntimeException(sprintf('PHPCBF exited %d: %s%s', $status, $stderr, $stdout));
        }
        if ($stdout !== $expected) {
            throw new RuntimeException(sprintf(
                'PHPCBF bytes differ for %s (expected SHA-256 %s, got %s).',
                $scenario,
                hash('sha256', $expected),
                hash('sha256', $stdout)
            ));
        }
    }

    /**
     * Runs the native Docker client with a read-only checkout and a 60-second deadline
     *
     * @phpstan-param list<string> $options
     * @phpstan-return array{int, string, string}
     */
    private function runDocker(string $tool, string $source, array $options = []): array
    {
        // Separate files let Docker write diagnostics without blocking on an undrained pipe.
        $input = tmpfile();
        $stdout = tmpfile();
        $stderr = tmpfile();
        if ($input === false || $stdout === false || $stderr === false) {
            throw new RuntimeException('Cannot open temporary Docker process streams.');
        }

        try {
            if (fwrite($input, $source) !== strlen($source) || !rewind($input)) {
                throw new RuntimeException('Cannot prepare Docker input.');
            }
            $image = getenv('FIGHT_COMMON_PHP_IMAGE');
            $command = [
                'docker', 'run', '--rm', '-i', '--pull=never', '-v', $this->checkout.':/app:ro', '-w', '/app', '--',
                $image === false ? 'fight-common' : $image, 'php', 'vendor/bin/'.$tool, '--standard=phpcs.xml',
                ...$options, '--stdin-path=src/PhpcsEnforcementProbe.php', '-'
            ];
            $process = proc_open($command, [$input, $stdout, $stderr], $pipes);
            if ($process === false) {
                throw new RuntimeException('Cannot start native Docker.');
            }
            $deadline = hrtime(true) + 60_000_000_000;
            while (($status = proc_get_status($process))['running']) {
                if (hrtime(true) >= $deadline) {
                    proc_terminate($process, 9);
                    proc_close($process);
                    throw new RuntimeException(sprintf('Docker timed out after 60 seconds running %s.', $tool));
                }
                usleep(10_000);
            }
            proc_close($process);

            return [
                $status['signaled'] ? -$status['termsig'] : $status['exitcode'],
                $this->readOutput($stdout),
                $this->readOutput($stderr)
            ];
        } finally {
            fclose($input);
            fclose($stdout);
            fclose($stderr);
        }
    }

    /**
     * Reads captured process output from the beginning
     *
     * @param resource $stream
     */
    private function readOutput($stream): string
    {
        if (!rewind($stream) || ($output = stream_get_contents($stream)) === false) {
            throw new RuntimeException('Cannot read captured Docker output.');
        }

        return $output;
    }
}
