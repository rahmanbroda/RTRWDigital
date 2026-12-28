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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1A.4c — uji integritas DATA tabel cash_transfers, cash_entries, dan
 * cash_transfer_logs: FK valid/invalid beserta delete rule (RESTRICT /
 * SET NULL), unique constraint baseline (uq_cash_transfers_number,
 * uq_cash_entries_number, uq_cash_entries_source — termasuk semantik NULL
 * MySQL), CHECK constraint chk_cash_transfer_accounts (kas sumber dan
 * tujuan harus berbeda), chk_cash_transfer_status, chk_cash_entries_type,
 * chk_cash_entries_status, FK sirkular fk_cash_transfers_source_entry /
 * fk_cash_transfers_destination_entry, self-FK fk_cash_entries_reversal,
 * default database (status 'draft'; entry_type dan to_status NOT NULL tanpa
 * default), dan kebijakan timestamp §4 (cash_transfers/cash_entries:
 * dikelola Eloquent tanpa default database; cash_transfer_logs: created_at
 * DEFAULT CURRENT_TIMESTAMP diisi database).
 *
 * Aturan bisnis lintas tabel (kesesuaian RW kas sumber/tujuan, kewenangan
 * pengguna, validasi saldo, transisi status, nominal positif, konsistensi
 * pasangan transfer, dan reversal) TIDAK ditegakkan database pada subfase
 * ini — tanpa composite FK/trigger/constraint tambahan.
 *
 * Berjalan di MySQL `rt_rw_digital_test`; preflight safety guard (TestCase)
 * berjalan SEBELUM RefreshDatabase sehingga tidak mungkin menyentuh database
 * dev. Nilai uji hanya contoh aman (bukan data sensitif nyata).
 */
class CashTransfersEntriesIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_transfer_is_accepted(): void
    {
        $rw = $this->rw('RW-CTR-I1');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I1', 'Kas Sumber Integritas 1');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I1', 'Kas Tujuan Integritas 1');
        $user = User::create(['username' => 'integritas-transfer-i1', 'password' => 'nilai-uji-aman']);

        $id = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id));

        $this->assertGreaterThan(0, $id, 'Insert cash_transfers dengan FK valid harus diterima.');
        $this->assertNotNull(DB::table('cash_transfers')->where('id', $id)->first());
    }

    public function test_missing_rw_is_rejected_by_fk_cash_transfers_rw(): void
    {
        $rw = $this->rw('RW-CTR-I2');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I2', 'Kas Sumber Integritas 2');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I2', 'Kas Tujuan Integritas 2');
        $user = User::create(['username' => 'integritas-transfer-i2', 'password' => 'nilai-uji-aman']);

        $this->assertInsertRejected('cash_transfers', $this->transferRow(999999, (int) $source->id, (int) $destination->id, (int) $user->id), 'fk_cash_transfers_rw');
    }

    public function test_missing_source_or_destination_cash_account_is_rejected_by_fk(): void
    {
        $rw = $this->rw('RW-CTR-I3');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I3', 'Kas Sumber Integritas 3');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I3', 'Kas Tujuan Integritas 3');
        $user = User::create(['username' => 'integritas-transfer-i3', 'password' => 'nilai-uji-aman']);

        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, 999999, (int) $destination->id, (int) $user->id),
            'fk_cash_transfers_source'
        );
        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, (int) $source->id, 999999, (int) $user->id),
            'fk_cash_transfers_destination'
        );
    }

    public function test_missing_creator_is_rejected_by_fk_cash_transfers_creator(): void
    {
        $rw = $this->rw('RW-CTR-I4');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I4', 'Kas Sumber Integritas 4');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I4', 'Kas Tujuan Integritas 4');

        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, 999999),
            'fk_cash_transfers_creator'
        );
    }

    public function test_same_source_and_destination_cash_account_is_rejected_by_chk_cash_transfer_accounts(): void
    {
        $rw = $this->rw('RW-CTR-I5');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CTR-SAME-I5', 'Kas Sama Integritas 5');
        $user = User::create(['username' => 'integritas-transfer-i5', 'password' => 'nilai-uji-aman']);

        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, (int) $account->id, (int) $account->id, (int) $user->id),
            'chk_cash_transfer_accounts'
        );
    }

    public function test_invalid_transfer_status_is_rejected_by_chk_cash_transfer_status(): void
    {
        $rw = $this->rw('RW-CTR-I6');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I6', 'Kas Sumber Integritas 6');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I6', 'Kas Tujuan Integritas 6');
        $user = User::create(['username' => 'integritas-transfer-i6', 'password' => 'nilai-uji-aman']);

        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, ['status' => 'pending']),
            'chk_cash_transfer_status'
        );
    }

    public function test_all_valid_transfer_statuses_are_accepted(): void
    {
        $rw = $this->rw('RW-CTR-I7');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I7', 'Kas Sumber Integritas 7');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I7', 'Kas Tujuan Integritas 7');
        $user = User::create(['username' => 'integritas-transfer-i7', 'password' => 'nilai-uji-aman']);

        foreach (['draft', 'sent', 'received', 'rejected', 'cancelled'] as $status) {
            $id = (int) DB::table('cash_transfers')->insertGetId($this->transferRow(
                (int) $rw->id,
                (int) $source->id,
                (int) $destination->id,
                (int) $user->id,
                ['status' => $status]
            ));

            $this->assertGreaterThan(0, $id, "Status transfer valid {$status} harus diterima.");
        }
    }

    public function test_transfer_status_defaults_to_draft(): void
    {
        $rw = $this->rw('RW-CTR-I8');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I8', 'Kas Sumber Integritas 8');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I8', 'Kas Tujuan Integritas 8');
        $user = User::create(['username' => 'integritas-transfer-i8', 'password' => 'nilai-uji-aman']);

        // Kolom status sengaja dihilangkan → default database 'draft'.
        $data = $this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id);
        unset($data['status']);

        $id = (int) DB::table('cash_transfers')->insertGetId($data);
        $fresh = DB::table('cash_transfers')->where('id', $id)->first();

        $this->assertNotNull($fresh);
        $this->assertSame('draft', $fresh->status, 'status default database harus draft.');
    }

    public function test_sender_and_receiver_set_null_on_user_force_delete(): void
    {
        $rw = $this->rw('RW-CTR-I9');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I9', 'Kas Sumber Integritas 9');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I9', 'Kas Tujuan Integritas 9');
        $creator = User::create(['username' => 'pembuat-transfer-i9', 'password' => 'nilai-uji-aman']);
        $actor = User::create(['username' => 'aktor-transfer-i9', 'password' => 'nilai-uji-aman']);

        $id = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $creator->id, [
            'sent_by' => (int) $actor->id,
            'received_by' => (int) $actor->id,
        ]));

        // User memakai SoftDeletes → forceDelete() memicu ON DELETE SET NULL.
        $actor->forceDelete();

        $row = DB::table('cash_transfers')->where('id', $id)->first();

        $this->assertNotNull($row, 'Baris cash_transfers tidak boleh ikut terhapus.');
        $this->assertNull($row->sent_by, 'ON DELETE SET NULL harus mengosongkan sent_by.');
        $this->assertNull($row->received_by, 'ON DELETE SET NULL harus mengosongkan received_by.');
        $this->assertSame((int) $creator->id, (int) $row->created_by, 'created_by (RESTRICT) harus tetap tertaut.');
    }

    public function test_creator_delete_is_restricted_by_fk_cash_transfers_creator(): void
    {
        $rw = $this->rw('RW-CTR-I10');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I10', 'Kas Sumber Integritas 10');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I10', 'Kas Tujuan Integritas 10');
        $user = User::create(['username' => 'pembuat-transfer-i10', 'password' => 'nilai-uji-aman']);

        $id = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id));

        // fk_cash_transfers_creator ON DELETE RESTRICT → delete user ditolak.
        $this->assertDeleteRejected('users', (int) $user->id, 'fk_cash_transfers_creator');
        $this->assertNotNull(DB::table('cash_transfers')->where('id', $id)->first(), 'Baris cash_transfers harus tetap ada.');
    }

    public function test_proof_file_set_null_on_stored_file_force_delete(): void
    {
        $rw = $this->rw('RW-CTR-I11');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I11', 'Kas Sumber Integritas 11');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I11', 'Kas Tujuan Integritas 11');
        $user = User::create(['username' => 'pembuat-transfer-i11', 'password' => 'nilai-uji-aman']);
        $proof = StoredFile::create([
            'disk' => 'private',
            'storage_path' => 'uji-integritas/ctr-i11-'.uniqid().'.pdf',
            'original_filename' => 'bukti-transfer-uji.pdf',
            'generated_filename' => 'generated-ctr-i11-'.uniqid().'.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 2048,
            'sha256_hash' => str_repeat('a', 32),
            'classification' => 'internal',
            'uploaded_by' => (int) $user->id,
        ]);

        $id = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, [
            'proof_file_id' => (int) $proof->id,
        ]));

        // StoredFile memakai SoftDeletes → forceDelete() memicu ON DELETE SET NULL.
        $proof->forceDelete();

        $row = DB::table('cash_transfers')->where('id', $id)->first();

        $this->assertNotNull($row, 'Baris cash_transfers tidak boleh ikut terhapus.');
        $this->assertNull($row->proof_file_id, 'ON DELETE SET NULL harus mengosongkan proof_file_id.');
    }

    public function test_duplicate_transfer_number_in_same_rw_is_rejected_by_uq_cash_transfers_number(): void
    {
        $rw = $this->rw('RW-CTR-I12');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-SRC-I12', 'Kas Sumber Integritas 12');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-DEST-I12', 'Kas Tujuan Integritas 12');
        $user = User::create(['username' => 'pembuat-transfer-i12', 'password' => 'nilai-uji-aman']);

        DB::table('cash_transfers')->insert($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, [
            'transfer_number' => 'TRF-CTR-I12-SAME',
        ]));

        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, [
                'transfer_number' => 'TRF-CTR-I12-SAME',
            ]),
            'uq_cash_transfers_number'
        );
    }

    public function test_same_transfer_number_in_different_rw_is_accepted(): void
    {
        $rw1 = $this->rw('RW-CTR-I13A');
        $rw2 = $this->rw('RW-CTR-I13B');
        $source1 = $this->cashAccount((int) $rw1->id, 'KAS-CTR-SRC-I13', 'Kas Sumber Integritas 13A');
        $dest1 = $this->cashAccount((int) $rw1->id, 'KAS-CTR-DEST-I13', 'Kas Tujuan Integritas 13A');
        $source2 = $this->cashAccount((int) $rw2->id, 'KAS-CTR-SRC-I13', 'Kas Sumber Integritas 13B');
        $dest2 = $this->cashAccount((int) $rw2->id, 'KAS-CTR-DEST-I13', 'Kas Tujuan Integritas 13B');
        $user = User::create(['username' => 'pembuat-transfer-i13', 'password' => 'nilai-uji-aman']);

        $id1 = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw1->id, (int) $source1->id, (int) $dest1->id, (int) $user->id, [
            'transfer_number' => 'TRF-CTR-SAME-NOMOR',
        ]));
        $id2 = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw2->id, (int) $source2->id, (int) $dest2->id, (int) $user->id, [
            'transfer_number' => 'TRF-CTR-SAME-NOMOR',
        ]));

        $this->assertGreaterThan(0, $id1);
        $this->assertGreaterThan(0, $id2, 'Nomor transfer sama pada RW berbeda harus diterima.');
    }

    public function test_valid_entry_is_accepted(): void
    {
        $rw = $this->rw('RW-CRE-I14');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I14', 'Kas Integritas 14');
        $user = User::create(['username' => 'integritas-entry-i14', 'password' => 'nilai-uji-aman']);

        $id = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account->id, (int) $user->id));

        $this->assertGreaterThan(0, $id, 'Insert cash_entries dengan FK valid harus diterima.');
        $this->assertNotNull(DB::table('cash_entries')->where('id', $id)->first());
    }

    public function test_missing_cash_account_is_rejected_by_fk_cash_entries_account(): void
    {
        $user = User::create(['username' => 'integritas-entry-i15', 'password' => 'nilai-uji-aman']);

        $this->assertInsertRejected('cash_entries', $this->entryRow(999999, (int) $user->id), 'fk_cash_entries_account');
    }

    public function test_missing_category_is_rejected_by_fk_cash_entries_category(): void
    {
        $rw = $this->rw('RW-CRE-I16');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I16', 'Kas Integritas 16');
        $user = User::create(['username' => 'integritas-entry-i16', 'password' => 'nilai-uji-aman']);
        $category = CashCategory::create([
            'rw_id' => (int) $rw->id,
            'cash_account_id' => (int) $account->id,
            'category_type' => 'income',
            'category_code' => 'KTR-I16',
            'name' => 'Kategori Integritas 16',
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $validId = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account->id, (int) $user->id, [
            'category_id' => (int) $category->id,
        ]));
        $this->assertGreaterThan(0, $validId, 'Kategori FK valid harus diterima.');

        $this->assertInsertRejected('cash_entries', $this->entryRow((int) $account->id, (int) $user->id, [
            'category_id' => 999999,
        ]), 'fk_cash_entries_category');
    }

    public function test_missing_transfer_is_rejected_by_fk_cash_entries_transfer(): void
    {
        $rw = $this->rw('RW-CRE-I17');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CRE-I17-SRC', 'Kas Sumber Integritas 17');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CRE-I17-DEST', 'Kas Tujuan Integritas 17');
        $user = User::create(['username' => 'integritas-entry-i17', 'password' => 'nilai-uji-aman']);

        $transferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id));

        $validId = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $source->id, (int) $user->id, [
            'transfer_id' => $transferId,
        ]));
        $this->assertGreaterThan(0, $validId, 'Transfer FK valid harus diterima.');

        $this->assertInsertRejected('cash_entries', $this->entryRow((int) $source->id, (int) $user->id, [
            'transfer_id' => 999999,
        ]), 'fk_cash_entries_transfer');
    }

    public function test_invalid_entry_type_is_rejected_by_chk_cash_entries_type(): void
    {
        $rw = $this->rw('RW-CRE-I18');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I18', 'Kas Integritas 18');
        $user = User::create(['username' => 'integritas-entry-i18', 'password' => 'nilai-uji-aman']);

        $this->assertInsertRejected('cash_entries', $this->entryRow((int) $account->id, (int) $user->id, [
            'entry_type' => 'transfer',
        ]), 'chk_cash_entries_type');
    }

    public function test_all_valid_entry_types_are_accepted(): void
    {
        $rw = $this->rw('RW-CRE-I19');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I19', 'Kas Integritas 19');
        $user = User::create(['username' => 'integritas-entry-i19', 'password' => 'nilai-uji-aman']);

        foreach (['income', 'expense', 'transfer_out', 'transfer_in', 'opening_balance', 'adjustment_in', 'adjustment_out'] as $entryType) {
            $id = (int) DB::table('cash_entries')->insertGetId($this->entryRow(
                (int) $account->id,
                (int) $user->id,
                ['entry_type' => $entryType]
            ));

            $this->assertGreaterThan(0, $id, "Entry type valid {$entryType} harus diterima.");
        }
    }

    public function test_invalid_entry_status_is_rejected_by_chk_cash_entries_status(): void
    {
        $rw = $this->rw('RW-CRE-I20');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I20', 'Kas Integritas 20');
        $user = User::create(['username' => 'integritas-entry-i20', 'password' => 'nilai-uji-aman']);

        $this->assertInsertRejected('cash_entries', $this->entryRow((int) $account->id, (int) $user->id, [
            'status' => 'approved',
        ]), 'chk_cash_entries_status');
    }

    public function test_entry_status_defaults_to_draft(): void
    {
        $rw = $this->rw('RW-CRE-I21');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I21', 'Kas Integritas 21');
        $user = User::create(['username' => 'integritas-entry-i21', 'password' => 'nilai-uji-aman']);

        // Kolom status sengaja dihilangkan → default database 'draft'.
        $data = $this->entryRow((int) $account->id, (int) $user->id);
        unset($data['status']);

        $id = (int) DB::table('cash_entries')->insertGetId($data);
        $fresh = DB::table('cash_entries')->where('id', $id)->first();

        $this->assertNotNull($fresh);
        $this->assertSame('draft', $fresh->status, 'status default database harus draft.');
    }

    public function test_entry_type_is_required_without_database_default(): void
    {
        $rw = $this->rw('RW-CRE-I22');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I22', 'Kas Integritas 22');
        $user = User::create(['username' => 'integritas-entry-i22', 'password' => 'nilai-uji-aman']);

        // Kolom entry_type sengaja dihilangkan → NOT NULL tanpa default
        // database (baseline) → insert ditolak.
        $data = $this->entryRow((int) $account->id, (int) $user->id);
        unset($data['entry_type']);

        $this->assertInsertRejected('cash_entries', $data, 'entry_type');
    }

    public function test_duplicate_entry_number_per_account_is_rejected_by_uq_cash_entries_number(): void
    {
        $rw = $this->rw('RW-CRE-I23');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I23', 'Kas Integritas 23');
        $user = User::create(['username' => 'integritas-entry-i23', 'password' => 'nilai-uji-aman']);

        DB::table('cash_entries')->insert($this->entryRow((int) $account->id, (int) $user->id, [
            'entry_number' => 'ENT-CRE-I23-SAME',
        ]));

        $this->assertInsertRejected(
            'cash_entries',
            $this->entryRow((int) $account->id, (int) $user->id, [
                'entry_number' => 'ENT-CRE-I23-SAME',
            ]),
            'uq_cash_entries_number'
        );
    }

    public function test_same_entry_number_in_different_account_is_accepted(): void
    {
        $rw = $this->rw('RW-CRE-I24');
        $account1 = $this->cashAccount((int) $rw->id, 'KAS-CRE-I24-A', 'Kas Integritas 24A');
        $account2 = $this->cashAccount((int) $rw->id, 'KAS-CRE-I24-B', 'Kas Integritas 24B');
        $user = User::create(['username' => 'integritas-entry-i24', 'password' => 'nilai-uji-aman']);

        $id1 = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account1->id, (int) $user->id, [
            'entry_number' => 'ENT-CRE-SAME-NOMOR',
        ]));
        $id2 = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account2->id, (int) $user->id, [
            'entry_number' => 'ENT-CRE-SAME-NOMOR',
        ]));

        $this->assertGreaterThan(0, $id1);
        $this->assertGreaterThan(0, $id2, 'Nomor entri sama pada cash account berbeda harus diterima.');
    }

    public function test_duplicate_source_pair_is_rejected_by_uq_cash_entries_source(): void
    {
        $rw = $this->rw('RW-CRE-I25');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I25', 'Kas Integritas 25');
        $user = User::create(['username' => 'integritas-entry-i25', 'password' => 'nilai-uji-aman']);

        DB::table('cash_entries')->insert($this->entryRow((int) $account->id, (int) $user->id, [
            'source_type' => 'due',
            'source_id' => 1,
        ]));

        $this->assertInsertRejected(
            'cash_entries',
            $this->entryRow((int) $account->id, (int) $user->id, [
                'source_type' => 'due',
                'source_id' => 1,
            ]),
            'uq_cash_entries_source'
        );
    }

    public function test_null_source_pair_is_allowed_multiple_times(): void
    {
        $rw = $this->rw('RW-CRE-I26');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I26', 'Kas Integritas 26');
        $user = User::create(['username' => 'integritas-entry-i26', 'password' => 'nilai-uji-aman']);

        // Semantik MySQL pada unique index kolom nullable: NULL dianggap
        // berbeda sehingga pasangan (NULL, NULL) boleh berulang.
        $id1 = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account->id, (int) $user->id, [
            'source_type' => null,
            'source_id' => null,
        ]));
        $id2 = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account->id, (int) $user->id, [
            'source_type' => null,
            'source_id' => null,
        ]));

        $this->assertGreaterThan(0, $id1);
        $this->assertGreaterThan(0, $id2, 'Pasangan source NULL boleh berulang (semantik unique nullable MySQL).');

        // source_type terisi dengan source_id NULL juga boleh berulang.
        $id3 = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account->id, (int) $user->id, [
            'source_type' => 'manual',
            'source_id' => null,
        ]));
        $id4 = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account->id, (int) $user->id, [
            'source_type' => 'manual',
            'source_id' => null,
        ]));

        $this->assertGreaterThan(0, $id3);
        $this->assertGreaterThan(0, $id4, 'Pasangan (type, NULL) boleh berulang karena source_id NULL dianggap berbeda.');
    }

    public function test_circular_fk_source_entry_accepts_valid_and_rejects_invalid(): void
    {
        $rw = $this->rw('RW-CRE-I27');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CRE-I27-SRC', 'Kas Sumber Integritas 27');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CRE-I27-DEST', 'Kas Tujuan Integritas 27');
        $user = User::create(['username' => 'integritas-entry-i27', 'password' => 'nilai-uji-aman']);

        $transferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id));
        $entryId = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $source->id, (int) $user->id));

        // Menautkan transfer ke entri valid (FK sirkular).
        DB::table('cash_transfers')->where('id', $transferId)->update(['source_entry_id' => $entryId]);
        $this->assertSame($entryId, (int) DB::table('cash_transfers')->where('id', $transferId)->value('source_entry_id'));

        // Entri tidak valid → ditolak FK sirkular.
        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, ['source_entry_id' => 999999]),
            'fk_cash_transfers_source_entry'
        );

        // Unique baseline: dua transfer tidak boleh memakai source_entry_id sama.
        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, ['source_entry_id' => $entryId]),
            'uq_cash_transfers_source_entry'
        );
    }

    public function test_circular_fk_destination_entry_accepts_valid_and_rejects_invalid(): void
    {
        $rw = $this->rw('RW-CRE-I28');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CRE-I28-SRC', 'Kas Sumber Integritas 28');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CRE-I28-DEST', 'Kas Tujuan Integritas 28');
        $user = User::create(['username' => 'integritas-entry-i28', 'password' => 'nilai-uji-aman']);

        $transferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id));
        $entryId = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $destination->id, (int) $user->id));

        DB::table('cash_transfers')->where('id', $transferId)->update(['destination_entry_id' => $entryId]);
        $this->assertSame($entryId, (int) DB::table('cash_transfers')->where('id', $transferId)->value('destination_entry_id'));

        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, ['destination_entry_id' => 999999]),
            'fk_cash_transfers_destination_entry'
        );

        $this->assertInsertRejected(
            'cash_transfers',
            $this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, ['destination_entry_id' => $entryId]),
            'uq_cash_transfers_destination_entry'
        );
    }

    public function test_delete_referenced_entry_is_restricted_by_circular_fk(): void
    {
        $rw = $this->rw('RW-CRE-I29');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CRE-I29-SRC', 'Kas Sumber Integritas 29');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CRE-I29-DEST', 'Kas Tujuan Integritas 29');
        $user = User::create(['username' => 'integritas-entry-i29', 'password' => 'nilai-uji-aman']);

        $transferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id));
        $sourceEntryId = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $source->id, (int) $user->id));
        $destinationEntryId = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $destination->id, (int) $user->id));

        DB::table('cash_transfers')->where('id', $transferId)->update([
            'source_entry_id' => $sourceEntryId,
            'destination_entry_id' => $destinationEntryId,
        ]);

        // FK sirkular ON DELETE RESTRICT → entri yang direferensikan tidak
        // boleh dihapus.
        $this->assertDeleteRejected('cash_entries', $sourceEntryId, 'fk_cash_transfers_source_entry');
        $this->assertDeleteRejected('cash_entries', $destinationEntryId, 'fk_cash_transfers_destination_entry');
    }

    public function test_self_reference_reversal_accepts_valid_and_rejects_invalid(): void
    {
        $rw = $this->rw('RW-CRE-I30');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I30', 'Kas Integritas 30');
        $user = User::create(['username' => 'integritas-entry-i30', 'password' => 'nilai-uji-aman']);

        $originalId = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account->id, (int) $user->id));
        $reversalId = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account->id, (int) $user->id, [
            'reversal_of_id' => $originalId,
            'entry_type' => 'adjustment_out',
        ]));

        $this->assertGreaterThan(0, $reversalId, 'Self-FK reversal valid harus diterima.');
        $this->assertSame($originalId, (int) DB::table('cash_entries')->where('id', $reversalId)->value('reversal_of_id'));

        $this->assertInsertRejected('cash_entries', $this->entryRow((int) $account->id, (int) $user->id, [
            'reversal_of_id' => 999999,
        ]), 'fk_cash_entries_reversal');
    }

    public function test_delete_original_entry_with_reversal_is_restricted(): void
    {
        $rw = $this->rw('RW-CRE-I31');
        $account = $this->cashAccount((int) $rw->id, 'KAS-CRE-I31', 'Kas Integritas 31');
        $user = User::create(['username' => 'integritas-entry-i31', 'password' => 'nilai-uji-aman']);

        $originalId = (int) DB::table('cash_entries')->insertGetId($this->entryRow((int) $account->id, (int) $user->id));
        DB::table('cash_entries')->insert($this->entryRow((int) $account->id, (int) $user->id, [
            'reversal_of_id' => $originalId,
            'entry_type' => 'adjustment_out',
        ]));

        // Self-FK RESTRICT: entri asal yang punya pembalikan tidak boleh dihapus.
        $this->assertDeleteRejected('cash_entries', $originalId, 'fk_cash_entries_reversal');
        $this->assertNotNull(DB::table('cash_entries')->where('id', $originalId)->first(), 'Entri asal harus tetap ada.');
    }

    public function test_transfer_logs_fk_valid_and_invalid(): void
    {
        $rw = $this->rw('RW-CTL-I32');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTL-I32-SRC', 'Kas Sumber Log Integritas 32');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTL-I32-DEST', 'Kas Tujuan Log Integritas 32');
        $creator = User::create(['username' => 'pembuat-log-i32', 'password' => 'nilai-uji-aman']);
        $actor = User::create(['username' => 'aktor-log-i32', 'password' => 'nilai-uji-aman']);

        $transferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $creator->id));

        $validId = (int) DB::table('cash_transfer_logs')->insertGetId($this->logRow($transferId, [
            'actor_user_id' => (int) $actor->id,
        ]));
        $this->assertGreaterThan(0, $validId, 'Log dengan FK valid harus diterima.');

        $this->assertInsertRejected('cash_transfer_logs', $this->logRow(999999), 'fk_cash_transfer_logs_transfer');
        $this->assertInsertRejected('cash_transfer_logs', $this->logRow($transferId, ['actor_user_id' => 999999]), 'fk_cash_transfer_logs_actor');
    }

    public function test_transfer_logs_transfer_delete_is_restricted(): void
    {
        $rw = $this->rw('RW-CTL-I33');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTL-I33-SRC', 'Kas Sumber Log Integritas 33');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTL-I33-DEST', 'Kas Tujuan Log Integritas 33');
        $creator = User::create(['username' => 'pembuat-log-i33', 'password' => 'nilai-uji-aman']);

        $transferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $creator->id));
        DB::table('cash_transfer_logs')->insert($this->logRow($transferId));

        // fk_cash_transfer_logs_transfer ON DELETE RESTRICT → transfer yang
        // sudah memiliki log tidak boleh dihapus.
        $this->assertDeleteRejected('cash_transfers', $transferId, 'fk_cash_transfer_logs_transfer');
        $this->assertNotNull(DB::table('cash_transfers')->where('id', $transferId)->first(), 'Baris cash_transfers harus tetap ada.');
    }

    public function test_transfer_logs_actor_set_null_on_user_force_delete(): void
    {
        $rw = $this->rw('RW-CTL-I34');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTL-I34-SRC', 'Kas Sumber Log Integritas 34');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTL-I34-DEST', 'Kas Tujuan Log Integritas 34');
        $creator = User::create(['username' => 'pembuat-log-i34', 'password' => 'nilai-uji-aman']);
        $actor = User::create(['username' => 'aktor-log-i34', 'password' => 'nilai-uji-aman']);

        $transferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $creator->id));
        $logId = (int) DB::table('cash_transfer_logs')->insertGetId($this->logRow($transferId, [
            'actor_user_id' => (int) $actor->id,
        ]));

        // User memakai SoftDeletes → forceDelete() memicu ON DELETE SET NULL.
        $actor->forceDelete();

        $row = DB::table('cash_transfer_logs')->where('id', $logId)->first();

        $this->assertNotNull($row, 'Baris cash_transfer_logs tidak boleh ikut terhapus.');
        $this->assertNull($row->actor_user_id, 'ON DELETE SET NULL harus mengosongkan actor_user_id.');
    }

    public function test_transfer_logs_created_at_defaults_to_current_timestamp(): void
    {
        $rw = $this->rw('RW-CTL-I35');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTL-I35-SRC', 'Kas Sumber Log Integritas 35');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTL-I35-DEST', 'Kas Tujuan Log Integritas 35');
        $creator = User::create(['username' => 'pembuat-log-i35', 'password' => 'nilai-uji-aman']);

        $transferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $creator->id));

        // Kolom created_at sengaja tidak dikirim → default database
        // CURRENT_TIMESTAMP (kebijakan timestamp tabel log §4).
        $id = (int) DB::table('cash_transfer_logs')->insertGetId($this->logRow($transferId));
        $row = DB::table('cash_transfer_logs')->where('id', $id)->first();

        $this->assertNotNull($row);
        $this->assertNotNull($row->created_at, 'cash_transfer_logs.created_at harus terisi default database CURRENT_TIMESTAMP.');
    }

    public function test_transfer_logs_to_status_is_required(): void
    {
        $rw = $this->rw('RW-CTL-I36');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTL-I36-SRC', 'Kas Sumber Log Integritas 36');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTL-I36-DEST', 'Kas Tujuan Log Integritas 36');
        $creator = User::create(['username' => 'pembuat-log-i36', 'password' => 'nilai-uji-aman']);

        $transferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $creator->id));

        // Kolom to_status sengaja dihilangkan → NOT NULL tanpa default
        // database (baseline) → insert ditolak.
        $data = $this->logRow($transferId);
        unset($data['to_status']);

        $this->assertInsertRejected('cash_transfer_logs', $data, 'to_status');
    }

    public function test_eloquent_manages_timestamps_per_policy(): void
    {
        $rw = $this->rw('RW-CTR-TS1');
        $source = $this->cashAccount((int) $rw->id, 'KAS-CTR-TS1-SRC', 'Kas Sumber Timestamp 1');
        $destination = $this->cashAccount((int) $rw->id, 'KAS-CTR-TS1-DEST', 'Kas Tujuan Timestamp 1');
        $user = User::create(['username' => 'pembuat-ts1', 'password' => 'nilai-uji-aman']);

        // Insert via Eloquent → created_at/updated_at dikelola Eloquent
        // (kebijakan §4 tanpa default database).
        $transfer = CashTransfer::create($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, [
            'transfer_number' => 'TRF-CTR-TS1',
        ]));

        $this->assertNotNull($transfer->created_at, 'created_at harus diisi Eloquent (cash_transfers).');
        $this->assertNotNull($transfer->updated_at, 'updated_at harus diisi Eloquent (cash_transfers).');

        $entry = CashEntry::create($this->entryRow((int) $source->id, (int) $user->id, [
            'entry_number' => 'ENT-CTR-TS1',
        ]));

        $this->assertNotNull($entry->created_at, 'created_at harus diisi Eloquent (cash_entries).');
        $this->assertNotNull($entry->updated_at, 'updated_at harus diisi Eloquent (cash_entries).');

        // Insert mentah tanpa kolom timestamp → NULL (kebijakan §4: tanpa
        // default database).
        $rawTransferId = (int) DB::table('cash_transfers')->insertGetId($this->transferRow((int) $rw->id, (int) $source->id, (int) $destination->id, (int) $user->id, [
            'transfer_number' => 'TRF-CTR-TS1-RAW',
        ]));
        $rawTransfer = DB::table('cash_transfers')->where('id', $rawTransferId)->first();

        $this->assertNull($rawTransfer->created_at, 'cash_transfers.created_at tidak punya default database (kebijakan §4).');
        $this->assertNull($rawTransfer->updated_at, 'cash_transfers.updated_at tidak punya default database (kebijakan §4).');

        // CashTransferLog: Eloquent mengisi created_at; UPDATED_AT = null.
        $log = CashTransferLog::create([
            'cash_transfer_id' => $transfer->id,
            'actor_user_id' => null,
            'from_status' => 'draft',
            'to_status' => 'sent',
            'note' => null,
        ]);

        $this->assertNotNull($log->created_at, 'created_at harus diisi Eloquent (CashTransferLog).');
        $this->assertArrayNotHasKey('updated_at', $log->getAttributes(), 'Atribut updated_at tidak boleh ada pada CashTransferLog.');
    }

    public function test_cash_transfer_logs_table_has_no_updated_at_column(): void
    {
        $columns = array_map(
            static fn (object $row): string => (string) (array_change_key_case((array) $row, CASE_LOWER)['column_name'] ?? ''),
            DB::select(
                'SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ordinal_position',
                ['cash_transfer_logs']
            )
        );

        $this->assertNotEmpty($columns, 'Kolom tabel cash_transfer_logs tidak ditemukan.');
        $this->assertNotContains('updated_at', $columns, 'cash_transfer_logs tidak boleh memiliki kolom updated_at (baseline).');
        $this->assertContains('created_at', $columns, 'cash_transfer_logs harus memiliki kolom created_at (baseline).');
    }

    /**
     * Fixture RW untuk uji integritas.
     */
    private function rw(string $code): Rw
    {
        return Rw::create(['code' => $code, 'name' => 'RW Uji Integritas '.$code]);
    }

    /**
     * Fixture CashAccount scope RW.
     */
    private function cashAccount(int $rwId, string $code, string $name): CashAccount
    {
        return CashAccount::create([
            'rw_id' => $rwId,
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => $code,
            'account_name' => $name,
            'account_kind' => 'cash',
            'is_active' => true,
            'created_by' => null,
        ]);
    }

    /**
     * Baris lengkap cash_transfers (kolom timestamp tidak ikut — kebijakan
     * §4: tanpa default database).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function transferRow(int $rwId, int $sourceCashAccountId, int $destinationCashAccountId, int $createdBy, array $overrides = []): array
    {
        return array_merge([
            'rw_id' => $rwId,
            'transfer_number' => 'TRF-'.uniqid(),
            'source_cash_account_id' => $sourceCashAccountId,
            'destination_cash_account_id' => $destinationCashAccountId,
            'amount' => 500000,
            'status' => 'draft',
            'transfer_date' => '2027-01-15',
            'sent_at' => null,
            'received_at' => null,
            'created_by' => $createdBy,
            'sent_by' => null,
            'received_by' => null,
            'source_entry_id' => null,
            'destination_entry_id' => null,
            'proof_file_id' => null,
            'notes' => null,
        ], $overrides);
    }

    /**
     * Baris lengkap cash_entries (kolom timestamp tidak ikut — kebijakan §4).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function entryRow(int $cashAccountId, int $createdBy, array $overrides = []): array
    {
        return array_merge([
            'cash_account_id' => $cashAccountId,
            'category_id' => null,
            'transfer_id' => null,
            'entry_number' => 'ENT-'.uniqid(),
            'entry_date' => '2027-01-15',
            'entry_type' => 'income',
            'amount' => 250000,
            'description' => null,
            'source_type' => null,
            'source_id' => null,
            'status' => 'draft',
            'created_by' => $createdBy,
            'approved_by' => null,
            'approved_at' => null,
            'posted_at' => null,
            'reversal_of_id' => null,
            'attachment_file_id' => null,
        ], $overrides);
    }

    /**
     * Baris lengkap cash_transfer_logs (created_at tidak ikut — default
     * database CURRENT_TIMESTAMP).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function logRow(int $cashTransferId, array $overrides = []): array
    {
        return array_merge([
            'cash_transfer_id' => $cashTransferId,
            'actor_user_id' => null,
            'from_status' => null,
            'to_status' => 'draft',
            'note' => null,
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
