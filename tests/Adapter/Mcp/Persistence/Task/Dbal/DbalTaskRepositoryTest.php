<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Mcp\Persistence\Task\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\TransactionIsolationLevel;
use Fight\Common\Adapter\Mcp\Persistence\Task\Dbal\DbalTaskRepository;
use Fight\Common\Adapter\Mcp\Persistence\Task\Dbal\DbalTaskSchema;
use Fight\Common\Adapter\Mcp\Persistence\Task\Dbal\DbalTaskTransaction;
use Fight\Common\Application\Mcp\Task\CommandHandler\CreateTaskHandler;
use Fight\Common\Application\Mcp\Task\CommandHandler\RecordTaskStateHandler;
use Fight\Common\Application\Mcp\Task\Exception\CommittedTaskDispatchFailed;
use Fight\Common\Application\Mcp\Task\Exception\TaskConflict;
use Fight\Common\Application\Mcp\Task\Exception\TaskRejected;
use Fight\Common\Application\Mcp\Task\Exception\TaskStorageFailed;
use Fight\Common\Application\Mcp\Task\QueryHandler\GetTaskHandler;
use Fight\Common\Application\Mcp\Task\Service\TaskInputForms;
use Fight\Common\Application\Mcp\Tool\Interaction\McpInputRequest;
use Fight\Common\Application\Mcp\Tool\Interaction\McpInputRequired;
use Fight\Common\Domain\Mcp\Task\Command\CreateTask;
use Fight\Common\Domain\Mcp\Task\Command\RecordTaskState;
use Fight\Common\Domain\Mcp\Task\Command\RequestTaskInput;
use Fight\Common\Domain\Mcp\Task\Event\TaskChanged;
use Fight\Common\Domain\Mcp\Task\Query\GetTask;
use Fight\Common\Domain\Mcp\Task\Task;
use Fight\Common\Domain\Mcp\Task\TaskDefinition;
use Fight\Common\Domain\Mcp\Task\TaskInputs;
use Fight\Common\Domain\Mcp\Task\TaskState;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Utility\ClassName;
use Fight\Common\Domain\Value\Basic\StrictJson;
use Fight\Test\Common\TestCase\Mcp\Task\TaskFixture;
use Fight\Test\Common\TestCase\UnitTestCase;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

#[CoversClass(DbalTaskRepository::class)]
#[CoversClass(DbalTaskTransaction::class)]
#[CoversClass(DbalTaskSchema::class)]
#[CoversClass(CreateTaskHandler::class)]
#[CoversClass(RecordTaskStateHandler::class)]
#[CoversClass(GetTaskHandler::class)]
#[CoversClass(TaskRejected::class)]
#[CoversClass(TaskConflict::class)]
#[CoversClass(TaskStorageFailed::class)]
#[CoversClass(CommittedTaskDispatchFailed::class)]
final class DbalTaskRepositoryTest extends UnitTestCase
{
    public function test_that_equal_reconstructed_ids_select_only_the_exact_trusted_scope_and_keep_stored_bytes(): void
    {
        $connection = $this->database();
        $fixture = new TaskFixture($connection);
        $fixture->create();
        $otherDefinition = TaskDefinition::create(
            TaskFixture::id(),
            'other-scope',
            'other-producer',
            TaskFixture::definition()->operation()
        );
        $other = Task::create($otherDefinition, TaskState::create('working', 'Other scope'), null, null, $fixture->now);
        $fixture->transactionalUnitOfWork->commitTransactional(fn () => $fixture->taskRepository->save($other));
        $first = $fixture->committedTaskReader->read('scope', TaskFixture::id());
        $second = $fixture->committedTaskReader->read('other-scope', TaskFixture::id());
        self::assertTrue($first->definition()->id()->equals($second->definition()->id()));
        self::assertFalse($first->definition()->equals($second->definition()));
        self::assertSame('producer', $first->definition()->producer());
        self::assertSame('other-producer', $second->definition()->producer());
        self::assertNull($fixture->committedTaskReader->read('missing-scope', TaskFixture::id()));
        foreach ($connection->fetchAllAssociative('SELECT scope, task_id, payload FROM fight_tasks') as $row) {
            self::assertSame('0123456789abcdef0123456789abcdef', $row['task_id']);
            $stored = json_decode($row['payload'], false, 96, JSON_THROW_ON_ERROR);
            self::assertSame('0123456789abcdef0123456789abcdef', $stored->definition->id);
            self::assertSame($row['scope'], $stored->definition->scope);
            self::assertIsObject($stored->definition->operation);
            self::assertIsObject($stored->state);
        }
    }

    public function test_that_storage_round_trips_exact_numbers_across_worker_precision_settings(): void
    {
        $fixture = new TaskFixture($this->database());
        $numbers = StrictJson::fromObject(['fraction' => 1.2341, 'wholeFloat' => 2.0, 'integer' => 2]);
        $definition = TaskFixture::definition(operation: StrictJson::fromObject(['arguments' => $numbers]));
        $task = Task::create($definition, TaskState::create('working'), null, null, $fixture->now);
        $forms = McpInputRequired::fromRequests(['form' => TaskFixture::form()]);
        $task = $task->requestInput(TaskInputForms::batch($forms, 'caller', $fixture->now + 100), 1, $fixture->now);
        $task = $task->answerInput(StrictJson::fromObject([
            TaskFixture::KEY_1 => (object) ['action' => 'accept', 'content' => $numbers]
        ]), 'caller', $fixture->now);
        $state = TaskState::create('completed', result: $numbers);
        $task = $task->transition('producer', 3, $state, null, $fixture->now);

        $precision = ini_get('serialize_precision');
        try {
            ini_set('serialize_precision', '3');
            $fixture->transactionalUnitOfWork->commitTransactional(fn () => $fixture->taskRepository->save($task));
            self::assertSame('3', ini_get('serialize_precision'));
            ini_set('serialize_precision', '17');
            $stored = $fixture->committedTaskReader->read('scope', TaskFixture::id());
            self::assertSame('17', ini_get('serialize_precision'));
        } finally {
            ini_set('serialize_precision', $precision);
        }

        $storedAnswer = $stored->toArray()['inputs']->get('groups')->get(TaskFixture::KEY_1)
            ->get('answers')->get(TaskFixture::KEY_1)->get('content');
        $expected = ['fraction' => 1.2341, 'wholeFloat' => 2.0, 'integer' => 2];
        self::assertSame($expected, $stored->definition()->operation()->get('arguments')->properties());
        self::assertSame($expected, $stored->state()->data()->get('result')->properties());
        self::assertSame($expected, $storedAnswer->properties());
    }

    #[DataProvider('retainedInputSizes')]
    public function test_that_retained_input_capacity_is_independent_of_worker_precision(int $extraBytes): void
    {
        $connection = $this->database();
        $writer = new TaskFixture($connection);
        $reader = new TaskFixture($connection);
        $writer->create();
        $form = McpInputRequest::form('Provide input', [
            'type' => 'object',
            'properties' => (object) [
                'answer' => (object) ['type' => 'string'],
                'fraction' => (object) ['type' => 'number', 'minimum' => 0.1],
                'wholeFloat' => (object) ['type' => 'number'],
                'integer' => (object) ['type' => 'integer']
            ]
        ]);
        $batch = TaskInputForms::batch(McpInputRequired::fromRequests(['form' => $form]), 'caller', $writer->now + 100);
        $writer->commandBus->execute(new RequestTaskInput('scope', TaskFixture::id(), 'producer', 1, $batch));
        $before = $writer->committedTaskReader->read('scope', TaskFixture::id());
        $changeFacts = 0;
        $writer->eventDispatcher->addHandler(ClassName::underscore(TaskChanged::class), static function () use (&$changeFacts): void {
            ++$changeFacts;
        });
        $responses = static fn (string $answer): array => [
            TaskFixture::KEY_1 => (object) [
                'action' => 'accept',
                'content' => (object) ['answer' => $answer, 'fraction' => 1.2341, 'wholeFloat' => 2.0, 'integer' => 2]
            ]
        ];

        $precision = ini_get('serialize_precision');
        try {
            ini_set('serialize_precision', '-1');
            $emptyAnswer = $before->answerInput(StrictJson::fromObject($responses('')), 'caller', $writer->now);
            $padding = TaskInputs::MAX_BYTES - strlen($emptyAnswer->inputs()->data()->toString());
            $answer = str_repeat('x', $padding + $extraBytes);
            if ($extraBytes !== 0) {
                foreach (['3', '17'] as $setting) {
                    ini_set('serialize_precision', $setting);
                    try {
                        $writer->supply($responses($answer));
                        self::fail('One byte over the retained limit must be rejected.');
                    } catch (TaskConflict) {
                        self::assertSame($setting, ini_get('serialize_precision'));
                        self::assertSame(2, $reader->committedTaskReader->read('scope', TaskFixture::id())->version());
                        self::assertSame(0, $changeFacts);
                    }
                }

                return;
            }

            ini_set('serialize_precision', '3');
            $writer->supply($responses($answer));
            self::assertSame('3', ini_get('serialize_precision'));
            ini_set('serialize_precision', '17');
            $stored = $reader->committedTaskReader->read('scope', TaskFixture::id());
            self::assertSame('17', ini_get('serialize_precision'));
            self::assertSame(3, $stored->version());
            self::assertSame(1, $changeFacts);

            $storedContent = $stored->inputs()->data()->get('groups')->get(TaskFixture::KEY_1)
                ->get('answers')->get(TaskFixture::KEY_1)->get('content');
            self::assertSame(['answer' => $answer, 'fraction' => 1.2341, 'wholeFloat' => 2.0, 'integer' => 2], $storedContent->properties());
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }

    public static function retainedInputSizes(): iterable
    {
        yield 'at the retained limit' => [0];
        yield 'one byte above the retained limit' => [1];
    }

    public function test_that_producer_state_cannot_replace_numeric_constraints_that_round_alike(): void
    {
        $fixture = new TaskFixture($this->database());
        $fixture->create();
        $batch = static fn (float $minimum) => TaskInputForms::batch(McpInputRequired::fromRequests([
            'form' => McpInputRequest::form('Provide input', [
                'type' => 'object',
                'properties' => (object) ['answer' => (object) ['type' => 'number', 'minimum' => $minimum]]
            ])
        ]), 'caller', $fixture->now + 100);
        $fixture->commandBus->execute(new RequestTaskInput('scope', TaskFixture::id(), 'producer', 1, $batch(1.2341)));
        $retained = $fixture->get()->get('state')->get('input');
        $changed = $retained->with(TaskFixture::KEY_1, $batch(1.2342)->data()->get('requests')->get('form')->get('public'));
        $changeFacts = 0;
        $fixture->eventDispatcher->addHandler(ClassName::underscore(TaskChanged::class), static function () use (&$changeFacts): void {
            ++$changeFacts;
        });
        $record = static fn (StrictJson $requests) => $fixture->commandBus->execute(new RecordTaskState(
            'scope', TaskFixture::id(), 'producer', 2, TaskState::create('input_required', 'Still waiting', $requests)
        ));

        $precision = ini_get('serialize_precision');
        try {
            ini_set('serialize_precision', '3');
            try {
                $record($changed);
                self::fail('Changed numeric constraints must be rejected even when rounded encodings match.');
            } catch (TaskConflict) {
                self::assertSame('3', ini_get('serialize_precision'));
                self::assertSame(2, $fixture->get()->get('version'));
                self::assertSame(0, $changeFacts);
            }

            $record($retained);
            self::assertSame('3', ini_get('serialize_precision'));
            self::assertSame(3, $fixture->get()->get('version'));
            self::assertSame(1, $changeFacts);
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }

    public function test_that_routed_lifecycle_commits_coherent_state_and_rechecks_current_independent_permissions(): void
    {
        $connection = $this->database(); $fixture = new TaskFixture($connection); $facts = [];
        $fixture->eventDispatcher->addHandler(ClassName::underscore(TaskChanged::class), static function (EventMessage $message) use (&$facts, $connection): void {
            self::assertFalse($connection->isTransactionActive()); $facts[] = $message->payload()->toArray();
        });
        $fixture->create(1000, 25); $fixture->create(1000, 25);
        self::assertSame(2, $fixture->admissions); self::assertCount(1, $facts);
        $initial = $fixture->get(); self::assertSame('working', $initial->get('state')->get('status'));
        self::assertSame(25, $initial->get('poll_interval'));
        self::assertNull($fixture->get(str_repeat('f', 32))); self::assertNull($fixture->get(scope: 'other'));
        $fixture->createAllowed = false; $fixture->updateAllowed = false;
        foreach ([fn () => $fixture->create(1000, 25), fn () => $fixture->record(TaskFixture::completed())] as $operation) {
            try { $operation(); self::fail('Permission required independently.'); } catch (TaskRejected $failure) { self::assertSame('Task operation rejected.', $failure->getMessage()); }
        }
        self::assertSame($initial->toString(), $fixture->get()->toString());
        $fixture->readAllowed = false; self::assertNull($fixture->get());
        $fixture->readAllowed = true; $fixture->discloseAllowed = false; self::assertNull($fixture->get());
        $fixture->discloseAllowed = true; $fixture->updateAllowed = true; $fixture->createAllowed = true;
        $fixture->now += 2; $fixture->record(TaskFixture::input());
        self::assertSame('input_required', $fixture->get()->get('state')->get('status'));
        $fixture->record(TaskFixture::completed(true), 2);
        self::assertSame('completed', $fixture->get()->get('state')->get('status'));
        self::assertTrue($fixture->get()->get('state')->get('result')->get('isError'));
        self::assertCount(3, $facts);
        foreach ([fn () => $fixture->record(TaskState::create('working'), 3), fn () => $fixture->record(TaskFixture::completed(), 1), fn () => $fixture->create(999, 25)] as $operation) {
            try { $operation(); self::fail('Conflict required.'); } catch (TaskConflict $failure) { self::assertSame('Task state conflicts.', $failure->getMessage()); }
        }
        $fixture->create(1000, 25); self::assertSame(3, $fixture->get()->get('version')); self::assertCount(3, $facts);
        $fixture->now += 1000; self::assertNull($fixture->get());
        foreach ([fn () => $fixture->create(1000, 25), fn () => $fixture->record(TaskFixture::completed(true), 2)] as $operation) {
            try { $operation(); self::fail('Expiry must not renew retention.'); } catch (TaskRejected) { self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM fight_tasks')); }
        }
    }

    public function test_that_missing_wrong_producer_and_unsafe_payloads_share_safe_rejection_without_mutation(): void
    {
        $connection = $this->database(); $fixture = new TaskFixture($connection);
        try { $fixture->record(TaskFixture::completed()); self::fail('Missing cannot complete.'); } catch (TaskRejected) { self::assertNull($fixture->get()); }
        $fixture->create(); $before = $fixture->get()->toString();
        foreach ([new RecordTaskState('scope', TaskFixture::id(), 'other', 1, TaskFixture::completed()), new RecordTaskState('scope', TaskFixture::id(), 'producer', 1, TaskState::create('failed', error: StrictJson::fromObject(['code' => -32603, 'message' => 'private diagnostic']))), new RecordTaskState('scope', TaskFixture::id(), 'producer', 1, TaskState::create('completed', result: StrictJson::fromObject(['content' => [], 'structuredContent' => (object) ['ok' => 'wrong'], 'isError' => false])))] as $command) {
            try { $fixture->commandBus->execute($command); self::fail('Unsafe evidence must reject.'); } catch (TaskRejected) { self::assertSame($before, $fixture->get()->toString()); }
        }
        // Tampered but structurally valid state cannot bypass original contract validation on reads.
        $data = $fixture->committedTaskReader->read('scope', TaskFixture::id())->toArray();
        $data['definition']['operation'] = StrictJson::fromObject(['kind' => 'unknown']);
        $connection->update('fight_tasks', ['payload' => json_encode($data, JSON_THROW_ON_ERROR)], ['scope' => 'scope']);
        $this->expectException(TaskRejected::class); $fixture->get();
    }

    public function test_that_postcommit_dispatch_failure_retains_state_and_retry_does_not_replay_facts(): void
    {
        $connection = $this->database(); $fixture = new TaskFixture($connection); $calls = 0;
        $fixture->eventDispatcher->addHandler(ClassName::underscore(TaskChanged::class), static function () use (&$calls): void { ++$calls; throw new RuntimeException('private'); });
        try { $fixture->create(); self::fail('Expected committed failure.'); } catch (CommittedTaskDispatchFailed $failure) {
            self::assertSame('Task committed; fact dispatch failed.', $failure->getMessage()); self::assertSame(1, $failure->event()->toArray()['version']);
        }
        $fixture->create(); self::assertSame(1, $calls); self::assertSame(1, $fixture->get()->get('version'));
    }

    public function test_that_outer_transactions_nested_use_and_unowned_writes_leave_caller_work_untouched(): void
    {
        $connection = $this->database(); $fixture = new TaskFixture($connection);
        $connection->executeStatement('CREATE TABLE caller_work (id INTEGER)');
        foreach ([fn () => $fixture->taskRepository->save((new CreateTask(TaskFixture::definition(), TaskState::create('working')))->at(0)), fn () => $fixture->taskRepository->getById('scope', TaskFixture::id()), fn () => $fixture->transactionalUnitOfWork->commitTransactional(fn () => $fixture->committedTaskReader->read('scope', TaskFixture::id())), fn () => $fixture->transactionalUnitOfWork->commitTransactional(fn () => $fixture->transactionalUnitOfWork->commitTransactional(static fn () => null))] as $operation) {
            try { $operation(); self::fail('Ownership required.'); } catch (LogicException) { self::assertFalse($connection->isTransactionActive()); }
        }
        $connection->beginTransaction(); $connection->insert('caller_work', ['id' => 7]);
        foreach ([fn () => $fixture->create(), fn () => new DbalTaskTransaction($connection)] as $operation) {
            try { $operation(); self::fail('Outer transaction unsupported.'); } catch (LogicException) { self::assertTrue($connection->isTransactionActive()); self::assertSame(7, (int) $connection->fetchOne('SELECT id FROM caller_work')); }
        }
        self::assertSame(0, $fixture->admissions); $connection->rollBack();
        $connection->setTransactionIsolation(TransactionIsolationLevel::READ_UNCOMMITTED);
        $this->expectException(LogicException::class); $fixture->create();
    }

    public function test_that_constraint_failure_rolls_back_atomic_state_and_allows_explicit_retry(): void
    {
        $connection = $this->database(); $fixture = new TaskFixture($connection); $fixture->create();
        $before = $fixture->get()->toString();
        $connection->executeStatement("CREATE TRIGGER fail_task BEFORE INSERT ON fight_tasks BEGIN SELECT RAISE(ABORT, 'private'); END");
        try { $fixture->record(TaskFixture::completed()); self::fail('Expected failure.'); } catch (TaskStorageFailed $failure) { self::assertFalse($failure->outcomeUncertain()); self::assertSame('Task storage failed.', $failure->getMessage()); }
        self::assertSame($before, $fixture->get()->toString()); self::assertFalse($fixture->transactionalUnitOfWork->isClosed());
        $connection->executeStatement('DROP TRIGGER fail_task'); $fixture->record(TaskFixture::completed()); self::assertSame(2, $fixture->get()->get('version'));
    }

    #[DataProvider('uncertainties')]
    public function test_that_uncertain_begin_commit_and_rollback_close_without_false_success(string $stage, bool $active): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->andReturn(new PostgreSQLPlatform());
        $connection->shouldReceive('getTransactionIsolation')->andReturn(TransactionIsolationLevel::READ_COMMITTED);
        $connection->shouldReceive('isTransactionActive')->andReturn(false, false, false, $active);
        $connection->shouldReceive('getTransactionNestingLevel')->andReturn(1);
        $connection->shouldReceive('isAutoCommit')->andReturn(true);
        $cause = new RuntimeException('private storage diagnostic');
        if ($stage === 'begin') { $connection->shouldReceive('beginTransaction')->once()->andThrow($cause); }
        else {
            $connection->shouldReceive('beginTransaction')->once();
            $connection->shouldReceive('executeStatement')->once(); $connection->shouldReceive('fetchOne')->once()->andReturn(1);
            if ($stage === 'rollback') { $connection->shouldReceive('rollBack')->once()->andThrow(new RuntimeException('cleanup')); }
            else { $connection->shouldReceive('commit')->once()->andThrow($cause); if ($active) { $connection->shouldReceive('rollBack')->once(); } }
        }
        $transactionalUnitOfWork = new DbalTaskTransaction($connection);
        $taskRepository = new DbalTaskRepository($transactionalUnitOfWork);
        try { $transactionalUnitOfWork->commitTransactional(static function () use ($stage, $cause) { if ($stage === 'rollback') { throw $cause; } return null; }); self::fail('Uncertainty required.'); }
        catch (TaskStorageFailed $failure) { self::assertTrue($failure->outcomeUncertain()); self::assertSame($cause, $failure->getPrevious()); }
        self::assertTrue($transactionalUnitOfWork->isClosed()); $this->expectException(LogicException::class); $taskRepository->read('scope', TaskFixture::id());
    }

    public static function uncertainties(): iterable
    {
        yield ['begin', false]; yield ['commit', false]; yield ['commit', true]; yield ['rollback', false];
    }

    #[DataProvider('corruptions')]
    public function test_that_corrupt_storage_is_not_missing_or_successful_empty_data(string $payload): void
    {
        $connection = $this->database(); $fixture = new TaskFixture($connection); $fixture->create();
        $connection->update('fight_tasks', ['payload' => $payload], ['scope' => 'scope']);
        $this->expectException(TaskStorageFailed::class); $fixture->get();
    }

    public static function corruptions(): iterable
    {
        yield ['null']; yield ['{']; yield ['{}']; yield ['[]'];
        yield ['{"definition":null,"state":null}']; yield [str_repeat('x', 65537)];
        $task = (new CreateTask(TaskFixture::definition(), TaskState::create('working')))->at(1)->toArray();
        $task['definition']['id'] = str_repeat('f', 32);
        $task['inputs'] = \Fight\Common\Domain\Mcp\Task\TaskInputs::empty('scope', TaskFixture::id(str_repeat('f', 32)))->data();
        yield [json_encode($task, JSON_THROW_ON_ERROR)];
    }

    public function test_that_an_unsupported_committed_read_schema_version_is_a_certain_storage_failure(): void
    {
        $connection = $this->mock(Connection::class);
        $connection->shouldReceive('getDatabasePlatform')->andReturn(new PostgreSQLPlatform());
        $connection->shouldReceive('isTransactionActive')->andReturn(false);
        $connection->shouldReceive('getTransactionIsolation')->andReturn(TransactionIsolationLevel::READ_COMMITTED);
        $connection->shouldReceive('fetchOne')->with('SELECT version FROM "fight_task_state" WHERE singleton = 1')
            ->once()->andReturn(2);
        $taskRepository = new DbalTaskRepository(new DbalTaskTransaction($connection));

        try {
            $taskRepository->read('scope', TaskFixture::id());
            self::fail('Expected a storage failure, without reading the payload.');
        } catch (TaskStorageFailed $taskStorageFailed) {
            self::assertFalse($taskStorageFailed->outcomeUncertain());
        }
    }

    public function test_that_schema_is_exclusive_idempotent_and_supports_only_the_documented_backends(): void
    {
        $connection = $this->database(); $schema = new DbalTaskSchema(); $schema->install($connection);
        foreach ([new MySQLPlatform(), new PostgreSQLPlatform()] as $platform) {
            $empty = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->createSchemaManager()->introspectSchema();
            $schema->addTo($empty, $platform); self::assertCount(2, $empty->getTables()); self::assertNotEmpty($empty->toSql($platform));
        }
        $connection->beginTransaction();
        try { $schema->install($connection); self::fail('Exclusive setup required.'); } catch (RuntimeException) { self::assertTrue($connection->isTransactionActive()); }
        $connection->rollBack(); $connection->update('fight_task_state', ['version' => 2], ['singleton' => 1]);
        foreach ([fn () => $schema->install($connection), fn () => (new TaskFixture($connection))->create()] as $operation) {
            try { $operation(); self::fail('Unsupported schema required.'); } catch (RuntimeException) { self::assertFalse($connection->isTransactionActive()); }
        }
        $connection->executeStatement('DROP TABLE fight_tasks');
        try { $schema->install($connection); self::fail('Partial namespace must reject.'); } catch (RuntimeException) { self::assertTrue(true); }
        $unsupported = $this->mock(Connection::class); $unsupported->shouldReceive('getDatabasePlatform')->andReturn(new OraclePlatform());
        $this->expectException(InvalidArgumentException::class); new DbalTaskTransaction($unsupported);
    }

    public function test_that_handler_registrations_reject_unrelated_messages(): void
    {
        $fixture = new TaskFixture($this->database());
        self::assertSame(CreateTask::class, CreateTaskHandler::commandRegistration());
        self::assertSame(RecordTaskState::class, RecordTaskStateHandler::commandRegistration());
        self::assertSame(GetTask::class, GetTaskHandler::queryRegistration());
        foreach ([fn () => $fixture->createTaskHandler->handle(CommandMessage::create(new RecordTaskState('scope', TaskFixture::id(), 'producer', 1, TaskState::create('working')))), fn () => $fixture->recordTaskStateHandler->handle(CommandMessage::create(new CreateTask(TaskFixture::definition(), TaskState::create('working')))), fn () => $fixture->getTaskHandler->handle(QueryMessage::create(new \Fight\Common\Domain\Mcp\Notice\Query\GetNotice('scope', 'producer', 'notice')))] as $operation) {
            try { $operation(); self::fail('Wrong message must reject.'); } catch (InvalidArgumentException) { self::assertTrue(true); }
        }
    }

    public function test_that_accepted_original_context_depth_is_reconstructable_after_creation(): void
    {
        $fixture = new TaskFixture($this->database());
        $nested = 'leaf';
        for ($depth = 0; $depth < 63; ++$depth) { $nested = (object) ['node' => $nested]; }
        $operation = TaskFixture::definition()->operation()->with('retained', $nested, 64);
        $fixture->commandBus->execute(new CreateTask(TaskFixture::definition(operation: $operation), TaskState::create('working')));
        self::assertSame('working', $fixture->get()->get('state')->get('status'));
        self::assertSame($operation->toString(), $fixture->committedTaskReader->read('scope', TaskFixture::id())->definition()->operation()->toString());
    }

    public function test_that_creation_retries_keep_original_expiry_at_the_timestamp_ceiling(): void
    {
        $fixture = new TaskFixture($this->database());
        $fixture->now = Task::MAX_TIME - 100;
        $fixture->create(100);
        $before = $fixture->get()->toString();
        $fixture->now = Task::MAX_TIME - 1;
        $fixture->create(100);
        self::assertSame($before, $fixture->get()->toString());
        $fixture->now = Task::MAX_TIME;
        self::assertNull($fixture->get());
        $this->expectException(TaskRejected::class);
        $fixture->create(100);
    }

    public function test_that_complete_stored_representation_has_an_independent_atomic_byte_bound(): void
    {
        $connection = $this->database();
        $transactionalUnitOfWork = new DbalTaskTransaction($connection);
        $taskRepository = new DbalTaskRepository($transactionalUnitOfWork);
        $operation = StrictJson::fromObject(['padding' => str_repeat('x', 8178)]);
        self::assertSame(8192, strlen($operation->toString()));
        $definition = \Fight\Common\Domain\Mcp\Task\TaskDefinition::create(TaskFixture::id(), 'scope', 'producer', $operation);
        $task = Task::create($definition, TaskState::create('working'), null, null, 0);
        $empty = TaskState::create('completed', result: StrictJson::fromObject(['body' => '']));
        $capacity = TaskState::MAX_BYTES - strlen($empty->data()->toString());
        $large = TaskState::create('completed', result: StrictJson::fromObject(['body' => str_repeat('x', $capacity)]));
        $next = $task->transition('producer', 1, $large, null, 1);
        try { $transactionalUnitOfWork->commitTransactional(fn () => $taskRepository->save($next)); self::fail('Combined encoded bound must reject.'); }
        catch (RuntimeException) { self::assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM fight_tasks')); }
        $transactionalUnitOfWork->commitTransactional(fn () => $taskRepository->save($task));
        self::assertSame(8192, strlen($taskRepository->read('scope', TaskFixture::id())->definition()->operation()->toString()));
    }

    private function database(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        (new DbalTaskSchema())->install($connection); return $connection;
    }
}
