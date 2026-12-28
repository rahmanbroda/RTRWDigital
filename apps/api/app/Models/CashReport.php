<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Laporan kas periodik per akun (tabel `cash_reports`) — Phase 1A.4d.
 *
 * - Timestamp Eloquent aktif (created_at/updated_at TIMESTAMP nullable
 *   tanpa default database — MIGRATION_STRATEGY §4).
 * - Cast: period_start/period_end → date; published_at → datetime;
 *   opening_balance/total_income/total_expense/closing_balance → integer.
 *   report_status TIDAK di-cast otomatis (nilai tetap string apa adanya).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi: `cashAccount()` (belongsTo CashAccount via `cash_account_id`,
 *   FK ON DELETE RESTRICT), `publishedBy()` (belongsTo User via
 *   `published_by`, FK ON DELETE SET NULL), `pdfFile()` (belongsTo
 *   StoredFile via `pdf_file_id`, FK ON DELETE SET NULL), `lines()`
 *   (hasMany CashReportLine via `cash_report_id`).
 * - Aturan bisnis (generation/publikasi laporan, PDF/Excel generator,
 *   perhitungan saldo) bukan tanggung jawab model — akan ditangani
 *   Service Layer pada fase berikutnya.
 */
class CashReport extends Model
{
    protected $table = 'cash_reports';

    protected $fillable = [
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
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'published_at' => 'datetime',
            'opening_balance' => 'integer',
            'total_income' => 'integer',
            'total_expense' => 'integer',
            'closing_balance' => 'integer',
        ];
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function pdfFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'pdf_file_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CashReportLine::class, 'cash_report_id');
    }
}
