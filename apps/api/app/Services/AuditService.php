<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Audit writer yang dapat digunakan ulang (PRD 13.1).
 *
 * - Mencatat aktor, target, scope wilayah, waktu, dan request ID.
 * - Membersihkan before/after dari password, token, ciphertext/HMAC identitas,
 *   serta plaintext NIK/KK/nomor HP. Pemanggil tetap wajib mengirim data minimal
 *   yang aman; sanitasi ini adalah pertahanan berlapis, bukan izin menyimpan dump.
 */
class AuditService
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function write(
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?User $actor = null,
        ?int $rwId = null,
        ?int $rtId = null,
        array $before = [],
        array $after = [],
        ?Request $request = null,
    ): AuditLog {
        $request ??= $this->currentRequest();

        return AuditLog::create([
            'rw_id' => $rwId,
            'rt_id' => $rtId,
            'user_id' => $actor?->getKey(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before_data' => $before === [] ? null : $this->sanitize($before),
            'after_data' => $after === [] ? null : $this->sanitize($after),
            'ip_address' => $this->packIp($request?->ip()),
            'user_agent' => $this->truncate($request?->userAgent(), 500),
            'request_id' => $this->requestId($request),
        ]);
    }

    /**
     * Sanitasi array secara rekursif; kunci sensitif dihapus seluruhnya.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public function sanitize(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->sanitize($value);

                continue;
            }

            if (is_string($value)) {
                $clean[$key] = mb_substr($value, 0, 2000, 'UTF-8');

                continue;
            }

            if (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(trim($key));

        // Bukan rahasia: flag kewajiban ganti kata sandi.
        if ($normalized === 'must_change_password') {
            return false;
        }

        $exact = [
            'password',
            'password_confirmation',
            'current_password',
            'new_password',
            'token',
            'access_token',
            'refresh_token',
            'remember_token',
            'api_token',
            'secret',
            'client_secret',
            'authorization',
            'cookie',
            'session',
            'session_id',
            'nik',
            'kk',
            'kk_number',
            'phone',
            'phone_number',
            'ciphertext',
            'hmac',
        ];

        if (in_array($normalized, $exact, true)) {
            return true;
        }

        foreach (['ciphertext', 'hmac', 'password', 'token', 'secret'] as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        foreach (['_nik', '_kk', '_kk_number', '_phone', '_phone_number'] as $suffix) {
            if (str_ends_with($normalized, $suffix)) {
                return true;
            }
        }

        return false;
    }

    private function packIp(?string $ip): ?string
    {
        if (! is_string($ip) || $ip === '') {
            return null;
        }

        $packed = @inet_pton($ip);

        return is_string($packed) ? $packed : null;
    }

    private function truncate(?string $value, int $length): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return mb_substr($value, 0, $length, 'UTF-8');
    }

    private function requestId(?Request $request): ?string
    {
        $value = $request?->attributes->get('request_id');

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function currentRequest(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        $request = app('request');

        return $request instanceof Request ? $request : null;
    }
}
