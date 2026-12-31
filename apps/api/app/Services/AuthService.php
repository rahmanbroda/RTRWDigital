<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Role;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Autentikasi SPA cookie/session (AUT-01, AUT-04, AUT-06).
 *
 * Keamanan login:
 * - identifier (username atau nomor HP) tidak pernah ditulis ke log/audit;
 * - hanya akun active yang boleh memperoleh sesi;
 * - maksimal 5 kegagalan / 15 menit per akun (failed_login_count + locked_until);
 * - rate limit tambahan per IP;
 * - pesan gagal generik agar tidak membocorkan keberadaan akun.
 */
class AuthService
{
    private const GENERIC_LOGIN_FAILURE = 'Kredensial tidak valid.';

    private const LOCKED_MESSAGE = 'Terlalu banyak percobaan login. Silakan coba lagi nanti.';

    private const SESSION_INVALIDATION_FAILED_MESSAGE = 'Gagal mengakhiri sesi pengguna. Silakan coba lagi.';

    public function __construct(
        private readonly IdentityService $identity,
        private readonly AuditService $audit,
    ) {}

    /**
     * @throws ApiException
     */
    public function attempt(string $identifier, string $password, Request $request): User
    {
        $ipKey = $this->ipRateLimitKey($request);
        $ipMaxAttempts = max(1, (int) config('auth.login.ip_max_attempts', 30));
        $ipDecaySeconds = max(60, (int) config('auth.login.ip_decay_seconds', 900));

        if (RateLimiter::tooManyAttempts($ipKey, $ipMaxAttempts)) {
            throw ApiException::tooManyAttempts(
                self::LOCKED_MESSAGE,
                'AUTH_RATE_LIMITED',
                ['Retry-After' => (string) max(1, RateLimiter::availableIn($ipKey))],
            );
        }

        $trimmedIdentifier = trim($identifier);
        $user = $this->findUser($trimmedIdentifier);

        if ($user === null) {
            RateLimiter::hit($ipKey, $ipDecaySeconds);
            $this->audit->write(
                'auth.login_failed',
                'auth',
                null,
                null,
                null,
                null,
                [],
                ['reason' => 'invalid_credentials'],
                $request,
            );

            throw ApiException::unauthorized(self::GENERIC_LOGIN_FAILURE, 'AUTH_FAILED');
        }

        $maxAttempts = max(1, (int) config('auth.login.max_attempts', 5));
        $lockMinutes = max(1, (int) config('auth.login.lock_minutes', 15));

        $outcome = DB::transaction(function () use ($user, $password, $request, $maxAttempts, $lockMinutes): array {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                return ['error' => 'invalid'];
            }

            if (! $locked->isActiveAccount()) {
                $this->audit->write(
                    'auth.login_failed',
                    'users',
                    $locked->getKey(),
                    null,
                    null,
                    null,
                    [],
                    ['reason' => 'invalid_credentials'],
                    $request,
                );

                return ['error' => 'invalid'];
            }

            $now = now();

            if ($locked->locked_until !== null) {
                if ($locked->locked_until->isFuture()) {
                    return [
                        'error' => 'locked',
                        'retry_after' => max(1, $locked->locked_until->getTimestamp() - $now->getTimestamp()),
                    ];
                }

                $locked->forceFill([
                    'failed_login_count' => 0,
                    'locked_until' => null,
                ])->save();
            } elseif (
                (int) $locked->failed_login_count > 0
                && $locked->updated_at !== null
                && $locked->updated_at->lt($now->copy()->subMinutes($lockMinutes))
            ) {
                // Jendela 15 menit berakhir: kegagalan lama tidak dihitung lagi.
                $locked->forceFill(['failed_login_count' => 0])->save();
            }

            if (! Hash::check($password, (string) $locked->password)) {
                $attempts = (int) $locked->failed_login_count + 1;
                $lockedNow = $attempts >= $maxAttempts;
                $lockedUntil = $lockedNow ? $now->copy()->addMinutes($lockMinutes) : null;

                $locked->forceFill([
                    'failed_login_count' => $attempts,
                    'locked_until' => $lockedUntil,
                ])->save();

                $this->audit->write(
                    'auth.login_failed',
                    'users',
                    $locked->getKey(),
                    null,
                    null,
                    null,
                    [],
                    [
                        'reason' => 'invalid_credentials',
                        'failed_login_count' => $attempts,
                        'locked' => $lockedNow,
                    ],
                    $request,
                );

                if ($lockedNow) {
                    return [
                        'error' => 'locked',
                        'retry_after' => max(1, $lockedUntil->getTimestamp() - $now->getTimestamp()),
                    ];
                }

                return ['error' => 'invalid'];
            }

            $locked->forceFill([
                'failed_login_count' => 0,
                'locked_until' => null,
                'last_login_at' => $now,
            ])->save();

            $this->audit->write(
                'auth.login',
                'users',
                $locked->getKey(),
                $locked,
                null,
                null,
                [],
                ['status' => 'authenticated'],
                $request,
            );

            return ['user' => $locked];
        });

        if (($outcome['error'] ?? null) === 'locked') {
            RateLimiter::hit($ipKey, $ipDecaySeconds);

            throw ApiException::tooManyAttempts(
                self::LOCKED_MESSAGE,
                'AUTH_LOCKED',
                ['Retry-After' => (string) ($outcome['retry_after'] ?? 60)],
            );
        }

        if (isset($outcome['error'])) {
            RateLimiter::hit($ipKey, $ipDecaySeconds);

            throw ApiException::unauthorized(self::GENERIC_LOGIN_FAILURE, 'AUTH_FAILED');
        }

        return $outcome['user'];
    }

    /**
     * Ganti kata sandi sendiri (AUT-04), termasuk saat wajib ganti sandi.
     *
     * @throws ValidationException|ApiException
     */
    public function changePassword(
        User $user,
        string $currentPassword,
        string $newPassword,
        ?string $currentSessionId,
        Request $request,
    ): User {
        return DB::transaction(function () use ($user, $currentPassword, $newPassword, $currentSessionId, $request): User {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($locked === null || ! $locked->isActiveAccount()) {
                throw ApiException::forbidden('Akun tidak aktif.', 'ACCOUNT_INACTIVE');
            }

            if (! Hash::check($currentPassword, (string) $locked->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['Kata sandi saat ini tidak sesuai.'],
                ]);
            }

            if (Hash::check($newPassword, (string) $locked->password)) {
                throw ValidationException::withMessages([
                    'password' => ['Kata sandi baru harus berbeda dari kata sandi saat ini.'],
                ]);
            }

            $previousMustChange = (bool) $locked->must_change_password;

            $locked->forceFill([
                'password' => $newPassword,
                'must_change_password' => false,
                'password_changed_at' => now(),
                'failed_login_count' => 0,
                'locked_until' => null,
            ])->save();

            $this->invalidateUserSessions($locked, $currentSessionId);

            $this->audit->write(
                'auth.password_changed',
                'users',
                (int) $locked->getKey(),
                $locked,
                null,
                null,
                ['must_change_password' => $previousMustChange],
                [
                    'must_change_password' => false,
                    'password_changed_at' => $locked->password_changed_at?->toIso8601String(),
                ],
                $request,
            );

            return $locked->refresh();
        });
    }

    /**
     * Bentuk respons user untuk GET /api/v1/auth/me dan login.
     *
     * @return array<string, mixed>
     */
    public function userPayload(User $user): array
    {
        $assignments = $user->activeAssignments();

        $roles = $assignments
            ->filter(fn ($assignment): bool => $assignment->role !== null
                && in_array($assignment->role->code, Role::MVP_CODES, true))
            ->map(fn ($assignment): array => [
                'code' => $assignment->role->code,
                'name' => $assignment->role->name,
                'scope' => [
                    'rwId' => $assignment->rw_id !== null ? (int) $assignment->rw_id : null,
                    'rtId' => $assignment->rt_id !== null ? (int) $assignment->rt_id : null,
                ],
            ])
            ->sortBy('code')
            ->values()
            ->all();

        $attributes = $user->getAttributes();

        return [
            'id' => (int) $user->getKey(),
            'username' => $user->username,
            'householdId' => isset($attributes['household_id']) ? (int) $attributes['household_id'] : null,
            'mustChangePassword' => (bool) ($attributes['must_change_password'] ?? false),
            'roles' => $roles,
        ];
    }

    /**
     * Invalidasi seluruh sesi/token lama milik pengguna sasaran.
     *
     * Untuk reset oleh pengurus semua sesi dihapus. Untuk ganti kata sandi
     * sendiri, sesi saat ini dapat dipertahankan lewat $exceptSessionId.
     *
     * Kegagalan penghapusan sesi/token tidak ditelan: operasi digagalkan dan
     * transaksi pemanggil di-rollback agar kata sandi lama tetap berlaku.
     *
     * @throws ApiException
     */
    public function invalidateUserSessions(User $user, ?string $exceptSessionId = null): void
    {
        $sessionTable = (string) config('session.table', 'sessions');

        if ($sessionTable !== '') {
            try {
                $query = DB::table($sessionTable)->where('user_id', $user->getKey());

                if ($exceptSessionId !== null && $exceptSessionId !== '') {
                    $query->where('id', '!=', $exceptSessionId);
                }

                $query->delete();
            } catch (Throwable $e) {
                $this->failSessionInvalidation('Gagal menghapus sesi pengguna.', $user, $e);
            }
        }

        try {
            $user->tokens()->delete();
        } catch (Throwable $e) {
            $this->failSessionInvalidation('Gagal menghapus token pengguna.', $user, $e);
        }

        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /**
     * Catat kegagalan tanpa isi exception mentah/sesi/token, lalu lempar
     * exception generik yang aman untuk respons API.
     */
    private function failSessionInvalidation(string $message, User $user, Throwable $e): never
    {
        Log::error($message, [
            'user_id' => (int) $user->getKey(),
            'error' => $e::class,
        ]);

        throw new ApiException(self::SESSION_INVALIDATION_FAILED_MESSAGE, 500, 'SESSION_INVALIDATION_FAILED');
    }

    /**
     * @return array<string, mixed>
     */
    public function loginPayload(User $user): array
    {
        return [
            'user' => $this->userPayload($user),
        ];
    }

    private function findUser(string $identifier): ?User
    {
        if ($identifier === '' || strlen($identifier) > 190) {
            return null;
        }

        if (PhoneNumber::looksLikePhone($identifier)) {
            try {
                $hmac = $this->identity->phoneHmac($identifier);
            } catch (RuntimeException) {
                // Konfigurasi kunci identitas belum siap: jangan bocorkan detail/500.
                $hmac = null;
            }

            if ($hmac !== null) {
                $byPhone = User::query()->where('phone_hmac', $hmac)->first();

                if ($byPhone !== null) {
                    return $byPhone;
                }
            }
        }

        return User::query()->where('username', $identifier)->first();
    }

    private function ipRateLimitKey(Request $request): string
    {
        return 'login-ip:'.hash('sha256', (string) $request->ip());
    }
}
