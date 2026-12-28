<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris laporan kas (tabel `cash_report_lines`) — Phase 1A.4d.
 *
 * - Baseline v1.5 tidak memiliki `created_at`/`updated_at` →
 *   `$timestamps = false` (pola sama dengan StoredFile, Phase 1A.3a).
 * - Cast: amount/sort_order → integer. entry_type/line_label TIDAK
 *   di-cast otomatis (nilai tetap string apa adanya — tidak ada CHECK
 *   constraint baseline pada kolom entry_type).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi: `cashReport()` (belongsTo CashReport via `cash_report_id`,
 *   FK ON DELETE RESTRICT), `category()` (belongsTo CashCategory via
 *   `category_id`, FK ON DELETE SET NULL — category_id nullable sesuai
 *   baseline).
 * - Aturan bisnis (konsistensi nilai entry_type, agregasi amount per
 *   laporan, label baris) bukan tanggung jawab model — akan ditangani
 *   Service Layer pada fase berikutnya.
 */
class CashReportLine extends Model
{
    protected $table = 'cash_report_lines';

    /**
     * Tabel baseline tidak memiliki created_at/updated_at.
     */
    public $timestamps = false;

    protected $fillable = [
        'cash_report_id',
        'category_id',
        'entry_type',
        'line_label',
        'amount',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function cashReport(): BelongsTo
    {
        return $this->belongsTo(CashReport::class, 'cash_report_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CashCategory::class, 'category_id');
    }
}
