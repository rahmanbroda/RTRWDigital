<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.3c — uji integritas DATA tabel `settings`: unique `setting_key`,
 * default `value_type`/`is_secret`, FK `updated_by` (menolak user tidak valid;
 * ON DELETE SET NULL saat forceDelete), serta `setting_value` disimpan/dibaca
 * apa adanya tanpa konversi otomatis. Nilai uji hanya contoh aman (F-04).
 */
class SettingIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_setting_key_is_rejected_by_database(): void
    {
        DB::table('settings')->insert([
            'setting_key' => 'contoh_kunci_unik',
            'setting_value' => 'nilai-awal',
            'updated_by' => null,
        ]);

        $this->assertInsertRejected('settings', [
            'setting_key' => 'contoh_kunci_unik',
            'setting_value' => 'nilai-kedua',
            'updated_by' => null,
        ], 'uq_settings_key');

        // Kunci berbeda tetap diterima.
        $this->assertGreaterThan(0, (int) DB::table('settings')->insertGetId([
            'setting_key' => 'contoh_kunci_lain',
            'setting_value' => 'nilai-lain',
            'updated_by' => null,
        ]));
    }

    public function test_setting_key_is_required(): void
    {
        $this->assertInsertRejected('settings', [
            'setting_value' => 'tanpa-kunci',
            'updated_by' => null,
        ], 'setting_key');
    }

    public function test_value_type_defaults_to_string_and_is_secret_defaults_to_false(): void
    {
        $id = (int) DB::table('settings')->insertGetId([
            'setting_key' => 'contoh_default_uji',
            'setting_value' => 'nilai-contoh',
            'updated_by' => null,
        ]);

        $row = DB::table('settings')->where('id', $id)->first();

        $this->assertSame('string', (string) $row->value_type, 'Default value_type harus string.');
        $this->assertSame(0, (int) $row->is_secret, 'Default is_secret harus 0 (false).');
    }

    public function test_updated_by_accepts_null_and_rejects_missing_user(): void
    {
        $this->assertGreaterThan(0, (int) DB::table('settings')->insertGetId([
            'setting_key' => 'contoh_tanpa_user',
            'setting_value' => 'nilai-aman',
            'updated_by' => null,
        ]));

        $this->assertInsertRejected('settings', [
            'setting_key' => 'contoh_user_tidak_ada',
            'setting_value' => 'nilai-aman',
            'updated_by' => 999999,
        ], 'fk_settings_updated_by');
    }

    public function test_force_delete_user_sets_settings_updated_by_null(): void
    {
        $user = User::create(['username' => 'pengubah-hapus', 'password' => 'nilai-uji-aman']);

        $settingId = (int) DB::table('settings')->insertGetId([
            'setting_key' => 'contoh_set_null',
            'setting_value' => 'nilai-aman',
            'updated_by' => $user->id,
        ]);

        $user->forceDelete();

        $row = DB::table('settings')->where('id', $settingId)->first();

        $this->assertNotNull($row, 'Baris settings tidak boleh ikut terhapus.');
        $this->assertNull($row->updated_by, 'ON DELETE SET NULL harus mengosongkan updated_by.');
        $this->assertSame(0, User::withTrashed()->whereKey($user->id)->count());
    }

    public function test_safe_setting_value_is_stored_and_read_without_conversion(): void
    {
        $value = "0123\nnilai-contoh-aman";

        $setting = Setting::create([
            'setting_key' => 'contoh_nilai_mentah',
            'setting_value' => $value,
            'value_type' => 'string',
        ]);

        $fresh = $setting->fresh();

        $this->assertSame($value, $fresh->setting_value, 'setting_value harus dibaca apa adanya tanpa konversi otomatis.');
        $this->assertSame($value, (string) DB::table('settings')->where('id', $setting->id)->value('setting_value'));
        $this->assertSame('string', $fresh->value_type);
    }

    /**
     * Assert that an insert is rejected by the database AND that the failure
     * is genuinely caused by the constraint under test (not an unrelated
     * constraint such as a different foreign key). This satisfies the
     * Phase 1A.3c requirement that the insert failure is truly due to the
     * constraint being verified.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertInsertRejected(string $table, array $data, string $expectedCause): void
    {
        $exception = null;

        try {
            DB::table($table)->insert($data);
        } catch (QueryException $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception, "Insert ke tabel {$table} seharusnya ditolak database.");
        $this->assertStringContainsString(
            $expectedCause,
            (string) $exception->getMessage(),
            "Penolakan insert harus disebabkan constraint yang sedang diuji ({$expectedCause})."
        );
    }
}
