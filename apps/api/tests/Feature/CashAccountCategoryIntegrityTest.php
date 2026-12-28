<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.4a — uji integritas DATA tabel `cash_accounts` & `cash_categories`:
 * FK (rw_id/rt_id/created_by/cash_account_id), CHECK constraint baseline
 * (scope, account_kind, category_type), default nilai (account_kind 'cash',
 * is_active 1, sort_order 0), unique baseline beserta semantik NULL MySQL,
 * dan delete rule (RESTRICT / SET NULL via forceDelete() karena User memakai
 * SoftDeletes).
 *
 * Aturan bisnis lintas tabel (rt_id satu RW dengan rw_id, kesesuaian jenis
 * akun/kategori, kewenangan bendahara) BUKAN ditegakkan database pada subfase
 * ini — tanpa composite FK/trigger/constraint tambahan.
 *
 * Berjalan di MySQL `rt_rw_digital_test`; preflight safety guard (TestCase)
 * berjalan SEBELUM RefreshDatabase sehingga tidak mungkin menyentuh database
 * dev. Nilai uji hanya contoh aman (bukan data sensitif nyata).
 */
class CashAccountCategoryIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_rw_is_accepted_for_cash_account(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I1', 'name' => 'RW Cash Integritas 1']);

        $id = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id));

        $this->assertGreaterThan(0, $id, 'Insert cash_accounts dengan RW valid harus diterima.');
        $this->assertNotNull(DB::table('cash_accounts')->where('id', $id)->first());
    }

    public function test_missing_rw_is_rejected_by_fk_cash_accounts_rw(): void
    {
        $this->assertInsertRejected('cash_accounts', $this->accountRow(999999), 'fk_cash_accounts_rw');
    }

    public function test_null_rt_id_is_accepted_for_rw_scope(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I2', 'name' => 'RW Cash Integritas 2']);

        $id = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, [
            'scope_type' => 'rw',
            'rt_id' => null,
        ]));

        $row = DB::table('cash_accounts')->where('id', $id)->first();

        $this->assertNotNull($row, 'Scope RW dengan rt_id NULL harus diterima.');
        $this->assertSame('rw', $row->scope_type);
        $this->assertNull($row->rt_id);
    }

    public function test_valid_rt_is_accepted_for_rt_scope(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I3', 'name' => 'RW Cash Integritas 3']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '010']);

        $id = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, [
            'scope_type' => 'rt',
            'rt_id' => $rt->id,
        ]));

        $this->assertGreaterThan(0, $id, 'Scope RT dengan rt_id valid harus diterima.');
    }

    public function test_missing_rt_is_rejected_by_fk_cash_accounts_rt(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I4', 'name' => 'RW Cash Integritas 4']);

        // scope_type 'rt' lolos CHECK; kegagalan harus murni dari FK rt_id.
        $this->assertInsertRejected('cash_accounts', $this->accountRow($rw->id, [
            'scope_type' => 'rt',
            'rt_id' => 999999,
        ]), 'fk_cash_accounts_rt');
    }

    public function test_rw_scope_with_rt_id_is_rejected_by_chk_cash_accounts_scope(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I5', 'name' => 'RW Cash Integritas 5']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '011']);

        // FK valid semua; pelanggaran hanya dari CHECK scope.
        $this->assertInsertRejected('cash_accounts', $this->accountRow($rw->id, [
            'scope_type' => 'rw',
            'rt_id' => $rt->id,
        ]), 'chk_cash_accounts_scope');
    }

    public function test_rt_scope_without_rt_id_is_rejected_by_chk_cash_accounts_scope(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I6', 'name' => 'RW Cash Integritas 6']);

        $this->assertInsertRejected('cash_accounts', $this->accountRow($rw->id, [
            'scope_type' => 'rt',
            'rt_id' => null,
        ]), 'chk_cash_accounts_scope');
    }

    public function test_scope_outside_rw_rt_is_rejected_by_chk_cash_accounts_scope(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I7', 'name' => 'RW Cash Integritas 7']);

        $this->assertInsertRejected('cash_accounts', $this->accountRow($rw->id, [
            'scope_type' => 'kabupaten',
            'rt_id' => null,
        ]), 'chk_cash_accounts_scope');
    }

    public function test_account_kind_outside_allowed_values_is_rejected_by_chk_cash_accounts_kind(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I8', 'name' => 'RW Cash Integritas 8']);

        $this->assertInsertRejected('cash_accounts', $this->accountRow($rw->id, [
            'account_kind' => 'e-wallet',
        ]), 'chk_cash_accounts_kind');
    }

    public function test_valid_account_kinds_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I9', 'name' => 'RW Cash Integritas 9']);

        foreach (['cash', 'bank', 'other'] as $index => $kind) {
            $id = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, [
                'account_code' => 'KAS-I9-'.($index + 1),
                'account_kind' => $kind,
            ]));

            $this->assertGreaterThan(0, $id, "account_kind '{$kind}' harus diterima.");
        }
    }

    public function test_account_kind_defaults_to_cash(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I10', 'name' => 'RW Cash Integritas 10']);

        $id = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, [
            'account_code' => 'KAS-I10-DEFAULT',
        ]));

        $row = DB::table('cash_accounts')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame('cash', $row->account_kind, 'account_kind default harus cash.');
    }

    public function test_is_active_defaults_to_one(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I11', 'name' => 'RW Cash Integritas 11']);

        $id = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, [
            'account_code' => 'KAS-I11-ACTIVE',
        ]));

        $row = DB::table('cash_accounts')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->is_active, 'is_active default harus 1.');
    }

    public function test_created_by_is_nullable_and_invalid_value_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I12', 'name' => 'RW Cash Integritas 12']);

        // created_by NULL diterima.
        $id = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, [
            'account_code' => 'KAS-I12-NULLCREATOR',
            'created_by' => null,
        ]));

        $this->assertGreaterThan(0, $id, 'created_by nullable harus diterima.');
        $this->assertNull(DB::table('cash_accounts')->where('id', $id)->value('created_by'));

        // created_by tidak valid ditolak FK.
        $this->assertInsertRejected('cash_accounts', $this->accountRow($rw->id, [
            'account_code' => 'KAS-I12-BADCREATOR',
            'created_by' => 999999,
        ]), 'fk_cash_accounts_creator');
    }

    public function test_force_delete_user_sets_created_by_null_and_keeps_row(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I13', 'name' => 'RW Cash Integritas 13']);
        $user = User::create(['username' => 'aktor-kas-hapus', 'password' => 'nilai-uji-aman']);

        $id = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, [
            'account_code' => 'KAS-I13-DEL',
            'created_by' => $user->id,
        ]));

        // User memakai SoftDeletes → forceDelete() memicu ON DELETE SET NULL.
        $user->forceDelete();

        $row = DB::table('cash_accounts')->where('id', $id)->first();

        $this->assertNotNull($row, 'Baris cash_accounts tidak boleh ikut terhapus.');
        $this->assertNull($row->created_by, 'ON DELETE SET NULL harus mengosongkan created_by.');
    }

    public function test_hard_delete_referenced_rw_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I14', 'name' => 'RW Cash Integritas 14']);

        DB::table('cash_accounts')->insert($this->accountRow($rw->id, ['account_code' => 'KAS-I14-REF']));

        $this->assertDeleteRejected('rws', (int) $rw->id, 'fk_cash_accounts_rw');
    }

    public function test_hard_delete_referenced_rt_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I15', 'name' => 'RW Cash Integritas 15']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '015']);

        DB::table('cash_accounts')->insert($this->accountRow($rw->id, [
            'account_code' => 'KAS-I15-REF',
            'scope_type' => 'rt',
            'rt_id' => $rt->id,
        ]));

        $this->assertDeleteRejected('rts', (int) $rt->id, 'fk_cash_accounts_rt');
    }

    public function test_duplicate_account_code_for_same_rw_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I16', 'name' => 'RW Cash Integritas 16']);

        DB::table('cash_accounts')->insert($this->accountRow($rw->id, ['account_code' => 'KAS-I16-DUP']));

        $this->assertInsertRejected('cash_accounts', $this->accountRow($rw->id, [
            'account_code' => 'KAS-I16-DUP',
        ]), 'uq_cash_accounts_code');
    }

    public function test_same_account_code_for_different_rw_is_accepted(): void
    {
        $rw1 = Rw::create(['code' => 'RW-CASH-I17A', 'name' => 'RW Cash Integritas 17A']);
        $rw2 = Rw::create(['code' => 'RW-CASH-I17B', 'name' => 'RW Cash Integritas 17B']);

        $id1 = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw1->id, ['account_code' => 'KAS-SAME']));
        $id2 = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw2->id, ['account_code' => 'KAS-SAME']));

        $this->assertGreaterThan(0, $id1);
        $this->assertGreaterThan(0, $id2, 'account_code sama pada RW berbeda harus diterima.');
    }

    public function test_category_missing_rw_is_rejected_by_fk_cash_categories_rw(): void
    {
        $this->assertInsertRejected('cash_categories', $this->categoryRow(999999), 'fk_cash_categories_rw');
    }

    public function test_category_null_cash_account_id_is_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I18', 'name' => 'RW Cash Integritas 18']);

        $id = (int) DB::table('cash_categories')->insertGetId($this->categoryRow($rw->id, [
            'cash_account_id' => null,
        ]));

        $row = DB::table('cash_categories')->where('id', $id)->first();

        $this->assertNotNull($row, 'cash_account_id NULL harus diterima.');
        $this->assertNull($row->cash_account_id);
    }

    public function test_category_missing_cash_account_is_rejected_by_fk_cash_categories_account(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I19', 'name' => 'RW Cash Integritas 19']);

        $this->assertInsertRejected('cash_categories', $this->categoryRow($rw->id, [
            'cash_account_id' => 999999,
        ]), 'fk_cash_categories_account');
    }

    public function test_hard_delete_referenced_cash_account_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I20', 'name' => 'RW Cash Integritas 20']);

        $accountId = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, ['account_code' => 'KAS-I20-REF']));

        DB::table('cash_categories')->insert($this->categoryRow($rw->id, [
            'cash_account_id' => $accountId,
            'category_code' => 'KAT-I20',
        ]));

        $this->assertDeleteRejected('cash_accounts', $accountId, 'fk_cash_categories_account');
    }

    public function test_hard_delete_referenced_rw_is_rejected_for_categories(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I21', 'name' => 'RW Cash Integritas 21']);

        DB::table('cash_categories')->insert($this->categoryRow($rw->id, ['category_code' => 'KAT-I21']));

        $this->assertDeleteRejected('rws', (int) $rw->id, 'fk_cash_categories_rw');
    }

    public function test_category_type_outside_allowed_values_is_rejected_by_chk_cash_categories_type(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I22', 'name' => 'RW Cash Integritas 22']);

        $this->assertInsertRejected('cash_categories', $this->categoryRow($rw->id, [
            'category_type' => 'savings',
        ]), 'chk_cash_categories_type');
    }

    public function test_income_and_expense_category_types_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I23', 'name' => 'RW Cash Integritas 23']);

        foreach (['income', 'expense'] as $index => $type) {
            $id = (int) DB::table('cash_categories')->insertGetId($this->categoryRow($rw->id, [
                'category_code' => 'KAT-I23-'.($index + 1),
                'category_type' => $type,
            ]));

            $this->assertGreaterThan(0, $id, "category_type '{$type}' harus diterima.");
        }
    }

    public function test_category_is_active_defaults_to_one_and_sort_order_defaults_to_zero(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I24', 'name' => 'RW Cash Integritas 24']);

        // Kolom is_active & sort_order sengaja dihilangkan → default database.
        $id = (int) DB::table('cash_categories')->insertGetId([
            'rw_id' => $rw->id,
            'cash_account_id' => null,
            'category_type' => 'income',
            'category_code' => 'KAT-I24-DEF',
            'name' => 'Kategori Default',
        ]);

        $row = DB::table('cash_categories')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->is_active, 'is_active default harus 1.');
        $this->assertSame(0, (int) $row->sort_order, 'sort_order default harus 0.');
    }

    public function test_unique_category_code_enforced_when_all_components_non_null(): void
    {
        $rw = Rw::create(['code' => 'RW-CASH-I25', 'name' => 'RW Cash Integritas 25']);

        $accountId = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, ['account_code' => 'KAS-I25']));

        DB::table('cash_categories')->insert($this->categoryRow($rw->id, [
            'cash_account_id' => $accountId,
            'category_code' => 'KAT-I25-UNIQ',
        ]));

        // Duplikat persis (rw_id, cash_account_id, category_code) non-NULL → ditolak.
        $this->assertInsertRejected('cash_categories', $this->categoryRow($rw->id, [
            'cash_account_id' => $accountId,
            'category_code' => 'KAT-I25-UNIQ',
        ]), 'uq_cash_categories_code');
    }

    public function test_unique_category_allows_duplicates_with_nullable_components(): void
    {
        // Semantik MySQL: NULL pada unique index dianggap berbeda, sehingga
        // duplikat dengan komponen nullable NULL tetap diterima (perilaku
        // baseline — tanpa generated column/trigger/constraint tambahan).
        $rw = Rw::create(['code' => 'RW-CASH-I26', 'name' => 'RW Cash Integritas 26']);

        // Skenario A: cash_account_id NULL + category_code NULL, rw_id sama.
        $idA1 = (int) DB::table('cash_categories')->insertGetId($this->categoryRow($rw->id, [
            'cash_account_id' => null,
            'category_code' => null,
        ]));
        $idA2 = (int) DB::table('cash_categories')->insertGetId($this->categoryRow($rw->id, [
            'cash_account_id' => null,
            'category_code' => null,
        ]));

        // Skenario B: cash_account_id sama (non-NULL) + category_code NULL.
        $accountId = (int) DB::table('cash_accounts')->insertGetId($this->accountRow($rw->id, ['account_code' => 'KAS-I26']));
        $idB1 = (int) DB::table('cash_categories')->insertGetId($this->categoryRow($rw->id, [
            'cash_account_id' => $accountId,
            'category_code' => null,
        ]));
        $idB2 = (int) DB::table('cash_categories')->insertGetId($this->categoryRow($rw->id, [
            'cash_account_id' => $accountId,
            'category_code' => null,
        ]));

        foreach ([$idA1, $idA2, $idB1, $idB2] as $id) {
            $this->assertGreaterThan(0, $id, 'Duplikasi dengan komponen nullable NULL harus diterima (semantik unique MySQL).');
        }
    }

    public function test_eloquent_manages_timestamps_without_database_defaults(): void
    {
        // Kebijakan §4: insert via Eloquent → timestamp dikelola Eloquent.
        $rw = Rw::create(['code' => 'RW-CASH-I27', 'name' => 'RW Cash Integritas 27']);

        $account = CashAccount::create($this->accountRow($rw->id, ['account_code' => 'KAS-I27-TS']));

        $this->assertNotNull($account->created_at, 'created_at harus diisi Eloquent.');
        $this->assertNotNull($account->updated_at, 'updated_at harus diisi Eloquent.');

        // Insert mentah tanpa kolom timestamp → tetap NULL (tanpa default DB).
        $rawId = (int) DB::table('cash_categories')->insertGetId([
            'rw_id' => $rw->id,
            'cash_account_id' => null,
            'category_type' => 'expense',
            'category_code' => 'KAT-I27-RAW',
            'name' => 'Kategori Timestamp Raw',
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        $raw = DB::table('cash_categories')->where('id', $rawId)->first();

        $this->assertNull($raw->created_at, 'created_at tidak punya default database (kebijakan §4).');
        $this->assertNull($raw->updated_at, 'updated_at tidak punya default database (kebijakan §4).');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function accountRow(int $rwId, array $overrides = []): array
    {
        return array_merge([
            'rw_id' => $rwId,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-'.uniqid(),
            'account_name' => 'Akun Uji Integritas',
            'account_kind' => 'cash',
            'is_active' => 1,
            'created_by' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function categoryRow(int $rwId, array $overrides = []): array
    {
        return array_merge([
            'rw_id' => $rwId,
            'cash_account_id' => null,
            'category_type' => 'income',
            'category_code' => 'KAT-'.uniqid(),
            'name' => 'Kategori Uji Integritas',
            'is_active' => 1,
            'sort_order' => 0,
        ], $overrides);
    }

    /**
     * Assert bahwa insert ditolak DAN kegagalan benar-benar disebabkan
     * constraint yang sedang diuji (nama constraint dalam pesan exception),
     * bukan constraint lain.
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

    /**
     * Assert bahwa delete ditolak RESTRICT oleh constraint yang diuji.
     */
    private function assertDeleteRejected(string $table, int $id, string $expectedCause): void
    {
        $exception = null;

        try {
            DB::table($table)->where('id', $id)->delete();
        } catch (QueryException $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception, "Delete dari tabel {$table} seharusnya ditolak database.");
        $this->assertStringContainsString(
            $expectedCause,
            (string) $exception->getMessage(),
            "Penolakan delete harus disebabkan constraint yang sedang diuji ({$expectedCause})."
        );
    }
}
