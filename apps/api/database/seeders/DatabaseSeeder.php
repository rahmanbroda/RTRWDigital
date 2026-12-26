<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Catatan Phase 1A.2.1: pembuatan "Test User" scaffold DIHAPUS — kolom `name`
     * tidak ada lagi pada skema users v1.5 dan database aplikasi tidak boleh diisi
     * data dummy. Seeder data nyata ditambahkan bertahap per fase.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
        ]);
    }
}
