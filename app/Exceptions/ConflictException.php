<?php

namespace App\Exceptions;

use Exception;

class ConflictException extends Exception
{
    public function __construct(string $message = '', private ?string $errorCode = null)
    {
        parent::__construct($message);
    }

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }
}
