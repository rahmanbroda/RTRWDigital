<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\DueType;
use App\Models\DueTypeCashAccount;
use App\Models\DueTypeHouseholdTarget;
use App\Models\DueTypeRtTarget;
use App\Models\Household;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.4b — pengujian model DueType, DueTypeRtTarget,
 * DueTypeHouseholdTarget, & DueTypeCashAccount: pemetaan tabel, `$fillable`
 * eksplisit persis spesifikasi (id/created_at/updated_at tidak fillable),
 * cast (DueType: amount/due_day/max_advance_months integer, is_active
 * boolean, starts_on/ends_on date; DueTypeCashAccount: is_default boolean),
 * timestamp Eloquent aktif dengan UPDATED_AT = null pada ketiga model
 * target (MIGRATION_STRATEGY §4), tanpa SoftDeletes, seluruh relasi langsung
 * (rw/creator/rtTargets/householdTargets/cashAccountTargets dan
 * dueType/rt/household/cashAccount) serta relasi balik aditif
 * Rw::dueTypes(), User::dueTypesCreated(), Rt::dueTypeTargets(),
 * Household::dueTypeTargets(), CashAccount::dueTypeTargets(), dan pengembalian
 * nilai date/integer sesuai cast.
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard; fixture hanya data uji aman (bukan data sensitif nyata).
 */
class DueTypeModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_map_to_expected_tables_with_eloquent_timestamps_and_no_soft_deletes(): void
    {
        $dueType = new DueType;
        $rtTarget = new DueTypeRtTarget;
        $householdTarget = new DueTypeHouseholdTarget;
        $cashAccountTarget = new DueTypeCashAccount;

        $this->assertSame('due_types', $dueType->getTable(), 'DueType harus memetakan tabel due_types.');
        $this->assertSame('due_type_rt_targets', $rtTarget->getTable(), 'DueTypeRtTarget harus memetakan tabel due_type_rt_targets.');
        $this->assertSame('due_type_household_targets', $householdTarget->getTable(), 'DueTypeHouseholdTarget harus memetakan tabel due_type_household_targets.');
        $this->assertSame('due_type_cash_accounts', $cashAccountTarget->getTable(), 'DueTypeCashAccount harus memetakan tabel due_type_cash_accounts.');

        foreach ([$dueType, $rtTarget, $householdTarget, $cashAccountTarget] as $model) {
            $this->assertTrue($model->usesTimestamps(), 'Timestamp Eloquent harus aktif untuk seluruh model DueType.');
        }

        foreach ([DueType::class, DueTypeRtTarget::class, DueTypeHouseholdTarget::class, DueTypeCashAccount::class] as $class) {
            $this->assertNotContains(SoftDeletes::class, class_uses_recursive($class), "{$class} tidak boleh memakai SoftDeletes.");
        }
    }

    public function test_updated_at_is_null_on_target_models_and_default_on_due_type(): void
    {
        $this->assertSame('updated_at', (new DueType)->getUpdatedAtColumn(), 'DueType harus memakai kolom updated_at default.');
        $this->assertSame('created_at', (new DueType)->getCreatedAtColumn(), 'DueType harus memakai kolom created_at default.');

        // Kebijakan §4: ketiga tabel target tidak memiliki updated_at.
        $this->assertNull((new DueTypeRtTarget)->getUpdatedAtColumn(), 'DueTypeRtTarget harus menetapkan UPDATED_AT = null.');
        $this->assertNull((new DueTypeHouseholdTarget)->getUpdatedAtColumn(), 'DueTypeHouseholdTarget harus menetapkan UPDATED_AT = null.');
        $this->assertNull((new DueTypeCashAccount)->getUpdatedAtColumn(), 'DueTypeCashAccount harus menetapkan UPDATED_AT = null.');

        foreach ([DueTypeRtTarget::class, DueTypeHouseholdTarget::class, DueTypeCashAccount::class] as $class) {
            $this->assertSame('created_at', (new $class)->getCreatedAtColumn(), "{$class} harus tetap mengelola created_at via Eloquent.");
        }
    }

    public function test_due_type_fillable_is_exact_and_excludes_id_and_timestamps(): void
    {
        $fillable = (new DueType)->getFillable();

        $this->assertSame([
            'rw_id',
            'code',
            'name',
            'description',
            'billing_type',
            'frequency',
            'amount',
            'due_day',
            'starts_on',
            'ends_on',
            'target_mode',
            'max_advance_months',
            'is_active',
            'created_by',
        ], $fillable, '$fillable DueType harus persis sesuai spesifikasi.');

        foreach (['id', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "DueType.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_target_models_fillable_are_exact_and_exclude_id_and_timestamps(): void
    {
        $expectations = [
            DueTypeRtTarget::class => ['due_type_id', 'rt_id'],
            DueTypeHouseholdTarget::class => ['due_type_id', 'household_id'],
            DueTypeCashAccount::class => ['due_type_id', 'cash_account_id', 'is_default'],
        ];

        foreach ($expectations as $class => $expected) {
            $fillable = (new $class)->getFillable();

            $this->assertSame($expected, $fillable, "\$fillable {$class} harus persis sesuai spesifikasi.");

            foreach (['id', 'created_at', 'updated_at'] as $column) {
                $this->assertNotContains($column, $fillable, "{$class}.{$column} tidak boleh masuk \$fillable.");
            }
        }
    }

    public function test_due_type_casts_match_specification(): void
    {
        $casts = (new DueType)->getCasts();

        $this->assertSame('integer', $casts['amount'] ?? null, 'DueType.amount harus di-cast integer.');
        $this->assertSame('integer', $casts['due_day'] ?? null, 'DueType.due_day harus di-cast integer.');
        $this->assertSame('integer', $casts['max_advance_months'] ?? null, 'DueType.max_advance_months harus di-cast integer.');
        $this->assertSame('boolean', $casts['is_active'] ?? null, 'DueType.is_active harus di-cast boolean.');
        $this->assertSame('date', $casts['starts_on'] ?? null, 'DueType.starts_on harus di-cast date.');
        $this->assertSame('date', $casts['ends_on'] ?? null, 'DueType.ends_on harus di-cast date.');

        // billing_type / frequency / target_mode tidak boleh di-cast otomatis
        // (nilai tetap string apa adanya — tanpa accessor/mutator normalisasi).
        $this->assertArrayNotHasKey('billing_type', $casts, 'billing_type tidak boleh di-cast otomatis.');
        $this->assertArrayNotHasKey('frequency', $casts, 'frequency tidak boleh di-cast otomatis.');
        $this->assertArrayNotHasKey('target_mode', $casts, 'target_mode tidak boleh di-cast otomatis.');
    }

    public function test_due_type_cash_account_casts_is_default_to_boolean(): void
    {
        $casts = (new DueTypeCashAccount)->getCasts();

        $this->assertSame('boolean', $casts['is_default'] ?? null, 'DueTypeCashAccount.is_default harus di-cast boolean.');

        // due_type_id / cash_account_id tidak boleh di-cast otomatis.
        $this->assertArrayNotHasKey('due_type_id', $casts, 'due_type_id tidak boleh di-cast otomatis.');
        $this->assertArrayNotHasKey('cash_account_id', $casts, 'cash_account_id tidak boleh di-cast otomatis.');
    }

    public function test_due_type_relations_rw_creator_and_target_collections(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-M1', 'name' => 'RW Due Model']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '001']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-DUE-M1',
            'account_name' => 'Kas Due Model',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $user = User::create(['username' => 'aktor-due-model', 'password' => 'nilai-uji-aman']);

        $dueType = DueType::create([
            'rw_id' => $rw->id,
            'code' => 'IURAN-M1',
            'name' => 'Iuran Warga Model',
            'description' => 'Iuran bulanan warga untuk pengujian model.',
            'billing_type' => 'recurring',
            'frequency' => 'monthly',
            'amount' => 50000,
            'due_day' => 10,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-12-31',
            'target_mode' => 'all_active',
            'max_advance_months' => 3,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        DueTypeRtTarget::create(['due_type_id' => $dueType->id, 'rt_id' => $rt->id]);
        DueTypeHouseholdTarget::create(['due_type_id' => $dueType->id, 'household_id' => $household->id]);
        DueTypeCashAccount::create(['due_type_id' => $dueType->id, 'cash_account_id' => $cashAccount->id, 'is_default' => true]);

        $this->assertInstanceOf(BelongsTo::class, $dueType->rw(), 'Relasi rw() harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $dueType->creator(), 'Relasi creator() harus belongsTo.');
        $this->assertInstanceOf(HasMany::class, $dueType->rtTargets(), 'Relasi rtTargets() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $dueType->householdTargets(), 'Relasi householdTargets() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $dueType->cashAccountTargets(), 'Relasi cashAccountTargets() harus hasMany.');

        $fresh = $dueType->fresh();

        $this->assertSame($rw->id, $fresh->rw?->id);
        $this->assertSame($user->id, $fresh->creator?->id);
        $this->assertCount(1, $fresh->rtTargets);
        $this->assertCount(1, $fresh->householdTargets);
        $this->assertCount(1, $fresh->cashAccountTargets);
        $this->assertSame('2027-01-01', $fresh->starts_on->toDateString());
        $this->assertSame('2027-12-31', $fresh->ends_on->toDateString());
    }

    public function test_due_type_creator_may_be_null_and_uncast_columns_remain_strings(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-M2', 'name' => 'RW Due Null Creator']);

        $dueType = DueType::create([
            'rw_id' => $rw->id,
            'code' => 'IURAN-M2',
            'name' => 'Iuran Uji Creator Null',
            'amount' => 25000,
            'starts_on' => '2027-02-01',
            'created_by' => null,
        ]);

        $fresh = $dueType->fresh();

        $this->assertNull($fresh->created_by);
        $this->assertNull($fresh->creator, 'creator() harus null ketika created_by null.');
        // Kolom tanpa cast otomatis tetap string apa adanya (default database).
        $this->assertSame('recurring', $fresh->billing_type, 'billing_type default database harus tetap string.');
        $this->assertSame('monthly', $fresh->frequency, 'frequency default database harus tetap string.');
        $this->assertSame('all_active', $fresh->target_mode, 'target_mode default database harus tetap string.');
        // Cast tetap berlaku ketika atribut dihilangkan saat create.
        $this->assertSame(25000, $fresh->amount, 'amount harus kembali sebagai integer.');
        $this->assertSame(3, $fresh->max_advance_months, 'max_advance_months default database harus kembali sebagai integer.');
        $this->assertTrue($fresh->is_active, 'is_active default database harus ter-cast boolean true.');
        $this->assertNull($fresh->due_day, 'due_day NULL harus tetap null setelah cast integer.');
        $this->assertNull($fresh->ends_on, 'ends_on NULL harus tetap null setelah cast date.');
    }

    public function test_target_model_relations_due_type_and_parents(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-M3', 'name' => 'RW Due Target']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '003']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rt',
            'rt_id' => $rt->id,
            'account_code' => 'KAS-DUE-M3',
            'account_name' => 'Kas RT Due Target',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);

        $dueType = DueType::create([
            'rw_id' => $rw->id,
            'code' => 'IURAN-M3',
            'name' => 'Iuran Uji Target',
            'amount' => 30000,
            'starts_on' => '2027-01-01',
        ]);

        $rtTarget = DueTypeRtTarget::create(['due_type_id' => $dueType->id, 'rt_id' => $rt->id]);
        $householdTarget = DueTypeHouseholdTarget::create(['due_type_id' => $dueType->id, 'household_id' => $household->id]);
        $cashAccountTarget = DueTypeCashAccount::create(['due_type_id' => $dueType->id, 'cash_account_id' => $cashAccount->id, 'is_default' => true]);

        $this->assertInstanceOf(BelongsTo::class, $rtTarget->dueType(), 'Relasi dueType() DueTypeRtTarget harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $rtTarget->rt(), 'Relasi rt() DueTypeRtTarget harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $householdTarget->dueType(), 'Relasi dueType() DueTypeHouseholdTarget harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $householdTarget->household(), 'Relasi household() DueTypeHouseholdTarget harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $cashAccountTarget->dueType(), 'Relasi dueType() DueTypeCashAccount harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $cashAccountTarget->cashAccount(), 'Relasi cashAccount() DueTypeCashAccount harus belongsTo.');

        $this->assertSame($dueType->id, $rtTarget->fresh()->dueType?->id);
        $this->assertSame($rt->id, $rtTarget->fresh()->rt?->id);
        $this->assertSame($dueType->id, $householdTarget->fresh()->dueType?->id);
        $this->assertSame($household->id, $householdTarget->fresh()->household?->id);
        $this->assertSame($dueType->id, $cashAccountTarget->fresh()->dueType?->id);
        $this->assertSame($cashAccount->id, $cashAccountTarget->fresh()->cashAccount?->id);
        $this->assertTrue($cashAccountTarget->fresh()->is_default, 'is_default harus ter-cast boolean true.');
        $this->assertNotNull($rtTarget->fresh()->created_at, 'created_at DueTypeRtTarget harus diisi Eloquent (UPDATED_AT = null).');
    }

    public function test_reverse_relations_on_rw_user_rt_household_and_cash_account(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-R1', 'name' => 'RW Due Reverse 1']);
        $rw2 = Rw::create(['code' => 'RW-DUE-R2', 'name' => 'RW Due Reverse 2']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '004']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-DUE-R',
            'account_name' => 'Kas Due Reverse',
            'account_kind' => 'other',
            'is_active' => true,
            'created_by' => null,
        ]);
        $user = User::create(['username' => 'aktor-due-reverse', 'password' => 'nilai-uji-aman']);

        $dueType1 = DueType::create([
            'rw_id' => $rw->id,
            'code' => 'IURAN-R1',
            'name' => 'Iuran Reverse 1',
            'amount' => 25000,
            'starts_on' => '2027-01-01',
            'created_by' => $user->id,
        ]);
        $dueType2 = DueType::create([
            'rw_id' => $rw2->id,
            'code' => 'IURAN-R2',
            'name' => 'Iuran Reverse 2',
            'amount' => 35000,
            'starts_on' => '2027-01-01',
        ]);

        $rtTarget = DueTypeRtTarget::create(['due_type_id' => $dueType1->id, 'rt_id' => $rt->id]);
        $householdTarget = DueTypeHouseholdTarget::create(['due_type_id' => $dueType1->id, 'household_id' => $household->id]);
        $cashAccountTarget = DueTypeCashAccount::create(['due_type_id' => $dueType1->id, 'cash_account_id' => $cashAccount->id, 'is_default' => false]);

        $this->assertInstanceOf(HasMany::class, $rw->dueTypes(), 'Relasi balik Rw::dueTypes() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $user->dueTypesCreated(), 'Relasi balik User::dueTypesCreated() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $rt->dueTypeTargets(), 'Relasi balik Rt::dueTypeTargets() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $household->dueTypeTargets(), 'Relasi balik Household::dueTypeTargets() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $cashAccount->dueTypeTargets(), 'Relasi balik CashAccount::dueTypeTargets() harus hasMany.');

        $this->assertSame(1, $rw->dueTypes()->count());
        $this->assertSame(1, $rw2->dueTypes()->count());
        $this->assertTrue($rw->dueTypes()->whereKey($dueType1->id)->exists());
        $this->assertTrue($rw2->dueTypes()->whereKey($dueType2->id)->exists());

        $this->assertSame(1, $user->dueTypesCreated()->count());
        $this->assertTrue($user->dueTypesCreated()->whereKey($dueType1->id)->exists());

        $this->assertSame(1, $rt->dueTypeTargets()->count());
        $this->assertTrue($rt->dueTypeTargets()->whereKey($rtTarget->id)->exists());

        $this->assertSame(1, $household->dueTypeTargets()->count());
        $this->assertTrue($household->dueTypeTargets()->whereKey($householdTarget->id)->exists());

        $this->assertSame(1, $cashAccount->dueTypeTargets()->count());
        $this->assertTrue($cashAccount->dueTypeTargets()->whereKey($cashAccountTarget->id)->exists());
    }

    public function test_date_and_integer_values_are_returned_per_casts(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-C1', 'name' => 'RW Due Cast']);

        $dueType = DueType::create([
            'rw_id' => $rw->id,
            'code' => 'IURAN-C1',
            'name' => 'Iuran Uji Cast',
            'amount' => 75000,
            'due_day' => 15,
            'starts_on' => '2027-02-01',
            'ends_on' => '2027-11-30',
            'max_advance_months' => 2,
            'is_active' => true,
        ]);

        $fresh = $dueType->fresh();

        $this->assertInstanceOf(CarbonInterface::class, $fresh->starts_on, 'starts_on harus kembali sebagai objek date (CarbonInterface).');
        $this->assertSame('2027-02-01', $fresh->starts_on->toDateString());
        $this->assertInstanceOf(CarbonInterface::class, $fresh->ends_on, 'ends_on harus kembali sebagai objek date (CarbonInterface).');
        $this->assertSame('2027-11-30', $fresh->ends_on->toDateString());
        $this->assertSame(75000, $fresh->amount, 'amount harus kembali sebagai integer.');
        $this->assertSame(15, $fresh->due_day, 'due_day harus kembali sebagai integer.');
        $this->assertSame(2, $fresh->max_advance_months, 'max_advance_months harus kembali sebagai integer.');
        $this->assertTrue($fresh->is_active, 'is_active harus ter-cast boolean true.');

        $noDueDay = DueType::create([
            'rw_id' => $rw->id,
            'code' => 'IURAN-C2',
            'name' => 'Iuran Uji Cast Tanpa Due Day',
            'amount' => 20000,
            'starts_on' => '2027-03-01',
        ]);

        $freshB = $noDueDay->fresh();

        $this->assertNull($freshB->due_day, 'due_day NULL harus tetap null setelah cast integer.');
        $this->assertNull($freshB->ends_on, 'ends_on NULL harus tetap null setelah cast date.');
        $this->assertSame(3, $freshB->max_advance_months, 'max_advance_months default database harus kembali sebagai integer.');
        $this->assertTrue($freshB->is_active, 'is_active default database harus ter-cast boolean true.');
    }
}
