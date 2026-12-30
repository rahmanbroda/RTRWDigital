<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\Household;
use App\Models\Payment;
use App\Models\PaymentLog;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InspectsMySqlSchema;
use Tests\TestCase;

/**
 * Phase 1A.5b — verifikasi INTEGRITAS constraint pada tabel `payments`
 * dan `payment_logs`.
 *
 * Setiap test menggunakan RefreshDatabase (transaksi di-rollback setelah
 * tiap test) dan membuat fixture sendiri di setUp. ID referensi selalu
 * diambil dari objek hasil insert (tidak ada ID hardcoded, tidak ada reset
 * AUTO_INCREMENT).
 */
class PaymentIntegrityTest extends TestCase
{
    use InspectsMySqlSchema;
    use RefreshDatabase;

    protected Rw $rw;

    protected Rt $rt;

    protected Household $household;

    protected CashAccount $cashAccount;

    protected User $user;

    protected CashEntry $cashEntry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalReferenceData();
    }

    /**
     * Fixture referensi: rws → rts → households → cash_accounts → users →
     * cash_entries. Semua relasi memakai ID aktual dari hasil create().
     * Diakhiri assertDatabaseHas untuk memastikan record benar-benar ada
     * sebelum dipakai test.
     */
    protected function createMinimalReferenceData(): void
    {
        $suffix = uniqid();

        $this->rw = Rw::create([
            'code' => 'rw-uji-'.$suffix,
            'name' => 'RW Uji '.$suffix,
        ]);

        $this->rt = Rt::create([
            'rw_id' => $this->rw->getKey(),
            'rt_number' => '01',
            'name' => 'RT Uji '.$suffix,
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
            'account_code' => 'KAS-'.$suffix,
            'account_name' => 'Kas Uji '.$suffix,
            'account_kind' => 'cash',
            'is_active' => true,
        ]);

        $this->user = User::create([
            'household_id' => $this->household->getKey(),
            'username' => 'user-uji-'.$suffix,
            'email' => 'uji-'.$suffix.'@example.test',
            'password' => bcrypt('nilai-uji-aman'),
            'account_status' => 'active',
        ]);

        $this->cashEntry = CashEntry::create([
            'cash_account_id' => $this->cashAccount->getKey(),
            'category_id' => null,
            'transfer_id' => null,
            'entry_number' => 'ENT-'.$suffix,
            'entry_date' => '2027-01-15',
            'entry_type' => 'income',
            'amount' => 10000,
            'description' => 'Test cash entry',
            'source_type' => null,
            'source_id' => null,
            'status' => 'draft',
            'created_by' => $this->user->getKey(),
        ]);
    }

    /**
     * Baris payment valid berbasis fixture aktual.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function paymentAttributes(array $overrides = []): array
    {
        return array_merge([
            'rw_id' => $this->rw->getKey(),
            'household_id' => $this->household->getKey(),
            'cash_account_id' => $this->cashAccount->getKey(),
            'payment_number' => 'PAY-'.uniqid(),
            'payment_method' => 'cash',
            'amount' => 10000,
            'paid_at' => now(),
            'status' => 'pending_verification',
        ], $overrides);
    }

    /**
     * Pastikan kegagalan query disebabkan constraint yang sedang diuji
     * (nama constraint muncul di pesan error MySQL).
     */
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

    /**
     * --- INSERT PEMBAYARAN DENGAN REFERENSI VALID DITERIMA ---
     */
    public function test_insert_payment_with_valid_references_is_accepted(): void
    {
        $payment = Payment::create($this->paymentAttributes([
            'payment_number' => 'TEST-001',
        ]));

        $this->assertNotNull($payment->getKey(), 'Payment dengan referensi valid harus tersimpan.');
        $this->assertDatabaseHas('payments', ['id' => $payment->getKey(), 'payment_number' => 'TEST-001']);
    }

    /**
     * --- CHECK: status default pending_verification ---
     */
    public function test_status_default_pending_verification(): void
    {
        $attrs = $this->paymentAttributes(['payment_number' => 'TEST-DEFAULT-STATUS']);
        unset($attrs['status']);

        $payment = Payment::create($attrs);

        $this->assertSame('pending_verification', $payment->fresh()->status, 'status default harus pending_verification.');
    }

    /**
     * --- CHECK: metode pembayaran menolak nilai tidak valid ---
     */
    public function test_check_payment_method_rejects_invalid(): void
    {
        $this->assertQueryFailsWith('chk_payments_method', function () {
            Payment::create($this->paymentAttributes([
                'payment_number' => 'TEST-METHOD-INVALID',
                'payment_method' => 'invalid_method',
            ]));
        });
    }

    /**
     * --- CHECK: status menolak nilai tidak valid ---
     */
    public function test_check_status_rejects_invalid(): void
    {
        $this->assertQueryFailsWith('chk_payments_status', function () {
            Payment::create($this->paymentAttributes([
                'payment_number' => 'TEST-STATUS-INVALID',
                'status' => 'invalid_status',
            ]));
        });
    }

    /**
     * --- CHECK: unique nomor pembayaran dalam RW ---
     */
    public function test_unique_payment_number_within_rw(): void
    {
        Payment::create($this->paymentAttributes(['payment_number' => 'DUPLICATE-TEST']));

        $this->assertQueryFailsWith('uq_payments_number', function () {
            Payment::create($this->paymentAttributes(['payment_number' => 'DUPLICATE-TEST']));
        });
    }

    /**
     * --- CHECK: unique cash_entry_id ---
     */
    public function test_unique_cash_entry_id(): void
    {
        $cashEntryId = $this->cashEntry->getKey();

        // Pastikan cash_entries record benar-benar tersedia sebelum dipakai FK.
        $this->assertDatabaseHas('cash_entries', ['id' => $cashEntryId]);

        Payment::create($this->paymentAttributes([
            'payment_number' => 'TEST-CASH-E-1',
            'cash_entry_id' => $cashEntryId,
        ]));

        $this->assertQueryFailsWith('uq_payments_cash_entry', function () use ($cashEntryId) {
            Payment::create($this->paymentAttributes([
                'payment_number' => 'TEST-CASH-E-2',
                'cash_entry_id' => $cashEntryId,
            ]));
        });
    }

    /**
     * --- CHECK: unique idempotency_key ---
     */
    public function test_unique_idempotency_key(): void
    {
        Payment::create($this->paymentAttributes([
            'payment_number' => 'TEST-IDEM-1',
            'idempotency_key' => 'DEDUP-KEY-1',
        ]));

        $this->assertQueryFailsWith('uq_payments_idempotency', function () {
            Payment::create($this->paymentAttributes([
                'payment_number' => 'TEST-IDEM-2',
                'idempotency_key' => 'DEDUP-KEY-1',
            ]));
        });
    }

    /**
     * --- Payment tidak dapat dihapus jika payment_logs masih mereferensikannya ---
     */
    public function test_payment_cannot_be_deleted_if_payment_logs_reference_it(): void
    {
        $payment = Payment::create($this->paymentAttributes(['payment_number' => 'TEST-NOT-DELETABLE']));

        $log = PaymentLog::create([
            'payment_id' => $payment->getKey(),
            'actor_user_id' => $this->user->getKey(),
            'from_status' => 'pending_verification',
            'to_status' => 'verified',
            'action_note' => 'Verifikasi awal',
        ]);

        $this->assertDatabaseHas('payment_logs', ['id' => $log->getKey()]);

        $this->assertQueryFailsWith('fk_payment_logs_payment', function () use ($payment) {
            $payment->delete();
        });
    }

    /**
     * --- PaymentLog wajib mereferensikan payment yang ada ---
     */
    public function test_payment_log_requires_existing_payment(): void
    {
        $this->assertQueryFailsWith('fk_payment_logs_payment', function () {
            PaymentLog::create([
                'payment_id' => 999999999,
                'actor_user_id' => null,
                'from_status' => 'pending_verification',
                'to_status' => 'verified',
                'action_note' => 'FK invalid',
            ]);
        });
    }

    /**
     * --- PaymentLog actor dapat NULL ---
     */
    public function test_payment_log_actor_can_be_null(): void
    {
        $payment = Payment::create($this->paymentAttributes(['payment_number' => 'TEST-ACTOR-NULL']));

        $log = PaymentLog::create([
            'payment_id' => $payment->getKey(),
            'from_status' => 'pending_verification',
            'to_status' => 'verified',
            'action_note' => 'Auto-generated entry',
        ]);

        $this->assertNotNull($log->getKey());
        $this->assertDatabaseHas('payment_logs', [
            'id' => $log->getKey(),
            'actor_user_id' => null,
        ]);
    }

    /**
     * --- Nilai nullable sesuai baseline ---
     */
    public function test_nullable_columns_payments_baseline(): void
    {
        $columns = $this->columnsByTable('payments');

        $nullable = ['payer_user_id', 'received_by', 'verified_by', 'verified_at',
            'rejected_reason', 'proof_file_id', 'cash_entry_id', 'idempotency_key', 'notes'];

        foreach ($nullable as $col) {
            $found = false;
            foreach ($columns as $key => $meta) {
                if (strtoupper($key) === strtoupper($col)) {
                    $found = true;
                    $this->assertSame('YES', (string) $meta->is_nullable, "payments.{$col} boleh NULL sesuai baseline.");
                    break;
                }
            }
            $this->assertTrue($found, "payments.{$col} harus ada di metadata.");
        }
    }

    public function test_nullable_columns_payment_logs_baseline(): void
    {
        $columns = $this->columnsByTable('payment_logs');

        $nullable = ['actor_user_id', 'from_status'];

        foreach ($nullable as $col) {
            $found = false;
            foreach ($columns as $key => $meta) {
                if (strtoupper($key) === strtoupper($col)) {
                    $found = true;
                    $this->assertSame('YES', (string) $meta->is_nullable, "payment_logs.{$col} boleh NULL sesuai baseline.");
                    break;
                }
            }
            $this->assertTrue($found, "payment_logs.{$col} harus ada di metadata.");
        }
    }

    /**
     * --- PaymentLog runtime timestamps: timestamps aktif, updated_at off ---
     */
    public function test_payment_log_timestamp_configuration(): void
    {
        $log = new PaymentLog;

        $this->assertTrue($log->usesTimestamps(), 'PaymentLog::usesTimestamps() harus true.');
        $this->assertSame('created_at', $log->getCreatedAtColumn(), 'getCreatedAtColumn() harus created_at.');
        $this->assertNull($log->getUpdatedAtColumn(), 'getUpdatedAtColumn() harus null.');
    }

    /**
     * --- PaymentLog disimpan via Eloquent tanpa kolom updated_at ---
     */
    public function test_payment_log_eloquent_save_sets_created_at_without_updated_at_column(): void
    {
        $payment = Payment::create($this->paymentAttributes(['payment_number' => 'TEST-LOG-SAVE']));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $log = PaymentLog::create([
            'payment_id' => $payment->getKey(),
            'actor_user_id' => $this->user->getKey(),
            'from_status' => 'pending_verification',
            'to_status' => 'verified',
            'action_note' => 'Simpan via Eloquent',
        ]);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $insertSql = '';
        foreach ($queries as $entry) {
            if (stripos($entry['query'], 'insert into `payment_logs`') !== false) {
                $insertSql = $entry['query'];
                break;
            }
        }

        $this->assertNotSame('', $insertSql, 'Insert payment_logs harus dijalankan.');
        $this->assertStringNotContainsString('updated_at', $insertSql, 'SQL insert payment_logs tidak boleh memuat updated_at.');

        $fresh = $log->fresh();
        $this->assertNotNull($log->getKey(), 'PaymentLog harus tersimpan.');
        $this->assertNotNull($fresh->created_at, 'created_at harus terisi.');
        $this->assertDatabaseHas('payment_logs', ['id' => $log->getKey()]);

        // Relasi PaymentLog -> Payment dan Payment -> PaymentLog.
        $this->assertTrue($fresh->payment->is($payment), 'Relasi PaymentLog->payment harus mengarah ke Payment yang benar.');
        $this->assertTrue($payment->paymentLogs()->whereKey($log->getKey())->exists(), 'Relasi Payment->paymentLogs harus berjalan.');
        $this->assertCount(1, $payment->paymentLogs, 'Payment harus memiliki 1 PaymentLog.');
    }

    private function columnsByTable(string $table): array
    {
        $rows = DB::select(
            'SELECT COLUMN_NAME, IS_NULLABLE, DATA_TYPE, COLUMN_DEFAULT, EXTRA FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
            [$table]
        );

        $map = [];
        foreach ($rows as $row) {
            $key = (string) $row->COLUMN_NAME;
            $map[$key] = (object) [
                'is_nullable' => (string) $row->IS_NULLABLE,
                'data_type' => (string) $row->DATA_TYPE,
                'column_default' => $row->COLUMN_DEFAULT,
                'extra' => $row->EXTRA,
            ];
        }

        return $map;
    }
}
