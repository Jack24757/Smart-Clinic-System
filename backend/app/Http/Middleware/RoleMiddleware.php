<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class RoleMiddleware
{
    /**
     * Batasi akses endpoint berdasarkan role user yang sedang login.
     * Contoh pemakaian: ->middleware('role:PATIENT,RECEPTIONIST')
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            throw new AuthenticationException('Sesi tidak valid. Silakan login kembali.');
        }

        $allowedRoles = array_map(
            static fn (string $role): string => strtoupper(trim($role)),
            $roles
        );

        if (! in_array($user->role, $allowedRoles, true)) {
            throw new AccessDeniedHttpException(
                'Anda tidak memiliki hak akses untuk melakukan aksi ini.'
            );
        }

        return $next($request);
    }
}
