<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\Due;
use App\Models\DueType;
use App\Models\Household;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.5c - verifikasi INTEGRITAS constraint tabel `payment_allocations`:
 * FK (payment_id, due_id, created_by), ON DELETE RESTRICT/SET NULL, unique
 * (payment_id, allocation_order) dan (payment_id, due_id), default
 * allocated_at, serta field reversal nullable.
 *
 * Semua ID referensi diambil dari objek hasil create() (tanpa ID hardcoded).
 */
class PaymentAllocationIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected Rw $rw;

    protected Rt $rt;

    protected Household $household;

    protected CashAccount $cashAccount;

    protected User $user;

    protected CashEntry $cashEntry;

    protected DueType $dueType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalReferenceData();
    }

    protected function createMinimalReferenceData(): void
    {
        $suffix = uniqid();

        $this->rw = Rw::create([
            'code' => 'rw-al-'.substr($suffix, -6),
            'name' => 'RW Alokasi '.$suffix,
        ]);

        $this->rt = Rt::create([
            'rw_id' => $this->rw->getKey(),
            'rt_number' => '01',
            'name' => 'RT Alokasi '.$suffix,
        ]);

        $this->household = Household::create([
            'rw_id' => $this->rw->getKey(),
            'rt_id' => $this->rt->getKey(),
            'household_status' => 'active',
        ]);

        $this->cashAccount = CashAccount::create([
            'rw_id' => $this->rw->getKey(),
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-AL-'.$suffix,
            'account_name' => 'Kas Alokasi '.$suffix,
            'account_kind' => 'cash',
            'is_active' => true,
        ]);

        $this->user = User::create([
            'household_id' => $this->household->getKey(),
            'username' => 'user-alok-'.$suffix,
            'email' => 'alok-'.$suffix.'@example.test',
            'password' => bcrypt('nilai-uji-aman'),
            'account_status' => 'active',
        ]);

        $this->cashEntry = CashEntry::create([
            'cash_account_id' => $this->cashAccount->getKey(),
            'category_id' => null,
            'transfer_id' => null,
            'entry_number' => 'ENT-AL-'.$suffix,
            'entry_date' => '2027-01-15',
            'entry_type' => 'income',
            'amount' => 10000,
            'description' => 'Test cash entry alokasi',
            'source_type' => null,
            'source_id' => null,
            'status' => 'draft',
            'created_by' => $this->user->getKey(),
        ]);

        $this->dueType = DueType::create([
            'rw_id' => $this->rw->getKey(),
            'code' => 'DT-AL-'.$suffix,
            'name' => 'Iuran Alokasi '.$suffix,
            'amount' => 10000,
            'starts_on' => '2027-01-01',
        ]);
    }

    private function makeDue(?string $periodKey = null): Due
    {
        return Due::create([
            'rw_id' => $this->rw->getKey(),
            'due_type_id' => $this->dueType->getKey(),
            'household_id' => $this->household->getKey(),
            'period_key' => $periodKey ?? '2027-'.uniqid(),
            'issued_at' => '2026-12-30',
            'due_date' => '2027-01-10',
            'amount' => 10000,
            'status' => 'unpaid',
        ]);
    }

    private function makePayment(?string $number = null): Payment
    {
        return Payment::create([
            'rw_id' => $this->rw->getKey(),
            'household_id' => $this->household->getKey(),
            'cash_account_id' => $this->cashAccount->getKey(),
            'payment_number' => $number ?? 'PAY-AL-'.uniqid(),
            'payment_method' => 'cash',
            'amount' => 10000,
            'paid_at' => now(),
            'status' => 'pending_verification',
        ]);
    }

    private function makeUser(string $suffix): User
    {
        $household = Household::create([
            'rw_id' => $this->rw->getKey(),
            'rt_id' => $this->rt->getKey(),
            'household_status' => 'active',
        ]);

        return User::create([
            'household_id' => $household->getKey(),
            'username' => 'user-alok-'.$suffix,
            'email' => 'alok-'.$suffix.'@example.test',
            'password' => bcrypt('nilai-uji-aman'),
            'account_status' => 'active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function allocationAttributes(Payment $payment, Due $due, array $overrides = []): array
    {
        return array_merge([
            'payment_id' => $payment->getKey(),
            'due_id' => $due->getKey(),
            'amount' => 10000,
            'allocation_order' => 1,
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

    public function test_valid_allocation_is_accepted_and_uses_database_allocated_at_default(): void
    {
        $payment = $this->makePayment();
        $due = $this->makeDue();

        $allocation = PaymentAllocation::create($this->allocationAttributes($payment, $due));

        $this->assertNotNull($allocation->getKey(), 'Alokasi dengan referensi valid harus tersimpan.');
        $fresh = $allocation->fresh();
        $this->assertNotNull($fresh->allocated_at, 'allocated_at harus terisi DEFAULT CURRENT_TIMESTAMP database.');
        $this->assertInstanceOf(CarbonInterface::class, $fresh->allocated_at);
        $this->assertDatabaseHas('payment_allocations', [
            'id' => $allocation->getKey(),
            'payment_id' => $payment->getKey(),
            'due_id' => $due->getKey(),
            'amount' => 10000,
            'allocation_order' => 1,
        ]);
    }

    public function test_missing_payment_is_rejected_by_fk_payment_allocations_payment(): void
    {
        $due = $this->makeDue();
        $payment = $this->makePayment();

        $this->assertQueryFailsWith('fk_payment_allocations_payment', function () use ($payment, $due) {
            PaymentAllocation::create($this->allocationAttributes($payment, $due, [
                'payment_id' => 999999999,
            ]));
        });
    }

    public function test_missing_due_is_rejected_by_fk_payment_allocations_due(): void
    {
        $payment = $this->makePayment();
        $due = $this->makeDue();

        $this->assertQueryFailsWith('fk_payment_allocations_due', function () use ($payment, $due) {
            PaymentAllocation::create($this->allocationAttributes($payment, $due, [
                'due_id' => 999999999,
            ]));
        });
    }

    public function test_missing_creator_is_rejected_by_fk_payment_allocations_creator(): void
    {
        $payment = $this->makePayment();
        $due = $this->makeDue();

        $this->assertQueryFailsWith('fk_payment_allocations_creator', function () use ($payment, $due) {
            PaymentAllocation::create($this->allocationAttributes($payment, $due, [
                'created_by' => 999999999,
            ]));
        });
    }

    public function test_creator_is_nullable(): void
    {
        $payment = $this->makePayment();
        $due = $this->makeDue();

        $allocation = PaymentAllocation::create($this->allocationAttributes($payment, $due, [
            'created_by' => null,
        ]));

        $this->assertDatabaseHas('payment_allocations', [
            'id' => $allocation->getKey(),
            'created_by' => null,
        ]);
    }

    public function test_deleting_creator_sets_created_by_to_null(): void
    {
        $payment = $this->makePayment();
        $due = $this->makeDue();
        $creator = $this->makeUser('creator-'.uniqid());

        $allocation = PaymentAllocation::create($this->allocationAttributes($payment, $due, [
            'created_by' => $creator->getKey(),
        ]));

        DB::table('users')->where('id', $creator->getKey())->delete();

        $this->assertDatabaseHas('payment_allocations', [
            'id' => $allocation->getKey(),
            'created_by' => null,
        ]);
    }

    public function test_payment_with_allocation_cannot_be_deleted(): void
    {
        $payment = $this->makePayment();
        $due = $this->makeDue();
        $allocation = PaymentAllocation::create($this->allocationAttributes($payment, $due));

        $this->assertQueryFailsWith('fk_payment_allocations_payment', function () use ($payment) {
            DB::table('payments')->where('id', $payment->getKey())->delete();
        });

        $this->assertDatabaseHas('payment_allocations', ['id' => $allocation->getKey()]);
    }

    public function test_due_with_allocation_cannot_be_deleted(): void
    {
        $payment = $this->makePayment();
        $due = $this->makeDue();
        $allocation = PaymentAllocation::create($this->allocationAttributes($payment, $due));

        $this->assertQueryFailsWith('fk_payment_allocations_due', function () use ($due) {
            DB::table('dues')->where('id', $due->getKey())->delete();
        });

        $this->assertDatabaseHas('payment_allocations', ['id' => $allocation->getKey()]);
    }

    public function test_duplicate_payment_and_allocation_order_is_rejected(): void
    {
        $payment = $this->makePayment();
        $due1 = $this->makeDue();
        $due2 = $this->makeDue();
        PaymentAllocation::create($this->allocationAttributes($payment, $due1, ['allocation_order' => 1]));

        $this->assertQueryFailsWith('uq_payment_allocation_order', function () use ($payment, $due2) {
            PaymentAllocation::create($this->allocationAttributes($payment, $due2, ['allocation_order' => 1]));
        });
    }

    public function test_duplicate_payment_and_due_is_rejected(): void
    {
        $payment = $this->makePayment();
        $due = $this->makeDue();
        PaymentAllocation::create($this->allocationAttributes($payment, $due, ['allocation_order' => 1]));

        $this->assertQueryFailsWith('uq_payment_due_allocation', function () use ($payment, $due) {
            PaymentAllocation::create($this->allocationAttributes($payment, $due, ['allocation_order' => 2]));
        });
    }

    public function test_same_payment_different_due_and_order_is_accepted(): void
    {
        $payment = $this->makePayment();
        $due1 = $this->makeDue();
        $due2 = $this->makeDue();

        PaymentAllocation::create($this->allocationAttributes($payment, $due1, ['allocation_order' => 1]));
        PaymentAllocation::create($this->allocationAttributes($payment, $due2, ['allocation_order' => 2]));

        $this->assertSame(2, PaymentAllocation::where('payment_id', $payment->getKey())->count());
    }

    public function test_different_payment_same_due_and_order_is_accepted(): void
    {
        $payment1 = $this->makePayment();
        $payment2 = $this->makePayment();
        $due = $this->makeDue();

        PaymentAllocation::create($this->allocationAttributes($payment1, $due, ['allocation_order' => 1]));
        PaymentAllocation::create($this->allocationAttributes($payment2, $due, ['allocation_order' => 1]));

        $this->assertSame(2, PaymentAllocation::where('due_id', $due->getKey())->count());
    }

    public function test_reversal_columns_are_nullable_and_updatable(): void
    {
        $payment = $this->makePayment();
        $due = $this->makeDue();
        $allocation = PaymentAllocation::create($this->allocationAttributes($payment, $due));

        $this->assertNull($allocation->fresh()->reversed_at);
        $this->assertNull($allocation->fresh()->reversal_reason);

        $allocation->update([
            'reversed_at' => now(),
            'reversal_reason' => 'Pembayaran dibatalkan.',
        ]);

        $fresh = $allocation->fresh();
        $this->assertInstanceOf(CarbonInterface::class, $fresh->reversed_at);
        $this->assertSame('Pembayaran dibatalkan.', $fresh->reversal_reason);
    }
}
