<?php

namespace App\Exceptions;

use Throwable;

/**
 * Kuota antrean pada satu slot jadwal sudah penuh (HTTP 409).
 *
 * Dilempar setelah baris doctor_schedules dikunci, sehingga keputusan
 * "penuh" diambil dari data terbaru yang sudah di-commit.
 */
class QueueFullException extends ConflictException
{
    public function __construct(
        string $message = 'Maaf, kuota antrean dokter untuk jadwal ini sudah penuh.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 'QUEUE_FULL', $previous);
    }
}
