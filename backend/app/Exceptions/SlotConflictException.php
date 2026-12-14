<?php

namespace App\Exceptions;

use Throwable;

/**
 * Konflik slot jadwal (HTTP 409): slot sudah dipesan, ditutup, atau kalah
 * dalam race condition double-booking.
 */
class SlotConflictException extends ConflictException
{
    public function __construct(
        string $message = 'Maaf, slot jadwal ini baru saja dipesan oleh pasien lain. Silakan pilih waktu lain.',
        string $errorCode = 'SLOT_ALREADY_BOOKED',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $errorCode, $previous);
    }
}
