<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\House;
use App\Models\Household;
use App\Models\KkClaim;
use App\Models\Resident;
use App\Models\Role;
use App\Models\Rt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Workflow klaim KK (AUT-02, AUT-05).
 *
 * - Klaim `existing` mengunci `active_household_id`; klaim `new_household`
 *   mengunci `active_claim_hmac` (HMAC KK).
 * - Lock dipertahankan selama pending/needs_revision/approved, dilepas saat
 *   rejected/withdrawn.
 * - Approval `new_household` membuat KK + kepala keluarga minimum dalam satu
 *   transaksi; belum ada data permanen sebelum approval.
 * - Respons hanya memuat identitas tersamar; ciphertext/HMAC tidak pernah
 *   dikembalikan ke klien.
 */
class KkClaimService
{
    public function __construct(
        private readonly IdentityService $identity,
        private readonly AuditService $audit,
        private readonly RoleAssignmentService $roles,
    ) {}

    /**
     * Query klaim yang boleh dilihat aktor (milik sendiri atau scope pengurus).
     */
    public function visibleQuery(User $actor): Builder
    {
        $query = KkClaim::query();

        $rtIds = $actor->activeAssignmentsQuery([
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
        ])
            ->whereNotNull('user_roles.rt_id')
            ->pluck('user_roles.rt_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $rwIds = $actor->activeAssignmentsQuery([
            Role::CODE_KETUA_RW,
            Role::CODE_SEKRETARIS_RW,
        ])
            ->whereNotNull('user_roles.rw_id')
            ->whereNull('user_roles.rt_id')
            ->pluck('user_roles.rw_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $query->where(function (Builder $scope) use ($actor, $rtIds, $rwIds): void {
            $scope->where('user_id', $actor->getKey());

            if ($rtIds !== []) {
                $scope->orWhereIn('requested_rt_id', $rtIds);
            }

            if ($rwIds !== []) {
                $scope->orWhereIn(
                    'requested_rt_id',
                    Rt::query()->select('id')->whereIn('rw_id', $rwIds),
                );
            }
        });

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(KkClaim $claim): array
    {
        return [
            'id' => (int) $claim->getKey(),
            'userId' => (int) $claim->user_id,
            'claimType' => $claim->claim_type,
            'status' => $claim->status,
            'requestedRtId' => (int) $claim->requested_rt_id,
            'requestedHouseholdId' => $claim->requested_household_id !== null ? (int) $claim->requested_household_id : null,
            'requestedHouseId' => $claim->requested_house_id !== null ? (int) $claim->requested_house_id : null,
            'approvedHouseholdId' => $claim->approved_household_id !== null ? (int) $claim->approved_household_id : null,
            'claimantName' => $claim->claimant_name,
            'proposedAddress' => $claim->proposed_address,
            'maskedKk' => $this->identity->maskCiphertext($claim->requested_kk_ciphertext),
            'maskedNik' => $this->identity->maskCiphertext($claim->claimant_nik_ciphertext),
            'reviewNotes' => $claim->review_notes,
            'reviewedAt' => $claim->reviewed_at?->toIso8601String(),
            'createdAt' => $claim->created_at?->toIso8601String(),
            'updatedAt' => $claim->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Revisi klaim oleh pemilik saat status needs_revision.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ApiException|ValidationException
     */
    public function revise(User $actor, KkClaim $claim, array $data, Request $request): KkClaim
    {
        $kk = $this->identity->identity((string) $data['kk_number']);
        $nik = $this->identity->identity((string) $data['claimant_nik']);
        $requestedHouseId = isset($data['requested_house_id']) ? (int) $data['requested_house_id'] : null;

        try {
            return DB::transaction(function () use ($actor, $claim, $data, $request, $kk, $nik, $requestedHouseId): KkClaim {
                $locked = KkClaim::query()->whereKey($claim->getKey())->lockForUpdate()->first();

                if ($locked === null) {
                    throw ApiException::unprocessable('Klaim KK tidak ditemukan.');
                }

                if ((int) $locked->user_id !== (int) $actor->getKey()) {
                    throw ApiException::forbidden('Klaim KK bukan milik Anda.');
                }

                if ($locked->status !== KkClaim::STATUS_NEEDS_REVISION) {
                    throw ApiException::conflict(
                        'Klaim hanya dapat direvisi saat status perlu revisi.',
                        'CLAIM_STATE_INVALID',
                    );
                }

                if ($requestedHouseId !== null) {
                    $house = House::query()->find($requestedHouseId);

                    if ($house === null || (int) $house->rt_id !== (int) $locked->requested_rt_id) {
                        throw ValidationException::withMessages([
                            'requested_house_id' => ['Rumah yang dipilih tidak berada di RT tujuan.'],
                        ]);
                    }
                }

                $rt = Rt::query()->find($locked->requested_rt_id);

                if ($rt === null) {
                    throw ApiException::conflict('Wilayah RT klaim tidak ditemukan.', 'CLAIM_SCOPE_INVALID');
                }

                $beforeStatus = $locked->status;
                $updates = [
                    'requested_kk_ciphertext' => $kk['ciphertext'],
                    'requested_kk_hmac' => $kk['hmac'],
                    'claimant_nik_ciphertext' => $nik['ciphertext'],
                    'claimant_nik_hmac' => $nik['hmac'],
                    'claimant_name' => (string) $data['claimant_name'],
                    'proposed_address' => isset($data['proposed_address']) && $data['proposed_address'] !== ''
                        ? (string) $data['proposed_address']
                        : null,
                    'requested_house_id' => $requestedHouseId,
                    'status' => KkClaim::STATUS_PENDING,
                    'review_notes' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ];

                if ($locked->claim_type === KkClaim::TYPE_EXISTING) {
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

                    $existingUser = User::withTrashed()
                        ->where('household_id', $household->getKey())
                        ->whereKeyNot($locked->user_id)
                        ->exists();

                    if ($existingUser) {
                        throw ApiException::conflict('KK sudah memiliki akun utama.', 'KK_ALREADY_CLAIMED');
                    }

                    $lockedElsewhere = KkClaim::query()
                        ->whereKeyNot($locked->getKey())
                        ->where('active_household_id', $household->getKey())
                        ->exists();

                    if ($lockedElsewhere) {
                        throw ApiException::conflict(
                            'KK sudah memiliki klaim aktif lain.',
                            'KK_ALREADY_CLAIMED',
                        );
                    }

                    $updates['requested_household_id'] = $household->getKey();
                    $updates['active_household_id'] = $household->getKey();
                    $updates['active_claim_hmac'] = null;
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

                    $lockedElsewhere = KkClaim::query()
                        ->whereKeyNot($locked->getKey())
                        ->where('active_claim_hmac', $kk['hmac'])
                        ->exists();

                    if ($lockedElsewhere) {
                        throw ApiException::conflict(
                            'KK sudah memiliki klaim aktif lain.',
                            'KK_ALREADY_CLAIMED',
                        );
                    }

                    $updates['requested_household_id'] = null;
                    $updates['active_household_id'] = null;
                    $updates['active_claim_hmac'] = $kk['hmac'];
                }

                $locked->forceFill($updates)->save();

                $this->audit->write(
                    'kk_claim.revised',
                    'kk_claims',
                    (int) $locked->getKey(),
                    $actor,
                    (int) $rt->rw_id,
                    (int) $rt->getKey(),
                    ['status' => $beforeStatus],
                    [
                        'status' => $locked->status,
                        'claim_type' => $locked->claim_type,
                        'requested_rt_id' => (int) $rt->getKey(),
                    ],
                    $request,
                );

                return $locked->refresh();
            });
        } catch (QueryException $e) {
            if ($this->isConstraintViolation($e)) {
                throw ApiException::conflict(
                    'Klaim tidak dapat disimpan karena konflik data.',
                    'KK_CLAIM_CONFLICT',
                );
            }

            throw $e;
        }
    }

    public function withdraw(User $actor, KkClaim $claim, Request $request): KkClaim
    {
        return DB::transaction(function () use ($actor, $claim, $request): KkClaim {
            $locked = KkClaim::query()->whereKey($claim->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('Klaim KK tidak ditemukan.');
            }

            if ((int) $locked->user_id !== (int) $actor->getKey()) {
                throw ApiException::forbidden('Klaim KK bukan milik Anda.');
            }

            if (! in_array($locked->status, [KkClaim::STATUS_PENDING, KkClaim::STATUS_NEEDS_REVISION], true)) {
                throw ApiException::conflict(
                    'Klaim tidak dapat ditarik pada status ini.',
                    'CLAIM_STATE_INVALID',
                );
            }

            $rt = Rt::query()->find($locked->requested_rt_id);
            $beforeStatus = $locked->status;

            $locked->forceFill([
                'status' => KkClaim::STATUS_WITHDRAWN,
                'active_household_id' => null,
                'active_claim_hmac' => null,
            ])->save();

            $this->audit->write(
                'kk_claim.withdrawn',
                'kk_claims',
                (int) $locked->getKey(),
                $actor,
                $rt !== null ? (int) $rt->rw_id : null,
                $rt !== null ? (int) $rt->getKey() : null,
                ['status' => $beforeStatus],
                [
                    'status' => KkClaim::STATUS_WITHDRAWN,
                    'locks_cleared' => true,
                ],
                $request,
            );

            return $locked->refresh();
        });
    }

    /**
     * Verifikasi klaim oleh Ketua RT pada RT yang diminta.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ApiException
     */
    public function review(User $actor, KkClaim $claim, array $data, Request $request): KkClaim
    {
        $action = (string) $data['action'];
        $notes = isset($data['review_notes']) && is_string($data['review_notes'])
            ? trim($data['review_notes'])
            : null;

        try {
            return DB::transaction(function () use ($actor, $claim, $action, $notes, $request): KkClaim {
                $locked = KkClaim::query()->whereKey($claim->getKey())->lockForUpdate()->first();

                if ($locked === null) {
                    throw ApiException::unprocessable('Klaim KK tidak ditemukan.');
                }

                if (! $actor->isActiveAccount()) {
                    throw ApiException::forbidden('Akun tidak aktif.', 'ACCOUNT_INACTIVE');
                }

                if ($locked->status !== KkClaim::STATUS_PENDING) {
                    throw ApiException::conflict(
                        'Klaim tidak dapat diverifikasi pada status ini.',
                        'CLAIM_STATE_INVALID',
                    );
                }

                $rt = Rt::query()->find($locked->requested_rt_id);

                if ($rt === null) {
                    throw ApiException::conflict('Wilayah RT klaim tidak ditemukan.', 'CLAIM_SCOPE_INVALID');
                }

                $isKetuaRtInScope = $actor->activeAssignmentsQuery([Role::CODE_KETUA_RT])
                    ->where('user_roles.rt_id', $rt->getKey())
                    ->where('user_roles.rw_id', $rt->rw_id)
                    ->exists();

                if (! $isKetuaRtInScope) {
                    throw ApiException::forbidden('Verifikasi hanya dapat dilakukan Ketua RT pada RT tujuan.');
                }

                if (
                    $locked->requested_kk_hmac === null
                    || $locked->claimant_nik_hmac === null
                    || $locked->requested_kk_ciphertext === null
                    || $locked->claimant_nik_ciphertext === null
                ) {
                    throw ApiException::conflict('Data identitas klaim tidak lengkap.', 'CLAIM_DATA_MISMATCH');
                }

                if ($locked->claim_type === KkClaim::TYPE_EXISTING) {
                    if (
                        $locked->requested_household_id === null
                        || $locked->active_household_id === null
                        || (int) $locked->requested_household_id !== (int) $locked->active_household_id
                    ) {
                        throw ApiException::conflict('Kunci klaim KK tidak konsisten.', 'CLAIM_DATA_MISMATCH');
                    }
                } elseif (
                    $locked->active_claim_hmac === null
                    || ! hash_equals((string) $locked->requested_kk_hmac, (string) $locked->active_claim_hmac)
                ) {
                    throw ApiException::conflict('Kunci klaim KK tidak konsisten.', 'CLAIM_DATA_MISMATCH');
                }

                $user = User::withTrashed()
                    ->whereKey($locked->user_id)
                    ->lockForUpdate()
                    ->first();

                if ($user === null || $user->trashed()) {
                    throw ApiException::conflict('Akun pemilik klaim tidak tersedia.', 'CLAIM_USER_INVALID');
                }

                if ($action === 'reject') {
                    $beforeStatus = $locked->status;

                    $locked->forceFill([
                        'status' => KkClaim::STATUS_REJECTED,
                        'review_notes' => $notes,
                        'reviewed_by' => $actor->getKey(),
                        'reviewed_at' => now(),
                        'active_household_id' => null,
                        'active_claim_hmac' => null,
                    ])->save();

                    $this->audit->write(
                        'kk_claim.rejected',
                        'kk_claims',
                        (int) $locked->getKey(),
                        $actor,
                        (int) $rt->rw_id,
                        (int) $rt->getKey(),
                        ['status' => $beforeStatus],
                        ['status' => $locked->status, 'locks_cleared' => true],
                        $request,
                    );

                    return $locked->refresh();
                }

                if ($action === 'needs_revision') {
                    $beforeStatus = $locked->status;

                    $locked->forceFill([
                        'status' => KkClaim::STATUS_NEEDS_REVISION,
                        'review_notes' => $notes,
                        'reviewed_by' => $actor->getKey(),
                        'reviewed_at' => now(),
                    ])->save();

                    $this->audit->write(
                        'kk_claim.needs_revision',
                        'kk_claims',
                        (int) $locked->getKey(),
                        $actor,
                        (int) $rt->rw_id,
                        (int) $rt->getKey(),
                        ['status' => $beforeStatus],
                        ['status' => $locked->status, 'locks_retained' => true],
                        $request,
                    );

                    return $locked->refresh();
                }

                if ($action !== 'approve') {
                    throw ValidationException::withMessages([
                        'action' => ['Aksi verifikasi tidak dikenal.'],
                    ]);
                }

                if ($user->household_id !== null) {
                    throw ApiException::conflict(
                        'Akun sudah tertaut ke KK lain.',
                        'KK_ALREADY_CLAIMED',
                    );
                }

                if ($locked->claim_type === KkClaim::TYPE_EXISTING) {
                    $household = Household::withTrashed()
                        ->whereKey($locked->requested_household_id)
                        ->lockForUpdate()
                        ->first();

                    if ($household === null || $household->trashed()
                        || (int) $household->rt_id !== (int) $rt->getKey()
                        || (int) $household->rw_id !== (int) $rt->rw_id
                        || $household->kk_number_hmac === null
                        || ! hash_equals((string) $household->kk_number_hmac, (string) $locked->requested_kk_hmac)) {
                        throw ApiException::conflict('Data KK klaim sudah tidak sesuai.', 'CLAIM_DATA_MISMATCH');
                    }

                    $residentExists = Resident::query()
                        ->where('household_id', $household->getKey())
                        ->where('rw_id', $rt->rw_id)
                        ->where('nik_hmac', $locked->claimant_nik_hmac)
                        ->exists();

                    if (! $residentExists) {
                        throw ApiException::conflict('Data NIK klaim sudah tidak sesuai.', 'CLAIM_DATA_MISMATCH');
                    }

                    if (User::withTrashed()->where('household_id', $household->getKey())->whereKeyNot($user->getKey())->exists()) {
                        throw ApiException::conflict('KK sudah memiliki akun utama.', 'KK_ALREADY_CLAIMED');
                    }
                } else {
                    $kkExists = Household::withTrashed()
                        ->where('rw_id', $rt->rw_id)
                        ->where('kk_number_hmac', $locked->requested_kk_hmac)
                        ->exists();

                    $nikExists = Resident::withTrashed()
                        ->where('rw_id', $rt->rw_id)
                        ->where('nik_hmac', $locked->claimant_nik_hmac)
                        ->exists();

                    if ($kkExists || $nikExists) {
                        throw ApiException::conflict('KK atau NIK sudah terdaftar di wilayah ini.', 'KK_ALREADY_CLAIMED');
                    }

                    if ($locked->requested_house_id !== null) {
                        $house = House::query()->find($locked->requested_house_id);

                        if ($house === null || (int) $house->rt_id !== (int) $rt->getKey()) {
                            throw ApiException::conflict('Rumah klaim tidak sesuai RT tujuan.', 'CLAIM_DATA_MISMATCH');
                        }
                    }

                    $household = Household::create([
                        'rw_id' => $rt->rw_id,
                        'rt_id' => $rt->getKey(),
                        'house_id' => $locked->requested_house_id,
                        'kk_number_ciphertext' => $locked->requested_kk_ciphertext,
                        'kk_number_hmac' => $locked->requested_kk_hmac,
                        'household_status' => 'active',
                        'address_override' => $locked->proposed_address,
                    ]);

                    $resident = Resident::create([
                        'rw_id' => $rt->rw_id,
                        'household_id' => $household->getKey(),
                        'nik_ciphertext' => $locked->claimant_nik_ciphertext,
                        'nik_hmac' => $locked->claimant_nik_hmac,
                        'full_name' => $locked->claimant_name,
                        'relationship_to_head' => 'Kepala Keluarga',
                        'resident_status' => 'active',
                        'is_household_head' => true,
                    ]);

                    $household->forceFill(['head_resident_id' => $resident->getKey()])->save();
                }

                $activated = $user->account_status === User::STATUS_PENDING;

                $user->forceFill([
                    'household_id' => $household->getKey(),
                    'account_status' => $activated ? User::STATUS_ACTIVE : $user->account_status,
                ])->save();

                $this->roles->ensureWargaRole($user, $actor);

                $locked->forceFill([
                    'status' => KkClaim::STATUS_APPROVED,
                    'review_notes' => $notes,
                    'reviewed_by' => $actor->getKey(),
                    'reviewed_at' => now(),
                    'approved_household_id' => $household->getKey(),
                ])->save();

                $this->audit->write(
                    'kk_claim.approved',
                    'kk_claims',
                    (int) $locked->getKey(),
                    $actor,
                    (int) $rt->rw_id,
                    (int) $rt->getKey(),
                    ['status' => KkClaim::STATUS_PENDING],
                    [
                        'status' => KkClaim::STATUS_APPROVED,
                        'claim_type' => $locked->claim_type,
                        'household_id' => (int) $household->getKey(),
                        'user_id' => (int) $user->getKey(),
                        'account_activated' => $activated,
                    ],
                    $request,
                );

                return $locked->refresh();
            });
        } catch (QueryException $e) {
            if ($this->isConstraintViolation($e)) {
                throw ApiException::conflict(
                    'Klaim tidak dapat disetujui karena konflik data.',
                    'KK_ALREADY_CLAIMED',
                );
            }

            throw $e;
        }
    }

    private function claimMismatch(): ValidationException
    {
        return ValidationException::withMessages([
            'kk_number' => ['Data KK dan NIK tidak dapat diproses dengan data yang diberikan.'],
        ]);
    }

    private function isConstraintViolation(QueryException $e): bool
    {
        return (string) $e->getCode() === '23000';
    }
}
