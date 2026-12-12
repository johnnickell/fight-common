<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Process\Symfony;

use Fight\Common\Adapter\Process\Symfony\LinuxShellProcess;
use Fight\Common\Application\Process\Process;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Process\Exception\InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessStartFailedException;

require_once __DIR__.'/ProcessFunctionOverrides.php';

#[CoversClass(LinuxShellProcess::class)]
final class LinuxShellProcessTest extends UnitTestCase
{
    private ProcessFunctionOverrides $host;

    protected function setUp(): void
    {
        parent::setUp();
        $this->host = ProcessFunctionOverrides::$host = new ProcessFunctionOverrides();
    }

    protected function tearDown(): void
    {
        ProcessFunctionOverrides::$host = null;
        parent::tearDown();
    }

    public function test_that_launcher_probes_safe_signal_support_before_launch(): void
    {
        $this->host->putStat(99, 'S', 98);
        $this->host->stats['/proc/self/stat'] = $this->host->stats['/proc/99/stat'];
        $process = LinuxShellProcess::forDescriptor(new Process('echo hello'));

        self::assertTrue($process->supportsContainment());
        self::assertSame([['99', '98', '0']], $this->host->signalerCalls);
        self::assertFalse($this->host->shellStarted);
        self::assertSame('echo hello', $process->getCommandLine());
    }

    public function test_that_launcher_refuses_when_procfs_does_not_show_its_own_pid(): void
    {
        $process = LinuxShellProcess::forDescriptor(new Process('echo hello'));

        self::assertFalse($process->supportsContainment());
        self::assertSame([], $this->host->signalerCalls);
    }

    public function test_that_launcher_refuses_when_php_cannot_list_procfs(): void
    {
        $this->host->putStat(99, 'S', 98);
        $this->host->stats['/proc/self/stat'] = $this->host->stats['/proc/99/stat'];
        $this->host->globAvailable = false;
        $process = LinuxShellProcess::forDescriptor(new Process('echo hello'));

        self::assertFalse($process->supportsContainment());
        self::assertSame([], $this->host->signalerCalls);
    }

    public function test_that_launcher_refuses_when_the_scan_omits_its_readable_pid(): void
    {
        $this->host->putStat(99, 'S', 98);
        $this->host->stats['/proc/self/stat'] = $this->host->stats['/proc/99/stat'];
        $this->host->globResults = [['/proc/100/stat']];
        $process = LinuxShellProcess::forDescriptor(new Process('echo hello'));

        self::assertFalse($process->supportsContainment());
        self::assertSame([], $this->host->signalerCalls);
    }

    public function test_that_stop_retries_failed_scans_and_signals_only_live_members_of_the_owned_session(): void
    {
        $this->host->running = true;
        $this->host->putStat(99, 'S', 98);
        $this->host->globResults = [false, []];
        $this->host->output = 'before stop';
        $this->host->stopOutput = 'while stopping';
        $this->host->putStat(200, 'S', 200);
        $this->host->putStat(201, 'S', 200);
        $this->host->putStat(202, 'Z', 200, threads: 2);
        $this->host->putStat(203, 'Z', 200);
        $this->host->putStat(204, 'S', 199);
        $this->host->stats['/proc/205/stat'] = '';
        $output = '';
        $process = LinuxShellProcess::forDescriptor(new Process('echo hello'));
        $process->start(static function (string $type, string $data) use (&$output): void {
            $output .= $data;
        });

        self::assertSame(0, $process->stop(0));
        self::assertSame([[200, 9]], $this->host->launcherSignals);
        self::assertSame([['201', '200', '9'], ['202', '200', '9']], $this->host->signalerCalls);
        self::assertSame('before stop', $output);
    }

    public function test_that_stop_before_setsid_does_not_signal_the_inherited_session(): void
    {
        $this->host->running = true;
        $this->host->putStat(200, 'S', 199);
        $this->host->putStat(201, 'S', 199);
        $process = LinuxShellProcess::forDescriptor(new Process('echo hello'));
        $process->start();

        self::assertSame(0, $process->stop(0));
        self::assertSame([[200, 9]], $this->host->launcherSignals);
        self::assertSame([], $this->host->signalerCalls);
    }

    public function test_that_launcher_expands_explicit_and_inherited_placeholders_as_shell_arguments(): void
    {
        $previousEnvironment = $_ENV;
        $_ENV['FIGHT_VALUE'] = 'inherited';
        $_ENV['FIGHT_EMPTY'] = '';
        $_ENV['SYMFONY_DOTENV_VARS'] = 'FIGHT_VALUE,FIGHT_EMPTY';
        try {
            $command = <<<'SH'
printf '%s' "${:FIGHT_VALUE}" "${:FIGHT_EMPTY}" "${:SYMFONY_DOTENV_VARS}"
SH;
            LinuxShellProcess::forDescriptor(new Process($command, environment: ['FIGHT_VALUE' => "it's set"]))
                ->start();
        } finally {
            $_ENV = $previousEnvironment;
        }

        self::assertSame(<<<'SH'
printf '%s' 'it'\''s set' "" 'FIGHT_EMPTY'
SH, $this->host->shellScript);
    }

    public function test_that_launcher_does_not_expose_request_variables_through_placeholders(): void
    {
        $this->host->sapiName = 'fpm-fcgi';
        $previousEnvironment = $_ENV;
        $_ENV['HTTP_FIGHT_TEST'] = 'request header';
        try {
            LinuxShellProcess::forDescriptor(new Process('printf %s "${:HTTP_FIGHT_TEST}"'))->start();
            self::fail('Expected an inherited request variable to be unavailable');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('missing a value for parameter "HTTP_FIGHT_TEST"', $exception->getMessage());
            self::assertFalse($this->host->shellStarted);
        } finally {
            $_ENV = $previousEnvironment;
        }
    }

    public function test_that_start_propagates_the_original_start_failure(): void
    {
        $this->host->failStart = true;
        $process = LinuxShellProcess::forDescriptor(new Process('echo hello'));

        self::expectException(ProcessStartFailedException::class);
        $process->start();
    }
}
