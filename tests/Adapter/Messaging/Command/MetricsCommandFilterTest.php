<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\Command;

use Error;
use Fight\Common\Adapter\Messaging\Command\MetricsCommandFilter;
use Fight\Common\Adapter\Messaging\Command\Sync\CommandPipeline;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Observability\MetricsCollector;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Test\Common\TestCase\UnitTestCase;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;

#[CoversClass(MetricsCommandFilter::class)]
#[UsesClass(CommandPipeline::class)]
class MetricsCommandFilterTest extends UnitTestCase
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
    public function test_that_dispatch_preserves_command_success(?string $throwingMethod): void
    {
        $message = CommandMessage::create(new SampleMetricsCommand());
        $commandBus = $this->mock(SynchronousCommandBus::class);
        $commandBus->shouldReceive('dispatch')->once()->with($message);
        $pipeline = new CommandPipeline($commandBus);
        $pipeline->addFilter($this->createFilter($throwingMethod));

        $pipeline->dispatch($message);
    }

    #[DataProvider('collectorModes')]
    public function test_that_dispatch_preserves_command_rejection(?string $throwingMethod): void
    {
        $message = CommandMessage::create(new SampleMetricsCommand());
        $handlerFailure = new PermissionDenied('Command rejected');
        $commandBus = $this->mock(SynchronousCommandBus::class);
        $commandBus->shouldReceive('dispatch')->once()->with($message)->andThrow($handlerFailure);
        $pipeline = new CommandPipeline($commandBus);
        $pipeline->addFilter($this->createFilter($throwingMethod, $handlerFailure));

        try {
            $pipeline->dispatch($message);
            self::fail('Expected the original handler rejection');
        } catch (PermissionDenied $actualFailure) {
            self::assertSame($handlerFailure, $actualFailure);
        }
    }

    private function createFilter(?string $throwingMethod, ?PermissionDenied $handlerFailure = null): MetricsCommandFilter
    {
        $latencyTags = ['type' => SampleMetricsCommand::class];
        $counterTags = $handlerFailure === null ? $latencyTags : $latencyTags + ['exception' => $handlerFailure::class];
        $counterName = $handlerFailure === null ? 'command.executed' : 'command.failed';
        $metricsCollector = $this->mock(MetricsCollector::class);
        $counter = $metricsCollector->shouldReceive('increment')->once()->with($counterName, $counterTags);
        $histogram = $metricsCollector->shouldReceive('histogram')->once()
            ->with('command.latency_ms', Mockery::type('float'), $latencyTags);

        if ($throwingMethod === 'increment') {
            $counter->andThrow(new RuntimeException('Counter unavailable'));
        }
        if ($throwingMethod === 'histogram') {
            $histogram->andThrow(new Error('Histogram unavailable'));
        }

        return new MetricsCommandFilter($metricsCollector);
    }
}

class SampleMetricsCommand implements Command
{
    public static function fromArray(array $data): static { return new static(); }

    public function toArray(): array { return []; }
}
