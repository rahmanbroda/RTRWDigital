<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * Konvensi respons API RT/RW Digital.
 *
 * Sukses:
 *   { "success": true, "message": "...", "data": {...}, "meta": {...} }
 *
 * Gagal:
 *   { "success": false, "message": "...", "errors": {...}, "code": "..." }
 *
 * Lihat docs/api/API_CONVENTIONS.md.
 */
final class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $headers
     */
    public static function success(
        mixed $data = null,
        array $meta = [],
        string $message = 'OK',
        int $status = 200,
        array $headers = [],
    ): JsonResponse {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status, $headers);
    }

    /**
     * @param  array<string, mixed>  $errors
     * @param  array<string, mixed>  $meta
     * @param  array<string, string>  $headers
     */
    public static function error(
        string $message,
        array $errors = [],
        int $status = 400,
        ?string $code = null,
        array $meta = [],
        array $headers = [],
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ];

        if ($code !== null) {
            $payload['code'] = $code;
        }

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status, $headers);
    }
}
