<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventStoreSchema;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventStoreTables;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalProjectionCheckpointStoreSchema;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationCursorStoreSchema;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTableName;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
#[Group('server-database')]
final class MysqlDbalEventIdentitySchemaTest extends TestCase
{
    #[TestWith([false], 'installed schema')]
    #[TestWith([true], 'generated DDL')]
    public function test_that_native_schema_comparison_reports_no_changes_for_fresh_mysql_tables(bool $generated): void
    {
        $dsn = getenv('FIGHT_COMMON_MYSQL_DSN');
        self::assertIsString($dsn, 'FIGHT_COMMON_MYSQL_DSN is required for the complete server-database suite.');
        $connection = DriverManager::getConnection((new DsnParser(['mysql' => 'pdo_mysql']))->parse($dsn));
        $platform = $connection->getDatabasePlatform();
        $manager = $connection->createSchemaManager();
        $suffix = bin2hex(random_bytes(4));
        $builders = [
            new DbalEventStoreSchema(new DbalEventStoreTables('events_'.$suffix, 'position_'.$suffix)),
            new DbalPublicationCursorStoreSchema(new DbalTableName('cursor_'.$suffix)),
            new DbalProjectionCheckpointStoreSchema(new DbalTableName('checkpoint_'.$suffix)),
        ];

        $tables = [];
        try {
            foreach ($builders as $builder) {
                $nativeSchema = $builder->schema($platform);
                foreach ($nativeSchema->getTables() as $table) {
                    $tables[] = $table->getName();
                }

                if ($generated) {
                    foreach ($builder->schema()->toSql($platform) as $statement) {
                        $connection->executeStatement($statement);
                    }
                } else {
                    $builder->install($connection);
                }

                foreach ($nativeSchema->getTables() as $table) {
                    $actual = $manager->introspectTable($table->getName());
                    $difference = $manager->createComparator()->compareTables($actual, $table);
                    self::assertSame([], $platform->getAlterTableSQL($difference), $table->getName());
                }
            }
        } finally {
            foreach ($tables as $tableName) {
                $connection->executeStatement('DROP TABLE IF EXISTS '.$platform->quoteSingleIdentifier($tableName));
            }
        }
    }
}
