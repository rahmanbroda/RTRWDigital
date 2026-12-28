<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat perubahan status transfer kas (tabel `cash_transfer_logs`) —
 * Phase 1A.4c.
 *
 * - Timestamp Eloquent dengan `UPDATED_AT = null` (baseline hanya memiliki
 *   created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP —
 *   MIGRATION_STRATEGY §4 untuk tabel tanpa updated_at); Eloquent tetap
 *   mengelola created_at.
 * - Tidak ada cast kolom bisnis (from_status/to_status tetap string apa
 *   adanya — transisi status adalah aturan bisnis Service Layer).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi: `cashTransfer()` (belongsTo CashTransfer via `cash_transfer_id`,
 *   FK ON DELETE RESTRICT), `actor()` (belongsTo User via `actor_user_id`,
 *   FK ON DELETE SET NULL, nullable).
 * - Aturan bisnis (transisi status valid, pencatatan audit) bukan tanggung
 *   jawab model/constraint database di subfase ini — akan ditangani
 *   Service/Policy/audit writer pada fase berikutnya.
 */
class CashTransferLog extends Model
{
    protected $table = 'cash_transfer_logs';

    /**
     * Tabel baseline tidak memiliki kolom updated_at — Eloquent hanya
     * mengelola created_at.
     */
    public const UPDATED_AT = null;

    protected $fillable = [
        'cash_transfer_id',
        'actor_user_id',
        'from_status',
        'to_status',
        'note',
    ];

    public function cashTransfer(): BelongsTo
    {
        return $this->belongsTo(CashTransfer::class, 'cash_transfer_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
