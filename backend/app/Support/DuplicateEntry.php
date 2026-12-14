<?php

namespace App\Support;

use Illuminate\Database\QueryException;

/**
 * Mendeteksi pelanggaran unique constraint dari MySQL/MariaDB maupun PostgreSQL.
 */
final class DuplicateEntry
{
    public static function isDuplicate(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (string) ($exception->errorInfo[1] ?? '');

        return $driverCode === '1062'
            || $sqlState === '23505'
            || str_contains(strtolower($exception->getMessage()), 'duplicate');
    }
}
