<?php

namespace Nayemuf\SteadfastCourier\Exceptions;

use Exception;

class SteadfastException extends Exception
{
    /**
     * @var array
     */
    protected $errors;

    /**
     * SteadfastException constructor.
     */
    public function __construct(string $message = '', int $code = 0, array $errors = [])
    {
        parent::__construct($message, $code);
        $this->errors = $errors;
    }

    /**
     * Get detailed errors array
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
