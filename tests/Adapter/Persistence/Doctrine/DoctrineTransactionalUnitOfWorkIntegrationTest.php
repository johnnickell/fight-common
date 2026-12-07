<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Persistence\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Fight\Common\Adapter\Persistence\Doctrine\DoctrineTransactionalUnitOfWork;
use Fight\Common\Domain\Auth\Nonce;
use Fight\Test\Common\TestCase\UnitTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

#[CoversNothing]
final class DoctrineTransactionalUnitOfWorkIntegrationTest extends UnitTestCase
{
    private string $databasePath;
    private Connection $reader;
    private Connection $writer;

    public function test_that_a_lazy_connection_with_auto_commit_disabled_is_rejected_without_connecting(): void
    {
        $entityManager = $this->writerEntityManager(autoCommit: false);
        self::assertFalse($this->writer->isConnected());
        self::assertFalse($this->writer->isAutoCommit());
        self::assertFalse($this->writer->isTransactionActive());
        $unitOfWork = new DoctrineTransactionalUnitOfWork($entityManager);
        $callbackCalls = 0;
        $rejection = null;

        try {
            $unitOfWork->commitTransactional(static function (EntityManager $entityManager) use (&$callbackCalls): void {
                $callbackCalls++;
                $entityManager->persist(new Nonce('not-admitted', new DateTimeImmutable('+1 day')));
            });
        } catch (LogicException $exception) {
            $rejection = $exception;
        }

        self::assertSame(0, $callbackCalls, 'The callback must not run when auto-commit is disabled.');
        self::assertInstanceOf(LogicException::class, $rejection);
        self::assertFalse($this->writer->isConnected());
        self::assertFalse($this->writer->isAutoCommit());
        self::assertFalse($this->writer->isTransactionActive());
        self::assertFalse($unitOfWork->isClosed());
        self::assertSame([], $this->reader->fetchFirstColumn('SELECT nonce FROM nonces'));
    }

    #[DataProvider('autoCommitModes')]
    public function test_that_rejection_leaves_an_active_caller_transaction_untouched(bool $autoCommit): void
    {
        $entityManager = $this->writerEntityManager($autoCommit);
        if ($autoCommit) {
            $this->writer->beginTransaction();
        }
        $entityManager->persist(new Nonce('caller-owned', new DateTimeImmutable('+1 day')));
        $entityManager->flush();
        self::assertTrue($this->writer->isTransactionActive());
        $unitOfWork = new DoctrineTransactionalUnitOfWork($entityManager);

        try {
            $unitOfWork->commitTransactional(static function (): never {
                self::fail('The callback must not run in a caller-owned transaction.');
            });
            self::fail('Expected rejection of the caller-owned transaction.');
        } catch (LogicException $exception) {
            self::assertSame('Nested transactional execution is not supported.', $exception->getMessage());
        }

        self::assertTrue($this->writer->isTransactionActive());
        self::assertSame($autoCommit, $this->writer->isAutoCommit());
        self::assertSame(['caller-owned'], $this->writer->fetchFirstColumn('SELECT nonce FROM nonces'));
        self::assertSame([], $this->reader->fetchFirstColumn('SELECT nonce FROM nonces'));
        $this->writer->commit();
        self::assertSame(['caller-owned'], $this->reader->fetchFirstColumn('SELECT nonce FROM nonces'));
    }

    /** @return iterable<string, array{bool}> */
    public static function autoCommitModes(): iterable
    {
        yield 'auto-commit enabled' => [true];
        yield 'auto-commit disabled' => [false];
    }

    public function test_that_a_lazy_connection_commits_flushed_work_before_returning(): void
    {
        $entityManager = $this->writerEntityManager();
        self::assertFalse($this->writer->isConnected());
        $unitOfWork = new DoctrineTransactionalUnitOfWork($entityManager);
        $nonce = new Nonce('committed', new DateTimeImmutable('+1 day'));

        $result = $unitOfWork->commitTransactional(static function (EntityManager $entityManager) use ($nonce): Nonce {
            $entityManager->persist($nonce);

            return $nonce;
        });

        self::assertSame($nonce, $result);
        self::assertFalse($this->writer->isTransactionActive());
        self::assertSame(['committed'], $this->reader->fetchFirstColumn('SELECT nonce FROM nonces'));
    }

    public function test_that_a_callback_failure_rolls_back_already_flushed_work(): void
    {
        $entityManager = $this->writerEntityManager();
        $unitOfWork = new DoctrineTransactionalUnitOfWork($entityManager);
        $failure = new RuntimeException('Callback failed after flush.');

        try {
            $unitOfWork->commitTransactional(function (EntityManager $entityManager) use ($failure): never {
                $entityManager->persist(new Nonce('rolled-back', new DateTimeImmutable('+1 day')));
                $entityManager->flush();
                self::assertSame(['rolled-back'], $this->writer->fetchFirstColumn('SELECT nonce FROM nonces'));

                throw $failure;
            });
            self::fail('Expected the callback failure.');
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }

        self::assertFalse($this->writer->isTransactionActive());
        self::assertTrue($unitOfWork->isClosed());
        self::assertSame([], $this->reader->fetchFirstColumn('SELECT nonce FROM nonces'));
        self::assertSame([], $this->writer->fetchFirstColumn('SELECT nonce FROM nonces'));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $databasePath = tempnam(sys_get_temp_dir(), 'fight-orm-uow-');
        self::assertIsString($databasePath);
        $this->databasePath = $databasePath;
        $this->reader = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $databasePath]);
        $schemaManager = new EntityManager($this->reader, $this->ormConfiguration());
        (new SchemaTool($schemaManager))->createSchema([$schemaManager->getClassMetadata(Nonce::class)]);
    }

    protected function tearDown(): void
    {
        if (isset($this->writer)) {
            $this->writer->close();
        }
        if (isset($this->reader)) {
            $this->reader->close();
        }
        if (isset($this->databasePath)) {
            unlink($this->databasePath);
        }
        parent::tearDown();
    }

    private function writerEntityManager(bool $autoCommit = true): EntityManager
    {
        $configuration = new DbalConfiguration();
        $configuration->setAutoCommit($autoCommit);
        $this->writer = DriverManager::getConnection(
            ['driver' => 'pdo_sqlite', 'path' => $this->databasePath],
            $configuration
        );

        return new EntityManager($this->writer, $this->ormConfiguration());
    }

    private function ormConfiguration(): Configuration
    {
        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new SimplifiedXmlDriver([
            dirname(__DIR__, 4).'/database/schema' => 'Fight\\Common\\Domain',
        ]));
        $configuration->enableNativeLazyObjects(true);

        return $configuration;
    }
}
