<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\CreditAllocation;
use App\Models\Due;
use App\Models\Household;
use App\Models\HouseholdCreditLedger;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.5d - verifikasi MODEL Eloquent HouseholdCreditLedger dan
 * CreditAllocation: pemetaan tabel, timestamp hanya created_at
 * (`UPDATED_AT = null`), `$fillable` eksplisit, cast, relasi maju & balik
 * aditif, tanpa SoftDeletes.
 */
class CreditLedgerModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_household_credit_ledger_metadata(): void
    {
        $model = new HouseholdCreditLedger;

        $this->assertSame('household_credit_ledger', $model->getTable());
        $this->assertTrue($model->usesTimestamps(), 'household_credit_ledger tetap memakai created_at via Eloquent.');
        $this->assertSame('created_at', $model->getCreatedAtColumn());
        $this->assertNull($model->getUpdatedAtColumn(), 'household_credit_ledger tidak memiliki updated_at.');
        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(HouseholdCreditLedger::class), 'HouseholdCreditLedger tidak boleh memakai SoftDeletes.');
    }

    public function test_credit_allocation_metadata(): void
    {
        $model = new CreditAllocation;

        $this->assertSame('credit_allocations', $model->getTable());
        $this->assertTrue($model->usesTimestamps(), 'credit_allocations tetap memakai created_at via Eloquent.');
        $this->assertSame('created_at', $model->getCreatedAtColumn());
        $this->assertNull($model->getUpdatedAtColumn(), 'credit_allocations tidak memiliki updated_at.');
        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(CreditAllocation::class), 'CreditAllocation tidak boleh memakai SoftDeletes.');
    }

    public function test_household_credit_ledger_fillable_is_exact(): void
    {
        $expected = [
            'household_id',
            'payment_id',
            'cash_account_id',
            'cash_entry_id',
            'entry_type',
            'amount',
            'entry_date',
            'reference_type',
            'reference_id',
            'description',
            'created_by',
        ];

        $fillable = (new HouseholdCreditLedger)->getFillable();

        $this->assertSame($expected, $fillable, '$fillable HouseholdCreditLedger harus persis sesuai spesifikasi.');
        foreach (['id', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "HouseholdCreditLedger.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_credit_allocation_fillable_is_exact(): void
    {
        $expected = ['credit_ledger_id', 'due_id', 'amount'];

        $fillable = (new CreditAllocation)->getFillable();

        $this->assertSame($expected, $fillable, '$fillable CreditAllocation harus persis sesuai spesifikasi.');
        foreach (['id', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "CreditAllocation.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_casts_match_specification(): void
    {
        $ledgerCasts = (new HouseholdCreditLedger)->getCasts();
        $this->assertSame('integer', $ledgerCasts['amount'] ?? null, 'HouseholdCreditLedger.amount harus di-cast integer.');
        $this->assertSame('date', $ledgerCasts['entry_date'] ?? null, 'HouseholdCreditLedger.entry_date harus di-cast date.');
        $this->assertSame('datetime', $ledgerCasts['created_at'] ?? null, 'HouseholdCreditLedger.created_at harus di-cast datetime.');
        $this->assertArrayNotHasKey('entry_type', $ledgerCasts, 'entry_type tidak boleh di-cast otomatis.');

        $allocationCasts = (new CreditAllocation)->getCasts();
        $this->assertSame('integer', $allocationCasts['amount'] ?? null, 'CreditAllocation.amount harus di-cast integer.');
        $this->assertSame('datetime', $allocationCasts['created_at'] ?? null, 'CreditAllocation.created_at harus di-cast datetime.');

        $ledger = new HouseholdCreditLedger;
        $ledger->setRawAttributes([
            'amount' => '25000',
            'entry_date' => '2027-01-15',
            'created_at' => '2027-01-15 10:00:00',
        ]);
        $this->assertSame(25000, $ledger->amount);
        $this->assertInstanceOf(CarbonInterface::class, $ledger->entry_date);
        $this->assertInstanceOf(CarbonInterface::class, $ledger->created_at);

        $creditAllocation = new CreditAllocation;
        $creditAllocation->setRawAttributes([
            'amount' => '7500',
            'created_at' => '2027-01-15 10:00:00',
        ]);
        $this->assertSame(7500, $creditAllocation->amount);
        $this->assertInstanceOf(CarbonInterface::class, $creditAllocation->created_at);
    }

    public function test_household_credit_ledger_relations(): void
    {
        $model = new HouseholdCreditLedger;

        foreach (['household', 'payment', 'cashAccount', 'cashEntry', 'creator'] as $method) {
            $this->assertTrue(method_exists(HouseholdCreditLedger::class, $method), "HouseholdCreditLedger harus punya relasi {$method}().");
            $this->assertInstanceOf(BelongsTo::class, $model->{$method}(), "HouseholdCreditLedger::{$method}() harus BelongsTo.");
        }

        $this->assertTrue(method_exists(HouseholdCreditLedger::class, 'creditAllocations'), 'HouseholdCreditLedger harus punya relasi creditAllocations().');
        $this->assertInstanceOf(HasMany::class, $model->creditAllocations(), 'HouseholdCreditLedger::creditAllocations() harus HasMany.');
    }

    public function test_credit_allocation_relations(): void
    {
        $model = new CreditAllocation;

        foreach (['creditLedger', 'due'] as $method) {
            $this->assertTrue(method_exists(CreditAllocation::class, $method), "CreditAllocation harus punya relasi {$method}().");
            $this->assertInstanceOf(BelongsTo::class, $model->{$method}(), "CreditAllocation::{$method}() harus BelongsTo.");
        }
    }

    public function test_reverse_relations_are_available(): void
    {
        $pairs = [
            [Household::class, 'creditLedgerEntries', HasMany::class],
            [Payment::class, 'creditLedgerEntries', HasMany::class],
            [CashAccount::class, 'creditLedgerEntries', HasMany::class],
            [CashEntry::class, 'creditLedgerEntry', HasOne::class],
            [User::class, 'creditLedgerEntriesCreated', HasMany::class],
            [Due::class, 'creditAllocations', HasMany::class],
        ];

        foreach ($pairs as [$class, $method, $relationClass]) {
            $this->assertTrue(method_exists($class, $method), "{$class} harus punya relasi {$method}().");
            $this->assertInstanceOf($relationClass, (new $class)->{$method}(), "{$class}::{$method}() harus {$relationClass}.");
        }
    }
}
