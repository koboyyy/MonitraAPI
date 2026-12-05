<?php

namespace App\Exceptions;

use Exception;

class ApiValidationException extends Exception
{
    public function __construct(string $message, private string $errorCode)
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
