<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\EventSourcing\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;

/**
 * Class DbalPublicationFailureRecorderSchema
 *
 * Portable Doctrine DBAL schema for durable publication-failure evidence
 */
final readonly class DbalPublicationFailureRecorderSchema
{
    /**
     * Constructs DbalPublicationFailureRecorderSchema
     */
    public function __construct(private DbalPublicationFailureTables $tables = new DbalPublicationFailureTables())
    {
    }

    /**
     * Returns the publication-failure schema definition
     *
     * Pass the target platform for exact Oracle MySQL keys. Without it, the keys use plain VARCHAR.
     */
    public function schema(?AbstractPlatform $platform = null): Schema
    {
        $schema = new Schema();
        $failureTable = $schema->createTable($this->tables->failureTable()->schemaName());
        $this->addPublicationName($failureTable, $platform);
        $failureTable->addColumn('aggregate_name', 'string', ['length' => 255]);
        $failureTable->addColumn('aggregate_identifier', 'string', ['length' => 1024]);
        $failureTable->addColumn('event_name', 'string', ['length' => 255]);
        $failureTable->addColumn('schema_version', 'integer');
        $failureTable->addColumn('stream_version', 'bigint');
        $failureTable->addColumn('global_position', 'bigint');
        $failureTable->addColumn('message_id', 'string', ['length' => 36]);
        $failureTable->addColumn('dispatch_started_at', 'string', ['length' => 32]);
        $failureTable->setPrimaryKey(['publication_name', 'global_position']);

        $handlerFailureTable = $schema->createTable($this->tables->handlerFailureTable()->schemaName());
        $this->addPublicationName($handlerFailureTable, $platform);
        $handlerFailureTable->addColumn('global_position', 'bigint');
        $handlerFailureTable->addColumn('handler_position', 'integer');
        $handlerFailureTable->addColumn('callable_description', 'text');
        $handlerFailureTable->addColumn('exception_class', 'string', ['length' => 1024]);
        $handlerFailureTable->addColumn('exception_code', 'bigint');
        $handlerFailureTable->addColumn('diagnostic_message', 'text');
        $handlerFailureTable->setPrimaryKey([
            'publication_name',
            'global_position',
            'handler_position'
        ]);
        $handlerFailureTable->addForeignKeyConstraint(
            $this->tables->failureTable()->schemaName(),
            ['publication_name', 'global_position'],
            ['publication_name', 'global_position'],
            ['onDelete' => 'CASCADE']
        );

        return $schema;
    }

    /**
     * Creates the publication-failure schema independently and idempotently
     */
    public function install(Connection $connection): void
    {
        $platform = DbalEventIdentityColumn::installationPlatform($connection);
        $schemaManager = $connection->createSchemaManager();
        $schema = $this->schema($platform);

        // PostgreSQL reports case-sensitive names with DBAL quoting markers.
        $existingTables = array_map(
            static fn(string $tableName): string => trim($tableName, '`"'),
            $schemaManager->listTableNames()
        );

        foreach ([$this->tables->failureTable(), $this->tables->handlerFailureTable()] as $table) {
            if (!in_array($table->name(), $existingTables, true)) {
                $schemaManager->createTable($schema->getTable($table->name()));
            }
        }
    }

    /**
     * Adds the publication key without requiring a custom type for the portable schema
     */
    private function addPublicationName(Table $table, ?AbstractPlatform $platform): void
    {
        if ($platform === null) {
            $table->addColumn('publication_name', 'string', ['length' => 255]);

            return;
        }

        DbalEventIdentityColumn::addTo($table, 'publication_name', $platform);
    }
}
