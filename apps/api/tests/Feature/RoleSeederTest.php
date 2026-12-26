<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.2.1 — seeder tujuh role MVP (F-02): idempotent, tepat 7 role,
 * `petugas_keamanan` TIDAK tersedia, DatabaseSeeder tidak membuat user dummy.
 */
class RoleSeederTest extends TestCase
{
    use RefreshDatabase;

    private const EXPECTED_CODES = [
        'bendahara_rt',
        'bendahara_rw',
        'ketua_rt',
        'ketua_rw',
        'sekretaris_rt',
        'sekretaris_rw',
        'warga',
    ];

    public function test_seeder_creates_exactly_seven_mvp_roles(): void
    {
        $this->seed(RoleSeeder::class);

        $this->assertSame(7, Role::count());

        $roles = Role::orderBy('code')->get();
        $this->assertSame(self::EXPECTED_CODES, $roles->pluck('code')->all());

        $names = $roles->pluck('name', 'code')->all();
        $this->assertSame('Ketua RW', $names['ketua_rw']);
        $this->assertSame('Sekretaris RW', $names['sekretaris_rw']);
        $this->assertSame('Bendahara RW', $names['bendahara_rw']);
        $this->assertSame('Ketua RT', $names['ketua_rt']);
        $this->assertSame('Sekretaris RT', $names['sekretaris_rt']);
        $this->assertSame('Bendahara RT', $names['bendahara_rt']);
        $this->assertSame('Warga', $names['warga']);

        $this->assertTrue($roles->every(fn (Role $role): bool => $role->is_system === true));
    }

    public function test_seeder_is_idempotent_and_database_seeder_delegates(): void
    {
        $this->seed(RoleSeeder::class);
        $firstIds = Role::orderBy('code')->pluck('id', 'code')->all();

        // Jalankan ulang seeder yang sama → tidak menduplikasi & id stabil.
        $this->seed(RoleSeeder::class);
        $this->assertSame(7, Role::count());
        $this->assertSame($firstIds, Role::orderBy('code')->pluck('id', 'code')->all(), 'Seeder ulang tidak boleh menduplikasi/mengubah id role.');

        // DatabaseSeeder memanggil RoleSeeder dan TIDAK membuat user dummy scaffold.
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(7, Role::count());
        $this->assertSame($firstIds, Role::orderBy('code')->pluck('id', 'code')->all());
        $this->assertSame(0, User::withTrashed()->count(), 'DatabaseSeeder tidak boleh membuat user dummy.');
    }

    public function test_petugas_keamanan_role_is_not_created_or_registered(): void
    {
        $this->assertNotContains('petugas_keamanan', array_column(RoleSeeder::MVP_ROLES, 'code'));

        $this->seed(RoleSeeder::class);

        $this->assertFalse(Role::where('code', 'petugas_keamanan')->exists(), 'Role petugas_keamanan tidak boleh dibuat (F-02).');
        $this->assertSame(7, Role::count());
    }
}
