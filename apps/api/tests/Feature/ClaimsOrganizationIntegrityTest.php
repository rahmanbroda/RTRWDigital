<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 1A.2.2 — uji integritas DATA tabel `kk_claims`, `organization_positions`,
 * dan `officer_terms`: perilaku FK (RESTRICT / SET NULL), unique lock, CHECK
 * constraint, serta FK file `officer_terms.photo_file_id` yang dipasang Phase 1A.3b.
 *
 * Berjalan di MySQL `rt_rw_digital_test`; preflight safety guard (TestCase)
 * berjalan SEBELUM RefreshDatabase sehingga tidak mungkin menyentuh database dev.
 */
class ClaimsOrganizationIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_kk_claim_foreign_keys_reject_missing_targets(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);
        $houseId = $this->insertHouse($rtId);
        $userId = $this->insertUser('pemohon-fk');

        $base = ['user_id' => $userId, 'requested_rt_id' => $rtId, 'claimant_name' => 'Pemohon'];

        // Setiap FK harus menolak id yang tidak ada.
        $this->assertInsertRejected('kk_claims', array_merge($base, ['user_id' => 999999]));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['requested_rt_id' => 999999]));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['requested_household_id' => 999999]));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['requested_house_id' => 999999]));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['active_household_id' => 999999]));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['approved_household_id' => 999999]));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['reviewed_by' => 999999]));

        // Kolom nullable (household/house/approved/reviewer/active) boleh NULL.
        $this->assertGreaterThan(0, $this->insertClaim($base));
        $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, [
            'requested_household_id' => $householdId,
            'requested_house_id' => $houseId,
            'active_household_id' => $householdId,
            'approved_household_id' => $householdId,
            'reviewed_by' => $this->insertUser('peninjau-fk'),
        ])));
    }

    public function test_kk_claim_unique_active_household_lock_rejects_duplicate_active_claim(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);
        $userId = $this->insertUser('pemohon-lock');

        $base = ['user_id' => $userId, 'requested_rt_id' => $rtId, 'claimant_name' => 'Pemohon'];

        $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, ['active_household_id' => $householdId])));

        // Klaim aktif kedua untuk household yang sama ditolak unique index.
        $this->assertInsertRejected('kk_claims', array_merge($base, [
            'requested_household_id' => $householdId,
            'active_household_id' => $householdId,
        ]));

        // Perilaku MySQL yang disengaja (bukan deviasi): kolom nullable sehingga
        // klaim yang sudah selesai (lock dikosongkan) boleh berulang bernilai NULL.
        $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, ['status' => 'rejected'])));
        $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, ['status' => 'withdrawn'])));

        $this->assertSame(2, DB::table('kk_claims')->whereNull('active_household_id')->count());
    }

    public function test_kk_claim_unique_active_hmac_lock_rejects_duplicate_active_identity_claim(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $userId = $this->insertUser('pemohon-hmac');

        $base = [
            'user_id' => $userId,
            'requested_rt_id' => $rtId,
            'claimant_name' => 'Pemohon',
            'claim_type' => 'new_household',
        ];

        $hmac = str_repeat('h', 32);

        $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, ['active_claim_hmac' => $hmac])));

        // HMAC identitas yang sama pada klaim aktif lain ditolak.
        $this->assertInsertRejected('kk_claims', array_merge($base, ['active_claim_hmac' => $hmac]));

        // HMAC berbeda diterima.
        $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, ['active_claim_hmac' => str_repeat('i', 32)])));

        // NULL berulang tetap boleh (semantik UNIQUE MySQL) — sama seperti lock household.
        $this->assertGreaterThan(0, $this->insertClaim($base));
        $this->assertGreaterThan(0, $this->insertClaim($base));
        $this->assertSame(2, DB::table('kk_claims')->whereNull('active_claim_hmac')->count());
    }

    public function test_kk_claim_check_constraints_reject_invalid_type_and_status(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $userId = $this->insertUser('pemohon-check');

        $base = ['user_id' => $userId, 'requested_rt_id' => $rtId, 'claimant_name' => 'Pemohon'];

        // chk_kk_claim_type
        $this->assertInsertRejected('kk_claims', array_merge($base, ['claim_type' => 'pindah_domisili']));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['claim_type' => '']));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['claim_type' => 'household_baru']));

        // chk_kk_claim_status
        $this->assertInsertRejected('kk_claims', array_merge($base, ['status' => 'diproses']));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['status' => '']));
        $this->assertInsertRejected('kk_claims', array_merge($base, ['status' => 'cancelled']));

        // CATATAN PERILAKU BASELINE: kolasi utf8mb4_unicode_ci bersifat
        // case-insensitive, sehingga CHECK memperlakukan 'EXISTING' = 'existing'.
        // Ini perilaku kolasi v1.5 (bukan deviasi migration) dan diuji eksplisit.
        $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, ['claim_type' => 'EXISTING'])));
        $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, ['status' => 'APPROVED'])));

        // Nilai sah diterima (seluruh nilai CHECK).
        foreach (['existing', 'new_household'] as $type) {
            $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, ['claim_type' => $type])));
        }

        foreach (['pending', 'needs_revision', 'approved', 'rejected', 'withdrawn'] as $status) {
            $this->assertGreaterThan(0, $this->insertClaim(array_merge($base, ['status' => $status])));
        }

        // Default DDL dipakai bila kolom tidak diisi.
        $id = $this->insertClaim($base);
        $row = DB::table('kk_claims')->where('id', $id)->first();
        $this->assertSame('existing', (string) $row->claim_type);
        $this->assertSame('pending', (string) $row->status);
    }

    public function test_kk_claim_delete_rules_restrict_and_set_null(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $householdId = $this->insertHousehold($rwId, $rtId);
        $houseId = $this->insertHouse($rtId);
        $claimantId = $this->insertUser('pemohon-hapus');
        $reviewerId = $this->insertUser('peninjau-hapus');

        $claimId = $this->insertClaim([
            'user_id' => $claimantId,
            'requested_rt_id' => $rtId,
            'claimant_name' => 'Pemohon',
            'requested_household_id' => $householdId,
            'requested_house_id' => $houseId,
            'reviewed_by' => $reviewerId,
        ]);

        // RESTRICT: pengaju & RT & household yang dirujuk tidak boleh dihapus.
        $this->assertDeleteRejected('users', $claimantId);
        $this->assertDeleteRejected('rts', $rtId);
        $this->assertDeleteRejected('households', $householdId);

        // SET NULL: reviewer & rumah opsional dikosongkan saat dihapus.
        DB::table('users')->where('id', $reviewerId)->delete();
        $this->assertNull(DB::table('kk_claims')->where('id', $claimId)->value('reviewed_by'));

        DB::table('houses')->where('id', $houseId)->delete();
        $this->assertNull(DB::table('kk_claims')->where('id', $claimId)->value('requested_house_id'));
    }

    public function test_organization_positions_scope_check_and_foreign_keys(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);

        // chk_positions_scope — scope rw wajib rt_id NULL.
        $this->assertInsertRejected('organization_positions', [
            'rw_id' => $rwId,
            'rt_id' => $rtId,
            'position_name' => 'Salah Scope',
            'scope_type' => 'rw',
        ]);

        // chk_positions_scope — scope rt wajib rt_id NOT NULL.
        $this->assertInsertRejected('organization_positions', [
            'rw_id' => $rwId,
            'rt_id' => null,
            'position_name' => 'Salah Scope',
            'scope_type' => 'rt',
        ]);

        // chk_positions_scope — scope di luar 'rw'/'rt' selalu ditolak.
        foreach (['global', 'RW', ''] as $invalidScope) {
            $this->assertInsertRejected('organization_positions', [
                'rw_id' => $rwId,
                'rt_id' => $rtId,
                'position_name' => 'Scope Invalid',
                'scope_type' => $invalidScope,
            ]);
        }

        // Kombinasi sah diterima.
        $rwPositionId = (int) DB::table('organization_positions')->insertGetId([
            'rw_id' => $rwId,
            'position_name' => 'Ketua RW',
            'scope_type' => 'rw',
        ]);
        $rtPositionId = (int) DB::table('organization_positions')->insertGetId([
            'rw_id' => $rwId,
            'rt_id' => $rtId,
            'position_name' => 'Ketua RT',
            'scope_type' => 'rt',
        ]);
        $this->assertGreaterThan(0, $rwPositionId);
        $this->assertGreaterThan(0, $rtPositionId);

        // Default DDL: sort_order 0, is_public 1.
        $row = DB::table('organization_positions')->where('id', $rwPositionId)->first();
        $this->assertSame(0, (int) $row->sort_order);
        $this->assertSame(1, (int) $row->is_public);

        // FK fk_positions_rw / fk_positions_rt menolak referensi tidak valid.
        $this->assertInsertRejected('organization_positions', [
            'rw_id' => 999999,
            'position_name' => 'RW Hilang',
            'scope_type' => 'rw',
        ]);
        $this->assertInsertRejected('organization_positions', [
            'rw_id' => $rwId,
            'rt_id' => 999999,
            'position_name' => 'RT Hilang',
            'scope_type' => 'rt',
        ]);

        // Tanpa baris officer_terms yang merujuk, posisi boleh dihapus (RESTRICT
        // hanya berlaku bila ada anak). Kebalikannya diuji pada test officer_terms.
        DB::table('organization_positions')->where('id', $rwPositionId)->delete();
        $this->assertSame(0, DB::table('organization_positions')->where('id', $rwPositionId)->count());
    }

    public function test_officer_terms_dates_check_and_foreign_keys(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $positionId = $this->insertPosition($rwId, $rtId);
        $userId = $this->insertUser('pengurus-jabatan');

        // chk_officer_terms_dates — term_end lebih awal dari term_start ditolak.
        $this->assertInsertRejected('officer_terms', [
            'position_id' => $positionId,
            'display_name' => 'Tanggal Salah',
            'term_start' => '2026-05-01',
            'term_end' => '2026-04-30',
        ]);

        // term_end sama dengan term_start (>=) dan term_end NULL tetap diterima.
        $this->assertGreaterThan(0, (int) DB::table('officer_terms')->insertGetId([
            'position_id' => $positionId,
            'display_name' => 'Satu Hari',
            'term_start' => '2026-05-01',
            'term_end' => '2026-05-01',
        ]));
        $this->assertGreaterThan(0, (int) DB::table('officer_terms')->insertGetId([
            'position_id' => $positionId,
            'display_name' => 'Masih Menjabat',
            'term_start' => '2026-01-01',
            'term_end' => null,
        ]));

        // FK fk_officer_terms_position & fk_officer_terms_user.
        $this->assertInsertRejected('officer_terms', [
            'position_id' => 999999,
            'display_name' => 'Posisi Hilang',
            'term_start' => '2026-01-01',
        ]);
        $this->assertInsertRejected('officer_terms', [
            'position_id' => $positionId,
            'user_id' => 999999,
            'display_name' => 'User Hilang',
            'term_start' => '2026-01-01',
        ]);

        $termId = (int) DB::table('officer_terms')->insertGetId([
            'position_id' => $positionId,
            'user_id' => $userId,
            'display_name' => 'Budi Santoso',
            'term_start' => '2026-01-01',
            'term_end' => '2028-12-31',
        ]);

        // ON DELETE RESTRICT pada posisi; ON DELETE SET NULL pada user.
        $this->assertDeleteRejected('organization_positions', $positionId);
        DB::table('users')->where('id', $userId)->delete();
        $this->assertNull(DB::table('officer_terms')->where('id', $termId)->value('user_id'));
    }

    public function test_officer_terms_photo_file_id_requires_valid_stored_file(): void
    {
        $rwId = $this->insertRw();
        $rtId = $this->insertRt($rwId);
        $positionId = $this->insertPosition($rwId, $rtId);

        // photo_file_id nullable: pengurus tanpa foto tetap diterima.
        $this->assertGreaterThan(0, (int) DB::table('officer_terms')->insertGetId([
            'position_id' => $positionId,
            'display_name' => 'Tanpa Foto',
            'term_start' => '2026-01-01',
            'photo_file_id' => null,
        ]));

        // Id tanpa baris stored_files ditolak FK fk_officer_terms_photo (Phase 1A.3b).
        $this->assertInsertRejected('officer_terms', [
            'position_id' => $positionId,
            'display_name' => 'Foto Yatim',
            'term_start' => '2026-01-01',
            'photo_file_id' => 987654,
        ]);

        // Id stored_files nyata diterima.
        $fileId = $this->insertStoredFile('private/foto-pengurus.png', 'image/png');

        $id = (int) DB::table('officer_terms')->insertGetId([
            'position_id' => $positionId,
            'display_name' => 'Dengan Foto',
            'term_start' => '2026-01-01',
            'photo_file_id' => $fileId,
        ]);

        $this->assertSame($fileId, (int) DB::table('officer_terms')->where('id', $id)->value('photo_file_id'));

        // ON DELETE SET NULL: hard-delete stored_files mengosongkan photo_file_id.
        DB::table('stored_files')->where('id', $fileId)->delete();

        $this->assertNull(DB::table('officer_terms')->where('id', $id)->value('photo_file_id'));

        // Tabel stored_files memang tersedia (Phase 1A.3a).
        $this->assertTrue(Schema::hasTable('stored_files'));
    }

    private function insertRw(string $code = 'RW-01'): int
    {
        return (int) DB::table('rws')->insertGetId(['code' => $code, 'name' => 'RW '.$code]);
    }

    private function insertRt(int $rwId, string $number = '001'): int
    {
        return (int) DB::table('rts')->insertGetId(['rw_id' => $rwId, 'rt_number' => $number]);
    }

    private function insertUser(string $username): int
    {
        return (int) DB::table('users')->insertGetId([
            'username' => $username,
            'password' => 'hash-fixture',
        ]);
    }

    private function insertHouse(int $rtId, string $code = 'A-01'): int
    {
        return (int) DB::table('houses')->insertGetId(['rt_id' => $rtId, 'house_code' => $code]);
    }

    private function insertHousehold(int $rwId, int $rtId): int
    {
        return (int) DB::table('households')->insertGetId(['rw_id' => $rwId, 'rt_id' => $rtId]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertClaim(array $overrides = []): int
    {
        return (int) DB::table('kk_claims')->insertGetId($overrides);
    }

    private function insertPosition(int $rwId, int $rtId, string $scope = 'rt'): int
    {
        return (int) DB::table('organization_positions')->insertGetId([
            'rw_id' => $rwId,
            'rt_id' => $scope === 'rt' ? $rtId : null,
            'position_name' => 'Jabatan Uji',
            'scope_type' => $scope,
        ]);
    }

    private function insertStoredFile(string $storagePath, string $mimeType = 'application/octet-stream'): int
    {
        return (int) DB::table('stored_files')->insertGetId([
            'disk' => 'private',
            'storage_path' => $storagePath,
            'original_filename' => basename($storagePath),
            'generated_filename' => basename($storagePath),
            'mime_type' => $mimeType,
            'size_bytes' => 2048,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertInsertRejected(string $table, array $data): void
    {
        $rejected = false;

        try {
            DB::table($table)->insert($data);
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, "Insert ke tabel {$table} seharusnya ditolak database.");
    }

    private function assertDeleteRejected(string $table, int $id): void
    {
        $rejected = false;

        try {
            DB::table($table)->where('id', $id)->delete();
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected, "Delete dari tabel {$table} seharusnya ditolak database.");
    }
}
