<?php

declare(strict_types=1);

namespace Fight\Common\Application\Mcp\Http;

/**
 * Interface McpInvocationGuard
 */
interface McpInvocationGuard
{
    /**
     * Returns whether one invocation is allowed before dispatch
     *
     * Capability lookup and mirror validation may run first but must not invoke the Tool
     * or change application state. Denial prevents both direct and streamed dispatch.
     * The consumer owns caller identity, limits, exemptions and storage. Only the
     * validated method and optional standard operation name cross this boundary.
     */
    public function allows(string $method, ?string $name): bool;
}
