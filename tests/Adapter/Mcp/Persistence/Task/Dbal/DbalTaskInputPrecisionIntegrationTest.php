<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Mcp\Persistence\Task\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Fight\Common\Adapter\Mcp\Persistence\Task\Dbal\DbalTaskSchema;
use Fight\Common\Application\Mcp\Task\Exception\TaskConflict;
use Fight\Common\Application\Mcp\Task\Service\TaskInputForms;
use Fight\Common\Application\Mcp\Tool\Interaction\McpInputRequest;
use Fight\Common\Application\Mcp\Tool\Interaction\McpInputRequired;
use Fight\Common\Domain\Mcp\Task\Command\RecordTaskState;
use Fight\Common\Domain\Mcp\Task\Command\RequestTaskInput;
use Fight\Common\Domain\Mcp\Task\Event\TaskChanged;
use Fight\Common\Domain\Mcp\Task\TaskInputs;
use Fight\Common\Domain\Mcp\Task\TaskState;
use Fight\Common\Domain\Utility\ClassName;
use Fight\Common\Domain\Value\Basic\StrictJson;
use Fight\Test\Common\TestCase\Mcp\Task\TaskFixture;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversNothing]
final class DbalTaskInputPrecisionIntegrationTest extends UnitTestCase
{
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

    private function database(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        (new DbalTaskSchema())->install($connection);

        return $connection;
    }
}
