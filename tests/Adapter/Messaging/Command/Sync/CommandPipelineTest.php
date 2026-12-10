<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Messaging\Command\Sync;

use Fight\Common\Adapter\Messaging\Command\Sync\CommandPipeline;
use Fight\Common\Application\Messaging\Command\CommandFilter;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Domain\Messaging\Command\Command;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Test\Common\TestCase\UnitTestCase;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CommandPipeline::class)]
class CommandPipelineTest extends UnitTestCase
{
    public function test_that_execute_wraps_command_and_dispatches(): void
    {
        /** @var MockInterface|SynchronousCommandBus $commandBus */
        $commandBus = $this->mock(SynchronousCommandBus::class);
        $commandBus->shouldReceive('dispatch')
            ->once()
            ->withArgs(fn(CommandMessage $commandMessage): bool => $commandMessage->payload() instanceof SamplePipelineCommand);

        $pipeline = new CommandPipeline($commandBus);
        $pipeline->execute(new SamplePipelineCommand());
    }

    public function test_that_dispatch_pipes_message_to_inner_bus(): void
    {
        /** @var MockInterface|SynchronousCommandBus $commandBus */
        $commandBus = $this->mock(SynchronousCommandBus::class);
        $commandBus->shouldReceive('dispatch')->once();

        $pipeline = new CommandPipeline($commandBus);
        $pipeline->dispatch(CommandMessage::create(new SamplePipelineCommand()));
    }

    public function test_that_process_delegates_to_inner_bus(): void
    {
        /** @var MockInterface|SynchronousCommandBus $commandBus */
        $commandBus = $this->mock(SynchronousCommandBus::class);
        $commandBus->shouldReceive('dispatch')->once();

        $pipeline = new CommandPipeline($commandBus);
        $message = CommandMessage::create(new SamplePipelineCommand());
        $pipeline->process($message, function (): void {});
    }

    public function test_that_add_filter_is_called_before_inner_bus(): void
    {
        $calls = [];

        /** @var MockInterface|SynchronousCommandBus $commandBus */
        $commandBus = $this->mock(SynchronousCommandBus::class);
        $commandBus->shouldReceive('dispatch')->andReturnUsing(function () use (&$calls): void {
            $calls[] = 'bus';
        });

        $filter = new class ($calls) implements CommandFilter {
            public function __construct(private array &$calls) {}

            public function process(CommandMessage $commandMessage, callable $next): void
            {
                $this->calls[] = 'filter';
                $next($commandMessage);
            }
        };

        $pipeline = new CommandPipeline($commandBus);
        $pipeline->addFilter($filter);
        $pipeline->dispatch(CommandMessage::create(new SamplePipelineCommand()));

        self::assertSame(['filter', 'bus'], $calls);
    }

    public function test_that_multiple_filters_execute_in_lifo_order(): void
    {
        $calls = [];

        /** @var MockInterface|SynchronousCommandBus $commandBus */
        $commandBus = $this->mock(SynchronousCommandBus::class);
        $commandBus->shouldReceive('dispatch')->andReturnUsing(function () use (&$calls): void {
            $calls[] = 'bus';
        });

        $makeFilter = function (string $name) use (&$calls): CommandFilter {
            return new class ($name, $calls) implements CommandFilter {
                public function __construct(private readonly string $name, private array &$calls) {}

                public function process(CommandMessage $commandMessage, callable $next): void
                {
                    $this->calls[] = $this->name;
                    $next($commandMessage);
                }
            };
        };

        $pipeline = new CommandPipeline($commandBus);
        $pipeline->addFilter($makeFilter('first'));
        $pipeline->addFilter($makeFilter('second'));
        $pipeline->dispatch(CommandMessage::create(new SamplePipelineCommand()));

        self::assertSame(['second', 'first', 'bus'], $calls);
    }

    public function test_that_nested_dispatch_runs_both_messages_through_the_filters_and_bus(): void
    {
        $outerMessage = CommandMessage::create(new SamplePipelineCommand());
        $innerMessage = CommandMessage::create(new SamplePipelineCommand());
        $commandBus = $this->mock(SynchronousCommandBus::class);
        $pipeline = new CommandPipeline($commandBus);
        $remainingFilter = $this->mock(CommandFilter::class);
        $nestedFilter = $this->mock(CommandFilter::class);
        $pipeline->addFilter($remainingFilter);
        $pipeline->addFilter($nestedFilter);

        $continue = static fn(CommandMessage $message, callable $next) => $next($message);
        $nestedFilter->shouldReceive('process')->once()->with($outerMessage, Mockery::type('callable'))
            ->globally()->ordered()->andReturnUsing(static function (CommandMessage $message, callable $next) use ($pipeline, $innerMessage): void {
                $pipeline->dispatch($innerMessage);
                $next($message);
            });
        $nestedFilter->shouldReceive('process')->once()->with($innerMessage, Mockery::type('callable'))
            ->globally()->ordered()->andReturnUsing($continue);
        $remainingFilter->shouldReceive('process')->once()->with($innerMessage, Mockery::type('callable'))
            ->globally()->ordered()->andReturnUsing($continue);
        $commandBus->shouldReceive('dispatch')->once()->with($innerMessage)->globally()->ordered();
        $remainingFilter->shouldReceive('process')->once()->with($outerMessage, Mockery::type('callable'))
            ->globally()->ordered()->andReturnUsing($continue);
        $commandBus->shouldReceive('dispatch')->once()->with($outerMessage)->globally()->ordered();

        $pipeline->dispatch($outerMessage);
    }
}

class SamplePipelineCommand implements Command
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
