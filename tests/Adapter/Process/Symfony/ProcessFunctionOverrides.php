<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Process\Symfony {
    use Closure;

    final class ProcessFunctionOverrides
    {
        /** @var (Closure(string): bool)|null */
        public static ?Closure $errorLog = null;
        public static ?ProcessFunctionOverrides $host = null;

        /** @var array<string, string> */
        public array $stats = [];
        /** @var list<list<string>|false> */
        public array $globResults = [];
        public bool $globAvailable = true;
        /** @var list<list<string>> */
        public array $signalerCalls = [];
        /** @var list<array{int, int}> */
        public array $launcherSignals = [];
        public int $signalerExitCode = 0;
        public int $shellExitCode = 0;
        public bool $shellStarted = false;
        public ?string $shellScript = null;
        public string $sapiName = 'cli';
        public bool $failStart = false;
        public bool $running = false;
        public string $output = '';
        public string $errorOutput = '';
        public string $stopOutput = '';
        /** @var resource|null */
        public mixed $stdout = null;

        public function putStat(int $pid, string $state, int $session, int $threads = 1): void
        {
            $this->stats['/proc/'.$pid.'/stat'] = "$pid (test ) executable) $state 1 $pid $session"
                .str_repeat(' 0', 13)." $threads";
        }

        public function writePipe(string $output): mixed
        {
            $pipe = fopen('php://memory', 'w+');
            fwrite($pipe, $output);
            rewind($pipe);

            return $pipe;
        }
    }
}

namespace Fight\Common\Adapter\Process\Symfony {
    use Fight\Test\Common\Adapter\Process\Symfony\ProcessFunctionOverrides;

    function error_log(string $message): bool
    {
        $write = ProcessFunctionOverrides::$errorLog;

        return $write === null ? \error_log($message) : $write($message);
    }

    function php_sapi_name(): string
    {
        return ProcessFunctionOverrides::$host?->sapiName ?? \php_sapi_name();
    }

    function getmypid(): int|false
    {
        return ProcessFunctionOverrides::$host === null ? \getmypid() : 99;
    }

    function file_get_contents(string $filename): string|false
    {
        $host = ProcessFunctionOverrides::$host;
        if ($host === null) {
            return \file_get_contents($filename);
        }

        return $host->stats[$filename] ?? false;
    }

    function is_executable(string $filename): bool
    {
        return ProcessFunctionOverrides::$host !== null || \is_executable($filename);
    }

    function is_readable(string $filename): bool
    {
        return ProcessFunctionOverrides::$host !== null || \is_readable($filename);
    }

    function function_exists(string $function): bool
    {
        $host = ProcessFunctionOverrides::$host;

        return $function === 'glob' && $host !== null ? $host->globAvailable : \function_exists($function);
    }

    function glob(string $pattern, int $flags): array|false
    {
        $host = ProcessFunctionOverrides::$host;
        if ($host === null) {
            return \glob($pattern, $flags);
        }

        if ($host->globResults !== []) {
            return array_shift($host->globResults);
        }

        return array_values(array_diff(array_keys($host->stats), ['/proc/self/stat']));
    }

    function posix_kill(int $pid, int $signal): bool
    {
        $host = ProcessFunctionOverrides::$host;
        if ($host === null) {
            return \posix_kill($pid, $signal);
        }

        $host->launcherSignals[] = [$pid, $signal];
        $host->running = false;
        $host->stats['/proc/'.$pid.'/stat'] = str_replace(' S ', ' Z ', $host->stats['/proc/'.$pid.'/stat']);
        if (is_resource($host->stdout) && $host->stopOutput !== '') {
            ftruncate($host->stdout, 0);
            rewind($host->stdout);
            fwrite($host->stdout, $host->stopOutput);
            rewind($host->stdout);
        }

        return true;
    }

    function proc_open(array $command, array $descriptors, &$pipes, string $cwd, array $environment): mixed
    {
        $host = ProcessFunctionOverrides::$host;
        if ($host === null) {
            return \proc_open($command, $descriptors, $pipes, $cwd, $environment);
        }

        $host->signalerCalls[] = array_slice($command, -3);
        [$pid, $session, $signal] = array_map(intval(...), array_slice($command, -3));
        if ($signal === 9 && $host->signalerExitCode === 0) {
            $host->putStat($pid, 'Z', $session);
        }

        return fopen('php://memory', 'r+');
    }

    function proc_close($process): int
    {
        $host = ProcessFunctionOverrides::$host;
        if ($host === null) {
            return \proc_close($process);
        }

        fclose($process);

        return $host->signalerExitCode;
    }
}

namespace Symfony\Component\Process {
    use Fight\Test\Common\Adapter\Process\Symfony\ProcessFunctionOverrides;

    function proc_open($command, $descriptors, &$pipes, $cwd = null, $environment = null, $options = []): mixed
    {
        $host = ProcessFunctionOverrides::$host;
        if ($host === null) {
            return \proc_open($command, $descriptors, $pipes, $cwd, $environment, $options);
        }

        if ($host->failStart) {
            return false;
        }

        $host->shellStarted = true;
        $host->shellScript = is_array($command) ? $command[3] : $command;
        $pipes = [];
        if ($host->output !== '' || $host->stopOutput !== '') {
            $host->stdout = $pipes[1] = $host->writePipe($host->output);
        }
        if ($host->errorOutput !== '') {
            $pipes[2] = $host->writePipe($host->errorOutput);
        }

        return fopen('php://memory', 'r+');
    }

    function proc_get_status($process): array
    {
        $host = ProcessFunctionOverrides::$host;
        if ($host === null) {
            return \proc_get_status($process);
        }

        return ['pid' => 200, 'running' => $host->running, 'exitcode' => $host->shellExitCode, 'signaled' => false];
    }

    function proc_close($process): int
    {
        $host = ProcessFunctionOverrides::$host;
        if ($host === null) {
            return \proc_close($process);
        }

        fclose($process);

        return $host->shellExitCode;
    }
}

namespace Symfony\Component\Process\Pipes {
    use Fight\Test\Common\Adapter\Process\Symfony\ProcessFunctionOverrides;

    function stream_select(&$read, &$write, &$except, $seconds, $microseconds = null): int|false
    {
        if (ProcessFunctionOverrides::$host === null) {
            // Symfony's non-strict caller passes a float for the blocking poll interval.
            return \stream_select($read, $write, $except, $seconds, $microseconds === null ? null : (int) $microseconds);
        }

        return count($read ?? []) + count($write ?? []);
    }
}
