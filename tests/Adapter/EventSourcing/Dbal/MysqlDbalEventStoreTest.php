<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\TransactionIsolationLevel;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventStore;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventStoreSchema;
use Fight\Common\Domain\EventSourcing\EventMapper;
use Fight\Common\Domain\EventSourcing\EventStore;
use Fight\Common\Domain\EventSourcing\Exception\EventMappingException;
use Fight\Common\Domain\EventSourcing\Exception\OptimisticConcurrencyException;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use Fight\Test\Common\TestCase\EventSourcing\ConformanceEventMappingProvider;
use Fight\Test\Common\TestCase\EventSourcing\ConformanceHistoricalEventRecord;
use Fight\Test\Common\TestCase\EventSourcing\ConformanceOrderPlaced;
use Fight\Test\Common\TestCase\EventSourcing\ConformanceUnmappedEvent;
use Fight\Test\Common\TestCase\EventSourcing\EventStoreConformanceTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversNothing]
#[Group('server-database')]
final class MysqlDbalEventStoreTest extends EventStoreConformanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::assertIsString(
            getenv('FIGHT_COMMON_MYSQL_DSN'),
            'FIGHT_COMMON_MYSQL_DSN is required for the complete server-database suite.',
        );
    }

    public function test_that_schema_installation_creates_the_public_event_store_tables(): void
    {
        $connection = $this->resetDatabase();

        self::assertTrue($connection->createSchemaManager()->tablesExist([
            'event_store_events',
            'event_store_global_position',
        ]));
    }

    #[TestWith(['Order', 'abc'], 'aggregate name case')]
    #[TestWith(['order ', 'abc'], 'aggregate name trailing space')]
    #[TestWith(['order', 'ABC'], 'identifier case')]
    #[TestWith(['order', 'abc '], 'identifier trailing space')]
    #[TestWith(['Order', 'abc', true], 'generated DDL: aggregate name case')]
    #[TestWith(['order ', 'abc', true], 'generated DDL: aggregate name trailing space')]
    #[TestWith(['order', 'ABC', true], 'generated DDL: identifier case')]
    #[TestWith(['order', 'abc ', true], 'generated DDL: identifier trailing space')]
    public function test_that_mysql_stream_identities_are_exact(
        string $aggregateName,
        string $identifier,
        bool $generateDdl = false,
    ): void {
        $eventStore = new DbalEventStore(
            $this->resetDatabase($generateDdl),
            new EventMapper([new ConformanceEventMappingProvider()]),
        );
        $originalStream = new StreamId('order', 'abc');
        $distinctStream = new StreamId($aggregateName, $identifier);
        $originalMessage = $this->message('6ba7b840-9dad-11d1-80b4-00c04fd430c8', 'original');
        $distinctMessage = $this->message('6ba7b841-9dad-11d1-80b4-00c04fd430c8', 'distinct');
        $eventStore->append($originalStream, 0, [$originalMessage]);
        $eventStore->append($distinctStream, 0, [$distinctMessage]);
        $eventStore->append($originalStream, 1, [
            $this->message('6ba7b842-9dad-11d1-80b4-00c04fd430c8', 'original next'),
        ]);

        $originalHistory = [...$eventStore->readStream($originalStream)];
        $distinctHistory = [...$eventStore->readStream($distinctStream)];
        self::assertSame([1, 2], array_map(static fn ($event): int => $event->streamVersion(), $originalHistory));
        self::assertSame([1], array_map(static fn ($event): int => $event->streamVersion(), $distinctHistory));
        self::assertEquals($originalMessage->id(), $originalHistory[0]->message()->id());
        self::assertEquals($distinctMessage->id(), $distinctHistory[0]->message()->id());
        self::assertCount(0, [...$eventStore->readStream(new StreamId('ORDER', 'abc'))]);
        self::assertCount(0, [...$eventStore->readStream(new StreamId('order', 'abc  '))]);

        try {
            $eventStore->append($distinctStream, 2, [
                $this->message('6ba7b843-9dad-11d1-80b4-00c04fd430c8', 'unexpected'),
            ]);
            self::fail('The expected version of another stream must not permit an append.');
        } catch (OptimisticConcurrencyException $exception) {
            self::assertSame(1, $exception->actualVersion());
        }
    }

    public function test_that_competing_append_waits_for_the_allocation_lock_and_then_remains_contiguous(): void
    {
        $lockingConnection = $this->resetDatabase();
        $appendingConnection = $this->createConnection();
        $eventStore = new DbalEventStore(
            $appendingConnection,
            new EventMapper([new ConformanceEventMappingProvider()]),
        );
        $eventStore->append(new StreamId('order', 'order-42'), 0, [$this->message(
            '6ba7b840-9dad-11d1-80b4-00c04fd430c8',
            'order-42',
        )]);
        $competingStream = new StreamId('order', 'order-43');
        $competingMessage = $this->message(
            '6ba7b841-9dad-11d1-80b4-00c04fd430c8',
            'order-43',
        );

        $lockingConnection->beginTransaction();
        $lockingConnection->fetchOne(
            'SELECT position FROM event_store_global_position WHERE singleton = ? FOR UPDATE',
            [1],
        );
        $appendingConnection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $eventStore->append($competingStream, 0, [$competingMessage]);
            self::fail('A competing append must not commit around the allocation lock.');
        } catch (DriverException $exception) {
            self::assertStringContainsString('Lock wait timeout exceeded', $exception->getMessage());
        }

        self::assertSame(1, (int) $appendingConnection->fetchOne(
            'SELECT COUNT(*) FROM event_store_events',
        ));
        self::assertSame(1, (int) $appendingConnection->fetchOne(
            'SELECT position FROM event_store_global_position WHERE singleton = ?',
            [1],
        ));

        $lockingConnection->commit();
        $eventStore->append($competingStream, 0, [$competingMessage]);

        self::assertSame(
            [1, 2],
            array_map(
                static fn ($event): int => $event->globalPosition(),
                [...$eventStore->readAllAfter(0, 10)],
            ),
        );
    }

    #[TestWith([true, true], 'exact retry with mapping available')]
    #[TestWith([true, false], 'exact retry without mapping')]
    #[TestWith([false, true], 'different ID with mapping available')]
    #[TestWith([false, false], 'different ID without mapping')]
    public function test_that_append_classifies_current_rows_despite_a_stale_snapshot(
        bool $exactRetry,
        bool $mappingAvailable,
    ): void {
        $writerConnection = $this->resetDatabase();
        $callerConnection = $this->createConnection();
        $callerConnection->setTransactionIsolation(TransactionIsolationLevel::REPEATABLE_READ);
        $eventMapper = new EventMapper([new ConformanceEventMappingProvider()]);
        $writerStore = new DbalEventStore($writerConnection, $eventMapper);
        $callerStore = new DbalEventStore($callerConnection, $mappingAvailable ? $eventMapper : new EventMapper([]));
        $streamId = new StreamId('order', 'order-42');
        $committedMessage = EventMessage::create(new ConformanceOrderPlaced('committed'));
        $differentMessage = EventMessage::create(new ConformanceOrderPlaced('different'));

        $callerConnection->beginTransaction();
        try {
            self::assertSame([], [...$callerStore->readStream($streamId)]);
            $writerStore->append($streamId, 0, [$committedMessage]);
            self::assertCount(1, [...$writerStore->readStream($streamId)]);
            self::assertSame([], [...$callerStore->readStream($streamId)]);

            try {
                $callerStore->append($streamId, 0, [$exactRetry ? $committedMessage : $differentMessage]);
                self::assertTrue($exactRetry, 'A different ID at stale version zero must conflict.');
            } catch (OptimisticConcurrencyException $exception) {
                self::assertFalse($exactRetry, 'The same ID at its intended position must be a retry.');
                self::assertSame(0, $exception->expectedVersion());
                self::assertSame(1, $exception->actualVersion());
            }
            self::assertSame(1, $callerConnection->getTransactionNestingLevel());
            self::assertSame([], [...$callerStore->readStream($streamId)]);
            self::assertSame([(string) $committedMessage->id()], array_map(
                static fn ($event): string => (string) $event->message()->id(),
                [...$writerStore->readAllAfter(0, 10)],
            ));
        } finally {
            if ($callerConnection->isTransactionActive()) {
                $callerConnection->rollBack();
            }
        }

        $writerStore->append($streamId, 1, [$differentMessage]);
        self::assertSame([1, 2], array_map(
            static fn ($event): int => $event->globalPosition(),
            [...$writerStore->readAllAfter(0, 10)],
        ));
    }

    public function test_that_an_unmappable_new_batch_leaves_event_rows_and_the_allocator_unchanged(): void
    {
        $connection = $this->resetDatabase();
        $eventStore = new DbalEventStore($connection, new EventMapper([new ConformanceEventMappingProvider()]));
        $streamId = new StreamId('order', 'order-42');
        $eventStore->append($streamId, 0, [EventMessage::create(new ConformanceOrderPlaced('committed'))]);
        $nextMessage = EventMessage::create(new ConformanceOrderPlaced('next'));
        $beforeRows = $connection->fetchAllAssociative('SELECT * FROM event_store_events');

        try {
            $eventStore->append($streamId, 1, [
                $nextMessage,
                EventMessage::create(new ConformanceUnmappedEvent('unmapped')),
            ]);
            self::fail('An unmappable new event must reject the whole batch.');
        } catch (EventMappingException $exception) {
            self::assertStringContainsString(ConformanceUnmappedEvent::class, $exception->getMessage());
        }

        self::assertFalse($connection->isTransactionActive());
        self::assertSame($beforeRows, $connection->fetchAllAssociative('SELECT * FROM event_store_events'));
        self::assertSame(1, (int) $connection->fetchOne(
            'SELECT position FROM event_store_global_position WHERE singleton = 1',
        ));
        $eventStore->append($streamId, 1, [$nextMessage]);
        self::assertSame([1, 2], array_map(
            static fn ($event): int => $event->globalPosition(),
            [...$eventStore->readAllAfter(0, 10)],
        ));
    }

    #[TestWith([true], 'DBAL configuration')]
    #[TestWith([false], 'session configuration not tracked by DBAL')]
    public function test_that_the_feed_rejects_a_reader_that_allows_dirty_reads(bool $configureThroughDbal): void
    {
        $writerConnection = $this->resetDatabase();
        $readerConnection = $this->createConnection();
        $eventMapper = new EventMapper([new ConformanceEventMappingProvider()]);
        $writerEventStore = new DbalEventStore($writerConnection, $eventMapper);
        $readerEventStore = new DbalEventStore($readerConnection, $eventMapper);
        $streamId = new StreamId('order', 'order-42');
        $writerEventStore->append($streamId, 0, [$this->message('6ba7b842-9dad-11d1-80b4-00c04fd430c8', 'order-42')]);

        $writerConnection->beginTransaction();
        try {
            $writerEventStore->append($streamId, 1, [$this->message('6ba7b843-9dad-11d1-80b4-00c04fd430c8', 'order-42')]);
            self::assertSame([1], array_map(static fn ($event): int => $event->globalPosition(), [
                ...$readerEventStore->readAllAfter(0, 10),
            ]));

            if ($configureThroughDbal) {
                $readerConnection->setTransactionIsolation(TransactionIsolationLevel::READ_UNCOMMITTED);
            } else {
                $readerConnection->executeStatement('SET SESSION TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');
            }

            try {
                $positions = array_map(static fn ($event): int => $event->globalPosition(), [
                    ...$readerEventStore->readAllAfter(0, 10),
                ]);
                self::fail('Expected the reader to reject polling, but it returned positions '.implode(', ', $positions));
            } catch (LogicException $exception) {
                self::assertSame('The global event feed requires committed-read isolation.', $exception->getMessage());
            }
            self::assertSame(1, $writerConnection->getTransactionNestingLevel());
            self::assertFalse($readerConnection->isTransactionActive());
        } finally {
            $writerConnection->rollBack();
        }

        $readerConnection->setTransactionIsolation(TransactionIsolationLevel::READ_COMMITTED);
        self::assertSame([], [...$readerEventStore->readAllAfter(1, 10)]);

        $committedMessage = $this->message('6ba7b844-9dad-11d1-80b4-00c04fd430c8', 'order-42');
        $writerEventStore->append($streamId, 1, [$committedMessage]);
        $events = [...$readerEventStore->readAllAfter(0, 10)];

        self::assertSame([1, 2], array_map(static fn ($event): int => $event->globalPosition(), $events));
        self::assertEquals($committedMessage->id(), $events[1]->message()->id());
    }

    protected function createEventStore(EventMapper $eventMapper): EventStore
    {
        return new DbalEventStore($this->resetDatabase(), $eventMapper);
    }

    protected function createEventStoreWithHistory(
        EventMapper $eventMapper,
        array $historicalRecords,
    ): EventStore {
        $connection = $this->resetDatabase();

        foreach ($historicalRecords as $record) {
            $this->insertHistoricalRecord($connection, $record);
        }

        $connection->update(
            'event_store_global_position',
            ['position' => count($historicalRecords)],
            ['singleton' => 1],
        );

        return new DbalEventStore($connection, $eventMapper);
    }

    private function resetDatabase(bool $generateDdl = false): Connection
    {
        $connection = $this->createConnection();
        $connection->executeStatement('DROP TABLE IF EXISTS event_store_events');
        $connection->executeStatement('DROP TABLE IF EXISTS event_store_global_position');
        $schemaBuilder = new DbalEventStoreSchema();
        if ($generateDdl) {
            foreach ($schemaBuilder->schema()->toSql($connection->getDatabasePlatform()) as $statement) {
                $connection->executeStatement($statement);
            }
            $connection->insert('event_store_global_position', ['singleton' => 1, 'position' => 0]);
        } else {
            $schemaBuilder->install($connection);
        }

        return $connection;
    }

    private function createConnection(): Connection
    {
        $dsn = getenv('FIGHT_COMMON_MYSQL_DSN');
        self::assertIsString($dsn);
        $params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($dsn);

        return DriverManager::getConnection($params);
    }

    private function insertHistoricalRecord(
        Connection $connection,
        ConformanceHistoricalEventRecord $record,
    ): void {
        $connection->insert('event_store_events', [
            'aggregate_name' => $record->streamId->aggregateName(),
            'aggregate_identifier' => $record->streamId->identifier(),
            'stream_version' => $record->streamVersion,
            'global_position' => $record->globalPosition,
            'event_name' => $record->eventName,
            'schema_version' => $record->schemaVersion,
            'payload' => json_encode($record->data, JSON_THROW_ON_ERROR),
            'message_id' => (string) $record->messageId,
            'message_timestamp' => $record->timestamp->format('Y-m-d\TH:i:s.uP'),
            'message_meta' => json_encode($record->meta, JSON_THROW_ON_ERROR),
        ]);
    }

    private function message(string $messageId, string $orderId): EventMessage
    {
        return new EventMessage(
            MessageId::fromString($messageId),
            new DateTimeImmutable('2026-08-02T10:15:00.000018+00:00'),
            new ConformanceOrderPlaced($orderId),
            Meta::create(),
        );
    }
}
