<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\Query;

use Fight\Common\Adapter\Messaging\Query\QueryPipeline;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Messaging\Query\QueryFilter;
use Fight\Common\Domain\Messaging\Meta;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Test\Common\TestCase\UnitTestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

#[CoversClass(QueryPipeline::class)]
class QueryPipelineTest extends UnitTestCase
{
    public function test_that_filtered_envelope_identity_and_metadata_reach_the_inner_bus(): void
    {
        $original = QueryMessage::create(new SamplePipelineQuery());
        $enriched = $original->mergeMeta(new Meta(['consumer/trace' => 'trace-00107']));
        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('dispatch')->once()->with($enriched)->andReturn('safe result');
        $filter = $this->mock(QueryFilter::class);
        $filter->shouldReceive('process')->once()->with($original, Mockery::type('callable'))
            ->andReturnUsing(static fn(QueryMessage $message, callable $next) => $next($enriched));
        $pipeline = new QueryPipeline($queryBus);
        $pipeline->addFilter($filter);

        self::assertSame('safe result', $pipeline->dispatch($original));
        self::assertSame($original->id(), $enriched->id());
        self::assertSame($original->timestamp(), $enriched->timestamp());
        self::assertSame($original->payload(), $enriched->payload());
        self::assertTrue($original->meta()->isEmpty());
    }

    public function test_that_fetch_wraps_query_and_dispatches(): void
    {
        $result = ['data' => 'value'];

        /** @var MockInterface|QueryBus $queryBus */
        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('dispatch')->andReturn($result);

        $pipeline = new QueryPipeline($queryBus);

        self::assertSame($result, $pipeline->fetch(new SamplePipelineQuery()));
    }

    public function test_that_dispatch_pipes_message_and_returns_results(): void
    {
        $result = 'some result';

        /** @var MockInterface|QueryBus $queryBus */
        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('dispatch')->andReturn($result);

        $pipeline = new QueryPipeline($queryBus);
        $actual = $pipeline->dispatch(QueryMessage::create(new SamplePipelineQuery()));

        self::assertSame($result, $actual);
    }

    public function test_that_nested_dispatch_propagates_failure_without_losing_the_outer_result(): void
    {
        $outerMessage = QueryMessage::create(new SamplePipelineQuery());
        $innerMessage = QueryMessage::create(new SamplePipelineQuery());
        $handlerFailure = new RuntimeException('Inner handler failed');
        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('dispatch')->once()->with($outerMessage)->andReturn('outer result');
        $queryBus->shouldReceive('dispatch')->once()->with($innerMessage)->andThrow($handlerFailure);
        $pipeline = new QueryPipeline($queryBus);
        $filter = $this->mock(QueryFilter::class);
        $pipeline->addFilter($filter);
        $filter->shouldReceive('process')->once()->with($innerMessage, Mockery::type('callable'))
            ->andReturnUsing(static fn(QueryMessage $message, callable $next) => $next($message));
        $filter->shouldReceive('process')->once()->with($outerMessage, Mockery::type('callable'))
            ->andReturnUsing(static function (QueryMessage $message, callable $next) use ($pipeline, $innerMessage, $handlerFailure): void {
                $next($message);
                try {
                    $pipeline->dispatch($innerMessage);
                    self::fail('Expected the inner handler failure');
                } catch (RuntimeException $failure) {
                    self::assertSame($handlerFailure, $failure);
                }
            });

        self::assertSame('outer result', $pipeline->dispatch($outerMessage));
    }

    public function test_that_process_dispatches_the_original_envelope_to_the_inner_bus(): void
    {
        $result = 'fetched';

        /** @var MockInterface|QueryBus $queryBus */
        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('dispatch')
            ->once()
            ->withArgs(fn(QueryMessage $message): bool => $message->payload() instanceof SamplePipelineQuery)
            ->andReturn($result);

        $pipeline = new QueryPipeline($queryBus);
        $message = QueryMessage::create(new SamplePipelineQuery());
        $pipeline->process($message, function (): void {});
        self::assertTrue(true);
    }

    public function test_that_add_filter_is_called_before_inner_bus(): void
    {
        $calls = [];

        /** @var MockInterface|QueryBus $queryBus */
        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('dispatch')->andReturnUsing(function () use (&$calls): string {
            $calls[] = 'bus';
            return 'result';
        });

        $filter = new class ($calls) implements QueryFilter {
            public function __construct(private array &$calls) {}

            public function process(QueryMessage $queryMessage, callable $next): void
            {
                $this->calls[] = 'filter';
                $next($queryMessage);
            }
        };

        $pipeline = new QueryPipeline($queryBus);
        $pipeline->addFilter($filter);
        $pipeline->dispatch(QueryMessage::create(new SamplePipelineQuery()));

        self::assertSame(['filter', 'bus'], $calls);
    }

    public function test_that_multiple_filters_execute_in_lifo_order(): void
    {
        $calls = [];

        /** @var MockInterface|QueryBus $queryBus */
        $queryBus = $this->mock(QueryBus::class);
        $queryBus->shouldReceive('dispatch')->andReturnUsing(function () use (&$calls): string {
            $calls[] = 'bus';
            return 'result';
        });

        $makeFilter = function (string $name) use (&$calls): QueryFilter {
            return new class ($name, $calls) implements QueryFilter {
                public function __construct(private readonly string $name, private array &$calls) {}

                public function process(QueryMessage $queryMessage, callable $next): void
                {
                    $this->calls[] = $this->name;
                    $next($queryMessage);
                }
            };
        };

        $pipeline = new QueryPipeline($queryBus);
        $pipeline->addFilter($makeFilter('first'));
        $pipeline->addFilter($makeFilter('second'));
        $pipeline->dispatch(QueryMessage::create(new SamplePipelineQuery()));

        self::assertSame(['second', 'first', 'bus'], $calls);
    }

    public function test_that_nested_dispatch_keeps_the_filters_and_results_separate(): void
    {
        $outerMessage = QueryMessage::create(new SamplePipelineQuery());
        $innerMessage = QueryMessage::create(new SamplePipelineQuery());
        $queryBus = $this->mock(QueryBus::class);
        $pipeline = new QueryPipeline($queryBus);
        $remainingFilter = $this->mock(QueryFilter::class);
        $nestedFilter = $this->mock(QueryFilter::class);
        $pipeline->addFilter($remainingFilter);
        $pipeline->addFilter($nestedFilter);

        $continue = static fn(QueryMessage $message, callable $next) => $next($message);
        $nestedFilter->shouldReceive('process')->once()->with($outerMessage, Mockery::type('callable'))
            ->globally()->ordered()->andReturnUsing(static function (QueryMessage $message, callable $next) use ($pipeline, $innerMessage): void {
                self::assertSame('inner result', $pipeline->dispatch($innerMessage));
                $next($message);
            });
        $nestedFilter->shouldReceive('process')->once()->with($innerMessage, Mockery::type('callable'))
            ->globally()->ordered()->andReturnUsing($continue);
        $remainingFilter->shouldReceive('process')->once()->with($innerMessage, Mockery::type('callable'))
            ->globally()->ordered()->andReturnUsing($continue);
        $queryBus->shouldReceive('dispatch')->once()->with($innerMessage)->globally()->ordered()->andReturn('inner result');
        $remainingFilter->shouldReceive('process')->once()->with($outerMessage, Mockery::type('callable'))
            ->globally()->ordered()->andReturnUsing($continue);
        $queryBus->shouldReceive('dispatch')->once()->with($outerMessage)->globally()->ordered()->andReturn('outer result');

        self::assertSame('outer result', $pipeline->dispatch($outerMessage));
    }
}

class SamplePipelineQuery implements Query
{
    public static function fromArray(array $data): static
    {
        return new static();
    }

    public function toArray(): array
    {
        return [];
    }
}
