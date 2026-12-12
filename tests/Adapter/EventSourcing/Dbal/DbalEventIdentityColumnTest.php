<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Exception\UnknownColumnType;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\TypeRegistry;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventIdentityColumn;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventIdentityType;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventStoreSchema;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalProjectionCheckpointStoreSchema;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalPublicationCursorStoreSchema;
use Fight\Test\Common\TestCase\UnitTestCase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(DbalEventIdentityColumn::class)]
#[CoversClass(DbalEventIdentityType::class)]
#[CoversClass(DbalEventStoreSchema::class)]
#[CoversClass(DbalProjectionCheckpointStoreSchema::class)]
#[CoversClass(DbalPublicationCursorStoreSchema::class)]
final class DbalEventIdentityColumnTest extends UnitTestCase
{
    public function test_that_generated_mysql_ddl_can_share_the_registry_with_a_consumer_type(): void
    {
        $registry = Type::getTypeRegistry();
        $consumerType = new StringType();
        $registry->register('task268_consumer_type', $consumerType);
        $schema = (new DbalEventStoreSchema())->schema();
        $schema->createTable('consumer_table')->addColumn('consumer_value', 'task268_consumer_type', ['length' => 31]);

        $sql = implode(';', $schema->toSql(new MySQL84Platform()));

        self::assertSame(2, substr_count($sql, 'VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin'));
        self::assertStringContainsString('consumer_value VARCHAR(31)', $sql);
        self::assertSame($consumerType, $registry->get('task268_consumer_type'));
    }

    public function test_that_other_platforms_generate_the_same_native_text_ddl(): void
    {
        $builder = new DbalEventStoreSchema();
        $portableSchema = $builder->schema();

        foreach ([new PostgreSQLPlatform(), new SQLitePlatform(), new MariaDBPlatform()] as $platform) {
            self::assertSame($builder->schema($platform)->toSql($platform), $portableSchema->toSql($platform));
        }
    }

    /**
     * @param class-string<MySQLPlatform> $platformClass
     */
    #[TestWith([false, MySQLPlatform::class], 'no-argument schema on MySQL 5.7')]
    #[TestWith([false, MySQL80Platform::class], 'no-argument schema on MySQL 8.0')]
    #[TestWith([true, MySQL80Platform::class], 'explicit platform schema on MySQL 8.0')]
    public function test_that_older_oracle_mysql_platforms_are_rejected_before_ddl(
        bool $explicitPlatform,
        string $platformClass
    ): void {
        $platform = new $platformClass();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('These event-sourcing DBAL schemas require Oracle MySQL 8.4 or later.');

        (new DbalEventStoreSchema())->schema($explicitPlatform ? $platform : null)->toSql($platform);
    }

    /**
     * @param class-string<DbalEventStoreSchema|DbalProjectionCheckpointStoreSchema|DbalPublicationCursorStoreSchema> $builder
     */
    #[TestWith([DbalEventStoreSchema::class])]
    #[TestWith([DbalProjectionCheckpointStoreSchema::class])]
    #[TestWith([DbalPublicationCursorStoreSchema::class])]
    public function test_that_install_rejects_an_older_server_even_if_configured_as_mysql84(string $builder): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->once()->andReturn(new MySQL84Platform());
        $connection->shouldReceive('getServerVersion')->once()->andReturn('8.0.44');
        $connection->shouldNotReceive('createSchemaManager');
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('These event-sourcing DBAL schemas require Oracle MySQL 8.4 or later.');

        (new $builder())->install($connection);
    }

    public function test_that_installation_platform_accepts_the_mysql84_floor_with_a_vendor_suffix(): void
    {
        $platform = new MySQL84Platform();
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->once()->andReturn($platform);
        $connection->shouldReceive('getServerVersion')->once()->andReturn('8.4.0-commercial');

        self::assertSame($platform, DbalEventIdentityColumn::installationPlatform($connection));
    }

    #[RequiresMethod(Configuration::class, 'setTypeProvider')]
    public function test_that_an_isolated_registry_supports_both_documented_ddl_paths(): void
    {
        $builder = new DbalPublicationCursorStoreSchema();
        $platform = new MySQL84Platform();
        $registry = new TypeRegistry();
        $platform->setTypeProvider($registry);

        $nativeSql = $builder->schema($platform)->toSql($platform);
        $registry->register(DbalEventIdentityType::NAME, new DbalEventIdentityType());
        $registeredSql = $builder->schema()->toSql($platform);

        self::assertStringContainsString('utf8mb4_0900_bin', implode(';', $nativeSql));
        self::assertStringContainsString('utf8mb4_0900_bin', implode(';', $registeredSql));
    }

    #[RequiresMethod(Configuration::class, 'setTypeProvider')]
    public function test_that_an_unregistered_isolated_registry_does_not_silently_generate_inexact_ddl(): void
    {
        $platform = new MySQL84Platform();
        $platform->setTypeProvider(new TypeRegistry());
        $this->expectException(UnknownColumnType::class);
        $this->expectExceptionMessage(DbalEventIdentityType::NAME);

        (new DbalPublicationCursorStoreSchema())->schema()->toSql($platform);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_that_a_shared_type_name_conflict_fails_without_overwriting_the_consumer_type(): void
    {
        $registry = Type::getTypeRegistry();
        $consumerType = new StringType();
        $registry->register(DbalEventIdentityType::NAME, $consumerType);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is reserved for Fight Common event identities');

        try {
            (new DbalPublicationCursorStoreSchema())->schema();
        } finally {
            self::assertSame($consumerType, $registry->get(DbalEventIdentityType::NAME));
        }
    }
}
