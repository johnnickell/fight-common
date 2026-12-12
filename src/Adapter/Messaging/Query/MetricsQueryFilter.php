<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Messaging\Query;

use Fight\Common\Application\Messaging\Query\QueryFilter;
use Fight\Common\Application\Observability\MetricsCollector;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Throwable;

/**
 * Class MetricsQueryFilter
 */
final readonly class MetricsQueryFilter implements QueryFilter
{
    private MetricsCollector $metricsCollector;

    /**
     * Constructs MetricsQueryFilter
     */
    public function __construct(MetricsCollector $metrics)
    {
        $this->metricsCollector = $metrics;
    }

    /**
     * @inheritDoc
     */
    public function process(QueryMessage $queryMessage, callable $next): void
    {
        $tags = ['type' => $queryMessage->payloadType()->toClassName()];
        $startedAtNanoseconds = hrtime(true);
        $throwable = null;

        try {
            $next($queryMessage);
        } catch (Throwable $throwable) {
            throw $throwable;
        } finally {
            $elapsedMilliseconds = (hrtime(true) - $startedAtNanoseconds) / 1e6;
            $counterName = 'query.executed';
            $counterTags = $tags;
            if ($throwable !== null) {
                $counterName = 'query.failed';
                $counterTags['exception'] = $throwable::class;
            }

            try {
                $this->metricsCollector->increment($counterName, $counterTags);
            } catch (Throwable) {
                // A failed counter must not prevent recording latency.
            }

            try {
                $this->metricsCollector->histogram('query.latency_ms', $elapsedMilliseconds, $tags);
            } catch (Throwable) {
                // A failed metric must not replace the query outcome.
            }
        }
    }
}
