<?php

declare(strict_types=1);

namespace Fight\Test\Common\Application\Scheduler;

use Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner;
use Fight\Common\Application\Process\Exception\ProcessException;
use Fight\Common\Application\Process\Process;
use Fight\Common\Application\Scheduler\Scheduler;
use Fight\Common\Domain\Value\DateTime\Timezone;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

#[CoversNothing]
final class SchedulerTimeoutIntegrationTest extends UnitTestCase
{
    public function test_that_later_commands_start_once_under_their_own_locks_after_a_timeout(): void
    {
        $directory = sys_get_temp_dir().'/scheduler-'.bin2hex(random_bytes(8));
        mkdir($directory);

        $first = self::lockProbeCommand($directory, 'first', 5);
        $timedProcess = SymfonyProcess::fromShellCommandline($first, timeout: 1.0);
        $runner = new SymfonyProcessRunner(processFactory: static fn(Process $process): SymfonyProcess =>
            $process->command() === $first ? $timedProcess : SymfonyProcess::fromShellCommandline($process->command()));

        $errors = [];
        $logger = $this->mock(LoggerInterface::class);
        $logger->shouldReceive('error')->andReturnUsing(
            static function (string $message, array $context) use ($directory, $timedProcess, &$errors): void {
                $lock = fopen($directory.'/first.lock', 'rb');
                self::assertIsResource($lock);
                $firstLockHeld = !flock($lock, LOCK_EX | LOCK_NB);
                fclose($lock);
                $failure = $context['exception'];
                self::assertInstanceOf(ProcessException::class, $failure);
                $errors[] = [get_debug_type($failure->getPrevious()), $firstLockHeld, $timedProcess->isRunning()];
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
            self::assertSame([[ProcessTimedOutException::class, true, false]], $errors);
            foreach (['first', 'second', 'third'] as $job) {
                $lock = fopen($directory.'/'.$job.'.lock', 'rb');
                self::assertIsResource($lock);
                self::assertTrue(flock($lock, LOCK_EX | LOCK_NB));
                fclose($lock);
            }
        } finally {
            foreach (glob($directory.'/*') ?: [] as $path) {
                unlink($path);
            }
            rmdir($directory);
        }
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
sleep((int) $seconds);
PHP;

        return 'exec '.implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-r', $probe, $directory, $job, (string) $seconds]));
    }
}
