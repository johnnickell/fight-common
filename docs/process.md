A port-and-adapter layer for running shell processes. `Process` describes what to run;
`ProcessRunner` manages a queue of processes, controls concurrency, and handles failures.
`SymfonyProcessRunner` is the concrete adapter backed by `symfony/process`.

```
Application\Process
├── Process                             — Immutable process descriptor
├── ProcessBuilder                      — Fluent builder for Process
├── ProcessRunner (interface)           — attach(), clear(), run()
├── ProcessErrorBehavior (enum: int)    — EXCEPTION, IGNORE, RETRY
└── Exception\
    ├── ProcessException                — extends SystemException
    └── ProcessFailedException          — extends ProcessException

Adapter\Process
└── Symfony\
    └── SymfonyProcessRunner            — Concurrent runner via symfony/process
```

---

## Table of Contents

1. [Process](#process-descriptor)
2. [ProcessBuilder](#processbuilder)
3. [ProcessRunner](#processrunner)
4. [ProcessErrorBehavior](#processerrorbehavior)
5. [SymfonyProcessRunner](#symfonyprocessrunner)
6. [Symfony Configuration](#symfony-configuration)
7. [Usage Examples](#usage-examples)

---

## Process Descriptor

`Fight\Common\Application\Process\Process`

An immutable value object that describes a process to be run. All fields beyond `$command`
are optional.

```php
use Fight\Common\Application\Process\Process;

$process = new Process(
    command:        'bin/console cache:clear',
    directory:      '/var/www/html',
    environment:    ['APP_ENV' => 'prod'],
    input:          null,
    timeout:        60.0,          // seconds; null = no timeout (default 60.0)
    stdout:         $stdoutFn,     // callable(?string $outputChunk): void
    stderr:         $stderrFn,     // callable(?string $outputChunk): void
    outputDisabled: false
);
```

### Fields

| Method | Returns | Description |
|---|---|---|
| `command()` | `string` | Shell command string |
| `directory()` | `?string` | Working directory (null = inherit) |
| `environment()` | `?array<string, string>` | Additional env vars (null = inherit) |
| `input()` | `mixed` | Stdin input (string, resource, or null) |
| `timeout()` | `?float` | Timeout in seconds (null = unlimited) |
| `stdout()` | `callable\|null` | Called for each chunk of stdout output |
| `stderr()` | `callable\|null` | Called for each chunk of stderr output |
| `isOutputDisabled()` | `bool` | Whether output capturing is disabled |
| `requiresContainment()` | `bool` | Whether a timed command requires foreground process cleanup |

---

## ProcessBuilder

`Fight\Common\Application\Process\ProcessBuilder`

A fluent builder for constructing `Process` descriptors. Accepts an optional initial argument
list in the constructor (or via `create()`), then assembles the shell command using
`escapeshellarg` so that arguments with spaces or special characters are always safe.

```php
use Fight\Common\Application\Process\ProcessBuilder;

$process = ProcessBuilder::create('vendor/bin/phpunit')
    ->option('filter', 'test_my_feature')
    ->option('no-coverage')
    ->directory('/var/www/html')
    ->timeout(120)
    ->stdout(fn(string $outputChunk) => print($outputChunk))
    ->getProcess();
```

### Building the Command

The builder distinguishes between a **prefix** (fixed leading tokens, e.g. the executable)
and **arguments** (variable tokens appended after the prefix). Both are escaped and joined
with spaces when `getProcess()` is called.

```php
// Prefix + arguments
$process = ProcessBuilder::create()
    ->prefix(['php', 'artisan'])   // fixed executable tokens
    ->arg('migrate')               // positional argument
    ->option('force')              // --force
    ->short('n')                   // -n
    ->getProcess();
// → 'php' 'artisan' 'migrate' '--force' '-n'
```

### Methods

| Method | Description |
|---|---|
| `create(string\|array\|null $args)` | Static factory; accepts an initial argument string or list |
| `prefix(string\|array $prefix)` | Sets fixed leading tokens (replaces any previous prefix) |
| `shellCommand(string $command)` | Preserves an already accepted shell command, including operators and quoting |
| `arg(string $arg)` | Appends a positional argument; empty strings are ignored |
| `option(string $option, ?string $value)` | Appends a long option; `--` added if absent |
| `short(string $option, ?string $value)` | Appends a short option; `-` added if absent |
| `clearArgs()` | Removes all positional arguments (prefix unaffected) |
| `directory(?string $dir)` | Sets working directory |
| `input(mixed $input)` | Sets stdin; accepts string, resource, or null |
| `timeout(int\|float\|null $s)` | Sets timeout in seconds (default 60.0); null = unlimited |
| `setEnv(string $name, string $value)` | Adds or overrides an environment variable |
| `stdout(callable\|null $fn)` | Sets callback for stdout chunks |
| `stderr(callable\|null $fn)` | Sets callback for stderr chunks |
| `disableOutput()` | Disables output capturing |
| `enableOutput()` | Re-enables output capturing |
| `getProcess()` | Returns the built `Process`; throws `MethodCallException` if empty |

Use `shellCommand()` only when the entire command string is already trusted, such as a command accepted by
Scheduler configuration. For untrusted or independently supplied arguments, use `prefix()`, `arg()`,
`option()`, and `short()` so each token is escaped.

---

## ProcessRunner

`Fight\Common\Application\Process\ProcessRunner`

```php
interface ProcessRunner
{
    public function attach(Process $process): void;

    public function clear(): void;

    /**
     * @throws ProcessException
     */
    public function run(?ProcessErrorBehavior $errorBehavior = null): void;
}
```

Processes are queued via `attach()`, then started when `run()` is called. `run()` blocks until
the queue and active set are empty on success. Failure cleanup depends on the adapter.
Pass a `ProcessErrorBehavior` to control how failures are handled (defaults to
`EXCEPTION`).

---

## ProcessErrorBehavior

`Fight\Common\Application\Process\ProcessErrorBehavior`

```php
enum ProcessErrorBehavior: int
{
    case EXCEPTION = 1;   // Throw ProcessFailedException on non-zero exit (default)
    case IGNORE    = 2;   // Continue silently when a process fails
    case RETRY     = 3;   // Re-run failed processes up to the configured tries limit
}
```

---

## SymfonyProcessRunner

`Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner`

A queue-based, concurrent process runner built on `symfony/process`. Processes are
started up to the concurrency limit; as they finish, the next queued process is launched.
The runner checks each attempt's exit status even if the child exits before a PID is available.
If a run fails with an exception, the adapter attempts to stop each tracked process and discards the
remaining queue before propagating the original failure. A stop exception is reported separately to
the configured logger (or PHP's error log if no logger is available or it throws). If neither
reporting path works, cleanup still continues. A process whose stop failed may still be running. Attach new processes for the next run; queued commands from the
failed run will not start later.

The scheduler requests containment for timed shell jobs. The built-in Linux launcher starts each
such command in its own session and waits for the shell and foreground workers in that session to
stop on failure, even if they are in different process groups. Linux containers and VMs are the
supported baseline. They need `ext-posix`, util-linux `setsid` at `/usr/bin/setsid`, and readable
`/proc` for the same PID namespace. The launcher uses `/usr/bin/perl` with `syscall.ph` to open and
signal through Linux process descriptors (pidfds). A pidfd keeps signals from reaching an unrelated
process if the operating system reuses a process ID. The kernel and container policy must allow
pidfd signaling. PHP must not use Symfony's `--enable-sigchild` fallback or have another handler
reaping Symfony's children.
WSL is secondary and has not been verified; native macOS is not supported for this path yet.
Unsupported configurations and custom Symfony process factories are refused before launch;
there is no fallback to an uncontained timed shell. Deliberately detached workers are outside
this guarantee. Other commands, including untimed ones, keep their existing behavior.

```php
use Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner;

$processRunner = new SymfonyProcessRunner(
    logger:        $logger,       // ?LoggerInterface (default null)
    maxConcurrent: 4,             // max simultaneous processes; 0 = unlimited (default 1)
    delay:         1000,          // microseconds between polling ticks (default 1000)
    tries:         3,             // max attempts per process when using RETRY (default 3)
    logLevel:      LogLevel::DEBUG
);
```

### Concurrency

Set `maxConcurrent` to control how many processes run at the same time:

```php
$processRunner = new SymfonyProcessRunner(maxConcurrent: 8);

foreach ($jobs as $job) {
    $processRunner->attach(new Process($job->command()));
}

$processRunner->run();  // runs up to 8 at a time, blocks until all complete
```

A positive `maxConcurrent` limits simultaneous processes. `maxConcurrent: 0` disables
that limit. Negative values throw `Fight\Common\Domain\Exception\DomainException`
when constructing the runner, before any jobs are attached or run.

### Retry

When `ProcessErrorBehavior::RETRY` is passed to `run()`, a failed process is started again,
up to `$tries` total attempts:

```php
$processRunner = new SymfonyProcessRunner(tries: 5);

$processRunner->attach(new Process('bin/flaky-script'));
$processRunner->run(ProcessErrorBehavior::RETRY);
// attempts up to 5 times before throwing ProcessFailedException
```

### Logging

When a `LoggerInterface` is provided, the runner logs:
- Process started (at configured `$logLevel`)
- Process restarted after failure (at configured `$logLevel`)
- Process failed — includes exit code, exit code text, stdout, and stderr (at `error`)

### Output Callbacks

Attach per-process callbacks to stream output in real time:

```php
$process = ProcessBuilder::create('bin/long-running-task')
    ->stdout(fn(string $outputChunk) => $this->logger->info($outputChunk))
    ->stderr(fn(string $outputChunk) => $this->logger->error($outputChunk))
    ->getProcess();
```

---

## Symfony Configuration

```yaml
# config/packages/common_process.yaml

services:
    _defaults:
        autowire: true
        autoconfigure: true

    Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner:
        arguments:
            - '@logger'
            - 4        # maxConcurrent
            - 1000     # delay (µs)
            - 3        # tries

    Fight\Common\Application\Process\ProcessRunner:
        alias: Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner
```

---

## Usage Examples

### Running a Single Process

```php
use Fight\Common\Application\Process\ProcessBuilder;
use Fight\Common\Application\Process\ProcessRunner;

class CacheClearer
{
    public function __construct(private ProcessRunner $processRunner) {}

    public function clear(string $env): void
    {
        $this->processRunner->attach(
            ProcessBuilder::create('bin/console')
                ->arg('cache:clear')
                ->directory('/var/www/html')
                ->setEnv('APP_ENV', $env)
                ->getProcess()
        );

        $this->processRunner->run();
    }
}
```

### Running Jobs in Parallel

```php
$processRunner = new SymfonyProcessRunner(maxConcurrent: 4);

foreach ($files as $file) {
    $processRunner->attach(
        ProcessBuilder::create('bin/process-file')
            ->arg($file)
            ->getProcess()
    );
}

$processRunner->run();  // 4 at a time until all complete
```

### Ignoring Failures

```php
$processRunner->attach(new Process('bin/optional-cleanup'));
$processRunner->run(ProcessErrorBehavior::IGNORE);  // continue after non-zero exit; configured logging still applies
```

### Retrying Flaky Processes

```php
$processRunner = new SymfonyProcessRunner(tries: 3);
$processRunner->attach(
    ProcessBuilder::create('curl')
        ->arg('https://api.example.com/sync')
        ->getProcess()
);
$processRunner->run(ProcessErrorBehavior::RETRY);
// retries up to 3 times; throws ProcessFailedException if all attempts fail
```

### Streaming Output

```php
$lines = [];

$processRunner->attach(
    ProcessBuilder::create('bin/generate-report')
        ->stdout(function (string $outputChunk) use (&$lines): void {
            $lines[] = trim($outputChunk);
        })
        ->getProcess()
);

$processRunner->run();
```

## Operational guidance

- Prefer `prefix()`, `arg()`, `option()`, and `short()` whenever any token comes from configuration,
  a request, or another independently supplied value. Use `shellCommand()` only for a complete,
  already trusted command that intentionally needs shell syntax.
- Set a finite timeout unless the command is deliberately unbounded. `timeout(null)` disables the
  Symfony Process timeout and transfers termination responsibility to the consumer.
- Choose `RETRY` only for idempotent operations. The runner repeats the whole process descriptor;
  it cannot determine whether a failed attempt already produced a side effect.
- `maxConcurrent: 0` is unbounded. Size concurrency against CPU, memory, file descriptors, remote
  rate limits, and downstream connection pools.
- Output callbacks receive chunks, not guaranteed complete lines. Redact secrets before logging,
  and do not both disable output and expect callbacks or captured failure output.
