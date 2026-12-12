A cron-style job scheduler for PHP CLI processes. Jobs are registered with a name, a
schedule, and a command string or PHP callable. On each `run()` call the scheduler checks
which jobs are due and executes them with file-based exclusive locking to prevent
overlapping runs.

```
Application\Scheduler
├── Scheduler                           — Job registry and runner
└── Exception\
    ├── SchedulerException              — extends SystemException
    └── LockException                   — extends SchedulerException

Domain\Value\DateTime
└── Timezone                            — Immutable timezone value object
```

---

## Table of Contents

1. [Portable ProcessRunner Composition](#portable-processrunner-composition)
2. [Schedule Formats](#schedule-formats)
3. [Locking](#locking)
4. [Output Modes](#output-modes)
5. [Error Handling and Notification](#error-handling-and-notification)
6. [Max Runtime Guard](#max-runtime-guard)
7. [Timezone](#timezone)
8. [Symfony Configuration](#symfony-configuration)
9. [Usage Examples](#usage-examples)

---

## Portable ProcessRunner Composition

`Fight\Common\Application\Scheduler\Scheduler`

```php
use Fight\Common\Application\Scheduler\Scheduler;
use Fight\Common\Application\Process\ProcessRunner;
use Fight\Common\Domain\Value\DateTime\Timezone;

$scheduler = Scheduler::withProcessRunner(
    timezone:       new Timezone('America/New_York'),
    tempDirectory:  '/var/run/scheduler',
    processRunner:  $processRunner,    // ProcessRunner (required)
    logger:         $logger,           // ?LoggerInterface (default null)
    mailService:    $mailService,      // ?MailService (default null)
    fromEmail:      'cron@example.com'
);
```

Command jobs use a `Process` descriptor and execute through the Application-owned `ProcessRunner` port.
A custom runner must honor the descriptor's timed containment request or decline to launch it. The named factory is the supported construction path, even if the
schedule contains only callable jobs. Select the runner in the application composition root.

If upgrading from the legacy constructor or its implicit Symfony bridge, update the service configuration and
check the runner's output, failure reporting and notifications before switching scheduled workers. A custom
`processFactory` is no longer a Scheduler parameter. Use a `ProcessRunner` implementation, such as the Symfony
adapter, or adapt your own runner to that interface. The v2.0 removal inventory lists the removed contracts.

### Registering Jobs

**Callable job** — runs a PHP closure or callable:

```php
$scheduler->addJob(
    name:        'send-digest',
    schedule:    '0 8 * * *',       // daily at 08:00
    job:         fn() => $this->digestService->send(),
    enabled:     true,
    output:      false,
    maxRuntime:  120,
    notify:      ['ops@example.com'],
    environment: 'production'
);
```

**Shell command job** — runs an accepted command string through the configured `ProcessRunner`:

```php
$scheduler->addCommand(
    name:    'cache-warm',
    schedule: '*/15 * * * *',       // every 15 minutes
    command:  'bin/console cache:warmup --env=prod',
    output:   '/var/log/cache-warm.log'
);
```

### Running

```php
// Typically called from a cron entry that runs every minute:
// * * * * * php bin/scheduler.php

$scheduler->run();
```

`run()` checks jobs in registration order, skips disabled jobs and those not currently due,
and runs due jobs with exclusive locking. An invalid enabled one-off schedule aborts the current run
before later jobs are checked. Jobs that already ran are not undone.

### Callable Return Values

A callable job is considered successful if it returns `0`, `true`, or `null`. Any other
return value throws `SchedulerException`. Exceptions thrown inside the callable are caught,
logged, and (if configured) emailed — they do not propagate to the caller.

---

## Schedule Formats

Three formats are accepted for the `$schedule` parameter:

| Format | Example | Description |
|---|---|---|
| Cron expression | `'0 8 * * *'` | Standard 5-field cron, powered by `dragonmantank/cron-expression` |
| Datetime string | `'2026-12-31 23:59:00'` | Matches that local minute, regardless of seconds |
| Callable | `fn() => $myCondition` | Returns `true` when the job should run |

Use `Y-m-d H:i:s` for datetime strings. Invalid dates and times (for example, `2027-02-29 09:00:00` or
`2027-01-01 24:00:00`) are rejected rather than shifted to a different minute. This rejection happens while
checking whether an enabled job is due, before job execution. It stops the current `run()` call; it is not
handled like an exception thrown by a job callable.

The callable form is useful for event-driven or condition-based scheduling:

```php
$scheduler->addJob('cleanup', fn() => $this->isMaintenanceWindow(), $callable);
```

---

## Locking

Each job takes an exclusive file lock before running. This prevents overlap only between
processes that lock the same file. Lock files are written to `$tempDirectory` with names
based on the job name (lowercased, special characters stripped):

- `My Nightly Job!` → `my_nightly_job.lock`

Use separate lock directories for unrelated applications. A lock does not coordinate hosts
with separate filesystems or record that a scheduled occurrence already ran. If you need
either guarantee, coordinate runs in the application and make job effects safe to repeat.

If another process holds the lock, the scheduler skips the job and normally logs at `DEBUG`.
A held lock can instead trigger the [runtime guard](#max-runtime-guard). If the scheduler itself holds
the lock (e.g., via a recursive call), it skips the job and logs a `RuntimeException` as an error.

On timeout, `SymfonyProcessRunner` stops the job's shell and foreground workers in the job's Linux
session, including workers in different process groups. It discards queued commands before the scheduler
reports the timeout and releases the job's lock. Later due jobs start under their own locks. Deliberately
detached workers are not covered.

With `SymfonyProcessRunner`, timed shell jobs use the built-in [Linux launcher](../process/index.md#symfonyprocessrunner). Linux containers
and VMs are the supported baseline; WSL is secondary and unverified, and native macOS is deferred.
On a host without the required launcher support, or with a custom Symfony process factory, the runner
reports failure before starting the job. The job is not run without containment. Callable jobs and
`maxRuntime` (the stale-lock guard) are unchanged.

---

## Output Modes

The `$output` parameter controls where job output is written:

| Value | Behavior |
|---|---|
| `false` (default) | Output is suppressed |
| `true` | Output is echoed to stdout |
| `'/path/to/file.log'` | Output is appended to the specified file |

---

## Error Handling and Notification

When a job fails the scheduler:

1. Logs the error via `LoggerInterface::error()` (if a logger is configured)
2. Sends a failure email (if a `MailService` and `$notify` addresses are configured)

The notification email includes the environment, error message, code, file, line, and
full stack trace. Treat recipients and mail transport as privileged operational configuration.
The `$notify` parameter accepts an array of addresses or a comma-separated string:

```php
$scheduler->addJob(
    name:        'import',
    schedule:    '0 2 * * *',
    job:         $importCallable,
    notify:      'alice@example.com, bob@example.com',
    environment: 'production'
);
```

Job execution failures are caught, logged, and handed to notification when configured; they do not
normally propagate from `run()`. A failure from the mail transport itself can throw `MailException`,
so the scheduler entry point should still have a top-level failure policy.

---

## Max Runtime Guard

The scheduler tries to acquire the lock before checking `$maxRuntime` (in seconds). If it can
acquire the lock, the due job runs even if the file is old and contains a live process ID (PID).
The file and the saved PID do not prove that a lock is held.

If another process still holds the lock after retries, the scheduler skips the job. With
`$maxRuntime` set, it uses `posix_kill()` to check whether the saved PID is active and uses the
file's modification time to estimate the lock's age. If the PID is active and the age exceeds
`$maxRuntime`, the scheduler logs a `SchedulerException` and emails it when configured. Leave
`$maxRuntime` unset on hosts without `ext-posix`.

```php
$scheduler->addJob('long-import', '0 1 * * *', $callable, maxRuntime: 3600);
```

---

## Timezone

`Fight\Common\Domain\Value\DateTime\Timezone`

An immutable value object that wraps a `DateTimeZone` name with construction-time
validation. Passed to `Scheduler` to anchor cron and datetime schedule comparisons.

```php
use Fight\Common\Domain\Value\DateTime\Timezone;

$timezone = new Timezone('America/Chicago');
$timezone->value();     // 'America/Chicago'
(string) $timezone;     // 'America/Chicago'

Timezone::fromString('Europe/London');  // factory method

new Timezone('Not/Real');  // throws DomainException
```

Cron expressions and exact datetime strings are evaluated in this configured time zone. Daylight
saving transitions can skip or repeat local wall-clock times; choose UTC when a stable cadence is
more important than local-time alignment, and make jobs idempotent when duplicate invocation would
be consequential.

---

## Symfony Configuration

```yaml
# config/packages/common_scheduler.yaml

services:
    _defaults:
        autowire: true
        autoconfigure: true

    Fight\Common\Domain\Value\DateTime\Timezone:
        arguments:
            - '%env(APP_TIMEZONE)%'

    Fight\Common\Application\Scheduler\Scheduler:
        factory: ['Fight\Common\Application\Scheduler\Scheduler', 'withProcessRunner']
        arguments:
            $timezone: '@Fight\Common\Domain\Value\DateTime\Timezone'
            $tempDirectory: '%kernel.cache_dir%/scheduler'
            $processRunner: '@Fight\Common\Application\Process\ProcessRunner'
            $logger: '@logger'
            $mailService: '@Fight\Common\Application\Mail\MailService'
            $fromEmail: '%env(SCHEDULER_FROM_EMAIL)%'

    Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner: ~

    Fight\Common\Application\Process\ProcessRunner:
        alias: Fight\Common\Adapter\Process\Symfony\SymfonyProcessRunner
```

Then add the entry point to the project (e.g. `bin/scheduler.php`):

```php
#!/usr/bin/env php
<?php

require __DIR__.'/../vendor/autoload.php';

$scheduler = $container->get(Scheduler::class);

$scheduler->addCommand(
    'cache-warm',
    '*/15 * * * *',
    'bin/console cache:warmup --env=prod',
    output: '/var/log/scheduler/cache-warm.log',
    notify: 'ops@example.com'
);

$scheduler->addJob('report', '0 6 * * 1', fn() => $container->get(WeeklyReporter::class)->run());

$scheduler->run();
```

And the crontab entry that runs every minute:

```
* * * * * /usr/bin/php /var/www/html/bin/scheduler.php >> /var/log/scheduler.log 2>&1
```

---

## Usage Examples

### Basic Cron Job

```php
$scheduler->addJob(
    name:     'send-reminders',
    schedule: '0 9 * * *',        // 09:00 every day
    job:      fn() => $reminderService->sendAll()
);

$scheduler->run();
```

### Logging Output to a File

```php
$scheduler->addCommand(
    name:     'database-backup',
    schedule: '0 0 * * *',
    command:  'bin/backup.sh',
    output:   '/var/log/backup.log',
    notify:   'dba@example.com'
);
```

### Conditional Schedule

```php
$scheduler->addJob(
    name:     'maintenance-cleanup',
    schedule: fn() => $this->featureFlags->isMaintenanceWindow(),
    job:      fn() => $this->cleanupService->run()
);
```

### One-Time Scheduled Run

```php
$scheduler->addJob(
    name:     'data-migration',
    schedule: '2026-12-01 02:00:00',
    job:      fn() => $migrationService->run()
);
```

### Disabled Job

```php
$scheduler->addJob(
    name:     'experimental-sync',
    schedule: '*/5 * * * *',
    job:      $syncCallable,
    enabled:  false   // won't run until re-enabled
);
```
