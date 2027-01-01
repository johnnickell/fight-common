<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\TransactionIsolationLevel;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationCursorStore;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationCursorStoreSchema;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTableName;
use Fight\Test\Common\TestCase\EventSourcing\DbalPublicationCursorStoreConformanceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Class MysqlDbalPublicationCursorStoreTest
 *
 * MySQL publication cursor conformance tests
 */
#[CoversNothing]
#[Group('server-database')]
final class MysqlDbalPublicationCursorStoreTest extends DbalPublicationCursorStoreConformanceTestCase
{
    /**
     * Requires the complete-suite MySQL connection
     */
    protected function setUp(): void
    {
        parent::setUp();

        self::assertIsString(
            getenv('FIGHT_COMMON_MYSQL_DSN'),
            'FIGHT_COMMON_MYSQL_DSN is required for the complete server-database suite.',
        );
    }

    #[TestWith([false], 'installed schema')]
    #[TestWith([true], 'generated DDL')]
    public function test_that_mysql_publication_names_are_exact(bool $generateDdl): void
    {
        $connection = $this->createConnection();
        $table = new DbalTableName('Order');
        $platform = $connection->getDatabasePlatform();
        $connection->executeStatement('DROP TABLE IF EXISTS '.$table->quoted($platform));
        $schemaBuilder = new DbalPublicationCursorStoreSchema($table);
        if ($generateDdl) {
            foreach ($schemaBuilder->schema()->toSql($platform) as $statement) {
                $connection->executeStatement($statement);
            }
        } else {
            $schemaBuilder->install($connection);
        }
        $cursorStore = new DbalPublicationCursorStore($connection, $table);
        $cursorStore->save('orders', 11);
        $cursorStore->save('Orders', 13);
        $cursorStore->save('orders ', 17);
        $cursorStore->save('orders', 19);

        self::assertSame(19, $cursorStore->load('orders'));
        self::assertSame(13, $cursorStore->load('Orders'));
        self::assertSame(17, $cursorStore->load('orders '));
        self::assertSame(0, $cursorStore->load('ORDERS'));
        self::assertSame(0, $cursorStore->load('orders  '));
    }

    public function test_that_mysql_accepts_equal_progress_after_the_caller_snapshot(): void
    {
        $connection = $this->resetDatabase();
        $cursorStore = new DbalPublicationCursorStore($connection);
        $concurrentCursorStore = new DbalPublicationCursorStore($this->createConnection());
        $connection->setTransactionIsolation(TransactionIsolationLevel::REPEATABLE_READ);
        $connection->beginTransaction();
        try {
            self::assertSame(0, $cursorStore->load('orders'));
            $concurrentCursorStore->save('orders', 7);

            $cursorStore->save('orders', 7);

            self::assertSame(0, $cursorStore->load('orders'));
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * Creates a MySQL connection for the adapter under test
     */
    protected function createConnection(): Connection
    {
        $dsn = getenv('FIGHT_COMMON_MYSQL_DSN');
        self::assertIsString($dsn);
        $params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($dsn);

        return DriverManager::getConnection($params);
    }
}
