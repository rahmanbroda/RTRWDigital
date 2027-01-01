<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\House;
use App\Models\Household;
use App\Models\KkClaim;
use App\Models\Resident;
use App\Models\Rt;
use App\Models\User;
use App\Support\PasswordGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Layanan akun: registrasi mandiri + klaim KK, akun bantuan pengurus, dan
 * reset kata sandi oleh pengurus (AUT-02, AUT-03, AUT-04, AUT-06).
 *
 * Semua password sementara dibuat acak CSPRNG, di-hash oleh cast model User,
 * ditampilkan sekali pada respons, dan tidak pernah dicatat ke log/audit.
 */
class AccountService
{
    public function __construct(
        private readonly IdentityService $identity,
        private readonly AuditService $audit,
        private readonly RoleAssignmentService $roles,
        private readonly AuthService $auth,
    ) {}

    /**
     * Registrasi mandiri akun pending + klaim KK (AUT-02).
     *
     * @param  array<string, mixed>  $data
     * @return array{user: User, claim: KkClaim}
     *
     * @throws ApiException|ValidationException
     */
    public function registerSelf(array $data, Request $request): array
    {
        $rt = Rt::query()->find((int) ($data['requested_rt_id'] ?? 0));

        if ($rt === null) {
            throw ValidationException::withMessages([
                'requested_rt_id' => ['RT yang dipilih tidak ditemukan.'],
            ]);
        }

        $requestedHouseId = isset($data['requested_house_id']) ? (int) $data['requested_house_id'] : null;

        if ($requestedHouseId !== null) {
            $house = House::query()->find($requestedHouseId);

            if ($house === null || (int) $house->rt_id !== (int) $rt->getKey()) {
                throw ValidationException::withMessages([
                    'requested_house_id' => ['Rumah yang dipilih tidak berada di RT tujuan.'],
                ]);
            }
        }

        if (User::withTrashed()->where('username', (string) $data['username'])->exists()) {
            throw ValidationException::withMessages([
                'username' => ['Username sudah digunakan.'],
            ]);
        }

        $email = isset($data['email']) && is_string($data['email']) && trim($data['email']) !== ''
            ? trim($data['email'])
            : null;

        if ($email !== null && User::withTrashed()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => ['Email sudah digunakan.'],
            ]);
        }

        $phone = null;

        if (isset($data['phone']) && is_string($data['phone']) && trim($data['phone']) !== '') {
            $phone = $this->identity->phone($data['phone']);

            if (User::withTrashed()->where('phone_hmac', $phone['hmac'])->exists()) {
                throw ValidationException::withMessages([
                    'phone' => ['Nomor HP sudah digunakan.'],
                ]);
            }
        }

        $kk = $this->identity->identity((string) $data['kk_number']);
        $nik = $this->identity->identity((string) $data['claimant_nik']);
        $claimType = (string) $data['claim_type'];

        try {
            return DB::transaction(function () use ($data, $rt, $requestedHouseId, $phone, $kk, $nik, $claimType, $email, $request): array {
                $user = User::create([
                    'username' => (string) $data['username'],
                    'phone_ciphertext' => $phone['ciphertext'] ?? null,
                    'phone_hmac' => $phone['hmac'] ?? null,
                    'email' => $email,
                    'password' => (string) $data['password'],
                    'account_status' => User::STATUS_PENDING,
                    'must_change_password' => false,
                ]);

                $claimPayload = [
                    'user_id' => $user->getKey(),
                    'claim_type' => $claimType,
                    'requested_rt_id' => $rt->getKey(),
                    'requested_house_id' => $requestedHouseId,
                    'requested_kk_ciphertext' => $kk['ciphertext'],
                    'requested_kk_hmac' => $kk['hmac'],
                    'claimant_name' => (string) $data['claimant_name'],
                    'proposed_address' => isset($data['proposed_address']) && $data['proposed_address'] !== ''
                        ? (string) $data['proposed_address']
                        : null,
                    'claimant_nik_ciphertext' => $nik['ciphertext'],
                    'claimant_nik_hmac' => $nik['hmac'],
                    'status' => KkClaim::STATUS_PENDING,
                    'requested_household_id' => null,
                    'active_household_id' => null,
                    'active_claim_hmac' => null,
                ];

                if ($claimType === KkClaim::TYPE_EXISTING) {
                    $household = Household::query()
                        ->where('rw_id', $rt->rw_id)
                        ->where('rt_id', $rt->getKey())
                        ->where('kk_number_hmac', $kk['hmac'])
                        ->first();

                    if ($household === null) {
                        throw $this->claimMismatch();
                    }

                    $residentExists = Resident::query()
                        ->where('household_id', $household->getKey())
                        ->where('rw_id', $rt->rw_id)
                        ->where('nik_hmac', $nik['hmac'])
                        ->exists();

                    if (! $residentExists) {
                        throw $this->claimMismatch();
                    }

                    if (User::withTrashed()->where('household_id', $household->getKey())->exists()) {
                        throw ApiException::conflict(
                            'KK sudah memiliki akun utama.',
                            'KK_ALREADY_CLAIMED',
                        );
                    }

                    $claimPayload['requested_household_id'] = $household->getKey();
                    $claimPayload['active_household_id'] = $household->getKey();
                } else {
                    $kkExists = Household::withTrashed()
                        ->where('rw_id', $rt->rw_id)
                        ->where('kk_number_hmac', $kk['hmac'])
                        ->exists();

                    $nikExists = Resident::withTrashed()
                        ->where('rw_id', $rt->rw_id)
                        ->where('nik_hmac', $nik['hmac'])
                        ->exists();

                    if ($kkExists || $nikExists) {
                        throw $this->claimMismatch();
                    }

                    $claimPayload['active_claim_hmac'] = $kk['hmac'];
                }

                $claim = KkClaim::create($claimPayload);

                $this->audit->write(
                    'account.registered',
                    'users',
                    (int) $user->getKey(),
                    $user,
                    (int) $rt->rw_id,
                    (int) $rt->getKey(),
                    [],
                    [
                        'username' => $user->username,
                        'account_status' => $user->account_status,
                        'claim_type' => $claimType,
                    ],
                    $request,
                );

                $this->audit->write(
                    'kk_claim.created',
                    'kk_claims',
                    (int) $claim->getKey(),
                    $user,
                    (int) $rt->rw_id,
                    (int) $rt->getKey(),
                    [],
                    [
                        'claim_type' => $claimType,
                        'status' => $claim->status,
                        'requested_rt_id' => (int) $rt->getKey(),
                    ],
                    $request,
                );

                return ['user' => $user->refresh(), 'claim' => $claim->refresh()];
            });
        } catch (QueryException $e) {
            if ($this->isConstraintViolation($e)) {
                throw ApiException::conflict(
                    'Pendaftaran atau klaim tidak dapat dibuat karena konflik data.',
                    'KK_CLAIM_CONFLICT',
                );
            }

            throw $e;
        }
    }

    /**
     * Buat akun utama KK bantuan pengurus (AUT-03/AUT-04).
     *
     * @param  array<string, mixed>  $data
     * @return array{user: User, temporary_password: string}
     *
     * @throws ApiException|ValidationException
     */
    public function createAssistedAccount(User $actor, Household $household, array $data, Request $request): array
    {
        $temporaryPassword = $this->generateTemporaryPassword();

        try {
            return DB::transaction(function () use ($actor, $household, $data, $request, $temporaryPassword): array {
                $lockedHousehold = Household::query()
                    ->whereKey($household->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($lockedHousehold === null || $lockedHousehold->household_status !== 'active') {
                    throw ApiException::unprocessable('KK tidak ditemukan atau tidak aktif.');
                }

                if (User::withTrashed()->where('household_id', $lockedHousehold->getKey())->lockForUpdate()->first() !== null) {
                    throw ApiException::conflict(
                        'KK sudah memiliki akun utama.',
                        'KK_ALREADY_CLAIMED',
                    );
                }

                $username = isset($data['username']) && is_string($data['username']) && trim($data['username']) !== ''
                    ? trim($data['username'])
                    : $this->generateUsername();

                if (User::withTrashed()->where('username', $username)->exists()) {
                    if (isset($data['username']) && trim((string) $data['username']) !== '') {
                        throw ValidationException::withMessages([
                            'username' => ['Username sudah digunakan.'],
                        ]);
                    }

                    $username = $this->generateUsername();
                }

                $email = isset($data['email']) && is_string($data['email']) && trim($data['email']) !== ''
                    ? trim($data['email'])
                    : null;

                if ($email !== null && User::withTrashed()->where('email', $email)->exists()) {
                    throw ValidationException::withMessages([
                        'email' => ['Email sudah digunakan.'],
                    ]);
                }

                $phone = null;

                if (isset($data['phone']) && is_string($data['phone']) && trim($data['phone']) !== '') {
                    $phone = $this->identity->phone($data['phone']);

                    if (User::withTrashed()->where('phone_hmac', $phone['hmac'])->exists()) {
                        throw ValidationException::withMessages([
                            'phone' => ['Nomor HP sudah digunakan.'],
                        ]);
                    }
                }

                $user = User::create([
                    'household_id' => $lockedHousehold->getKey(),
                    'username' => $username,
                    'phone_ciphertext' => $phone['ciphertext'] ?? null,
                    'phone_hmac' => $phone['hmac'] ?? null,
                    'email' => $email,
                    'password' => $temporaryPassword,
                    'account_status' => User::STATUS_ACTIVE,
                    'must_change_password' => true,
                    'created_by' => $actor->getKey(),
                ]);

                $this->roles->ensureWargaRole($user, $actor);

                $this->audit->write(
                    'account.assisted_created',
                    'users',
                    (int) $user->getKey(),
                    $actor,
                    (int) $lockedHousehold->rw_id,
                    (int) $lockedHousehold->rt_id,
                    [],
                    [
                        'household_id' => (int) $lockedHousehold->getKey(),
                        'username' => $username,
                        'account_status' => User::STATUS_ACTIVE,
                        'must_change_password' => true,
                    ],
                    $request,
                );

                return ['user' => $user->refresh(), 'temporary_password' => $temporaryPassword];
            });
        } catch (QueryException $e) {
            if ($this->isConstraintViolation($e)) {
                throw ApiException::conflict(
                    'KK sudah memiliki akun utama atau data akun bentrok.',
                    'KK_ALREADY_CLAIMED',
                );
            }

            throw $e;
        }
    }

    /**
     * Reset kata sandi akun dalam scope oleh pengurus berwenang (AUT-06).
     *
     * @return array{user: User, temporary_password: string}
     *
     * @throws ApiException
     */
    public function resetPassword(User $actor, User $target, Request $request): array
    {
        $temporaryPassword = $this->generateTemporaryPassword();

        $updated = DB::transaction(function () use ($actor, $target, $request, $temporaryPassword): User {
            $locked = User::query()->whereKey($target->getKey())->lockForUpdate()->first();

            if ($locked === null || ! $locked->isActiveAccount()) {
                throw ApiException::forbidden('Akun target tidak aktif.', 'ACCOUNT_INACTIVE');
            }

            $previousMustChange = (bool) $locked->must_change_password;

            $locked->forceFill([
                'password' => $temporaryPassword,
                'must_change_password' => true,
                'failed_login_count' => 0,
                'locked_until' => null,
            ])->save();

            $this->auth->invalidateUserSessions($locked);

            [$rwId, $rtId] = $this->resolveTargetScope($locked);

            $this->audit->write(
                'account.password_reset',
                'users',
                (int) $locked->getKey(),
                $actor,
                $rwId,
                $rtId,
                ['must_change_password' => $previousMustChange],
                [
                    'user_id' => (int) $locked->getKey(),
                    'must_change_password' => true,
                    'sessions_invalidated' => true,
                ],
                $request,
            );

            return $locked->refresh();
        });

        return ['user' => $updated, 'temporary_password' => $temporaryPassword];
    }

    private function claimMismatch(): ValidationException
    {
        return ValidationException::withMessages([
            'kk_number' => ['Data KK dan NIK tidak dapat diproses dengan data yang diberikan.'],
        ]);
    }

    private function generateTemporaryPassword(): string
    {
        $length = (int) config('auth.login.temporary_password_length', 16);
        $length = max(8, min(128, $length));

        return PasswordGenerator::generate($length);
    }

    private function generateUsername(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = 'warga-'.strtolower(Str::random(10));

            if (! User::withTrashed()->where('username', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'warga-'.strtolower(Str::random(20));
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function resolveTargetScope(User $target): array
    {
        if ($target->household_id !== null) {
            $household = Household::withTrashed()->find($target->household_id);

            if ($household !== null) {
                return [(int) $household->rw_id, (int) $household->rt_id];
            }
        }

        $assignment = $target->activeAssignments()->first();

        if ($assignment === null) {
            return [null, null];
        }

        return [
            $assignment->rw_id !== null ? (int) $assignment->rw_id : null,
            $assignment->rt_id !== null ? (int) $assignment->rt_id : null,
        ];
    }

    private function isConstraintViolation(QueryException $e): bool
    {
        return (string) $e->getCode() === '23000';
    }
}
