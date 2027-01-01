<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationCursorStore;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationCursorStoreSchema;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationFailureRecorder;
use Fight\Common\Adapter\EventSourcing\InMemory\InMemoryEventStore;
use Fight\Common\Adapter\Messaging\Event\Sync\SimpleEventDispatcher;
use Fight\Common\Application\EventSourcing\EventPublicationRunner;
use Fight\Common\Domain\EventSourcing\EventMapper;
use Fight\Common\Domain\EventSourcing\EventMapping;
use Fight\Common\Domain\EventSourcing\StreamId;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Utility\ClassName;
use Fight\Test\Common\TestCase\EventSourcing\DbalPublicationFailureRecorderConformanceTestCase;
use Fight\Test\Common\TestCase\EventSourcing\PublicationFailedEventFixture;
use LogicException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Class DbalPublicationFailureRecorderTest
 *
 * SQLite publication-failure recorder conformance tests
 */
#[CoversNothing]
final class DbalPublicationFailureRecorderTest extends DbalPublicationFailureRecorderConformanceTestCase
{
    private ?string $databasePath = null;

    #[TestWith([true], 'active caller transaction')]
    #[TestWith([false], 'lazy recorder with auto-commit disabled')]
    public function test_that_a_first_diagnostic_requires_a_committing_connection_before_cursor_advancement(
        bool $hasCallerTransaction,
    ): void {
        $observerConnection = $this->resetDatabase();
        $recorderConnection = $this->createConnection();
        // Separate SQLite databases prevent a writer lock from hiding premature cursor advancement.
        $cursorConnection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        new DbalPublicationCursorStoreSchema()->install($cursorConnection);
        $cursorStore = new DbalPublicationCursorStore($cursorConnection);
        $eventMapper = new EventMapper([]);
        $eventMapper->register('orders', new EventMapping('failed', PublicationFailedEventFixture::class, 1));
        $eventStore = new InMemoryEventStore($eventMapper);
        $eventStore->append(new StreamId('order', 'order-42'), 0, [EventMessage::create(new PublicationFailedEventFixture())]);
        $subscriberConnection = new PDO('sqlite::memory:');
        $subscriberConnection->exec('CREATE TABLE orders (id INTEGER UNIQUE)');
        $subscriberConnection->exec('INSERT INTO orders VALUES (42)');
        $completedDeliveries = 0;
        $eventDispatcher = new SimpleEventDispatcher();
        $eventType = ClassName::underscore(PublicationFailedEventFixture::class);
        $eventDispatcher->addHandler($eventType, static function () use (&$completedDeliveries): void {
            $completedDeliveries++;
        }, 1);
        $eventDispatcher->addHandler($eventType, static function () use ($subscriberConnection): void {
            $subscriberConnection->exec('INSERT INTO orders VALUES (42)');
        });
        $publicationRunner = new EventPublicationRunner(
            'orders.subscribers', $eventStore, $eventDispatcher, $cursorStore,
            new DbalPublicationFailureRecorder($recorderConnection),
        );

        if ($hasCallerTransaction) {
            $recorderConnection->beginTransaction();
        } else {
            $recorderConnection->setAutoCommit(false);
        }
        try {
            $rejection = null;
            try {
                $publicationRunner->run(1);
            } catch (LogicException $rejectedConnection) {
                $rejection = $rejectedConnection;
            }

            self::assertSame(1, $completedDeliveries);
            self::assertSame(0, $cursorStore->load('orders.subscribers'));
            self::assertInstanceOf(LogicException::class, $rejection);
            self::assertSame($hasCallerTransaction, $recorderConnection->isConnected());
            self::assertSame($hasCallerTransaction, $recorderConnection->isAutoCommit());
            self::assertSame($hasCallerTransaction ? 1 : 0, $recorderConnection->getTransactionNestingLevel());
            if ($hasCallerTransaction) {
                self::assertSame(0, $recorderConnection->fetchOne('SELECT COUNT(*) FROM publication_failures'));
                self::assertSame(0, $recorderConnection->fetchOne('SELECT COUNT(*) FROM publication_handler_failures'));
            }
            self::assertSame(0, $observerConnection->fetchOne('SELECT COUNT(*) FROM publication_failures'));
            self::assertSame(0, $observerConnection->fetchOne('SELECT COUNT(*) FROM publication_handler_failures'));
        } finally {
            if ($recorderConnection->isTransactionActive()) {
                $recorderConnection->rollBack();
            }
            $recorderConnection->close();
        }

        $recorderConnection->setAutoCommit(true);
        $publicationRunner->run(1);
        $publicationRunner->run(1);

        self::assertSame(2, $completedDeliveries);
        self::assertSame(1, $cursorStore->load('orders.subscribers'));
        self::assertSame([['orders.subscribers', 1]], $observerConnection->fetchAllNumeric(
            'SELECT publication_name, global_position FROM publication_failures',
        ));
        $handlerFailures = $observerConnection->fetchAllNumeric(
            'SELECT publication_name, global_position, exception_class, exception_code, diagnostic_message'
            . ' FROM publication_handler_failures',
        );
        self::assertCount(1, $handlerFailures);
        self::assertSame(['orders.subscribers', 1, PDOException::class, 0], array_slice($handlerFailures[0], 0, 4));
        self::assertStringStartsWith('SQLSTATE[23000]', $handlerFailures[0][4]);
    }

    /**
     * Removes the temporary SQLite database
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        if (null !== $this->databasePath && file_exists($this->databasePath)) {
            unlink($this->databasePath);
        }
    }

    /**
     * Creates a SQLite connection for the adapter under test
     */
    protected function createConnection(): Connection
    {
        if (null === $this->databasePath) {
            $this->databasePath = sprintf(
                '%s/fight-common-publication-failures-%s.sqlite',
                sys_get_temp_dir(),
                bin2hex(random_bytes(8)),
            );
        }

        return DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'path'   => $this->databasePath
        ]);
    }
}
