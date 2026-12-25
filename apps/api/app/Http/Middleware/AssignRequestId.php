<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menetapkan request ID/correlation ID untuk setiap request API (PRD 11).
 *
 * - Memakai header X-Request-ID dari klien bila formatnya aman.
 * - Jika tidak ada, membuat UUID baru.
 * - Request ID tersedia di $request->attributes->get('request_id'),
 *   konteks Log, dan dikembalikan pada header respons X-Request-ID.
 */
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $request->headers->get('X-Request-ID');

        if (! is_string($requestId) || ! preg_match('/^[A-Za-z0-9._-]{8,100}$/', $requestId)) {
            $requestId = (string) Str::uuid();
        }

        $request->attributes->set('request_id', $requestId);
        Log::withContext(['request_id' => $requestId]);

        $response = $next($request);
        $response->headers->set('X-Request-ID', $requestId);

        return $response;
    }
}
