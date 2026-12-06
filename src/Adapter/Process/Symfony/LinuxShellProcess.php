<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Process\Symfony;

use Fight\Common\Application\Process\Process;
use Symfony\Component\Process\Process as SymfonyProcess;
use Throwable;

/**
 * Class LinuxShellProcess
 *
 * @internal
 */
final class LinuxShellProcess extends SymfonyProcess
{
    private const string SETSID = '/usr/bin/setsid';
    private const int KILL = 9;

    private string $shellCommand = '';
    private bool $stopping = false;

    /**
     * Creates a shell process that enters its own session before running the command
     */
    public static function forDescriptor(Process $process): self
    {
        $token = 'fight_'.bin2hex(random_bytes(16));
        $command = $process->command();
        $setsid = self::SETSID;
        // A quoted here-document preserves Symfony's placeholder substitution and the job's stdin.
        $launcher = <<<SH
set -- ''
while IFS= read -r $token; do
    set -- "\$1\$$token
"
done <<'$token'
$command
$token
exec $setsid /bin/sh -c "\${1%?}"
SH;
        $contained = self::fromShellCommandline(
            $launcher,
            $process->directory(),
            $process->environment(),
            $process->input(),
            $process->timeout()
        );
        $contained->shellCommand = $command;

        return $contained;
    }

    /**
     * Checks whether the host can launch and observe an owned Linux process group
     */
    public function supportsContainment(): bool
    {
        return PHP_OS_FAMILY === 'Linux'
            && function_exists('posix_kill')
            && is_executable(self::SETSID)
            && !$this->isSigchildEnabled()
            && is_readable('/proc')
            && str_starts_with((string) @file_get_contents('/proc/self/stat'), getmypid().' ')
            && self::readStat('/proc/'.getmypid().'/stat')['live'];
    }

    /**
     * @inheritDoc
     */
    public function getCommandLine(): string
    {
        return $this->shellCommand;
    }

    /**
     * @inheritDoc
     */
    public function start(?callable $callback = null, array $env = []): void
    {
        try {
            parent::start($callback === null ? null : function (string $type, string $data) use ($callback): void {
                if (!$this->stopping) {
                    $callback($type, $data);
                }
            }, $env);
        } catch (Throwable $throwable) {
            $this->stop(0);

            throw $throwable;
        }
    }

    /**
     * Ensures the owned shell group is stopped before Symfony reaps the leader
     */
    public function stop(float $timeout = 10, ?int $signal = null): ?int
    {
        $this->stopping = true;
        try {
            $pid = $this->getPid();
            if ($pid !== null) {
                // Stop the launcher first, even if it has not yet called setsid. Do not reap it yet:
                // the unreaped child keeps its PID (and thus the group ID) from being reused.
                posix_kill($pid, self::KILL);
                do {
                    usleep(1000);
                    $stat = self::readStat('/proc/'.$pid.'/stat');
                } while ($stat['live']);

                if ($stat['group'] === $pid && $stat['session'] === $pid) {
                    posix_kill(-$pid, self::KILL);
                    do {
                        usleep(1000);
                    } while (self::hasLiveMember($pid));
                }
            }

            return parent::stop(0);
        } finally {
            $this->stopping = false;
        }
    }

    /**
     * Checks whether any process in the group can still execute
     */
    private static function hasLiveMember(int $group): bool
    {
        return array_any(
            glob('/proc/[0-9]*/stat', GLOB_NOSORT) ?: [],
            static function (string $path) use ($group): bool {
                $stat = self::readStat($path);

                return $stat['group'] === $group && $stat['session'] === $group && $stat['live'];
            }
        );
    }

    /**
     * Reads liveness, process group and session from procfs
     *
     * @return array{live: bool, group: int, session: int}
     */
    private static function readStat(string $path): array
    {
        $contents = (string) @file_get_contents($path);
        // comm (the executable name) can contain whitespace and closing parentheses.
        $fields = explode(' ', substr($contents, (int) strrpos($contents, ')') + 2), 19);
        // A thread group leader can be a zombie while other threads are still executing.
        $live = !in_array($fields[0] ?: 'X', ['Z', 'X'], true) || (int) ($fields[17] ?? 0) > 1;

        return ['live' => $live, 'group' => (int) ($fields[2] ?? 0), 'session' => (int) ($fields[3] ?? 0)];
    }
}
