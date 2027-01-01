<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\House;
use App\Models\Household;
use App\Models\Resident;
use App\Models\Rt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * CRUD KK dan warga (WRG-01..03) dengan integritas wilayah, kepala keluarga,
 * enkripsi identitas (NIK/KK/HP via IdentityService), dan blind index HMAC.
 */
class PopulationService
{
    public function __construct(
        private readonly IdentityService $identity,
        private readonly AuditService $audit,
        private readonly RegionScopeService $regionScope,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function payloadHousehold(Household $household): array
    {
        $household->loadMissing('headResident');
        $head = $household->headResident;
        $residentsCount = $household->getAttribute('residents_count');

        return [
            'id' => (int) $household->getKey(),
            'rwId' => (int) $household->rw_id,
            'rtId' => (int) $household->rt_id,
            'houseId' => $household->house_id !== null ? (int) $household->house_id : null,
            'maskedKk' => $this->identity->maskCiphertext($household->kk_number_ciphertext),
            'headResidentId' => $household->head_resident_id !== null ? (int) $household->head_resident_id : null,
            'headResident' => $head !== null ? [
                'id' => (int) $head->getKey(),
                'fullName' => $head->full_name,
                'maskedNik' => $this->identity->maskCiphertext($head->nik_ciphertext),
            ] : null,
            'householdStatus' => $household->household_status,
            'addressOverride' => $household->address_override,
            'movedInAt' => $household->moved_in_at?->toDateString(),
            'movedOutAt' => $household->moved_out_at?->toDateString(),
            'notes' => $household->notes,
            'residentsCount' => $residentsCount !== null ? (int) $residentsCount : null,
            'createdAt' => $household->created_at?->toIso8601String(),
            'updatedAt' => $household->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadResident(Resident $resident): array
    {
        $resident->loadMissing('household');
        $household = $resident->household;

        return [
            'id' => (int) $resident->getKey(),
            'rwId' => (int) $resident->rw_id,
            'householdId' => $resident->household_id !== null ? (int) $resident->household_id : null,
            'rtId' => $household !== null ? (int) $household->rt_id : null,
            'maskedNik' => $this->identity->maskCiphertext($resident->nik_ciphertext),
            'maskedPhone' => $this->identity->maskCiphertext($resident->phone_ciphertext),
            'fullName' => $resident->full_name,
            'gender' => $resident->gender,
            'birthPlace' => $resident->birth_place,
            'birthDate' => $resident->birth_date?->toDateString(),
            'maritalStatus' => $resident->marital_status,
            'occupation' => $resident->occupation,
            'relationshipToHead' => $resident->relationship_to_head,
            'residentStatus' => $resident->resident_status,
            'isHouseholdHead' => (bool) $resident->is_household_head,
            'notes' => $resident->notes,
            'createdAt' => $resident->created_at?->toIso8601String(),
            'updatedAt' => $resident->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createHousehold(User $actor, Rt $rt, array $data, Request $request): Household
    {
        $kkIdentity = $this->identity->identity((string) $data['kk_number']);

        return DB::transaction(function () use ($actor, $rt, $data, $request, $kkIdentity): Household {
            $rtLocked = Rt::query()->whereKey($rt->getKey())->lockForUpdate()->first();

            if ($rtLocked === null) {
                throw ApiException::unprocessable('RT tidak ditemukan.');
            }

            $houseId = isset($data['house_id']) && $data['house_id'] !== null ? (int) $data['house_id'] : null;

            if ($houseId !== null) {
                $house = House::query()->find($houseId);

                if ($house === null || (int) $house->rt_id !== (int) $rtLocked->getKey()) {
                    throw ValidationException::withMessages([
                        'house_id' => ['Rumah yang dipilih tidak berada pada RT yang sama.'],
                    ]);
                }
            }

            $this->assertKkUnique((int) $rtLocked->rw_id, $kkIdentity['hmac'], null);

            $household = Household::create([
                'rw_id' => $rtLocked->rw_id,
                'rt_id' => $rtLocked->getKey(),
                'house_id' => $houseId,
                'kk_number_ciphertext' => $kkIdentity['ciphertext'],
                'kk_number_hmac' => $kkIdentity['hmac'],
                'household_status' => isset($data['household_status']) ? (string) $data['household_status'] : 'active',
                'address_override' => $this->nullableString($data['address_override'] ?? null),
                'moved_in_at' => $this->dateOrNull($data['moved_in_at'] ?? null),
                'moved_out_at' => $this->dateOrNull($data['moved_out_at'] ?? null),
                'notes' => $this->nullableString($data['notes'] ?? null),
            ]);

            $this->audit->write(
                'household.created',
                'households',
                (int) $household->getKey(),
                $actor,
                (int) $household->rw_id,
                (int) $household->rt_id,
                [],
                [
                    'household_status' => $household->household_status,
                    'rt_id' => (int) $household->rt_id,
                    'house_id' => $household->house_id !== null ? (int) $household->house_id : null,
                ],
                $request,
            );

            $household->refresh()->load('headResident');
            $household->loadCount('residents');

            return $household;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateHousehold(User $actor, Household $household, array $data, Request $request): Household
    {
        return DB::transaction(function () use ($actor, $household, $data, $request): Household {
            $locked = Household::query()->whereKey($household->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->trashed()) {
                throw ApiException::unprocessable('KK tidak ditemukan.');
            }

            $this->assertHouseholdConsistent($locked);

            $staffWriter = $this->regionScope->canWriteScope(
                $actor,
                (int) $locked->rw_id,
                (int) $locked->rt_id,
            );

            if (! $staffWriter) {
                if ((int) $actor->household_id !== (int) $locked->getKey()) {
                    throw ApiException::forbidden('Anda tidak berwenang mengubah KK ini.');
                }

                $forbidden = array_diff(array_keys($data), ['address_override', 'notes']);

                if ($forbidden !== []) {
                    throw ApiException::forbidden(
                        'Warga hanya dapat mengubah alamat tambahan dan catatan KK sendiri.',
                    );
                }
            }

            if (array_key_exists('house_id', $data) && $data['house_id'] !== null) {
                $house = House::query()->find((int) $data['house_id']);

                if ($house === null || (int) $house->rt_id !== (int) $locked->rt_id) {
                    throw ValidationException::withMessages([
                        'house_id' => ['Rumah yang dipilih tidak berada pada RT yang sama dengan KK.'],
                    ]);
                }
            }

            $updates = [];
            $identityFieldsChanged = [];

            if (array_key_exists('kk_number', $data)) {
                $kkIdentity = $this->identity->identity((string) $data['kk_number']);
                $this->assertKkUnique((int) $locked->rw_id, $kkIdentity['hmac'], (int) $locked->getKey());
                $updates['kk_number_ciphertext'] = $kkIdentity['ciphertext'];
                $updates['kk_number_hmac'] = $kkIdentity['hmac'];

                if ($locked->kk_number_hmac !== $kkIdentity['hmac']) {
                    $identityFieldsChanged[] = 'kk_number';
                }
            }

            foreach (['household_status', 'address_override', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $field === 'household_status'
                        ? (string) $data[$field]
                        : $this->nullableString($data[$field]);
                }
            }

            if (array_key_exists('house_id', $data)) {
                $updates['house_id'] = $data['house_id'] !== null ? (int) $data['house_id'] : null;
            }

            if (array_key_exists('moved_in_at', $data)) {
                $updates['moved_in_at'] = $this->dateOrNull($data['moved_in_at']);
            }

            if (array_key_exists('moved_out_at', $data)) {
                $updates['moved_out_at'] = $this->dateOrNull($data['moved_out_at']);
            }

            $before = [
                'household_status' => $locked->household_status,
                'house_id' => $locked->house_id !== null ? (int) $locked->house_id : null,
                'head_resident_id' => $locked->head_resident_id !== null ? (int) $locked->head_resident_id : null,
            ];

            if ($updates !== []) {
                $locked->fill($updates)->save();
            }

            if (array_key_exists('head_resident_id', $data)) {
                $this->applyHeadChange($locked, $data['head_resident_id']);
            }

            $after = [
                'household_status' => $locked->household_status,
                'house_id' => $locked->house_id !== null ? (int) $locked->house_id : null,
                'head_resident_id' => $locked->head_resident_id !== null ? (int) $locked->head_resident_id : null,
            ];

            if ($identityFieldsChanged !== []) {
                $after['identity_fields_changed'] = $identityFieldsChanged;
            }

            $this->audit->write(
                'household.updated',
                'households',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->rw_id,
                (int) $locked->rt_id,
                $before,
                $after,
                $request,
            );

            $locked->refresh()->load('headResident');
            $locked->loadCount('residents');

            return $locked;
        });
    }

    public function deleteHousehold(User $actor, Household $household, Request $request): void
    {
        DB::transaction(function () use ($actor, $household, $request): void {
            $locked = Household::query()->whereKey($household->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->trashed()) {
                throw ApiException::unprocessable('KK tidak ditemukan.');
            }

            if ($locked->residents()->withTrashed()->exists()) {
                throw ApiException::conflict(
                    'KK tidak dapat dihapus karena masih memiliki data warga.',
                    'HOUSEHOLD_IN_USE',
                );
            }

            $before = [
                'household_status' => $locked->household_status,
                'rt_id' => (int) $locked->rt_id,
            ];

            $this->audit->write(
                'household.deleted',
                'households',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->rw_id,
                (int) $locked->rt_id,
                $before,
                [],
                $request,
            );

            $locked->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createResident(User $actor, Household $household, array $data, Request $request): Resident
    {
        $nikIdentity = $this->identity->identity((string) $data['nik']);
        $phone = $this->encodePhone($data['phone'] ?? null);

        return DB::transaction(function () use ($actor, $household, $data, $request, $nikIdentity, $phone): Resident {
            $householdLocked = Household::query()->whereKey($household->getKey())->lockForUpdate()->first();

            if ($householdLocked === null || $householdLocked->trashed()) {
                throw ApiException::unprocessable('KK tidak ditemukan.');
            }

            $this->assertHouseholdConsistent($householdLocked);

            if (in_array((string) $householdLocked->household_status, ['moved_out', 'archived'], true)) {
                throw ApiException::conflict(
                    'KK sudah tidak aktif untuk penambahan anggota.',
                    'HOUSEHOLD_INACTIVE',
                );
            }

            $this->assertNikUnique((int) $householdLocked->rw_id, $nikIdentity['hmac'], null);

            $isHead = (bool) ($data['is_household_head'] ?? false);
            $initialStatus = isset($data['resident_status']) ? (string) $data['resident_status'] : 'active';

            if ($isHead && in_array($initialStatus, ['moved_out', 'deceased', 'inactive'], true)) {
                throw ValidationException::withMessages([
                    'is_household_head' => ['Kepala keluarga harus berstatus aktif atau tinggal sementara/kontrak.'],
                ]);
            }

            if ($isHead && $householdLocked->head_resident_id !== null) {
                throw ApiException::conflict(
                    'KK sudah memiliki kepala keluarga. Ubah data KK untuk mengganti kepala keluarga.',
                    'HEAD_EXISTS',
                );
            }

            $resident = Resident::create([
                'rw_id' => $householdLocked->rw_id,
                'household_id' => $householdLocked->getKey(),
                'nik_ciphertext' => $nikIdentity['ciphertext'],
                'nik_hmac' => $nikIdentity['hmac'],
                'full_name' => (string) $data['full_name'],
                'gender' => isset($data['gender']) ? (string) $data['gender'] : null,
                'birth_place' => $this->nullableString($data['birth_place'] ?? null),
                'birth_date' => $this->dateOrNull($data['birth_date'] ?? null),
                'marital_status' => $this->nullableString($data['marital_status'] ?? null),
                'occupation' => $this->nullableString($data['occupation'] ?? null),
                'relationship_to_head' => $this->nullableString($data['relationship_to_head'] ?? null),
                'phone_ciphertext' => $phone['ciphertext'] ?? null,
                'phone_hmac' => $phone['hmac'] ?? null,
                'resident_status' => $initialStatus,
                'is_household_head' => $isHead,
                'notes' => $this->nullableString($data['notes'] ?? null),
            ]);

            if ($isHead) {
                $this->makeHead($householdLocked, $resident);
            }

            $this->audit->write(
                'resident.created',
                'residents',
                (int) $resident->getKey(),
                $actor,
                (int) $householdLocked->rw_id,
                (int) $householdLocked->rt_id,
                [],
                [
                    'household_id' => (int) $householdLocked->getKey(),
                    'resident_status' => $resident->resident_status,
                    'is_household_head' => $isHead,
                ],
                $request,
            );

            $resident->refresh()->load('household');

            return $resident;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateResident(User $actor, Resident $resident, array $data, Request $request): Resident
    {
        return DB::transaction(function () use ($actor, $resident, $data, $request): Resident {
            $locked = Resident::query()->whereKey($resident->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->trashed()) {
                throw ApiException::unprocessable('Warga tidak ditemukan.');
            }

            $currentHousehold = Household::query()
                ->whereKey($locked->household_id)
                ->lockForUpdate()
                ->first();

            if ($currentHousehold === null || $currentHousehold->trashed()) {
                throw ApiException::unprocessable('KK warga tidak ditemukan.');
            }

            $this->assertHouseholdConsistent($currentHousehold);

            $staffWriter = $this->regionScope->canWriteScope(
                $actor,
                (int) $locked->rw_id,
                (int) $currentHousehold->rt_id,
            );

            if (! $staffWriter) {
                if ((int) $actor->household_id !== (int) $locked->household_id) {
                    throw ApiException::forbidden('Anda tidak berwenang mengubah warga ini.');
                }

                $forbidden = array_diff(
                    array_keys($data),
                    ['occupation', 'marital_status', 'phone', 'notes'],
                );

                if ($forbidden !== []) {
                    throw ApiException::forbidden(
                        'Warga hanya dapat mengubah pekerjaan, status pernikahan, nomor HP, dan catatan.',
                    );
                }
            }

            $targetHousehold = $currentHousehold;
            $householdChanged = array_key_exists('household_id', $data)
                && (int) $data['household_id'] !== (int) $locked->household_id;

            if ($householdChanged) {
                if (! $staffWriter) {
                    throw ApiException::forbidden('Anda tidak berwenang memindahkan warga antar-KK.');
                }

                if ($this->isHeadOf($locked, $currentHousehold)) {
                    throw ApiException::conflict(
                        'Tetapkan kepala keluarga pengganti sebelum memindahkan kepala keluarga.',
                        'HEAD_REQUIRED',
                    );
                }

                $targetHousehold = Household::query()
                    ->whereKey((int) $data['household_id'])
                    ->lockForUpdate()
                    ->first();

                if (
                    $targetHousehold === null
                    || $targetHousehold->trashed()
                    || (int) $targetHousehold->rw_id !== (int) $locked->rw_id
                ) {
                    throw ValidationException::withMessages([
                        'household_id' => ['KK tujuan tidak valid atau berada di RW yang berbeda.'],
                    ]);
                }

                $this->assertHouseholdConsistent($targetHousehold);

                if (! $this->regionScope->canWriteScope(
                    $actor,
                    (int) $targetHousehold->rw_id,
                    (int) $targetHousehold->rt_id,
                )) {
                    throw ApiException::forbidden('Anda tidak berwenang memindahkan warga ke KK di RT ini.');
                }

                if (in_array((string) $targetHousehold->household_status, ['moved_out', 'archived'], true)) {
                    throw ApiException::conflict(
                        'KK tujuan sudah tidak aktif.',
                        'HOUSEHOLD_INACTIVE',
                    );
                }
            }

            $wasHead = $this->isHeadOf($locked, $currentHousehold);

            if (
                array_key_exists('resident_status', $data)
                && in_array((string) $data['resident_status'], ['moved_out', 'deceased', 'inactive'], true)
                && $wasHead
            ) {
                throw ApiException::conflict(
                    'Tetapkan kepala keluarga pengganti sebelum mengubah status kepala keluarga.',
                    'HEAD_REQUIRED',
                );
            }

            $updates = [];
            $identityFieldsChanged = [];

            if (array_key_exists('nik', $data)) {
                if ($data['nik'] === null) {
                    $updates['nik_ciphertext'] = null;
                    $updates['nik_hmac'] = null;

                    if ($locked->nik_hmac !== null) {
                        $identityFieldsChanged[] = 'nik';
                    }
                } else {
                    $nikIdentity = $this->identity->identity((string) $data['nik']);
                    $this->assertNikUnique((int) $locked->rw_id, $nikIdentity['hmac'], (int) $locked->getKey());
                    $updates['nik_ciphertext'] = $nikIdentity['ciphertext'];
                    $updates['nik_hmac'] = $nikIdentity['hmac'];

                    if ($locked->nik_hmac !== $nikIdentity['hmac']) {
                        $identityFieldsChanged[] = 'nik';
                    }
                }
            }

            if (array_key_exists('phone', $data)) {
                $phone = $this->encodePhone($data['phone']);
                $newPhoneHmac = $phone === null ? null : $phone['hmac'];

                if ($phone === null) {
                    $updates['phone_ciphertext'] = null;
                    $updates['phone_hmac'] = null;
                } else {
                    $updates['phone_ciphertext'] = $phone['ciphertext'];
                    $updates['phone_hmac'] = $phone['hmac'];
                }

                if ($locked->phone_hmac !== $newPhoneHmac) {
                    $identityFieldsChanged[] = 'phone';
                }
            }

            foreach ([
                'full_name',
                'gender',
                'birth_place',
                'birth_date',
                'marital_status',
                'occupation',
                'relationship_to_head',
                'resident_status',
                'notes',
            ] as $field) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }

                $value = $data[$field];

                if ($field === 'birth_date') {
                    $value = $this->dateOrNull($value);
                } elseif ($field === 'full_name' || $field === 'resident_status' || $field === 'gender') {
                    $value = $value !== null ? (string) $value : $value;
                } else {
                    $value = $this->nullableString($value);
                }

                $updates[$field] = $value;
            }

            if ($householdChanged) {
                $updates['household_id'] = (int) $targetHousehold->getKey();
                $updates['rw_id'] = (int) $targetHousehold->rw_id;
            }

            $desiredHead = array_key_exists('is_household_head', $data)
                ? (bool) $data['is_household_head']
                : (bool) $locked->is_household_head;

            if (array_key_exists('is_household_head', $data) && ! $desiredHead && $wasHead) {
                throw ApiException::conflict(
                    'Kepala keluarga harus tetap dijaga; tetapkan pengganti melalui data kepala keluarga baru.',
                    'HEAD_REQUIRED',
                );
            }

            $resultingStatus = array_key_exists('resident_status', $data)
                ? (string) $data['resident_status']
                : (string) $locked->resident_status;

            if ($desiredHead && in_array($resultingStatus, ['moved_out', 'deceased', 'inactive'], true)) {
                throw ValidationException::withMessages([
                    'is_household_head' => ['Kepala keluarga harus berstatus aktif atau tinggal sementara/kontrak.'],
                ]);
            }

            $before = [
                'household_id' => (int) $locked->household_id,
                'resident_status' => $locked->resident_status,
                'is_household_head' => (bool) $locked->is_household_head,
            ];

            if ($updates !== []) {
                $locked->fill($updates)->save();
            }

            if (array_key_exists('is_household_head', $data)) {
                if ($desiredHead) {
                    $this->makeHead($targetHousehold, $locked);
                } else {
                    $locked->forceFill(['is_household_head' => false])->save();

                    if ((int) $targetHousehold->head_resident_id === (int) $locked->getKey()) {
                        $targetHousehold->forceFill(['head_resident_id' => null])->save();
                    }
                }
            }

            $after = [
                'household_id' => $locked->household_id !== null ? (int) $locked->household_id : null,
                'resident_status' => $locked->resident_status,
                'is_household_head' => (bool) $locked->is_household_head,
            ];

            if ($identityFieldsChanged !== []) {
                $after['identity_fields_changed'] = array_values(array_unique($identityFieldsChanged));
            }

            $this->audit->write(
                'resident.updated',
                'residents',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->rw_id,
                (int) $targetHousehold->rt_id,
                $before,
                $after,
                $request,
            );

            $locked->refresh()->load('household');

            return $locked;
        });
    }

    public function deleteResident(User $actor, Resident $resident, Request $request): void
    {
        DB::transaction(function () use ($actor, $resident, $request): void {
            $locked = Resident::query()->whereKey($resident->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->trashed()) {
                throw ApiException::unprocessable('Warga tidak ditemukan.');
            }

            $household = Household::query()->whereKey($locked->household_id)->first();

            if ($household === null) {
                throw ApiException::unprocessable('KK warga tidak ditemukan.');
            }

            if ($this->isHeadOf($locked, $household)) {
                throw ApiException::conflict(
                    'Kepala keluarga tidak dapat dihapus; tetapkan kepala keluarga pengganti terlebih dahulu.',
                    'HEAD_REQUIRED',
                );
            }

            if ($locked->events()->exists() || $locked->documents()->exists()) {
                throw ApiException::conflict(
                    'Warga yang memiliki riwayat peristiwa atau dokumen tidak dapat dihapus.',
                    'RESIDENT_HISTORY_EXISTS',
                );
            }

            $before = [
                'household_id' => (int) $locked->household_id,
                'resident_status' => $locked->resident_status,
            ];

            $this->audit->write(
                'resident.deleted',
                'residents',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->rw_id,
                (int) $household->rt_id,
                $before,
                [],
                $request,
            );

            $locked->delete();
        });
    }

    private function applyHeadChange(Household $household, mixed $headResidentId): void
    {
        if ($headResidentId === null || $headResidentId === '') {
            Resident::query()
                ->where('household_id', $household->getKey())
                ->where('is_household_head', true)
                ->update(['is_household_head' => false]);

            $household->forceFill(['head_resident_id' => null])->save();

            return;
        }

        $resident = Resident::query()
            ->whereKey((int) $headResidentId)
            ->where('household_id', $household->getKey())
            ->lockForUpdate()
            ->first();

        if ($resident === null) {
            throw ValidationException::withMessages([
                'head_resident_id' => ['Kepala keluarga harus merupakan anggota KK ini.'],
            ]);
        }

        if (in_array((string) $resident->resident_status, ['moved_out', 'deceased', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'head_resident_id' => ['Kepala keluarga harus anggota yang masih aktif.'],
            ]);
        }

        $this->makeHead($household, $resident);
    }

    private function makeHead(Household $household, Resident $resident): void
    {
        Resident::query()
            ->where('household_id', $household->getKey())
            ->whereKeyNot($resident->getKey())
            ->where('is_household_head', true)
            ->update(['is_household_head' => false]);

        $resident->forceFill(['is_household_head' => true])->save();
        $household->forceFill(['head_resident_id' => $resident->getKey()])->save();
    }

    private function isHeadOf(Resident $resident, Household $household): bool
    {
        if ((bool) $resident->is_household_head) {
            return true;
        }

        return $household->head_resident_id !== null
            && (int) $household->head_resident_id === (int) $resident->getKey();
    }

    private function assertHouseholdConsistent(Household $household): void
    {
        $rtExists = Rt::query()
            ->whereKey($household->rt_id)
            ->where('rw_id', $household->rw_id)
            ->exists();

        if (! $rtExists) {
            throw ApiException::unprocessable(
                'Data KK tidak konsisten dengan wilayah RT/RW.',
                ['rt_id' => ['RT KK tidak berada pada RW yang sama.']],
                'INCONSISTENT_SCOPE',
            );
        }
    }

    private function assertKkUnique(int $rwId, string $hmac, ?int $ignoreId): void
    {
        $query = Household::withTrashed()
            ->where('rw_id', $rwId)
            ->where('kk_number_hmac', $hmac);

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        if ($query->exists()) {
            throw ApiException::conflict('Nomor KK sudah terdaftar di RW ini.', 'DUPLICATE_KK');
        }
    }

    private function assertNikUnique(int $rwId, string $hmac, ?int $ignoreId): void
    {
        $query = Resident::withTrashed()
            ->where('rw_id', $rwId)
            ->where('nik_hmac', $hmac);

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        if ($query->exists()) {
            throw ApiException::conflict('NIK sudah terdaftar di RW ini.', 'DUPLICATE_NIK');
        }
    }

    /**
     * @return array{normalized: string, ciphertext: string, hmac: string}|null
     */
    private function encodePhone(mixed $value): ?array
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages([
                'phone' => ['Format nomor HP tidak valid.'],
            ]);
        }

        try {
            $encoded = $this->identity->phone($value);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'phone' => ['Format nomor HP tidak valid.'],
            ]);
        }

        return [
            'normalized' => $encoded['normalized'],
            'ciphertext' => $encoded['ciphertext'],
            'hmac' => $encoded['hmac'],
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function dateOrNull(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
