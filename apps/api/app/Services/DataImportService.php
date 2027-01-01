<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\DataImportBatch;
use App\Models\DataImportRow;
use App\Models\House;
use App\Models\Household;
use App\Models\Resident;
use App\Models\Rt;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Impor data warga CSV/XLSX bertahap (WRG-04): unggah -> validasi baris ->
 * pratinjau -> komit.
 *
 * Prinsip keamanan:
 * - File sumber tidak pernah disimpan ke storage publik/disk; hanya dibaca dari
 *   file sementara request lalu dibuang.
 * - `row_payload` hanya memuat data non-sensitif dan ciphertext/HMAC identitas
 *   (NIK, KK, nomor HP). Plaintext identitas tidak pernah disimpan/dicatat.
 * - Kesalahan validasi tidak memuat nilai identitas mentah.
 * - Validasi baris dan komit idempoten terhadap duplikat identitas (HMAC).
 */
class DataImportService
{
    private const MAX_ROWS = 2000;

    /**
     * @var array<string, string>
     */
    private const HEADER_ALIASES = [
        'nik' => 'nik',
        'no_nik' => 'nik',
        'nomor_nik' => 'nik',
        'kk' => 'kk_number',
        'no_kk' => 'kk_number',
        'nomor_kk' => 'kk_number',
        'kk_number' => 'kk_number',
        'nomor_kartu_keluarga' => 'kk_number',
        'no_kartu_keluarga' => 'kk_number',
        'nama' => 'full_name',
        'nama_lengkap' => 'full_name',
        'full_name' => 'full_name',
        'name' => 'full_name',
        'jk' => 'gender',
        'jenis_kelamin' => 'gender',
        'gender' => 'gender',
        'tempat_lahir' => 'birth_place',
        'birth_place' => 'birth_place',
        'tanggal_lahir' => 'birth_date',
        'tgl_lahir' => 'birth_date',
        'birth_date' => 'birth_date',
        'status_pernikahan' => 'marital_status',
        'marital_status' => 'marital_status',
        'pekerjaan' => 'occupation',
        'occupation' => 'occupation',
        'hubungan' => 'relationship_to_head',
        'hubungan_keluarga' => 'relationship_to_head',
        'hubungan_dengan_kepala' => 'relationship_to_head',
        'relationship_to_head' => 'relationship_to_head',
        'hp' => 'phone',
        'no_hp' => 'phone',
        'nomor_hp' => 'phone',
        'phone' => 'phone',
        'telepon' => 'phone',
        'status_warga' => 'resident_status',
        'status_kependudukan' => 'resident_status',
        'resident_status' => 'resident_status',
        'kepala_keluarga' => 'is_household_head',
        'is_household_head' => 'is_household_head',
        'is_head' => 'is_household_head',
        'kode_rumah' => 'house_code',
        'house_code' => 'house_code',
        'nama_jalan' => 'street_name',
        'street_name' => 'street_name',
        'nomor_rumah' => 'house_number',
        'house_number' => 'house_number',
        'blok' => 'block_name',
        'block_name' => 'block_name',
        'detail_alamat' => 'address_detail',
        'address_detail' => 'address_detail',
        'status_hunian' => 'occupancy_status',
        'occupancy_status' => 'occupancy_status',
        'catatan' => 'notes',
        'notes' => 'notes',
        'status_kk' => 'household_status',
        'household_status' => 'household_status',
        'alamat_override' => 'address_override',
        'address_override' => 'address_override',
        'tanggal_masuk' => 'moved_in_at',
        'moved_in_at' => 'moved_in_at',
        'tanggal_keluar' => 'moved_out_at',
        'moved_out_at' => 'moved_out_at',
    ];

    public function __construct(
        private readonly IdentityService $identity,
        private readonly AuditService $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function batchPayload(DataImportBatch $batch): array
    {
        $batch->loadMissing(['rt', 'creator']);

        return [
            'id' => (int) $batch->getKey(),
            'rwId' => (int) $batch->rw_id,
            'rtId' => $batch->rt_id !== null ? (int) $batch->rt_id : null,
            'rtNumber' => $batch->rt?->rt_number,
            'importType' => $batch->import_type,
            'sourceFilename' => $batch->source_filename,
            'totalRows' => (int) $batch->total_rows,
            'validRows' => (int) $batch->valid_rows,
            'invalidRows' => (int) $batch->invalid_rows,
            'importedRows' => (int) $batch->imported_rows,
            'status' => $batch->status,
            'createdBy' => (int) $batch->created_by,
            'creatorName' => $batch->creator?->username,
            'createdAt' => $batch->created_at?->toIso8601String(),
            'completedAt' => $batch->completed_at?->toIso8601String(),
        ];
    }

    /**
     * Payload pratinjau satu baris impor (tanpa ciphertext/HMAC/identitas mentah).
     *
     * @return array<string, mixed>
     */
    public function rowPayload(DataImportRow $row): array
    {
        $payload = is_array($row->row_payload) ? $row->row_payload : [];
        $errors = is_array($row->validation_errors) ? $row->validation_errors : [];

        $preview = [];

        foreach ([
            'full_name',
            'gender',
            'birth_place',
            'birth_date',
            'marital_status',
            'occupation',
            'relationship_to_head',
            'resident_status',
            'is_household_head',
            'household_id',
            'house_code',
            'street_name',
            'house_number',
            'block_name',
            'address_detail',
            'occupancy_status',
            'household_status',
            'address_override',
            'moved_in_at',
            'moved_out_at',
            'notes',
        ] as $field) {
            if (array_key_exists($field, $payload)) {
                $preview[$field] = $payload[$field];
            }
        }

        if (isset($payload['nik_ciphertext']) && is_string($payload['nik_ciphertext'])) {
            $preview['maskedNik'] = $this->identity->maskCiphertext($payload['nik_ciphertext']);
        }

        if (isset($payload['kk_ciphertext']) && is_string($payload['kk_ciphertext'])) {
            $preview['maskedKk'] = $this->identity->maskCiphertext($payload['kk_ciphertext']);
        }

        if (isset($payload['phone_ciphertext']) && is_string($payload['phone_ciphertext'])) {
            $preview['maskedPhone'] = $this->identity->maskCiphertext($payload['phone_ciphertext']);
        }

        return [
            'id' => (int) $row->getKey(),
            'batchId' => (int) $row->batch_id,
            'rowNumber' => (int) $row->row_number,
            'validationStatus' => $row->validation_status,
            'validationErrors' => $errors,
            'importedEntityType' => $row->imported_entity_type,
            'importedEntityId' => $row->imported_entity_id !== null ? (int) $row->imported_entity_id : null,
            'importedAt' => $row->imported_at?->toIso8601String(),
            'preview' => $preview,
        ];
    }

    /**
     * Unggah file, pecah menjadi baris pending terenkripsi, lalu validasi.
     */
    public function upload(
        User $actor,
        Rt $rt,
        string $importType,
        UploadedFile $file,
        Request $request,
    ): DataImportBatch {
        if (! in_array($importType, DataImportBatch::TYPES, true)) {
            throw ValidationException::withMessages([
                'import_type' => ['Jenis impor tidak dikenal.'],
            ]);
        }

        $parsed = $this->parseFile($file, $importType);

        if ($parsed['rows'] === []) {
            throw ValidationException::withMessages([
                'file' => ['File tidak memiliki baris data.'],
            ]);
        }

        $filename = $this->safeFilename((string) $file->getClientOriginalName());

        $batch = DB::transaction(function () use ($actor, $rt, $importType, $filename, $parsed, $request): DataImportBatch {
            $batch = DataImportBatch::create([
                'rw_id' => $rt->rw_id,
                'rt_id' => $rt->getKey(),
                'import_type' => $importType,
                'source_filename' => $filename,
                'total_rows' => count($parsed['rows']),
                'valid_rows' => 0,
                'invalid_rows' => 0,
                'imported_rows' => 0,
                'status' => DataImportBatch::STATUS_UPLOADED,
                'created_by' => $actor->getKey(),
                'completed_at' => null,
            ]);

            $state = [
                'house_codes' => [],
                'kk_hmac' => [],
                'nik_hmac' => [],
                'household_heads' => [],
            ];

            foreach ($parsed['rows'] as $index => $row) {
                if ($index >= self::MAX_ROWS) {
                    throw ValidationException::withMessages([
                        'file' => ['Jumlah baris melebihi batas maksimum 2000 baris.'],
                    ]);
                }

                $built = match ($importType) {
                    DataImportBatch::TYPE_HOUSES => $this->buildHouseRow($row['values'], $state),
                    DataImportBatch::TYPE_HOUSEHOLDS => $this->buildHouseholdRow($row['values'], $rt, $state),
                    DataImportBatch::TYPE_RESIDENTS => $this->buildResidentRow($row['values'], $rt, $state),
                    default => ['payload' => [], 'errors' => ['file' => ['Jenis impor tidak dikenal.']]],
                };

                DataImportRow::create([
                    'batch_id' => $batch->getKey(),
                    'row_number' => (int) $row['row_number'],
                    'row_payload' => $built['payload'],
                    'validation_status' => DataImportRow::STATUS_PENDING,
                    'validation_errors' => $built['errors'] === [] ? null : $built['errors'],
                    'imported_entity_type' => null,
                    'imported_entity_id' => null,
                    'imported_at' => null,
                ]);
            }

            $this->audit->write(
                'data_import.uploaded',
                'data_import_batches',
                (int) $batch->getKey(),
                $actor,
                (int) $batch->rw_id,
                (int) $batch->rt_id,
                [],
                [
                    'import_type' => $batch->import_type,
                    'total_rows' => (int) $batch->total_rows,
                ],
                $request,
            );

            return $batch;
        });

        return $batch->refresh()->load(['rt', 'creator']);
    }

    public function validateBatch(User $actor, DataImportBatch $batch, ?Request $request = null): DataImportBatch
    {
        return DB::transaction(function () use ($actor, $batch, $request): DataImportBatch {
            $locked = DataImportBatch::query()->whereKey($batch->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('Batch impor tidak ditemukan.');
            }

            if (in_array((string) $locked->status, [
                DataImportBatch::STATUS_READY,
                DataImportBatch::STATUS_IMPORTED,
                DataImportBatch::STATUS_CANCELLED,
            ], true)) {
                return $locked->refresh();
            }

            $locked->forceFill(['status' => DataImportBatch::STATUS_VALIDATING])->save();

            $rows = DataImportRow::query()
                ->where('batch_id', $locked->getKey())
                ->orderBy('row_number')
                ->get();

            $valid = 0;
            $invalid = 0;

            foreach ($rows as $row) {
                $payload = is_array($row->row_payload) ? $row->row_payload : [];
                $existingErrors = is_array($row->validation_errors) ? $row->validation_errors : [];
                $errors = $existingErrors === []
                    ? $this->validatePayloadAgainstDatabase($locked, $payload)
                    : $existingErrors;

                $status = $errors === [] ? DataImportRow::STATUS_VALID : DataImportRow::STATUS_INVALID;

                $row->forceFill([
                    'validation_status' => $status,
                    'validation_errors' => $errors === [] ? null : $errors,
                ])->save();

                if ($status === DataImportRow::STATUS_VALID) {
                    $valid++;
                } else {
                    $invalid++;
                }
            }

            $locked->forceFill([
                'total_rows' => $rows->count(),
                'valid_rows' => $valid,
                'invalid_rows' => $invalid,
                'status' => DataImportBatch::STATUS_READY,
            ])->save();

            $this->audit->write(
                'data_import.validated',
                'data_import_batches',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->rw_id,
                (int) $locked->rt_id,
                [],
                [
                    'import_type' => $locked->import_type,
                    'total_rows' => $rows->count(),
                    'valid_rows' => $valid,
                    'invalid_rows' => $invalid,
                ],
                $request,
            );

            return $locked->refresh();
        });
    }

    /**
     * Komit baris valid; idempoten untuk batch yang sudah imported.
     */
    public function commit(User $actor, DataImportBatch $batch, Request $request): DataImportBatch
    {
        return DB::transaction(function () use ($actor, $batch, $request): DataImportBatch {
            $locked = DataImportBatch::query()->whereKey($batch->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('Batch impor tidak ditemukan.');
            }

            if ($locked->status === DataImportBatch::STATUS_IMPORTED) {
                return $locked->refresh();
            }

            if ($locked->status !== DataImportBatch::STATUS_READY) {
                throw ApiException::conflict(
                    'Batch impor belum siap dikomit.',
                    'IMPORT_NOT_READY',
                );
            }

            $rt = Rt::query()->whereKey($locked->rt_id)->lockForUpdate()->first();

            if ($rt === null || (int) $rt->rw_id !== (int) $locked->rw_id) {
                throw ApiException::unprocessable('RT batch impor tidak konsisten dengan RW.', [], 'INCONSISTENT_SCOPE');
            }

            $validRows = DataImportRow::query()
                ->where('batch_id', $locked->getKey())
                ->where('validation_status', DataImportRow::STATUS_VALID)
                ->orderBy('row_number')
                ->get();

            if ($validRows->isEmpty()) {
                throw ApiException::conflict(
                    'Tidak ada baris valid untuk diimpor.',
                    'NO_VALID_ROWS',
                );
            }

            $imported = 0;
            $skipped = 0;

            foreach ($validRows as $row) {
                $payload = is_array($row->row_payload) ? $row->row_payload : [];

                try {
                    $result = DB::transaction(fn (): array => $this->importRow($locked, $rt, $payload));
                } catch (QueryException $e) {
                    if (! $this->isDuplicateKey($e)) {
                        throw new RuntimeException('Gagal mengimpor baris data.', 0, $e);
                    }

                    $result = [
                        'status' => 'skipped',
                        'reason' => 'Data duplikat terdeteksi saat komit.',
                    ];
                }

                if ($result['status'] === 'imported') {
                    $row->forceFill([
                        'validation_status' => DataImportRow::STATUS_IMPORTED,
                        'imported_entity_type' => $result['entity_type'],
                        'imported_entity_id' => $result['entity_id'],
                        'imported_at' => now(),
                    ])->save();

                    $imported++;
                } else {
                    $errors = is_array($row->validation_errors) ? $row->validation_errors : [];
                    $errors['_row'] = [$result['reason']];

                    $row->forceFill([
                        'validation_status' => DataImportRow::STATUS_SKIPPED,
                        'validation_errors' => $errors,
                    ])->save();

                    $skipped++;
                }
            }

            $locked->forceFill([
                'imported_rows' => $imported,
                'status' => DataImportBatch::STATUS_IMPORTED,
                'completed_at' => now(),
            ])->save();

            $this->audit->write(
                'data_import.committed',
                'data_import_batches',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->rw_id,
                (int) $locked->rt_id,
                [],
                [
                    'import_type' => $locked->import_type,
                    'imported_rows' => $imported,
                    'skipped_rows' => $skipped,
                ],
                $request,
            );

            return $locked->refresh();
        });
    }

    /**
     * Batalkan batch yang belum dikomit.
     */
    public function cancel(User $actor, DataImportBatch $batch, Request $request): DataImportBatch
    {
        return DB::transaction(function () use ($actor, $batch, $request): DataImportBatch {
            $locked = DataImportBatch::query()->whereKey($batch->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('Batch impor tidak ditemukan.');
            }

            if ($locked->status === DataImportBatch::STATUS_IMPORTED) {
                throw ApiException::conflict(
                    'Batch impor yang sudah dikomit tidak dapat dibatalkan.',
                    'IMPORT_ALREADY_COMMITTED',
                );
            }

            if ($locked->status === DataImportBatch::STATUS_CANCELLED) {
                return $locked->refresh();
            }

            $locked->forceFill([
                'status' => DataImportBatch::STATUS_CANCELLED,
                'completed_at' => now(),
            ])->save();

            $this->audit->write(
                'data_import.cancelled',
                'data_import_batches',
                (int) $locked->getKey(),
                $actor,
                (int) $locked->rw_id,
                (int) $locked->rt_id,
                [],
                [
                    'import_type' => $locked->import_type,
                ],
                $request,
            );

            return $locked->refresh();
        });
    }

    private function isDuplicateKey(QueryException $e): bool
    {
        $driverCode = $e->errorInfo[1] ?? null;

        return $driverCode === 1062 || (string) $e->getCode() === '23000';
    }

    /**
     * @return array{status: string, entity_type?: string, entity_id?: int, reason?: string}
     */
    private function importRow(DataImportBatch $batch, Rt $rt, array $payload): array
    {
        return match ((string) $batch->import_type) {
            DataImportBatch::TYPE_HOUSES => $this->importHouse($rt, $payload),
            DataImportBatch::TYPE_HOUSEHOLDS => $this->importHousehold($batch, $rt, $payload),
            DataImportBatch::TYPE_RESIDENTS => $this->importResident($batch, $rt, $payload),
            default => ['status' => 'skipped', 'reason' => 'Jenis impor tidak dikenal.'],
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, entity_type?: string, entity_id?: int, reason?: string}
     */
    private function importHouse(Rt $rt, array $payload): array
    {
        $houseCode = $this->nullableString($payload['house_code'] ?? null);

        if ($houseCode !== null) {
            $exists = House::query()
                ->where('rt_id', $rt->getKey())
                ->where('house_code', $houseCode)
                ->exists();

            if ($exists) {
                return ['status' => 'skipped', 'reason' => 'Kode rumah sudah digunakan pada RT ini.'];
            }
        }

        $house = House::create([
            'rt_id' => $rt->getKey(),
            'house_code' => $houseCode,
            'street_name' => $this->nullableString($payload['street_name'] ?? null),
            'house_number' => $this->nullableString($payload['house_number'] ?? null),
            'block_name' => $this->nullableString($payload['block_name'] ?? null),
            'address_detail' => $this->nullableString($payload['address_detail'] ?? null),
            'occupancy_status' => $this->nullableString($payload['occupancy_status'] ?? null) ?? 'occupied',
            'notes' => $this->nullableString($payload['notes'] ?? null),
        ]);

        return ['status' => 'imported', 'entity_type' => 'house', 'entity_id' => (int) $house->getKey()];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, entity_type?: string, entity_id?: int, reason?: string}
     */
    private function importHousehold(DataImportBatch $batch, Rt $rt, array $payload): array
    {
        $kkHmac = $this->decodeHmac($payload['kk_hmac'] ?? null);

        if ($kkHmac === null || ! isset($payload['kk_ciphertext']) || ! is_string($payload['kk_ciphertext'])) {
            return ['status' => 'skipped', 'reason' => 'Identitas KK tidak valid.'];
        }

        $exists = Household::withTrashed()
            ->where('rw_id', $batch->rw_id)
            ->where('kk_number_hmac', $kkHmac)
            ->exists();

        if ($exists) {
            return ['status' => 'skipped', 'reason' => 'Nomor KK sudah terdaftar di RW ini.'];
        }

        $houseId = isset($payload['house_id']) && $payload['house_id'] !== null ? (int) $payload['house_id'] : null;

        if ($houseId !== null) {
            $houseOk = House::query()
                ->whereKey($houseId)
                ->where('rt_id', $rt->getKey())
                ->exists();

            if (! $houseOk) {
                return ['status' => 'skipped', 'reason' => 'Rumah tidak ditemukan pada RT tujuan.'];
            }
        }

        $household = Household::create([
            'rw_id' => $batch->rw_id,
            'rt_id' => $rt->getKey(),
            'house_id' => $houseId,
            'kk_number_ciphertext' => (string) $payload['kk_ciphertext'],
            'kk_number_hmac' => $kkHmac,
            'household_status' => $this->nullableString($payload['household_status'] ?? null) ?? 'active',
            'address_override' => $this->nullableString($payload['address_override'] ?? null),
            'moved_in_at' => $this->nullableString($payload['moved_in_at'] ?? null),
            'moved_out_at' => $this->nullableString($payload['moved_out_at'] ?? null),
            'notes' => $this->nullableString($payload['notes'] ?? null),
        ]);

        return ['status' => 'imported', 'entity_type' => 'household', 'entity_id' => (int) $household->getKey()];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: string, entity_type?: string, entity_id?: int, reason?: string}
     */
    private function importResident(DataImportBatch $batch, Rt $rt, array $payload): array
    {
        $nikHmac = $this->decodeHmac($payload['nik_hmac'] ?? null);

        if ($nikHmac === null || ! isset($payload['nik_ciphertext']) || ! is_string($payload['nik_ciphertext'])) {
            return ['status' => 'skipped', 'reason' => 'Identitas NIK tidak valid.'];
        }

        $exists = Resident::withTrashed()
            ->where('rw_id', $batch->rw_id)
            ->where('nik_hmac', $nikHmac)
            ->exists();

        if ($exists) {
            return ['status' => 'skipped', 'reason' => 'NIK sudah terdaftar di RW ini.'];
        }

        $householdId = isset($payload['household_id']) && $payload['household_id'] !== null
            ? (int) $payload['household_id']
            : null;

        $household = $householdId !== null
            ? Household::query()->whereKey($householdId)->lockForUpdate()->first()
            : null;

        if (
            $household === null
            || $household->trashed()
            || (int) $household->rw_id !== (int) $batch->rw_id
            || (int) $household->rt_id !== (int) $rt->getKey()
        ) {
            return ['status' => 'skipped', 'reason' => 'KK tidak ditemukan pada RT tujuan.'];
        }

        if (in_array((string) $household->household_status, ['moved_out', 'archived'], true)) {
            return ['status' => 'skipped', 'reason' => 'KK tujuan sudah tidak aktif.'];
        }

        $isHead = (bool) ($payload['is_household_head'] ?? false);

        if ($isHead && $household->head_resident_id !== null) {
            return ['status' => 'skipped', 'reason' => 'KK sudah memiliki kepala keluarga.'];
        }

        $phoneCiphertext = $this->nullableString($payload['phone_ciphertext'] ?? null);
        $phoneHmac = $phoneCiphertext !== null ? $this->decodeHmac($payload['phone_hmac'] ?? null) : null;

        if ($phoneCiphertext !== null && $phoneHmac === null) {
            return ['status' => 'skipped', 'reason' => 'Identitas nomor HP tidak valid.'];
        }

        $resident = Resident::create([
            'rw_id' => $batch->rw_id,
            'household_id' => $household->getKey(),
            'nik_ciphertext' => (string) $payload['nik_ciphertext'],
            'nik_hmac' => $nikHmac,
            'full_name' => (string) ($payload['full_name'] ?? ''),
            'gender' => $this->nullableString($payload['gender'] ?? null),
            'birth_place' => $this->nullableString($payload['birth_place'] ?? null),
            'birth_date' => $this->nullableString($payload['birth_date'] ?? null),
            'marital_status' => $this->nullableString($payload['marital_status'] ?? null),
            'occupation' => $this->nullableString($payload['occupation'] ?? null),
            'relationship_to_head' => $this->nullableString($payload['relationship_to_head'] ?? null),
            'phone_ciphertext' => $phoneCiphertext,
            'phone_hmac' => $phoneHmac,
            'resident_status' => $this->nullableString($payload['resident_status'] ?? null) ?? 'active',
            'is_household_head' => $isHead,
            'notes' => $this->nullableString($payload['notes'] ?? null),
        ]);

        if ($isHead) {
            Resident::query()
                ->where('household_id', $household->getKey())
                ->whereKeyNot($resident->getKey())
                ->where('is_household_head', true)
                ->update(['is_household_head' => false]);

            $household->forceFill(['head_resident_id' => $resident->getKey()])->save();
        }

        return ['status' => 'imported', 'entity_type' => 'resident', 'entity_id' => (int) $resident->getKey()];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, list<string>>
     */
    private function validatePayloadAgainstDatabase(DataImportBatch $batch, array $payload): array
    {
        $errors = [];

        if ($batch->import_type === DataImportBatch::TYPE_HOUSES) {
            $houseCode = $this->nullableString($payload['house_code'] ?? null);

            if ($houseCode !== null) {
                $exists = House::query()
                    ->where('rt_id', $batch->rt_id)
                    ->where('house_code', $houseCode)
                    ->exists();

                if ($exists) {
                    $errors['house_code'][] = 'Kode rumah sudah digunakan pada RT ini.';
                }
            }

            return $errors;
        }

        if ($batch->import_type === DataImportBatch::TYPE_HOUSEHOLDS) {
            $kkHmac = $this->decodeHmac($payload['kk_hmac'] ?? null);

            if ($kkHmac === null) {
                $errors['kk_number'][] = 'Identitas KK tidak valid.';
            } elseif (
                Household::withTrashed()
                    ->where('rw_id', $batch->rw_id)
                    ->where('kk_number_hmac', $kkHmac)
                    ->exists()
            ) {
                $errors['kk_number'][] = 'Nomor KK sudah terdaftar di RW ini.';
            }

            if (isset($payload['house_id']) && $payload['house_id'] !== null) {
                $houseOk = House::query()
                    ->whereKey((int) $payload['house_id'])
                    ->where('rt_id', $batch->rt_id)
                    ->exists();

                if (! $houseOk) {
                    $errors['house_code'][] = 'Rumah tidak ditemukan pada RT tujuan.';
                }
            }

            return $errors;
        }

        if ($batch->import_type === DataImportBatch::TYPE_RESIDENTS) {
            $nikHmac = $this->decodeHmac($payload['nik_hmac'] ?? null);

            if ($nikHmac === null) {
                $errors['nik'][] = 'Identitas NIK tidak valid.';
            } elseif (
                Resident::withTrashed()
                    ->where('rw_id', $batch->rw_id)
                    ->where('nik_hmac', $nikHmac)
                    ->exists()
            ) {
                $errors['nik'][] = 'NIK sudah terdaftar di RW ini.';
            }

            $householdId = isset($payload['household_id']) && $payload['household_id'] !== null
                ? (int) $payload['household_id']
                : null;

            $household = $householdId !== null ? Household::query()->find($householdId) : null;

            if (
                $household === null
                || (int) $household->rw_id !== (int) $batch->rw_id
                || (int) $household->rt_id !== (int) $batch->rt_id
            ) {
                $errors['kk_number'][] = 'KK tidak ditemukan pada RT tujuan.';
            } elseif (in_array((string) $household->household_status, ['moved_out', 'archived'], true)) {
                $errors['kk_number'][] = 'KK tujuan sudah tidak aktif.';
            } elseif ((bool) ($payload['is_household_head'] ?? false) && $household->head_resident_id !== null) {
                $errors['is_household_head'][] = 'KK sudah memiliki kepala keluarga.';
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array<string, bool>>  $state
     * @return array{payload: array<string, mixed>, errors: array<string, list<string>>}
     */
    private function buildHouseRow(array $values, array &$state): array
    {
        $errors = [];
        $payload = [];

        $houseCode = $this->stringValue($values['house_code'] ?? null);
        $streetName = $this->stringValue($values['street_name'] ?? null);
        $houseNumber = $this->stringValue($values['house_number'] ?? null);
        $blockName = $this->stringValue($values['block_name'] ?? null);
        $addressDetail = $this->stringValue($values['address_detail'] ?? null);
        $occupancy = $this->stringValue($values['occupancy_status'] ?? null) ?? 'occupied';
        $notes = $this->stringValue($values['notes'] ?? null);

        if ($houseCode === null && $streetName === null && $houseNumber === null) {
            $errors['house_code'][] = 'Isi kode rumah atau alamat rumah.';
        }

        if ($houseCode !== null) {
            $key = mb_strtolower($houseCode, 'UTF-8');

            if (isset($state['house_codes'][$key])) {
                $errors['house_code'][] = 'Kode rumah duplikat di dalam file.';
            } else {
                $state['house_codes'][$key] = true;
            }
        }

        $this->checkLength($errors, 'house_code', $houseCode, 40);
        $this->checkLength($errors, 'street_name', $streetName, 150);
        $this->checkLength($errors, 'house_number', $houseNumber, 30);
        $this->checkLength($errors, 'block_name', $blockName, 30);
        $this->checkLength($errors, 'address_detail', $addressDetail, 2000);
        $this->checkLength($errors, 'notes', $notes, 2000);

        if (! preg_match('/^[a-z0-9_]+$/', $occupancy) || strlen($occupancy) > 30) {
            $errors['occupancy_status'][] = 'Status hunian hanya boleh huruf kecil, angka, dan garis bawah.';
        }

        $payload = [
            'house_code' => $houseCode,
            'street_name' => $streetName,
            'house_number' => $houseNumber,
            'block_name' => $blockName,
            'address_detail' => $addressDetail,
            'occupancy_status' => $occupancy,
            'notes' => $notes,
        ];

        return ['payload' => $payload, 'errors' => $errors];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array<string, bool>>  $state
     * @return array{payload: array<string, mixed>, errors: array<string, list<string>>}
     */
    private function buildHouseholdRow(array $values, Rt $rt, array &$state): array
    {
        $errors = [];
        $payload = [];
        $kkRaw = $this->stringValue($values['kk_number'] ?? null);

        $kkCiphertext = null;
        $kkHmac = null;
        $kkHmacB64 = null;

        if ($kkRaw === null || ! preg_match('/^\d{16}$/', $kkRaw)) {
            $errors['kk_number'][] = 'Nomor KK wajib 16 digit angka.';
        } else {
            $encoded = $this->identity->identity($kkRaw);
            $kkCiphertext = $encoded['ciphertext'];
            $kkHmac = $encoded['hmac'];
            $kkHmacB64 = base64_encode($kkHmac);
            $hex = bin2hex($kkHmac);

            if (isset($state['kk_hmac'][$hex])) {
                $errors['kk_number'][] = 'Nomor KK duplikat di dalam file.';
            } else {
                $state['kk_hmac'][$hex] = true;
            }
        }

        $houseCode = $this->stringValue($values['house_code'] ?? null);
        $houseId = null;

        if ($houseCode !== null) {
            $this->checkLength($errors, 'house_code', $houseCode, 40);
            $house = House::query()
                ->where('rt_id', $rt->getKey())
                ->where('house_code', $houseCode)
                ->first();

            if ($house === null) {
                $errors['house_code'][] = 'Rumah dengan kode tersebut tidak ditemukan pada RT tujuan.';
            } else {
                $houseId = (int) $house->getKey();
            }
        }

        $status = $this->stringValue($values['household_status'] ?? null) ?? 'active';

        if (! in_array($status, ['active', 'inactive', 'moved_out', 'archived'], true)) {
            $errors['household_status'][] = 'Status KK tidak dikenal.';
        }

        $addressOverride = $this->stringValue($values['address_override'] ?? null);
        $notes = $this->stringValue($values['notes'] ?? null);
        $this->checkLength($errors, 'address_override', $addressOverride, 2000);
        $this->checkLength($errors, 'notes', $notes, 2000);

        $movedIn = $this->parseDateValue($values['moved_in_at'] ?? null, 'moved_in_at', $errors);
        $movedOut = $this->parseDateValue($values['moved_out_at'] ?? null, 'moved_out_at', $errors);

        if ($movedIn !== null && $movedOut !== null && $movedOut < $movedIn) {
            $errors['moved_out_at'][] = 'Tanggal keluar tidak boleh sebelum tanggal masuk.';
        }

        $payload = [
            'kk_ciphertext' => $kkCiphertext,
            'kk_hmac' => $kkHmacB64,
            'house_id' => $houseId,
            'house_code' => $houseCode,
            'household_status' => $status,
            'address_override' => $addressOverride,
            'moved_in_at' => $movedIn,
            'moved_out_at' => $movedOut,
            'notes' => $notes,
        ];

        return ['payload' => $payload, 'errors' => $errors];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array<string, bool>>  $state
     * @return array{payload: array<string, mixed>, errors: array<string, list<string>>}
     */
    private function buildResidentRow(array $values, Rt $rt, array &$state): array
    {
        $errors = [];
        $payload = [];

        $nikRaw = $this->stringValue($values['nik'] ?? null);
        $nikCiphertext = null;
        $nikHmacB64 = null;

        if ($nikRaw === null || ! preg_match('/^\d{16}$/', $nikRaw)) {
            $errors['nik'][] = 'NIK wajib 16 digit angka.';
        } else {
            $encoded = $this->identity->identity($nikRaw);
            $nikCiphertext = $encoded['ciphertext'];
            $nikHmacB64 = base64_encode($encoded['hmac']);
            $hex = bin2hex($encoded['hmac']);

            if (isset($state['nik_hmac'][$hex])) {
                $errors['nik'][] = 'NIK duplikat di dalam file.';
            } else {
                $state['nik_hmac'][$hex] = true;
            }
        }

        $fullName = $this->stringValue($values['full_name'] ?? null);

        if ($fullName === null || $fullName === '') {
            $errors['full_name'][] = 'Nama lengkap wajib diisi.';
        } else {
            $this->checkLength($errors, 'full_name', $fullName, 160);
        }

        $kkRaw = $this->stringValue($values['kk_number'] ?? null);
        $householdId = null;

        if ($kkRaw === null || ! preg_match('/^\d{16}$/', $kkRaw)) {
            $errors['kk_number'][] = 'Nomor KK wajib 16 digit angka.';
        } else {
            $encodedKk = $this->identity->identity($kkRaw);
            $household = Household::query()
                ->where('rw_id', $rt->rw_id)
                ->where('rt_id', $rt->getKey())
                ->where('kk_number_hmac', $encodedKk['hmac'])
                ->first();

            if ($household === null) {
                $errors['kk_number'][] = 'KK tidak ditemukan pada RT tujuan.';
            } else {
                $householdId = (int) $household->getKey();
            }
        }

        $gender = $this->stringValue($values['gender'] ?? null);
        $gender = $gender !== null ? strtoupper($gender) : null;

        if ($gender !== null && ! in_array($gender, ['L', 'P'], true)) {
            $errors['gender'][] = 'Jenis kelamin harus L atau P.';
        }

        $birthPlace = $this->stringValue($values['birth_place'] ?? null);
        $this->checkLength($errors, 'birth_place', $birthPlace, 100);

        $birthDate = $this->parseDateValue($values['birth_date'] ?? null, 'birth_date', $errors);

        if ($birthDate !== null && $birthDate > now()->toDateString()) {
            $errors['birth_date'][] = 'Tanggal lahir tidak boleh di masa depan.';
        }

        $maritalStatus = $this->stringValue($values['marital_status'] ?? null);
        $this->checkLength($errors, 'marital_status', $maritalStatus, 30);

        $occupation = $this->stringValue($values['occupation'] ?? null);
        $this->checkLength($errors, 'occupation', $occupation, 120);

        $relationship = $this->stringValue($values['relationship_to_head'] ?? null);
        $this->checkLength($errors, 'relationship_to_head', $relationship, 40);

        $notes = $this->stringValue($values['notes'] ?? null);
        $this->checkLength($errors, 'notes', $notes, 2000);

        $phoneRaw = $this->stringValue($values['phone'] ?? null);
        $phoneCiphertext = null;
        $phoneHmacB64 = null;

        if ($phoneRaw !== null) {
            try {
                $encodedPhone = $this->identity->phone($phoneRaw);
                $phoneCiphertext = $encodedPhone['ciphertext'];
                $phoneHmacB64 = base64_encode($encodedPhone['hmac']);
            } catch (InvalidArgumentException) {
                $errors['phone'][] = 'Format nomor HP tidak valid.';
            }
        }

        $residentStatus = $this->stringValue($values['resident_status'] ?? null) ?? 'active';

        if (! in_array($residentStatus, ['active', 'temporary', 'contract', 'moved_out', 'deceased', 'inactive'], true)) {
            $errors['resident_status'][] = 'Status warga tidak dikenal.';
        }

        $isHeadRaw = $this->stringValue($values['is_household_head'] ?? null);
        $isHead = $this->parseBoolValue($isHeadRaw, 'is_household_head', $errors);

        if ($isHead && $householdId !== null) {
            if (isset($state['household_heads'][(string) $householdId])) {
                $errors['is_household_head'][] = 'Lebih dari satu kepala keluarga untuk KK yang sama di dalam file.';
            } else {
                $state['household_heads'][(string) $householdId] = true;
            }

            $household = Household::query()->find($householdId);

            if ($household !== null && $household->head_resident_id !== null) {
                $errors['is_household_head'][] = 'KK sudah memiliki kepala keluarga.';
            }

            if (in_array($residentStatus, ['moved_out', 'deceased', 'inactive'], true)) {
                $errors['is_household_head'][] = 'Kepala keluarga harus berstatus aktif atau tinggal sementara/kontrak.';
            }
        }

        $payload = [
            'nik_ciphertext' => $nikCiphertext,
            'nik_hmac' => $nikHmacB64,
            'phone_ciphertext' => $phoneCiphertext,
            'phone_hmac' => $phoneHmacB64,
            'full_name' => $fullName,
            'gender' => $gender,
            'birth_place' => $birthPlace,
            'birth_date' => $birthDate,
            'marital_status' => $maritalStatus,
            'occupation' => $occupation,
            'relationship_to_head' => $relationship,
            'resident_status' => $residentStatus,
            'is_household_head' => $isHead,
            'household_id' => $householdId,
            'notes' => $notes,
        ];

        return ['payload' => $payload, 'errors' => $errors];
    }

    /**
     * @return array{rows: list<array{row_number: int, values: array<string, string|null>}>}
     */
    private function parseFile(UploadedFile $file, string $importType): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['file' => ['File yang diunggah tidak valid.']]);
        }

        $path = $file->getRealPath();

        if (! is_string($path) || $path === '' || ! is_file($path)) {
            throw ValidationException::withMessages(['file' => ['File yang diunggah tidak dapat dibaca.']]);
        }

        $extension = strtolower((string) $file->getClientOriginalExtension());

        if ($extension === 'csv') {
            $grid = $this->readCsv($path);
        } elseif ($extension === 'xlsx') {
            $grid = $this->readXlsx($path);
        } else {
            throw ValidationException::withMessages([
                'file' => ['Format file harus CSV atau XLSX.'],
            ]);
        }

        if ($grid === []) {
            throw ValidationException::withMessages(['file' => ['File kosong atau tidak memiliki header.']]);
        }

        $headerRow = array_shift($grid);
        $headers = [];
        $recognized = 0;

        foreach ($headerRow['cells'] as $index => $rawHeader) {
            $canonical = $this->canonicalHeader($rawHeader);

            if ($canonical === null) {
                continue;
            }

            $headers[$index] = $canonical;
            $recognized++;
        }

        if ($recognized === 0) {
            throw ValidationException::withMessages([
                'file' => ['Header file tidak dikenali. Gunakan kolom sesuai format impor.'],
            ]);
        }

        $requiredHeaders = match ($importType) {
            DataImportBatch::TYPE_HOUSEHOLDS => ['kk_number'],
            DataImportBatch::TYPE_RESIDENTS => ['nik', 'full_name', 'kk_number'],
            default => [],
        };

        $present = array_values($headers);
        $missing = array_values(array_diff($requiredHeaders, $present));

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'file' => ['Kolom wajib tidak ditemukan: '.implode(', ', $missing).'.'],
            ]);
        }

        $rows = [];

        foreach ($grid as $gridRow) {
            $values = [];
            $hasValue = false;

            foreach ($headers as $index => $canonical) {
                $value = $gridRow['cells'][$index] ?? null;
                $value = is_string($value) ? trim($value) : ($value !== null ? trim((string) $value) : null);

                if ($value === '') {
                    $value = null;
                }

                if ($value !== null) {
                    $hasValue = true;
                }

                $values[$canonical] = $value;
            }

            if (! $hasValue) {
                continue;
            }

            $rows[] = [
                'row_number' => (int) $gridRow['row_number'],
                'values' => $values,
            ];
        }

        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => ['Jumlah baris melebihi batas maksimum 2000 baris.'],
            ]);
        }

        return ['rows' => $rows];
    }

    /**
     * @return list<array{row_number: int, cells: list<string|null>}>
     */
    private function readCsv(string $path): array
    {
        $content = file_get_contents($path);

        if (! is_string($content) || trim($content) === '') {
            throw ValidationException::withMessages(['file' => ['File CSV kosong.']]);
        }

        // Tolak file yang jelas biner (mis. XLSX yang diberi ekstensi .csv).
        if (str_contains($content, "\0")) {
            throw ValidationException::withMessages(['file' => ['Isi file bukan CSV teks yang valid.']]);
        }

        $firstLine = strtok($content, "\r\n");

        if (! is_string($firstLine)) {
            $firstLine = '';
        }

        $delimiter = ',';
        $best = substr_count($firstLine, ',');

        foreach ([';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")] as $candidate => $count) {
            if ($count > $best) {
                $best = $count;
                $delimiter = $candidate;
            }
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw ValidationException::withMessages(['file' => ['File CSV tidak dapat dibuka.']]);
        }

        $grid = [];
        $line = 0;

        try {
            while (($cells = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
                $line++;

                if ($line === 1 && isset($cells[0]) && is_string($cells[0])) {
                    $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cells[0]) ?? $cells[0];
                }

                $cells = array_map(
                    fn ($cell): ?string => $cell === null ? null : (string) $cell,
                    $cells,
                );

                $allEmpty = true;

                foreach ($cells as $cell) {
                    if ($cell !== null && trim($cell) !== '') {
                        $allEmpty = false;
                        break;
                    }
                }

                if ($allEmpty) {
                    continue;
                }

                $grid[] = ['row_number' => $line, 'cells' => array_values($cells)];
            }
        } finally {
            fclose($handle);
        }

        return $grid;
    }

    /**
     * @return list<array{row_number: int, cells: list<string|null>}>
     */
    private function readXlsx(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => ['File XLSX tidak valid.']]);
        }

        try {
            $workbookXml = $zip->getFromName('xl/workbook.xml');

            if (! is_string($workbookXml)) {
                throw ValidationException::withMessages(['file' => ['Struktur file XLSX tidak dikenali.']]);
            }

            $sharedStrings = [];
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');

            if (is_string($sharedXml) && $sharedXml !== '') {
                $dom = $this->loadXml($sharedXml);
                $xpath = new \DOMXPath($dom);

                foreach ($xpath->query('//*[local-name()="si"]') ?: [] as $si) {
                    $text = '';
                    foreach ($xpath->query('.//*[local-name()="t"]', $si) ?: [] as $tNode) {
                        $text .= $tNode->textContent;
                    }
                    $sharedStrings[] = $text;
                }
            }

            $sheetPath = $this->firstSheetPath($zip, $workbookXml);
            $sheetXml = $sheetPath !== null ? $zip->getFromName($sheetPath) : false;

            if (! is_string($sheetXml) || $sheetXml === '') {
                throw ValidationException::withMessages(['file' => ['Lembar kerja XLSX tidak ditemukan.']]);
            }

            $dom = $this->loadXml($sheetXml);
            $xpath = new \DOMXPath($dom);
            $grid = [];
            $fallbackRow = 0;

            foreach ($xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $rowNode) {
                $fallbackRow++;
                $rowAttr = $rowNode instanceof \DOMElement ? $rowNode->getAttribute('r') : '';
                $rowNumber = ctype_digit($rowAttr) ? (int) $rowAttr : $fallbackRow;
                $cells = [];
                $maxIndex = -1;

                $cellNodes = $xpath->query('./*[local-name()="c"]', $rowNode) ?: [];

                foreach ($cellNodes as $cellNode) {
                    if (! $cellNode instanceof \DOMElement) {
                        continue;
                    }

                    $ref = $cellNode->getAttribute('r');
                    $colIndex = $this->columnIndex($ref);
                    $type = $cellNode->getAttribute('t');
                    $value = null;

                    if ($type === 'inlineStr') {
                        $text = '';
                        foreach ($xpath->query('.//*[local-name()="t"]', $cellNode) ?: [] as $tNode) {
                            $text .= $tNode->textContent;
                        }
                        $value = $text;
                    } else {
                        $vNodes = $xpath->query('./*[local-name()="v"]', $cellNode) ?: [];
                        $raw = $vNodes->length > 0 ? $vNodes->item(0)?->textContent : null;

                        if ($raw !== null) {
                            if ($type === 's') {
                                $index = (int) $raw;
                                $value = $sharedStrings[$index] ?? null;
                            } else {
                                $value = $raw;
                            }
                        }
                    }

                    if ($colIndex < 0 || $colIndex > 160) {
                        continue;
                    }

                    $cells[$colIndex] = $value !== null ? (string) $value : null;
                    $maxIndex = max($maxIndex, $colIndex);
                }

                $cellsList = [];

                for ($i = 0; $i <= $maxIndex; $i++) {
                    $cellsList[] = $cells[$i] ?? null;
                }

                $grid[] = ['row_number' => $rowNumber, 'cells' => $cellsList];
            }

            return $grid;
        } finally {
            $zip->close();
        }
    }

    private function firstSheetPath(ZipArchive $zip, string $workbookXml): ?string
    {
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if (is_string($relsXml) && $relsXml !== '') {
            try {
                $dom = $this->loadXml($relsXml);
                $xpath = new \DOMXPath($dom);
                $nodes = $xpath->query('//*[local-name()="Relationship"]');

                if ($nodes !== false) {
                    foreach ($nodes as $node) {
                        if (! $node instanceof \DOMElement) {
                            continue;
                        }

                        $type = $node->getAttribute('Type');

                        if (str_ends_with($type, '/worksheet')) {
                            $target = ltrim($node->getAttribute('Target'), '/');

                            if (str_starts_with($target, 'xl/')) {
                                return $target;
                            }

                            return 'xl/'.$target;
                        }
                    }
                }
            } catch (Throwable) {
                // fallback di bawah
            }
        }

        for ($i = 1; $i <= 10; $i++) {
            $candidate = 'xl/worksheets/sheet'.$i.'.xml';

            if ($zip->locateName($candidate) !== false) {
                return $candidate;
            }
        }

        return null;
    }

    private function loadXml(string $xml): \DOMDocument
    {
        $dom = new \DOMDocument;

        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $loaded) {
            throw ValidationException::withMessages(['file' => ['Isi file XLSX tidak dapat dibaca.']]);
        }

        return $dom;
    }

    private function columnIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Za-z]+)/', $cellRef, $matches)) {
            return -1;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;

        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function canonicalHeader(?string $header): ?string
    {
        if (! is_string($header)) {
            return null;
        }

        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        $normalized = strtolower(trim($header));
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized) ?? $normalized;
        $normalized = trim($normalized, '_');

        if ($normalized === '') {
            return null;
        }

        return self::HEADER_ALIASES[$normalized] ?? null;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function parseDateValue(mixed $value, string $field, array &$errors): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^\d+(\.\d+)?$/', $value) === 1)) {
            $numeric = (float) $value;

            if ($numeric >= 20000 && $numeric <= 80000) {
                $date = (new DateTimeImmutable('1899-12-30'))->modify('+'.(int) floor($numeric).' days');

                return $date->format('Y-m-d');
            }
        }

        $trimmed = trim((string) $value);

        if ($trimmed === '') {
            return null;
        }

        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!Y/m/d', '!d M Y', '!Y-m-d H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $trimmed);

            if ($date !== false) {
                $errorsCheck = DateTimeImmutable::getLastErrors();

                if ($errorsCheck === false || ($errorsCheck['warning_count'] === 0 && $errorsCheck['error_count'] === 0)) {
                    return $date->format('Y-m-d');
                }
            }
        }

        $errors[$field][] = 'Format tanggal tidak valid (gunakan YYYY-MM-DD).';

        return null;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function parseBoolValue(?string $value, string $field, array &$errors): bool
    {
        if ($value === null || trim($value) === '') {
            return false;
        }

        $normalized = strtolower(trim($value));

        if (in_array($normalized, ['1', 'true', 'ya', 'y', 'yes'], true)) {
            return true;
        }

        if (in_array($normalized, ['0', 'false', 'tidak', 't', 'no'], true)) {
            return false;
        }

        $errors[$field][] = 'Nilai kepala keluarga harus ya/tidak (1/0).';

        return false;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function checkLength(array &$errors, string $field, ?string $value, int $max): void
    {
        if ($value !== null && mb_strlen($value, 'UTF-8') > $max) {
            $errors[$field][] = "Panjang {$field} melebihi batas {$max} karakter.";
        }
    }

    private function stringValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function decodeHmac(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $decoded = base64_decode($value, true);

        if (! is_string($decoded) || strlen($decoded) !== 32) {
            return null;
        }

        return $decoded;
    }

    private function safeFilename(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? 'import';
        $name = trim($name);

        if ($name === '' || $name === '.' || $name === '..') {
            return 'import';
        }

        return mb_substr($name, 0, 255, 'UTF-8');
    }
}
