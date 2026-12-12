<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationFailureRecorder;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationFailureRecorderSchema;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationFailureTables;
use Fight\Test\Common\TestCase\EventSourcing\DbalPublicationFailureRecorderConformanceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Class MysqlDbalPublicationFailureRecorderTest
 *
 * MySQL publication-failure recorder conformance tests
 */
#[CoversNothing]
#[Group('server-database')]
final class MysqlDbalPublicationFailureRecorderTest extends DbalPublicationFailureRecorderConformanceTestCase
{
    #[TestWith([false], 'installed schema')]
    #[TestWith([true], 'generated DDL')]
    public function test_that_mysql_failure_names_are_exact_and_retries_keep_first_evidence(bool $generateDdl): void
    {
        $connection = $this->createConnection();
        $tables = new DbalPublicationFailureTables('exact_publication_failure', 'exact_publication_handler');
        $schema = new DbalPublicationFailureRecorderSchema($tables);
        $recorder = new DbalPublicationFailureRecorder($connection, $tables);

        try {
            if ($generateDdl) {
                $platform = $connection->getDatabasePlatform();
                foreach ($schema->schema($platform)->toSql($platform) as $statement) {
                    $connection->executeStatement($statement);
                }
            } else {
                $schema->install($connection);
            }

            $recorder->record($this->failure(publicationName: 'orders', aggregateIdentifier: 'lower-order'));
            $recorder->record($this->failure(publicationName: 'Orders', aggregateIdentifier: 'upper-order', firstHandlerPosition: 2));
            $recorder->record($this->failure(publicationName: 'orders ', aggregateIdentifier: 'spaced-order', firstHandlerPosition: 4));
            $recorder->record($this->failure(publicationName: 'orders', aggregateIdentifier: 'replacement-order', firstHandlerPosition: 6));

            self::assertSame(
                [['Orders', 'upper-order'], ['orders', 'lower-order'], ['orders ', 'spaced-order']],
                $connection->fetchAllNumeric('SELECT publication_name, aggregate_identifier FROM exact_publication_failure ORDER BY CAST(publication_name AS BINARY)'),
            );
            self::assertSame(
                [['Orders', 2], ['Orders', 3], ['orders', 0], ['orders', 1], ['orders ', 4], ['orders ', 5]],
                $connection->fetchAllNumeric('SELECT publication_name, handler_position FROM exact_publication_handler ORDER BY CAST(publication_name AS BINARY), handler_position'),
            );
        } finally {
            $connection->executeStatement('DROP TABLE IF EXISTS exact_publication_handler');
            $connection->executeStatement('DROP TABLE IF EXISTS exact_publication_failure');
            $connection->close();
        }
    }

    /**
     * Refuses to count another writer's uncommitted handler evidence
     */
    public function test_that_retry_requires_a_committed_handler_even_at_read_uncommitted(): void
    {
        $writer = $this->createConnection();
        $reader = $this->createConnection();
        $tables = new DbalPublicationFailureTables('retry_visibility_failure', 'retry_visibility_handler');
        $failure = $this->failure();
        $recorder = new DbalPublicationFailureRecorder($reader, $tables);

        try {
            new DbalPublicationFailureRecorderSchema($tables)->install($writer);
            $recorder->record($failure);
            $snapshot = $writer->fetchAssociative('SELECT * FROM retry_visibility_handler WHERE handler_position = 0');
            self::assertIsArray($snapshot);
            $writer->executeStatement('DELETE FROM retry_visibility_handler');

            $reader->executeStatement('SET SESSION TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');
            $reader->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
            $writer->beginTransaction();
            $writer->insert('retry_visibility_handler', $snapshot);
            self::assertSame(1, $reader->fetchOne('SELECT COUNT(*) FROM retry_visibility_handler'));

            try {
                $recorder->record($failure);
                self::fail('The uncommitted handler must not acknowledge the retry.');
            } catch (LockWaitTimeoutException) {
                $writer->commit();
            }

            $recorder->record($failure);
            self::assertSame(1, $writer->fetchOne('SELECT COUNT(*) FROM retry_visibility_handler'));
        } finally {
            $reader->close();
            if ($writer->isTransactionActive()) {
                $writer->rollBack();
            }
            $writer->executeStatement('DROP TABLE IF EXISTS retry_visibility_handler');
            $writer->executeStatement('DROP TABLE IF EXISTS retry_visibility_failure');
            $writer->close();
        }
    }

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
