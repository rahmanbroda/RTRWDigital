<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master role aplikasi (tabel `roles`) — Phase 1A.2.1.
 *
 * MVP hanya memakai 7 role PRD (diseed lewat RoleSeeder); `petugas_keamanan`
 * tidak dibuat, tidak diberi permission, dan tidak dipakai otorisasi (F-02).
 */
class Role extends Model
{
    protected $table = 'roles';

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_system',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }
}
