<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\CreditAllocation;
use App\Models\Due;
use App\Models\DueType;
use App\Models\Household;
use App\Models\HouseholdCreditLedger;
use App\Models\Payment;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.5d - verifikasi INTEGRITAS constraint tabel
 * `household_credit_ledger` dan `credit_allocations`: FK, ON DELETE
 * RESTRICT/SET NULL, unique, CHECK entry_type, default created_at, serta
 * kolom nullable.
 */
class CreditLedgerIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected Rw $rw;

    protected Rt $rt;

    protected Household $household;

    protected CashAccount $cashAccount;

    protected User $user;

    protected CashEntry $cashEntry;

    protected DueType $dueType;

    protected Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = uniqid();

        $this->rw = Rw::create([
            'code' => 'rw-k-'.substr($suffix, -6),
            'name' => 'RW Kredit '.$suffix,
        ]);

        $this->rt = Rt::create([
            'rw_id' => $this->rw->getKey(),
            'rt_number' => '01',
            'name' => 'RT Kredit '.$suffix,
        ]);

        $this->household = $this->makeHousehold('utama-'.$suffix);

        $this->cashAccount = $this->makeCashAccount('utama-'.$suffix);

        $this->user = $this->makeUser('utama-'.$suffix);

        $this->cashEntry = CashEntry::create([
            'cash_account_id' => $this->cashAccount->getKey(),
            'category_id' => null,
            'transfer_id' => null,
            'entry_number' => 'ENT-KR-'.$suffix,
            'entry_date' => '2027-01-15',
            'entry_type' => 'income',
            'amount' => 10000,
            'description' => 'Test cash entry kredit',
            'source_type' => null,
            'source_id' => null,
            'status' => 'draft',
            'created_by' => $this->user->getKey(),
        ]);

        $this->dueType = DueType::create([
            'rw_id' => $this->rw->getKey(),
            'code' => 'DT-KR-'.$suffix,
            'name' => 'Iuran Kredit '.$suffix,
            'amount' => 10000,
            'starts_on' => '2027-01-01',
        ]);

        $this->payment = $this->makePayment('utama-'.$suffix);
    }

    private function makeHousehold(string $suffix): Household
    {
        return Household::create([
            'rw_id' => $this->rw->getKey(),
            'rt_id' => $this->rt->getKey(),
            'household_status' => 'active',
        ]);
    }

    private function makeCashAccount(string $suffix): CashAccount
    {
        return CashAccount::create([
            'rw_id' => $this->rw->getKey(),
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-KR-'.$suffix,
            'account_name' => 'Kas Kredit '.$suffix,
            'account_kind' => 'cash',
            'is_active' => true,
        ]);
    }

    private function makeUser(string $suffix): User
    {
        $household = $this->makeHousehold($suffix);

        return User::create([
            'household_id' => $household->getKey(),
            'username' => 'user-kredit-'.$suffix,
            'email' => 'kredit-'.$suffix.'@example.test',
            'password' => bcrypt('nilai-uji-aman'),
            'account_status' => 'active',
        ]);
    }

    private function makeDue(): Due
    {
        return Due::create([
            'rw_id' => $this->rw->getKey(),
            'due_type_id' => $this->dueType->getKey(),
            'household_id' => $this->household->getKey(),
            'period_key' => '2027-'.uniqid(),
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 10000,
            'status' => 'unpaid',
        ]);
    }

    private function makePayment(string $suffix): Payment
    {
        return Payment::create([
            'rw_id' => $this->rw->getKey(),
            'household_id' => $this->household->getKey(),
            'cash_account_id' => $this->cashAccount->getKey(),
            'payment_number' => 'PAY-KR-'.$suffix,
            'payment_method' => 'cash',
            'amount' => 10000,
            'paid_at' => now(),
            'status' => 'pending_verification',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function ledgerAttributes(array $overrides = []): array
    {
        return array_merge([
            'household_id' => $this->household->getKey(),
            'payment_id' => $this->payment->getKey(),
            'cash_account_id' => $this->cashAccount->getKey(),
            'cash_entry_id' => $this->cashEntry->getKey(),
            'entry_type' => 'credit',
            'amount' => 10000,
            'entry_date' => '2027-01-15',
            'reference_type' => null,
            'reference_id' => null,
            'description' => null,
            'created_by' => $this->user->getKey(),
        ], $overrides);
    }

    private function assertQueryFailsWith(string $expectedCause, callable $callback): void
    {
        $exception = null;

        try {
            $callback();
        } catch (QueryException $e) {
            $exception = $e;
        }

        $this->assertNotNull($exception, 'Operasi seharusnya ditolak database.');
        $this->assertStringContainsString(
            $expectedCause,
            (string) $exception->getMessage(),
            "Penolakan harus disebabkan constraint yang diuji ({$expectedCause})."
        );
    }

    public function test_valid_ledger_entry_is_accepted_with_database_created_at_default(): void
    {
        $id = DB::table('household_credit_ledger')->insertGetId([
            'household_id' => $this->household->getKey(),
            'payment_id' => null,
            'cash_account_id' => null,
            'cash_entry_id' => null,
            'entry_type' => 'adjustment_credit',
            'amount' => 5000,
            'entry_date' => '2027-01-15',
        ]);

        $fresh = HouseholdCreditLedger::findOrFail($id);
        $this->assertNotNull($fresh->created_at, 'created_at harus terisi DEFAULT CURRENT_TIMESTAMP database.');
        $this->assertInstanceOf(CarbonInterface::class, $fresh->created_at);
        $this->assertDatabaseHas('household_credit_ledger', [
            'id' => $id,
            'payment_id' => null,
            'cash_account_id' => null,
            'cash_entry_id' => null,
            'reference_type' => null,
            'reference_id' => null,
            'description' => null,
            'created_by' => null,
        ]);
    }

    public function test_all_five_valid_entry_types_are_accepted(): void
    {
        foreach (['credit', 'use', 'refund', 'adjustment_credit', 'adjustment_debit'] as $index => $type) {
            $ledger = HouseholdCreditLedger::create($this->ledgerAttributes([
                'cash_entry_id' => null,
                'entry_type' => $type,
                'amount' => 1000 + $index,
            ]));

            $this->assertDatabaseHas('household_credit_ledger', [
                'id' => $ledger->getKey(),
                'entry_type' => $type,
            ]);
        }

        $this->assertSame(5, HouseholdCreditLedger::count());
    }

    public function test_invalid_entry_type_is_rejected_by_chk_credit_entry_type(): void
    {
        $this->assertQueryFailsWith('chk_credit_entry_type', function () {
            HouseholdCreditLedger::create($this->ledgerAttributes([
                'cash_entry_id' => null,
                'entry_type' => 'invalid_type',
            ]));
        });
    }

    public function test_missing_household_is_rejected_by_fk_credit_household(): void
    {
        $this->assertQueryFailsWith('fk_credit_household', function () {
            HouseholdCreditLedger::create($this->ledgerAttributes([
                'household_id' => 999999999,
                'cash_entry_id' => null,
            ]));
        });
    }

    public function test_missing_payment_is_rejected_by_fk_credit_payment(): void
    {
        $this->assertQueryFailsWith('fk_credit_payment', function () {
            HouseholdCreditLedger::create($this->ledgerAttributes([
                'payment_id' => 999999999,
                'cash_entry_id' => null,
            ]));
        });
    }

    public function test_missing_cash_account_is_rejected_by_fk_credit_cash_account(): void
    {
        $this->assertQueryFailsWith('fk_credit_cash_account', function () {
            HouseholdCreditLedger::create($this->ledgerAttributes([
                'cash_account_id' => 999999999,
                'cash_entry_id' => null,
            ]));
        });
    }

    public function test_missing_cash_entry_is_rejected_by_fk_credit_cash_entry(): void
    {
        $this->assertQueryFailsWith('fk_credit_cash_entry', function () {
            HouseholdCreditLedger::create($this->ledgerAttributes([
                'cash_entry_id' => 999999999,
            ]));
        });
    }

    public function test_missing_creator_is_rejected_by_fk_credit_creator(): void
    {
        $this->assertQueryFailsWith('fk_credit_creator', function () {
            HouseholdCreditLedger::create($this->ledgerAttributes([
                'cash_entry_id' => null,
                'created_by' => 999999999,
            ]));
        });
    }

    public function test_deleting_creator_sets_created_by_to_null(): void
    {
        $creator = $this->makeUser('creator-'.uniqid());

        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes([
            'cash_entry_id' => null,
            'created_by' => $creator->getKey(),
        ]));

        DB::table('users')->where('id', $creator->getKey())->delete();

        $this->assertDatabaseHas('household_credit_ledger', [
            'id' => $ledger->getKey(),
            'created_by' => null,
        ]);
    }

    public function test_duplicate_cash_entry_id_is_rejected(): void
    {
        HouseholdCreditLedger::create($this->ledgerAttributes([
            'entry_type' => 'credit',
        ]));

        $this->assertQueryFailsWith('uq_credit_cash_entry', function () {
            HouseholdCreditLedger::create($this->ledgerAttributes([
                'entry_type' => 'refund',
            ]));
        });
    }

    public function test_multiple_null_cash_entry_ids_are_accepted(): void
    {
        HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null, 'entry_type' => 'credit']));
        HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null, 'entry_type' => 'use']));

        $this->assertSame(2, HouseholdCreditLedger::whereNull('cash_entry_id')->count());
    }

    public function test_household_with_ledger_cannot_be_deleted(): void
    {
        $household = $this->makeHousehold('hapus-'.uniqid());
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes([
            'household_id' => $household->getKey(),
            'payment_id' => null,
            'cash_account_id' => null,
            'cash_entry_id' => null,
            'created_by' => null,
        ]));

        $this->assertQueryFailsWith('fk_credit_household', function () use ($household) {
            DB::table('households')->where('id', $household->getKey())->delete();
        });

        $this->assertDatabaseHas('household_credit_ledger', ['id' => $ledger->getKey()]);
    }

    public function test_payment_with_ledger_cannot_be_deleted(): void
    {
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes([
            'cash_entry_id' => null,
        ]));

        $this->assertQueryFailsWith('fk_credit_payment', function () {
            DB::table('payments')->where('id', $this->payment->getKey())->delete();
        });

        $this->assertDatabaseHas('household_credit_ledger', ['id' => $ledger->getKey()]);
    }

    public function test_cash_account_with_ledger_cannot_be_deleted(): void
    {
        $cashAccount = $this->makeCashAccount('hapus-'.uniqid());
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes([
            'payment_id' => null,
            'cash_account_id' => $cashAccount->getKey(),
            'cash_entry_id' => null,
            'created_by' => null,
        ]));

        $this->assertQueryFailsWith('fk_credit_cash_account', function () use ($cashAccount) {
            DB::table('cash_accounts')->where('id', $cashAccount->getKey())->delete();
        });

        $this->assertDatabaseHas('household_credit_ledger', ['id' => $ledger->getKey()]);
    }

    public function test_cash_entry_with_ledger_cannot_be_deleted(): void
    {
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes());

        $this->assertQueryFailsWith('fk_credit_cash_entry', function () {
            DB::table('cash_entries')->where('id', $this->cashEntry->getKey())->delete();
        });

        $this->assertDatabaseHas('household_credit_ledger', ['id' => $ledger->getKey()]);
    }

    public function test_valid_credit_allocation_is_accepted(): void
    {
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null]));
        $due = $this->makeDue();

        $allocation = CreditAllocation::create([
            'credit_ledger_id' => $ledger->getKey(),
            'due_id' => $due->getKey(),
            'amount' => 5000,
        ]);

        $this->assertNotNull($allocation->getKey());
        $this->assertInstanceOf(CarbonInterface::class, $allocation->fresh()->created_at);
        $this->assertDatabaseHas('credit_allocations', [
            'id' => $allocation->getKey(),
            'credit_ledger_id' => $ledger->getKey(),
            'due_id' => $due->getKey(),
            'amount' => 5000,
        ]);
    }

    public function test_missing_ledger_is_rejected_by_fk_credit_allocations_ledger(): void
    {
        $due = $this->makeDue();

        $this->assertQueryFailsWith('fk_credit_allocations_ledger', function () use ($due) {
            CreditAllocation::create([
                'credit_ledger_id' => 999999999,
                'due_id' => $due->getKey(),
                'amount' => 5000,
            ]);
        });
    }

    public function test_missing_due_is_rejected_by_fk_credit_allocations_due(): void
    {
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null]));

        $this->assertQueryFailsWith('fk_credit_allocations_due', function () use ($ledger) {
            CreditAllocation::create([
                'credit_ledger_id' => $ledger->getKey(),
                'due_id' => 999999999,
                'amount' => 5000,
            ]);
        });
    }

    public function test_duplicate_ledger_and_due_is_rejected(): void
    {
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null]));
        $due = $this->makeDue();
        CreditAllocation::create([
            'credit_ledger_id' => $ledger->getKey(),
            'due_id' => $due->getKey(),
            'amount' => 5000,
        ]);

        $this->assertQueryFailsWith('uq_credit_allocation_ledger_due', function () use ($ledger, $due) {
            CreditAllocation::create([
                'credit_ledger_id' => $ledger->getKey(),
                'due_id' => $due->getKey(),
                'amount' => 2500,
            ]);
        });
    }

    public function test_same_ledger_different_due_is_accepted(): void
    {
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null]));
        $due1 = $this->makeDue();
        $due2 = $this->makeDue();

        CreditAllocation::create(['credit_ledger_id' => $ledger->getKey(), 'due_id' => $due1->getKey(), 'amount' => 5000]);
        CreditAllocation::create(['credit_ledger_id' => $ledger->getKey(), 'due_id' => $due2->getKey(), 'amount' => 5000]);

        $this->assertSame(2, CreditAllocation::where('credit_ledger_id', $ledger->getKey())->count());
    }

    public function test_different_ledger_same_due_is_accepted(): void
    {
        $ledger1 = HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null, 'entry_type' => 'credit']));
        $ledger2 = HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null, 'entry_type' => 'adjustment_credit']));
        $due = $this->makeDue();

        CreditAllocation::create(['credit_ledger_id' => $ledger1->getKey(), 'due_id' => $due->getKey(), 'amount' => 5000]);
        CreditAllocation::create(['credit_ledger_id' => $ledger2->getKey(), 'due_id' => $due->getKey(), 'amount' => 5000]);

        $this->assertSame(2, CreditAllocation::where('due_id', $due->getKey())->count());
    }

    public function test_ledger_with_credit_allocation_cannot_be_deleted(): void
    {
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null]));
        $due = $this->makeDue();
        $allocation = CreditAllocation::create([
            'credit_ledger_id' => $ledger->getKey(),
            'due_id' => $due->getKey(),
            'amount' => 5000,
        ]);

        $this->assertQueryFailsWith('fk_credit_allocations_ledger', function () use ($ledger) {
            DB::table('household_credit_ledger')->where('id', $ledger->getKey())->delete();
        });

        $this->assertDatabaseHas('credit_allocations', ['id' => $allocation->getKey()]);
    }

    public function test_due_with_credit_allocation_cannot_be_deleted(): void
    {
        $ledger = HouseholdCreditLedger::create($this->ledgerAttributes(['cash_entry_id' => null]));
        $due = $this->makeDue();
        $allocation = CreditAllocation::create([
            'credit_ledger_id' => $ledger->getKey(),
            'due_id' => $due->getKey(),
            'amount' => 5000,
        ]);

        $this->assertQueryFailsWith('fk_credit_allocations_due', function () use ($due) {
            DB::table('dues')->where('id', $due->getKey())->delete();
        });

        $this->assertDatabaseHas('credit_allocations', ['id' => $allocation->getKey()]);
    }
}
