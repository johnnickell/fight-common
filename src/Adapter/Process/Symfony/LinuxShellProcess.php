<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Process\Symfony;

use Fight\Common\Application\Process\Process;
use Symfony\Component\Process\Exception\InvalidArgumentException;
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
        $command = $process->command();
        // Pass the script as its own argument so neither the launcher nor quoting consumes its Linux argument budget.
        $contained = new self(
            [self::SETSID, '/bin/sh', '-c', self::expandPlaceholders($command, $process->environment() ?? []), 'sh'],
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
     * Resolves Symfony shell placeholders before passing the script as a single argument
     *
     * @phpstan-param array<string, string> $environment
     */
    private static function expandPlaceholders(string $command, array $environment): string
    {
        $resolvedEnvironment = null;

        return (string) preg_replace_callback(
            '/"\$\{:([_a-zA-Z]++[_a-zA-Z0-9]*+)\}"/',
            static function (array $matches) use ($command, $environment, &$resolvedEnvironment): string {
                $resolvedEnvironment ??= self::placeholderEnvironment($environment);
                $name = $matches[1];
                $value = $resolvedEnvironment[$name] ?? null;
                if ($value === null || $value === false) {
                    throw new InvalidArgumentException(
                        sprintf('Command line is missing a value for parameter "%s": ', $name).$command
                    );
                }

                $value = (string) $value;

                return $value === '' ? '""' : "'".str_replace("'", "'\\''", $value)."'";
            },
            $command
        );
    }

    /**
     * Resolves placeholder inputs using Symfony's Linux environment precedence and request-variable filter
     *
     * Array argument mode bypasses Symfony Process's shell placeholder handling.
     * Keep this in step with Process::getDefaultEnv() and Process::start().
     *
     * @phpstan-param array<string, string> $environment
     *
     * @return array<string, mixed>
     */
    private static function placeholderEnvironment(array $environment): array
    {
        $inheritedEnvironment = getenv();
        $inheritedEnvironment = $_ENV + (array_intersect_key($inheritedEnvironment, $_SERVER) ?: $inheritedEnvironment);
        if (!in_array(php_sapi_name(), ['cli', 'phpdbg', 'embed'], true)) {
            foreach (array_keys($inheritedEnvironment) as $name) {
                if (
                    str_starts_with($name, 'HTTP_') || str_starts_with($name, 'ORIG_')
                    || str_starts_with($name, 'REDIRECT_') || in_array($name, [
                        'AUTH_TYPE', 'CONTENT_LENGTH', 'CONTENT_TYPE', 'DOCUMENT_ROOT', 'DOCUMENT_URI',
                        'GATEWAY_INTERFACE', 'HTTPS', 'PATH_INFO', 'PATH_TRANSLATED', 'PHP_AUTH_DIGEST',
                        'PHP_AUTH_PW', 'PHP_AUTH_USER', 'PHP_SELF', 'QUERY_STRING', 'REMOTE_ADDR', 'REMOTE_HOST',
                        'REMOTE_IDENT', 'REMOTE_PORT', 'REMOTE_USER', 'REQUEST_METHOD', 'REQUEST_SCHEME',
                        'REQUEST_TIME', 'REQUEST_TIME_FLOAT', 'REQUEST_URI', 'SCRIPT_FILENAME', 'SCRIPT_NAME',
                        'SCRIPT_URI', 'SCRIPT_URL', 'SERVER_ADDR', 'SERVER_ADMIN', 'SERVER_NAME', 'SERVER_PORT',
                        'SERVER_PROTOCOL', 'SERVER_SIGNATURE', 'SERVER_SOFTWARE'
                    ], true)
                ) {
                    unset($inheritedEnvironment[$name]);
                }
            }
        }

        $defaults = array_diff_key($inheritedEnvironment, $environment);
        if (isset($defaults['SYMFONY_DOTENV_VARS']) && $environment !== []) {
            $dotenvNames = explode(',', (string) $defaults['SYMFONY_DOTENV_VARS']);
            $defaults['SYMFONY_DOTENV_VARS'] = implode(',', array_diff($dotenvNames, array_keys($environment)));
        }

        return $environment + $defaults;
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
