<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashReport;
use App\Models\Resident;
use App\Models\Role;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Phase1CFixtures;
use Tests\TestCase;

/**
 * Phase 1B/1C — endpoint unduh file privat: wajib sesi Sanctum, akun active,
 * wajib ganti sandi selesai, dan diotorisasi StoredFilePolicy (fail-closed).
 */
class StoredFileDownloadTest extends TestCase
{
    use Phase1CFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
        Storage::fake('local');
    }

    public function test_download_requires_authentication(): void
    {
        [$file, $bytes] = $this->makePdfStoredFile();

        $response = $this->getJson("/api/v1/stored-files/{$file->id}/download");

        $response->assertUnauthorized();
        $this->assertStringNotContainsString($bytes, (string) $response->getContent());
    }

    public function test_owner_can_download_own_household_resident_document(): void
    {
        $setup = $this->makeDocumentFixture();
        $bytes = $setup['bytes'];

        $this->actingAsUser($setup['owner'], 'web');

        $response = $this->get("/api/v1/stored-files/{$setup['file']->id}/download");

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('dokumen.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame($bytes, $response->streamedContent());
    }

    public function test_unrelated_household_and_out_of_scope_officers_are_denied(): void
    {
        $rwA = $this->makeRw('RW-A');
        $rtA1 = $this->makeRt($rwA, '01');
        $rtA2 = $this->makeRt($rwA, '02');
        $glw = $this->makeRw('RW-B');
        $rtB = $this->makeRt($glw, '01');

        $household = $this->makeHousehold($rwA, $rtA1, '3201010101010001');
        $resident = $this->makeResident($rwA, $household, '3201010101010002', 'Kepala Keluarga');
        [$file] = $this->makePdfStoredFile('sensitive');
        $this->makeResidentDocument($resident, $file);

        $owner = $this->makeHouseholdUser($rwA, $rtA1, $household);
        $otherWarga = $this->makeHouseholdUser($rwA, $rtA1);
        $ketuaRtSame = $this->makeUser();
        $this->assignRole($ketuaRtSame, 'ketua_rt', $rwA, $rtA1);
        $ketuaRtOther = $this->makeUser();
        $this->assignRole($ketuaRtOther, 'ketua_rt', $rwA, $rtA2);
        $ketuaRwSame = $this->makeUser();
        $this->assignRole($ketuaRwSame, 'ketua_rw', $rwA);
        $ketuaRwOther = $this->makeUser();
        $this->assignRole($ketuaRwOther, 'ketua_rw', $glw);
        $bendaharaRwSame = $this->makeUser();
        $this->assignRole($bendaharaRwSame, 'bendahara_rw', $rwA);

        $this->assertTrue(Gate::forUser($owner)->allows('download', $file));
        $this->assertTrue(Gate::forUser($ketuaRtSame)->allows('download', $file));
        $this->assertTrue(Gate::forUser($ketuaRwSame)->allows('download', $file));

        foreach ([$otherWarga, $ketuaRtOther, $ketuaRwOther, $bendaharaRwSame] as $deniedUser) {
            $this->assertFalse(
                Gate::forUser($deniedUser)->allows('download', $file),
                'Akses lintas RT/RW atau role tanpa hak harus ditolak.',
            );
        }

        $this->actingAsUser($ketuaRtOther, 'web')
            ->getJson("/api/v1/stored-files/{$file->id}/download")
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_scoped_rt_officers_can_download_but_other_rt_is_denied(): void
    {
        $rw = $this->makeRw('RW-C');
        $rt1 = $this->makeRt($rw, '01');
        $rt2 = $this->makeRt($rw, '02');
        $household = $this->makeHousehold($rw, $rt1, '3201010101010001');
        $resident = $this->makeResident($rw, $household, '3201010101010002', 'Kepala Keluarga');
        [$file] = $this->makePdfStoredFile('sensitive');
        $this->makeResidentDocument($resident, $file);

        foreach (['ketua_rt', 'sekretaris_rt', 'bendahara_rt'] as $roleCode) {
            $inScope = $this->makeUser();
            $this->assignRole($inScope, $roleCode, $rw, $rt1);
            $this->assertTrue(Gate::forUser($inScope)->allows('download', $file), $roleCode.' dalam RT harus diizinkan.');

            $outOfScope = $this->makeUser();
            $this->assignRole($outOfScope, $roleCode, $rw, $rt2);
            $this->assertFalse(Gate::forUser($outOfScope)->allows('download', $file), $roleCode.' luar RT harus ditolak.');
        }

        foreach (['sekretaris_rw'] as $roleCode) {
            $user = $this->makeUser();
            $this->assignRole($user, $roleCode, $rw);
            $this->assertTrue(Gate::forUser($user)->allows('download', $file));
        }
    }

    public function test_published_public_rw_report_downloads_but_internal_report_forbids_warga(): void
    {
        $rw = $this->makeRw('RW-R');
        $rt = $this->makeRt($rw, '01');
        $warga = $this->makeHouseholdUser($rw, $rt);
        $creator = $this->makeUser();
        $ketuaRw = $this->makeUser();
        $this->assignRole($ketuaRw, Role::CODE_KETUA_RW, $rw);
        $ketuaRwOther = $this->makeUser();
        $this->assignRole($ketuaRwOther, Role::CODE_KETUA_RW, $this->makeRw('RW-S'));

        $account = CashAccount::create([
            'rw_id' => $rw->getKey(),
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-RW-R',
            'account_name' => 'Kas RW R',
            'is_active' => true,
            'created_by' => $creator->getKey(),
        ])->refresh();

        [$publicFile, $publicBytes] = $this->makePdfStoredFile('public');
        CashReport::create([
            'cash_account_id' => $account->getKey(),
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'report_status' => 'published',
            'pdf_file_id' => $publicFile->getKey(),
        ])->refresh();

        $this->actingAsUser($warga, 'web');
        $response = $this->get("/api/v1/stored-files/{$publicFile->getKey()}/download");
        $response->assertOk();
        $this->assertSame($publicBytes, $response->streamedContent());

        [$internalFile] = $this->makePdfStoredFile('internal');
        CashReport::create([
            'cash_account_id' => $account->getKey(),
            'period_start' => '2026-02-01',
            'period_end' => '2026-02-28',
            'report_status' => 'published',
            'pdf_file_id' => $internalFile->getKey(),
        ])->refresh();

        $this->actingAsUser($warga, 'web')
            ->getJson("/api/v1/stored-files/{$internalFile->getKey()}/download")
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->actingAsUser($ketuaRwOther, 'web')
            ->getJson("/api/v1/stored-files/{$internalFile->getKey()}/download")
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->actingAsUser($ketuaRw, 'web')
            ->get("/api/v1/stored-files/{$internalFile->getKey()}/download")
            ->assertOk();
    }

    public function test_invalid_metadata_or_orphan_file_is_denied_by_policy(): void
    {
        $owner = $this->makeUser();

        $traversal = StoredFile::create([
            'disk' => 'local',
            'storage_path' => '../.env',
            'original_filename' => 'rahasia.pdf',
            'generated_filename' => 'rahasia.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 10,
            'classification' => 'sensitive',
        ])->refresh();

        $orphan = StoredFile::create([
            'disk' => 'local',
            'storage_path' => 'stored-files/2026/12/'.str_repeat('a', 32).'.pdf',
            'original_filename' => 'yatim.pdf',
            'generated_filename' => str_repeat('a', 32).'.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 100,
            'sha256_hash' => hash('sha256', 'x', true),
            'classification' => 'sensitive',
        ])->refresh();

        $mimeMismatch = StoredFile::create([
            'disk' => 'local',
            'storage_path' => 'stored-files/2026/12/'.str_repeat('b', 32).'.pdf',
            'original_filename' => 'mismatch.pdf',
            'generated_filename' => str_repeat('b', 32).'.pdf',
            'mime_type' => 'text/html',
            'extension' => 'pdf',
            'size_bytes' => 100,
            'sha256_hash' => hash('sha256', 'x', true),
            'classification' => 'sensitive',
        ])->refresh();

        $this->actingAsUser($owner, 'web');

        foreach ([$traversal, $orphan, $mimeMismatch] as $file) {
            $this->assertFalse(Gate::forUser($owner)->allows('download', $file));

            $response = $this->getJson("/api/v1/stored-files/{$file->id}/download");

            $response->assertForbidden();
            $this->assertStringNotContainsString((string) config('app.key'), (string) $response->getContent());
            $this->assertStringNotContainsString('stored-files/', (string) $response->getContent());
        }
    }

    public function test_soft_deleted_file_is_not_found(): void
    {
        $setup = $this->makeDocumentFixture();
        $setup['file']->delete();

        $this->actingAsUser($setup['owner'], 'web')
            ->getJson("/api/v1/stored-files/{$setup['file']->id}/download")
            ->assertNotFound();
    }

    public function test_download_returns_not_found_when_physical_file_is_missing(): void
    {
        $setup = $this->makeDocumentFixture();
        Storage::disk('local')->delete($setup['file']->storage_path);

        $this->actingAsUser($setup['owner'], 'web')
            ->getJson("/api/v1/stored-files/{$setup['file']->id}/download")
            ->assertNotFound();
    }

    public function test_forced_password_change_blocks_download_before_policy(): void
    {
        $setup = $this->makeDocumentFixture();

        $setup['owner']->forceFill(['must_change_password' => true])->save();
        $owner = $setup['owner']->refresh();

        $this->actingAsUser($owner, 'web')
            ->getJson("/api/v1/stored-files/{$setup['file']->id}/download")
            ->assertForbidden()
            ->assertJsonPath('code', 'MUST_CHANGE_PASSWORD');
    }

    public function test_inactive_account_cannot_download(): void
    {
        $setup = $this->makeDocumentFixture();

        $setup['owner']->forceFill(['account_status' => User::STATUS_SUSPENDED])->save();

        $this->actingAsUser($setup['owner']->refresh(), 'web')
            ->getJson("/api/v1/stored-files/{$setup['file']->id}/download")
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');
    }

    /**
     * @return array{file: StoredFile, resident: Resident, owner: User, bytes: string}
     */
    private function makeDocumentFixture(): array
    {
        $rw = $this->makeRw('RWD');
        $rt = $this->makeRt($rw, '01');
        $household = $this->makeHousehold($rw, $rt, '3201010101010001');
        $resident = $this->makeResident($rw, $household, '3201010101010002', 'Kepala Keluarga');
        $owner = $this->makeHouseholdUser($rw, $rt, $household);
        [$file, $bytes] = $this->makePdfStoredFile('sensitive', [], $owner);
        $this->makeResidentDocument($resident, $file, $owner);

        return [
            'file' => $file,
            'resident' => $resident,
            'owner' => $owner,
            'bytes' => $bytes,
        ];
    }
}
