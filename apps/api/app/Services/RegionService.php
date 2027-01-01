<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\House;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * CRUD wilayah dasar: profil RW (baca/ubah), RT, dan rumah (WRG-01).
 *
 * Semua aturan konsistensi (RT di bawah RW yang sama, kode rumah unik per RT,
 * RT/rumah tidak dapat dihapus selama masih dipakai) ditegakkan di service
 * dalam transaksi. Identitas warga tidak disentuh di service ini.
 */
class RegionService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * @return array<string, mixed>
     */
    public function payloadRw(Rw $rw, bool $ringkas = false): array
    {
        $base = [
            'id' => (int) $rw->getKey(),
            'code' => $rw->code,
            'name' => $rw->name,
            'villageName' => $rw->village_name,
            'subdistrictName' => $rw->subdistrict_name,
            'regencyName' => $rw->regency_name,
            'provinceName' => $rw->province_name,
            'isActive' => (bool) $rw->is_active,
            'ringkas' => $ringkas,
        ];

        if ($ringkas) {
            return $base;
        }

        return array_merge($base, [
            'address' => $rw->address,
            'phone' => $rw->phone,
            'email' => $rw->email,
            'logoFileId' => $rw->logo_file_id !== null ? (int) $rw->logo_file_id : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRw(User $actor, Rw $rw, array $data, Request $request): Rw
    {
        return DB::transaction(function () use ($actor, $rw, $data, $request): Rw {
            $locked = Rw::query()->whereKey($rw->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('Profil RW tidak ditemukan.');
            }

            if (isset($data['code']) && $data['code'] !== $locked->code) {
                $exists = Rw::query()
                    ->where('code', (string) $data['code'])
                    ->whereKeyNot($locked->getKey())
                    ->exists();

                if ($exists) {
                    throw ApiException::conflict('Kode RW sudah digunakan.', 'DUPLICATE_RW_CODE');
                }
            }

            $before = [
                'code' => $locked->code,
                'name' => $locked->name,
            ];

            $updates = [];

            foreach (['code', 'name', 'village_name', 'subdistrict_name', 'regency_name', 'province_name', 'address', 'phone', 'email'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $data[$field];
                }
            }

            if ($updates !== []) {
                $locked->fill($updates)->save();
            }

            $this->audit->write(
                'rw_profile.updated',
                'rws',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->getKey(),
                null,
                $before,
                [
                    'code' => $locked->code,
                    'name' => $locked->name,
                ],
                $request,
            );

            return $locked->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadRt(Rt $rt, bool $ringkas = false): array
    {
        $base = [
            'id' => (int) $rt->getKey(),
            'rwId' => (int) $rt->rw_id,
            'rtNumber' => $rt->rt_number,
            'name' => $rt->name,
            'isActive' => (bool) $rt->is_active,
            'ringkas' => $ringkas,
        ];

        if ($ringkas) {
            return $base;
        }

        return array_merge($base, [
            'addressDescription' => $rt->address_description,
            'housesCount' => $rt->getAttribute('houses_count') !== null ? (int) $rt->getAttribute('houses_count') : null,
            'householdsCount' => $rt->getAttribute('households_count') !== null ? (int) $rt->getAttribute('households_count') : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRt(User $actor, Rw $rw, array $data, Request $request): Rt
    {
        return DB::transaction(function () use ($actor, $rw, $data, $request): Rt {
            $number = (string) $data['rt_number'];

            $exists = Rt::query()
                ->where('rw_id', $rw->getKey())
                ->where('rt_number', $number)
                ->exists();

            if ($exists) {
                throw ApiException::conflict('Nomor RT sudah terdaftar pada RW ini.', 'DUPLICATE_RT');
            }

            $rt = Rt::create([
                'rw_id' => $rw->getKey(),
                'rt_number' => $number,
                'name' => isset($data['name']) && $data['name'] !== null ? (string) $data['name'] : null,
                'address_description' => isset($data['address_description']) && $data['address_description'] !== null
                    ? (string) $data['address_description']
                    : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            $this->audit->write(
                'rt.created',
                'rts',
                (int) $rt->getKey(),
                $actor,
                (int) $rw->getKey(),
                (int) $rt->getKey(),
                [],
                [
                    'rt_number' => $rt->rt_number,
                    'is_active' => (bool) $rt->is_active,
                ],
                $request,
            );

            return $rt->refresh()->loadCount(['houses', 'households']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRt(User $actor, Rt $rt, array $data, Request $request): Rt
    {
        return DB::transaction(function () use ($actor, $rt, $data, $request): Rt {
            $locked = Rt::query()->whereKey($rt->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('RT tidak ditemukan.');
            }

            if (isset($data['rt_number']) && $data['rt_number'] !== $locked->rt_number) {
                $exists = Rt::query()
                    ->where('rw_id', $locked->rw_id)
                    ->where('rt_number', (string) $data['rt_number'])
                    ->whereKeyNot($locked->getKey())
                    ->exists();

                if ($exists) {
                    throw ApiException::conflict('Nomor RT sudah terdaftar pada RW ini.', 'DUPLICATE_RT');
                }
            }

            $before = [
                'rt_number' => $locked->rt_number,
                'is_active' => (bool) $locked->is_active,
            ];

            $updates = [];

            foreach (['rt_number', 'name', 'address_description', 'is_active'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $data[$field];
                }
            }

            if ($updates !== []) {
                $locked->fill($updates)->save();
            }

            $this->audit->write(
                'rt.updated',
                'rts',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->rw_id,
                (int) $locked->getKey(),
                $before,
                [
                    'rt_number' => $locked->rt_number,
                    'is_active' => (bool) $locked->is_active,
                ],
                $request,
            );

            return $locked->refresh()->loadCount(['houses', 'households']);
        });
    }

    public function deleteRt(User $actor, Rt $rt, Request $request): void
    {
        DB::transaction(function () use ($actor, $rt, $request): void {
            $locked = Rt::query()->whereKey($rt->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('RT tidak ditemukan.');
            }

            if ($locked->houses()->exists() || $locked->households()->withTrashed()->exists()) {
                throw ApiException::conflict(
                    'RT tidak dapat dihapus karena masih memiliki data rumah atau KK.',
                    'RT_IN_USE',
                );
            }

            $this->audit->write(
                'rt.deleted',
                'rts',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->rw_id,
                null,
                [
                    'rt_number' => $locked->rt_number,
                    'name' => $locked->name,
                ],
                [],
                $request,
            );

            $locked->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadHouse(House $house): array
    {
        return [
            'id' => (int) $house->getKey(),
            'rtId' => (int) $house->rt_id,
            'houseCode' => $house->house_code,
            'streetName' => $house->street_name,
            'houseNumber' => $house->house_number,
            'blockName' => $house->block_name,
            'addressDetail' => $house->address_detail,
            'occupancyStatus' => $house->occupancy_status,
            'notes' => $house->notes,
            'householdsCount' => $house->getAttribute('households_count') !== null
                ? (int) $house->getAttribute('households_count')
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createHouse(User $actor, Rt $rt, array $data, Request $request): House
    {
        return DB::transaction(function () use ($actor, $rt, $data, $request): House {
            $rtLocked = Rt::query()->whereKey($rt->getKey())->lockForUpdate()->first();

            if ($rtLocked === null) {
                throw ApiException::unprocessable('RT tidak ditemukan.');
            }

            $houseCode = $this->nullableString($data['house_code'] ?? null);

            if ($houseCode !== null) {
                $this->assertHouseCodeUnique((int) $rtLocked->getKey(), $houseCode, null);
            }

            $house = House::create([
                'rt_id' => $rtLocked->getKey(),
                'house_code' => $houseCode,
                'street_name' => $this->nullableString($data['street_name'] ?? null),
                'house_number' => $this->nullableString($data['house_number'] ?? null),
                'block_name' => $this->nullableString($data['block_name'] ?? null),
                'address_detail' => $this->nullableString($data['address_detail'] ?? null),
                'occupancy_status' => $this->nullableString($data['occupancy_status'] ?? null) ?? 'occupied',
                'notes' => $this->nullableString($data['notes'] ?? null),
            ]);

            $this->audit->write(
                'house.created',
                'houses',
                (int) $house->getKey(),
                $actor,
                (int) $rtLocked->rw_id,
                (int) $rtLocked->getKey(),
                [],
                [
                    'house_code' => $house->house_code,
                    'occupancy_status' => $house->occupancy_status,
                ],
                $request,
            );

            return $house->refresh()->loadCount('households');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateHouse(User $actor, House $house, array $data, Request $request): House
    {
        return DB::transaction(function () use ($actor, $house, $data, $request): House {
            $locked = House::query()->whereKey($house->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('Rumah tidak ditemukan.');
            }

            $rt = Rt::query()->find($locked->rt_id);

            if ($rt === null) {
                throw ApiException::unprocessable('RT rumah tidak ditemukan.');
            }

            if (array_key_exists('house_code', $data)) {
                $newCode = $this->nullableString($data['house_code']);

                if ($newCode !== $locked->house_code) {
                    if ($newCode !== null) {
                        $this->assertHouseCodeUnique((int) $locked->rt_id, $newCode, (int) $locked->getKey());
                    }

                    $data['house_code'] = $newCode;
                }
            }

            $before = [
                'house_code' => $locked->house_code,
                'occupancy_status' => $locked->occupancy_status,
            ];

            $updates = [];

            foreach ([
                'house_code',
                'street_name',
                'house_number',
                'block_name',
                'address_detail',
                'occupancy_status',
                'notes',
            ] as $field) {
                if (array_key_exists($field, $data)) {
                    $value = $data[$field];

                    if (is_string($value)) {
                        $value = trim($value);
                        if ($value === '' && $field !== 'occupancy_status') {
                            $value = null;
                        }
                    }

                    if ($field === 'occupancy_status' && ($value === null || $value === '')) {
                        continue;
                    }

                    $updates[$field] = $value;
                }
            }

            if ($updates !== []) {
                $locked->fill($updates)->save();
            }

            $this->audit->write(
                'house.updated',
                'houses',
                (int) $locked->getKey(),
                $actor,
                (int) $rt->rw_id,
                (int) $rt->getKey(),
                $before,
                [
                    'house_code' => $locked->house_code,
                    'occupancy_status' => $locked->occupancy_status,
                ],
                $request,
            );

            return $locked->refresh()->loadCount('households');
        });
    }

    public function deleteHouse(User $actor, House $house, Request $request): void
    {
        DB::transaction(function () use ($actor, $house, $request): void {
            $locked = House::query()->whereKey($house->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('Rumah tidak ditemukan.');
            }

            if ($locked->households()->withTrashed()->exists()) {
                throw ApiException::conflict(
                    'Rumah tidak dapat dihapus karena masih terhubung dengan KK.',
                    'HOUSE_IN_USE',
                );
            }

            $rt = Rt::query()->find($locked->rt_id);

            $this->audit->write(
                'house.deleted',
                'houses',
                (int) $locked->getKey(),
                $actor,
                $rt !== null ? (int) $rt->rw_id : null,
                $rt !== null ? (int) $rt->getKey() : null,
                [
                    'house_code' => $locked->house_code,
                ],
                [],
                $request,
            );

            $locked->delete();
        });
    }

    private function assertHouseCodeUnique(int $rtId, string $houseCode, ?int $ignoreId): void
    {
        $query = House::query()
            ->where('rt_id', $rtId)
            ->where('house_code', $houseCode);

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        if ($query->exists()) {
            throw ApiException::conflict('Kode rumah sudah digunakan pada RT ini.', 'DUPLICATE_HOUSE_CODE');
        }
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
