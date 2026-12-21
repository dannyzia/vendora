<?php

namespace Botble\McpAdminApi\Mcp;

use RuntimeException;

/**
 * A tool call the agent can fix by itself: a bad method, an unknown endpoint, or
 * an unusable identifier. It is reported inside the MCP tool result with
 * `isError: true`, never as a transport failure.
 */
class ToolInputException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ok' => false,
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
        ];
    }
}
