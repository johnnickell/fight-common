<?php

declare(strict_types=1);

namespace Fight\Test\Common\Domain\Mcp\Task;

use Fight\Common\Application\Mcp\Task\Service\TaskInputForms;
use Fight\Common\Application\Mcp\Tool\Interaction\McpInputRequest;
use Fight\Common\Application\Mcp\Tool\Interaction\McpInputRequired;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Mcp\Task\Command\CreateTask;
use Fight\Common\Domain\Mcp\Task\Command\RecordTaskState;
use Fight\Common\Domain\Mcp\Task\Event\TaskChanged;
use Fight\Common\Domain\Mcp\Task\Query\GetTask;
use Fight\Common\Domain\Mcp\Task\Task;
use Fight\Common\Domain\Mcp\Task\TaskDefinition;
use Fight\Common\Domain\Mcp\Task\TaskInputBatch;
use Fight\Common\Domain\Mcp\Task\TaskInputs;
use Fight\Common\Domain\Mcp\Task\TaskState;
use Fight\Common\Domain\Value\Basic\StrictJson;
use Fight\Test\Common\TestCase\Mcp\Task\TaskFixture;
use Fight\Test\Common\TestCase\UnitTestCase;
use JsonException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Task::class)]
#[CoversClass(TaskDefinition::class)]
#[CoversClass(TaskInputs::class)]
#[CoversClass(TaskState::class)]
#[CoversClass(CreateTask::class)]
#[CoversClass(RecordTaskState::class)]
#[CoversClass(GetTask::class)]
#[CoversClass(TaskChanged::class)]
final class TaskTest extends UnitTestCase
{
    public function test_that_original_context_messages_and_coherent_states_round_trip_without_mutable_aliases(): void
    {
        $definition = TaskFixture::definition();
        self::assertSame(32, strlen(TaskFixture::id()->toString()));
        self::assertSame('producer', $definition->producer());
        self::assertSame('example.operation', $definition->operation()->get('name'));
        $command = new CreateTask($definition, TaskState::create('working', 'Preparing'), 1000, 1);
        self::assertEquals($command->toArray(), CreateTask::fromArray($command->toArray())->toArray());
        self::assertSame($definition, $command->definition());
        self::assertSame('working', $command->state()->status());
        $task = $command->at(100);
        self::assertEquals($task->toArray(), Task::fromArray($task->toArray())->toArray());
        self::assertSame($definition, $task->definition());
        self::assertSame(1, $task->version());
        self::assertTrue($task->availableAt(1099)); self::assertFalse($task->availableAt(1100));
        self::assertTrue($task->repeatsCreation($command->at(500)));
        self::assertTrue(Task::create($definition, TaskState::create('working'), null, null, 0)->availableAt(Task::MAX_TIME));
        $query = new GetTask('scope', TaskFixture::id());
        self::assertSame($query->toArray(), GetTask::fromArray($query->toArray())->toArray());
        self::assertSame('scope', $query->scope()); self::assertTrue(TaskFixture::id()->equals($query->id()));
        foreach ([TaskFixture::completed(), TaskFixture::completed(true), TaskState::create('failed', error: StrictJson::fromObject(['code' => -32603, 'message' => 'Internal error'])), TaskState::create('cancelled')] as $state) {
            self::assertEquals($state->toArray(), TaskState::fromArray($state->toArray())->toArray());
            $update = new RecordTaskState('scope', TaskFixture::id(), 'producer', 1, $state, 5);
            self::assertEquals($update->toArray(), RecordTaskState::fromArray($update->toArray())->toArray());
            self::assertSame('scope', $update->scope()); self::assertTrue(TaskFixture::id()->equals($update->id()));
            self::assertSame('producer', $update->producer()); self::assertSame($state, $update->state());
            $next = $update->applyTo($task, 50);
            self::assertSame(2, $next->version()); self::assertSame($state, $next->state());
            self::assertSame(100, $next->updatedAt());
            self::assertNull($update->applyTo($next, 1000));
            $fact = TaskChanged::fromTask($next);
            self::assertSame(['scope' => 'scope', 'id' => TaskFixture::ID, 'version' => 2], $fact->toArray());
            self::assertSame($fact->toArray(), TaskChanged::fromArray($fact->toArray())->toArray());
            self::assertSame(100, $next->createdAt());
            self::assertSame(1000, $next->ttl());
            self::assertSame(5, $next->pollInterval());
        }
        $input = $task->requestInput(\Fight\Common\Application\Mcp\Task\Service\TaskInputForms::batch(\Fight\Common\Application\Mcp\Tool\Interaction\McpInputRequired::fromRequests(['form' => TaskFixture::form()]), 'caller', 1000), 1, 200);
        $resumed = $input->retireInput(TaskFixture::KEY_1, 2, 201);
        self::assertSame('working', $resumed->state()->status());
    }

    #[DataProvider('numericRetries')]
    public function test_that_creation_retry_uses_exact_numbers(string $retryPrecision, float $retryNumber, bool $matches): void
    {
        $create = static fn (float $number): Task => Task::create(
            TaskFixture::definition(operation: StrictJson::fromObject(['number' => $number])),
            TaskState::create('working'),
            null,
            null,
            10
        );
        $precision = ini_get('serialize_precision');
        try {
            ini_set('serialize_precision', '3');
            $original = $create(1.2341);
            self::assertSame('3', ini_get('serialize_precision'));
            ini_set('serialize_precision', $retryPrecision);
            $retry = $create($retryNumber);
            self::assertSame($retryPrecision, ini_get('serialize_precision'));
            self::assertSame($matches, $original->repeatsCreation($retry));
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }

    #[DataProvider('numericRetries')]
    public function test_that_transition_retry_uses_exact_numbers(string $retryPrecision, float $retryNumber, bool $matches): void
    {
        $task = Task::create(TaskFixture::definition(), TaskState::create('working'), null, null, 10);
        $state = static fn (float $number): TaskState => TaskState::create(
            'completed',
            result: StrictJson::fromObject(['number' => $number])
        );
        $precision = ini_get('serialize_precision');
        try {
            ini_set('serialize_precision', '3');
            $completed = $task->transition('producer', 1, $state(1.2341), null, 11);
            self::assertSame('3', ini_get('serialize_precision'));
            ini_set('serialize_precision', $retryPrecision);
            if (!$matches) {
                $this->expectException(DomainException::class);
                $this->expectExceptionMessage('Task transition conflicts.');
            }
            $retry = $completed->transition('producer', 1, $state($retryNumber), null, 12);
            self::assertNull($retry);
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }

    public function test_that_failed_retry_encoding_restores_caller_precision(): void
    {
        $state = TaskState::create('working');
        $task = Task::create(TaskFixture::definition(), $state, null, null, 10);
        $precision = ini_get('serialize_precision');
        try {
            ini_set('serialize_precision', '3');
            $this->expectException(JsonException::class);
            try {
                $task->transition("\xff", 1, $state, null, 11);
            } finally {
                self::assertSame('3', ini_get('serialize_precision'));
            }
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }

    public static function numericRetries(): iterable
    {
        yield 'same number under different settings' => ['17', 1.2341, true];
        yield 'different numbers that round alike' => ['3', 1.2342, false];
    }

    public function test_that_retained_inputs_use_lossless_bytes_for_the_capacity_check(): void
    {
        $inputs = TaskInputs::empty('scope', TaskFixture::id())->issue(self::numericForm(0.1), 0);
        $responses = static fn (string $text): StrictJson => StrictJson::fromObject([
            TaskFixture::KEY_1 => (object) ['action' => 'accept', 'content' => (object) ['number' => 1.2341, 'text' => $text]]
        ]);
        $precision = ini_get('serialize_precision');
        try {
            ini_set('serialize_precision', '-1');
            $empty = $inputs->answer($responses(''), 'caller', 0);
            $text = str_repeat('x', TaskInputs::MAX_BYTES - strlen($empty->data()->toString()));

            ini_set('serialize_precision', '3');
            $atLimit = $inputs->answer($responses($text), 'caller', 0);
            self::assertSame('3', ini_get('serialize_precision'));
            ini_set('serialize_precision', '17');
            self::assertEquals($atLimit->data(), TaskInputs::fromData($atLimit->data())->data());
            self::assertSame('17', ini_get('serialize_precision'));

            ini_set('serialize_precision', '3');
            $this->expectException(DomainException::class);
            $this->expectExceptionMessage('Task input retained capacity exhausted.');
            try {
                $inputs->answer($responses($text.'x'), 'caller', 0);
            } finally {
                self::assertSame('3', ini_get('serialize_precision'));
            }
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }

    public function test_that_transition_compares_retained_form_constraints_without_rounding(): void
    {
        $task = Task::create(TaskFixture::definition(), TaskState::create('working'), null, null, 0)
            ->requestInput(self::numericForm(1.2341), 1, 0);
        $retained = $task->stateAt(0)->data()->get('input');
        $changed = $retained->with(TaskFixture::KEY_1, self::numericForm(1.2342)->data()->get('requests')->get('form')->get('public'));

        $precision = ini_get('serialize_precision');
        try {
            ini_set('serialize_precision', '3');
            $next = $task->transition('producer', 2, TaskState::create('input_required', 'Waiting', $retained), null, 0);
            self::assertSame(3, $next->version());
            self::assertSame('3', ini_get('serialize_precision'));

            $this->expectException(DomainException::class);
            $this->expectExceptionMessage('Producer state cannot replace retained input.');
            try {
                $task->transition('producer', 2, TaskState::create('input_required', 'Waiting', $changed), null, 0);
            } finally {
                self::assertSame('3', ini_get('serialize_precision'));
            }
        } finally {
            ini_set('serialize_precision', $precision);
        }
    }

    private static function numericForm(float $minimum): TaskInputBatch
    {
        $request = McpInputRequest::form('Provide input', [
            'type' => 'object',
            'properties' => (object) [
                'number' => (object) ['type' => 'number', 'minimum' => $minimum],
                'text' => (object) ['type' => 'string']
            ]
        ]);

        return TaskInputForms::batch(McpInputRequired::fromRequests(['form' => $request]), 'caller', 100);
    }

    public function test_that_outstanding_input_state_preserves_the_admitted_message_until_all_requests_expire(): void
    {
        foreach (['Waiting for both authorized answers', '', null] as $message) {
            $task = Task::create(TaskFixture::definition(), TaskState::create('working'), null, null, 0);
            $forms = McpInputRequired::fromRequests(['answer' => TaskFixture::form()]);
            $task = $task->requestInput(TaskInputForms::batch($forms, 'caller', 100), 1, 0);
            $task = $task->requestInput(TaskInputForms::batch($forms, 'caller', 200), 2, 0);
            $requests = $task->stateAt(0)->data()->get('input');
            $task = $task->transition('producer', 3, TaskState::create('input_required', $message, $requests), null, 0);
            $before = $task->toArray();
            foreach ([0, 99, 100, 199] as $now) {
                $state = $task->stateAt($now);
                self::assertSame($message, $state->data()->get('message'));
                self::assertSame($now < 100 ? [TaskFixture::KEY_1, TaskFixture::KEY_2] : [TaskFixture::KEY_2], array_keys($state->data()->get('input')->properties()));
                self::assertSame(4, $task->version());
                self::assertEquals($before, $task->toArray());
            }
            self::assertSame('working', $task->stateAt(200)->status());
            self::assertNull($task->stateAt(200)->data()->get('message'));
            self::assertNull($task->stateAt(200)->data()->get('input'));
            self::assertSame($message, $task->state()->data()->get('message'));
            self::assertEquals($before, $task->toArray());
        }
    }

    public function test_that_atomic_public_order_tracks_only_lifecycle_state_and_readable_metadata_changes(): void
    {
        $task = Task::create(TaskFixture::definition(), TaskState::create('working'), null, null, 10);
        self::assertSame(32, $task->publicOrder(10));
        $cancelled = $task->requestCancellation(10);
        self::assertSame(2, $cancelled->version());
        self::assertSame(32, $cancelled->publicOrder(10));
        self::assertSame($task->incarnation(), $cancelled->incarnation());
        $identical = $cancelled->transition('producer', 2, TaskState::create('working'), null, 10);
        self::assertSame(32, $identical->publicOrder(10));
        $poll = $identical->transition('producer', 3, TaskState::create('working'), 1, 10);
        self::assertSame(64, $poll->publicOrder(10));
        $later = $poll->transition('producer', 4, TaskState::create('working'), 1, 11);
        self::assertSame(96, $later->publicOrder(11));
        $changed = $later->transition('producer', 5, TaskState::create('working', ''), 1, 11);
        self::assertSame(128, $changed->publicOrder(11));
        self::assertSame(128, Task::fromArray($changed->toArray())->publicOrder(11));
        self::assertSame($task->incarnation(), $changed->incarnation());
    }

    #[DataProvider('invalidStates')]
    public function test_that_state_owned_payload_invariants_reject_before_persistence(
        string $status,
        ?string $message = null,
        ?StrictJson $input = null,
        ?StrictJson $result = null,
        ?StrictJson $error = null
    ): void {
        $this->expectException(DomainException::class);
        TaskState::create($status, $message, $input, $result, $error);
    }

    public static function invalidStates(): iterable
    {
        yield ['status' => 'unknown'];
        yield ['status' => 'working', 'message' => str_repeat('x', 1025)];
        yield ['status' => 'working', 'message' => "\xff"];
        yield ['status' => 'input_required'];
        yield ['status' => 'working', 'input' => StrictJson::fromObject()];
        yield ['status' => 'input_required', 'input' => StrictJson::fromObject()];
        yield ['status' => 'input_required', 'input' => StrictJson::fromData([])];
        yield ['status' => 'input_required', 'input' => StrictJson::fromObject(array_fill_keys(range('a', 'q'), (object) ['type' => 'form']))];
        yield ['status' => 'input_required', 'input' => StrictJson::fromObject(['bad key' => (object) ['type' => 'form']])];
        yield ['status' => 'input_required', 'input' => StrictJson::fromObject(['a' => null])];
        yield ['status' => 'input_required', 'input' => StrictJson::fromObject(['a' => (object) ['type' => 'url']])];
        yield ['status' => 'completed'];
        yield ['status' => 'completed', 'result' => StrictJson::fromData([])];
        yield ['status' => 'working', 'result' => StrictJson::fromObject()];
        yield ['status' => 'failed'];
        yield ['status' => 'working', 'error' => StrictJson::fromObject()];
        foreach ([[], ['code' => '1', 'message' => 'safe'], ['code' => -2147483649, 'message' => 'safe'], ['code' => 2147483648, 'message' => 'safe'], ['code' => 1, 'message' => ''], ['code' => 1, 'message' => str_repeat('x', 1025)], ['code' => 1, 'message' => 'safe', 'extra' => true]] as $error) {
            yield ['status' => 'failed', 'error' => StrictJson::fromObject($error)];
        }
        yield ['status' => 'completed', 'result' => StrictJson::fromObject(['body' => str_repeat('x', 32768)])];
    }

    public function test_that_encoded_limits_include_escaping_multibyte_bytes_and_exact_boundary(): void
    {
        $empty = TaskState::create('completed', result: StrictJson::fromObject(['body' => '']));
        $capacity = TaskState::MAX_BYTES - strlen($empty->data()->toString());
        $state = TaskState::create('completed', result: StrictJson::fromObject(['body' => str_repeat('x', $capacity)]));
        self::assertSame(TaskState::MAX_BYTES, strlen($state->data()->toString()));
        self::assertSame(1024, strlen(TaskState::create('working', str_repeat('é', 512))->data()->get('message')));
        $map = array_fill_keys(range('a', 'p'), (object) ['type' => 'confirmation']);
        self::assertCount(16, TaskState::create('input_required', input: StrictJson::fromObject($map))->data()->get('input')->properties());
        self::assertNotNull(TaskState::create('failed', error: StrictJson::fromObject(['code' => -2147483648, 'message' => 'safe', 'data' => (object) []])));
        self::assertNotNull(TaskState::create('failed', error: StrictJson::fromObject(['code' => 2147483647, 'message' => 'safe'])));
        foreach ([str_repeat('"', $capacity), str_repeat('é', $capacity), str_repeat('x', $capacity + 1)] as $body) {
            try { TaskState::create('completed', result: StrictJson::fromObject(['body' => $body])); self::fail('Encoded limit must reject.'); } catch (DomainException) { self::assertTrue(true); }
        }
    }

    public function test_that_original_context_depth_is_owned_even_when_the_supplied_json_has_a_larger_budget(): void
    {
        $nested = 'leaf';
        for ($depth = 0; $depth < 63; ++$depth) { $nested = (object) ['node' => $nested]; }
        $exact = StrictJson::fromObject(['retained' => $nested], 128);
        self::assertSame($exact->toString(), TaskFixture::definition(operation: $exact)->operation()->toString());
        $over = StrictJson::fromObject(['retained' => (object) ['node' => $nested]], 128);
        $this->expectException(DomainException::class);
        TaskFixture::definition(operation: $over);
    }

    public function test_that_incomplete_reconstruction_rejects_without_runtime_warnings(): void
    {
        foreach ([fn () => TaskDefinition::fromArray([]), fn () => TaskState::fromArray([]), fn () => Task::fromArray([])] as $operation) {
            try { $operation(); self::fail('Incomplete representations must reject safely.'); }
            catch (DomainException) { self::assertTrue(true); }
        }
    }

    public function test_that_definition_metadata_and_version_bounds_reject_without_coercing_or_reopening(): void
    {
        $task = Task::create(TaskFixture::definition(), TaskState::create('working'), null, null, 10);
        $invalid = [
            fn () => TaskFixture::id('guessed'), fn () => TaskDefinition::reference(''),
            fn () => TaskDefinition::create(TaskFixture::id(), 'scope', 'producer', StrictJson::fromData([])),
            fn () => TaskDefinition::create(TaskFixture::id(), 'scope', 'producer', StrictJson::fromObject(['x' => str_repeat('x', 8192)])),
            fn () => Task::create(TaskFixture::definition(), TaskState::create('cancelled'), null, null, 0),
            fn () => Task::create(TaskFixture::definition(), TaskState::create('working'), 1, null, Task::MAX_TIME),
            fn () => Task::timestamp(-1), fn () => Task::timestamp(Task::MAX_TIME + 1),
            fn () => Task::interval(0), fn () => Task::interval(2147483648),
            fn () => new RecordTaskState('scope', TaskFixture::id(), 'producer', 0, TaskState::create('working')),
            fn () => new RecordTaskState('scope', TaskFixture::id(), 'producer', Task::MAX_VERSION + 1, TaskState::create('working')),
            fn () => TaskChanged::fromArray(['scope' => 'scope', 'id' => TaskFixture::ID, 'version' => 0])
        ];
        foreach (['schema' => 2, 'version' => 0, 'updated_at' => 9, 'creation_digest' => 'invalid', 'last_digest' => 'invalid'] as $key => $value) {
            $invalid[] = fn () => Task::fromArray(array_replace($task->toArray(), [$key => $value]));
        }
        foreach ($invalid as $operation) { try { $operation(); self::fail('Invalid metadata must reject.'); } catch (DomainException) { self::assertTrue(true); } }
        self::assertSame(2147483647, Task::interval(2147483647)); self::assertSame(Task::MAX_TIME, Task::timestamp(Task::MAX_TIME));
        $terminal = $task->transition('producer', 1, TaskFixture::completed(), null, 20);
        $maximum = Task::fromArray(array_replace($task->toArray(), ['version' => Task::MAX_VERSION, 'last_digest' => str_repeat('a', 64)]));
        foreach ([fn () => $task->transition('other', 1, TaskFixture::completed(), null, 20), fn () => $task->transition('producer', 0, TaskFixture::completed(), null, 20), fn () => $task->transition('producer', 2, TaskFixture::completed(), null, 20), fn () => $terminal->transition('producer', 2, TaskState::create('working'), null, 21), fn () => $maximum->transition('producer', Task::MAX_VERSION, TaskFixture::completed(), null, 20)] as $operation) {
            try { $operation(); self::fail('Conflicting transition must reject.'); } catch (DomainException) { self::assertTrue(true); }
        }
    }
}
