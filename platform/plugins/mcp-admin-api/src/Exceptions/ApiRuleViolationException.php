<?php

namespace Botble\McpAdminApi\Exceptions;

use RuntimeException;

class ApiRuleViolationException extends RuntimeException
{
    public function __construct(
        public string $errorCode,
        string $message,
        public int $status = 422,
        public array $meta = []
    ) {
        parent::__construct($message);
    }
}
