<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Masa jabatan pengurus RW/RT (tabel `officer_terms`) — Phase 1A.2.2.
 *
 * Phase 1A.3b: FK `photo_file_id` → `stored_files.id` (`fk_officer_terms_photo`,
 * ON DELETE SET NULL) terpasang; relasi `photoFile()` tersedia.
 */
class OfficerTerm extends Model
{
    protected $table = 'officer_terms';

    protected $fillable = [
        'position_id',
        'user_id',
        'display_name',
        'term_start',
        'term_end',
        'public_phone',
        'photo_file_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'term_start' => 'date',
            'term_end' => 'date',
        ];
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(OrganizationPosition::class, 'position_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function photoFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_file_id');
    }
}
