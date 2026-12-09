<?php

declare(strict_types=1);

namespace Fight\Common\Domain\Collection\Chain;

use Countable;
use Fight\Common\Domain\Utility\Validate;
use Generator;
use WeakReference;

/**
 * Class SetBucketChain
 */
final class SetBucketChain implements Countable
{
    private TerminalBucket $head;
    private TerminalBucket $tail;
    private Bucket $current;
    private int $count = 0;
    private int $offset = -1;
    private int $writeRevision = 0;
    private ?Bucket $writeSuccessor = null;

    /**
     * Constructs SetBucketChain
     */
    public function __construct()
    {
        $this->head = new TerminalBucket();
        $this->tail = new TerminalBucket();
        $this->head->setNext($this->tail);
        $this->tail->setPrev($this->head);
        $this->current = $this->head;
    }

    /**
     * Checks if empty
     */
    public function isEmpty(): bool
    {
        return $this->count === 0;
    }

    /**
     * Retrieves the count
     */
    public function count(): int
    {
        return $this->count;
    }

    /**
     * Adds an item
     *
     * Returns true if item added; false if replaced.
     */
    public function add(mixed $item): bool
    {
        $added = true;
        try {
            $bucket = $this->locate($item);

            if ($bucket instanceof ItemBucket) {
                $this->removeBucket($bucket);
                $this->rewind();
                $added = false;
            }

            $this->insertBetween($item, $this->head, $this->head->next());
            $this->offset = 0;
        } finally {
            $this->recordWritePosition();
        }

        return $added;
    }

    /**
     * Checks if an item is contained
     */
    public function contains(mixed $item): bool
    {
        return $this->locate($item) instanceof ItemBucket;
    }

    /**
     * Removes an item
     *
     * Returns true if item removed; false otherwise.
     */
    public function remove(mixed $item): bool
    {
        $removed = false;
        try {
            $bucket = $this->locate($item);

            if ($bucket instanceof ItemBucket) {
                $this->removeBucket($bucket);
                $this->rewind();
                $removed = true;
            }
        } finally {
            $this->recordWritePosition();
        }

        return $removed;
    }

    /**
     * Returns an item traversal independent of the chain cursor
     *
     * @return Generator<int, mixed>
     * @internal
     */
    public function items(): Generator
    {
        $bucket = $this->head->next();
        while ($bucket instanceof ItemBucket) {
            $writeRevision = $this->writeRevision;
            // A paused walk owns the yielded item, not the links to other items.
            $position = WeakReference::create($bucket);
            $item = $bucket->item();
            unset($bucket);
            yield $item;
            $bucket = $writeRevision === $this->writeRevision ? $position->get()?->next() : $this->writeSuccessor;
        }
    }

    /**
     * Sets the pointer to the first bucket
     */
    public function rewind(): void
    {
        $this->current = $this->head->next();
        $this->offset = 0;
    }

    /**
     * Sets the pointer to the last bucket
     */
    public function end(): void
    {
        $this->current = $this->tail->prev();
        $this->offset = $this->count - 1;
    }

    /**
     * Checks if the pointer is at a valid offset
     */
    public function valid(): bool
    {
        return !($this->current instanceof TerminalBucket);
    }

    /**
     * Advances the pointer to the next bucket
     */
    public function next(): void
    {
        if ($this->current instanceof TerminalBucket) {
            return;
        }

        $this->current = $this->current->next();
        $this->offset++;
    }

    /**
     * Sets the pointer to the previous bucket
     */
    public function prev(): void
    {
        if ($this->current instanceof TerminalBucket) {
            return;
        }

        $this->current = $this->current->prev();
        $this->offset--;
    }

    /**
     * Retrieves the offset of the current bucket
     *
     * Returns null if the pointer is not at a valid offset.
     */
    public function key(): ?int
    {
        if ($this->current instanceof TerminalBucket) {
            return null;
        }

        return $this->offset;
    }

    /**
     * Retrieves the item from the current bucket
     *
     * Returns null if the pointer is not at a valid offset.
     */
    public function current(): mixed
    {
        if ($this->current instanceof TerminalBucket) {
            return null;
        }

        /**
         * @var ItemBucket $current
         */
        $current = $this->current;

        return $current->item();
    }

    /**
     * Finds a bucket by item
     *
     * Returns null if the item is not found.
     */
    private function locate(mixed $item): ?ItemBucket
    {
        for ($this->rewind(); $this->valid(); $this->next()) {
            /**
             * @var ItemBucket $current
             */
            $current = $this->current;
            if (Validate::areEqual($item, $current->item())) {
                return $current;
            }
        }

        return null;
    }

    /**
     * Records where a suspended traversal resumes after a write
     */
    private function recordWritePosition(): void
    {
        // A write moved the shared cursor even on a miss or a throwing comparison. Reads must not move the walk.
        $this->writeSuccessor = $this->current->next();
        $this->writeRevision++;
    }

    /**
     * Removes a bucket
     */
    private function removeBucket(Bucket $bucket): void
    {
        $next = $bucket->next();
        $prev = $bucket->prev();

        $next->setPrev($prev);
        $prev->setNext($next);

        $this->count--;
    }

    /**
     * Inserts an item between two nodes
     */
    private function insertBetween(mixed $item, Bucket $prev, Bucket $next): void
    {
        $bucket = new ItemBucket($item);

        $prev->setNext($bucket);
        $next->setPrev($bucket);

        $bucket->setPrev($prev);
        $bucket->setNext($next);

        $this->current = $bucket;
        $this->count++;
    }

    /**
     * Handles deep cloning
     */
    public function __clone(): void
    {
        $items = [];
        for ($this->rewind(); $this->valid(); $this->next()) {
            $items[] = $this->current();
        }

        $this->head = new TerminalBucket();
        $this->tail = new TerminalBucket();
        $this->head->setNext($this->tail);
        $this->tail->setPrev($this->head);
        $this->current = $this->head;
        $this->count = 0;
        $this->offset = -1;
        $this->writeSuccessor = null;
        $prev = $this->head;
        $next = $this->tail;
        foreach ($items as $item) {
            $this->insertBetween($item, $prev, $next);
            $prev = $this->current;
        }
    }
}
