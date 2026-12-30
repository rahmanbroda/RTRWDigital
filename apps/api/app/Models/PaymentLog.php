<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Histori perubahan status pembayaran (tabel `payment_logs`) — Phase 1A.5b.
 *
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Tanpa updated_at (baseline hanya memiliki created_at).
 * - `$fillable` eksplisit: id tidak termasuk (AUTO_INCREMENT),
 *   created_at tidak dimasukkan user.
 * - Cast created_at sesuai tipe datetime.
 * - Relasi belongsTo: Payment, User (actor).
 *
 * Aturan bisnis:
 * - Setiap perubahan status pembayaran wajib memiliki log di tabel ini.
 * - `from_status` boleh NULL (kasus pembuatan pembayaran pertama).
 * - `to_status` Wajib diisi (status tujuan).
 * - Histori tidak boleh dihapus (RESTRICT saat payment dihapus).
 *
 * Aturan lintas kolom yang wajib dicek service layer:
 * - Perubahan status nantinya harus memiliki histori di payment_logs.
 * - `actor_user_id` boleh NULL (mis. sistem/auto-generation).
 */
class PaymentLog extends Model
{
    /**
     * Baseline `payment_logs` hanya memiliki `created_at` (tidak ada
     * `updated_at`). Timestamp Eloquent tetap aktif untuk `created_at`;
     * kolom `updated_at` dinonaktifkan dengan menetapkan UPDATED_AT = null
     * (Laravel 11+ mendukung `getUpdatedAtColumn()` bernilai null).
     */
    public const UPDATED_AT = null;

    protected $table = 'payment_logs';

    protected $fillable = [
        'payment_id',
        'actor_user_id',
        'from_status',
        'to_status',
        'action_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
