<?php

namespace Tests\Feature;

use App\Models\House;
use App\Models\Household;
use App\Models\KkClaim;
use App\Models\OfficerTerm;
use App\Models\OrganizationPosition;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1A.2.2/1A.3b — pengujian model KkClaim/OrganizationPosition/OfficerTerm:
 * pemetaan tabel, fillable, casts, hidden, dan relasi belongsTo/hasMany
 * (termasuk relasi balik pada model fase sebelumnya; OfficerTerm::photoFile
 * ke StoredFile dipasang Phase 1A.3b).
 */
class ClaimsOrganizationModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_models_map_to_expected_tables(): void
    {
        $this->assertSame('kk_claims', (new KkClaim)->getTable());
        $this->assertSame('organization_positions', (new OrganizationPosition)->getTable());
        $this->assertSame('officer_terms', (new OfficerTerm)->getTable());
    }

    public function test_models_define_explicit_fillable_attributes(): void
    {
        $this->assertSame([
            'user_id',
            'claim_type',
            'requested_household_id',
            'requested_house_id',
            'active_household_id',
            'active_claim_hmac',
            'requested_rt_id',
            'requested_kk_ciphertext',
            'requested_kk_hmac',
            'claimant_name',
            'proposed_address',
            'claimant_nik_ciphertext',
            'claimant_nik_hmac',
            'status',
            'review_notes',
            'reviewed_by',
            'reviewed_at',
            'approved_household_id',
        ], (new KkClaim)->getFillable());

        $this->assertSame([
            'rw_id',
            'rt_id',
            'position_name',
            'scope_type',
            'sort_order',
            'is_public',
        ], (new OrganizationPosition)->getFillable());

        $this->assertSame([
            'position_id',
            'user_id',
            'display_name',
            'term_start',
            'term_end',
            'public_phone',
            'photo_file_id',
            'notes',
        ], (new OfficerTerm)->getFillable());
    }

    public function test_models_cast_expected_attributes(): void
    {
        $claimCasts = (new KkClaim)->getCasts();
        $this->assertSame('datetime', $claimCasts['reviewed_at']);

        // HMAC/ciphertext TIDAK di-cast agar byte BINARY(32) tidak dikonversi.
        foreach (['active_claim_hmac', 'requested_kk_hmac', 'claimant_nik_hmac', 'requested_kk_ciphertext', 'claimant_nik_ciphertext'] as $column) {
            $this->assertArrayNotHasKey($column, $claimCasts, "{$column} tidak boleh memiliki cast.");
        }

        $positionCasts = (new OrganizationPosition)->getCasts();
        $this->assertSame('integer', $positionCasts['sort_order']);
        $this->assertSame('boolean', $positionCasts['is_public']);

        $termCasts = (new OfficerTerm)->getCasts();
        $this->assertSame('date', $termCasts['term_start']);
        $this->assertSame('date', $termCasts['term_end']);
    }

    public function test_kk_claim_hides_identity_and_lock_columns_from_serialization(): void
    {
        $claim = KkClaim::create([
            'user_id' => User::create(['username' => 'pemohon', 'password' => 'rahasia-uji'])->id,
            'requested_rt_id' => $this->rt()->id,
            'claimant_name' => 'Pemohon Klaim',
            'requested_kk_ciphertext' => 'cipher-kk',
            'requested_kk_hmac' => str_repeat('k', 32),
            'claimant_nik_ciphertext' => 'cipher-nik',
            'claimant_nik_hmac' => str_repeat('n', 32),
            'active_claim_hmac' => str_repeat('a', 32),
        ]);

        $array = $claim->fresh()->toArray();

        foreach (['requested_kk_ciphertext', 'requested_kk_hmac', 'claimant_nik_ciphertext', 'claimant_nik_hmac', 'active_claim_hmac'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $array, "{$hidden} harus disembunyikan dari serialisasi.");
        }

        $this->assertSame('Pemohon Klaim', $array['claimant_name']);
        $this->assertSame('existing', $array['claim_type']);
        $this->assertSame('pending', $array['status']);
    }

    public function test_kk_claim_relationships_resolve_all_foreign_keys(): void
    {
        $rw = Rw::create(['code' => 'RW-01', 'name' => 'RW 01']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '001']);
        $house = House::create(['rt_id' => $rt->id, 'house_code' => 'A-01']);
        $requestedHousehold = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id]);
        $activeHousehold = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id, 'notes' => 'aktif']);
        $approvedHousehold = Household::create(['rw_id' => $rw->id, 'rt_id' => $rt->id, 'notes' => 'disetujui']);
        $claimant = User::create(['username' => 'pemohon', 'password' => 'rahasia-uji']);
        $reviewer = User::create(['username' => 'peninjau', 'password' => 'rahasia-uji']);

        $claim = KkClaim::create([
            'user_id' => $claimant->id,
            'claim_type' => 'new_household',
            'requested_household_id' => $requestedHousehold->id,
            'requested_house_id' => $house->id,
            'active_household_id' => $activeHousehold->id,
            'requested_rt_id' => $rt->id,
            'claimant_name' => 'Pemohon Klaim',
            'status' => 'approved',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => '2026-12-27 10:30:00',
            'approved_household_id' => $approvedHousehold->id,
        ]);

        $fresh = $claim->fresh();

        // belongsTo
        $this->assertSame($claimant->id, $fresh->user?->id);
        $this->assertSame($requestedHousehold->id, $fresh->requestedHousehold?->id);
        $this->assertSame($house->id, $fresh->requestedHouse?->id);
        $this->assertSame($activeHousehold->id, $fresh->activeHousehold?->id);
        $this->assertSame($rt->id, $fresh->requestedRt?->id);
        $this->assertSame($approvedHousehold->id, $fresh->approvedHousehold?->id);
        $this->assertSame($reviewer->id, $fresh->reviewedBy?->id);

        // Cast datetime reviewed_at.
        $this->assertSame('2026-12-27 10:30:00', $fresh->reviewed_at?->toDateTimeString());

        // hasMany balik pada model fase sebelumnya.
        $this->assertTrue($claimant->kkClaims()->whereKey($claim->id)->exists());
        $this->assertTrue($reviewer->reviewedKkClaims()->whereKey($claim->id)->exists());
        $this->assertTrue($requestedHousehold->kkClaimsAsRequested()->whereKey($claim->id)->exists());
        $this->assertTrue($activeHousehold->kkClaimsAsActive()->whereKey($claim->id)->exists());
        $this->assertTrue($approvedHousehold->kkClaimsAsApproved()->whereKey($claim->id)->exists());
        $this->assertTrue($house->kkClaimsAsRequested()->whereKey($claim->id)->exists());
        $this->assertTrue($rt->kkClaimsAsRequested()->whereKey($claim->id)->exists());
    }

    public function test_organization_position_and_officer_term_relationships_resolve(): void
    {
        $rw = Rw::create(['code' => 'RW-02', 'name' => 'RW 02']);
        $rt = Rt::create(['rw_id' => $rw->id, 'rt_number' => '002']);
        $user = User::create(['username' => 'pengurus', 'password' => 'rahasia-uji']);

        $rwPosition = OrganizationPosition::create([
            'rw_id' => $rw->id,
            'position_name' => 'Ketua RW',
            'scope_type' => 'rw',
            'sort_order' => 1,
            'is_public' => true,
        ]);

        $rtPosition = OrganizationPosition::create([
            'rw_id' => $rw->id,
            'rt_id' => $rt->id,
            'position_name' => 'Ketua RT',
            'scope_type' => 'rt',
            'sort_order' => 1,
            'is_public' => false,
        ]);

        $photo = StoredFile::create([
            'storage_path' => 'private/foto-pengurus.png',
            'original_filename' => 'foto-pengurus.png',
            'generated_filename' => 'foto-pengurus-abc.png',
            'mime_type' => 'image/png',
            'size_bytes' => 2048,
        ]);

        $term = OfficerTerm::create([
            'position_id' => $rtPosition->id,
            'user_id' => $user->id,
            'display_name' => 'Budi Santoso',
            'term_start' => '2026-01-01',
            'term_end' => '2028-12-31',
            'public_phone' => '0812000000',
            'photo_file_id' => $photo->id,
        ]);

        $freshTerm = $term->fresh();

        // belongsTo
        $this->assertSame($rtPosition->id, $freshTerm->position?->id);
        $this->assertSame($user->id, $freshTerm->user?->id);

        // Fase 1A.3b: relasi foto (fk_officer_terms_photo → stored_files.id).
        $this->assertSame($photo->id, $freshTerm->photoFile?->id);
        $this->assertSame($rw->id, $rtPosition->rw?->id);
        $this->assertSame($rt->id, $rtPosition->rt?->id);
        $this->assertNull($rwPosition->rt?->id);

        // Cast tanggal masa jabatan.
        $this->assertSame('2026-01-01', $freshTerm->term_start?->toDateString());
        $this->assertSame('2028-12-31', $freshTerm->term_end?->toDateString());

        // Cast boolean/integer posisi.
        $this->assertFalse($rtPosition->fresh()->is_public);
        $this->assertTrue($rwPosition->fresh()->is_public);
        $this->assertSame(1, $rtPosition->fresh()->sort_order);

        // hasMany
        $this->assertTrue($rtPosition->officerTerms()->whereKey($term->id)->exists());
        $this->assertTrue($user->officerTerms()->whereKey($term->id)->exists());
        $this->assertTrue($rw->organizationPositions()->whereKey([$rwPosition->id])->exists());
        $this->assertSame(2, $rw->organizationPositions()->count());
        $this->assertSame(1, $rt->organizationPositions()->count());
    }

    private function rt(): Rt
    {
        $rw = Rw::create(['code' => 'RW-99', 'name' => 'RW 99']);

        return Rt::create(['rw_id' => $rw->id, 'rt_number' => '099']);
    }
}
