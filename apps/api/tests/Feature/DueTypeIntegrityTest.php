<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\DueType;
use App\Models\DueTypeRtTarget;
use App\Models\Household;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.4b — uji integritas DATA empat tabel due_types: FK
 * (rw_id/created_by/due_type_id/rt_id/household_id/cash_account_id), CHECK
 * constraint baseline (billing_type, frequency, target_mode, due_day,
 * max_advance_months), default nilai database (billing_type 'recurring',
 * frequency 'monthly', target_mode 'all_active', max_advance_months 3,
 * is_active 1, is_default 0), unique baseline, delete rule (RESTRICT /
 * SET NULL via forceDelete() karena User memakai SoftDeletes), dan kebijakan
 * timestamp §4 (tabel target: created_at DEFAULT CURRENT_TIMESTAMP;
 * due_types: timestamp dikelola Eloquent).
 *
 * Aturan bisnis lintas tabel (RT/KK/cash account target harus dalam RW yang
 * sama, kesesuaian target_mode dengan isi tabel target, pembatasan jumlah
 * cash account dengan is_default = 1, kesesuaian billing_type dengan
 * frequency, kesesuaian starts_on dan ends_on, kesesuaian target dengan
 * status aktif warga, kewenangan pengguna per scope RT/RW) TIDAK ditegakkan
 * database pada subfase ini — tanpa composite FK/trigger/constraint tambahan.
 *
 * Berjalan di MySQL `rt_rw_digital_test`; preflight safety guard (TestCase)
 * berjalan SEBELUM RefreshDatabase sehingga tidak mungkin menyentuh database
 * dev. Nilai uji hanya contoh aman (bukan data sensitif nyata).
 */
class DueTypeIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_rw_is_accepted_for_due_type(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I1', 'name' => 'RW Due Integritas 1']);

        $id = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id));

        $this->assertGreaterThan(0, $id, 'Insert due_types dengan RW valid harus diterima.');
        $this->assertNotNull(DB::table('due_types')->where('id', $id)->first());
    }

    public function test_missing_rw_is_rejected_by_fk_due_types_rw(): void
    {
        $this->assertInsertRejected('due_types', $this->dueTypeRow(999999), 'fk_due_types_rw');
    }

    public function test_nullable_created_by_is_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I2', 'name' => 'RW Due Integritas 2']);

        $id = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, [
            'code' => 'IURAN-I2-NOCREATOR',
            'created_by' => null,
        ]));

        $this->assertGreaterThan(0, $id, 'created_by NULL harus diterima.');
        $this->assertNull(DB::table('due_types')->where('id', $id)->value('created_by'));
    }

    public function test_missing_created_by_is_rejected_by_fk_due_types_creator(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I3', 'name' => 'RW Due Integritas 3']);

        $this->assertInsertRejected('due_types', $this->dueTypeRow($rw->id, [
            'code' => 'IURAN-I3-BADCREATOR',
            'created_by' => 999999,
        ]), 'fk_due_types_creator');
    }

    public function test_force_delete_user_sets_due_type_created_by_null_and_keeps_row(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I4', 'name' => 'RW Due Integritas 4']);
        $user = User::create(['username' => 'aktor-due-hapus', 'password' => 'nilai-uji-aman']);

        $id = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, [
            'code' => 'IURAN-I4-DEL',
            'created_by' => $user->id,
        ]));

        // User memakai SoftDeletes → forceDelete() memicu ON DELETE SET NULL.
        $user->forceDelete();

        $row = DB::table('due_types')->where('id', $id)->first();

        $this->assertNotNull($row, 'Baris due_types tidak boleh ikut terhapus.');
        $this->assertNull($row->created_by, 'ON DELETE SET NULL harus mengosongkan created_by.');
    }

    public function test_hard_delete_referenced_rw_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I5', 'name' => 'RW Due Integritas 5']);

        DB::table('due_types')->insert($this->dueTypeRow($rw->id, ['code' => 'IURAN-I5-REF']));

        $this->assertDeleteRejected('rws', (int) $rw->id, 'fk_due_types_rw');
    }

    public function test_duplicate_code_in_same_rw_is_rejected_by_uq_due_types_rw_code(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I6', 'name' => 'RW Due Integritas 6']);

        DB::table('due_types')->insert($this->dueTypeRow($rw->id, ['code' => 'IURAN-I6-DUP']));

        $this->assertInsertRejected('due_types', $this->dueTypeRow($rw->id, [
            'code' => 'IURAN-I6-DUP',
        ]), 'uq_due_types_rw_code');
    }

    public function test_same_code_in_different_rw_is_accepted(): void
    {
        $rw1 = Rw::create(['code' => 'RW-DUE-I7A', 'name' => 'RW Due Integritas 7A']);
        $rw2 = Rw::create(['code' => 'RW-DUE-I7B', 'name' => 'RW Due Integritas 7B']);

        $id1 = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw1->id, ['code' => 'IURAN-SAME']));
        $id2 = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw2->id, ['code' => 'IURAN-SAME']));

        $this->assertGreaterThan(0, $id1);
        $this->assertGreaterThan(0, $id2, 'Code sama pada RW berbeda harus diterima.');
    }

    public function test_billing_type_defaults_to_recurring(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I8', 'name' => 'RW Due Integritas 8']);

        // Kolom billing_type sengaja dihilangkan → default database.
        $id = (int) DB::table('due_types')->insertGetId($this->minimalDueTypeRow($rw->id, 'IURAN-I8-DEF'));

        $row = DB::table('due_types')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame('recurring', $row->billing_type, 'billing_type default harus recurring.');
    }

    public function test_frequency_defaults_to_monthly(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I9', 'name' => 'RW Due Integritas 9']);

        // Kolom frequency sengaja dihilangkan → default database.
        $id = (int) DB::table('due_types')->insertGetId($this->minimalDueTypeRow($rw->id, 'IURAN-I9-DEF'));

        $row = DB::table('due_types')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame('monthly', $row->frequency, 'frequency default harus monthly.');
    }

    public function test_target_mode_defaults_to_all_active(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I10', 'name' => 'RW Due Integritas 10']);

        // Kolom target_mode sengaja dihilangkan → default database.
        $id = (int) DB::table('due_types')->insertGetId($this->minimalDueTypeRow($rw->id, 'IURAN-I10-DEF'));

        $row = DB::table('due_types')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame('all_active', $row->target_mode, 'target_mode default harus all_active.');
    }

    public function test_max_advance_months_defaults_to_three(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I11', 'name' => 'RW Due Integritas 11']);

        // Kolom max_advance_months sengaja dihilangkan → default database.
        $id = (int) DB::table('due_types')->insertGetId($this->minimalDueTypeRow($rw->id, 'IURAN-I11-DEF'));

        $row = DB::table('due_types')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame(3, (int) $row->max_advance_months, 'max_advance_months default harus 3.');
    }

    public function test_is_active_defaults_to_one(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I12', 'name' => 'RW Due Integritas 12']);

        // Kolom is_active sengaja dihilangkan → default database.
        $id = (int) DB::table('due_types')->insertGetId($this->minimalDueTypeRow($rw->id, 'IURAN-I12-DEF'));

        $row = DB::table('due_types')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->is_active, 'is_active default harus 1.');
    }

    public function test_billing_type_check_accepts_valid_and_rejects_invalid(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I13', 'name' => 'RW Due Integritas 13']);

        foreach (['recurring', 'incidental'] as $index => $billingType) {
            $id = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, [
                'code' => 'IURAN-I13-'.($index + 1),
                'billing_type' => $billingType,
            ]));

            $this->assertGreaterThan(0, $id, "billing_type '{$billingType}' harus diterima.");
        }

        $this->assertInsertRejected('due_types', $this->dueTypeRow($rw->id, [
            'code' => 'IURAN-I13-BAD',
            'billing_type' => 'subscription',
        ]), 'chk_due_types_billing');
    }

    public function test_frequency_check_accepts_valid_and_rejects_invalid(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I14', 'name' => 'RW Due Integritas 14']);

        foreach (['monthly', 'once'] as $index => $frequency) {
            $id = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, [
                'code' => 'IURAN-I14-'.($index + 1),
                'frequency' => $frequency,
            ]));

            $this->assertGreaterThan(0, $id, "frequency '{$frequency}' harus diterima.");
        }

        $this->assertInsertRejected('due_types', $this->dueTypeRow($rw->id, [
            'code' => 'IURAN-I14-BAD',
            'frequency' => 'weekly',
        ]), 'chk_due_types_frequency');
    }

    public function test_target_mode_check_accepts_valid_and_rejects_invalid(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I15', 'name' => 'RW Due Integritas 15']);

        foreach (['all_active', 'selected_rts', 'selected_households'] as $index => $targetMode) {
            $id = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, [
                'code' => 'IURAN-I15-'.($index + 1),
                'target_mode' => $targetMode,
            ]));

            $this->assertGreaterThan(0, $id, "target_mode '{$targetMode}' harus diterima.");
        }

        $this->assertInsertRejected('due_types', $this->dueTypeRow($rw->id, [
            'code' => 'IURAN-I15-BAD',
            'target_mode' => 'all_members',
        ]), 'chk_due_types_target');
    }

    public function test_due_day_null_is_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I16', 'name' => 'RW Due Integritas 16']);

        $id = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, [
            'code' => 'IURAN-I16-NODAY',
            'due_day' => null,
        ]));

        $this->assertGreaterThan(0, $id, 'due_day NULL harus diterima.');
        $this->assertNull(DB::table('due_types')->where('id', $id)->value('due_day'));
    }

    public function test_due_day_one_and_thirty_one_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I17', 'name' => 'RW Due Integritas 17']);

        foreach ([1, 31] as $index => $dueDay) {
            $id = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, [
                'code' => 'IURAN-I17-'.($index + 1),
                'due_day' => $dueDay,
            ]));

            $this->assertGreaterThan(0, $id, "due_day {$dueDay} harus diterima (batas chk_due_types_due_day).");
        }
    }

    public function test_due_day_zero_and_thirty_two_are_rejected_by_chk_due_types_due_day(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I18', 'name' => 'RW Due Integritas 18']);

        foreach ([0, 32] as $dueDay) {
            $this->assertInsertRejected('due_types', $this->dueTypeRow($rw->id, [
                'code' => 'IURAN-I18-'.$dueDay,
                'due_day' => $dueDay,
            ]), 'chk_due_types_due_day');
        }
    }

    public function test_max_advance_months_zero_and_three_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I19', 'name' => 'RW Due Integritas 19']);

        foreach ([0, 3] as $index => $months) {
            $id = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, [
                'code' => 'IURAN-I19-'.($index + 1),
                'max_advance_months' => $months,
            ]));

            $this->assertGreaterThan(0, $id, "max_advance_months {$months} harus diterima.");
        }
    }

    public function test_max_advance_months_four_is_rejected_by_chk_due_types_advance(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-I20', 'name' => 'RW Due Integritas 20']);

        $this->assertInsertRejected('due_types', $this->dueTypeRow($rw->id, [
            'code' => 'IURAN-I20-ADV4',
            'max_advance_months' => 4,
        ]), 'chk_due_types_advance');
    }

    public function test_rt_target_valid_fk_references_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-T1', 'name' => 'RW Due Target RT']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '001']);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-T1']));

        $id = (int) DB::table('due_type_rt_targets')->insertGetId($this->rtTargetRow($dueTypeId, (int) $rt->id));

        $this->assertGreaterThan(0, $id, 'FK due_type dan RT valid harus diterima.');
        $this->assertNotNull(DB::table('due_type_rt_targets')->where('id', $id)->first());
    }

    public function test_rt_target_missing_due_type_is_rejected_by_fk_due_type_rt_due_type(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-T2', 'name' => 'RW Due Target RT 2']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '002']);

        $this->assertInsertRejected('due_type_rt_targets', $this->rtTargetRow(999999, (int) $rt->id), 'fk_due_type_rt_due_type');
    }

    public function test_rt_target_missing_rt_is_rejected_by_fk_due_type_rt_rt(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-T3', 'name' => 'RW Due Target RT 3']);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-T3']));

        $this->assertInsertRejected('due_type_rt_targets', $this->rtTargetRow($dueTypeId, 999999), 'fk_due_type_rt_rt');
    }

    public function test_rt_target_duplicate_pair_is_rejected_by_uq_due_type_rt_target(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-T4', 'name' => 'RW Due Target RT 4']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '004']);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-T4']));

        DB::table('due_type_rt_targets')->insert($this->rtTargetRow($dueTypeId, (int) $rt->id));

        $this->assertInsertRejected('due_type_rt_targets', $this->rtTargetRow($dueTypeId, (int) $rt->id), 'uq_due_type_rt_target');
    }

    public function test_rt_target_hard_delete_referenced_due_type_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-T5', 'name' => 'RW Due Target RT 5']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '005']);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-T5']));

        DB::table('due_type_rt_targets')->insert($this->rtTargetRow($dueTypeId, (int) $rt->id));

        $this->assertDeleteRejected('due_types', $dueTypeId, 'fk_due_type_rt_due_type');
    }

    public function test_rt_target_hard_delete_referenced_rt_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-T6', 'name' => 'RW Due Target RT 6']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '006']);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-T6']));

        DB::table('due_type_rt_targets')->insert($this->rtTargetRow($dueTypeId, (int) $rt->id));

        $this->assertDeleteRejected('rts', (int) $rt->id, 'fk_due_type_rt_rt');
    }

    public function test_household_target_valid_fk_references_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-H1', 'name' => 'RW Due Target Household']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '001']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-H1']));

        $id = (int) DB::table('due_type_household_targets')->insertGetId($this->householdTargetRow($dueTypeId, (int) $household->id));

        $this->assertGreaterThan(0, $id, 'FK due_type dan household valid harus diterima.');
        $this->assertNotNull(DB::table('due_type_household_targets')->where('id', $id)->first());
    }

    public function test_household_target_missing_due_type_is_rejected_by_fk_due_type_household_due_type(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-H2', 'name' => 'RW Due Target Household 2']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '002']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);

        $this->assertInsertRejected('due_type_household_targets', $this->householdTargetRow(999999, (int) $household->id), 'fk_due_type_household_due_type');
    }

    public function test_household_target_missing_household_is_rejected_by_fk_due_type_household_household(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-H3', 'name' => 'RW Due Target Household 3']);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-H3']));

        $this->assertInsertRejected('due_type_household_targets', $this->householdTargetRow($dueTypeId, 999999), 'fk_due_type_household_household');
    }

    public function test_household_target_duplicate_pair_is_rejected_by_uq_due_type_household_target(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-H4', 'name' => 'RW Due Target Household 4']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '004']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-H4']));

        DB::table('due_type_household_targets')->insert($this->householdTargetRow($dueTypeId, (int) $household->id));

        $this->assertInsertRejected('due_type_household_targets', $this->householdTargetRow($dueTypeId, (int) $household->id), 'uq_due_type_household_target');
    }

    public function test_household_target_hard_delete_referenced_due_type_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-H5', 'name' => 'RW Due Target Household 5']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '005']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-H5']));

        DB::table('due_type_household_targets')->insert($this->householdTargetRow($dueTypeId, (int) $household->id));

        $this->assertDeleteRejected('due_types', $dueTypeId, 'fk_due_type_household_due_type');
    }

    public function test_household_target_hard_delete_referenced_household_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-H6', 'name' => 'RW Due Target Household 6']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '006']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-H6']));

        DB::table('due_type_household_targets')->insert($this->householdTargetRow($dueTypeId, (int) $household->id));

        $this->assertDeleteRejected('households', (int) $household->id, 'fk_due_type_household_household');
    }

    public function test_cash_account_target_valid_fk_references_are_accepted(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-C1', 'name' => 'RW Due Target Cash']);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-DUE-C1',
            'account_name' => 'Kas Due Target',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-C1']));

        $id = (int) DB::table('due_type_cash_accounts')->insertGetId($this->cashAccountTargetRow($dueTypeId, (int) $cashAccount->id));

        $this->assertGreaterThan(0, $id, 'FK due_type dan cash account valid harus diterima.');
        $this->assertNotNull(DB::table('due_type_cash_accounts')->where('id', $id)->first());
    }

    public function test_cash_account_target_missing_due_type_is_rejected_by_fk_due_type_cash_due_type(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-C2', 'name' => 'RW Due Target Cash 2']);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-DUE-C2',
            'account_name' => 'Kas Due Target 2',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);

        $this->assertInsertRejected('due_type_cash_accounts', $this->cashAccountTargetRow(999999, (int) $cashAccount->id), 'fk_due_type_cash_due_type');
    }

    public function test_cash_account_target_missing_cash_account_is_rejected_by_fk_due_type_cash_account(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-C3', 'name' => 'RW Due Target Cash 3']);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-C3']));

        $this->assertInsertRejected('due_type_cash_accounts', $this->cashAccountTargetRow($dueTypeId, 999999), 'fk_due_type_cash_account');
    }

    public function test_cash_account_target_duplicate_pair_is_rejected_by_uq_due_type_cash_account(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-C4', 'name' => 'RW Due Target Cash 4']);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-DUE-C4',
            'account_name' => 'Kas Due Target 4',
            'account_kind' => 'other',
            'is_active' => true,
            'created_by' => null,
        ]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-C4']));

        DB::table('due_type_cash_accounts')->insert($this->cashAccountTargetRow($dueTypeId, (int) $cashAccount->id));

        $this->assertInsertRejected('due_type_cash_accounts', $this->cashAccountTargetRow($dueTypeId, (int) $cashAccount->id), 'uq_due_type_cash_account');
    }

    public function test_cash_account_target_is_default_defaults_to_zero(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-C5', 'name' => 'RW Due Target Cash 5']);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-DUE-C5',
            'account_name' => 'Kas Due Target 5',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-C5']));

        // Kolom is_default sengaja dihilangkan → default database.
        $id = (int) DB::table('due_type_cash_accounts')->insertGetId([
            'due_type_id' => $dueTypeId,
            'cash_account_id' => (int) $cashAccount->id,
        ]);

        $row = DB::table('due_type_cash_accounts')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertSame(0, (int) $row->is_default, 'is_default default harus 0.');
    }

    public function test_cash_account_target_hard_delete_referenced_due_type_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-C6', 'name' => 'RW Due Target Cash 6']);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-DUE-C6',
            'account_name' => 'Kas Due Target 6',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-C6']));

        DB::table('due_type_cash_accounts')->insert($this->cashAccountTargetRow($dueTypeId, (int) $cashAccount->id));

        $this->assertDeleteRejected('due_types', $dueTypeId, 'fk_due_type_cash_due_type');
    }

    public function test_cash_account_target_hard_delete_referenced_cash_account_is_rejected(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-C7', 'name' => 'RW Due Target Cash 7']);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-DUE-C7',
            'account_name' => 'Kas Due Target 7',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-C7']));

        DB::table('due_type_cash_accounts')->insert($this->cashAccountTargetRow($dueTypeId, (int) $cashAccount->id));

        $this->assertDeleteRejected('cash_accounts', (int) $cashAccount->id, 'fk_due_type_cash_account');
    }

    public function test_raw_insert_without_created_at_gets_current_timestamp_on_target_tables(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-TS1', 'name' => 'RW Due Timestamp 1']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '007']);
        $household = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $cashAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-DUE-TS',
            'account_name' => 'Kas Due Timestamp',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $dueTypeId = (int) DB::table('due_types')->insertGetId($this->dueTypeRow($rw->id, ['code' => 'IURAN-TS1']));

        $rows = [
            'due_type_rt_targets' => $this->rtTargetRow($dueTypeId, (int) $rt->id),
            'due_type_household_targets' => $this->householdTargetRow($dueTypeId, (int) $household->id),
            'due_type_cash_accounts' => $this->cashAccountTargetRow($dueTypeId, (int) $cashAccount->id),
        ];

        foreach ($rows as $table => $data) {
            // Kolom created_at sengaja dihilangkan → default database
            // CURRENT_TIMESTAMP (kebijakan timestamp tabel target §4).
            $id = (int) DB::table($table)->insertGetId($data);

            $row = DB::table($table)->where('id', $id)->first();

            $this->assertNotNull($row, "Baris {$table} harus terinsert.");
            $this->assertNotNull($row->created_at, "{$table}.created_at harus terisi default database CURRENT_TIMESTAMP.");
        }
    }

    public function test_eloquent_manages_timestamps_per_policy(): void
    {
        $rw = Rw::create(['code' => 'RW-DUE-TS2', 'name' => 'RW Due Timestamp 2']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '008']);

        // Insert via Eloquent → timestamp dikelola Eloquent (due_types punya
        // created_at & updated_at).
        $dueType = DueType::create($this->dueTypeRow($rw->id, ['code' => 'IURAN-TS2']));

        $this->assertNotNull($dueType->created_at, 'created_at harus diisi Eloquent (due_types).');
        $this->assertNotNull($dueType->updated_at, 'updated_at harus diisi Eloquent (due_types).');

        // Model target: Eloquent mengisi created_at; UPDATED_AT = null (tidak
        // ada kolom updated_at).
        $rtTarget = DueTypeRtTarget::create(['due_type_id' => $dueType->id, 'rt_id' => (int) $rt->id]);

        $this->assertNotNull($rtTarget->created_at, 'created_at harus diisi Eloquent (tabel target).');
        $this->assertNull($rtTarget->getUpdatedAtColumn(), 'Model target tidak boleh memiliki kolom updated_at.');
        $this->assertArrayNotHasKey('updated_at', $rtTarget->fresh()->getAttributes(), 'Atribut updated_at tidak boleh ada pada model target.');

        // Insert mentah due_types tanpa kolom timestamp → NULL (kebijakan §4:
        // tanpa default database).
        $rawId = (int) DB::table('due_types')->insertGetId([
            'rw_id' => $rw->id,
            'code' => 'IURAN-TS2-RAW',
            'name' => 'Jenis Iuran Timestamp Raw',
            'amount' => 15000,
            'starts_on' => '2027-01-01',
        ]);

        $raw = DB::table('due_types')->where('id', $rawId)->first();

        $this->assertNull($raw->created_at, 'due_types.created_at tidak punya default database (kebijakan §4).');
        $this->assertNull($raw->updated_at, 'due_types.updated_at tidak punya default database (kebijakan §4).');
    }

    public function test_target_tables_have_no_updated_at_column(): void
    {
        foreach (['due_type_rt_targets', 'due_type_household_targets', 'due_type_cash_accounts'] as $table) {
            $columns = array_map(
                static fn (object $row): string => (string) (array_change_key_case((array) $row, CASE_LOWER)['column_name'] ?? ''),
                DB::select(
                    'SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
                    [$table]
                )
            );

            $this->assertNotEmpty($columns, "Kolom tabel {$table} tidak ditemukan.");
            $this->assertNotContains('updated_at', $columns, "{$table} tidak boleh memiliki kolom updated_at (baseline).");
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function dueTypeRow(int $rwId, array $overrides = []): array
    {
        return array_merge([
            'rw_id' => $rwId,
            'code' => 'IURAN-'.uniqid(),
            'name' => 'Jenis Iuran Uji Integritas',
            'description' => null,
            'billing_type' => 'recurring',
            'frequency' => 'monthly',
            'amount' => 25000,
            'due_day' => null,
            'starts_on' => '2027-01-01',
            'ends_on' => null,
            'target_mode' => 'all_active',
            'max_advance_months' => 3,
            'is_active' => 1,
            'created_by' => null,
        ], $overrides);
    }

    /**
     * Baris minimal untuk membuktikan default database (kolom opsional
     * sengaja dihilangkan).
     *
     * @return array<string, mixed>
     */
    private function minimalDueTypeRow(int $rwId, string $code): array
    {
        return [
            'rw_id' => $rwId,
            'code' => $code,
            'name' => 'Jenis Iuran Default Uji',
            'amount' => 30000,
            'starts_on' => '2027-01-01',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rtTargetRow(int $dueTypeId, int $rtId): array
    {
        return [
            'due_type_id' => $dueTypeId,
            'rt_id' => $rtId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function householdTargetRow(int $dueTypeId, int $householdId): array
    {
        return [
            'due_type_id' => $dueTypeId,
            'household_id' => $householdId,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function cashAccountTargetRow(int $dueTypeId, int $cashAccountId, array $overrides = []): array
    {
        return array_merge([
            'due_type_id' => $dueTypeId,
            'cash_account_id' => $cashAccountId,
            'is_default' => 0,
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
