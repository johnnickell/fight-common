<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Process\Symfony;

use Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner;
use Fight\Common\Application\Process\Exception\ProcessException;
use Fight\Common\Application\Process\Process;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

#[CoversNothing]
final class SymfonyProcessRunnerIntegrationTest extends UnitTestCase
{
    public function test_that_default_factory_executes_process_and_routes_output(): void
    {
        $stdout = '';
        $stderr = '';
        $runner = new SymfonyProcessRunner(delay: 1);

        $runner->attach(new Process(
            command: "printf 'standard output'; printf 'error output' >&2",
            stdout: static function (string $data) use (&$stdout): void {
                $stdout .= $data;
            },
            stderr: static function (string $data) use (&$stderr): void {
                $stderr .= $data;
            }
        ));
        $runner->run();

        self::assertSame('standard output', $stdout);
        self::assertSame('error output', $stderr);
    }

    public function test_that_timed_containment_preserves_shell_input_output_and_placeholder_values(): void
    {
        $output = '';
        $runner = new SymfonyProcessRunner();
        $runner->attach(new Process(
            command: <<<'SH'
IFS= read -r value
printf '%s\n' "${:FIGHT_TEST_VALUE}" "$value"
SH,
            environment: ['FIGHT_TEST_VALUE' => "first line's value\nsecond line"],
            input: "stdin\n",
            stdout: static function (string $data) use (&$output): void {
                $output .= $data;
            },
            requiresContainment: true
        ));
        $runner->run();

        self::assertSame("first line's value\nsecond line\nstdin\n", $output);
    }

    public function test_that_contained_startup_failure_keeps_the_original_cause(): void
    {
        $runner = new SymfonyProcessRunner();
        $runner->attach(new Process('echo not started', directory: '/dev/null', requiresContainment: true));

        self::expectException(ProcessException::class);
        self::expectExceptionMessage('The provided cwd "/dev/null" does not exist');
        $runner->run();
    }

    public function test_that_contained_timeout_preserves_the_original_cause(): void
    {
        $runner = new SymfonyProcessRunner();
        $runner->attach(new Process('sleep 10; :', timeout: 0.3, outputDisabled: true, requiresContainment: true));

        try {
            $runner->run();
            self::fail('Expected the shell to time out');
        } catch (ProcessException $processException) {
            self::assertInstanceOf(ProcessTimedOutException::class, $processException->getPrevious());
            self::assertStringContainsString('"sleep 10; :"', $processException->getMessage());
        }
    }

    public function test_that_default_factory_reports_process_failure(): void
    {
        $runner = new SymfonyProcessRunner(delay: 1);
        $runner->attach(new Process("php -r 'exit(7);'"));

        self::expectException(ProcessException::class);
        self::expectExceptionMessage('failed with exit code 7');

        $runner->run();
    }

    public function test_that_default_factory_runs_with_output_disabled(): void
    {
        $runner = new SymfonyProcessRunner(delay: 1);
        $runner->attach(new Process(
            command: "php -r 'exit(0);'",
            outputDisabled: true
        ));

        $runner->run();

        self::assertTrue(true);
    }
}
