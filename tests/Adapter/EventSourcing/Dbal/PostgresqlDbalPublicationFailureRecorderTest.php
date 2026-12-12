<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationFailureRecorder;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationFailureRecorderSchema;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationFailureTables;
use Fight\Test\Common\TestCase\EventSourcing\DbalPublicationFailureRecorderConformanceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Class PostgresqlDbalPublicationFailureRecorderTest
 *
 * PostgreSQL publication-failure recorder conformance tests
 */
#[CoversNothing]
#[Group('server-database')]
final class PostgresqlDbalPublicationFailureRecorderTest extends DbalPublicationFailureRecorderConformanceTestCase
{
    /**
     * Requires only key-column reads on both selected tables to acknowledge a retry
     */
    public function test_that_retry_requires_only_read_access_to_both_selected_keys(): void
    {
        $connection = $this->createConnection();
        $tables = new DbalPublicationFailureTables('retry_permissions_failure', 'retry_permissions_handler');
        $role = 'retry_permissions_recorder';
        $recorder = new DbalPublicationFailureRecorder($connection, $tables);
        $failure = $this->failure();
        $connection->executeStatement("CREATE ROLE $role NOLOGIN");

        try {
            new DbalPublicationFailureRecorderSchema($tables)->install($connection);
            $connection->executeStatement(
                "GRANT INSERT ON retry_permissions_failure, retry_permissions_handler TO $role",
            );
            $connection->executeStatement("SET ROLE $role");
            $recorder->record($failure);

            foreach (['retry_permissions_failure', 'retry_permissions_handler'] as $table) {
                try {
                    $recorder->record($failure);
                    self::fail('The retry must not be acknowledged without read access to both keys.');
                } catch (DriverException $permissionFailure) {
                    self::assertSame('42501', $permissionFailure->getSQLState());
                }

                $connection->executeStatement('RESET ROLE');
                $connection->executeStatement("GRANT SELECT (publication_name, global_position) ON $table TO $role");
                $connection->executeStatement("SET ROLE $role");
            }

            $recorder->record($failure);
            $connection->executeStatement('RESET ROLE');
            self::assertSame(1, $connection->fetchOne('SELECT COUNT(*) FROM retry_permissions_failure'));
            self::assertSame(2, $connection->fetchOne('SELECT COUNT(*) FROM retry_permissions_handler'));
        } finally {
            $connection->executeStatement('RESET ROLE');
            $connection->executeStatement('DROP TABLE IF EXISTS retry_permissions_handler, retry_permissions_failure');
            $connection->executeStatement("DROP ROLE $role");
            $connection->close();
        }
    }

    /**
     * Requires the complete-suite PostgreSQL connection
     */
    protected function setUp(): void
    {
        parent::setUp();

        self::assertIsString(
            getenv('FIGHT_COMMON_POSTGRESQL_DSN'),
            'FIGHT_COMMON_POSTGRESQL_DSN is required for the complete server-database suite.',
        );
    }

    /**
     * Creates a PostgreSQL connection for the adapter under test
     */
    protected function createConnection(): Connection
    {
        $dsn = getenv('FIGHT_COMMON_POSTGRESQL_DSN');
        self::assertIsString($dsn);
        $params = (new DsnParser(['postgresql' => 'pdo_pgsql']))->parse($dsn);

        return DriverManager::getConnection($params);
    }
}
