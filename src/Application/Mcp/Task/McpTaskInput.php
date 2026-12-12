<?php

declare(strict_types=1);

namespace Fight\Common\Application\Mcp\Task;

use Closure;
use Fight\Common\Application\Mcp\Protocol\Exception\McpProtocolException;
use Fight\Common\Application\Mcp\Protocol\McpProtocolError;
use Fight\Common\Application\Mcp\Protocol\McpRequest;
use Fight\Common\Application\Mcp\Protocol\McpResult;
use Fight\Common\Application\Mcp\Task\Exception\TaskConflict;
use Fight\Common\Application\Mcp\Task\Exception\TaskRejected;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Mcp\Task\Command\SupplyTaskInput;
use Fight\Common\Domain\Mcp\Task\TaskDefinition;
use Fight\Common\Domain\Mcp\Task\TaskId;
use Fight\Common\Domain\Value\Basic\StrictJson;
use Throwable;

/**
 * Class McpTaskInput
 *
 * Method implementation only; complete Tasks activation owns registration and advertisement.
 */
final readonly class McpTaskInput
{
    /**
     * Constructs McpTaskInput
     */
    public function __construct(private CommandBus $commandBus, private string $scope, private string $caller)
    {
        TaskDefinition::reference($scope);
        TaskDefinition::reference($caller);
    }

    /**
     * Handles negotiated bounded tasks/update through the shared durable input Command
     *
     * @phpstan-param (Closure(McpResult): void)|null $preflight
     */
    public function handle(McpRequest $request, ?Closure $preflight = null): McpResult
    {
        if ($request->method() !== 'tasks/update') {
            throw new McpProtocolException(McpProtocolError::methodNotFound(), $request->id());
        }

        $capabilities = $request->metadata()->clientCapabilities();
        $extensions = $capabilities->get('extensions');
        if (
            !$extensions instanceof StrictJson
            || !$extensions->get('io.modelcontextprotocol/tasks') instanceof StrictJson
        ) {
            throw new McpProtocolException(McpProtocolError::missingTasks(), $request->id());
        }

        $elicitation = $capabilities->get('elicitation');
        if (!$elicitation instanceof StrictJson || !$elicitation->get('form') instanceof StrictJson) {
            throw new McpProtocolException(McpProtocolError::missingFormElicitation(), $request->id());
        }

        try {
            $parameters = $request->parameters();
            if (
                count($parameters) !== 2 || !is_string($parameters['taskId'] ?? null)
                || !array_key_exists('inputResponses', $parameters)
            ) {
                throw new DomainException('Invalid Task update parameters.');
            }

            $command = new SupplyTaskInput(
                $this->scope,
                TaskId::fromString($parameters['taskId']),
                $this->caller,
                StrictJson::fromData($parameters['inputResponses'], 32)
            );
        } catch (Throwable) {
            throw new McpProtocolException(McpProtocolError::invalidParams(), $request->id());
        }

        $acknowledgment = McpResult::boundedComplete([], 128);
        $preflight?->__invoke($acknowledgment);

        try {
            $this->commandBus->execute($command);
        } catch (TaskRejected | TaskConflict) {
            throw new McpProtocolException(McpProtocolError::invalidParams(), $request->id());
        }

        // Storage/uncertain-commit/postcommit failures propagate to the existing safe central diagnostic path.
        return $acknowledgment;
    }
}
