<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kategori kas (tabel `cash_categories`) — Phase 1A.4a.
 *
 * - Timestamp Eloquent aktif (created_at/updated_at TIMESTAMP nullable tanpa
 *   default database — MIGRATION_STRATEGY §4).
 * - `is_active` di-cast boolean dan `sort_order` di-cast integer;
 *   `category_type` TIDAK di-cast otomatis (nilai tetap string).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi: `rw()`, `cashAccount()` (belongsTo CashAccount via
 *   `cash_account_id`, nullable, FK ON DELETE RESTRICT), `cashEntries()`
 *   (hasMany CashEntry via `category_id`, FK ON DELETE RESTRICT, nullable),
 *   `reportLines()` (hasMany CashReportLine via `category_id`, FK ON DELETE
 *   SET NULL, nullable — Phase 1A.4d).
 * - Perilaku unique baseline dengan komponen NULL (rw_id, cash_account_id,
 *   category_code) dipertahankan apa adanya; penegakan keunikan yang lebih
 *   ketat adalah pekerjaan fase Service Layer berikutnya.
 */
class CashCategory extends Model
{
    protected $table = 'cash_categories';

    protected $fillable = [
        'rw_id',
        'cash_account_id',
        'category_type',
        'category_code',
        'name',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class, 'rw_id');
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    public function cashEntries(): HasMany
    {
        return $this->hasMany(CashEntry::class, 'category_id');
    }

    public function reportLines(): HasMany
    {
        return $this->hasMany(CashReportLine::class, 'category_id');
    }
}
