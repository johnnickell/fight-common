<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\Query;

use Error;
use Fight\Common\Adapter\Messaging\Query\MetricsQueryFilter;
use Fight\Common\Adapter\Messaging\Query\QueryPipeline;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Observability\MetricsCollector;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Test\Common\TestCase\UnitTestCase;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;

#[CoversClass(MetricsQueryFilter::class)]
#[UsesClass(QueryPipeline::class)]
class MetricsQueryFilterTest extends UnitTestCase
{
    public static function collectorModes(): array
    {
        return [
            'healthy collector' => [null],
            'throwing counter' => ['increment'],
            'throwing histogram' => ['histogram'],
        ];
    }

    #[DataProvider('collectorModes')]
    public function test_that_dispatch_preserves_query_result(?string $throwingMethod): void
    {
        $message = QueryMessage::create(new SampleMetricsQuery());
        $queryResult = ['matches' => 2];
        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('dispatch')->once()->with($message)->andReturn($queryResult);
        $pipeline = new QueryPipeline($queryBus);
        $pipeline->addFilter($this->createFilter($throwingMethod));

        self::assertSame($queryResult, $pipeline->dispatch($message));
    }

    #[DataProvider('collectorModes')]
    public function test_that_dispatch_preserves_query_failure(?string $throwingMethod): void
    {
        $message = QueryMessage::create(new SampleMetricsQuery());
        $handlerFailure = new Error('Query handler failed');
        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('dispatch')->once()->with($message)->andThrow($handlerFailure);
        $pipeline = new QueryPipeline($queryBus);
        $pipeline->addFilter($this->createFilter($throwingMethod, $handlerFailure));

        try {
            $pipeline->dispatch($message);
            self::fail('Expected the original handler failure');
        } catch (Error $actualFailure) {
            self::assertSame($handlerFailure, $actualFailure);
        }
    }

    private function createFilter(?string $throwingMethod, ?Error $handlerFailure = null): MetricsQueryFilter
    {
        $latencyTags = ['type' => SampleMetricsQuery::class];
        $counterTags = $handlerFailure === null ? $latencyTags : $latencyTags + ['exception' => $handlerFailure::class];
        $counterName = $handlerFailure === null ? 'query.executed' : 'query.failed';
        $metricsCollector = $this->mock(MetricsCollector::class);
        $counter = $metricsCollector->shouldReceive('increment')->once()->with($counterName, $counterTags);
        $histogram = $metricsCollector->shouldReceive('histogram')->once()
            ->with('query.latency_ms', Mockery::type('float'), $latencyTags);

        if ($throwingMethod === 'increment') {
            $counter->andThrow(new RuntimeException('Counter unavailable'));
        }
        if ($throwingMethod === 'histogram') {
            $histogram->andThrow(new Error('Histogram unavailable'));
        }

        return new MetricsQueryFilter($metricsCollector);
    }
}

class SampleMetricsQuery implements Query
{
    public static function fromArray(array $data): static { return new static(); }

    public function toArray(): array { return []; }
}
