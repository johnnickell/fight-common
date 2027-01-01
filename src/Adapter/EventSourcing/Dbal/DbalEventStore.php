<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\EventSourcing\Dbal;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Fight\Common\Domain\EventSourcing\EventMapper;
use Fight\Common\Domain\EventSourcing\EventStore;
use Fight\Common\Domain\EventSourcing\Exception\OptimisticConcurrencyException;
use Fight\Common\Domain\EventSourcing\StoredEvent;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use InvalidArgumentException;
use LogicException;

/**
 * Class DbalEventStore
 *
 * Doctrine DBAL adapter for durable mapped event storage
 */
final readonly class DbalEventStore implements EventStore
{
    private string $eventTable;
    private string $globalPositionTable;

    /**
     * Constructs DbalEventStore
     */
    public function __construct(
        private Connection $connection,
        private EventMapper $eventMapper,
        DbalEventStoreTables $tables = new DbalEventStoreTables()
    ) {
        $platform = $this->connection->getDatabasePlatform();
        $this->eventTable = $tables->eventTable()->quoted($platform);
        $this->globalPositionTable = $tables->globalPositionTable()->quoted($platform);

        if (
            !$platform instanceof SQLitePlatform
            && !$platform instanceof AbstractMySQLPlatform
            && !$platform instanceof PostgreSQLPlatform
        ) {
            throw new InvalidArgumentException(sprintf(
                'DbalEventStore supports SQLite, MySQL-compatible, and PostgreSQL only; received %s.',
                $platform::class
            ));
        }
    }

    /**
     * Appends one ordered batch of event messages transactionally
     *
     * @throws LogicException If the global event position allocator singleton is missing.
     * @throws OptimisticConcurrencyException If the append conflicts with existing events.
     */
    public function append(StreamId $streamId, int $expectedVersion, array $messages): void
    {
        $mappingInProgress = false;

        try {
            $this->connection->transactional(function () use (
                $streamId,
                $expectedVersion,
                $messages,
                &$mappingInProgress,
            ): void {
                $platform = $this->connection->getDatabasePlatform();

                if ($platform instanceof SQLitePlatform) {
                    $this->connection->executeStatement(
                        'UPDATE '.$this->globalPositionTable.' SET position = position WHERE singleton = ?',
                        [1]
                    );
                }

                $storedGlobalPosition = $this->connection->fetchOne(
                    sprintf(
                        'SELECT position FROM %s WHERE singleton = ?%s',
                        $this->globalPositionTable,
                        $platform instanceof SQLitePlatform ? '' : ' FOR UPDATE'
                    ),
                    [1]
                );

                if (false === $storedGlobalPosition) {
                    throw new LogicException('The global event position allocator singleton is missing.');
                }

                $globalPosition = (int) $storedGlobalPosition;

                // MySQL shared locking reads bypass old snapshots without requiring event-row write privileges.
                $currentReadLock = $platform instanceof AbstractMySQLPlatform ? ' LOCK IN SHARE MODE' : '';
                $actualVersion = $this->streamVersion($streamId, $currentReadLock);
                $isExactRetry = [] !== $messages;
                $hasExistingMessageId = false;
                $hasDuplicateMessageId = false;
                $messageIds = [];

                foreach ($messages as $offset => $message) {
                    $messageId = (string) $message->id();
                    $record = $this->messagePosition($messageId, $currentReadLock);

                    if (isset($messageIds[$messageId])) {
                        $hasDuplicateMessageId = true;
                    }

                    $messageIds[$messageId] = true;

                    if (false !== $record) {
                        $hasExistingMessageId = true;
                    }

                    if (
                        false === $record
                        || $record['aggregate_name'] !== $streamId->aggregateName()
                        || $record['aggregate_identifier'] !== $streamId->identifier()
                        || (int) $record['stream_version'] !== $expectedVersion + $offset + 1
                    ) {
                        $isExactRetry = false;
                    }
                }

                if ($isExactRetry) {
                    return;
                }

                if ($hasExistingMessageId || $hasDuplicateMessageId || $expectedVersion !== $actualVersion) {
                    throw new OptimisticConcurrencyException($streamId, $expectedVersion, $actualVersion);
                }

                $mappingInProgress = true;
                $mappedMessages = [];
                foreach ($messages as $message) {
                    $mappedMessages[] = [$message, $this->eventMapper->map($message)];
                }
                $mappingInProgress = false;

                foreach ($mappedMessages as $offset => [$message, $mappedEvent]) {
                    ++$globalPosition;

                    $this->connection->insert($this->eventTable, [
                        'aggregate_name'       => $streamId->aggregateName(),
                        'aggregate_identifier' => $streamId->identifier(),
                        'stream_version'       => $expectedVersion + $offset + 1,
                        'global_position'      => $globalPosition,
                        'event_name'           => $mappedEvent->eventName(),
                        'schema_version'       => $mappedEvent->schemaVersion(),
                        'payload'              => json_encode(
                            $mappedEvent->data(),
                            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION
                        ),
                        'message_id'           => (string) $message->id(),
                        'message_timestamp'    => $message->timestamp()
                            ->setTimezone(new DateTimeZone('UTC'))
                            ->format('Y-m-d\TH:i:s.uP'),
                        'message_meta'         => json_encode(
                            $message->meta()->toArray(),
                            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION
                        )
                    ]);
                }

                $this->connection->update(
                    $this->globalPositionTable,
                    ['position' => $globalPosition],
                    ['singleton' => 1]
                );
            });
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            // The callback can leave this flag set; mapping failures are not storage races.
            /**
             * @var bool $mappingInProgress
             */
            if ($mappingInProgress) {
                throw $uniqueConstraintViolationException;
            }

            if ([] !== $messages && $this->isExactRetry($streamId, $expectedVersion, $messages)) {
                return;
            }

            $actualVersion = $this->streamVersion($streamId);

            if (
                ([] !== $messages && $actualVersion > $expectedVersion)
                || $this->hasExistingMessageId($messages)
            ) {
                throw new OptimisticConcurrencyException(
                    $streamId,
                    $expectedVersion,
                    $actualVersion
                );
            }

            throw $uniqueConstraintViolationException;
        }
    }

    /**
     * Reads a stream in ascending stream-version order
     */
    public function readStream(StreamId $streamId): iterable
    {
        $result = $this->connection->executeQuery(
            sprintf(
                'SELECT * FROM %s %s',
                $this->eventTable,
                'WHERE aggregate_name = ? AND aggregate_identifier = ? ORDER BY stream_version ASC'
            ),
            [$streamId->aggregateName(), $streamId->identifier()]
        );

        try {
            while (false !== ($record = $result->fetchAssociative())) {
                yield $this->hydrate($record);
            }
        } finally {
            $result->free();
        }
    }

    /**
     * Reads committed events strictly after one global position
     *
     * @throws InvalidArgumentException If the limit is negative.
     * @throws LogicException If DBAL state or checked session settings fail the feed's polling requirements.
     */
    public function readAllAfter(int $globalPosition, int $limit): iterable
    {
        if ($limit < 0) {
            throw new InvalidArgumentException('The global event feed limit must be non-negative.');
        }

        if ($this->connection->isTransactionActive() || !$this->connection->isAutoCommit()) {
            throw new LogicException('The global event feed requires auto-commit and no active transaction.');
        }

        $this->assertCommittedFeedIsolation();

        $records = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.$this->eventTable.' WHERE global_position > ? ORDER BY global_position ASC LIMIT ?',
            [$globalPosition, $limit],
            [ParameterType::INTEGER, ParameterType::INTEGER]
        );

        foreach ($records as $record) {
            yield $this->hydrate($record);
        }
    }

    /**
     * Rejects incompatible live session settings before reading the feed
     */
    private function assertCommittedFeedIsolation(): void
    {
        $platform = $this->connection->getDatabasePlatform();

        // DBAL caches its requested isolation level, which need not match the live session.
        if ($platform instanceof AbstractMySQLPlatform) {
            $session = $this->connection->fetchAllKeyValue(
                "SHOW SESSION VARIABLES WHERE Variable_name IN ('autocommit','transaction_isolation','tx_isolation')"
            );
            if (($session['autocommit'] ?? null) !== 'ON') {
                throw new LogicException('The global event feed requires auto-commit and no active transaction.');
            }
            $isolation = $session['transaction_isolation'] ?? $session['tx_isolation'] ?? null;
            if (!in_array($isolation, ['READ-COMMITTED', 'REPEATABLE-READ', 'SERIALIZABLE'], true)) {
                throw new LogicException('The global event feed requires committed-read isolation.');
            }
        }

        // PostgreSQL does not allow dirty reads even at READ UNCOMMITTED.
        if (
            $platform instanceof SQLitePlatform
            && (string) $this->connection->fetchOne('PRAGMA read_uncommitted') !== '0'
        ) {
            throw new LogicException('The global event feed requires committed-read isolation.');
        }
    }

    /**
     * Reports whether every requested identity now occupies its intended position
     *
     * @param StreamId $streamId        Event stream identity
     * @param integer  $expectedVersion Expected stream version
     * @param array    $messages        Events requested for persistence
     *
     * @phpstan-param list<EventMessage> $messages
     */
    private function isExactRetry(StreamId $streamId, int $expectedVersion, array $messages): bool
    {
        foreach ($messages as $offset => $message) {
            $record = $this->messagePosition((string) $message->id());

            if (
                false === $record
                || $record['aggregate_name'] !== $streamId->aggregateName()
                || $record['aggregate_identifier'] !== $streamId->identifier()
                || (int) $record['stream_version'] !== $expectedVersion + $offset + 1
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Returns the stored stream position of a message identity, or false if absent
     *
     * @phpstan-return array<string, mixed>|false
     */
    private function messagePosition(string $messageId, string $currentReadLock = ''): array|false
    {
        return $this->connection->fetchAssociative(
            sprintf(
                'SELECT aggregate_name, aggregate_identifier, stream_version FROM %s WHERE message_id = ?%s',
                $this->eventTable,
                $currentReadLock
            ),
            [$messageId]
        );
    }

    /**
     * Returns the highest stored version of one stream, or zero if empty
     */
    private function streamVersion(StreamId $streamId, string $currentReadLock = ''): int
    {
        return (int) $this->connection->fetchOne(
            sprintf(
                'SELECT stream_version FROM %s %s%s',
                $this->eventTable,
                'WHERE aggregate_name = ? AND aggregate_identifier = ? ORDER BY stream_version DESC LIMIT 1',
                $currentReadLock
            ),
            [$streamId->aggregateName(), $streamId->identifier()]
        );
    }

    /**
     * Reports whether any requested message identity exists after rollback
     *
     * @param array $messages
     *
     * @phpstan-param list<EventMessage> $messages
     */
    private function hasExistingMessageId(array $messages): bool
    {
        return array_any($messages, fn($message): bool => false !== $this->connection->fetchOne(
            'SELECT message_id FROM '.$this->eventTable.' WHERE message_id = ?',
            [(string) $message->id()]
        ));
    }

    /**
     * Reconstitutes one database record as a stored event
     *
     * @param array<string, mixed> $record
     */
    private function hydrate(array $record): StoredEvent
    {
        $eventName = (string) $record['event_name'];
        $schemaVersion = (int) $record['schema_version'];
        $message = $this->eventMapper->hydrate(
            $eventName,
            $schemaVersion,
            json_decode((string) $record['payload'], true, flags: JSON_THROW_ON_ERROR),
            MessageId::fromString((string) $record['message_id']),
            new DateTimeImmutable((string) $record['message_timestamp'])
                ->setTimezone(new DateTimeZone('UTC')),
            Meta::create(json_decode((string) $record['message_meta'], true, flags: JSON_THROW_ON_ERROR))
        );

        return new StoredEvent(
            new StreamId(
                (string) $record['aggregate_name'],
                (string) $record['aggregate_identifier']
            ),
            $eventName,
            $schemaVersion,
            (int) $record['stream_version'],
            (int) $record['global_position'],
            $message
        );
    }
}
