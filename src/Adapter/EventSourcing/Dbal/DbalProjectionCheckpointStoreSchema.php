<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Schema;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTableName;

/**
 * Class DbalProjectionCheckpointStoreSchema
 *
 * Portable Doctrine DBAL schema for durable projection checkpoints
 */
final readonly class DbalProjectionCheckpointStoreSchema
{
    /**
     * Constructs DbalProjectionCheckpointStoreSchema
     */
    public function __construct(private DbalTableName $table = new DbalTableName('projection_checkpoints'))
    {
    }

    /**
     * Returns the projection-checkpoint schema definition
     */
    public function schema(?AbstractPlatform $platform = null): Schema
    {
        $schema = new Schema();
        $checkpointTable = $schema->createTable($this->table->schemaName());
        $checkpointTable->addColumn('projector_name', 'string', DbalEventIdentityColumn::options($platform));
        $checkpointTable->addColumn('global_position', 'bigint');
        $checkpointTable->setPrimaryKey(['projector_name']);

        return $schema;
    }

    /**
     * Creates the projection-checkpoint schema independently and idempotently
     */
    public function install(Connection $connection): void
    {
        $schemaManager = $connection->createSchemaManager();

        // PostgreSQL reports case-sensitive names with DBAL quoting markers.
        $existingTables = array_map(
            static fn(string $tableName): string => trim($tableName, '`"'),
            $schemaManager->listTableNames()
        );

        if (!in_array($this->table->name(), $existingTables, true)) {
            $schema = $this->schema($connection->getDatabasePlatform());
            $schemaManager->createTable($schema->getTable($this->table->name()));
        }
    }
}
