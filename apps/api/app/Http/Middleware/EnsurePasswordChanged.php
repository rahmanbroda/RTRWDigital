<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate backend wajib ganti kata sandi (AUT-04).
 *
 * Selama `must_change_password = true`, hanya endpoint me/logout/ganti kata
 * sandi yang boleh diakses. Endpoint lain ditolak 403 fail-closed.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw ApiException::unauthorized('Sesi tidak valid.', 'UNAUTHENTICATED');
        }

        if ((bool) $user->must_change_password) {
            throw ApiException::forbidden(
                'Anda wajib mengganti kata sandi terlebih dahulu.',
                'MUST_CHANGE_PASSWORD',
            );
        }

        return $next($request);
    }
}
