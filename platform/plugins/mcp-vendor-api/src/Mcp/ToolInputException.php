<?php

namespace Botble\McpVendorApi\Mcp;

use RuntimeException;

/**
 * A tool call that cannot be shaped into an API request, e.g. an update with no
 * fields, or a variation delete without a variation id. Carries the same error
 * code the standalone server returns so clients see one behaviour.
 */
class ToolInputException extends RuntimeException
{
    public function __construct(public string $toolCode, string $message)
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
            'code' => $this->toolCode,
            'message' => $this->getMessage(),
        ];
    }
}
