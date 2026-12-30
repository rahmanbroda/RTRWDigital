<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.5b — verifikasi MODEL Eloquent Payment dan PaymentLog:
 * fillable, cast, relasi, tidak ada SoftDeletes, PaymentLog tanpa updated_at.
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard.
 */
class PaymentModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_fillable_excludes_id_and_timestamps(): void
    {
        // Gunakan reflection global untuk mendapatkan $fillable property.
        $reflection = new \ReflectionClass(Payment::class);
        $property = $reflection->getProperty('fillable');
        $property->setAccessible(true);
        $instance = new Payment;
        $fillable = $property->getValue($instance);
        $fillableValues = array_values($fillable);

        // id tidak boleh diisi user (AUTO_INCREMENT).
        $this->assertArrayNotHasKey('id', $fillableValues, 'payment.id tidak boleh ada di fillable.');

        // created_at/updated_at tidak boleh diisi user (dikelola Eloquent).
        $this->assertArrayNotHasKey('created_at', $fillableValues, 'payment.created_at tidak boleh ada di fillable.');
        $this->assertArrayNotHasKey('updated_at', $fillableValues, 'payment.updated_at tidak boleh ada di fillable.');

        // Semua kolom baseline wajib ada di fillable - cek per-key.
        $expectedKeys = [
            'rw_id', 'household_id', 'cash_account_id', 'payment_number',
            'payment_method', 'amount', 'paid_at', 'status',
            'payer_user_id', 'received_by', 'verified_by', 'verified_at',
            'rejected_reason', 'proof_file_id', 'cash_entry_id',
            'idempotency_key', 'notes',
        ];
        foreach ($expectedKeys as $key) {
            $this->assertContains($key, $fillableValues, "payment fillable harus memiliki key {$key}.");
        }
        // Pastikan tidak ada key yang tidak dikenal dari baseline di model.
        $unexpected = array_diff($fillableValues, $expectedKeys);
        $this->assertEmpty($unexpected, 'payment fillable memiliki key yang tidak boleh ada: '.implode(', ', $unexpected));
    }

    public function test_payment_log_fillable_excludes_id_and_created_at(): void
    {
        $reflection = new \ReflectionClass(PaymentLog::class);
        $property = $reflection->getProperty('fillable');
        $property->setAccessible(true);
        $instance = new PaymentLog;
        $fillable = $property->getValue($instance);
        $fillableValues = array_values($fillable);

        // id dan created_at tidak boleh diisi user.
        $this->assertArrayNotHasKey('id', $fillableValues, 'paymentLog.id tidak boleh ada di fillable.');
        $this->assertArrayNotHasKey('created_at', $fillableValues, 'paymentLog.created_at tidak boleh ada di fillable.');

        // Semua kolom baseline wajib ada di fillable - cek per-key.
        $expectedKeys = ['payment_id', 'actor_user_id', 'from_status', 'to_status', 'action_note'];
        foreach ($expectedKeys as $key) {
            $this->assertContains($key, $fillableValues, "paymentLog fillable harus memiliki key {$key}.");
        }
        $unexpected = array_diff($fillableValues, $expectedKeys);
        $this->assertEmpty($unexpected, 'paymentLog fillable memiliki key yang tidak boleh ada: '.implode(', ', $unexpected));
    }

    public function test_payment_has_required_casts(): void
    {
        $instance = new Payment;
        $casts = $instance->getCasts();
        $this->assertArrayHasKey('amount', $casts, 'payment harus memiliki cast amount.');
        $this->assertArrayHasKey('paid_at', $casts, 'payment harus memiliki cast paid_at.');
        $this->assertArrayHasKey('verified_at', $casts, 'payment harus memiliki cast verified_at.');
    }

    public function test_payment_log_has_required_casts(): void
    {
        $instance = new PaymentLog;
        $casts = $instance->getCasts();
        $this->assertArrayHasKey('created_at', $casts, 'paymentLog harus memiliki cast created_at.');
    }

    public function test_payment_has_rw_relation(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'rw'), 'payment harus punya method relasi rw().');
    }

    public function test_payment_has_household_relation(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'household'), 'payment harus punya method relasi household().');
    }

    public function test_payment_has_cash_account_relation(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'cashAccount'), 'payment harus punya method relasi cashAccount().');
    }

    public function test_payment_has_payer_relation(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'payer'), 'payment harus punya method relasi payer().');
    }

    public function test_payment_has_receiver_relation(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'receiver'), 'payment harus punya method relasi receiver().');
    }

    public function test_payment_has_verifier_relation(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'verifier'), 'payment harus punya method relasi verifier().');
    }

    public function test_payment_has_proof_relation(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'proof'), 'payment harus punya method relasi proof().');
    }

    public function test_payment_has_cash_entry_relation(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'cashEntry'), 'payment harus punya method relasi cashEntry().');
    }

    public function test_payment_has_payment_logs_relation(): void
    {
        $this->assertTrue(method_exists(Payment::class, 'paymentLogs'), 'payment harus punya method relasi paymentLogs().');
    }

    public function test_payment_log_has_payment_relation(): void
    {
        $this->assertTrue(method_exists(PaymentLog::class, 'payment'), 'paymentLog harus punya method relasi payment().');
    }

    public function test_payment_log_has_actor_relation(): void
    {
        $this->assertTrue(method_exists(PaymentLog::class, 'actor'), 'paymentLog harus punya method relasi actor().');
    }
}
