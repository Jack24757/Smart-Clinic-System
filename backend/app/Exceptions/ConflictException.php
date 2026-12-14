<?php

namespace App\Exceptions;

use Throwable;

/**
 * Exception untuk konflik data (HTTP 409): duplikasi data, bentrok jadwal, dsb.
 */
class ConflictException extends ApiException
{
    public function __construct(
        string $message,
        string $errorCode = 'CONFLICT',
        ?Throwable $previous = null,
    ) {
        parent::__construct(409, $errorCode, $message, $previous);
    }
}
