<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Messaging\Query;

use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Messaging\Query\QueryFilter;
use Fight\Common\Domain\Collection\LinkedStack;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Throwable;

/**
 * Class QueryPipeline
 */
final class QueryPipeline implements QueryBus, QueryFilter
{
    /**
     * @var LinkedStack<QueryFilter>
     */
    private readonly LinkedStack $filters;
    /**
     * @var LinkedStack<object>
     */
    private ?LinkedStack $executionStack = null;
    private mixed $queryResult = null;

    /**
     * Constructs QueryPipeline
     */
    public function __construct(private readonly QueryBus $queryBus)
    {
        $this->filters = LinkedStack::of(QueryFilter::class);
        $this->filters->push($this);
    }

    /**
     * Adds a query filter to the pipeline
     */
    public function addFilter(QueryFilter $filter): void
    {
        $this->filters->push($filter);
    }

    /**
     * @inheritDoc
     */
    public function fetch(Query $query): mixed
    {
        return $this->dispatch(QueryMessage::create($query));
    }

    /**
     * @inheritDoc
     */
    public function dispatch(QueryMessage $queryMessage): mixed
    {
        $previousStack = $this->executionStack;
        $previousResult = $this->queryResult;
        $this->executionStack = clone $this->filters;
        $this->queryResult = null;

        try {
            $this->pipe($queryMessage);

            return $this->queryResult;
        } finally {
            $this->executionStack = $previousStack;
            $this->queryResult = $previousResult;
        }
    }

    /**
     * @inheritDoc
     */
    public function process(QueryMessage $queryMessage, callable $next): void
    {
        $this->queryResult = $this->queryBus->dispatch($queryMessage);
    }

    /**
     * Invokes the next query filter
     *
     * @throws Throwable
     */
    public function pipe(QueryMessage $queryMessage): void
    {
        /**
         * @var QueryFilter $filter
         */
        $filter = $this->executionStack->pop();
        $filter->process($queryMessage, $this->pipe(...));
    }
}
