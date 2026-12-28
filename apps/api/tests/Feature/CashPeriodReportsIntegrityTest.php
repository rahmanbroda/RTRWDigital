<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashCategory;
use App\Models\CashPeriodClosing;
use App\Models\CashReport;
use App\Models\CashReportLine;
use App\Models\Rw;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.4d — integritas database (bukan validasi Laravel) untuk tabel
 * cash_period_closings, cash_reports, dan cash_report_lines di MySQL
 * (rt_rw_digital_test, guard aktif sebelum RefreshDatabase):
 *
 *  - FK valid & invalid: cash_period_closings (cash_accounts, users×2),
 *    cash_reports (cash_accounts, users, stored_files), cash_report_lines
 *    (cash_reports, cash_categories) — FK invalid ditolak MySQL.
 *  - Perilaku ON DELETE: RESTRICT (cash_account_id pada closings/reports,
 *    cash_report_id pada lines) dan SET NULL (closed_by, reopened_by,
 *    published_by, pdf_file_id, category_id) via forceDelete.
 *  - Unique uq_cash_closing_account_period: duplikat akun+periode ditolak;
 *    akun sama periode berbeda dan periode sama akun berbeda diterima.
 *  - Unique uq_cash_reports_account_period: duplikat akun+periode laporan
 *    ditolak; overlap periode berbeda diterima (unique hanya pasangan exact).
 *  - CHECK chk_cash_closing_month: 0 dan 13 ditolak; 1–12 diterima.
 *  - CHECK chk_cash_closing_status: 'settled' ditolak; open/closed/reopened
 *    diterima (kolasi utf8mb4_unicode_ci case-insensitive).
 *  - CHECK chk_cash_report_dates: period_end < period_start ditolak;
 *    tanggal sama (boundary >=) diterima.
 *  - CHECK chk_cash_report_status: 'finalized' ditolak; draft/published/
 *    archived diterima.
 *  - cash_report_lines: cash_report_id wajib (induk harus ada),
 *    category_id boleh NULL, tanpa kolom timestamp (baseline).
 *  - Default database: saldo 0, status 'open'/'draft', kolom audit/file
 *    nullable tanpa default.
 *  - Nilai negatif valid pada kolom BIGINT bersign (saldo & amount);
 *    entry_type tanpa CHECK (baseline) menerima nilai bebas (contoh:
 *    'total', 'adjustment').
 *
 * Business rules (perhitungan saldo, workflow tutup buku/buka kembali,
 * penerbitan laporan) BUKAN cakupan subfase ini — pekerjaan Service Layer
 * fase berikutnya, sehingga tidak diuji di sini.
 */
class CashPeriodReportsIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_cash_period_closing_rejected_when_cash_account_does_not_exist(): void
    {
        $this->expectException(QueryException::class);

        CashPeriodClosing::create([
            'cash_account_id' => 999999,
            'period_year' => 2027,
            'period_month' => 1,
        ]);
    }

    public function test_cash_period_closing_rejected_when_closed_by_user_does_not_exist(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I1', 'name' => 'RW Cash Period Closing Integrity 1']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I1',
            'account_name' => 'Kas Closing Integrity 1',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $this->expectException(QueryException::class);

        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 1,
            'closed_by' => 999999,
        ]);
    }

    public function test_cash_period_closing_rejected_when_reopened_by_user_does_not_exist(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I2', 'name' => 'RW Cash Period Closing Integrity 2']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I2',
            'account_name' => 'Kas Closing Integrity 2',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $this->expectException(QueryException::class);

        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 2,
            'reopened_by' => 999999,
        ]);
    }

    public function test_cash_period_closings_same_account_and_period_is_rejected_by_unique(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I3', 'name' => 'RW Cash Period Closing Integrity 3']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I3',
            'account_name' => 'Kas Closing Integrity 3',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 5,
        ]);

        // Duplikat tahun+bulan yang sama ditolak unique
        // uq_cash_closing_account_period.
        $this->expectException(QueryException::class);

        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 5,
        ]);
    }

    public function test_cash_period_closings_same_account_different_periods_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I4', 'name' => 'RW Cash Period Closing Integrity 4']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I4',
            'account_name' => 'Kas Closing Integrity 4',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 5,
        ]);
        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 6,
        ]);
        // Bulan yang sama tetapi tahun berbeda tetap valid.
        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2028,
            'period_month' => 5,
        ]);

        $this->assertSame(3, CashPeriodClosing::query()->where('cash_account_id', $account->id)->count());
    }

    public function test_cash_period_closings_same_period_different_accounts_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I5', 'name' => 'RW Cash Period Closing Integrity 5']);
        $first = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I5A',
            'account_name' => 'Kas Closing Integrity 5A',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $second = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I5B',
            'account_name' => 'Kas Closing Integrity 5B',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);

        CashPeriodClosing::create([
            'cash_account_id' => $first->id,
            'period_year' => 2027,
            'period_month' => 7,
        ]);
        // Akun berbeda dengan tahun+bulan sama diizinkan (unique mencakup
        // cash_account_id).
        CashPeriodClosing::create([
            'cash_account_id' => $second->id,
            'period_year' => 2027,
            'period_month' => 7,
        ]);

        $this->assertSame(2, CashPeriodClosing::query()->count());
    }

    public function test_cash_period_closings_month_below_range_is_rejected_by_check(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I6', 'name' => 'RW Cash Period Closing Integrity 6']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I6',
            'account_name' => 'Kas Closing Integrity 6',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        // period_month = 0 melanggar chk_cash_closing_month (BETWEEN 1 AND 12).
        $this->expectException(QueryException::class);

        DB::table('cash_period_closings')->insert([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 0,
            'opening_balance' => 0,
            'total_income' => 0,
            'total_expense' => 0,
            'closing_balance' => 0,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_cash_period_closings_month_above_range_is_rejected_by_check(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I7', 'name' => 'RW Cash Period Closing Integrity 7']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I7',
            'account_name' => 'Kas Closing Integrity 7',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        // period_month = 13 melanggar chk_cash_closing_month.
        $this->expectException(QueryException::class);

        DB::table('cash_period_closings')->insert([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 13,
            'opening_balance' => 0,
            'total_income' => 0,
            'total_expense' => 0,
            'closing_balance' => 0,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_cash_period_closings_invalid_status_is_rejected_by_check(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I8', 'name' => 'RW Cash Period Closing Integrity 8']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I8',
            'account_name' => 'Kas Closing Integrity 8',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        // 'settled' bukan {open, closed, reopened} → ditolak
        // chk_cash_closing_status.
        $this->expectException(QueryException::class);

        DB::table('cash_period_closings')->insert([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 9,
            'opening_balance' => 0,
            'total_income' => 0,
            'total_expense' => 0,
            'closing_balance' => 0,
            'status' => 'settled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_cash_period_closings_valid_statuses_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I9', 'name' => 'RW Cash Period Closing Integrity 9']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I9',
            'account_name' => 'Kas Closing Integrity 9',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $statuses = ['open', 'closed', 'reopened'];

        foreach ($statuses as $index => $status) {
            DB::table('cash_period_closings')->insert([
                'cash_account_id' => $account->id,
                'period_year' => 2027,
                'period_month' => $index + 1,
                'opening_balance' => 0,
                'total_income' => 0,
                'total_expense' => 0,
                'closing_balance' => 0,
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->assertSame(
            $statuses,
            CashPeriodClosing::query()->where('cash_account_id', $account->id)->orderBy('period_month')->pluck('status')->all(),
            'Ketiga status baseline harus tersimpan apa adanya (kolasi utf8mb4_unicode_ci case-insensitive).'
        );
    }

    public function test_cash_period_closings_defaults_match_baseline(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I10', 'name' => 'RW Cash Period Closing Integrity 10']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I10',
            'account_name' => 'Kas Closing Integrity 10',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        // Hanya kolom wajib yang diisi — sisanya memakai default database.
        DB::table('cash_period_closings')->insert([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('cash_period_closings')->where('cash_account_id', $account->id)->first();

        $this->assertSame(0, (int) $row->opening_balance, 'Default opening_balance harus 0.');
        $this->assertSame(0, (int) $row->total_income, 'Default total_income harus 0.');
        $this->assertSame(0, (int) $row->total_expense, 'Default total_expense harus 0.');
        $this->assertSame(0, (int) $row->closing_balance, 'Default closing_balance harus 0.');
        $this->assertSame('open', $row->status, 'Default status harus open.');
        $this->assertNull($row->closed_by, 'closed_by nullable tanpa default (NULL).');
        $this->assertNull($row->closed_at, 'closed_at nullable tanpa default (NULL).');
        $this->assertNull($row->reopened_by, 'reopened_by nullable tanpa default (NULL).');
        $this->assertNull($row->reopened_at, 'reopened_at nullable tanpa default (NULL).');
        $this->assertNull($row->reopen_reason, 'reopen_reason nullable tanpa default (NULL).');
    }

    public function test_cash_period_closings_timestamps_are_managed_by_eloquent(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I11', 'name' => 'RW Cash Period Closing Integrity 11']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I11',
            'account_name' => 'Kas Closing Integrity 11',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $closing = CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 11,
        ]);

        $this->assertNotNull($closing->created_at, 'created_at harus diisi Eloquent (§4).');
        $this->assertNotNull($closing->updated_at, 'updated_at harus diisi Eloquent (§4).');

        $row = DB::table('cash_period_closings')->where('id', $closing->id)->first();

        $this->assertNotNull($row->created_at, 'created_at database harus terisi nilai dari Eloquent.');
        $this->assertNotNull($row->updated_at, 'updated_at database harus terisi nilai dari Eloquent.');
    }

    public function test_cash_period_closings_negative_saldos_are_accepted_on_bigint_signed_columns(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I12', 'name' => 'RW Cash Period Closing Integrity 12']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I12',
            'account_name' => 'Kas Closing Integrity 12',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        // opening_balance/closing_balance BIGINT bersign (baseline) → negatif valid.
        $closing = CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 12,
            'opening_balance' => -250000,
            'total_income' => 100000,
            'total_expense' => 450000,
            'closing_balance' => -600000,
            'status' => 'open',
        ]);

        $fresh = $closing->fresh();

        $this->assertSame(-250000, $fresh->opening_balance);
        $this->assertSame(-600000, $fresh->closing_balance);
        $this->assertSame(100000, $fresh->total_income);
        $this->assertSame(450000, $fresh->total_expense);
    }

    public function test_cash_period_closing_user_deletion_sets_actor_to_null(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I13', 'name' => 'RW Cash Period Closing Integrity 13']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I13',
            'account_name' => 'Kas Closing Integrity 13',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $closer = User::create(['username' => 'penutup-cpc-i13', 'password' => 'nilai-uji-aman']);
        $reopener = User::create(['username' => 'pembuka-cpc-i13', 'password' => 'nilai-uji-aman']);

        $closing = CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 8,
            'status' => 'closed',
            'closed_by' => $closer->id,
            'closed_at' => '2027-08-31 21:00:00',
            'reopened_by' => $reopener->id,
            'reopened_at' => '2027-09-01 08:00:00',
        ]);

        // FK ON DELETE SET NULL: penghapusan user (forceDelete karena User
        // memakai SoftDeletes) men-set closed_by dan reopened_by menjadi NULL.
        $closer->forceDelete();
        $reopener->forceDelete();

        $fresh = $closing->fresh();

        $this->assertNull($fresh->closed_by, 'closed_by harus menjadi NULL saat user penutup dihapus.');
        $this->assertNull($fresh->reopened_by, 'reopened_by harus menjadi NULL saat user pembuka kembali dihapus.');
        // Kolom periode/saldo tidak boleh ikut berubah.
        $this->assertSame(2027, $fresh->period_year);
        $this->assertSame(8, $fresh->period_month);
    }

    public function test_cash_period_closing_cash_account_deletion_is_restricted(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-I14', 'name' => 'RW Cash Period Closing Integrity 14']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-I14',
            'account_name' => 'Kas Closing Integrity 14',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 4,
        ]);

        // fk_cash_closing_account ON DELETE RESTRICT → penghapusan akun kas
        // yang masih punya penutupan ditolak.
        $this->expectException(QueryException::class);

        $account->delete();
    }

    public function test_cash_reports_same_account_and_period_is_rejected_by_unique(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I1', 'name' => 'RW Cash Report Integrity 1']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I1',
            'account_name' => 'Kas Report Integrity 1',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
        ]);

        // Duplikat akun + periode yang sama ditolak uq_cash_reports_account_period.
        $this->expectException(QueryException::class);

        CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
        ]);
    }

    public function test_cash_reports_same_account_overlapping_but_different_periods_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I2', 'name' => 'RW Cash Report Integrity 2']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I2',
            'account_name' => 'Kas Report Integrity 2',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        // Baseline unique hanya pada pasangan (cash_account_id, period_start,
        // period_end) — periode berbeda (bahkan overlap) diizinkan; mencegah
        // overlap penuh adalah aturan Service Layer fase berikutnya.
        CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
        ]);
        CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-01-15',
            'period_end' => '2027-02-15',
        ]);

        $this->assertSame(2, CashReport::query()->where('cash_account_id', $account->id)->count());
    }

    public function test_cash_reports_end_before_start_is_rejected_by_check(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I3', 'name' => 'RW Cash Report Integrity 3']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I3',
            'account_name' => 'Kas Report Integrity 3',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        // period_end < period_start melanggar chk_cash_report_dates.
        $this->expectException(QueryException::class);

        DB::table('cash_reports')->insert([
            'cash_account_id' => $account->id,
            'period_start' => '2027-03-31',
            'period_end' => '2027-03-01',
            'report_status' => 'draft',
            'opening_balance' => 0,
            'total_income' => 0,
            'total_expense' => 0,
            'closing_balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_cash_reports_invalid_report_status_is_rejected_by_check(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I4', 'name' => 'RW Cash Report Integrity 4']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I4',
            'account_name' => 'Kas Report Integrity 4',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        // 'finalized' bukan {draft, published, archived} → ditolak
        // chk_cash_report_status.
        $this->expectException(QueryException::class);

        DB::table('cash_reports')->insert([
            'cash_account_id' => $account->id,
            'period_start' => '2027-04-01',
            'period_end' => '2027-04-30',
            'report_status' => 'finalized',
            'opening_balance' => 0,
            'total_income' => 0,
            'total_expense' => 0,
            'closing_balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_cash_reports_valid_statuses_and_equal_dates_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I5', 'name' => 'RW Cash Report Integrity 5']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I5',
            'account_name' => 'Kas Report Integrity 5',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        // Status valid + tanggal sama (boundary >= pada chk_cash_report_dates).
        DB::table('cash_reports')->insert([
            'cash_account_id' => $account->id,
            'period_start' => '2027-05-01',
            'period_end' => '2027-05-01',
            'report_status' => 'published',
            'opening_balance' => 0,
            'total_income' => 0,
            'total_expense' => 0,
            'closing_balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cash_reports')->insert([
            'cash_account_id' => $account->id,
            'period_start' => '2027-06-01',
            'period_end' => '2027-06-30',
            'report_status' => 'archived',
            'opening_balance' => 0,
            'total_income' => 0,
            'total_expense' => 0,
            'closing_balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $statuses = CashReport::query()->where('cash_account_id', $account->id)->orderBy('period_start')->pluck('report_status')->all();

        $this->assertSame(['published', 'archived'], $statuses);
    }

    public function test_cash_reports_defaults_match_baseline(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I6', 'name' => 'RW Cash Report Integrity 6']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I6',
            'account_name' => 'Kas Report Integrity 6',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        DB::table('cash_reports')->insert([
            'cash_account_id' => $account->id,
            'period_start' => '2027-07-01',
            'period_end' => '2027-07-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('cash_reports')->where('cash_account_id', $account->id)->first();

        $this->assertSame('draft', $row->report_status, 'Default report_status harus draft.');
        $this->assertSame(0, (int) $row->opening_balance, 'Default opening_balance harus 0.');
        $this->assertSame(0, (int) $row->total_income, 'Default total_income harus 0.');
        $this->assertSame(0, (int) $row->total_expense, 'Default total_expense harus 0.');
        $this->assertSame(0, (int) $row->closing_balance, 'Default closing_balance harus 0.');
        $this->assertNull($row->published_at, 'published_at nullable tanpa default (NULL).');
        $this->assertNull($row->published_by, 'published_by nullable tanpa default (NULL).');
        $this->assertNull($row->pdf_file_id, 'pdf_file_id nullable tanpa default (NULL).');
        $this->assertNull($row->notes, 'notes nullable tanpa default (NULL).');
    }

    public function test_cash_reports_pdf_file_deletion_sets_pdf_file_id_to_null(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I7', 'name' => 'RW Cash Report Integrity 7']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I7',
            'account_name' => 'Kas Report Integrity 7',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $publisher = User::create(['username' => 'penerbit-cpr-i7', 'password' => 'nilai-uji-aman']);
        $pdf = StoredFile::create([
            'disk' => 'private',
            'storage_path' => 'private/2027/07/laporan-juli.pdf',
            'original_filename' => 'laporan-juli.pdf',
            'generated_filename' => 'c3d4e5f6a7b8.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 1024,
            'sha256_hash' => str_repeat("\xc3", 32),
            'classification' => 'internal',
            'uploaded_by' => $publisher->id,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-07-01',
            'period_end' => '2027-07-31',
            'report_status' => 'published',
            'published_by' => $publisher->id,
            'pdf_file_id' => $pdf->id,
        ]);

        // FK ON DELETE SET NULL: penghapusan file PDF men-set pdf_file_id NULL.
        $pdf->forceDelete();

        $fresh = $report->fresh();

        $this->assertNull($fresh->pdf_file_id, 'pdf_file_id harus menjadi NULL saat file PDF dihapus.');
        $this->assertSame($publisher->id, $fresh->published_by, 'published_by tidak boleh ikut terpengaruh.');
    }

    public function test_cash_reports_publisher_deletion_sets_published_by_to_null(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I8', 'name' => 'RW Cash Report Integrity 8']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I8',
            'account_name' => 'Kas Report Integrity 8',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $publisher = User::create(['username' => 'penerbit-cpr-i8', 'password' => 'nilai-uji-aman']);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-08-01',
            'period_end' => '2027-08-31',
            'published_by' => $publisher->id,
            'published_at' => '2027-09-01 07:00:00',
        ]);

        $publisher->forceDelete();

        $fresh = $report->fresh();

        $this->assertNull($fresh->published_by, 'published_by harus menjadi NULL saat penerbit dihapus.');
        $this->assertNotNull($fresh->published_at, 'published_at bukan FK dan tidak boleh ikut ter-set NULL.');
    }

    public function test_cash_reports_cash_account_deletion_is_restricted(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I9', 'name' => 'RW Cash Report Integrity 9']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I9',
            'account_name' => 'Kas Report Integrity 9',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-09-01',
            'period_end' => '2027-09-30',
        ]);

        // fk_cash_reports_account ON DELETE RESTRICT → penghapusan akun kas
        // yang masih punya laporan ditolak.
        $this->expectException(QueryException::class);

        $account->delete();
    }

    public function test_cash_report_lines_require_existing_parent_report(): void
    {
        // cash_report_id tidak ada → ditolak fk_cash_report_lines_report.
        $this->expectException(QueryException::class);

        DB::table('cash_report_lines')->insert([
            'cash_report_id' => 999999,
            'entry_type' => 'income',
            'line_label' => 'Baris Tanpa Induk',
            'amount' => 100000,
            'sort_order' => 1,
        ]);
    }

    public function test_cash_report_lines_reject_invalid_category(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I10', 'name' => 'RW Cash Report Integrity 10']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I10',
            'account_name' => 'Kas Report Integrity 10',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-10-01',
            'period_end' => '2027-10-31',
        ]);

        // category_id tidak ada → ditolak fk_cash_report_lines_category.
        $this->expectException(QueryException::class);

        DB::table('cash_report_lines')->insert([
            'cash_report_id' => $report->id,
            'category_id' => 999999,
            'entry_type' => 'income',
            'line_label' => 'Baris Kategori Salah',
            'amount' => 100000,
            'sort_order' => 1,
        ]);
    }

    public function test_cash_report_lines_accept_null_category_id(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I11', 'name' => 'RW Cash Report Integrity 11']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I11',
            'account_name' => 'Kas Report Integrity 11',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-11-01',
            'period_end' => '2027-11-30',
        ]);

        // category_id nullable (baseline) → NULL valid, termasuk untuk baris
        // agregat "total" tanpa kategori.
        CashReportLine::create([
            'cash_report_id' => $report->id,
            'category_id' => null,
            'entry_type' => 'total',
            'line_label' => 'Total Akhir',
            'amount' => 1250000,
            'sort_order' => 99,
        ]);

        $line = CashReportLine::query()->sole();

        $this->assertNull($line->category_id);
        $this->assertNull($line->category);
        $this->assertSame(99, $line->sort_order, 'sort_order default 0; nilai eksplisit 99 tersimpan.');
    }

    public function test_cash_report_lines_accept_baseline_entry_type_values_without_check(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I12', 'name' => 'RW Cash Report Integrity 12']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I12',
            'account_name' => 'Kas Report Integrity 12',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-12-01',
            'period_end' => '2027-12-31',
        ]);

        // Tidak ada CHECK pada entry_type (baseline); nilai valid baseline
        // cash_entries tetap diterima.
        $types = ['income', 'expense', 'total'];

        foreach ($types as $index => $type) {
            CashReportLine::create([
                'cash_report_id' => $report->id,
                'category_id' => null,
                'entry_type' => $type,
                'line_label' => 'Baris '.$type,
                'amount' => 1000 * ($index + 1),
                'sort_order' => $index + 1,
            ]);
        }

        $this->assertSame(
            $types,
            CashReportLine::query()->where('cash_report_id', $report->id)->orderBy('sort_order')->pluck('entry_type')->all()
        );
    }

    public function test_cash_report_lines_parent_report_deletion_is_restricted(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I13', 'name' => 'RW Cash Report Integrity 13']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I13',
            'account_name' => 'Kas Report Integrity 13',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2028-01-01',
            'period_end' => '2028-01-31',
        ]);

        CashReportLine::create([
            'cash_report_id' => $report->id,
            'category_id' => null,
            'entry_type' => 'income',
            'line_label' => 'Penerimaan',
            'amount' => 50000,
            'sort_order' => 1,
        ]);

        // fk_cash_report_lines_report ON DELETE RESTRICT → penghapusan
        // laporan induk yang masih punya baris ditolak.
        $this->expectException(QueryException::class);

        $report->delete();
    }

    public function test_cash_report_lines_category_deletion_sets_category_to_null(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I14', 'name' => 'RW Cash Report Integrity 14']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I14',
            'account_name' => 'Kas Report Integrity 14',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $category = CashCategory::create([
            'rw_id' => $rw->id,
            'cash_account_id' => $account->id,
            'category_type' => 'income',
            'category_code' => 'SB',
            'name' => 'Sedekah/Bisyarah',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2028-02-01',
            'period_end' => '2028-02-29',
        ]);

        $line = CashReportLine::create([
            'cash_report_id' => $report->id,
            'category_id' => $category->id,
            'entry_type' => 'income',
            'line_label' => 'Sedekah/Bisyarah',
            'amount' => 30000,
            'sort_order' => 1,
        ]);

        // FK ON DELETE SET NULL: penghapusan kategori men-set category_id NULL
        // tanpa menghapus baris laporan.
        $category->forceDelete();

        $fresh = $line->fresh();

        $this->assertNotNull($fresh, 'Baris laporan tidak boleh ikut terhapus saat kategorinya dihapus.');
        $this->assertNull($fresh->category_id, 'category_id harus menjadi NULL saat kategori dihapus.');
        $this->assertSame('income', $fresh->entry_type, 'entry_type tidak boleh ikut berubah.');
    }

    public function test_cash_report_lines_no_timestamp_columns_on_database(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I15', 'name' => 'RW Cash Report Integrity 15']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I15',
            'account_name' => 'Kas Report Integrity 15',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2028-03-01',
            'period_end' => '2028-03-31',
        ]);

        $line = CashReportLine::create([
            'cash_report_id' => $report->id,
            'category_id' => null,
            'entry_type' => 'expense',
            'line_label' => 'Belanja Operasional',
            'amount' => 45000,
            'sort_order' => 1,
        ]);

        // Baris hanya memiliki 7 kolom baseline — tidak ada created_at /
        // updated_at (model $timestamps = false).
        $row = DB::table('cash_report_lines')->where('id', $line->id)->first();

        $this->assertObjectNotHasProperty('created_at', $row, 'cash_report_lines tidak boleh memiliki kolom created_at.');
        $this->assertObjectNotHasProperty('updated_at', $row, 'cash_report_lines tidak boleh memiliki kolom updated_at.');
        $this->assertSame(45000, (int) $row->amount);
        $this->assertSame(1, (int) $row->sort_order);
    }

    public function test_cash_report_lines_amount_accepts_negative_values_on_bigint_signed_column(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-I16', 'name' => 'RW Cash Report Integrity 16']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-I16',
            'account_name' => 'Kas Report Integrity 16',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2028-04-01',
            'period_end' => '2028-04-30',
        ]);

        // amount BIGINT bersign (baseline, tanpa default) → negatif valid.
        $line = CashReportLine::create([
            'cash_report_id' => $report->id,
            'category_id' => null,
            'entry_type' => 'adjustment',
            'line_label' => 'Koreksi',
            'amount' => -15000,
            'sort_order' => 1,
        ]);

        $this->assertSame(-15000, $line->fresh()->amount);
    }
}
