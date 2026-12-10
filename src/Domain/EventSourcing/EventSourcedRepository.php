<?php

declare(strict_types=1);

namespace Fight\Common\Domain\EventSourcing;

use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Identity\Identifier;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Generator;
use Throwable;

/**
 * Class EventSourcedRepository
 *
 * Repository for one configured event-sourced aggregate type
 */
final readonly class EventSourcedRepository
{
    /**
     * Constructs EventSourcedRepository
     */
    public function __construct(
        private EventStore $eventStore,
        private AggregateDefinition $definition
    ) {
    }

    /**
     * Finds an aggregate by its identifier
     */
    public function find(Identifier $id): ?EventSourcedAggregate
    {
        $streamId = new StreamId($this->definition->name(), $id->toString());
        $readFailure = null;
        $events = $this->streamEvents($streamId, $readFailure);

        if (!$events->valid()) {
            return null;
        }

        $aggregateClass = $this->definition->aggregateClass();
        $replayFailure = null;
        try {
            $aggregate = $aggregateClass::reconstitute($events);
        } catch (Throwable $throwable) {
            $aggregate = null;
            $replayFailure = $throwable;
        }

        // The caller must see a stream failure even if the aggregate catches it.
        if (null !== $readFailure) {
            throw $readFailure;
        }

        // Finish validating the stream so read and hydration failures still take precedence over replay failures.
        while ($events->valid()) {
            $events->next();
        }

        if (null !== $replayFailure) {
            throw $replayFailure;
        }

        return $aggregate;
    }

    /**
     * Persists newly recorded events for the configured aggregate type
     */
    public function save(EventSourcedAggregate $aggregate): void
    {
        $aggregateClass = $this->definition->aggregateClass();

        if (!$aggregate instanceof $aggregateClass) {
            throw new DomainException('Aggregate must match the configured aggregate class.');
        }

        $events = $aggregate->releaseEvents();

        if ([] === $events) {
            return;
        }

        $messages = [];

        foreach ($events as $event) {
            $messages[] = EventMessage::create($event);
        }

        $streamId = new StreamId($this->definition->name(), $aggregate->id()->toString());
        $expectedVersion = $aggregate->version() - count($events);

        $this->eventStore->append($streamId, $expectedVersion, $messages);
    }

    /**
     * Returns plain event payloads in stream order
     *
     * @param-out Throwable|null $readFailure
     *
     * @return Generator<int, Event>
     */
    private function streamEvents(StreamId $streamId, ?Throwable &$readFailure): Generator
    {
        try {
            foreach ($this->eventStore->readStream($streamId) as $storedEvent) {
                /**
                 * @var Event $event
                 */
                $event = $storedEvent->message()->payload();
                yield $event;
            }
        } catch (Throwable $throwable) {
            $readFailure = $throwable;
            throw $throwable;
        }
    }
}
