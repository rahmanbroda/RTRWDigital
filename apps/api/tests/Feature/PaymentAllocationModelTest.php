<?php

namespace Tests\Feature;

use App\Models\Due;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.5c - verifikasi MODEL Eloquent PaymentAllocation:
 * pemetaan tabel, timestamps dimatikan, `$fillable` eksplisit, cast,
 * relasi maju & relasi balik aditif, tanpa SoftDeletes.
 */
class PaymentAllocationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_maps_to_payment_allocations_with_timestamps_disabled_and_no_soft_deletes(): void
    {
        $model = new PaymentAllocation;

        $this->assertSame('payment_allocations', $model->getTable());
        $this->assertFalse($model->usesTimestamps(), 'payment_allocations tidak memiliki created_at/updated_at -> timestamps harus false.');
        $this->assertNotContains(SoftDeletes::class, class_uses_recursive(PaymentAllocation::class), 'PaymentAllocation tidak boleh memakai SoftDeletes.');
    }

    public function test_fillable_is_exact_and_excludes_id_and_allocated_at(): void
    {
        $expected = [
            'payment_id',
            'due_id',
            'amount',
            'allocation_order',
            'reversed_at',
            'reversal_reason',
            'created_by',
        ];

        $fillable = (new PaymentAllocation)->getFillable();

        $this->assertSame($expected, $fillable, '$fillable PaymentAllocation harus persis sesuai spesifikasi.');
        foreach (['id', 'allocated_at', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "PaymentAllocation.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_casts_match_specification(): void
    {
        $casts = (new PaymentAllocation)->getCasts();

        $this->assertSame('integer', $casts['amount'] ?? null, 'PaymentAllocation.amount harus di-cast integer.');
        $this->assertSame('integer', $casts['allocation_order'] ?? null, 'PaymentAllocation.allocation_order harus di-cast integer.');
        $this->assertSame('datetime', $casts['allocated_at'] ?? null, 'PaymentAllocation.allocated_at harus di-cast datetime.');
        $this->assertSame('datetime', $casts['reversed_at'] ?? null, 'PaymentAllocation.reversed_at harus di-cast datetime.');

        $model = new PaymentAllocation;
        $model->setRawAttributes([
            'amount' => '15000',
            'allocation_order' => '2',
            'allocated_at' => '2027-01-15 10:00:00',
            'reversed_at' => null,
        ]);

        $this->assertSame(15000, $model->amount);
        $this->assertSame(2, $model->allocation_order);
        $this->assertInstanceOf(CarbonInterface::class, $model->allocated_at);
        $this->assertNull($model->reversed_at);
    }

    public function test_forward_relations_are_belongs_to(): void
    {
        $model = new PaymentAllocation;

        foreach (['payment', 'due', 'creator'] as $method) {
            $this->assertTrue(method_exists(PaymentAllocation::class, $method), "PaymentAllocation harus punya method relasi {$method}().");
            $this->assertInstanceOf(BelongsTo::class, $model->{$method}(), "PaymentAllocation::{$method}() harus BelongsTo.");
        }
    }

    public function test_reverse_relations_are_available(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'paymentAllocations'), 'Payment harus punya relasi paymentAllocations().');
        $this->assertInstanceOf(HasMany::class, (new Payment)->paymentAllocations(), 'Payment::paymentAllocations() harus HasMany.');

        $this->assertTrue(method_exists(Due::class, 'paymentAllocations'), 'Due harus punya relasi paymentAllocations().');
        $this->assertInstanceOf(HasMany::class, (new Due)->paymentAllocations(), 'Due::paymentAllocations() harus HasMany.');

        $this->assertTrue(method_exists(User::class, 'paymentAllocationsCreated'), 'User harus punya relasi paymentAllocationsCreated().');
        $this->assertInstanceOf(HasMany::class, (new User)->paymentAllocationsCreated(), 'User::paymentAllocationsCreated() harus HasMany.');
    }
}
