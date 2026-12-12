<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Messaging\Command;

use Fight\Common\Application\Messaging\Command\CommandFilter;
use Fight\Common\Application\Observability\MetricsCollector;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Throwable;

/**
 * Class MetricsCommandFilter
 */
final readonly class MetricsCommandFilter implements CommandFilter
{
    private MetricsCollector $metricsCollector;

    /**
     * Constructs MetricsCommandFilter
     */
    public function __construct(MetricsCollector $metrics)
    {
        $this->metricsCollector = $metrics;
    }

    /**
     * @inheritDoc
     */
    public function process(CommandMessage $commandMessage, callable $next): void
    {
        $tags = ['type' => $commandMessage->payloadType()->toClassName()];
        $startedAtNanoseconds = hrtime(true);
        $throwable = null;

        try {
            $next($commandMessage);
        } catch (Throwable $throwable) {
            throw $throwable;
        } finally {
            $elapsedMilliseconds = (hrtime(true) - $startedAtNanoseconds) / 1e6;
            $counterName = 'command.executed';
            $counterTags = $tags;
            if ($throwable !== null) {
                $counterName = 'command.failed';
                $counterTags['exception'] = $throwable::class;
            }

            try {
                $this->metricsCollector->increment($counterName, $counterTags);
            } catch (Throwable) {
                // A failed counter must not prevent recording latency.
            }

            try {
                $this->metricsCollector->histogram('command.latency_ms', $elapsedMilliseconds, $tags);
            } catch (Throwable) {
                // A failed metric must not replace the command outcome.
            }
        }
    }
}
