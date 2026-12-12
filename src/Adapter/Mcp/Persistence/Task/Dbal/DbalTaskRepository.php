<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Mcp\Persistence\Task\Dbal;

use Doctrine\DBAL\Connection;
use Fight\Common\Adapter\Persistence\Doctrine\DbalTableName;
use Fight\Common\Application\Mcp\Task\Exception\TaskStorageFailed;
use Fight\Common\Application\Mcp\Task\Service\CommittedTaskReader;
use Fight\Common\Domain\Mcp\Task\Task;
use Fight\Common\Domain\Mcp\Task\TaskDefinition;
use Fight\Common\Domain\Mcp\Task\TaskId;
use Fight\Common\Domain\Mcp\Task\TaskRepository;
use Fight\Common\Domain\Mcp\Task\TaskSelection;
use RuntimeException;
use Throwable;

/**
 * Class DbalTaskRepository
 *
 * Persists complete aggregates and supplies the narrow committed-read capability without owning transactions
 */
final readonly class DbalTaskRepository implements TaskRepository, CommittedTaskReader
{
    private Connection $connection;
    private DbalTableName $taskTable;

    /**
     * Constructs DbalTaskRepository
     */
    public function __construct(private DbalTaskTransaction $transactionalUnitOfWork)
    {
        $this->connection = $transactionalUnitOfWork->connection();
        $this->taskTable = $transactionalUnitOfWork->tables()->taskTable();
    }

    /**
     * @inheritDoc
     */
    public function getById(string $scope, TaskId $id): ?Task
    {
        $this->transactionalUnitOfWork->requireOwnedTransaction();

        return $this->load($scope, $id);
    }

    /**
     * @inheritDoc
     */
    public function save(Task $task): void
    {
        $this->transactionalUnitOfWork->requireOwnedTransaction();
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');
        try {
            $payload = json_encode($task->toArray(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        } finally {
            ini_set('serialize_precision', $precision);
        }

        if (strlen($payload) > Task::MAX_STORED_BYTES) {
            throw new RuntimeException('Task exceeds the stored representation bound.');
        }

        $key = ['scope' => $task->definition()->scope(), 'task_id' => $task->definition()->id()->toString()];
        // The namespace lock makes replacement atomic across every supported backend without an upsert dialect.
        $tableName = $this->taskTable->quoted($this->connection->getDatabasePlatform());
        $this->connection->delete($tableName, $key);
        $this->connection->insert($tableName, [...$key, 'payload' => $payload]);
    }

    /**
     * @inheritDoc
     */
    public function remove(TaskSelection $selection): ?TaskSelection
    {
        $this->transactionalUnitOfWork->requireOwnedTransaction();
        $removed = [];
        foreach ($selection->ids() as $id) {
            $key = ['scope' => $selection->scope(), 'task_id' => $id->toString()];
            if (
                $this->connection->delete(
                    $this->taskTable->quoted($this->connection->getDatabasePlatform()),
                    $key
                ) === 1
            ) {
                $removed[] = $id;
            }
        }

        return $removed === [] ? null : TaskSelection::fromIds($selection->scope(), $removed);
    }

    /**
     * @inheritDoc
     */
    public function read(string $scope, TaskId $id): ?Task
    {
        $this->transactionalUnitOfWork->requireCommittedRead();

        return $this->load($scope, $id, checkSchemaVersion: true);
    }

    /**
     * Returns one bounded coherent snapshot or an explicit storage failure
     */
    private function load(string $scope, TaskId $id, bool $checkSchemaVersion = false): ?Task
    {
        TaskDefinition::reference($scope);
        try {
            if ($checkSchemaVersion) {
                $stateTable = $this->transactionalUnitOfWork->tables()->stateTable()
                    ->quoted($this->connection->getDatabasePlatform());
                $version = $this->connection->fetchOne('SELECT version FROM '.$stateTable.' WHERE singleton = 1');
                if (!in_array($version, [1, '1'], true)) {
                    throw new RuntimeException('Unsupported Task schema.');
                }
            }

            $payload = $this->connection->fetchOne(
                sprintf(
                    'SELECT SUBSTRING(payload, 1, 40961) FROM %s WHERE scope = ? AND task_id = ?',
                    $this->taskTable->quoted($this->connection->getDatabasePlatform())
                ),
                [$scope, $id->toString()]
            );
            if ($payload === false) {
                return null;
            }

            if (!is_string($payload) || strlen($payload) > Task::MAX_STORED_BYTES) {
                throw new RuntimeException('Invalid stored Task size.');
            }

            $data = json_decode($payload, false, 96, JSON_THROW_ON_ERROR);
            // Object-mode decoding preserves empty objects and numeric object property names in protected payloads.
            if (
                !is_object($data) || !isset($data->definition, $data->state)
                || !is_object($data->definition) || !is_object($data->state)
            ) {
                throw new RuntimeException('Invalid stored Task.');
            }

            $data = get_object_vars($data);
            $data['definition'] = get_object_vars($data['definition']);
            $data['state'] = get_object_vars($data['state']);
            $task = Task::fromArray($data);
            if ($task->definition()->scope() !== $scope || !$task->definition()->id()->equals($id)) {
                throw new RuntimeException('Inconsistent stored Task identity.');
            }

            return $task;
        } catch (Throwable $throwable) {
            throw new TaskStorageFailed(false, $throwable);
        }
    }
}
