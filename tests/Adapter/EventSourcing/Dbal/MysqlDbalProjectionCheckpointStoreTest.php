<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\TransactionIsolationLevel;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalProjectionCheckpointStore;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalProjectionCheckpointStoreSchema;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTableName;
use Fight\Test\Common\TestCase\EventSourcing\DbalProjectionCheckpointStoreConformanceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversNothing]
#[Group('server-database')]
final class MysqlDbalProjectionCheckpointStoreTest extends DbalProjectionCheckpointStoreConformanceTestCase
{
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
    public function test_that_mysql_projector_names_are_exact(bool $generateDdl): void
    {
        $connection = $this->createConnection();
        $table = new DbalTableName('Order');
        $platform = $connection->getDatabasePlatform();
        $connection->executeStatement('DROP TABLE IF EXISTS '.$table->quoted($platform));
        $schemaBuilder = new DbalProjectionCheckpointStoreSchema($table);
        if ($generateDdl) {
            foreach ($schemaBuilder->schema()->toSql($platform) as $statement) {
                $connection->executeStatement($statement);
            }
        } else {
            $schemaBuilder->install($connection);
        }
        $checkpointStore = new DbalProjectionCheckpointStore($connection, $table);
        $checkpointStore->save('orders', 11);
        $checkpointStore->save('Orders', 13);
        $checkpointStore->save('orders ', 17);

        self::assertSame(11, $checkpointStore->load('orders'));
        self::assertSame(13, $checkpointStore->load('Orders'));
        self::assertSame(17, $checkpointStore->load('orders '));
        self::assertSame(0, $checkpointStore->load('ORDERS'));
        self::assertSame(0, $checkpointStore->load('orders  '));

        $checkpointStore->reset('orders ');
        self::assertSame(0, $checkpointStore->load('orders '));
        self::assertSame(11, $checkpointStore->load('orders'));
    }

    public function test_that_mysql_accepts_equal_progress_after_the_caller_snapshot(): void
    {
        $connection = $this->resetDatabase();
        $checkpointStore = new DbalProjectionCheckpointStore($connection);
        $concurrentCheckpointStore = new DbalProjectionCheckpointStore($this->createConnection());
        $connection->setTransactionIsolation(TransactionIsolationLevel::REPEATABLE_READ);
        $connection->beginTransaction();
        try {
            self::assertSame(0, $checkpointStore->load('orders'));
            $concurrentCheckpointStore->save('orders', 7);

            $checkpointStore->save('orders', 7);

            self::assertSame(0, $checkpointStore->load('orders'));
        } finally {
            $connection->rollBack();
        }
    }

    protected function createConnection(): Connection
    {
        $dsn = getenv('FIGHT_COMMON_MYSQL_DSN');
        self::assertIsString($dsn);
        $params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($dsn);

        return DriverManager::getConnection($params);
    }
}
