<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DataImportBatch;
use App\Models\DataImportRow;
use App\Models\House;
use App\Models\Household;
use App\Models\Resident;
use App\Models\Rt;
use App\Services\DataImportService;
use App\Services\IdentityService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\Phase1CFixtures;
use Tests\Support\Phase1DFixtures;
use Tests\TestCase;

/**
 * Phase 1D - WRG-04: impor CSV/XLSX bertahap (unggah -> validasi ->
 * pratinjau -> komit), enkripsi identitas, tolak duplikat HMAC, otorisasi
 * scope, dan siklus status batch.
 */
class DataImportTest extends TestCase
{
    use Phase1CFixtures;
    use Phase1DFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
    }

    public function test_house_import_lifecycle_duplicates_filters_and_audit(): void
    {
        $ctx = $this->makePhase1DContext();
        $csv = "kode_rumah,nama_jalan,nomor_rumah,status_hunian\n"
            ."H-200,Jalan Kenanga,10,occupied\n"
            ."H-200,Jalan Kenanga,11,occupied\n"
            ."H-201,Jalan Melur,1,occupied\n";

        $upload = $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('rumah.csv', $csv),
                'import_type' => DataImportBatch::TYPE_HOUSES,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.importType', DataImportBatch::TYPE_HOUSES)
            ->assertJsonPath('data.rtId', (int) $ctx['rtA1']->getKey())
            ->assertJsonPath('data.rwId', (int) $ctx['rwA']->getKey())
            ->assertJsonPath('data.totalRows', 3)
            ->assertJsonPath('data.status', DataImportBatch::STATUS_UPLOADED)
            ->assertJsonPath('data.sourceFilename', 'rumah.csv');

        $batchId = (int) $upload->json('data.id');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'data_import.uploaded',
            'entity_type' => 'data_import_batches',
            'entity_id' => $batchId,
        ]);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_READY)
            ->assertJsonPath('data.validRows', 2)
            ->assertJsonPath('data.invalidRows', 1)
            ->assertJsonPath('data.totalRows', 3);

        $rows = $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/data-imports/{$batchId}/rows")
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.rowNumber', 2)
            ->assertJsonPath('data.0.validationStatus', DataImportRow::STATUS_VALID)
            ->assertJsonPath('data.1.rowNumber', 3)
            ->assertJsonPath('data.1.validationStatus', DataImportRow::STATUS_INVALID)
            ->assertJsonPath('data.2.rowNumber', 4)
            ->assertJsonPath('data.2.validationStatus', DataImportRow::STATUS_VALID);

        $invalidRow = DataImportRow::query()
            ->where('batch_id', $batchId)
            ->where('row_number', 3)
            ->firstOrFail();
        $this->assertArrayHasKey('house_code', $invalidRow->validation_errors ?? []);
        $this->assertStringContainsString('duplikat', mb_strtolower((string) $invalidRow->validation_errors['house_code'][0]));

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/data-imports/{$batchId}/rows?status=invalid")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.rowNumber', 3);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_IMPORTED)
            ->assertJsonPath('data.importedRows', 2)
            ->assertJsonPath('data.completedAt', fn ($value) => is_string($value) && $value !== '');

        $this->assertSame(
            ['H-200', 'H-201'],
            House::query()->where('rt_id', $ctx['rtA1']->id)->whereIn('house_code', ['H-200', 'H-201'])
                ->orderBy('house_code')->pluck('house_code')->all(),
        );
        $this->assertSame(2, DataImportRow::query()->where('batch_id', $batchId)->where('validation_status', DataImportRow::STATUS_IMPORTED)->count());
        $this->assertSame(1, DataImportRow::query()->where('batch_id', $batchId)->where('validation_status', DataImportRow::STATUS_INVALID)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'data_import.validated', 'entity_id' => $batchId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'data_import.committed', 'entity_id' => $batchId]);

        // Komit ulang idempoten; tidak menggandakan data.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_IMPORTED)
            ->assertJsonPath('data.importedRows', 2);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'IMPORT_ALREADY_COMMITTED');

        $this->assertSame(2, House::query()->where('rt_id', $ctx['rtA1']->id)->whereIn('house_code', ['H-200', 'H-201'])->count());

        // Filter daftar batch.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/data-imports?status=imported')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $batchId);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/data-imports?import_type='.DataImportBatch::TYPE_RESIDENTS)
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/data-imports?rt_id='.$ctx['rtA2']->getKey())
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_household_xlsx_import_encrypts_kk_masks_preview_and_rejects_duplicates(): void
    {
        $ctx = $this->makePhase1DContext();
        $kk = $this->uniqueDigits(16);

        $upload = $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeXlsxUpload('kk.xlsx', [
                    ['no_kk', 'status_kk', 'catatan', 'kode_rumah'],
                    [$kk, 'active', 'KK impor', 'A-01'],
                    [$kk, 'active', 'Duplikat file', 'A-01'],
                    [$ctx['kkA1'], 'active', 'Sudah ada', 'A-01'],
                    ['123', 'active', 'Format salah', 'A-01'],
                ]),
                'import_type' => DataImportBatch::TYPE_HOUSEHOLDS,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.totalRows', 4)
            ->assertJsonPath('data.status', DataImportBatch::STATUS_UPLOADED);

        $batchId = (int) $upload->json('data.id');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_READY)
            ->assertJsonPath('data.validRows', 1)
            ->assertJsonPath('data.invalidRows', 3);

        $rowsResponse = $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/data-imports/{$batchId}/rows")
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.0.validationStatus', DataImportRow::STATUS_VALID)
            ->assertJsonPath('data.0.preview.notes', 'KK impor')
            ->assertJsonPath('data.0.preview.maskedKk', fn ($value) => is_string($value) && str_ends_with($value, substr($kk, -4)));

        $rowsBody = (string) $rowsResponse->getContent();
        $this->assertStringNotContainsString($kk, $rowsBody);
        $this->assertStringNotContainsString($ctx['kkA1'], $rowsBody);
        $this->assertStringNotContainsString('kk_hmac', $rowsBody);
        $this->assertStringNotContainsString('kk_ciphertext', $rowsBody);
        $this->assertStringNotContainsString('row_payload', $rowsBody);

        // Plaintext KK tidak pernah disimpan di row_payload.
        $storedRows = DataImportRow::query()->where('batch_id', $batchId)->orderBy('row_number')->get();
        foreach ($storedRows as $row) {
            $encoded = json_encode($row->row_payload);
            $this->assertIsString($encoded);
            $this->assertStringNotContainsString($kk, $encoded);
            $this->assertStringNotContainsString($ctx['kkA1'], $encoded);
        }

        $invalidErrors = [
            3 => 'duplikat',
            4 => 'terdaftar',
            5 => '16 digit',
        ];
        foreach ($invalidErrors as $rowNumber => $needle) {
            $row = $storedRows->firstWhere('row_number', $rowNumber);
            $this->assertNotNull($row);
            $this->assertSame(DataImportRow::STATUS_INVALID, $row->validation_status);
            $this->assertStringContainsString($needle, mb_strtolower(json_encode($row->validation_errors) ?: ''));
        }

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_IMPORTED)
            ->assertJsonPath('data.importedRows', 1);

        $household = Household::query()
            ->where('rt_id', $ctx['rtA1']->id)
            ->where('notes', 'KK impor')
            ->firstOrFail();

        $identity = app(IdentityService::class);
        $row = DB::table('households')->where('id', $household->getKey())->first();
        $this->assertSame((int) $ctx['rwA']->getKey(), (int) $household->rw_id);
        $this->assertSame((int) $ctx['houseA1']->getKey(), (int) $household->house_id);
        $this->assertNotSame($kk, $row->kk_number_ciphertext);
        $this->assertSame($kk, $identity->decryptCiphertext((string) $row->kk_number_ciphertext));
        $this->assertSame($identity->identity($kk)['hmac'], (string) $row->kk_number_hmac);
        $this->assertSame(1, Household::withTrashed()->where('rw_id', $ctx['rwA']->id)->where('kk_number_hmac', $identity->identity($kk)['hmac'])->count());

        $audit = DB::table('audit_logs')->where('action', 'data_import.committed')->where('entity_id', $batchId)->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($kk, (string) $audit->after_data);
        $this->assertStringNotContainsString($ctx['kkA1'], (string) $audit->after_data);
    }

    public function test_resident_csv_import_creates_encrypted_members_head_and_rejects_duplicates(): void
    {
        $ctx = $this->makePhase1DContext();
        $kk = $this->uniqueDigits(16);
        $household = $this->makeHousehold($ctx['rwA'], $ctx['rtA1'], $kk);
        $headNik = $this->uniqueDigits(16);
        $memberNik = $this->uniqueDigits(16);
        $phone = '0815-5555-6666';

        $csv = "nik,nama_lengkap,no_kk,jenis_kelamin,tanggal_lahir,hubungan,status_warga,kepala_keluarga,no_hp\n"
            ."{$headNik},Kepala Impor,{$kk},L,1980-01-01,kepala,active,ya,{$phone}\n"
            ."{$memberNik},Anggota Impor,{$kk},P,1985-02-02,istri,contract,tidak,\n"
            ."{$headNik},Duplikat File,{$kk},L,1981-01-01,anak,active,tidak,\n"
            ."{$ctx['headNikA1']},NIK Sudah Ada,{$kk},L,1982-01-01,anak,active,tidak,\n"
            ."123,NIK Salah,{$kk},L,1983-01-01,anak,active,tidak,\n";

        $upload = $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('warga.csv', $csv),
                'import_type' => DataImportBatch::TYPE_RESIDENTS,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.totalRows', 5);

        $batchId = (int) $upload->json('data.id');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_READY)
            ->assertJsonPath('data.validRows', 2)
            ->assertJsonPath('data.invalidRows', 3);

        $rowsResponse = $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/data-imports/{$batchId}/rows?status=valid")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.preview.maskedNik', fn ($value) => is_string($value) && str_ends_with($value, substr($headNik, -4)))
            ->assertJsonPath('data.0.preview.maskedPhone', fn ($value) => is_string($value) && $value !== '');

        $rowsBody = (string) $rowsResponse->getContent();
        $this->assertStringNotContainsString($headNik, $rowsBody);
        $this->assertStringNotContainsString($memberNik, $rowsBody);
        $this->assertStringNotContainsString('081555556666', $rowsBody);
        $this->assertStringNotContainsString('6281555556666', $rowsBody);
        $this->assertStringNotContainsString('nik_ciphertext', $rowsBody);
        $this->assertStringNotContainsString('phone_ciphertext', $rowsBody);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_IMPORTED)
            ->assertJsonPath('data.importedRows', 2);

        $imported = Resident::query()
            ->where('household_id', $household->getKey())
            ->whereIn('full_name', ['Kepala Impor', 'Anggota Impor'])
            ->get()
            ->keyBy('full_name');

        $this->assertCount(2, $imported);
        $head = $imported['Kepala Impor'];
        $member = $imported['Anggota Impor'];
        $identity = app(IdentityService::class);

        $this->assertTrue((bool) $head->is_household_head);
        $this->assertSame((int) $head->getKey(), (int) $household->refresh()->head_resident_id);
        $this->assertFalse((bool) $member->is_household_head);
        $this->assertSame('contract', $member->resident_status);
        $this->assertSame('P', $member->gender);

        $headRow = DB::table('residents')->where('id', $head->getKey())->first();
        $this->assertSame($headNik, $identity->decryptCiphertext((string) $headRow->nik_ciphertext));
        $this->assertSame($identity->identity($headNik)['hmac'], (string) $headRow->nik_hmac);
        $this->assertSame($identity->phone($phone)['normalized'], $identity->decryptCiphertext((string) $headRow->phone_ciphertext));

        // Plaintext identitas tidak tersimpan di row_payload.
        $stored = DataImportRow::query()->where('batch_id', $batchId)->get();
        foreach ($stored as $row) {
            $encoded = json_encode($row->row_payload);
            $this->assertIsString($encoded);
            $this->assertStringNotContainsString($headNik, $encoded);
            $this->assertStringNotContainsString($memberNik, $encoded);
            $this->assertStringNotContainsString('081555556666', $encoded);
            $this->assertStringNotContainsString('6281555556666', $encoded);
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'data_import.committed', 'entity_id' => $batchId]);
    }

    public function test_import_file_validation_errors_and_batch_state_guards(): void
    {
        $ctx = $this->makePhase1DContext();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('data.txt', "kode_rumah\nH-1\n"),
                'import_type' => DataImportBatch::TYPE_HOUSES,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['file']);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('kosong.csv', "   \n"),
                'import_type' => DataImportBatch::TYPE_HOUSES,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('header.csv', "kolom_aneh\nnilai\n"),
                'import_type' => DataImportBatch::TYPE_HOUSES,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('warga.csv', "nama_lengkap\nHanya Nama\n"),
                'import_type' => DataImportBatch::TYPE_RESIDENTS,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('rusak.xlsx', 'bukan zip'),
                'import_type' => DataImportBatch::TYPE_HOUSES,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('rumah.csv', "kode_rumah\nH-300\n"),
                'import_type' => 'tidak-dikenal',
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['import_type']);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('rumah.csv', "kode_rumah\nH-300\n"),
                'import_type' => DataImportBatch::TYPE_HOUSES,
                'rt_id' => 999999,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rt_id']);

        // Komit sebelum validasi ditolak; batal lalu validasi/komit terkunci.
        $batch = $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('rumah.csv', "kode_rumah\nH-300\n"),
                'import_type' => DataImportBatch::TYPE_HOUSES,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertCreated();
        $batchId = (int) $batch->json('data.id');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/commit")
            ->assertStatus(409)
            ->assertJsonPath('code', 'IMPORT_NOT_READY');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_CANCELLED);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_CANCELLED);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson("/api/v1/data-imports/{$batchId}")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_CANCELLED);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_CANCELLED);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/commit")
            ->assertStatus(409)
            ->assertJsonPath('code', 'IMPORT_NOT_READY');

        $this->assertSame(0, House::query()->where('rt_id', $ctx['rtA1']->id)->where('house_code', 'H-300')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'data_import.cancelled', 'entity_id' => $batchId]);

        // Batch dengan seluruh baris invalid tidak dapat dikomit.
        $invalid = $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('invalid.csv', "nik,nama_lengkap,no_kk\n123,Format Salah,456\n"),
                'import_type' => DataImportBatch::TYPE_RESIDENTS,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertCreated();
        $invalidId = (int) $invalid->json('data.id');

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$invalidId}/validate")
            ->assertOk()
            ->assertJsonPath('data.status', DataImportBatch::STATUS_READY)
            ->assertJsonPath('data.validRows', 0)
            ->assertJsonPath('data.invalidRows', 1);

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$invalidId}/commit")
            ->assertStatus(409)
            ->assertJsonPath('code', 'NO_VALID_ROWS');
    }

    public function test_import_authorization_scope_and_role_matrix(): void
    {
        $ctx = $this->makePhase1DContext();
        $csv = "kode_rumah\nH-400\n";

        $this->getJson('/api/v1/data-imports')->assertUnauthorized();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post('/api/v1/data-imports', [
                'file' => $this->makeCsvUpload('rumah.csv', $csv),
                'import_type' => DataImportBatch::TYPE_HOUSES,
                'rt_id' => $ctx['rtA1']->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        foreach ([
            $ctx['ketuaRwA'],
            $ctx['bendaharaRwA'],
            $ctx['bendaharaRtA1'],
            $ctx['ownerA1'],
            $ctx['otherWargaA1'],
            $ctx['ketuaRtA2'],
            $ctx['ketuaRwB'],
        ] as $denied) {
            $this->actingAsUser($denied)
                ->post('/api/v1/data-imports', [
                    'file' => $this->makeCsvUpload('rumah.csv', $csv),
                    'import_type' => DataImportBatch::TYPE_HOUSES,
                    'rt_id' => $ctx['rtA1']->getKey(),
                ], ['Accept' => 'application/json'])
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN');
        }

        foreach ([$ctx['sekretarisRwA'], $ctx['ketuaRtA1'], $ctx['sekretarisRtA1']] as $allowed) {
            $this->actingAsUser($allowed)
                ->post('/api/v1/data-imports', [
                    'file' => $this->makeCsvUpload('rumah.csv', $csv),
                    'import_type' => DataImportBatch::TYPE_HOUSES,
                    'rt_id' => $ctx['rtA1']->getKey(),
                ], ['Accept' => 'application/json'])
                ->assertCreated();
        }

        $batch = DataImportBatch::query()->orderBy('id')->firstOrFail();
        $batchId = (int) $batch->getKey();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->getJson('/api/v1/data-imports')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);

        $this->actingAsUser($ctx['bendaharaRtA1'])
            ->getJson('/api/v1/data-imports')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);

        $this->actingAsUser($ctx['ketuaRwA'])
            ->getJson('/api/v1/data-imports')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);

        $this->actingAsUser($ctx['sekretarisRwA'])
            ->getJson('/api/v1/data-imports')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);

        foreach ([$ctx['ketuaRtA2'], $ctx['ketuaRwB'], $ctx['ketuaRtB1']] as $scoped) {
            $this->actingAsUser($scoped)
                ->getJson('/api/v1/data-imports')
                ->assertOk()
                ->assertJsonPath('meta.total', 0);

            $this->actingAsUser($scoped)
                ->getJson("/api/v1/data-imports/{$batchId}")
                ->assertForbidden();

            $this->actingAsUser($scoped)
                ->getJson("/api/v1/data-imports/{$batchId}/rows")
                ->assertForbidden();
        }

        foreach ([$ctx['bendaharaRwA'], $ctx['ownerA1']] as $deniedList) {
            $this->actingAsUser($deniedList)
                ->getJson('/api/v1/data-imports')
                ->assertForbidden();
        }

        // Bendahara RT dan Ketua RW hanya boleh melihat; validasi/komit/batal ditolak.
        foreach ([$ctx['bendaharaRtA1'], $ctx['ketuaRwA']] as $readOnly) {
            $this->actingAsUser($readOnly)
                ->getJson("/api/v1/data-imports/{$batchId}/rows")
                ->assertOk();

            $this->actingAsUser($readOnly)
                ->postJson("/api/v1/data-imports/{$batchId}/validate")
                ->assertForbidden();

            $this->actingAsUser($readOnly)
                ->postJson("/api/v1/data-imports/{$batchId}/commit")
                ->assertForbidden();

            $this->actingAsUser($readOnly)
                ->postJson("/api/v1/data-imports/{$batchId}/cancel")
                ->assertForbidden();
        }

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/validate")
            ->assertOk();

        foreach ([$ctx['ketuaRtA2'], $ctx['ketuaRwB'], $ctx['bendaharaRtA1'], $ctx['ketuaRwA'], $ctx['ownerA1']] as $deniedCommit) {
            $this->actingAsUser($deniedCommit)
                ->postJson("/api/v1/data-imports/{$batchId}/commit")
                ->assertForbidden();
        }

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/data-imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.importedRows', 1);
    }

    public function test_duplicate_key_detection_requires_mysql_duplicate_entry(): void
    {
        $ctx = $this->makePhase1DContext();
        $service = app(DataImportService::class);
        $method = new \ReflectionMethod($service, 'isDuplicateKey');
        $method->setAccessible(true);

        $duplicate = null;
        try {
            DB::table('roles')->insert([
                'code' => 'ketua_rw',
                'name' => 'Ketua RW',
                'is_system' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $duplicate = $e;
        }

        $this->assertInstanceOf(QueryException::class, $duplicate);
        $this->assertTrue($method->invoke($service, $duplicate));

        $fkViolation = null;
        try {
            DB::table('households')->insert([
                'rw_id' => $ctx['rwA']->getKey(),
                'rt_id' => 999999,
                'household_status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $fkViolation = $e;
        }

        $this->assertInstanceOf(QueryException::class, $fkViolation);
        $this->assertFalse($method->invoke($service, $fkViolation));
    }

    private function makeCsvUpload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'phase1d_csv_');
        $this->assertIsString($path);
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'text/csv', null, true);
    }
}
