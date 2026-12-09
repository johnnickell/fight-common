<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Process\Symfony;

use Closure;
use Fight\Common\Application\Process\Exception\ProcessException;
use Fight\Common\Application\Process\Exception\ProcessFailedException;
use Fight\Common\Application\Process\Process;
use Fight\Common\Application\Process\ProcessErrorBehavior;
use Fight\Common\Application\Process\ProcessRunner;
use Fight\Common\Domain\Collection\Contract\Queue;
use Fight\Common\Domain\Collection\LinkedQueue;
use Fight\Common\Domain\Exception\DomainException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Process\Process as SymfonyProcess;
use Throwable;

/**
 * Class SymfonyProcessRunner
 */
final class SymfonyProcessRunner implements ProcessRunner
{
    /**
     * @var Queue<Process>
     */
    private Queue $queue;
    /**
     * Each attempt has its own array key; a child may already have exited when its PID is read.
     *
     * @var array<int, array{iteration: int, original: Process, process: SymfonyProcess, pid: int}>
     */
    private array $processes = [];
    private bool $stopping = false;
    private readonly int $delay;

    /**
     * Constructs SymfonyProcessRunner
     *
     * @throws DomainException When delay is less than 1 or maxConcurrent is negative
     */
    public function __construct(
        private readonly ?LoggerInterface $logger = null,
        private readonly int $maxConcurrent = 1,
        int $delay = 1000,
        private readonly int $tries = 3,
        private readonly string $logLevel = LogLevel::DEBUG,
        private readonly ?Closure $processFactory = null
    ) {
        if ($delay < 1) {
            throw new DomainException(
                sprintf('%s expects delay to be a natural number', __METHOD__)
            );
        }

        if ($maxConcurrent < 0) {
            throw new DomainException(sprintf('%s: maxConcurrent must be non-negative', __METHOD__));
        }

        $this->delay = $delay;
        $this->queue = LinkedQueue::of(Process::class);
    }

    /**
     * @inheritDoc
     */
    public function attach(Process $process): void
    {
        $this->queue->enqueue($process);
    }

    /**
     * @inheritDoc
     */
    public function clear(): void
    {
        $this->queue = LinkedQueue::of(Process::class);
        $this->processes = [];
    }

    /**
     * @inheritDoc
     */
    public function run(?ProcessErrorBehavior $errorBehavior = null): void
    {
        $errorBehavior ??= ProcessErrorBehavior::EXCEPTION;

        try {
            while (!$this->queue->isEmpty()) {
                $this->init($errorBehavior);
                $this->tick($errorBehavior);
            }

            while ($this->processes !== []) {
                $this->tick($errorBehavior);
            }
        } catch (Throwable $throwable) {
            $this->stop();

            throw $throwable;
        }

        $this->clear();
    }

    /**
     * Starts the next queued process if the concurrency limit allows
     *
     * @throws ProcessException When startup fails and behavior is EXCEPTION
     */
    private function init(ProcessErrorBehavior $errorBehavior): void
    {
        if ($this->maxConcurrent !== 0 && count($this->processes) >= $this->maxConcurrent) {
            return;
        }

        try {
            /**
             * @var Process $process
             */
            $process = $this->queue->dequeue();
            $symfonyProcess = $this->exchangeProcess($process);

            $this->startProcess(
                $symfonyProcess,
                $process->stdout(),
                $process->stderr(),
                $process->isOutputDisabled()
            );

            $this->processes[] = [
                'iteration' => 1,
                'original'  => $process,
                'process'   => $symfonyProcess,
                'pid'       => (int) $symfonyProcess->getPid()
            ];

            $this->logProcessStarted($symfonyProcess);
        } catch (ProcessException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            if ($errorBehavior === ProcessErrorBehavior::EXCEPTION) {
                throw new ProcessException($exception->getMessage(), (int) $exception->getCode(), $exception);
            }
        }
    }

    /**
     * Checks all running processes for completion or failure
     *
     * @throws ProcessFailedException When a process exits with a non-zero code
     * @throws ProcessException When an unexpected error occurs and behavior is EXCEPTION
     */
    private function tick(ProcessErrorBehavior $errorBehavior): void
    {
        usleep($this->delay);

        try {
            foreach ($this->processes as $attemptId => $processData) {
                /**
                 * @var SymfonyProcess $symfonyProcess
                 */
                $symfonyProcess = $processData['process'];
                $symfonyProcess->checkTimeout();

                if ($symfonyProcess->isRunning()) {
                    continue;
                }

                unset($this->processes[$attemptId]);

                if ($symfonyProcess->isSuccessful()) {
                    continue;
                }

                $this->logProcessFailed($symfonyProcess);

                if ($errorBehavior === ProcessErrorBehavior::RETRY) {
                    /**
                     * @var Process $processDescriptor
                     */
                    $processDescriptor = $processData['original'];
                    $iteration = $processData['iteration'];

                    if ($iteration >= $this->tries) {
                        throw new ProcessFailedException(
                            $this->buildFailureMessage($symfonyProcess)
                        );
                    }

                    $retryProcess = $this->exchangeProcess($processDescriptor);
                    $this->startProcess(
                        $retryProcess,
                        $processDescriptor->stdout(),
                        $processDescriptor->stderr(),
                        $processDescriptor->isOutputDisabled()
                    );

                    $this->processes[] = [
                        'iteration' => $iteration + 1,
                        'original'  => $processDescriptor,
                        'process'   => $retryProcess,
                        'pid'       => (int) $retryProcess->getPid()
                    ];

                    $this->logProcessRestarted($retryProcess);
                }

                if ($errorBehavior === ProcessErrorBehavior::EXCEPTION) {
                    throw new ProcessFailedException(
                        $this->buildFailureMessage($symfonyProcess)
                    );
                }
            }
        } catch (ProcessException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            if ($errorBehavior === ProcessErrorBehavior::EXCEPTION) {
                throw new ProcessException($exception->getMessage(), (int) $exception->getCode(), $exception);
            }
        }
    }

    /**
     * Starts a Symfony process with optional output callbacks
     */
    private function startProcess(
        SymfonyProcess $process,
        mixed $stdout = null,
        mixed $stderr = null,
        bool $outputDisabled = false
    ): void {
        if ($outputDisabled) {
            $process->start();

            return;
        }

        $stdoutType = SymfonyProcess::OUT;

        $process->start(function ($outputType, $outputChunk) use ($stdout, $stderr, $stdoutType): void {
            if ($this->stopping) {
                return;
            }

            if ($outputType === $stdoutType) {
                if ($stdout !== null) {
                    call_user_func($stdout, $outputChunk);
                }
            } else {
                if ($stderr !== null) {
                    call_user_func($stderr, $outputChunk);
                }
            }
        });
    }

    /**
     * Creates a Symfony process from an application Process descriptor
     */
    private function exchangeProcess(Process $process): SymfonyProcess
    {
        if ($process->requiresContainment() && $process->timeout() > 0.0) {
            $symfonyProcess = LinuxShellProcess::forDescriptor($process);
            if ($this->processFactory !== null || !$symfonyProcess->supportsContainment()) {
                throw new ProcessException(
                    'Timed shell jobs require the built-in Linux launcher with setsid, ext-posix, procfs and pidfds'
                );
            }
        } else {
            if ($this->processFactory instanceof Closure) {
                return ($this->processFactory)($process);
            }

            $symfonyProcess = SymfonyProcess::fromShellCommandline(
                $process->command(),
                $process->directory(),
                $process->environment(),
                $process->input(),
                $process->timeout()
            );
        }

        if ($process->isOutputDisabled()) {
            $symfonyProcess->disableOutput();
        }

        return $symfonyProcess;
    }

    /**
     * Builds a failure message from a completed process
     */
    private function buildFailureMessage(SymfonyProcess $process): string
    {
        return sprintf(
            'Process "%s" failed with exit code %d(%s)',
            $process->getCommandLine(),
            $process->getExitCode(),
            $process->getExitCodeText()
        );
    }

    /**
     * Attempts to stop every tracked process and discards queued commands
     */
    private function stop(): void
    {
        // Symfony drains output while stopping; user callbacks must not interrupt cleanup.
        $this->stopping = true;

        try {
            foreach (array_keys($this->processes) as $attemptId) {
                $pid = $this->processes[$attemptId]['pid'];
                try {
                    try {
                        $this->processes[$attemptId]['process']->stop(0);
                    } finally {
                        // Releasing a factory-supplied process can call its stop method again.
                        unset($this->processes[$attemptId]);
                    }
                } catch (Throwable $stopFailure) {
                    $this->reportStopFailure($pid, $stopFailure);
                }
            }
        } finally {
            $this->clear();
            $this->stopping = false;
        }
    }

    /**
     * Reports a failed stop without interrupting cleanup or replacing the run failure
     */
    private function reportStopFailure(int $pid, Throwable $stopFailure): void
    {
        $message = sprintf('[Process]: Could not stop process %d; it may still be running', $pid);

        try {
            if ($this->logger instanceof LoggerInterface) {
                $this->logger->error($message, ['exception' => $stopFailure]);

                return;
            }
        } catch (Throwable) {
            // Fall back to PHP's error log if the configured logger fails.
        }

        try {
            error_log($message);
        } catch (Throwable) {
            // Reporting is best effort; the remaining stops still need to run.
        }
    }

    /**
     * Logs that a process has started
     */
    private function logProcessStarted(SymfonyProcess $process): void
    {
        if (!$this->logger instanceof LoggerInterface) {
            return;
        }

        $this->logger->log(
            $this->logLevel,
            sprintf(
                '[Process]: "%s" started; Working directory: %s',
                $process->getCommandLine(),
                $process->getWorkingDirectory()
            )
        );
    }

    /**
     * Logs that a process has been restarted
     */
    private function logProcessRestarted(SymfonyProcess $process): void
    {
        if (!$this->logger instanceof LoggerInterface) {
            return;
        }

        $this->logger->log(
            $this->logLevel,
            sprintf(
                '[Process]: "%s" restarted; Working directory: %s',
                $process->getCommandLine(),
                $process->getWorkingDirectory()
            )
        );
    }

    /**
     * Logs that a process has failed
     */
    private function logProcessFailed(SymfonyProcess $process): void
    {
        if (!$this->logger instanceof LoggerInterface) {
            return;
        }

        $this->logger->error(
            sprintf(
                '[Process]: "%s" failed; Exit code: %s(%s); Working directory: %s',
                $process->getCommandLine(),
                $process->getExitCode(),
                $process->getExitCodeText(),
                $process->getWorkingDirectory()
            )
        );

        if ($process->isOutputDisabled()) {
            return;
        }

        $this->logger->log(
            $this->logLevel,
            sprintf(
                '[Process]: Output: {%s}; Error output: {%s}',
                $process->getOutput(),
                $process->getErrorOutput()
            )
        );
    }

    /**
     * Handles SymfonyProcessRunner destruct
     */
    public function __destruct()
    {
        $this->stop();
    }
}
