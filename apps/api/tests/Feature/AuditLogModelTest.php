<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.3d — pengujian model AuditLog: pemetaan tabel, timestamp Eloquent
 * aktif dengan `UPDATED_AT = null`, tanpa SoftDeletes, `$fillable` eksplisit,
 * cast `before_data`/`after_data` → array dan `created_at` → datetime,
 * `ip_address` tanpa cast, relasi `rw()`/`rt()`/`user()`, relasi balik
 * `auditLogs()` pada Rw/Rt/User, serialisasi default yang menyembunyikan
 * atribut sensitif, dan akses langsung data JSON.
 */
class AuditLogModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_maps_to_audit_logs_table_with_timestamps_and_no_updated_at(): void
    {
        $model = new AuditLog;

        $this->assertSame('audit_logs', $model->getTable(), 'Model harus memetakan tabel audit_logs.');
        $this->assertTrue($model->usesTimestamps(), 'Timestamp Eloquent harus aktif untuk audit_logs.');
        $this->assertNull(AuditLog::UPDATED_AT, 'UPDATED_AT harus null (tabel tidak memiliki updated_at).');
    }

    public function test_model_does_not_use_soft_deletes(): void
    {
        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(AuditLog::class), 'AuditLog tidak boleh memakai SoftDeletes.');
    }

    public function test_model_defines_explicit_fillable_attributes(): void
    {
        $fillable = (new AuditLog)->getFillable();

        $this->assertSame([
            'rw_id',
            'rt_id',
            'user_id',
            'action',
            'entity_type',
            'entity_id',
            'before_data',
            'after_data',
            'ip_address',
            'user_agent',
            'request_id',
        ], $fillable);

        foreach (['id', 'created_at'] as $column) {
            $this->assertNotContains($column, $fillable, "{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_model_casts_before_after_to_array_and_created_at_to_datetime(): void
    {
        $casts = (new AuditLog)->getCasts();

        $this->assertSame('array', $casts['before_data'], 'before_data harus di-cast array.');
        $this->assertSame('array', $casts['after_data'], 'after_data harus di-cast array.');
        $this->assertSame('datetime', $casts['created_at'], 'created_at harus di-cast datetime.');
    }

    public function test_ip_address_has_no_cast(): void
    {
        $casts = (new AuditLog)->getCasts();

        $this->assertArrayNotHasKey('ip_address', $casts, 'ip_address tidak boleh memiliki cast (raw binary dipertahankan).');
    }

    public function test_relations_resolve_rw_rt_and_user(): void
    {
        $rw = Rw::create(['code' => 'RW-AUD-M', 'name' => 'RW Audit Model']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '001']);
        $user = User::create(['username' => 'aktor-audit', 'password' => 'nilai-uji-aman']);

        $log = AuditLog::create([
            'rw_id' => $rw->id,
            'rt_id' => $rt->id,
            'user_id' => $user->id,
            'action' => 'model.test',
            'entity_type' => 'test_entity',
        ]);

        $this->assertInstanceOf(BelongsTo::class, $log->rw(), 'Relasi rw() harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $log->rt(), 'Relasi rt() harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $log->user(), 'Relasi user() harus belongsTo.');

        $fresh = $log->fresh();

        $this->assertSame($rw->id, $fresh->rw?->id);
        $this->assertSame($rt->id, $fresh->rt?->id);
        $this->assertSame($user->id, $fresh->user?->id);
    }

    public function test_reverse_relations_audit_logs_on_rw_rt_and_user(): void
    {
        $rw = Rw::create(['code' => 'RW-AUD-R', 'name' => 'RW Audit Reverse']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '002']);
        $user = User::create(['username' => 'aktor-reverse', 'password' => 'nilai-uji-aman']);

        $log = AuditLog::create([
            'rw_id' => $rw->id,
            'rt_id' => $rt->id,
            'user_id' => $user->id,
            'action' => 'reverse.test',
            'entity_type' => 'test_entity',
        ]);

        $this->assertInstanceOf(HasMany::class, $rw->auditLogs(), 'Relasi balik Rw::auditLogs() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $rt->auditLogs(), 'Relasi balik Rt::auditLogs() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $user->auditLogs(), 'Relasi balik User::auditLogs() harus hasMany.');

        $this->assertTrue($rw->auditLogs()->whereKey($log->id)->exists());
        $this->assertTrue($rt->auditLogs()->whereKey($log->id)->exists());
        $this->assertTrue($user->auditLogs()->whereKey($log->id)->exists());
        $this->assertSame(1, $rw->auditLogs()->count());
        $this->assertSame(1, $rt->auditLogs()->count());
        $this->assertSame(1, $user->auditLogs()->count());
    }

    public function test_sensitive_attributes_are_hidden_from_default_serialization(): void
    {
        $log = AuditLog::create([
            'action' => 'serialisasi.test',
            'entity_type' => 'test_entity',
            'entity_id' => 42,
            'before_data' => ['status' => 'draft'],
            'after_data' => ['status' => 'active'],
            'ip_address' => inet_pton('2001:db8::1'),
            'user_agent' => 'phpunit-agent/1.0',
            'request_id' => 'req-serialisasi-001',
        ]);

        $array = $log->toArray();

        foreach (['before_data', 'after_data', 'ip_address', 'user_agent'] as $attribute) {
            $this->assertArrayNotHasKey($attribute, $array, "Atribut {$attribute} tidak boleh muncul dalam serialisasi default.");
        }

        foreach (['id', 'action', 'entity_type', 'entity_id', 'request_id'] as $attribute) {
            $this->assertArrayHasKey($attribute, $array, "Atribut {$attribute} harus tampil dalam serialisasi default.");
        }
    }

    public function test_json_data_remains_accessible_directly_on_model(): void
    {
        $before = ['status' => 'draft', 'urutan' => 1];
        $after = ['status' => 'active', 'urutan' => 2];

        $log = AuditLog::create([
            'action' => 'json.test',
            'entity_type' => 'test_entity',
            'before_data' => $before,
            'after_data' => $after,
        ]);

        $fresh = $log->fresh();

        $this->assertIsArray($fresh->before_data, 'before_data harus kembali sebagai array.');
        $this->assertIsArray($fresh->after_data, 'after_data harus kembali sebagai array.');
        $this->assertEquals($before, $fresh->before_data);
        $this->assertEquals($after, $fresh->after_data);
    }
}
