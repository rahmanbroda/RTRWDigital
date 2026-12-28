<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashCategory;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.4a — pengujian model CashAccount & CashCategory: pemetaan tabel,
 * `$fillable` eksplisit persis spesifikasi (id/created_at/updated_at tidak
 * fillable), cast `is_active` → boolean, `sort_order` → integer (CashCategory),
 * tanpa SoftDeletes, timestamp Eloquent aktif (MIGRATION_STRATEGY §4), relasi
 * `rw()`/`rt()`/`creator()`/`categories()` dan `rw()`/`cashAccount()`, serta
 * relasi balik `Rw::cashAccounts()`/`Rw::cashCategories()`/
 * `Rt::cashAccounts()`/`User::cashAccountsCreated()`.
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard; fixture hanya data uji aman (bukan data sensitif nyata).
 */
class CashAccountCategoryModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_map_to_expected_tables_with_eloquent_timestamps_and_no_soft_deletes(): void
    {
        $account = new CashAccount;
        $category = new CashCategory;

        $this->assertSame('cash_accounts', $account->getTable(), 'CashAccount harus memetakan tabel cash_accounts.');
        $this->assertSame('cash_categories', $category->getTable(), 'CashCategory harus memetakan tabel cash_categories.');

        $this->assertTrue($account->usesTimestamps(), 'Timestamp Eloquent harus aktif untuk CashAccount.');
        $this->assertTrue($category->usesTimestamps(), 'Timestamp Eloquent harus aktif untuk CashCategory.');

        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(CashAccount::class), 'CashAccount tidak boleh memakai SoftDeletes.');
        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(CashCategory::class), 'CashCategory tidak boleh memakai SoftDeletes.');
    }

    public function test_cash_account_fillable_is_exact_and_excludes_id_and_timestamps(): void
    {
        $fillable = (new CashAccount)->getFillable();

        $this->assertSame([
            'rw_id',
            'scope_type',
            'rt_id',
            'account_code',
            'account_name',
            'account_kind',
            'is_active',
            'created_by',
        ], $fillable, '$fillable CashAccount harus persis sesuai spesifikasi.');

        foreach (['id', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "CashAccount.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_cash_category_fillable_is_exact_and_excludes_id_and_timestamps(): void
    {
        $fillable = (new CashCategory)->getFillable();

        $this->assertSame([
            'rw_id',
            'cash_account_id',
            'category_type',
            'category_code',
            'name',
            'is_active',
            'sort_order',
        ], $fillable, '$fillable CashCategory harus persis sesuai spesifikasi.');

        foreach (['id', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "CashCategory.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_casts_boolean_is_active_integer_sort_order_and_no_auto_cast_on_type_columns(): void
    {
        $accountCasts = (new CashAccount)->getCasts();
        $categoryCasts = (new CashCategory)->getCasts();

        $this->assertSame('boolean', $accountCasts['is_active'] ?? null, 'CashAccount.is_active harus di-cast boolean.');
        $this->assertSame('boolean', $categoryCasts['is_active'] ?? null, 'CashCategory.is_active harus di-cast boolean.');
        $this->assertSame('integer', $categoryCasts['sort_order'] ?? null, 'CashCategory.sort_order harus di-cast integer.');

        // scope_type / account_kind / category_type tidak boleh di-cast otomatis.
        $this->assertArrayNotHasKey('scope_type', $accountCasts, 'scope_type tidak boleh di-cast otomatis.');
        $this->assertArrayNotHasKey('account_kind', $accountCasts, 'account_kind tidak boleh di-cast otomatis.');
        $this->assertArrayNotHasKey('category_type', $categoryCasts, 'category_type tidak boleh di-cast otomatis.');
    }

    public function test_cash_account_relations_rw_rt_creator_and_categories(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-M', 'name' => 'RW Cash Model']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '001']);
        $user = User::create(['username' => 'aktor-kas-model', 'password' => 'nilai-uji-aman']);

        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rt',
            'rt_id' => $rt->id,
            'account_code' => 'KAS-RT-001',
            'account_name' => 'Kas RT 001',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        CashCategory::create([
            'rw_id' => $rw->id,
            'cash_account_id' => $account->id,
            'category_type' => 'income',
            'category_code' => 'INC-001',
            'name' => 'Iuran Warga',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->assertInstanceOf(BelongsTo::class, $account->rw(), 'Relasi rw() harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $account->rt(), 'Relasi rt() harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $account->creator(), 'Relasi creator() harus belongsTo.');
        $this->assertInstanceOf(HasMany::class, $account->categories(), 'Relasi categories() harus hasMany.');

        $fresh = $account->fresh();

        $this->assertSame($rw->id, $fresh->rw?->id);
        $this->assertSame($rt->id, $fresh->rt?->id);
        $this->assertSame($user->id, $fresh->creator?->id);
        $this->assertCount(1, $fresh->categories);
        $this->assertSame('INC-001', $fresh->categories->first()->category_code);
    }

    public function test_cash_account_rt_scope_may_have_null_rt_and_creator_null(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-RW', 'name' => 'RW Cash Scope']);

        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-RW-001',
            'account_name' => 'Kas RW',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);

        $fresh = $account->fresh();

        $this->assertSame('rw', $fresh->scope_type, 'scope_type harus tetap string apa adanya.');
        $this->assertSame('bank', $fresh->account_kind, 'account_kind tidak boleh diubah otomatis.');
        $this->assertTrue($fresh->is_active, 'is_active harus ter-cast boolean true.');
        $this->assertNull($fresh->rt, 'rt() harus null untuk scope RW.');
        $this->assertNull($fresh->creator, 'creator() harus null ketika created_by null.');
    }

    public function test_cash_category_relations_rw_and_cash_account(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-C', 'name' => 'RW Cash Category']);

        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CAT-001',
            'account_name' => 'Kas Kategori',
            'account_kind' => 'other',
            'is_active' => true,
            'created_by' => null,
        ]);

        $standalone = CashCategory::create([
            'rw_id' => $rw->id,
            'cash_account_id' => null,
            'category_type' => 'expense',
            'category_code' => null,
            'name' => 'Kategori Tanpa Akun',
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $attached = CashCategory::create([
            'rw_id' => $rw->id,
            'cash_account_id' => $account->id,
            'category_type' => 'expense',
            'category_code' => 'EXP-001',
            'name' => 'Biaya Administrasi',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $this->assertInstanceOf(BelongsTo::class, $standalone->rw(), 'Relasi rw() harus belongsTo.');
        $this->assertInstanceOf(BelongsTo::class, $attached->cashAccount(), 'Relasi cashAccount() harus belongsTo.');

        $this->assertSame($rw->id, $standalone->fresh()->rw?->id);
        $this->assertSame($account->id, $attached->fresh()->cashAccount?->id);
        $this->assertNull($standalone->fresh()->cashAccount, 'cashAccount() harus null ketika cash_account_id null.');
        $this->assertSame(2, $attached->fresh()->sort_order, 'sort_order harus kembali sebagai integer.');
    }

    public function test_reverse_relations_on_rw_rt_and_user(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-R', 'name' => 'RW Cash Reverse']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '002']);
        $user = User::create(['username' => 'aktor-kas-reverse', 'password' => 'nilai-uji-aman']);

        $rwAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-R-001',
            'account_name' => 'Kas RW Reverse',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $rtAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rt',
            'rt_id' => $rt->id,
            'account_code' => 'KAS-R-002',
            'account_name' => 'Kas RT Reverse',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        CashCategory::create([
            'rw_id' => $rw->id,
            'cash_account_id' => $rwAccount->id,
            'category_type' => 'income',
            'category_code' => 'INC-R-001',
            'name' => 'Iuran Reverse',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->assertInstanceOf(HasMany::class, $rw->cashAccounts(), 'Relasi balik Rw::cashAccounts() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $rw->cashCategories(), 'Relasi balik Rw::cashCategories() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $rt->cashAccounts(), 'Relasi balik Rt::cashAccounts() harus hasMany.');
        $this->assertInstanceOf(HasMany::class, $user->cashAccountsCreated(), 'Relasi balik User::cashAccountsCreated() harus hasMany.');

        $this->assertSame(2, $rw->cashAccounts()->count());
        $this->assertTrue($rw->cashAccounts()->whereKey($rwAccount->id)->exists());
        $this->assertTrue($rw->cashAccounts()->whereKey($rtAccount->id)->exists());

        $this->assertSame(1, $rw->cashCategories()->count());

        $this->assertSame(1, $rt->cashAccounts()->count());
        $this->assertTrue($rt->cashAccounts()->whereKey($rtAccount->id)->exists());

        $this->assertSame(2, $user->cashAccountsCreated()->count());
        $this->assertTrue($user->cashAccountsCreated()->whereKey($rwAccount->id)->exists());
        $this->assertTrue($user->cashAccountsCreated()->whereKey($rtAccount->id)->exists());
    }
}
