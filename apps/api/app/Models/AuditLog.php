<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak audit aktivitas (tabel `audit_logs`) — Phase 1A.3d.
 *
 * - Timestamp Eloquent aktif; tabel tidak memiliki `updated_at` di baseline,
 *   sehingga `public const UPDATED_AT = null` dan `created_at` diisi Eloquent
 *   (default database CURRENT_TIMESTAMP untuk insert via Query Builder/SQL).
 * - `before_data`/`after_data` di-cast `array` (JSON). `ip_address` dibiarkan
 *   raw binary (VARBINARY(16)) TANPA cast/accessor/mutator konversi IP.
 * - Relasi: `rw()`, `rt()`, `user()` (belongsTo; FK ON DELETE SET NULL).
 * - Serialisasi default ($hidden): `before_data`, `after_data`, `ip_address`,
 *   `user_agent` disembunyikan dari toArray()/JSON karena dapat berisi metadata
 *   dan data perubahan yang sensitif. Nilai tetap dapat diakses langsung oleh
 *   kode backend yang berwenang. Pengungkapan via Resource (dengan otorisasi)
 *   adalah pekerjaan fase berikutnya — BUKAN bagian fase ini.
 * - Sanitasi before/after (menghindari password, token, data NIK/KK plaintext,
 *   ciphertext rahasia, dan isi sensitif lengkap) adalah tanggung jawab
 *   Audit Writer/Service pada fase berikutnya.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'audit_logs';

    protected $fillable = [
        'rw_id',
        'rt_id',
        'user_id',
        'action',
        'entity_type',
        'entity_id',
        'before_data',
        'after_data',
        'ip_address',
        'user_agent',
        'request_id',
    ];

    /**
     * Atribut sensitif yang disembunyikan dari serialisasi default.
     *
     * @var list<string>
     */
    protected $hidden = [
        'before_data',
        'after_data',
        'ip_address',
        'user_agent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'before_data' => 'array',
            'after_data' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function rw(): BelongsTo
    {
        return $this->belongsTo(Rw::class, 'rw_id');
    }

    public function rt(): BelongsTo
    {
        return $this->belongsTo(Rt::class, 'rt_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
