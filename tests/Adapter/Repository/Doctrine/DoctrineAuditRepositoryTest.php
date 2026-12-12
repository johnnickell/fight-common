<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Repository\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PDO\SQLite\Driver;
use Doctrine\DBAL\Result;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\DefaultQuoteStrategy;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\Mapping\QuoteStrategy;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Fight\Common\Adapter\Persistence\Doctrine\Type\AuditEntryIdDataType;
use Fight\Common\Adapter\Persistence\Doctrine\Type\MetaDataType;
use Fight\Common\Adapter\Repository\Doctrine\AuditPageSqlWalker;
use Fight\Common\Adapter\Repository\Doctrine\DoctrineAuditRepository;
use Fight\Common\Adapter\Repository\DoctrineRepository;
use Fight\Common\Domain\Observability\AuditEntry;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AuditPageSqlWalker::class)]
#[CoversClass(DoctrineAuditRepository::class)]
#[CoversClass(DoctrineRepository::class)]
class DoctrineAuditRepositoryTest extends UnitTestCase
{
    public function test_that_add_persists_entry(): void
    {
        $entry = AuditEntry::record('user:1', 'login');
        $entityManager = $this->mock(EntityManagerInterface::class);
        $entityManager->shouldReceive('persist')->once()->with($entry);

        (new DoctrineAuditRepository($entityManager))->add($entry);
    }

    public function test_that_get_by_actor_returns_the_page_and_total(): void
    {
        $entry = AuditEntry::record('user:1', 'login');
        $quoteStrategy = $this->mock(DefaultQuoteStrategy::class)->makePartial();
        $quoteStrategy->shouldReceive('getColumnAlias')->withArgs(
            static fn (string $columnName): bool => $columnName === 'id'
        )->andReturn('AUDIT_TOTAL');
        $repository = $this->repository(
            ['user:1', 50, 75],
            ['AUDIT_TOTAL' => (string) $entry->id(), 'audit_total_1' => '51'],
            $entry,
            auditTable: 'AUDIT_MATCHES',
            quoteStrategy: $quoteStrategy
        );

        $resultSet = $repository->getByActor('user:1', Pagination::strict(3, 25, ['timestamp' => 'desc', 'action' => 'asc']));

        self::assertSame(3, $resultSet->page());
        self::assertSame(25, $resultSet->perPage());
        self::assertSame(51, $resultSet->totalRecords());
        self::assertSame([$entry], $resultSet->records()->toArray());
    }

    public function test_that_get_by_action_returns_the_total_for_an_empty_offset_page(): void
    {
        $repository = $this->repository(['deploy', 100, 200], ['id_4' => null, 'audit_total' => '3']);

        $resultSet = $repository->getByAction('deploy', new Pagination(2));

        self::assertTrue($resultSet->isEmpty());
        self::assertSame(3, $resultSet->totalRecords());
    }

    public function test_that_get_between_binds_the_supplied_endpoints(): void
    {
        $from = new DateTimeImmutable('2026-01-01T00:00:00.000001Z');
        $to = new DateTimeImmutable('2026-12-31T23:59:59.999999Z');
        $repository = $this->repository([$from, $to, 0, 100], ['id_4' => null, 'audit_total' => '0']);

        $resultSet = $repository->getBetween($from, $to, new Pagination());

        self::assertTrue($resultSet->isEmpty());
        self::assertSame(0, $resultSet->totalRecords());
    }

    public function test_that_create_paginator_returns_a_doctrine_paginator(): void
    {
        $entityManager = $this->mock(EntityManagerInterface::class);
        $repository = new class($entityManager) extends DoctrineRepository {
            public function __construct(EntityManagerInterface $entityManager)
            {
                parent::__construct($entityManager, AuditEntry::class);
            }

            public function paginate(Query $query): Paginator
            {
                return $this->createPaginator($query);
            }
        };
        $query = $this->mock(Query::class);

        self::assertSame($query, $repository->paginate($query)->getQuery());
    }

    private function repository(
        array $parameters,
        array $row,
        ?AuditEntry $managed = null,
        ?string $auditTable = null,
        ?QuoteStrategy $quoteStrategy = null
    ): DoctrineAuditRepository {
        foreach (['audit_entry_id' => AuditEntryIdDataType::class, 'common_meta' => MetaDataType::class] as $name => $type) {
            if (!Type::hasType($name)) {
                Type::addType($name, $type);
            }
        }
        $result = $this->mock(Result::class);
        $result->shouldReceive('fetchAssociative')->twice()->andReturn($row, false);
        $result->shouldReceive('free')->once();
        $connection = $this->mock(Connection::class, [[], new Driver()])->makePartial();
        $connection->shouldReceive('executeQuery')->once()->withArgs(
            static fn (string $sql, array $bound): bool => $bound === $parameters
        )->andReturn($result);
        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new SimplifiedXmlDriver([
            dirname(__DIR__, 4).'/database/schema' => 'Fight\\Common\\Domain'
        ]));
        $configuration->enableNativeLazyObjects(true);
        if ($quoteStrategy !== null) {
            $configuration->setQuoteStrategy($quoteStrategy);
        }
        $manager = new EntityManager($connection, $configuration);
        if ($auditTable !== null) {
            $manager->getClassMetadata(AuditEntry::class)->setPrimaryTable(['name' => $auditTable]);
        }
        if ($managed !== null) {
            $manager->getUnitOfWork()->registerManaged($managed, ['id' => $managed->id()], []);
        }

        return new DoctrineAuditRepository($manager);
    }
}
