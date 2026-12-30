<?php

namespace Tests\Feature;

use App\Models\Due;
use App\Models\DueType;
use App\Models\House;
use App\Models\Household;
use App\Models\Rt;
use App\Models\Rw;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.5a — uji integritas DATA tabel dues.
 * FK (rw_id/due_type_id/household_id), CHECK status (chk_dues_status),
 * unique constraint (uq_dues_type_household_period), dan pembatasan DELETE RESTRICT.
 *
 * Berjalan di MySQL `rt_rw_digital_test`; preflight safety guard (TestCase)
 * berjalan SEBELUM RefreshDatabase sehingga tidak mungkin menyentuh database
 * dev. Nilai uji hanya contoh aman (bukan data sensitif nyata).
 */
class DuesIntegrityTest extends TestCase
{
    use RefreshDatabase;

    /** Membuat RW tanpa dues sebelumnya */
    private function makeRw(string $code): Rw
    {
        return Rw::create(['code' => $code, 'name' => 'RW Integritas Test']);
    }

    /** Membuat DueType untuk RW yang sama */
    private function makeDueType(Rw $rw, string $code): DueType
    {
        return DueType::create([
            'rw_id' => $rw->id,
            'code' => $code,
            'name' => 'Iuran Dues Integritas Test',
            'amount' => 50000,
            'starts_on' => '2027-01-01',
        ]);
    }

    /** Membuat Household untuk RW yang sama */
    private function makeHousehold(Rw $rw, string $code, string $rtNumber = '001'): Household
    {
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => $rtNumber, 'name' => "RT {$rtNumber}", 'is_active' => true]);

        $house = House::create([
            'rt_id' => $rt->id,
            'house_code' => $code,
            'street_name' => 'Jalan Test',
            'house_number' => '10',
        ]);

        return Household::create([
            'rw_id' => $rw->id,
            'rt_id' => $rt->id,
            'house_id' => $house->id,
            'kk_number_ciphertext' => "kk-ciphertext-{$code}",
            'kk_number_hmac' => hash('sha256', "kk-{$code}", true),
            'household_status' => 'active',
        ]);
    }

    /** Assert insert ke tabel ditolak constraint tertentu */
    private function assertInsertRejected(string $table, array $data, string $expectedCause): void
    {
        $exception = null;

        try {
            DB::table($table)->insert($data);
        } catch (QueryException $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception, "Insert ke tabel {$table} seharusnya ditolak database.");
        $this->assertStringContainsString(
            $expectedCause,
            (string) $exception->getMessage(),
            "Penolakan insert harus disebabkan constraint yang sedang diuji ({$expectedCause})."
        );
    }

    /** Assert delete dari tabel ditolak RESTRICT constraint tertentu */
    private function assertDeleteRejected(string $table, int $id, string $expectedCause): void
    {
        $exception = null;

        try {
            DB::table($table)->where('id', $id)->delete();
        } catch (QueryException $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception, "Delete dari tabel {$table} seharusnya ditolak database.");
        $this->assertStringContainsString(
            $expectedCause,
            (string) $exception->getMessage(),
            "Penolakan delete harus disebabkan constraint yang sedang diuji ({$expectedCause})."
        );
    }
    /*---------------------------------------------------
      Foreign key tests
    ---------------------------------------------------*/

    /** RW valid dapat digunakan untuk dues */
    public function test_valid_rw_is_accepted_for_due(): void
    {
        $rw = $this->makeRw('DUE-I1');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-I1');
        $household = $this->makeHousehold($rw, 'H-DUE-I1');

        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ])->id;

        $this->assertGreaterThan(0, $id, 'Insert dues dengan RW valid harus diterima.');
        $this->assertNotNull(Due::where('id', $id)->first(), 'Baris dues harus tersedia.');
    }

    /** Referensi RW yang tidak ada ditolak */
    public function test_missing_rw_is_rejected_by_fk_dues_rw(): void
    {
        // Create valid due_type and household first
        $rw = $this->makeRw('DUE-I1-RW');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-I1-RW');
        $household = $this->makeHousehold($rw, 'H-DUE-I1-RW');

        $this->assertInsertRejected('dues', [
            'rw_id' => 999999,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ], 'fk_dues_rw');
    }

    /** DueType valid dapat digunakan untuk dues */
    public function test_valid_due_type_is_accepted_for_due(): void
    {
        $rw = $this->makeRw('DUE-I2');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-I2');
        $household = $this->makeHousehold($rw, 'H-DUE-I2');

        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ])->id;

        $this->assertGreaterThan(0, $id, 'Insert dues dengan DueType valid harus diterima.');
        $this->assertNotNull(Due::where('id', $id)->first());
    }

    /** Referensi DueType yang tidak ada ditolak */
    public function test_missing_due_type_is_rejected_by_fk_dues_due_type(): void
    {
        $rw = $this->makeRw('DUE-I3');
        $household = $this->makeHousehold($rw, 'H-DUE-I3');

        $this->assertInsertRejected('dues', [
            'rw_id' => $rw->id,
            'due_type_id' => 999999,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ], 'fk_dues_type');
    }

    /** Household valid dapat digunakan untuk dues */
    public function test_valid_household_is_accepted_for_due(): void
    {
        $rw = $this->makeRw('DUE-I4');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-I4');
        $household = $this->makeHousehold($rw, 'H-DUE-I4');

        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ])->id;

        $this->assertGreaterThan(0, $id, 'Insert dues dengan Household valid harus diterima.');
        $this->assertNotNull(Due::where('id', $id)->first());
    }

    /** Referensi Household yang tidak ada ditolak */
    public function test_missing_household_is_rejected_by_fk_dues_household(): void
    {
        $rw = $this->makeRw('DUE-I5');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-I5');

        $this->assertInsertRejected('dues', [
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => 999999,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ], 'fk_dues_household');
    }

    /*---------------------------------------------------
      Delete restriction tests
    ---------------------------------------------------*/

    /** RW yang masih memiliki dues tidak dapat dihapus */
    public function test_rw_with_existing_dues_cannot_be_deleted(): void
    {
        // $rwForDue: RW yang akan dihapus dan menjadi dues.rw_id
        $rwForDue = $this->makeRw('DUE-D1-FKTEST');
        // $rwForParents: RW yang menjadi parent DueType dan Household (tidak ikut delete)
        $rwForParents = $this->makeRw('DUE-D2-FKTEST');

        $dueType = $this->makeDueType($rwForParents, 'IUR-DUE-D1-FKTEST');
        $household = $this->makeHousehold($rwForParents, 'H-DUE-D1-FKTEST');

        // Due dengan rw_id dari $rwForDue, tapi due_type dan household dari $rwForParents
        $due = Due::create([
            'rw_id' => $rwForDue->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ]);

        // Penghapusan $rwForDue harus DITOLAK oleh fk_dues_rw (isolasi constraint)
        $this->assertDeleteRejected('rws', $rwForDue->id, 'fk_dues_rw');
    }

    /** DueType yang masih memiliki dues tidak dapat dihapus */
    public function test_due_type_with_existing_dues_cannot_be_deleted(): void
    {
        $rw = $this->makeRw('DUE-D2');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-D2');
        $household = $this->makeHousehold($rw, 'H-DUE-D2');

        Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ]);

        $this->assertDeleteRejected('due_types', $dueType->id, 'fk_dues_type');
    }

    /** Household yang masih memiliki dues tidak dapat dihapus */
    public function test_household_with_existing_dues_cannot_be_deleted(): void
    {
        $rw = $this->makeRw('DUE-D3');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-D3');
        $household = $this->makeHousehold($rw, 'H-DUE-D3');

        Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ]);

        $this->assertDeleteRejected('households', $household->id, 'fk_dues_household');
    }

    /*---------------------------------------------------
      Default dan CHECK status tests
    ---------------------------------------------------*/

    /** Status default adalah `unpaid` */
    public function test_status_default_is_unpaid(): void
    {
        $rw = $this->makeRw('DUE-S1');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-S1');
        $household = $this->makeHousehold($rw, 'H-DUE-S1');

        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
        ])->id;

        $row = Due::where('id', $id)->first();
        $this->assertSame('unpaid', $row->status, 'Status default harus unpaid saat created_at.');
    }

    /** Lima status valid dapat disimpan */
    public function test_five_valid_status_can_be_saved(): void
    {
        $validStatuses = ['unpaid', 'partial', 'paid', 'cancelled', 'credited'];

        foreach ($validStatuses as $index => $status) {
            $rw = $this->makeRw('DUE-S2-'.$index);
            $dueType = $this->makeDueType($rw, 'IUR-DUE-S2-'.$index);
            $household = $this->makeHousehold($rw, 'H-DUE-S2-'.$index);

            $id = (int) Due::create([
                'rw_id' => $rw->id,
                'due_type_id' => $dueType->id,
                'household_id' => $household->id,
                'period_key' => '2027-01',
                'issued_at' => '2026-12-30',
                'due_date' => '2027-01-10',
                'amount' => 50000,
                'status' => $status,
            ])->id;

            $this->assertGreaterThan(0, $id, "Status '{$status}' harus diterima.");
            $row = Due::where('id', $id)->first();
            $this->assertSame($status, $row->status, "Status '{$status}' harus disimpan persis.");
        }
    }

    /** Status di luar daftar ditolak oleh CHECK constraint */
    public function test_invalid_status_is_rejected_by_chk_dues_status(): void
    {
        $rw = $this->makeRw('DUE-S3');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-S3');
        $household = $this->makeHousehold($rw, 'H-DUE-S3');

        $this->assertInsertRejected('dues', [
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'invalid_status',
        ], 'chk_dues_status');
    }

    /*---------------------------------------------------
      Unique constraint tests
    ---------------------------------------------------*/

    /** Kombinasi due_type_id + household_id + period_key yang sama ditolak */
    public function test_duplicate_due_type_household_period_is_rejected(): void
    {
        $rw = $this->makeRw('DUE-U1');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-U1');
        $household = $this->makeHousehold($rw, 'H-DUE-U1');

        // Insert dues pertama kali
        Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ]);

        // Coba insert yang sama → harus ditolak unique constraint
        $this->assertInsertRejected('dues', [
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 75000,
            'status' => 'paid',
        ], 'uq_dues_type_household_period');
    }

    /** Periode yang berbeda diperbolehkan */
    public function test_different_period_is_accepted(): void
    {
        $rw = $this->makeRw('DUE-U2');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-U2');
        $household = $this->makeHousehold($rw, 'H-DUE-U2');

        // Insert dues dengan periode 2027-01
        Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ]);

        // Insert dues dengan periode 2027-02 (same due_type + household → wajib diterima)
        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-02',
            'issued_at' => '2027-01-30',
            'due_date' => '2027-02-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ])->id;

        $this->assertGreaterThan(0, $id, 'Periode yang berbeda harus diterima untuk due_type + household yang sama.');
    }

    /** Household yang berbeda diperbolehkan */
    public function test_different_household_is_accepted(): void
    {
        $rw = $this->makeRw('DUE-U3');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-U3');

        $household1 = $this->makeHousehold($rw, 'H-DUE-U3-A', '001');
        $household2 = $this->makeHousehold($rw, 'H-DUE-U3-B', '002');

        // Insert dues untuk household berbeda → harus diterima
        $id1 = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household1->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ])->id;

        $id2 = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household2->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ])->id;

        $this->assertGreaterThan(0, $id2, 'Household yang berbeda harus diterima untuk periode yang sama.');
    }

    /** DueType yang berbeda diperbolehkan */
    public function test_different_due_type_is_accepted(): void
    {
        $rw = $this->makeRw('DUE-U4');
        $household = $this->makeHousehold($rw, 'H-DUE-U4');

        $dueType1 = $this->makeDueType($rw, 'IUR-DUE-U4A');
        $dueType2 = $this->makeDueType($rw, 'IUR-DUE-U4B');

        // Insert dues dengan due_type berbeda → harus diterima
        $id1 = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType1->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ])->id;

        $id2 = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType2->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
        ])->id;

        $this->assertGreaterThan(0, $id2, 'DueType yang berbeda harus diterima untuk household dan periode yang sama.');
    }
    /*---------------------------------------------------
      Nullable column tests
    ---------------------------------------------------*/

    /** period_start bisa NULL */
    public function test_period_start_can_be_null(): void
    {
        $rw = $this->makeRw('DUE-N1');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-N1');
        $household = $this->makeHousehold($rw, 'H-DUE-N1');

        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
            'period_start' => null,
        ])->id;

        $row = Due::where('id', $id)->first();
        $this->assertNull($row->period_start, 'period_start harus boleh NULL.');
    }

    /** period_end bisa NULL */
    public function test_period_end_can_be_null(): void
    {
        $rw = $this->makeRw('DUE-N2');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-N2');
        $household = $this->makeHousehold($rw, 'H-DUE-N2');

        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
            'period_end' => null,
        ])->id;

        $row = Due::where('id', $id)->first();
        $this->assertNull($row->period_end, 'period_end harus boleh NULL.');
    }

    /** due_date bisa NULL */
    public function test_due_date_can_be_null(): void
    {
        $rw = $this->makeRw('DUE-N3');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-N3');
        $household = $this->makeHousehold($rw, 'H-DUE-N3');

        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'amount' => 50000,
            'status' => 'unpaid',
            'due_date' => null,
        ])->id;

        $row = Due::where('id', $id)->first();
        $this->assertNull($row->due_date, 'due_date harus boleh NULL.');
    }

    /** notes bisa NULL */
    public function test_notes_can_be_null(): void
    {
        $rw = $this->makeRw('DUE-N4');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-N4');
        $household = $this->makeHousehold($rw, 'H-DUE-N4');

        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
            'notes' => null,
        ])->id;

        $row = Due::where('id', $id)->first();
        $this->assertNull($row->notes, 'notes harus boleh NULL.');
    }

    /** generated_at bisa NULL */
    public function test_generated_at_can_be_null(): void
    {
        $rw = $this->makeRw('DUE-N5');
        $dueType = $this->makeDueType($rw, 'IUR-DUE-N5');
        $household = $this->makeHousehold($rw, 'H-DUE-N5');

        $id = (int) Due::create([
            'rw_id' => $rw->id,
            'due_type_id' => $dueType->id,
            'household_id' => $household->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
            'generated_at' => null,
        ])->id;

        $row = Due::where('id', $id)->first();
        $this->assertNull($row->generated_at, 'generated_at harus boleh NULL.');
    }
}
