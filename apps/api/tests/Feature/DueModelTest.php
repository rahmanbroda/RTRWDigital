<?php

namespace Tests\Feature;

use App\Models\Due;
use App\Models\DueType;
use App\Models\House;
use App\Models\Household;
use App\Models\Rt;
use App\Models\Rw;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.5a — pengujian model `Due` (tabel `dues`): pemetaan tabel,
 * `$fillable` eksplisit persis spesifikasi (id/created_at/updated_at tidak
 * fillable), cast (period_start/period_end/issued_at/due_date → date,
 * generated_at → datetime, amount → integer; status/period_key/notes tanpa
 * cast otomatis), timestamp Eloquent aktif (§4), tanpa SoftDeletes, relasi
 * maju `rw()`/`dueType()`/`household()` (belongsTo), relasi balik aditif
 * `Rw::dues()`/`DueType::dues()`/`Household::dues()` (hasMany), serta
 * fixture relasi yang dapat dibuat dan dibaca dengan benar.
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard; fixture hanya data uji aman.
 */
class DueModelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Fixture parent yang dibutuhkan Due: RW → RT → House → Household +
     * DueType pada RW yang sama.
     *
     * @return array{rw: Rw, rt: Rt, house: House, household: Household, dueType: DueType}
     */
    private function makeParentFixture(string $suffix): array
    {
        $rw = Rw::create([
            'code' => "RW-DUES-{$suffix}",
            'name' => "RW Dues Test {$suffix}",
            'village_name' => "Desa Dues {$suffix}",
        ]);

        $rt = Rt::create([
            'rw_id' => $rw->id,
            'rt_number' => '001',
            'name' => "RT 001 {$suffix}",
            'is_active' => true,
        ]);

        $house = House::create([
            'rt_id' => $rt->id,
            'house_code' => "H-DUES-{$suffix}",
            'street_name' => 'Jalan Dues',
            'house_number' => '10',
        ]);

        $household = Household::create([
            'rw_id' => $rw->id,
            'rt_id' => $rt->id,
            'house_id' => $house->id,
            'kk_number_ciphertext' => "kk-ciphertext-dues-{$suffix}",
            'kk_number_hmac' => hash('sha256', "kk-dues-{$suffix}", true),
            'household_status' => 'active',
        ]);

        $dueType = DueType::create([
            'rw_id' => $rw->id,
            'code' => "IUR-DUES-{$suffix}",
            'name' => "Iuran Dues Test {$suffix}",
            'amount' => 50000,
            'starts_on' => '2027-01-01',
        ]);

        return compact('rw', 'rt', 'house', 'household', 'dueType');
    }

    public function test_model_maps_to_expected_table_with_timestamps_and_no_soft_deletes(): void
    {
        $model = new Due;

        $this->assertSame('dues', $model->getTable(), 'Due harus memetakan tabel dues.');
        $this->assertTrue($model->usesTimestamps(), 'Due harus memakai timestamp Eloquent.');
        $this->assertSame('created_at', $model->getCreatedAtColumn(), 'Kolom created_at harus standar.');
        $this->assertSame('updated_at', $model->getUpdatedAtColumn(), 'Kolom updated_at harus standar.');
        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(Due::class), 'Due tidak boleh memakai SoftDeletes.');
        $this->assertInstanceOf(Model::class, $model);
    }

    public function test_fillable_is_exact_and_excludes_id_and_timestamps(): void
    {
        $expected = [
            'rw_id',
            'due_type_id',
            'household_id',
            'period_key',
            'period_start',
            'period_end',
            'issued_at',
            'due_date',
            'amount',
            'status',
            'notes',
            'generated_at',
        ];

        $fillable = (new Due)->getFillable();

        $this->assertSame($expected, $fillable, '$fillable Due harus persis sesuai spesifikasi.');

        foreach (['id', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "Due.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_casts_match_specification(): void
    {
        $casts = (new Due)->getCasts();

        foreach (['period_start', 'period_end', 'issued_at', 'due_date'] as $column) {
            $this->assertSame('date', $casts[$column] ?? null, "Due.{$column} harus di-cast date.");
        }

        $this->assertSame('datetime', $casts['generated_at'] ?? null, 'Due.generated_at harus di-cast datetime.');
        $this->assertSame('integer', $casts['amount'] ?? null, 'Due.amount harus di-cast integer.');

        // status/period_key/notes tidak di-cast otomatis (tanpa enum/mutator
        // normalisasi — nilai tetap string apa adanya).
        foreach (['status', 'period_key', 'notes'] as $column) {
            $this->assertArrayNotHasKey($column, $casts, "Due.{$column} tidak boleh di-cast otomatis.");
        }
    }

    public function test_forward_relations_resolve_with_fixture(): void
    {
        $parents = $this->makeParentFixture('m1');

        $due = Due::create([
            'rw_id' => $parents['rw']->id,
            'due_type_id' => $parents['dueType']->id,
            'household_id' => $parents['household']->id,
            'period_key' => '2027-01',
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 50000,
            'status' => 'unpaid',
            'notes' => 'Tagihan uji model.',
            'generated_at' => '2026-12-30 08:00:00',
        ]);

        $fresh = $due->fresh();

        $this->assertInstanceOf(BelongsTo::class, $fresh->rw());
        $this->assertInstanceOf(BelongsTo::class, $fresh->dueType());
        $this->assertInstanceOf(BelongsTo::class, $fresh->household());

        $this->assertSame($parents['rw']->id, $fresh->rw?->id);
        $this->assertSame($parents['dueType']->id, $fresh->dueType?->id);
        $this->assertSame($parents['household']->id, $fresh->household?->id);

        // Cast bekerja: date/datetime → CarbonInterface, amount → integer.
        $this->assertInstanceOf(CarbonInterface::class, $fresh->period_start);
        $this->assertSame('2027-01-01', $fresh->period_start->toDateString());
        $this->assertSame('2027-01-31', $fresh->period_end->toDateString());
        $this->assertSame('2026-12-30', $fresh->issued_at->toDateString());
        $this->assertSame('2027-01-10', $fresh->due_date->toDateString());
        $this->assertInstanceOf(CarbonInterface::class, $fresh->generated_at);
        $this->assertSame(50000, $fresh->amount);
        $this->assertSame('unpaid', $fresh->status);

        // Timestamp Eloquent aktif: diisi saat create.
        $this->assertInstanceOf(CarbonInterface::class, $fresh->created_at);
        $this->assertInstanceOf(CarbonInterface::class, $fresh->updated_at);
    }

    public function test_back_relations_on_rw_due_type_and_household(): void
    {
        $parents = $this->makeParentFixture('m2');

        Due::create([
            'rw_id' => $parents['rw']->id,
            'due_type_id' => $parents['dueType']->id,
            'household_id' => $parents['household']->id,
            'period_key' => '2027-01',
            'issued_at' => '2026-12-30',
            'amount' => 50000,
        ]);
        Due::create([
            'rw_id' => $parents['rw']->id,
            'due_type_id' => $parents['dueType']->id,
            'household_id' => $parents['household']->id,
            'period_key' => '2027-02',
            'issued_at' => '2027-01-30',
            'amount' => 50000,
            'status' => 'paid',
        ]);

        $this->assertInstanceOf(HasMany::class, $parents['rw']->dues());
        $this->assertInstanceOf(HasMany::class, $parents['dueType']->dues());
        $this->assertInstanceOf(HasMany::class, $parents['household']->dues());

        $this->assertCount(2, $parents['rw']->dues, 'Rw::dues() harus mengembalikan kedua tagihan.');
        $this->assertCount(2, $parents['dueType']->dues, 'DueType::dues() harus mengembalikan kedua tagihan.');
        $this->assertCount(2, $parents['household']->dues, 'Household::dues() harus mengembalikan kedua tagihan.');

        $this->assertSame(
            ['2027-01', '2027-02'],
            $parents['household']->dues()->orderBy('period_key')->pluck('period_key')->all(),
            'period_key harus tetap string apa adanya (tanpa normalisasi).'
        );
    }

    public function test_status_is_stored_as_plain_string_without_normalization(): void
    {
        $parents = $this->makeParentFixture('m3');

        // Kolasi utf8mb4_unicode_ci case-insensitive: CHECK menerima varian
        // kapital; model TIDAK menormalkan (tanpa enum/mutator).
        $due = Due::create([
            'rw_id' => $parents['rw']->id,
            'due_type_id' => $parents['dueType']->id,
            'household_id' => $parents['household']->id,
            'period_key' => '2027-03',
            'issued_at' => '2027-02-28',
            'amount' => 75000,
            'status' => 'PAID',
        ]);

        $this->assertSame('PAID', $due->fresh()->status, 'status harus tetap string apa adanya tanpa mutator normalisasi.');
        $this->assertNotInstanceOf(\BackedEnum::class, $due->fresh()->status);
    }
}
