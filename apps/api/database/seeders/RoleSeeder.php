<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeder tujuh role MVP (keputusan F-02 — MIGRATION_STRATEGY §2.2).
 *
 * - Idempotent: berbasis `updateOrCreate` pada unique `code`.
 * - HANYA 7 role PRD: ketua_rw, sekretaris_rw, bendahara_rw, ketua_rt,
 *   sekretaris_rt, bendahara_rt, warga.
 * - Role `petugas_keamanan` TIDAK dibuat dan tidak diberi permission.
 * - `schema_mysql_v1.5.sql` (arsip baseline, 8 role) tidak diubah.
 */
class RoleSeeder extends Seeder
{
    /**
     * Daftar tujuh role MVP yang disetujui pemilik produk.
     *
     * @var list<array{code: string, name: string, description: string}>
     */
    public const MVP_ROLES = [
        ['code' => 'ketua_rw', 'name' => 'Ketua RW', 'description' => 'Administrator operasional tingkat RW'],
        ['code' => 'sekretaris_rw', 'name' => 'Sekretaris RW', 'description' => 'Administrasi dan data tingkat RW'],
        ['code' => 'bendahara_rw', 'name' => 'Bendahara RW', 'description' => 'Pengelola Kas RW dan rekonsiliasi'],
        ['code' => 'ketua_rt', 'name' => 'Ketua RT', 'description' => 'Pengurus dan pemberi persetujuan tingkat RT'],
        ['code' => 'sekretaris_rt', 'name' => 'Sekretaris RT', 'description' => 'Administrasi tingkat RT'],
        ['code' => 'bendahara_rt', 'name' => 'Bendahara RT', 'description' => 'Pengelola Kas RT dan pembayaran warga'],
        ['code' => 'warga', 'name' => 'Warga', 'description' => 'Akun utama rumah tangga/KK'],
    ];

    public function run(): void
    {
        foreach (self::MVP_ROLES as $role) {
            Role::updateOrCreate(
                ['code' => $role['code']],
                [
                    'name' => $role['name'],
                    'description' => $role['description'],
                    'is_system' => true,
                ],
            );
        }
    }
}
