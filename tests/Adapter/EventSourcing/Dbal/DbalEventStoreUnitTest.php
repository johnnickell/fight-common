<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Result;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventStore;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventStoreTables;
use Fight\Common\Domain\EventSourcing\EventMapper;
use Fight\Common\Domain\EventSourcing\EventMapping;
use Fight\Common\Domain\EventSourcing\EventMappingProvider;
use Fight\Common\Domain\EventSourcing\Exception\OptimisticConcurrencyException;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use Fight\Test\Common\TestCase\UnitTestCase;
use InvalidArgumentException;
use JsonException;
use LogicException;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(DbalEventStore::class)]
final class DbalEventStoreUnitTest extends UnitTestCase
{
    public function test_that_unsupported_platforms_are_rejected_at_construction(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->once()->andReturn(new OraclePlatform());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('DbalEventStore supports SQLite, MySQL-compatible, and PostgreSQL only; received Doctrine\\DBAL\\Platforms\\OraclePlatform.');

        new DbalEventStore($connection, $this->eventMapper());
    }

    public function test_that_postgresql_is_an_accepted_platform(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->once()->andReturn(new PostgreSQLPlatform());

        self::assertInstanceOf(DbalEventStore::class, new DbalEventStore($connection, $this->eventMapper()));
    }

    #[TestWith([0], 'integer zero')]
    #[TestWith(['0'], 'numeric string zero')]
    public function test_that_append_persists_a_mapped_message_and_advances_the_global_position(int|string $storedGlobalPosition): void
    {
        $connection = $this->sqliteConnection(2);
        $connection->shouldReceive('transactional')->once()->andReturnUsing(static function (callable $operation): void {
            $operation();
        });
        $connection->shouldReceive('executeStatement')->once();
        $connection->shouldReceive('fetchOne')->once()->with(
            'SELECT position FROM "event_store_global_position" WHERE singleton = ?',
            [1],
        )->andReturn($storedGlobalPosition);
        $connection->shouldReceive('fetchOne')->once()->with(
            'SELECT stream_version FROM "event_store_events" WHERE aggregate_name = ? AND aggregate_identifier = ?'
            .' ORDER BY stream_version DESC LIMIT 1',
            ['order', 'order-42'],
        )->andReturnFalse();
        $connection->shouldReceive('fetchAssociative')->once()->andReturnFalse();
        $connection->shouldReceive('insert')->once()->withArgs(static function (string $table, array $row): bool {
            return $table === '"event_store_events"'
                && $row['aggregate_name'] === 'order'
                && $row['aggregate_identifier'] === 'order-42'
                && $row['stream_version'] === 1
                && $row['global_position'] === 1
                && $row['event_name'] === 'orders.placed';
        });
        $connection->shouldReceive('update')->once()->with(
            '"event_store_global_position"',
            ['position' => 1],
            ['singleton' => 1],
        );

        (new DbalEventStore($connection, $this->eventMapper()))->append(
            new StreamId('order', 'order-42'),
            0,
            [$this->message('6ba7b841-9dad-11d1-80b4-00c04fd430c8', 'order-42')],
        );
    }

    public function test_that_append_rejects_a_missing_allocator_before_accessing_events(): void
    {
        $connection = $this->sqliteConnection(2);
        $connection->shouldReceive('transactional')->once()->andReturnUsing(static function (callable $operation): void {
            $operation();
        });
        $connection->shouldReceive('executeStatement')->once();
        $connection->shouldReceive('fetchOne')->once()->with(
            'SELECT position FROM "event_store_global_position" WHERE singleton = ?',
            [1],
        )->andReturnFalse();
        $connection->shouldNotReceive('fetchAssociative', 'insert', 'update');
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The global event position allocator singleton is missing.');

        $eventStore->append(new StreamId('order', 'order-42'), 0, [
            $this->message('6ba7b841-9dad-11d1-80b4-00c04fd430c8', 'order-42'),
        ]);
    }

    public function test_that_append_rejects_duplicate_message_identifiers_before_persisting(): void
    {
        $connection = $this->sqliteConnection(2);
        $connection->shouldReceive('transactional')->once()->andReturnUsing(static function (callable $operation): void {
            $operation();
        });
        $connection->shouldReceive('executeStatement')->once();
        $connection->shouldReceive('fetchOne')->twice()->andReturn(0, 0);
        $connection->shouldReceive('fetchAssociative')->twice()->andReturnFalse();
        $connection->shouldNotReceive('insert');
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(OptimisticConcurrencyException::class);

        $eventStore->append(new StreamId('order', 'order-42'), 0, [
            $this->message('6ba7b842-9dad-11d1-80b4-00c04fd430c8', 'one'),
            $this->message('6ba7b842-9dad-11d1-80b4-00c04fd430c8', 'two'),
        ]);
    }

    public function test_that_existing_messages_with_a_different_stream_identity_are_not_an_exact_retry(): void
    {
        $connection = $this->sqliteConnection(2);
        $connection->shouldReceive('transactional')->once()->andReturnUsing(static function (callable $operation): void {
            $operation();
        });
        $connection->shouldReceive('executeStatement')->once();
        $connection->shouldReceive('fetchOne')->twice()->andReturn(0, 0);
        $connection->shouldReceive('fetchAssociative')->twice()->andReturn(
            [
                'aggregate_name' => 'shipment',
                'aggregate_identifier' => 'order-42',
                'stream_version' => 1,
            ],
            [
                'aggregate_name' => 'order',
                'aggregate_identifier' => 'other-order',
                'stream_version' => 2,
            ],
        );
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(OptimisticConcurrencyException::class);

        $eventStore->append(new StreamId('order', 'order-42'), 0, [
            $this->message('6ba7b849-9dad-11d1-80b4-00c04fd430c8', 'one'),
            $this->message('6ba7b850-9dad-11d1-80b4-00c04fd430c8', 'two'),
        ]);
    }

    public function test_that_an_existing_message_with_its_intended_stream_position_needs_no_mapping(): void
    {
        $connection = $this->sqliteConnection(2);
        $connection->shouldReceive('transactional')->once()->andReturnUsing(static function (callable $operation): void {
            $operation();
        });
        $connection->shouldReceive('executeStatement')->once();
        $connection->shouldReceive('fetchOne')->twice()->andReturn(0, 1);
        $connection->shouldReceive('fetchAssociative')->once()->andReturn([
            'aggregate_name' => 'order',
            'aggregate_identifier' => 'order-42',
            'stream_version' => 1,
        ]);
        $connection->shouldNotReceive('insert');

        (new DbalEventStore($connection, new EventMapper([])))->append(
            new StreamId('order', 'order-42'),
            0,
            [$this->message('6ba7b851-9dad-11d1-80b4-00c04fd430c8', 'order-42')],
        );
    }

    public function test_that_a_unique_constraint_failure_from_mapping_is_not_reclassified_as_a_write_race(): void
    {
        $failure = $this->uniqueConstraintViolation();
        $event = $this->mock(Event::class);
        $event->shouldReceive('toArray')->once()->andThrow($failure);
        $eventMapper = new EventMapper([]);
        $eventMapper->register('orders', new EventMapping('placed', $event::class, 1));
        $connection = $this->sqliteConnection(2);
        $connection->shouldReceive('transactional')->once()->andReturnUsing(static function (callable $operation): void {
            $operation();
        });
        $connection->shouldReceive('executeStatement')->once();
        $connection->shouldReceive('fetchOne')->twice()->andReturn(0, 0);
        $connection->shouldReceive('fetchAssociative')->once()->andReturnFalse();
        $connection->shouldNotReceive('insert');
        $connection->shouldNotReceive('update');

        $this->expectExceptionObject($failure);

        (new DbalEventStore($connection, $eventMapper))->append(
            new StreamId('order', 'order-42'),
            0,
            [EventMessage::create($event)],
        );
    }

    public function test_that_a_unique_constraint_race_is_an_exact_retry_when_every_message_matches(): void
    {
        $message = $this->message('6ba7b843-9dad-11d1-80b4-00c04fd430c8', 'order-42');
        $connection = $this->sqliteConnection();
        $connection->shouldReceive('transactional')->once()->andThrow($this->uniqueConstraintViolation());
        $connection->shouldReceive('fetchAssociative')->once()->andReturn([
            'aggregate_name' => 'order',
            'aggregate_identifier' => 'order-42',
            'stream_version' => 1,
        ]);

        (new DbalEventStore($connection, $this->eventMapper()))->append(
            new StreamId('order', 'order-42'),
            0,
            [$message],
        );
    }

    public function test_that_a_unique_constraint_race_with_a_newer_stream_becomes_an_optimistic_conflict(): void
    {
        $message = $this->message('6ba7b844-9dad-11d1-80b4-00c04fd430c8', 'order-42');
        $connection = $this->sqliteConnection();
        $connection->shouldReceive('transactional')->once()->andThrow($this->uniqueConstraintViolation());
        $connection->shouldReceive('fetchAssociative')->once()->andReturnFalse();
        $connection->shouldReceive('fetchOne')->once()->andReturn(1);
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(OptimisticConcurrencyException::class);

        $eventStore->append(new StreamId('order', 'order-42'), 0, [$message]);
    }

    public function test_that_a_unique_constraint_race_with_an_existing_message_identifier_becomes_an_optimistic_conflict(): void
    {
        $message = $this->message('6ba7b845-9dad-11d1-80b4-00c04fd430c8', 'order-42');
        $connection = $this->sqliteConnection();
        $connection->shouldReceive('transactional')->once()->andThrow($this->uniqueConstraintViolation());
        $connection->shouldReceive('fetchAssociative')->once()->andReturnFalse();
        $connection->shouldReceive('fetchOne')->twice()->andReturn(0, (string) $message->id());
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(OptimisticConcurrencyException::class);

        $eventStore->append(new StreamId('order', 'order-42'), 0, [$message]);
    }

    public function test_that_an_unrelated_unique_constraint_race_propagates_unchanged(): void
    {
        $failure = $this->uniqueConstraintViolation();
        $message = $this->message('6ba7b846-9dad-11d1-80b4-00c04fd430c8', 'order-42');
        $connection = $this->sqliteConnection();
        $connection->shouldReceive('transactional')->once()->andThrow($failure);
        $connection->shouldReceive('fetchAssociative')->once()->andReturnFalse();
        $connection->shouldReceive('fetchOne')->twice()->andReturn(0, false);
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectExceptionObject($failure);

        $eventStore->append(new StreamId('order', 'order-42'), 0, [$message]);
    }

    public function test_that_stream_and_global_reads_hydrate_records_in_storage_order(): void
    {
        $connection = $this->sqliteConnection(2);
        $connection->shouldReceive('fetchOne')->once()->with('PRAGMA read_uncommitted')->andReturn(0);
        $record = $this->streamRecord();
        $result = $this->mock(Result::class);
        $result->shouldReceive('fetchAssociative')->twice()->andReturn($record, false);
        $result->shouldReceive('free')->once();
        $connection->shouldReceive('executeQuery')->once()->with(
            'SELECT * FROM "event_store_events" WHERE aggregate_name = ? AND aggregate_identifier = ? ORDER BY stream_version ASC',
            ['order', 'order-42'],
        )->andReturn($result);
        $connection->shouldReceive('isTransactionActive')->andReturnFalse();
        $connection->shouldReceive('isAutoCommit')->andReturnTrue();
        $connection->shouldReceive('fetchAllAssociative')->once()->with(
            'SELECT * FROM "event_store_events" WHERE global_position > ? ORDER BY global_position ASC LIMIT ?',
            [0, 10],
            [ParameterType::INTEGER, ParameterType::INTEGER],
        )->andReturn([$record]);
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $events = [...$eventStore->readStream(new StreamId('order', 'order-42'))];

        self::assertSame(4, $events[0]->globalPosition());
        self::assertSame(['order_id' => 'order-42'], $events[0]->message()->payload()->toArray());
        self::assertSame(4, [...$eventStore->readAllAfter(0, 10)][0]->globalPosition());
    }

    public function test_that_stream_read_releases_its_result_when_the_consumer_stops_after_one_event(): void
    {
        $connection = $this->sqliteConnection();
        $result = $this->mock(Result::class);
        $result->shouldReceive('fetchAssociative')->once()->andReturn($this->streamRecord());
        $result->shouldReceive('free')->once();
        $connection->shouldReceive('executeQuery')->once()->andReturn($result);
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        foreach ($eventStore->readStream(new StreamId('order', 'order-42')) as $storedEvent) {
            self::assertSame(4, $storedEvent->globalPosition());
            break;
        }
    }

    public function test_that_stream_read_releases_its_result_on_invalid_payload_json(): void
    {
        $connection = $this->sqliteConnection();
        $result = $this->mock(Result::class);
        $record = $this->streamRecord();
        $record['payload'] = '{';
        $result->shouldReceive('fetchAssociative')->once()->andReturn($record);
        $result->shouldReceive('free')->once();
        $connection->shouldReceive('executeQuery')->once()->andReturn($result);
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(JsonException::class);

        [...$eventStore->readStream(new StreamId('order', 'order-42'))];
    }

    public function test_that_stream_read_releases_its_result_on_a_failed_fetch(): void
    {
        $connection = $this->sqliteConnection();
        $result = $this->mock(Result::class);
        $failure = new RuntimeException('fetch failed');
        $result->shouldReceive('fetchAssociative')->once()->andThrow($failure);
        $result->shouldReceive('free')->once();
        $connection->shouldReceive('executeQuery')->once()->andReturn($result);
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectExceptionObject($failure);

        [...$eventStore->readStream(new StreamId('order', 'order-42'))];
    }

    public function test_that_the_global_feed_rejects_negative_limits_before_querying(): void
    {
        $connection = $this->sqliteConnection();
        $connection->shouldNotReceive('fetchOne');
        $connection->shouldNotReceive('fetchAllAssociative');
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(InvalidArgumentException::class);

        [...$eventStore->readAllAfter(0, -1)];
    }

    #[TestWith([true, true], 'active transaction')]
    #[TestWith([false, false], 'auto-commit disabled before connecting')]
    public function test_that_the_global_feed_rejects_transactional_connections_before_querying(
        bool $activeTransaction,
        bool $autoCommit,
    ): void {
        $connection = $this->sqliteConnection();
        $connection->shouldReceive('isTransactionActive')->andReturn($activeTransaction);
        $connection->shouldReceive('isAutoCommit')->andReturn($autoCommit);
        $connection->shouldNotReceive('fetchAllAssociative');
        $connection->shouldNotReceive('fetchOne');
        $connection->shouldNotReceive('commit');
        $connection->shouldNotReceive('rollBack');
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The global event feed requires auto-commit and no active transaction.');

        [...$eventStore->readAllAfter(0, 10)];
    }

    public function test_that_the_global_feed_rejects_sqlite_dirty_reads_before_querying_events(): void
    {
        $connection = $this->sqliteConnection(2);
        $connection->shouldReceive('isTransactionActive')->andReturnFalse();
        $connection->shouldReceive('isAutoCommit')->andReturnTrue();
        $connection->shouldReceive('fetchOne')->once()->with('PRAGMA read_uncommitted')->andReturn(1);
        $connection->shouldNotReceive('fetchAllAssociative');
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The global event feed requires committed-read isolation.');

        [...$eventStore->readAllAfter(0, 10)];
    }

    #[TestWith([['autocommit' => 'ON', 'transaction_isolation' => 'READ-UNCOMMITTED'], 'committed-read isolation'])]
    #[TestWith([['autocommit' => 'ON'], 'committed-read isolation'], 'unknown isolation')]
    #[TestWith([['autocommit' => 'OFF', 'transaction_isolation' => 'READ-COMMITTED'], 'auto-commit'])]
    public function test_that_the_global_feed_rejects_unsafe_mysql_session_settings(
        array $session,
        string $reason,
    ): void {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->twice()->andReturn(new MySQLPlatform());
        $connection->shouldReceive('isTransactionActive')->andReturnFalse();
        $connection->shouldReceive('isAutoCommit')->andReturnTrue();
        $connection->shouldReceive('fetchAllKeyValue')->once()->andReturn($session);
        $connection->shouldNotReceive('fetchAllAssociative');
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($reason);

        [...$eventStore->readAllAfter(0, 10)];
    }

    public function test_that_the_global_feed_accepts_committed_isolation_from_the_legacy_mysql_session_variable(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->twice()->andReturn(new MySQLPlatform());
        $connection->shouldReceive('isTransactionActive')->andReturnFalse();
        $connection->shouldReceive('isAutoCommit')->andReturnTrue();
        $connection->shouldReceive('fetchAllKeyValue')->once()->andReturn([
            'autocommit' => 'ON',
            'tx_isolation' => 'REPEATABLE-READ',
        ]);
        $connection->shouldReceive('fetchAllAssociative')->once()->andReturn([]);
        $eventStore = new DbalEventStore($connection, $this->eventMapper());

        self::assertSame([], [...$eventStore->readAllAfter(0, 10)]);
    }

    #[DataProvider('configuredRaceOutcomes')]
    public function test_that_post_rollback_retry_classification_uses_only_selected_storage(string $outcome): void
    {
        $connection = $this->sqliteConnection();
        $failure = $this->uniqueConstraintViolation();
        $message = $this->message('6ba7b852-9dad-11d1-80b4-00c04fd430c8', 'order-42');
        $connection->shouldReceive('transactional')->once()->andThrow($failure);
        $record = $outcome === 'exact' ? [
            'aggregate_name' => 'order',
            'aggregate_identifier' => 'order-42',
            'stream_version' => 1,
        ] : false;
        $connection->shouldReceive('fetchAssociative')->once()->with(
            'SELECT aggregate_name, aggregate_identifier, stream_version FROM "Order" WHERE message_id = ?',
            [(string) $message->id()],
        )->andReturn($record);
        if ($outcome !== 'exact') {
            $connection->shouldReceive('fetchOne')->once()->with(
                'SELECT stream_version FROM "Order" WHERE aggregate_name = ? AND aggregate_identifier = ?'
                .' ORDER BY stream_version DESC LIMIT 1',
                ['order', 'order-42'],
            )->andReturn($outcome === 'version' ? '1' : false);
            if ($outcome !== 'version') {
                $connection->shouldReceive('fetchOne')->once()->with(
                    'SELECT message_id FROM "Order" WHERE message_id = ?',
                    [(string) $message->id()],
                )->andReturn($outcome === 'identity' ? (string) $message->id() : false);
            }
            if ($outcome === 'unrelated') {
                $this->expectExceptionObject($failure);
            } else {
                $this->expectException(OptimisticConcurrencyException::class);
            }
        }
        $eventStore = new DbalEventStore($connection, $this->eventMapper(), new DbalEventStoreTables('Order', 'Group'));
        $eventStore->append(new StreamId('order', 'order-42'), 0, [$message]);
    }

    public static function configuredRaceOutcomes(): iterable
    {
        foreach (['exact', 'version', 'identity', 'unrelated'] as $outcome) {
            yield $outcome => [$outcome];
        }
    }

    /** @return array<string, mixed> */
    private function streamRecord(): array
    {
        return [
            'aggregate_name' => 'order',
            'aggregate_identifier' => 'order-42',
            'event_name' => 'orders.placed',
            'schema_version' => 1,
            'stream_version' => 1,
            'global_position' => 4,
            'payload' => json_encode(['order_id' => 'order-42'], JSON_THROW_ON_ERROR),
            'message_id' => '6ba7b847-9dad-11d1-80b4-00c04fd430c8',
            'message_timestamp' => '2026-08-02T10:15:00.000018+00:00',
            'message_meta' => json_encode(['trace' => 'test'], JSON_THROW_ON_ERROR),
        ];
    }

    private function sqliteConnection(int $platformCalls = 1): Connection
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->times($platformCalls)->andReturn(new SQLitePlatform());

        return $connection;
    }

    private function eventMapper(): EventMapper
    {
        return new EventMapper([new class implements EventMappingProvider {
            public function namespace(): string
            {
                return 'orders';
            }

            public function mappings(): iterable
            {
                yield new EventMapping('placed', DbalEventStoreUnitEvent::class, 1);
            }
        }]);
    }

    private function message(string $messageId, string $orderId): EventMessage
    {
        return new EventMessage(
            MessageId::fromString($messageId),
            new DateTimeImmutable('2026-08-02T10:15:00.000018+00:00'),
            new DbalEventStoreUnitEvent($orderId),
            Meta::create(),
        );
    }

    private function uniqueConstraintViolation(): UniqueConstraintViolationException
    {
        $driverFailure = new class('forced unique constraint race') extends \RuntimeException implements DriverException {
            public function getSQLState(): ?string
            {
                return '23000';
            }
        };

        return new UniqueConstraintViolationException($driverFailure, null);
    }
}

final readonly class DbalEventStoreUnitEvent implements Event
{
    public function __construct(private string $orderId)
    {
    }

    public static function fromArray(array $data): static
    {
        return new self((string) $data['order_id']);
    }

    public function toArray(): array
    {
        return ['order_id' => $this->orderId];
    }
}
