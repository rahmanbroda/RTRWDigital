<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Tests\TestCase;

/**
 * Phase 1A.2.1 — pengujian model Role/User/UserRole: tabel, fillable, casts,
 * hidden, SoftDeletes, relasi, dan integrasi Laravel Sanctum.
 */
class AuthCoreModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_map_to_expected_tables(): void
    {
        $this->assertSame('roles', (new Role)->getTable());
        $this->assertSame('users', (new User)->getTable());
        $this->assertSame('user_roles', (new UserRole)->getTable());
    }

    public function test_models_define_explicit_fillable_attributes(): void
    {
        $this->assertSame(['code', 'name', 'description', 'is_system'], (new Role)->getFillable());

        $this->assertSame([
            'household_id',
            'username',
            'phone_ciphertext',
            'phone_hmac',
            'email',
            'email_verified_at',
            'password',
            'account_status',
            'must_change_password',
            'password_changed_at',
            'failed_login_count',
            'locked_until',
            'last_login_at',
            'remember_token',
            'created_by',
        ], (new User)->getFillable());

        $this->assertSame([
            'user_id',
            'role_id',
            'rw_id',
            'rt_id',
            'valid_from',
            'valid_until',
            'assignment_status',
            'assigned_by',
        ], (new UserRole)->getFillable());
    }

    public function test_models_cast_expected_attributes_and_user_uses_soft_deletes_and_sanctum(): void
    {
        $this->assertSame('boolean', (new Role)->getCasts()['is_system']);

        $userCasts = (new User)->getCasts();
        $this->assertSame('datetime', $userCasts['email_verified_at']);
        $this->assertSame('datetime', $userCasts['password_changed_at']);
        $this->assertSame('datetime', $userCasts['locked_until']);
        $this->assertSame('datetime', $userCasts['last_login_at']);
        $this->assertSame('hashed', $userCasts['password']);
        $this->assertSame('boolean', $userCasts['must_change_password']);
        $this->assertSame('integer', $userCasts['failed_login_count']);

        // SoftDeletes + integrasi Sanctum tetap aktif pada model User.
        $traits = class_uses_recursive(User::class);
        $this->assertContains(SoftDeletes::class, $traits);
        $this->assertContains(HasApiTokens::class, $traits);

        $roleCasts = (new UserRole)->getCasts();
        $this->assertSame('date', $roleCasts['valid_from']);
        $this->assertSame('date', $roleCasts['valid_until']);
    }

    public function test_user_hides_sensitive_attributes_from_serialization_and_hashes_password(): void
    {
        $user = User::create([
            'username' => 'budi',
            'phone_ciphertext' => 'ciphertext-hp',
            'phone_hmac' => str_repeat('h', 32),
            'email' => 'budi@example.test',
            'password' => 'rahasia123',
            'remember_token' => 'token-ingat',
        ]);

        $array = $user->fresh()->toArray();
        foreach (['password', 'remember_token', 'phone_ciphertext', 'phone_hmac'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $array, "{$hidden} harus disembunyikan dari serialisasi.");
        }
        $this->assertSame('budi', $array['username']);

        // Password di-hash lewat cast 'hashed' — bukan disimpan sebagai teks biasa.
        $fresh = $user->fresh();
        $this->assertNotSame('rahasia123', $fresh->password);
        $this->assertTrue(Hash::check('rahasia123', $fresh->password));
    }

    public function test_user_soft_delete_behavior(): void
    {
        $user = User::create(['username' => 'hapus-saya', 'password' => 'rahasia-uji']);

        $user->delete();

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertNull(User::find($user->id));
        $this->assertNotNull(User::withTrashed()->find($user->id)?->deleted_at);
    }

    public function test_user_role_and_user_relationships_resolve_correctly(): void
    {
        $rw = Rw::create(['code' => 'RW-01', 'name' => 'RW 01']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '001']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $creator = User::create(['username' => 'admin-rw', 'password' => 'rahasia-uji', 'account_status' => 'active']);

        $user = User::create([
            'household_id' => $household->id,
            'username' => 'warga-01',
            'password' => 'rahasia-uji',
            'account_status' => 'active',
            'created_by' => $creator->id,
        ]);

        $role = Role::create(['code' => 'warga', 'name' => 'Warga']);

        $userRole = UserRole::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'rw_id' => $rw->id,
            'rt_id' => $rt->id,
            'valid_from' => '2026-01-01',
            'valid_until' => '2026-12-31',
            'assignment_status' => 'active',
            'assigned_by' => $creator->id,
        ]);

        // belongsTo
        $this->assertSame($household->id, $user->household?->id);
        $this->assertSame($creator->id, $user->createdBy?->id);
        $this->assertSame($user->id, $userRole->user?->id);
        $this->assertSame($role->id, $userRole->role?->id);
        $this->assertSame($rw->id, $userRole->rw?->id);
        $this->assertSame($rt->id, $userRole->rt?->id);
        $this->assertSame($creator->id, $userRole->assignedBy?->id);

        // hasMany
        $this->assertTrue($creator->createdUsers()->whereKey($user->id)->exists());
        $this->assertTrue($user->userRoles()->whereKey($userRole->id)->exists());
        $this->assertTrue($role->userRoles()->whereKey($userRole->id)->exists());

        // Cast tanggal masa berlaku.
        $freshRole = $userRole->fresh();
        $this->assertSame('2026-01-01', $freshRole->valid_from?->toDateString());
        $this->assertSame('2026-12-31', $freshRole->valid_until?->toDateString());
    }

    public function test_user_role_scope_can_be_empty_for_global_assignment(): void
    {
        $user = User::create(['username' => 'ketua-rw', 'password' => 'rahasia-uji']);
        $role = Role::create(['code' => 'ketua_rw', 'name' => 'Ketua RW']);

        $userRole = UserRole::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);

        $fresh = $userRole->fresh();
        $this->assertNull($fresh->rw_id);
        $this->assertNull($fresh->rt_id);
        $this->assertSame('active', $fresh->assignment_status);
        $this->assertNull($fresh->valid_from);
        $this->assertNull($fresh->valid_until);
    }
}
