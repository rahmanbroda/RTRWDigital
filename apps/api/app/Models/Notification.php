<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Notifikasi in-app (tabel `notifications`) — Phase 1A.3e.
 *
 * Model domain Eloquent biasa — BUKAN pengganti/pengganti facade
 * `Illuminate\Support\Facades\Notification` atau trait `Notifiable`
 * (kanal pengiriman Laravel bukan bagian fase ini).
 *
 * - Keputusan U-06 (disetujui Product Owner): kanal MVP hanya in-app;
 *   satu baris notifikasi per penerima; jenis awal `sos.created` dan
 *   `dcc.finding_created`; prioritas SOS `urgent`, DCC `normal`; status
 *   dibaca via `read_at` (membuka daftar tidak otomatis menandai semua
 *   terbaca); tanpa penghapusan otomatis sebelum kebijakan retensi U-11.
 * - Timestamp: baseline tanpa `updated_at` → `UPDATED_AT = null`;
 *   `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP diisi
 *   database (juga diisi Eloquent saat insert via model — MIGRATION_STRATEGY §4).
 * - Cast: `read_at` & `created_at` → datetime; `priority`/`notification_type`
 *   TIDAK di-cast otomatis (nilai tetap string apa adanya — normalisasi
 *   huruf besar/kecil adalah tanggung jawab Service Layer mengingat
 *   kolasi utf8mb4_unicode_ci case-insensitive).
 * - Tanpa SoftDeletes (baseline tidak memiliki deleted_at).
 * - Relasi: `user()` (belongsTo User via `user_id`, FK ON DELETE RESTRICT).
 *   Relasi balik: `User::notifications()` (hasMany).
 * - `target_type`/`target_id` referensi target opsional TANPA foreign key
 *   (tidak didefinisikan baseline; bukan relasi polymorphic Laravel).
 * - Mekanisme pengiriman/dispatcher, polling dashboard (maks 30 detik),
 *   queue Laravel untuk DCC, dan API notifikasi adalah pekerjaan fase
 *   Service/API berikutnya — bukan bagian model ini.
 */
class Notification extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'notifications';

    protected $fillable = [
        'user_id',
        'notification_type',
        'title',
        'message',
        'target_type',
        'target_id',
        'priority',
        'read_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
