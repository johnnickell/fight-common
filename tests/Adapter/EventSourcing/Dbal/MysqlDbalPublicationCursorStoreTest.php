<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\Test\Common\TestCase\EventSourcing\DbalPublicationCursorStoreConformanceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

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

    public function test_that_mysql_publication_names_are_exact(): void
    {
        $cursorStore = $this->createPublicationCursorStore();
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
