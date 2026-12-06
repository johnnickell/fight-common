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
    private const string PERL = '/usr/bin/perl';
    private const int KILL = 9;
    private const string PIDFD_SIGNAL = <<<'PERL'
require 'syscall.ph';
my ($pid, $session, $signal) = map { /\A([0-9]+)\z/ ? 0 + $1 : exit 1 } @ARGV;
my $fd = syscall(SYS_pidfd_open(), $pid, 0);
exit 1 if $fd < 0 || syscall(SYS_getsid(), $pid) != $session;
exit(syscall(SYS_pidfd_send_signal(), $fd, $signal, 0, 0) == 0 ? 0 : 1);
PERL;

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
# Forward the original shell name so the job sees the same \$0 as on the ordinary path.
exec $setsid /bin/sh -c "\${1%?}" "\$0"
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
     * Checks whether the host can launch, observe and safely signal an owned Linux session
     */
    public function supportsContainment(): bool
    {
        $pid = getmypid();
        if (
            PHP_OS_FAMILY !== 'Linux' || !function_exists('posix_kill') || !function_exists('proc_open')
            || !function_exists('proc_close') || !is_executable(self::SETSID) || !is_executable(self::PERL)
            || $this->isSigchildEnabled() || !is_readable('/proc')
            || !str_starts_with((string) @file_get_contents('/proc/self/stat'), $pid.' ')
        ) {
            return false;
        }

        $stat = self::readStat('/proc/'.$pid.'/stat');

        return $stat['live'] && self::listProcessStatPaths() !== null
            && self::signalSessionMember((int) $pid, $stat['session'], 0);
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
     * Ensures the owned shell session is stopped before Symfony reaps the leader
     */
    public function stop(float $timeout = 10, ?int $signal = null): ?int
    {
        $this->stopping = true;
        try {
            $pid = $this->getPid();
            if ($pid !== null) {
                // Stop the launcher first, even if it has not yet called setsid. Do not reap it yet:
                // the unreaped child keeps its PID (and thus the session ID) from being reused.
                posix_kill($pid, self::KILL);
                do {
                    usleep(1000);
                    $stat = self::readStat('/proc/'.$pid.'/stat');
                } while ($stat['live']);

                if ($stat['session'] === $pid) {
                    while (!self::stopSessionMembers($pid)) {
                        usleep(1000);
                    }
                }
            }

            return parent::stop(0);
        } finally {
            $this->stopping = false;
        }
    }

    /**
     * Sends stop signals and returns whether the owned session is confirmed stopped
     */
    private static function stopSessionMembers(int $session): bool
    {
        $paths = self::listProcessStatPaths();
        if ($paths === null) {
            // Keep waiting rather than release the job's lock on an unverified scan.
            return false;
        }

        $liveMemberFound = false;
        foreach ($paths as $path) {
            $stat = self::readStat($path);
            if ($stat['session'] !== $session || !$stat['live']) {
                continue;
            }

            $liveMemberFound = true;
            self::signalSessionMember((int) basename(dirname($path)), $session, self::KILL);
        }

        return !$liveMemberFound;
    }

    /**
     * Returns the procfs scan only if it includes this running process
     *
     * @return list<string>|null
     */
    private static function listProcessStatPaths(): ?array
    {
        if (!function_exists('glob')) {
            return null;
        }

        $paths = @glob('/proc/[0-9]*/stat', GLOB_NOSORT);

        return $paths !== false && in_array('/proc/'.getmypid().'/stat', $paths, true) ? $paths : null;
    }

    /**
     * Sends a signal to a session member without risking a reused numeric PID
     */
    private static function signalSessionMember(int $pid, int $session, int $signal): bool
    {
        // Open the pidfd before checking membership, then signal that same process through the fd.
        $signaler = @proc_open(
            [self::PERL, '-T', '-e', self::PIDFD_SIGNAL, '--', (string) $pid, (string) $session, (string) $signal],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            '/',
            []
        );

        return is_resource($signaler) && proc_close($signaler) === 0;
    }

    /**
     * Reads liveness and session from procfs
     *
     * @return array{live: bool, session: int}
     */
    private static function readStat(string $path): array
    {
        $contents = (string) @file_get_contents($path);
        // comm (the executable name) can contain whitespace and closing parentheses.
        $fields = explode(' ', substr($contents, (int) strrpos($contents, ')') + 2), 19);
        // A thread group leader can be a zombie while other threads are still executing.
        $live = !in_array($fields[0] ?: 'X', ['Z', 'X'], true) || (int) ($fields[17] ?? 0) > 1;

        return ['live' => $live, 'session' => (int) ($fields[3] ?? 0)];
    }
}
