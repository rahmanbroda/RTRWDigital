<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fail-closed: sesi milik akun yang tidak lagi active (pending/suspended/
 * disabled/terhapus) tidak boleh dipakai mengakses API.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw ApiException::unauthorized('Sesi tidak valid.', 'UNAUTHENTICATED');
        }

        $fresh = User::query()->whereKey($user->getKey())->first();

        if ($fresh === null || ! $fresh->isActiveAccount()) {
            if ($fresh !== null) {
                Auth::guard('web')->setUser($fresh);
            }

            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw ApiException::forbidden('Akun tidak aktif.', 'ACCOUNT_INACTIVE');
        }

        // Selalu teruskan instance terbaru dari database agar status/atribut
        // (mis. must_change_password yang baru diubah) tidak basi.
        Auth::guard('web')->setUser($fresh);
        $request->setUserResolver(static fn () => $fresh);

        return $next($request);
    }
}
