<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Phase 1A.3c — pengujian model Setting: pemetaan tabel, timestamp Eloquent
 * aktif, fillable eksplisit, cast `is_secret` boolean, tanpa cast otomatis
 * untuk `setting_value`/`value_type`, relasi `updatedBy()` dan relasi balik
 * `User::settingsUpdated()`.
 */
class SettingModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_maps_to_settings_table_and_uses_timestamps(): void
    {
        $model = new Setting;

        $this->assertSame('settings', $model->getTable());
        $this->assertTrue($model->usesTimestamps(), 'Timestamp Eloquent harus aktif untuk settings.');
        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(Setting::class), 'Setting tidak boleh memakai SoftDeletes.');
    }

    public function test_model_defines_explicit_fillable_attributes(): void
    {
        $fillable = (new Setting)->getFillable();

        $this->assertSame([
            'setting_key',
            'setting_value',
            'value_type',
            'is_secret',
            'updated_by',
        ], $fillable);

        foreach (['id', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_model_casts_only_is_secret_and_leaves_setting_value_and_value_type_uncast(): void
    {
        $casts = (new Setting)->getCasts();

        $this->assertSame('boolean', $casts['is_secret']);
        $this->assertArrayNotHasKey('setting_value', $casts, 'setting_value tidak boleh memiliki cast.');
        $this->assertArrayNotHasKey('value_type', $casts, 'value_type tidak boleh memiliki cast.');
    }

    public function test_updated_by_relationship_resolves_user_and_reverse_relation_on_user(): void
    {
        $user = User::create(['username' => 'pengubah-pengaturan', 'password' => 'nilai-uji-aman']);

        $setting = Setting::create([
            'setting_key' => 'contoh_pengaturan_uji',
            'setting_value' => 'nilai-contoh-aman',
            'updated_by' => $user->id,
        ]);

        $anonymous = Setting::create([
            'setting_key' => 'contoh_tanpa_pengubah',
            'setting_value' => null,
            'updated_by' => null,
        ]);

        $this->assertSame($user->id, $setting->fresh()->updatedBy?->id);
        $this->assertNull($anonymous->fresh()->updatedBy);

        $this->assertTrue($user->settingsUpdated()->whereKey($setting->id)->exists());
        $this->assertSame(1, $user->settingsUpdated()->count());
    }

    public function test_eloquent_fills_created_at_and_updated_at_on_save(): void
    {
        $setting = Setting::create([
            'setting_key' => 'contoh_waktu_uji',
            'setting_value' => '',
        ]);

        $this->assertNotNull($setting->created_at, 'created_at harus diisi Eloquent.');
        $this->assertNotNull($setting->updated_at, 'updated_at harus diisi Eloquent.');
        $this->assertInstanceOf(Carbon::class, $setting->created_at);
        $this->assertInstanceOf(Carbon::class, $setting->updated_at);

        $fresh = $setting->fresh();
        $this->assertNotNull($fresh->created_at);
        $this->assertNotNull($fresh->updated_at);
        $this->assertSame($setting->created_at->toDateTimeString(), $fresh->created_at->toDateTimeString());
        $this->assertSame($setting->updated_at->toDateTimeString(), $fresh->updated_at->toDateTimeString());
    }
}
