<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashCategory;
use App\Models\CashPeriodClosing;
use App\Models\CashReport;
use App\Models\CashReportLine;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\StoredFile;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.4d — pengujian model CashPeriodClosing, CashReport, dan
 * CashReportLine: pemetaan tabel & `$fillable` eksplisit persis spesifikasi
 * (id/created_at/updated_at tidak fillable), cast (CashPeriodClosing:
 * period_year/period_month/saldo integer, closed_at/reopened_at datetime;
 * CashReport: period_start/period_end date, published_at datetime, saldo
 * integer; CashReportLine: amount/sort_order integer), kebijakan timestamp
 * (§4: CashPeriodClosing & CashReport memakai timestamp Eloquent;
 * CashReportLine `$timestamps = false` karena baseline tanpa
 * created_at/updated_at), tanpa SoftDeletes, relasi maju
 * (cashAccount/closedBy/reopenedBy; cashAccount/publishedBy/pdfFile/lines;
 * cashReport/category), serta relasi balik aditif pada CashAccount,
 * CashCategory, User, dan StoredFile.
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard; fixture hanya data uji aman (bukan data sensitif nyata).
 */
class CashPeriodReportsModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_map_to_expected_tables_with_correct_timestamp_policy_and_no_soft_deletes(): void
    {
        $closing = new CashPeriodClosing;
        $report = new CashReport;
        $line = new CashReportLine;

        $this->assertSame('cash_period_closings', $closing->getTable(), 'CashPeriodClosing harus memetakan tabel cash_period_closings.');
        $this->assertSame('cash_reports', $report->getTable(), 'CashReport harus memetakan tabel cash_reports.');
        $this->assertSame('cash_report_lines', $line->getTable(), 'CashReportLine harus memetakan tabel cash_report_lines.');

        // §4: closings & reports memakai timestamp Eloquent; lines tidak
        // memiliki kolom timestamp pada baseline → $timestamps = false.
        $this->assertTrue($closing->usesTimestamps(), 'CashPeriodClosing harus memakai timestamp Eloquent.');
        $this->assertTrue($report->usesTimestamps(), 'CashReport harus memakai timestamp Eloquent.');
        $this->assertFalse($line->usesTimestamps(), 'CashReportLine tidak boleh memakai timestamp (baseline tanpa created_at/updated_at).');

        foreach ([CashPeriodClosing::class, CashReport::class, CashReportLine::class] as $class) {
            $this->assertNotContains(SoftDeletes::class, class_uses_recursive($class), "{$class} tidak boleh memakai SoftDeletes.");
        }
    }

    public function test_fillables_are_exact_and_exclude_id_and_timestamps(): void
    {
        $expectations = [
            CashPeriodClosing::class => [
                'cash_account_id',
                'period_year',
                'period_month',
                'opening_balance',
                'total_income',
                'total_expense',
                'closing_balance',
                'status',
                'closed_by',
                'closed_at',
                'reopened_by',
                'reopened_at',
                'reopen_reason',
            ],
            CashReport::class => [
                'cash_account_id',
                'period_start',
                'period_end',
                'report_status',
                'opening_balance',
                'total_income',
                'total_expense',
                'closing_balance',
                'published_at',
                'published_by',
                'pdf_file_id',
                'notes',
            ],
            CashReportLine::class => [
                'cash_report_id',
                'category_id',
                'entry_type',
                'line_label',
                'amount',
                'sort_order',
            ],
        ];

        foreach ($expectations as $class => $expected) {
            $fillable = (new $class)->getFillable();

            $this->assertSame($expected, $fillable, "\$fillable {$class} harus persis sesuai spesifikasi.");

            foreach (['id', 'created_at', 'updated_at'] as $column) {
                $this->assertNotContains($column, $fillable, "{$class}.{$column} tidak boleh masuk \$fillable.");
            }
        }
    }

    public function test_cash_period_closing_relations_with_fixtures(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-M1', 'name' => 'RW Cash Period Closing Model 1']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-M1',
            'account_name' => 'Kas Closing Model 1',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $closer = User::create(['username' => 'penutup-cpc-m1', 'password' => 'nilai-uji-aman']);
        $reopener = User::create(['username' => 'pembuka-cpc-m1', 'password' => 'nilai-uji-aman']);

        $closing = CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 1,
            'opening_balance' => 0,
            'total_income' => 1500000,
            'total_expense' => 450000,
            'closing_balance' => 1050000,
            'status' => 'closed',
            'closed_by' => $closer->id,
            'closed_at' => '2027-01-31 23:30:00',
            'reopened_by' => null,
            'reopened_at' => null,
            'reopen_reason' => null,
        ]);

        $fresh = $closing->fresh();

        $this->assertInstanceOf(BelongsTo::class, $fresh->cashAccount());
        $this->assertInstanceOf(BelongsTo::class, $fresh->closedBy());
        $this->assertInstanceOf(BelongsTo::class, $fresh->reopenedBy());

        $this->assertSame($account->id, $fresh->cashAccount?->id);
        $this->assertSame($closer->id, $fresh->closedBy?->id);
        $this->assertNull($fresh->reopenedBy, 'reopenedBy() harus null ketika reopened_by null.');
        $this->assertSame(2027, $fresh->period_year);
        $this->assertSame(1, $fresh->period_month);
        $this->assertSame(1050000, $fresh->closing_balance);
        $this->assertInstanceOf(CarbonInterface::class, $fresh->closed_at);
        $this->assertSame('2027-01-31', $fresh->closed_at->toDateString());
        $this->assertNull($fresh->reopened_at);
        $this->assertSame('closed', $fresh->status, 'status harus tetap string tanpa cast otomatis.');
        $this->assertNotNull($fresh->created_at, 'created_at harus diisi Eloquent.');
        $this->assertNotNull($fresh->updated_at, 'updated_at harus diisi Eloquent.');
    }

    public function test_cash_period_closing_casts_match_specification(): void
    {
        $casts = (new CashPeriodClosing)->getCasts();

        $this->assertSame('integer', $casts['period_year'] ?? null, 'CashPeriodClosing.period_year harus di-cast integer.');
        $this->assertSame('integer', $casts['period_month'] ?? null, 'CashPeriodClosing.period_month harus di-cast integer.');
        $this->assertSame('integer', $casts['opening_balance'] ?? null, 'CashPeriodClosing.opening_balance harus di-cast integer.');
        $this->assertSame('integer', $casts['total_income'] ?? null, 'CashPeriodClosing.total_income harus di-cast integer.');
        $this->assertSame('integer', $casts['total_expense'] ?? null, 'CashPeriodClosing.total_expense harus di-cast integer.');
        $this->assertSame('integer', $casts['closing_balance'] ?? null, 'CashPeriodClosing.closing_balance harus di-cast integer.');
        $this->assertSame('datetime', $casts['closed_at'] ?? null, 'CashPeriodClosing.closed_at harus di-cast datetime.');
        $this->assertSame('datetime', $casts['reopened_at'] ?? null, 'CashPeriodClosing.reopened_at harus di-cast datetime.');

        // status tidak di-cast otomatis (nilai tetap string apa adanya).
        $this->assertArrayNotHasKey('status', $casts, 'status tidak boleh di-cast otomatis.');
    }

    public function test_cash_report_casts_match_specification(): void
    {
        $casts = (new CashReport)->getCasts();

        $this->assertSame('date', $casts['period_start'] ?? null, 'CashReport.period_start harus di-cast date.');
        $this->assertSame('date', $casts['period_end'] ?? null, 'CashReport.period_end harus di-cast date.');
        $this->assertSame('datetime', $casts['published_at'] ?? null, 'CashReport.published_at harus di-cast datetime.');
        $this->assertSame('integer', $casts['opening_balance'] ?? null, 'CashReport.opening_balance harus di-cast integer.');
        $this->assertSame('integer', $casts['total_income'] ?? null, 'CashReport.total_income harus di-cast integer.');
        $this->assertSame('integer', $casts['total_expense'] ?? null, 'CashReport.total_expense harus di-cast integer.');
        $this->assertSame('integer', $casts['closing_balance'] ?? null, 'CashReport.closing_balance harus di-cast integer.');

        // report_status tidak di-cast otomatis.
        $this->assertArrayNotHasKey('report_status', $casts, 'report_status tidak boleh di-cast otomatis.');
    }

    public function test_cash_report_line_casts_match_specification(): void
    {
        $casts = (new CashReportLine)->getCasts();

        $this->assertSame('integer', $casts['amount'] ?? null, 'CashReportLine.amount harus di-cast integer.');
        $this->assertSame('integer', $casts['sort_order'] ?? null, 'CashReportLine.sort_order harus di-cast integer.');

        // entry_type / line_label tidak di-cast otomatis (tidak ada CHECK
        // constraint baseline pada entry_type).
        $this->assertArrayNotHasKey('entry_type', $casts, 'entry_type tidak boleh di-cast otomatis.');
        $this->assertArrayNotHasKey('line_label', $casts, 'line_label tidak boleh di-cast otomatis.');
    }

    public function test_cash_period_closing_reopened_relation_with_fixtures(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-M2', 'name' => 'RW Cash Period Closing Model 2']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '002']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rt',
            'rt_id' => $rt->id,
            'account_code' => 'KAS-CPC-M2',
            'account_name' => 'Kas Closing Model 2',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $closer = User::create(['username' => 'penutup-cpc-m2', 'password' => 'nilai-uji-aman']);
        $reopener = User::create(['username' => 'pembuka-cpc-m2', 'password' => 'nilai-uji-aman']);

        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2026,
            'period_month' => 12,
            'opening_balance' => 500000,
            'total_income' => 0,
            'total_expense' => 0,
            'closing_balance' => 500000,
            'status' => 'reopened',
            'closed_by' => $closer->id,
            'closed_at' => '2026-12-31 22:00:00',
            'reopened_by' => $reopener->id,
            'reopened_at' => '2027-01-05 09:00:00',
            'reopen_reason' => 'Ada entri yang belum sesuai',
        ]);

        $fresh = CashPeriodClosing::query()->sole();

        $this->assertSame($closer->id, $fresh->closedBy?->id, 'closedBy() harus terhubung ke user penutup.');
        $this->assertSame($reopener->id, $fresh->reopenedBy?->id, 'reopenedBy() harus terhubung ke user pembuka kembali.');
        $this->assertInstanceOf(CarbonInterface::class, $fresh->reopened_at, 'reopened_at harus di-cast datetime.');
        $this->assertSame('Ada entri yang belum sesuai', $fresh->reopen_reason);
        $this->assertSame('reopened', $fresh->status);
    }

    public function test_cash_report_relations_with_fixtures(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-M1', 'name' => 'RW Cash Report Model 1']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-M1',
            'account_name' => 'Kas Report Model 1',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $publisher = User::create(['username' => 'penerbit-cpr-m1', 'password' => 'nilai-uji-aman']);
        $pdf = StoredFile::create([
            'disk' => 'private',
            'storage_path' => 'private/2027/01/laporan-kas.pdf',
            'original_filename' => 'laporan-kas.pdf',
            'generated_filename' => 'a1b2c3d4e5f6.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 1024,
            'sha256_hash' => str_repeat("\xa1", 32),
            'classification' => 'internal',
            'uploaded_by' => $publisher->id,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
            'report_status' => 'published',
            'opening_balance' => 100000,
            'total_income' => 250000,
            'total_expense' => 75000,
            'closing_balance' => 275000,
            'published_at' => '2027-02-01 08:00:00',
            'published_by' => $publisher->id,
            'pdf_file_id' => $pdf->id,
            'notes' => 'Laporan Januari 2027',
        ]);

        $fresh = $report->fresh();

        $this->assertInstanceOf(BelongsTo::class, $fresh->cashAccount());
        $this->assertInstanceOf(BelongsTo::class, $fresh->publishedBy());
        $this->assertInstanceOf(BelongsTo::class, $fresh->pdfFile());
        $this->assertInstanceOf(HasMany::class, $fresh->lines());

        $this->assertSame($account->id, $fresh->cashAccount?->id);
        $this->assertSame($publisher->id, $fresh->publishedBy?->id);
        $this->assertSame($pdf->id, $fresh->pdfFile?->id, 'pdfFile() harus terhubung ke stored_files (FK PDF).');
        $this->assertSame('2027-01', $fresh->period_start->format('Y-m'), 'period_start harus di-cast date.');
        $this->assertSame('2027-01-31', $fresh->period_end->toDateString(), 'period_end harus di-cast date.');
        $this->assertSame(275000, $fresh->closing_balance);
        $this->assertInstanceOf(CarbonInterface::class, $fresh->published_at);
        $this->assertSame('2027-02-01', $fresh->published_at->toDateString());
        $this->assertSame('published', $fresh->report_status, 'report_status harus tetap string tanpa cast otomatis.');
        $this->assertCount(0, $fresh->lines, 'lines() kosong ketika belum ada baris laporan.');
        $this->assertNotNull($fresh->created_at, 'created_at harus diisi Eloquent.');
        $this->assertNotNull($fresh->updated_at, 'updated_at harus diisi Eloquent.');
    }

    public function test_cash_report_lines_relation_with_fixtures(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-M2', 'name' => 'RW Cash Report Model 2']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-M2',
            'account_name' => 'Kas Report Model 2',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $category = CashCategory::create([
            'rw_id' => $rw->id,
            'cash_account_id' => $account->id,
            'category_type' => 'income',
            'category_code' => 'IUM',
            'name' => 'Iuran Warga',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-02-01',
            'period_end' => '2027-02-28',
            'report_status' => 'draft',
            'opening_balance' => 0,
            'total_income' => 900000,
            'total_expense' => 0,
            'closing_balance' => 900000,
            'published_at' => null,
            'published_by' => null,
            'pdf_file_id' => null,
            'notes' => null,
        ]);

        $line = CashReportLine::create([
            'cash_report_id' => $report->id,
            'category_id' => $category->id,
            'entry_type' => 'income',
            'line_label' => 'Penerimaan Iuran Warga',
            'amount' => 900000,
            'sort_order' => 1,
        ]);

        $fresh = $line->fresh();

        $this->assertInstanceOf(BelongsTo::class, $fresh->cashReport());
        $this->assertInstanceOf(BelongsTo::class, $fresh->category());
        $this->assertSame($report->id, $fresh->cashReport?->id);
        $this->assertSame($category->id, $fresh->category?->id);
        $this->assertSame(900000, $fresh->amount);
        $this->assertSame(1, $fresh->sort_order);
        $this->assertSame('income', $fresh->entry_type, 'entry_type tetap string (tidak ada cast/CHECK pada fase ini).');
        $this->assertFalse($fresh->usesTimestamps(), 'CashReportLine tidak memakai timestamp (baseline tanpa created_at/updated_at).');

        // Relasi balik hasMany pada CashReport->lines().
        $this->assertCount(1, $report->fresh()->lines, 'CashReport->lines() harus memuat baris laporan.');
    }

    public function test_cash_period_closing_reverse_relations_on_existing_models(): void
    {
        $rw = Rw::create(['code' => 'RW-CPC-R1', 'name' => 'RW Cash Period Closing Reverse 1']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPC-R1',
            'account_name' => 'Kas Closing Reverse 1',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $closer = User::create(['username' => 'penutup-cpc-r1', 'password' => 'nilai-uji-aman']);
        $reopener = User::create(['username' => 'pembuka-cpc-r1', 'password' => 'nilai-uji-aman']);

        CashPeriodClosing::create([
            'cash_account_id' => $account->id,
            'period_year' => 2027,
            'period_month' => 3,
            'opening_balance' => 0,
            'total_income' => 0,
            'total_expense' => 0,
            'closing_balance' => 0,
            'status' => 'open',
            'closed_by' => $closer->id,
            'closed_at' => null,
            'reopened_by' => $reopener->id,
            'reopened_at' => '2027-04-02 10:00:00',
            'reopen_reason' => 'Audit tengah periode',
        ]);

        // Relasi maju sudah diuji terpisah; di sini hanya relasi balik aditif.
        $this->assertInstanceOf(HasMany::class, $account->periodClosings());
        $this->assertCount(1, $account->periodClosings, 'CashAccount->periodClosings() harus memuat penutupan akun tsb.');

        $this->assertInstanceOf(HasMany::class, $closer->periodClosingsClosed());
        $this->assertSame(1, $closer->periodClosingsClosed()->count(), 'User->periodClosingsClosed() harus memuat penutupan yang ditutup user tsb.');

        $this->assertInstanceOf(HasMany::class, $reopener->periodClosingsReopened());
        $this->assertSame(1, $reopener->periodClosingsReopened()->count(), 'User->periodClosingsReopened() harus memuat penutupan yang dibuka kembali user tsb.');

        // Tidak ada duplikasi relasi lama pada CashAccount.
        $this->assertTrue(method_exists($account, 'cashEntries'), 'Relasi lama CashAccount->cashEntries() harus tetap tersedia.');
        $this->assertTrue(method_exists($account, 'transfersAsSource'), 'Relasi lama CashAccount->transfersAsSource() harus tetap tersedia.');
        $this->assertTrue(method_exists($account, 'transfersAsDestination'), 'Relasi lama CashAccount->transfersAsDestination() harus tetap tersedia.');
    }

    public function test_cash_report_reverse_relations_on_existing_models(): void
    {
        $rw = Rw::create(['code' => 'RW-CPR-R1', 'name' => 'RW Cash Report Reverse 1']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CPR-R1',
            'account_name' => 'Kas Report Reverse 1',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $category = CashCategory::create([
            'rw_id' => $rw->id,
            'cash_account_id' => $account->id,
            'category_type' => 'expense',
            'category_code' => 'KO',
            'name' => 'Koordinasi',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $publisher = User::create(['username' => 'penerbit-cpr-r1', 'password' => 'nilai-uji-aman']);
        $pdf = StoredFile::create([
            'disk' => 'public',
            'storage_path' => 'private/2027/03/rekap-kas.pdf',
            'original_filename' => 'rekap-kas.pdf',
            'generated_filename' => 'b2c3d4e5f6a7.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 512,
            'sha256_hash' => str_repeat("\xb2", 32),
            'classification' => 'internal',
            'uploaded_by' => $publisher->id,
        ]);

        $report = CashReport::create([
            'cash_account_id' => $account->id,
            'period_start' => '2027-03-01',
            'period_end' => '2027-03-31',
            'report_status' => 'published',
            'opening_balance' => 0,
            'total_income' => 0,
            'total_expense' => 120000,
            'closing_balance' => -120000,
            'published_at' => '2027-04-01 09:00:00',
            'published_by' => $publisher->id,
            'pdf_file_id' => $pdf->id,
            'notes' => 'Rekap Maret 2027',
        ]);

        CashReportLine::create([
            'cash_report_id' => $report->id,
            'category_id' => $category->id,
            'entry_type' => 'expense',
            'line_label' => 'Biaya Koordinasi',
            'amount' => 120000,
            'sort_order' => 1,
        ]);

        // Relasi balik aditif pada CashAccount, CashCategory, User, StoredFile.
        $this->assertInstanceOf(HasMany::class, $account->reports());
        $this->assertCount(1, $account->reports, 'CashAccount->reports() harus memuat laporan akun tsb.');

        $this->assertInstanceOf(HasMany::class, $category->reportLines());
        $this->assertCount(1, $category->reportLines, 'CashCategory->reportLines() harus memuat baris laporan kategori tsb.');

        $this->assertInstanceOf(HasMany::class, $publisher->reportsPublished());
        $this->assertSame(1, $publisher->reportsPublished()->count(), 'User->reportsPublished() harus memuat laporan yang diterbitkan user tsb.');

        $this->assertInstanceOf(HasMany::class, $pdf->reportPdfs());
        $this->assertSame(1, $pdf->reportPdfs()->count(), 'StoredFile->reportPdfs() harus memuat laporan yang memakai file tsb.');

        // Tidak ada duplikasi relasi lama pada CashCategory & StoredFile.
        $this->assertTrue(method_exists($category, 'cashEntries'), 'Relasi lama CashCategory->cashEntries() harus tetap tersedia.');
        $this->assertTrue(method_exists($pdf, 'transferProofs'), 'Relasi lama StoredFile->transferProofs() harus tetap tersedia.');
        $this->assertTrue(method_exists($pdf, 'entryAttachments'), 'Relasi lama StoredFile->entryAttachments() harus tetap tersedia.');
    }
}
