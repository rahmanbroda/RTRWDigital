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
    public const CODE_KETUA_RW = 'ketua_rw';

    public const CODE_SEKRETARIS_RW = 'sekretaris_rw';

    public const CODE_BENDAHARA_RW = 'bendahara_rw';

    public const CODE_KETUA_RT = 'ketua_rt';

    public const CODE_SEKRETARIS_RT = 'sekretaris_rt';

    public const CODE_BENDAHARA_RT = 'bendahara_rt';

    public const CODE_WARGA = 'warga';

    /**
     * Tujuh role MVP yang disetujui (F-02). `petugas_keamanan` dilarang.
     *
     * @var list<string>
     */
    public const MVP_CODES = [
        self::CODE_KETUA_RW,
        self::CODE_SEKRETARIS_RW,
        self::CODE_BENDAHARA_RW,
        self::CODE_KETUA_RT,
        self::CODE_SEKRETARIS_RT,
        self::CODE_BENDAHARA_RT,
        self::CODE_WARGA,
    ];

    /**
     * Role yang wajib berlingkup RW (rt_id NULL).
     *
     * @var list<string>
     */
    public const RW_LEVEL_CODES = [
        self::CODE_KETUA_RW,
        self::CODE_SEKRETARIS_RW,
        self::CODE_BENDAHARA_RW,
    ];

    /**
     * Role yang wajib berlingkup RT (rt_id NOT NULL).
     *
     * @var list<string>
     */
    public const RT_LEVEL_CODES = [
        self::CODE_KETUA_RT,
        self::CODE_SEKRETARIS_RT,
        self::CODE_BENDAHARA_RT,
    ];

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
