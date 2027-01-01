<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Household;
use App\Models\Resident;
use App\Models\ResidentEvent;
use App\Models\Rt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Peristiwa warga (WRG-06/07/08): kelahiran, kematian, pindah masuk/keluar.
 *
 * - Histori peristiwa tidak pernah diubah/dihapus.
 * - Kepala keluarga pengganti wajib ditetapkan sebelum kematian/pindah keluar
 *   kepala keluarga (mencegah kepemilikan akun KK menjadi tidak konsisten).
 * - Peristiwa kelahiran menambah anggota baru; pindah masuk mencatat asal dan
 *   menautkan anggota baru/eksisting; pindah keluar memperbarui status dan
 *   alamat tujuan.
 * - Tidak ada logika tagihan Phase 2 di service ini.
 */
class ResidentEventService
{
    public function __construct(
        private readonly PopulationService $population,
        private readonly IdentityService $identity,
        private readonly AuditService $audit,
        private readonly RegionScopeService $regionScope,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(ResidentEvent $event): array
    {
        $event->loadMissing(['resident', 'destinationRt', 'recorder']);

        $resident = $event->resident;

        return [
            'id' => (int) $event->getKey(),
            'residentId' => (int) $event->resident_id,
            'eventType' => $event->event_type,
            'eventDate' => $event->event_date?->toDateString(),
            'originAddress' => $event->origin_address,
            'destinationAddress' => $event->destination_address,
            'destinationRtId' => $event->destination_rt_id !== null ? (int) $event->destination_rt_id : null,
            'destinationRt' => $event->destinationRt !== null ? [
                'id' => (int) $event->destinationRt->getKey(),
                'rtNumber' => $event->destinationRt->rt_number,
            ] : null,
            'notes' => $event->notes,
            'recordedBy' => $event->recorded_by !== null ? (int) $event->recorded_by : null,
            'recorderName' => $event->recorder?->username,
            'createdAt' => $event->created_at?->toIso8601String(),
            'resident' => $resident !== null ? [
                'id' => (int) $resident->getKey(),
                'fullName' => $resident->full_name,
                'maskedNik' => $this->identity->maskCiphertext($resident->nik_ciphertext),
                'residentStatus' => $resident->resident_status,
                'householdId' => $resident->household_id !== null ? (int) $resident->household_id : null,
            ] : null,
        ];
    }

    /**
     * Catat peristiwa pada satu KK.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, Household $household, array $data, Request $request): ResidentEvent
    {
        return DB::transaction(function () use ($actor, $household, $data, $request): ResidentEvent {
            $householdLocked = Household::query()->whereKey($household->getKey())->lockForUpdate()->first();

            if ($householdLocked === null || $householdLocked->trashed()) {
                throw ApiException::unprocessable('KK tidak ditemukan.');
            }

            $this->assertHouseholdConsistent($householdLocked);

            $type = (string) $data['event_type'];
            $eventDate = $this->dateString((string) $data['event_date']);

            return match ($type) {
                'birth' => $this->recordBirth($actor, $householdLocked, $data, $eventDate, $request),
                'death' => $this->recordDeath($actor, $householdLocked, $data, $eventDate, $request),
                'move_in' => $this->recordMoveIn($actor, $householdLocked, $data, $eventDate, $request),
                'move_out' => $this->recordMoveOut($actor, $householdLocked, $data, $eventDate, $request),
                default => throw ValidationException::withMessages([
                    'event_type' => ['Jenis peristiwa tidak dikenal.'],
                ]),
            };
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordBirth(
        User $actor,
        Household $household,
        array $data,
        string $eventDate,
        Request $request,
    ): ResidentEvent {
        if (in_array((string) $household->household_status, ['moved_out', 'archived'], true)) {
            throw ApiException::conflict(
                'KK sudah tidak aktif untuk pencatatan kelahiran.',
                'HOUSEHOLD_INACTIVE',
            );
        }

        $newResident = $data['new_resident'] ?? null;

        if (! is_array($newResident)) {
            throw ValidationException::withMessages([
                'new_resident' => ['Data anggota baru wajib diisi untuk peristiwa kelahiran.'],
            ]);
        }

        $residentData = $newResident;
        $residentData['resident_status'] = $residentData['resident_status']
            ?? 'active';
        $this->assertNewResidentStatusAllowed($residentData);
        $residentData['is_household_head'] = (bool) ($residentData['is_household_head'] ?? false);
        $this->assertNewResidentHeadAllowed($household, $residentData);

        $resident = $this->population->createResident($actor, $household, $residentData, $request);

        $event = $this->storeEvent($actor, $resident, [
            'event_type' => 'birth',
            'event_date' => $eventDate,
            'origin_address' => null,
            'destination_address' => null,
            'destination_rt_id' => null,
            'notes' => $this->nullableString($data['notes'] ?? null),
        ]);

        $this->audit->write(
            'resident_event.birth_recorded',
            'resident_events',
            (int) $event->getKey(),
            $actor,
            (int) $household->rw_id,
            (int) $household->rt_id,
            [],
            [
                'resident_id' => (int) $resident->getKey(),
                'household_id' => (int) $household->getKey(),
                'event_date' => $eventDate,
            ],
            $request,
        );

        return $event;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordDeath(
        User $actor,
        Household $household,
        array $data,
        string $eventDate,
        Request $request,
    ): ResidentEvent {
        $resident = $this->targetResident($household, $data['resident_id'] ?? null);
        $this->assertCanTransition($resident, 'death');
        $previousStatus = (string) $resident->resident_status;

        $replacement = $this->replacementHeadIfNeeded($household, $resident, $data, $eventDate);

        if ($replacement !== null) {
            $this->makeHead($household, $replacement);
            $this->audit->write(
                'household.head_replaced',
                'households',
                (int) $household->getKey(),
                $actor,
                (int) $household->rw_id,
                (int) $household->rt_id,
                ['head_resident_id' => (int) $resident->getKey()],
                ['head_resident_id' => (int) $replacement->getKey()],
                $request,
            );
        }

        $resident->forceFill(['resident_status' => 'deceased'])->save();

        $event = $this->storeEvent($actor, $resident, [
            'event_type' => 'death',
            'event_date' => $eventDate,
            'origin_address' => null,
            'destination_address' => null,
            'destination_rt_id' => null,
            'notes' => $this->nullableString($data['notes'] ?? null),
        ]);

        $this->audit->write(
            'resident_event.death_recorded',
            'resident_events',
            (int) $event->getKey(),
            $actor,
            (int) $household->rw_id,
            (int) $household->rt_id,
            ['resident_id' => (int) $resident->getKey(), 'resident_status' => $previousStatus],
            [
                'resident_id' => (int) $resident->getKey(),
                'household_id' => (int) $household->getKey(),
                'resident_status' => 'deceased',
                'event_date' => $eventDate,
                'replacement_head_resident_id' => $replacement !== null ? (int) $replacement->getKey() : null,
            ],
            $request,
        );

        return $event;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordMoveIn(
        User $actor,
        Household $household,
        array $data,
        string $eventDate,
        Request $request,
    ): ResidentEvent {
        if (in_array((string) $household->household_status, ['moved_out', 'archived'], true)) {
            throw ApiException::conflict(
                'KK tujuan sudah tidak aktif untuk pindah masuk.',
                'HOUSEHOLD_INACTIVE',
            );
        }

        $originAddress = $this->nullableString($data['origin_address'] ?? null);

        if ($originAddress === null) {
            throw ValidationException::withMessages([
                'origin_address' => ['Alamat asal wajib diisi untuk pindah masuk.'],
            ]);
        }

        $residentId = $data['resident_id'] ?? null;
        $newResident = $data['new_resident'] ?? null;

        if ($residentId !== null && $residentId !== '') {
            $resident = Resident::query()
                ->whereKey((int) $residentId)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if ($resident === null || (int) $resident->rw_id !== (int) $household->rw_id) {
                throw ValidationException::withMessages([
                    'resident_id' => ['Warga yang dipilih tidak ditemukan pada RW ini.'],
                ]);
            }

            if ((int) $resident->household_id === (int) $household->getKey()) {
                throw ApiException::conflict(
                    'Warga sudah terdaftar pada KK ini.',
                    'RESIDENT_ALREADY_IN_HOUSEHOLD',
                );
            }

            if (in_array((string) $resident->resident_status, ['deceased'], true)) {
                throw ApiException::conflict(
                    'Warga berstatus meninggal tidak dapat dipindahkan masuk.',
                    'RESIDENT_STATUS_INVALID',
                );
            }

            $previousHousehold = $resident->household_id !== null
                ? Household::query()->whereKey($resident->household_id)->lockForUpdate()->first()
                : null;

            if ($previousHousehold !== null) {
                $this->assertHouseholdConsistent($previousHousehold);

                if (! $this->regionScope->canWriteScope(
                    $actor,
                    (int) $previousHousehold->rw_id,
                    (int) $previousHousehold->rt_id,
                )) {
                    throw ApiException::forbidden(
                        'Anda tidak berwenang memindahkan warga dari KK di RT lain.',
                    );
                }
            }

            $isHeadOfPrevious = (bool) $resident->is_household_head
                || (
                    $previousHousehold !== null
                    && $previousHousehold->head_resident_id !== null
                    && (int) $previousHousehold->head_resident_id === (int) $resident->getKey()
                );

            if ($isHeadOfPrevious) {
                throw ApiException::conflict(
                    'Tetapkan kepala keluarga pengganti pada KK asal sebelum memindahkan kepala keluarga.',
                    'HEAD_REQUIRED',
                );
            }

            $resident->forceFill([
                'household_id' => $household->getKey(),
                'rw_id' => $household->rw_id,
                'resident_status' => 'active',
                'is_household_head' => false,
            ])->save();

            if ($previousHousehold !== null && $previousHousehold->head_resident_id !== null
                && (int) $previousHousehold->head_resident_id === (int) $resident->getKey()) {
                $previousHousehold->forceFill(['head_resident_id' => null])->save();
            }
        } elseif (is_array($newResident) && $newResident !== []) {
            $residentData = $newResident;
            $residentData['resident_status'] = $residentData['resident_status'] ?? 'active';
            $this->assertNewResidentStatusAllowed($residentData);
            $residentData['is_household_head'] = (bool) ($residentData['is_household_head'] ?? false);
            $this->assertNewResidentHeadAllowed($household, $residentData);

            $resident = $this->population->createResident($actor, $household, $residentData, $request);
        } else {
            throw ValidationException::withMessages([
                'resident_id' => ['Pilih warga yang sudah terdata atau isi data warga baru untuk pindah masuk.'],
            ]);
        }

        $destinationRtId = isset($data['destination_rt_id']) && $data['destination_rt_id'] !== null
            ? (int) $data['destination_rt_id']
            : null;

        if ($destinationRtId !== null) {
            $this->assertDestinationRt($destinationRtId, (int) $household->rw_id);
        }

        $event = $this->storeEvent($actor, $resident, [
            'event_type' => 'move_in',
            'event_date' => $eventDate,
            'origin_address' => $originAddress,
            'destination_address' => $this->nullableString($data['destination_address'] ?? null),
            'destination_rt_id' => $destinationRtId,
            'notes' => $this->nullableString($data['notes'] ?? null),
        ]);

        $this->audit->write(
            'resident_event.move_in_recorded',
            'resident_events',
            (int) $event->getKey(),
            $actor,
            (int) $household->rw_id,
            (int) $household->rt_id,
            [],
            [
                'resident_id' => (int) $resident->getKey(),
                'household_id' => (int) $household->getKey(),
                'event_date' => $eventDate,
                'origin_address_recorded' => true,
            ],
            $request,
        );

        return $event;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordMoveOut(
        User $actor,
        Household $household,
        array $data,
        string $eventDate,
        Request $request,
    ): ResidentEvent {
        $resident = $this->targetResident($household, $data['resident_id'] ?? null);
        $this->assertCanTransition($resident, 'move_out');
        $previousStatus = (string) $resident->resident_status;

        $destinationAddress = $this->nullableString($data['destination_address'] ?? null);

        if ($this->isHeadOfHousehold($resident, $household)) {
            $replacementId = $data['replacement_head_resident_id'] ?? null;

            if ($replacementId === null || $replacementId === '') {
                throw ApiException::conflict(
                    'Tetapkan kepala keluarga pengganti sebelum mencatat peristiwa kepala keluarga.',
                    'HEAD_REPLACEMENT_REQUIRED',
                );
            }
        }

        if ($destinationAddress === null) {
            throw ValidationException::withMessages([
                'destination_address' => ['Alamat tujuan wajib diisi untuk pindah keluar.'],
            ]);
        }

        $destinationRtId = isset($data['destination_rt_id']) && $data['destination_rt_id'] !== null
            ? (int) $data['destination_rt_id']
            : null;

        if ($destinationRtId !== null) {
            $this->assertDestinationRt($destinationRtId, (int) $household->rw_id);
        }

        $replacement = $this->replacementHeadIfNeeded($household, $resident, $data, $eventDate);

        if ($replacement !== null) {
            $this->makeHead($household, $replacement);
            $this->audit->write(
                'household.head_replaced',
                'households',
                (int) $household->getKey(),
                $actor,
                (int) $household->rw_id,
                (int) $household->rt_id,
                ['head_resident_id' => (int) $resident->getKey()],
                ['head_resident_id' => (int) $replacement->getKey()],
                $request,
            );
        }

        $resident->forceFill([
            'resident_status' => 'moved_out',
            'is_household_head' => false,
        ])->save();

        $remainingActive = Resident::query()
            ->where('household_id', $household->getKey())
            ->whereNull('deleted_at')
            ->where('resident_status', '!=', 'moved_out')
            ->where('resident_status', '!=', 'deceased')
            ->where('resident_status', '!=', 'inactive')
            ->exists();

        if (! $remainingActive && $household->household_status === 'active') {
            $household->forceFill([
                'household_status' => 'moved_out',
                'moved_out_at' => $eventDate,
            ])->save();
        }

        $event = $this->storeEvent($actor, $resident, [
            'event_type' => 'move_out',
            'event_date' => $eventDate,
            'origin_address' => null,
            'destination_address' => $destinationAddress,
            'destination_rt_id' => $destinationRtId,
            'notes' => $this->nullableString($data['notes'] ?? null),
        ]);

        $this->audit->write(
            'resident_event.move_out_recorded',
            'resident_events',
            (int) $event->getKey(),
            $actor,
            (int) $household->rw_id,
            (int) $household->rt_id,
            ['resident_id' => (int) $resident->getKey(), 'resident_status' => $previousStatus],
            [
                'resident_id' => (int) $resident->getKey(),
                'household_id' => (int) $household->getKey(),
                'resident_status' => 'moved_out',
                'event_date' => $eventDate,
                'destination_address_recorded' => true,
                'replacement_head_resident_id' => $replacement !== null ? (int) $replacement->getKey() : null,
            ],
            $request,
        );

        return $event;
    }

    private function targetResident(Household $household, mixed $residentId): Resident
    {
        if ($residentId === null || $residentId === '') {
            throw ValidationException::withMessages([
                'resident_id' => ['Warga target wajib dipilih.'],
            ]);
        }

        $resident = Resident::query()
            ->whereKey((int) $residentId)
            ->where('household_id', $household->getKey())
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->first();

        if ($resident === null) {
            throw ValidationException::withMessages([
                'resident_id' => ['Warga target harus merupakan anggota KK ini.'],
            ]);
        }

        return $resident;
    }

    private function assertCanTransition(Resident $resident, string $type): void
    {
        if ($type === 'death' && $resident->resident_status === 'deceased') {
            throw ApiException::conflict('Warga sudah berstatus meninggal.', 'RESIDENT_STATUS_INVALID');
        }

        if ($type === 'move_out' && in_array((string) $resident->resident_status, ['moved_out', 'deceased', 'inactive'], true)) {
            throw ApiException::conflict('Status warga tidak dapat dipindahkan keluar.', 'RESIDENT_STATUS_INVALID');
        }
    }

    private function isHeadOfHousehold(Resident $resident, Household $household): bool
    {
        return (bool) $resident->is_household_head
            || ($household->head_resident_id !== null
                && (int) $household->head_resident_id === (int) $resident->getKey());
    }

    /**
     * @param  array<string, mixed>  $residentData
     */
    private function assertNewResidentStatusAllowed(array $residentData): void
    {
        $status = (string) ($residentData['resident_status'] ?? 'active');

        if (! in_array($status, ['active', 'temporary', 'contract'], true)) {
            throw ValidationException::withMessages([
                'new_resident.resident_status' => ['Anggota baru harus berstatus aktif, tinggal sementara, atau kontrak.'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $residentData
     */
    private function assertNewResidentHeadAllowed(Household $household, array $residentData): void
    {
        if (! (bool) ($residentData['is_household_head'] ?? false)) {
            return;
        }

        if ($household->head_resident_id !== null) {
            throw ValidationException::withMessages([
                'new_resident.is_household_head' => ['KK sudah memiliki kepala keluarga.'],
            ]);
        }
    }

    /**
     * Jika warga target adalah kepala keluarga, wajib ada pengganti aktif dari
     * KK yang sama sebelum status warga diubah.
     *
     * @param  array<string, mixed>  $data
     */
    private function replacementHeadIfNeeded(
        Household $household,
        Resident $target,
        array $data,
        string $eventDate,
    ): ?Resident {
        $isHead = (bool) $target->is_household_head
            || ($household->head_resident_id !== null && (int) $household->head_resident_id === (int) $target->getKey());

        $replacementId = $data['replacement_head_resident_id'] ?? null;

        if (! $isHead) {
            if ($replacementId !== null && $replacementId !== '') {
                throw ValidationException::withMessages([
                    'replacement_head_resident_id' => ['Pengganti kepala keluarga hanya dipilih saat kepala keluarga meninggal atau pindah keluar.'],
                ]);
            }

            return null;
        }

        if ($replacementId === null || $replacementId === '') {
            throw ApiException::conflict(
                'Tetapkan kepala keluarga pengganti sebelum mencatat peristiwa kepala keluarga.',
                'HEAD_REPLACEMENT_REQUIRED',
            );
        }

        if ((int) $replacementId === (int) $target->getKey()) {
            throw ValidationException::withMessages([
                'replacement_head_resident_id' => ['Pengganti kepala keluarga harus warga lain dalam KK yang sama.'],
            ]);
        }

        $replacement = Resident::query()
            ->whereKey((int) $replacementId)
            ->where('household_id', $household->getKey())
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->first();

        if ($replacement === null) {
            throw ValidationException::withMessages([
                'replacement_head_resident_id' => ['Pengganti kepala keluarga harus merupakan anggota KK ini.'],
            ]);
        }

        if (in_array((string) $replacement->resident_status, ['moved_out', 'deceased', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'replacement_head_resident_id' => ['Pengganti kepala keluarga harus anggota yang masih aktif.'],
            ]);
        }

        return $replacement;
    }

    private function makeHead(Household $household, Resident $newHead): void
    {
        Resident::query()
            ->where('household_id', $household->getKey())
            ->whereKeyNot($newHead->getKey())
            ->where('is_household_head', true)
            ->update(['is_household_head' => false]);

        $newHead->forceFill(['is_household_head' => true])->save();
        $household->forceFill(['head_resident_id' => $newHead->getKey()])->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function storeEvent(User $actor, Resident $resident, array $attributes): ResidentEvent
    {
        $event = ResidentEvent::create(array_merge($attributes, [
            'resident_id' => $resident->getKey(),
            'recorded_by' => $actor->getKey(),
        ]));

        return $event->refresh()->load(['resident', 'destinationRt', 'recorder']);
    }

    private function assertHouseholdConsistent(Household $household): void
    {
        $exists = Rt::query()
            ->whereKey($household->rt_id)
            ->where('rw_id', $household->rw_id)
            ->exists();

        if (! $exists) {
            throw ApiException::unprocessable('Data KK tidak konsisten dengan wilayah RT/RW.', [], 'INCONSISTENT_SCOPE');
        }
    }

    private function assertDestinationRt(int $rtId, int $rwId): void
    {
        $exists = Rt::query()
            ->whereKey($rtId)
            ->where('rw_id', $rwId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'destination_rt_id' => ['RT tujuan tidak berada pada RW yang sama.'],
            ]);
        }
    }

    private function dateString(string $value): string
    {
        return substr(trim($value), 0, 10);
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
