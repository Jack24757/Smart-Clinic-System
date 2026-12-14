<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

/**
 * Format respons JSON seragam sesuai RULES.md:
 * sukses  : { success, message, data }
 * gagal   : { success, message, error_code, errors? }
 */
trait ApiResponse
{
    protected function success(
        mixed $data = null,
        string $message = 'Permintaan berhasil diproses.',
        int $status = 200,
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    protected function error(
        string $message,
        string $errorCode,
        int $status,
        array $errors = [],
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
            'error_code' => $errorCode,
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }
}
