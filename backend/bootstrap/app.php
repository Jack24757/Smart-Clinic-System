<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\RoleMiddleware;
use App\Support\DuplicateEntry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Semua request ke /api/* selalu dirender sebagai JSON.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson()
        );

        // Exception 4xx yang memang bagian dari alur bisnis tidak perlu dicatat sebagai error.
        $exceptions->dontReport([
            ApiException::class,
            AuthenticationException::class,
            AuthorizationException::class,
            ModelNotFoundException::class,
            ValidationException::class,
        ]);

        // Exception kustom API (409 konflik, 404 rekam medis, dsb).
        $exceptions->render(function (ApiException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'error_code' => $exception->errorCode,
            ], $exception->statusCode);
        });

        // Validasi FormRequest / aturan bisnis -> 422.
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Data yang dikirim tidak valid.',
                'errors' => $exception->errors(),
                'error_code' => 'VALIDATION_ERROR',
            ], 422);
        });

        // Token tidak ada / tidak valid / kredensial salah -> 401.
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $message = $exception->getMessage();

            if ($message === '' || $message === 'Unauthenticated.') {
                $message = 'Sesi tidak valid atau token tidak ditemukan. Silakan login kembali.';
            }

            return response()->json([
                'success' => false,
                'message' => $message,
                'error_code' => 'UNAUTHENTICATED',
            ], 401);
        });

        // Role tidak sesuai -> 403.
        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage() ?: 'Anda tidak memiliki hak akses untuk aksi ini.',
                'error_code' => 'FORBIDDEN',
            ], 403);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage() ?: 'Anda tidak memiliki hak akses untuk aksi ini.',
                'error_code' => 'FORBIDDEN',
            ], 403);
        });

        // Data / route tidak ditemukan -> 404.
        $exceptions->render(function (ModelNotFoundException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Data yang diminta tidak ditemukan.',
                'error_code' => 'RESOURCE_NOT_FOUND',
            ], 404);
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Endpoint atau data yang diminta tidak ditemukan.',
                'error_code' => 'NOT_FOUND',
            ], 404);
        });

        // Pelanggaran unique constraint yang lolos dari pengecekan service -> 409.
        $exceptions->render(function (QueryException $exception, Request $request) {
            if (! $request->is('api/*') || ! DuplicateEntry::isDuplicate($exception)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Data yang dikirim sudah terdaftar (duplikasi).',
                'error_code' => 'DUPLICATE_ENTRY',
            ], 409);
        });

        // HTTP exception lain (405 method not allowed, dsb).
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage() ?: 'Permintaan tidak dapat diproses.',
                'error_code' => 'HTTP_ERROR',
            ], $exception->getStatusCode());
        });

        // Fallback error server -> 500.
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? $exception->getMessage()
                    : 'Terjadi kesalahan pada server. Silakan coba lagi.',
                'error_code' => 'SERVER_ERROR',
            ], 500);
        });
    })->create();
