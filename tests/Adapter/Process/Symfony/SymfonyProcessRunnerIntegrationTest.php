<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Process\Symfony;

use Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner;
use Fight\Common\Application\Process\Exception\ProcessException;
use Fight\Common\Application\Process\Process;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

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

    public function test_that_timed_containment_preserves_the_ordinary_shell_name(): void
    {
        $shellNames = [];
        foreach ([false, true] as $requiresContainment) {
            $output = '';
            $runner = new SymfonyProcessRunner();
            $runner->attach(new Process(
                command: 'printf "%s" "$0"',
                stdout: static function (string $data) use (&$output): void {
                    $output .= $data;
                },
                requiresContainment: $requiresContainment
            ));
            $runner->run();
            $shellNames[] = $output;
        }

        self::assertNotSame('', $shellNames[0]);
        self::assertSame($shellNames[0], $shellNames[1]);
    }

    public function test_that_timed_containment_preserves_the_ordinary_shell_argument_budget(): void
    {
        $getPageSize = new SymfonyProcess(['getconf', 'PAGESIZE']);
        $getPageSize->mustRun();
        // Linux allows 32 pages per argument, including the terminating null byte.
        $argumentBytes = 32 * (int) trim($getPageSize->getOutput()) - 1;
        $placeholderValue = str_repeat("'", 1024);
        $placeholder = '"${:FIGHT_TEST_VALUE}"';
        $expandedBytes = 2 + 4 * strlen($placeholderValue);
        $commands = [
            [str_pad('printf ok; #', $argumentBytes, "'"), 'ok'],
            [
                str_pad('printf %s '.$placeholder.'; #', $argumentBytes - $expandedBytes + strlen($placeholder), 'x'),
                $placeholderValue,
            ],
        ];

        foreach ($commands as [$command, $expectedOutput]) {
            foreach ([false, true] as $requiresContainment) {
                $output = '';
                $runner = new SymfonyProcessRunner();
                $runner->attach(new Process(
                    command: $command,
                    environment: ['FIGHT_TEST_VALUE' => $placeholderValue],
                    stdout: static function (string $data) use (&$output): void {
                        $output .= $data;
                    },
                    requiresContainment: $requiresContainment
                ));
                $runner->run();

                self::assertSame($expectedOutput, $output);
            }
        }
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

    public function test_that_timed_command_is_not_launched_when_php_cannot_enumerate_session_members(): void
    {
        $php = new SymfonyProcess([
            PHP_BINARY,
            '-d',
            'disable_functions=glob',
            '-r',
            <<<'PHP'
require $argv[1];
$runner = new \Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner();
$runner->attach(new \Fight\Common\Application\Process\Process(
    command: 'printf started',
    timeout: 5,
    stdout: static function (string $data): void { echo $data; },
    requiresContainment: true
));
try {
    $runner->run();
} catch (\Fight\Common\Application\Process\Exception\ProcessException $failure) {
    echo $failure->getMessage();
}
PHP,
            dirname(__DIR__, 4).'/vendor/autoload.php',
        ]);
        $php->mustRun();

        self::assertSame(
            'Timed shell jobs require the built-in Linux launcher with setsid, ext-posix, procfs and pidfds',
            $php->getOutput()
        );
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
