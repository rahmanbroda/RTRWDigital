<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Metadata file tersimpan (tabel `stored_files`) — Phase 1A.3a.
 *
 * - Baseline v1.5 tidak memiliki `created_at`/`updated_at` → `$timestamps = false`.
 * - `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP diisi database
 *   (bukan `$fillable`); `deleted_at` DATETIME NULL dikelola SoftDeletes.
 * - `sha256_hash` BINARY(32) dibiarkan byte mentah (tanpa cast).
 * - Relasi: `uploader()` → `User` via `uploaded_by`
 *   (`fk_stored_files_uploader`, ON DELETE SET NULL).
 * - Relasi balik (Phase 1A.3b) mengikuti tiga FK menuju tabel ini:
 *   `rwLogos()` (`fk_rws_logo_file`, SET NULL), `residentDocuments()`
 *   (`fk_resident_documents_file`, RESTRICT), dan `officerPhotos()`
 *   (`fk_officer_terms_photo`, SET NULL).
 * - Relasi balik (Phase 1A.4c, aditif): `transferProofs()`
 *   (`fk_cash_transfers_proof`, SET NULL) dan `entryAttachments()`
 *   (`fk_cash_entries_attachment`, SET NULL).
 * - Relasi balik (Phase 1A.4d, aditif): `reportPdfs()`
 *   (`fk_cash_reports_pdf`, SET NULL).
 */
class StoredFile extends Model
{
    use SoftDeletes;

    protected $table = 'stored_files';

    /**
     * Tabel baseline tidak memiliki created_at/updated_at.
     */
    public $timestamps = false;

    protected $fillable = [
        'disk',
        'storage_path',
        'original_filename',
        'generated_filename',
        'mime_type',
        'extension',
        'size_bytes',
        'sha256_hash',
        'classification',
        'uploaded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'uploaded_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function rwLogos(): HasMany
    {
        return $this->hasMany(Rw::class, 'logo_file_id');
    }

    public function residentDocuments(): HasMany
    {
        return $this->hasMany(ResidentDocument::class, 'file_id');
    }

    public function officerPhotos(): HasMany
    {
        return $this->hasMany(OfficerTerm::class, 'photo_file_id');
    }

    public function transferProofs(): HasMany
    {
        return $this->hasMany(CashTransfer::class, 'proof_file_id');
    }

    public function entryAttachments(): HasMany
    {
        return $this->hasMany(CashEntry::class, 'attachment_file_id');
    }

    public function reportPdfs(): HasMany
    {
        return $this->hasMany(CashReport::class, 'pdf_file_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'proof_file_id');
    }
}
