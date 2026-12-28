<?php

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashCategory;
use App\Models\CashEntry;
use App\Models\CashTransfer;
use App\Models\CashTransferLog;
use App\Models\Rw;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.4c — pengujian model CashTransfer, CashEntry, dan
 * CashTransferLog: pemetaan tabel & `$fillable` eksplisit persis
 * spesifikasi (id/created_at/updated_at tidak fillable), cast (CashTransfer:
 * amount integer, transfer_date date, sent_at/received_at datetime;
 * CashEntry: amount integer, entry_date date, approved_at/posted_at
 * datetime), timestamp Eloquent dengan UPDATED_AT = null pada
 * CashTransferLog (baseline hanya memiliki created_at), tanpa SoftDeletes,
 * relasi maju (rw/sourceCashAccount/destinationCashAccount/creator/sender/
 * receiver/proofFile/sourceEntry/destinationEntry/entries/transferLogs;
 * cashAccount/category/transfer/creator/approver/attachment), relasi
 * self-reference reversal (reversalOf/reversals), relasi FK sirkular
 * sourceEntry/destinationEntry, serta relasi balik aditif pada Rw,
 * CashAccount, CashCategory, User, dan StoredFile.
 *
 * Berjalan di MySQL (rt_rw_digital_test) lewat RefreshDatabase + preflight
 * safety guard; fixture hanya data uji aman (bukan data sensitif nyata).
 */
class CashTransfersEntriesModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_map_to_expected_tables_with_eloquent_timestamps_and_no_soft_deletes(): void
    {
        $transfer = new CashTransfer;
        $entry = new CashEntry;
        $log = new CashTransferLog;

        $this->assertSame('cash_transfers', $transfer->getTable(), 'CashTransfer harus memetakan tabel cash_transfers.');
        $this->assertSame('cash_entries', $entry->getTable(), 'CashEntry harus memetakan tabel cash_entries.');
        $this->assertSame('cash_transfer_logs', $log->getTable(), 'CashTransferLog harus memetakan tabel cash_transfer_logs.');

        foreach ([$transfer, $entry, $log] as $model) {
            $this->assertTrue($model->usesTimestamps(), 'Timestamp Eloquent harus aktif untuk seluruh model CashTransfer.');
        }

        foreach ([CashTransfer::class, CashEntry::class, CashTransferLog::class] as $class) {
            $this->assertNotContains(SoftDeletes::class, class_uses_recursive($class), "{$class} tidak boleh memakai SoftDeletes.");
        }
    }

    public function test_updated_at_is_null_on_cash_transfer_log_only(): void
    {
        $this->assertSame('updated_at', (new CashTransfer)->getUpdatedAtColumn(), 'CashTransfer harus memakai kolom updated_at default.');
        $this->assertSame('updated_at', (new CashEntry)->getUpdatedAtColumn(), 'CashEntry harus memakai kolom updated_at default.');

        // Kebijakan §4: tabel cash_transfer_logs tidak memiliki updated_at.
        $this->assertNull((new CashTransferLog)->getUpdatedAtColumn(), 'CashTransferLog harus menetapkan UPDATED_AT = null.');

        foreach ([CashTransfer::class, CashEntry::class, CashTransferLog::class] as $class) {
            $this->assertSame('created_at', (new $class)->getCreatedAtColumn(), "{$class} harus memakai kolom created_at default.");
        }
    }

    public function test_cash_transfer_fillable_is_exact_and_excludes_id_and_timestamps(): void
    {
        $fillable = (new CashTransfer)->getFillable();

        $this->assertSame([
            'rw_id',
            'transfer_number',
            'source_cash_account_id',
            'destination_cash_account_id',
            'amount',
            'status',
            'transfer_date',
            'sent_at',
            'received_at',
            'created_by',
            'sent_by',
            'received_by',
            'source_entry_id',
            'destination_entry_id',
            'proof_file_id',
            'notes',
        ], $fillable, '$fillable CashTransfer harus persis sesuai spesifikasi.');

        foreach (['id', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "CashTransfer.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_cash_entry_fillable_is_exact_and_excludes_id_and_timestamps(): void
    {
        $fillable = (new CashEntry)->getFillable();

        $this->assertSame([
            'cash_account_id',
            'category_id',
            'transfer_id',
            'entry_number',
            'entry_date',
            'entry_type',
            'amount',
            'description',
            'source_type',
            'source_id',
            'status',
            'created_by',
            'approved_by',
            'approved_at',
            'posted_at',
            'reversal_of_id',
            'attachment_file_id',
        ], $fillable, '$fillable CashEntry harus persis sesuai spesifikasi.');

        foreach (['id', 'created_at', 'updated_at'] as $column) {
            $this->assertNotContains($column, $fillable, "CashEntry.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_cash_transfer_log_fillable_is_exact_and_excludes_id_and_timestamps(): void
    {
        $fillable = (new CashTransferLog)->getFillable();

        $this->assertSame([
            'cash_transfer_id',
            'actor_user_id',
            'from_status',
            'to_status',
            'note',
        ], $fillable, '$fillable CashTransferLog harus persis sesuai spesifikasi.');

        foreach (['id', 'created_at'] as $column) {
            $this->assertNotContains($column, $fillable, "CashTransferLog.{$column} tidak boleh masuk \$fillable.");
        }
    }

    public function test_cash_transfer_casts_match_specification(): void
    {
        $casts = (new CashTransfer)->getCasts();

        $this->assertSame('integer', $casts['amount'] ?? null, 'CashTransfer.amount harus di-cast integer.');
        $this->assertSame('date', $casts['transfer_date'] ?? null, 'CashTransfer.transfer_date harus di-cast date.');
        $this->assertSame('datetime', $casts['sent_at'] ?? null, 'CashTransfer.sent_at harus di-cast datetime.');
        $this->assertSame('datetime', $casts['received_at'] ?? null, 'CashTransfer.received_at harus di-cast datetime.');

        // status / transfer_number tidak boleh di-cast otomatis (nilai tetap
        // string apa adanya — tanpa accessor/mutator normalisasi).
        $this->assertArrayNotHasKey('status', $casts, 'status tidak boleh di-cast otomatis.');
        $this->assertArrayNotHasKey('transfer_number', $casts, 'transfer_number tidak boleh di-cast otomatis.');
    }

    public function test_cash_entry_casts_match_specification(): void
    {
        $casts = (new CashEntry)->getCasts();

        $this->assertSame('integer', $casts['amount'] ?? null, 'CashEntry.amount harus di-cast integer.');
        $this->assertSame('date', $casts['entry_date'] ?? null, 'CashEntry.entry_date harus di-cast date.');
        $this->assertSame('datetime', $casts['approved_at'] ?? null, 'CashEntry.approved_at harus di-cast datetime.');
        $this->assertSame('datetime', $casts['posted_at'] ?? null, 'CashEntry.posted_at harus di-cast datetime.');

        // entry_type / status / source_type tidak boleh di-cast otomatis.
        $this->assertArrayNotHasKey('entry_type', $casts, 'entry_type tidak boleh di-cast otomatis.');
        $this->assertArrayNotHasKey('status', $casts, 'status tidak boleh di-cast otomatis.');
        $this->assertArrayNotHasKey('source_type', $casts, 'source_type tidak boleh di-cast otomatis.');
    }

    public function test_cash_transfer_relations_forward_with_fixtures(): void
    {
        $rw = Rw::create(['code' => 'RW-CTE-M1', 'name' => 'RW Cash Transfer Model 1']);
        $source = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CTE-M1-SRC',
            'account_name' => 'Kas Sumber Model 1',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $destination = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CTE-M1-DEST',
            'account_name' => 'Kas Tujuan Model 1',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);
        $creator = User::create(['username' => 'pembuat-ct-m1', 'password' => 'nilai-uji-aman']);
        $sender = User::create(['username' => 'pengirim-ct-m1', 'password' => 'nilai-uji-aman']);
        $receiver = User::create(['username' => 'penerima-ct-m1', 'password' => 'nilai-uji-aman']);
        $proof = StoredFile::create([
            'disk' => 'private',
            'storage_path' => 'uji-model/ct-m1-'.uniqid().'.pdf',
            'original_filename' => 'bukti-transfer-model.pdf',
            'generated_filename' => 'generated-ct-m1-'.uniqid().'.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 4096,
            'sha256_hash' => str_repeat('b', 32),
            'classification' => 'internal',
            'uploaded_by' => $creator->id,
        ]);

        $transfer = CashTransfer::create([
            'rw_id' => $rw->id,
            'transfer_number' => 'TRF-CTE-M1',
            'source_cash_account_id' => $source->id,
            'destination_cash_account_id' => $destination->id,
            'amount' => 500000,
            'status' => 'received',
            'transfer_date' => '2027-01-15',
            'sent_at' => '2027-01-15 09:00:00',
            'received_at' => '2027-01-15 10:00:00',
            'created_by' => $creator->id,
            'sent_by' => $sender->id,
            'received_by' => $receiver->id,
            'proof_file_id' => $proof->id,
            'notes' => 'Transfer kas untuk pengujian model.',
        ]);

        $fresh = $transfer->fresh();

        $this->assertInstanceOf(BelongsTo::class, $fresh->rw());
        $this->assertInstanceOf(BelongsTo::class, $fresh->sourceCashAccount());
        $this->assertInstanceOf(BelongsTo::class, $fresh->destinationCashAccount());
        $this->assertInstanceOf(BelongsTo::class, $fresh->creator());
        $this->assertInstanceOf(BelongsTo::class, $fresh->sender());
        $this->assertInstanceOf(BelongsTo::class, $fresh->receiver());
        $this->assertInstanceOf(BelongsTo::class, $fresh->proofFile());
        $this->assertInstanceOf(HasMany::class, $fresh->entries());
        $this->assertInstanceOf(HasMany::class, $fresh->transferLogs());

        $this->assertSame($rw->id, $fresh->rw?->id);
        $this->assertSame($source->id, $fresh->sourceCashAccount?->id);
        $this->assertSame($destination->id, $fresh->destinationCashAccount?->id);
        $this->assertSame($creator->id, $fresh->creator?->id);
        $this->assertSame($sender->id, $fresh->sender?->id);
        $this->assertSame($receiver->id, $fresh->receiver?->id);
        $this->assertSame($proof->id, $fresh->proofFile?->id);
        $this->assertCount(0, $fresh->entries, 'Belum ada entri tertaut pada transfer baru.');
        $this->assertCount(0, $fresh->transferLogs);
        $this->assertSame('2027-01-15', $fresh->transfer_date->toDateString());
        $this->assertSame(500000, $fresh->amount);
        $this->assertNotNull($fresh->sent_at);
        $this->assertNotNull($fresh->received_at);
    }

    public function test_cash_transfer_circular_entry_relations_and_entries_pair(): void
    {
        $rw = Rw::create(['code' => 'RW-CTE-M2', 'name' => 'RW Cash Transfer Model 2']);
        $source = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CTE-M2-SRC',
            'account_name' => 'Kas Sumber Model 2',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $destination = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CTE-M2-DEST',
            'account_name' => 'Kas Tujuan Model 2',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);
        $creator = User::create(['username' => 'pembuat-ct-m2', 'password' => 'nilai-uji-aman']);

        $transfer = CashTransfer::create([
            'rw_id' => $rw->id,
            'transfer_number' => 'TRF-CTE-M2',
            'source_cash_account_id' => $source->id,
            'destination_cash_account_id' => $destination->id,
            'amount' => 250000,
            'status' => 'sent',
            'transfer_date' => '2027-02-01',
            'created_by' => $creator->id,
        ]);

        // Pasangan entri dengan transfer_id sama (PRD KAS-08).
        $sourceEntry = CashEntry::create([
            'cash_account_id' => $source->id,
            'category_id' => null,
            'transfer_id' => $transfer->id,
            'entry_number' => 'ENT-CTE-M2-OUT',
            'entry_date' => '2027-02-01',
            'entry_type' => 'transfer_out',
            'amount' => 250000,
            'status' => 'posted',
            'created_by' => $creator->id,
        ]);
        $destinationEntry = CashEntry::create([
            'cash_account_id' => $destination->id,
            'category_id' => null,
            'transfer_id' => $transfer->id,
            'entry_number' => 'ENT-CTE-M2-IN',
            'entry_date' => '2027-02-01',
            'entry_type' => 'transfer_in',
            'amount' => 250000,
            'status' => 'draft',
            'created_by' => $creator->id,
        ]);

        // FK sirkular ditautkan setelah pasangan entri tersedia.
        $transfer->update([
            'source_entry_id' => $sourceEntry->id,
            'destination_entry_id' => $destinationEntry->id,
        ]);

        $fresh = $transfer->fresh();

        $this->assertInstanceOf(BelongsTo::class, $fresh->sourceEntry());
        $this->assertInstanceOf(BelongsTo::class, $fresh->destinationEntry());
        $this->assertInstanceOf(HasMany::class, $fresh->entries());
        $this->assertSame($sourceEntry->id, $fresh->sourceEntry?->id);
        $this->assertSame($destinationEntry->id, $fresh->destinationEntry?->id);
        $this->assertCount(2, $fresh->entries, 'Pasangan entri harus tertaut via transfer_id.');
        $this->assertSame('transfer_out', $fresh->sourceEntry?->entry_type);
        $this->assertSame('transfer_in', $fresh->destinationEntry?->entry_type);
    }

    public function test_cash_entry_relations_forward_with_fixtures(): void
    {
        $rw = Rw::create(['code' => 'RW-CRE-M3', 'name' => 'RW Cash Entry Model 3']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CRE-M3',
            'account_name' => 'Kas Entri Model 3',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $otherAccount = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CRE-M3-OTHER',
            'account_name' => 'Kas Entri Model 3 Lain',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);
        $category = CashCategory::create([
            'rw_id' => $rw->id,
            'cash_account_id' => $account->id,
            'category_type' => 'expense',
            'category_code' => 'TRX-M3',
            'name' => 'Kategori Entri Model 3',
            'is_active' => true,
            'sort_order' => 0,
        ]);
        $creator = User::create(['username' => 'pembuat-ce-m3', 'password' => 'nilai-uji-aman']);
        $approver = User::create(['username' => 'penyetuju-ce-m3', 'password' => 'nilai-uji-aman']);
        $attachment = StoredFile::create([
            'disk' => 'private',
            'storage_path' => 'uji-model/ce-m3-'.uniqid().'.pdf',
            'original_filename' => 'lampiran-entri-model.pdf',
            'generated_filename' => 'generated-ce-m3-'.uniqid().'.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 8192,
            'sha256_hash' => str_repeat('c', 32),
            'classification' => 'internal',
            'uploaded_by' => $creator->id,
        ]);

        $transfer = CashTransfer::create([
            'rw_id' => $rw->id,
            'transfer_number' => 'TRF-CRE-M3',
            'source_cash_account_id' => $account->id,
            'destination_cash_account_id' => $otherAccount->id,
            'amount' => 75000,
            'status' => 'draft',
            'transfer_date' => '2027-03-01',
            'created_by' => $creator->id,
        ]);

        $entry = CashEntry::create([
            'cash_account_id' => $account->id,
            'category_id' => $category->id,
            'transfer_id' => $transfer->id,
            'entry_number' => 'ENT-CRE-M3',
            'entry_date' => '2027-03-01',
            'entry_type' => 'expense',
            'amount' => 75000,
            'description' => 'Entri untuk pengujian relasi maju.',
            'source_type' => 'manual',
            'source_id' => 1,
            'status' => 'pending_approval',
            'created_by' => $creator->id,
            'approved_by' => $approver->id,
            'approved_at' => '2027-03-02 08:00:00',
            'posted_at' => null,
            'reversal_of_id' => null,
            'attachment_file_id' => $attachment->id,
        ]);

        $fresh = $entry->fresh();

        $this->assertInstanceOf(BelongsTo::class, $fresh->cashAccount());
        $this->assertInstanceOf(BelongsTo::class, $fresh->category());
        $this->assertInstanceOf(BelongsTo::class, $fresh->transfer());
        $this->assertInstanceOf(BelongsTo::class, $fresh->creator());
        $this->assertInstanceOf(BelongsTo::class, $fresh->approver());
        $this->assertInstanceOf(BelongsTo::class, $fresh->attachment());
        $this->assertInstanceOf(BelongsTo::class, $fresh->reversalOf());
        $this->assertInstanceOf(HasMany::class, $fresh->reversals());

        $this->assertSame($account->id, $fresh->cashAccount?->id);
        $this->assertSame($category->id, $fresh->category?->id);
        $this->assertSame($transfer->id, $fresh->transfer?->id);
        $this->assertSame($creator->id, $fresh->creator?->id);
        $this->assertSame($approver->id, $fresh->approver?->id);
        $this->assertSame($attachment->id, $fresh->attachment?->id);
        $this->assertNull($fresh->reversalOf, 'reversalOf() harus null ketika reversal_of_id null.');
        $this->assertCount(0, $fresh->reversals);
        $this->assertSame('2027-03-01', $fresh->entry_date->toDateString());
        $this->assertSame(75000, $fresh->amount);
        $this->assertNotNull($fresh->approved_at);
        $this->assertNull($fresh->posted_at);
    }

    public function test_cash_entry_self_reference_reversal_relations(): void
    {
        $rw = Rw::create(['code' => 'RW-CRE-M4', 'name' => 'RW Cash Entry Model 4']);
        $account = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CRE-M4',
            'account_name' => 'Kas Entri Model 4',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $creator = User::create(['username' => 'pembuat-ce-m4', 'password' => 'nilai-uji-aman']);

        $original = CashEntry::create([
            'cash_account_id' => $account->id,
            'entry_number' => 'ENT-CRE-M4-ORIG',
            'entry_date' => '2027-04-01',
            'entry_type' => 'income',
            'amount' => 100000,
            'status' => 'posted',
            'created_by' => $creator->id,
        ]);
        $reversal = CashEntry::create([
            'cash_account_id' => $account->id,
            'entry_number' => 'ENT-CRE-M4-REV',
            'entry_date' => '2027-04-02',
            'entry_type' => 'adjustment_out',
            'amount' => 100000,
            'status' => 'posted',
            'created_by' => $creator->id,
            'reversal_of_id' => $original->id,
        ]);

        $this->assertInstanceOf(BelongsTo::class, $reversal->reversalOf());
        $this->assertInstanceOf(HasMany::class, $original->reversals());
        $this->assertSame($original->id, $reversal->fresh()->reversalOf?->id);
        $this->assertCount(1, $original->fresh()->reversals);
        $this->assertSame($reversal->id, $original->fresh()->reversals[0]->id);
        $this->assertNull($original->fresh()->reversalOf, 'Entri asal tidak memiliki reversal_of_id.');
    }

    public function test_cash_transfer_log_relations_and_timestamp_policy(): void
    {
        $rw = Rw::create(['code' => 'RW-CTL-M5', 'name' => 'RW Cash Transfer Log Model 5']);
        $source = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CTL-M5-SRC',
            'account_name' => 'Kas Sumber Log Model 5',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $destination = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-CTL-M5-DEST',
            'account_name' => 'Kas Tujuan Log Model 5',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);
        $creator = User::create(['username' => 'pembuat-ctl-m5', 'password' => 'nilai-uji-aman']);
        $actor = User::create(['username' => 'aktor-ctl-m5', 'password' => 'nilai-uji-aman']);

        $transfer = CashTransfer::create([
            'rw_id' => $rw->id,
            'transfer_number' => 'TRF-CTL-M5',
            'source_cash_account_id' => $source->id,
            'destination_cash_account_id' => $destination->id,
            'amount' => 150000,
            'status' => 'draft',
            'transfer_date' => '2027-05-01',
            'created_by' => $creator->id,
        ]);

        $log = CashTransferLog::create([
            'cash_transfer_id' => $transfer->id,
            'actor_user_id' => $actor->id,
            'from_status' => 'draft',
            'to_status' => 'sent',
            'note' => 'Log untuk pengujian relasi.',
        ]);

        $this->assertInstanceOf(BelongsTo::class, $log->cashTransfer());
        $this->assertInstanceOf(BelongsTo::class, $log->actor());
        $this->assertSame($transfer->id, $log->fresh()->cashTransfer?->id);
        $this->assertSame($actor->id, $log->fresh()->actor?->id);

        // Kebijakan §4: CashTransferLog UPDATED_AT = null; Eloquent mengelola
        // created_at.
        $this->assertNull($log->getUpdatedAtColumn(), 'CashTransferLog harus menetapkan UPDATED_AT = null.');
        $this->assertNotNull($log->created_at, 'created_at harus diisi Eloquent (CashTransferLog).');
        $this->assertArrayNotHasKey('updated_at', $log->getAttributes(), 'Atribut updated_at tidak boleh ada pada CashTransferLog.');

        // Relasi balik dari CashTransfer.
        $this->assertInstanceOf(HasMany::class, $transfer->fresh()->transferLogs());
        $this->assertCount(1, $transfer->fresh()->transferLogs);
    }

    public function test_reverse_relations_on_rw_cash_account_and_category(): void
    {
        $rw = Rw::create(['code' => 'RW-REV-M5', 'name' => 'RW Reverse Model 5']);
        $source = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-REV-M5-SRC',
            'account_name' => 'Kas Sumber Reverse Model 5',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $destination = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-REV-M5-DEST',
            'account_name' => 'Kas Tujuan Reverse Model 5',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);
        $category = CashCategory::create([
            'rw_id' => $rw->id,
            'cash_account_id' => $source->id,
            'category_type' => 'income',
            'category_code' => 'REV-M5',
            'name' => 'Kategori Reverse Model 5',
            'is_active' => true,
            'sort_order' => 0,
        ]);
        $creator = User::create(['username' => 'pembuat-rev-m5', 'password' => 'nilai-uji-aman']);

        $transfer = CashTransfer::create([
            'rw_id' => $rw->id,
            'transfer_number' => 'TRF-REV-M5',
            'source_cash_account_id' => $source->id,
            'destination_cash_account_id' => $destination->id,
            'amount' => 300000,
            'status' => 'received',
            'transfer_date' => '2027-06-01',
            'created_by' => $creator->id,
        ]);

        CashEntry::create([
            'cash_account_id' => $source->id,
            'category_id' => $category->id,
            'transfer_id' => $transfer->id,
            'entry_number' => 'ENT-REV-M5-1',
            'entry_date' => '2027-06-01',
            'entry_type' => 'transfer_out',
            'amount' => 300000,
            'status' => 'posted',
            'created_by' => $creator->id,
        ]);
        CashEntry::create([
            'cash_account_id' => $destination->id,
            'category_id' => null,
            'transfer_id' => $transfer->id,
            'entry_number' => 'ENT-REV-M5-2',
            'entry_date' => '2027-06-01',
            'entry_type' => 'transfer_in',
            'amount' => 300000,
            'status' => 'draft',
            'created_by' => $creator->id,
        ]);

        // Relasi balik aditif (Phase 1A.4c) pada Rw, CashAccount, CashCategory.
        $this->assertInstanceOf(HasMany::class, $rw->cashTransfers());
        $this->assertSame(1, $rw->cashTransfers()->count());

        $this->assertInstanceOf(HasMany::class, $source->cashEntries());
        $this->assertInstanceOf(HasMany::class, $source->transfersAsSource());
        $this->assertInstanceOf(HasMany::class, $source->transfersAsDestination());
        $this->assertSame(1, $source->cashEntries()->count());
        $this->assertSame(1, $source->transfersAsSource()->count());
        $this->assertSame(0, $source->transfersAsDestination()->count());

        $this->assertSame(1, $destination->cashEntries()->count());
        $this->assertSame(0, $destination->transfersAsSource()->count());
        $this->assertSame(1, $destination->transfersAsDestination()->count());

        $this->assertInstanceOf(HasMany::class, $category->cashEntries());
        $this->assertSame(1, $category->cashEntries()->count());

        $this->assertInstanceOf(HasMany::class, $creator->cashTransfersCreated());
        $this->assertInstanceOf(HasMany::class, $creator->cashEntriesCreated());
        $this->assertSame(1, $creator->cashTransfersCreated()->count());
        $this->assertSame(2, $creator->cashEntriesCreated()->count());
    }

    public function test_reverse_relations_on_users_and_stored_files(): void
    {
        $rw = Rw::create(['code' => 'RW-REV-M6', 'name' => 'RW Reverse Model 6']);
        $source = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-REV-M6-SRC',
            'account_name' => 'Kas Sumber Reverse Model 6',
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
        $destination = CashAccount::create([
            'rw_id' => $rw->id,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-REV-M6-DEST',
            'account_name' => 'Kas Tujuan Reverse Model 6',
            'account_kind' => 'bank',
            'is_active' => true,
            'created_by' => null,
        ]);
        $creator = User::create(['username' => 'pembuat-rev-m6', 'password' => 'nilai-uji-aman']);
        $sender = User::create(['username' => 'pengirim-rev-m6', 'password' => 'nilai-uji-aman']);
        $receiver = User::create(['username' => 'penerima-rev-m6', 'password' => 'nilai-uji-aman']);
        $approver = User::create(['username' => 'penyetuju-rev-m6', 'password' => 'nilai-uji-aman']);
        $actor = User::create(['username' => 'aktor-rev-m6', 'password' => 'nilai-uji-aman']);
        $proof = StoredFile::create([
            'disk' => 'private',
            'storage_path' => 'uji-model/rev-m6-proof-'.uniqid().'.pdf',
            'original_filename' => 'bukti-reverse-model.pdf',
            'generated_filename' => 'generated-rev-m6-'.uniqid().'.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 2048,
            'sha256_hash' => str_repeat('d', 32),
            'classification' => 'internal',
            'uploaded_by' => $creator->id,
        ]);
        $attachment = StoredFile::create([
            'disk' => 'private',
            'storage_path' => 'uji-model/rev-m6-attach-'.uniqid().'.pdf',
            'original_filename' => 'lampiran-reverse-model.pdf',
            'generated_filename' => 'generated-rev-m6-attach-'.uniqid().'.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 1024,
            'sha256_hash' => str_repeat('e', 32),
            'classification' => 'internal',
            'uploaded_by' => null,
        ]);

        $transfer = CashTransfer::create([
            'rw_id' => $rw->id,
            'transfer_number' => 'TRF-REV-M6',
            'source_cash_account_id' => $source->id,
            'destination_cash_account_id' => $destination->id,
            'amount' => 300000,
            'status' => 'received',
            'transfer_date' => '2027-06-01',
            'created_by' => $creator->id,
            'sent_by' => $sender->id,
            'received_by' => $receiver->id,
            'proof_file_id' => $proof->id,
        ]);

        CashEntry::create([
            'cash_account_id' => $source->id,
            'category_id' => null,
            'transfer_id' => $transfer->id,
            'entry_number' => 'ENT-REV-M6',
            'entry_date' => '2027-06-01',
            'entry_type' => 'transfer_out',
            'amount' => 300000,
            'status' => 'posted',
            'created_by' => $creator->id,
            'approved_by' => $approver->id,
            'attachment_file_id' => $attachment->id,
        ]);

        CashTransferLog::create([
            'cash_transfer_id' => $transfer->id,
            'actor_user_id' => $actor->id,
            'from_status' => 'draft',
            'to_status' => 'received',
        ]);

        // Relasi balik aditif (Phase 1A.4c) pada User dan StoredFile.
        $this->assertInstanceOf(HasMany::class, $sender->cashTransfersSent());
        $this->assertInstanceOf(HasMany::class, $receiver->cashTransfersReceived());
        $this->assertSame(1, $sender->cashTransfersSent()->count());
        $this->assertSame(1, $receiver->cashTransfersReceived()->count());

        $this->assertInstanceOf(HasMany::class, $approver->cashEntriesApproved());
        $this->assertSame(1, $approver->cashEntriesApproved()->count());

        $this->assertInstanceOf(HasMany::class, $actor->transferLogsAsActor());
        $this->assertSame(1, $actor->transferLogsAsActor()->count());

        $this->assertInstanceOf(HasMany::class, $proof->transferProofs());
        $this->assertInstanceOf(HasMany::class, $proof->entryAttachments());
        $this->assertSame(1, $proof->transferProofs()->count());
        $this->assertSame(0, $proof->entryAttachments()->count());

        $this->assertSame(1, $attachment->entryAttachments()->count());
    }
}
