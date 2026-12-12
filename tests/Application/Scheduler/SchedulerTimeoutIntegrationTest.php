<?php

declare(strict_types=1);

namespace Fight\Test\Common\Application\Scheduler;

use Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner;
use Fight\Common\Application\Process\Exception\ProcessException;
use Fight\Common\Application\Process\Process;
use Fight\Common\Application\Process\ProcessErrorBehavior;
use Fight\Common\Application\Process\ProcessRunner;
use Fight\Common\Application\Scheduler\Scheduler;
use Fight\Common\Domain\Value\DateTime\Timezone;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

#[CoversNothing]
final class SchedulerTimeoutIntegrationTest extends UnitTestCase
{
    #[DataProvider('foregroundCommands')]
    public function test_that_later_commands_start_once_under_their_own_locks_after_a_timeout(
        string $foregroundPrefix,
        bool $separateGroup
    ): void {
        $directory = sys_get_temp_dir().'/scheduler-'.bin2hex(random_bytes(8));
        mkdir($directory);

        $first = 'echo $$ > '.escapeshellarg($directory.'/shell-pid').'; '.$foregroundPrefix.self::lockProbeCommand($directory, 'first', 3);
        $runner = new readonly class ($first, new SymfonyProcessRunner()) implements ProcessRunner {
            public function __construct(private string $first, private ProcessRunner $runner)
            {
            }

            public function attach(Process $process): void
            {
                // Shorten only the timeout; use the same runner and containment request as production.
                $this->runner->attach(new Process(
                    command: $process->command(),
                    timeout: $process->command() === $this->first ? 1.0 : $process->timeout(),
                    stdout: $process->stdout(),
                    stderr: $process->stderr(),
                    requiresContainment: $process->requiresContainment()
                ));
            }

            public function run(?ProcessErrorBehavior $errorBehavior = null): void
            {
                $this->runner->run($errorBehavior);
            }

            public function clear(): void
            {
                $this->runner->clear();
            }
        };
        $unrelated = new SymfonyProcess(['sleep', '10']);
        $unrelated->start();

        $errors = [];
        $logger = $this->mock(LoggerInterface::class);
        $logger->shouldReceive('error')->andReturnUsing(
            static function (string $message, array $context) use ($directory, $unrelated, &$errors): void {
                $lock = fopen($directory.'/first.lock', 'rb');
                self::assertIsResource($lock);
                $firstLockHeld = !flock($lock, LOCK_EX | LOCK_NB);
                fclose($lock);
                $failure = $context['exception'];
                self::assertInstanceOf(ProcessException::class, $failure);
                $errors[] = [
                    get_debug_type($failure->getPrevious()),
                    $firstLockHeld,
                    self::isLive((int) file_get_contents($directory.'/shell-pid')),
                    self::isLive((int) file_get_contents($directory.'/worker-pid')),
                    $unrelated->isRunning()
                ];
            }
        );

        $scheduler = Scheduler::withProcessRunner(new Timezone('UTC'), $directory, $runner, $logger);
        $scheduler->addCommand('first', static fn(): bool => true, $first);
        $scheduler->addCommand('second', static fn(): bool => true, self::lockProbeCommand($directory, 'second'));
        $scheduler->addCommand('third', static fn(): bool => true, self::lockProbeCommand($directory, 'third'));

        try {
            $scheduler->run();

            self::assertSame(
                "first:first.lock\nsecond:second.lock\nthird:third.lock\n",
                file_get_contents($directory.'/starts')
            );
            foreach (['first', 'second', 'third'] as $job) {
                $lock = fopen($directory.'/'.$job.'.lock', 'rb');
                self::assertIsResource($lock);
                self::assertTrue(flock($lock, LOCK_EX | LOCK_NB));
                fclose($lock);
            }
            if (in_array(true, array_slice($errors[0] ?? [], 2, 2), true)) {
                // Let the harmless foreground probe finish before removing its files on a regression.
                sleep(3);
            }
            $shellPid = (int) file_get_contents($directory.'/shell-pid');
            [$workerGroup, $workerSession] = explode(':', file_get_contents($directory.'/worker-group-and-session'));
            self::assertSame($shellPid, (int) $workerSession);
            self::assertSame($separateGroup, (int) $workerGroup !== $shellPid);
            self::assertFileDoesNotExist($directory.'/first-finished');
            self::assertSame([[ProcessTimedOutException::class, true, false, false, true]], $errors);
        } finally {
            $unrelated->stop(0);
            foreach (glob($directory.'/*') ?: [] as $path) {
                unlink($path);
            }
            rmdir($directory);
        }
    }

    /** @return array<string, array{string, bool}> */
    public static function foregroundCommands(): array
    {
        return [
            'same group'     => ['', false],
            'different group' => ['/usr/bin/timeout 5 ', true]
        ];
    }

    private static function isLive(int $pid): bool
    {
        self::assertGreaterThan(0, $pid);
        $status = @file_get_contents('/proc/'.$pid.'/status');

        return $status !== false && preg_match('/^State:\s+[ZX]/m', $status) !== 1;
    }

    private static function lockProbeCommand(string $directory, string $job, int $seconds = 0): string
    {
        $probe = <<<'PHP'
[$script, $directory, $job, $seconds] = $argv;
$heldLocks = [];
foreach (glob($directory.'/*.lock') as $path) {
    $lock = fopen($path, 'rb');
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        $heldLocks[] = basename($path);
    }
    fclose($lock);
}
file_put_contents($directory.'/starts', $job.':'.implode(',', $heldLocks)."\n", FILE_APPEND | LOCK_EX);
if ((int) $seconds > 0) {
    file_put_contents($directory.'/worker-group-and-session', posix_getpgid(getmypid()).':'.posix_getsid(getmypid()));
    file_put_contents($directory.'/worker-pid', (string) getmypid());
    sleep((int) $seconds);
    file_put_contents($directory.'/first-finished', 'worker survived its timeout');
}
PHP;

        return implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-r', $probe, $directory, $job, (string) $seconds])).'; :';
    }
}
