<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dokumen penduduk/peristiwa warga (tabel `resident_documents`) — Phase 1A.1.
 *
 * FK:
 *  - `file_id` → `stored_files.id` (`fk_resident_documents_file`, RESTRICT,
 *    dipasang Phase 1A.3b) — relasi `file()`.
 *  - `uploaded_by` → `users.id` (`fk_resident_documents_uploader`, SET NULL,
 *    Phase 1A.2.1) — relasi `uploader()`.
 * Tabel tidak memiliki kolom `updated_at` di SQL v1.5.
 */
class ResidentDocument extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'resident_documents';

    protected $fillable = [
        'resident_id',
        'resident_event_id',
        'document_type',
        'file_id',
        'document_date',
        'notes',
        'uploaded_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_date' => 'date',
        ];
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(Resident::class);
    }

    public function residentEvent(): BelongsTo
    {
        return $this->belongsTo(ResidentEvent::class, 'resident_event_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }
}
