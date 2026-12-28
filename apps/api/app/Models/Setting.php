<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Konfigurasi aplikasi (tabel `settings`) — Phase 1A.3c.
 *
 * - Timestamp Eloquent aktif (`created_at`/`updated_at` nullable, tanpa default
 *   database) sesuai MIGRATION_STRATEGY §4.
 * - `is_secret` hanya metadata penanda (cast boolean); tabel ini tidak boleh
 *   dipakai menyimpan password/token/API key/kunci enkripsi (F-04).
 * - `setting_value` sengaja tanpa cast dan `value_type` tidak dikonversi pada
 *   tahap ini.
 * - Relasi: `updatedBy()` → `User` via `updated_by`
 *   (`fk_settings_updated_by`, ON DELETE SET NULL).
 */
class Setting extends Model
{
    protected $table = 'settings';

    protected $fillable = [
        'setting_key',
        'setting_value',
        'value_type',
        'is_secret',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_secret' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
