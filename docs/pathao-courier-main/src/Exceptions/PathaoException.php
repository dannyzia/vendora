<?php

namespace Nayemuf\PathaoCourier\Exceptions;

use Exception;

class PathaoException extends Exception
{
    /**
     * @var array
     */
    protected $errors;

    /**
     * PathaoException constructor.
     */
    public function __construct(string $message = '', int $code = 0, array $errors = [], ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->errors = $errors;
    }

    /**
     * Get errors array
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
