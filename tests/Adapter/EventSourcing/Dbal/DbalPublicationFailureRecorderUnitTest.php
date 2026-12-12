<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationFailureRecorder;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationFailureTables;
use Fight\Common\Application\EventSourcing\EventPublicationFailure;
use Fight\Common\Application\Messaging\Event\EventDispatchFailed;
use Fight\Common\Application\Messaging\Event\EventHandlerFailure;
use Fight\Common\Domain\EventSourcing\StoredEvent;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use Fight\Test\Common\TestCase\UnitTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DbalPublicationFailureRecorder::class)]
final class DbalPublicationFailureRecorderUnitTest extends UnitTestCase
{
    public static function selections(): iterable
    {
        yield 'default' => [new DbalPublicationFailureTables(), 'publication_failures', 'publication_handler_failures'];
        yield 'configured' => [new DbalPublicationFailureTables('Order', 'Group'), 'Order', 'Group'];
    }

    #[DataProvider('selections')]
    public function test_that_record_inserts_the_failure_and_each_handler_snapshot_atomically(
        DbalPublicationFailureTables $tables, string $failureTable, string $handlerFailureTable,
    ): void {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('isTransactionActive')->once()->andReturn(false);
        $connection->shouldReceive('isAutoCommit')->once()->andReturn(true);
        $connection->shouldReceive('getDatabasePlatform')->once()->andReturn(new SQLitePlatform());
        $connection->shouldReceive('transactional')->once()->andReturnUsing(
            function (callable $operation) use ($connection): void {
                $operation($connection);
            },
        );
        $connection->shouldReceive('insert')->once()->with('"'.$failureTable.'"', [
            'publication_name' => 'orders.subscribers',
            'aggregate_name' => 'order',
            'aggregate_identifier' => 'order-42',
            'event_name' => 'orders.order-placed',
            'schema_version' => 2,
            'stream_version' => 7,
            'global_position' => 23,
            'message_id' => '6ba7b841-9dad-11d1-80b4-00c04fd430c8',
            'dispatch_started_at' => '2026-08-09T09:15:30.123456+00:00',
        ]);
        $connection->shouldReceive('insert')->once()->with('"'.$handlerFailureTable.'"', [
            'publication_name' => 'orders.subscribers',
            'global_position' => 23,
            'handler_position' => 0,
            'callable_description' => 'OrdersSubscriber::onOrderPlaced',
            'exception_class' => \RuntimeException::class,
            'exception_code' => 73,
            'diagnostic_message' => 'Inventory unavailable.',
        ]);

        (new DbalPublicationFailureRecorder(connection: $connection, tables: $tables))->record($this->failure());
    }

    public function test_that_record_rejects_a_caller_transaction_before_starting_its_own(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('isTransactionActive')->once()->andReturn(true);
        $connection->shouldNotReceive('transactional');

        $this->expectException(LogicException::class);
        (new DbalPublicationFailureRecorder($connection))->record($this->failure());
    }

    public function test_that_record_rejects_auto_commit_off_before_starting_a_transaction(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('isTransactionActive')->once()->andReturn(false);
        $connection->shouldReceive('isAutoCommit')->once()->andReturn(false);
        $connection->shouldNotReceive('transactional');

        $this->expectException(LogicException::class);
        (new DbalPublicationFailureRecorder($connection))->record($this->failure());
    }

    public function test_that_record_keeps_the_first_evidence_when_the_correlation_key_already_exists(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('isTransactionActive')->twice()->andReturn(false);
        $connection->shouldReceive('isAutoCommit')->once()->andReturn(true);
        $connection->shouldReceive('transactional')->once()->andThrow($this->uniqueConstraintViolation());
        $connection->shouldReceive('getDatabasePlatform')->once()->andReturn(new SQLitePlatform());
        $connection->shouldReceive('fetchOne')->once()->with('PRAGMA read_uncommitted')->andReturn(0);
        $connection->shouldReceive('fetchOne')->once()->withArgs(
            static fn (string $sql, array $key): bool => ['orders.subscribers', 23] === $key,
        )->andReturn('orders.subscribers');

        (new DbalPublicationFailureRecorder($connection))->record($this->failure());
    }

    public function test_that_record_propagates_the_unique_violation_without_recorded_diagnostics(): void
    {
        $storageFailure = $this->uniqueConstraintViolation();
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('isTransactionActive')->twice()->andReturn(false);
        $connection->shouldReceive('isAutoCommit')->once()->andReturn(true);
        $connection->shouldReceive('transactional')->once()->andThrow($storageFailure);
        $connection->shouldReceive('getDatabasePlatform')->once()->andReturn(new SQLitePlatform());
        $connection->shouldReceive('fetchOne')->once()->with('PRAGMA read_uncommitted')->andReturn(0);
        $connection->shouldReceive('fetchOne')->once()->withArgs(
            static fn (string $sql, array $key): bool => ['orders.subscribers', 23] === $key,
        )->andReturn(false);

        try {
            (new DbalPublicationFailureRecorder($connection))->record($this->failure());
            self::fail('Expected the original storage failure.');
        } catch (UniqueConstraintViolationException $propagatedFailure) {
            self::assertSame($storageFailure, $propagatedFailure);
        }
    }

    public function test_that_record_does_not_check_retry_evidence_if_a_failed_write_leaves_a_transaction_active(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('isTransactionActive')->twice()->andReturn(false, true);
        $connection->shouldReceive('isAutoCommit')->once()->andReturn(true);
        $connection->shouldReceive('transactional')->once()->andThrow($this->uniqueConstraintViolation());
        $connection->shouldNotReceive('fetchOne');

        $this->expectException(UniqueConstraintViolationException::class);
        (new DbalPublicationFailureRecorder($connection))->record($this->failure());
    }

    /**
     * Rejects retry proof under SQLite's dirty-read setting
     */
    public function test_that_record_rejects_retry_proof_with_sqlite_dirty_reads_enabled(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('isTransactionActive')->twice()->andReturn(false);
        $connection->shouldReceive('isAutoCommit')->once()->andReturn(true);
        $connection->shouldReceive('transactional')->once()->andThrow($this->uniqueConstraintViolation());
        $connection->shouldReceive('getDatabasePlatform')->once()->andReturn(new SQLitePlatform());
        $connection->shouldReceive('fetchOne')->once()->with('PRAGMA read_uncommitted')->andReturn(1);
        $connection->shouldNotReceive('fetchOne')->withArgs(
            static fn (string $sql, array $key): bool => ['orders.subscribers', 23] === $key,
        );

        $this->expectException(UniqueConstraintViolationException::class);
        (new DbalPublicationFailureRecorder($connection))->record($this->failure());
    }

    private function failure(): EventPublicationFailure
    {
        $event = new class implements Event {
            public static function fromArray(array $data): static
            {
                return new self();
            }

            public function toArray(): array
            {
                return [];
            }
        };
        $storedEvent = new StoredEvent(
            new StreamId('order', 'order-42'),
            'orders.order-placed',
            2,
            7,
            23,
            new EventMessage(
                MessageId::fromString('6ba7b841-9dad-11d1-80b4-00c04fd430c8'),
                new DateTimeImmutable('2026-08-09T09:14:00.000001+00:00'),
                $event,
                Meta::create(),
            ),
        );

        return EventPublicationFailure::fromDispatchFailure(
            'orders.subscribers',
            $storedEvent,
            new DateTimeImmutable('2026-08-09T04:15:30.123456-05:00'),
            new EventDispatchFailed([
                new EventHandlerFailure(
                    'OrdersSubscriber::onOrderPlaced',
                    new \RuntimeException('Inventory unavailable.', 73),
                ),
            ]),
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
