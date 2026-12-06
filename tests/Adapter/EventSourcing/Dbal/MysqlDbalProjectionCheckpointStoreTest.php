<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\Test\Common\TestCase\EventSourcing\DbalProjectionCheckpointStoreConformanceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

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

    public function test_that_mysql_projector_names_are_exact(): void
    {
        $checkpointStore = $this->createProjectionCheckpointStore();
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

    protected function createConnection(): Connection
    {
        $dsn = getenv('FIGHT_COMMON_MYSQL_DSN');
        self::assertIsString($dsn);
        $params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($dsn);

        return DriverManager::getConnection($params);
    }
}
