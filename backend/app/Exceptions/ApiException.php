<?php

namespace App\Exceptions;

use Exception;
use Throwable;

/**
 * Exception API generik yang membawa HTTP status dan error_code terstandar.
 */
class ApiException extends Exception
{
    public function __construct(
        public readonly int $statusCode,
        public readonly string $errorCode,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
