<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\CashReport;
use App\Models\CashTransfer;
use App\Models\OfficerTerm;
use App\Models\OrganizationPosition;
use App\Models\Payment;
use App\Models\Role;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Phase1CFixtures;
use Tests\TestCase;

/**
 * Phase 1C — matriks StoredFilePolicy berdasarkan pemilik, role, scope,
 * klasifikasi, relasi entitas, dan status data. Semua jalur gagal tertutup.
 */
class StoredFilePolicyTest extends TestCase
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

    public function test_resident_document_only_accessible_to_owner_or_scoped_officers_regardless_of_classification(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rtA2 = $this->makeRt($rwA, '02');
        $rwB = $this->makeRw('RWB');
        $rtB1 = $this->makeRt($rwB, '01');

        $household = $this->makeHousehold($rwA, $rtA1, '3201010101010001');
        $resident = $this->makeResident($rwA, $household, '3201010101010002', 'Kepala Keluarga');
        $owner = $this->makeHouseholdUser($rwA, $rtA1, $household);
        $otherWarga = $this->makeHouseholdUser($rwA, $rtA1);

        foreach (['public', 'sensitive'] as $classification) {
            [$file] = $this->makePdfStoredFile($classification);
            $this->makeResidentDocument($resident, $file);

            $this->assertTrue(Gate::forUser($owner)->allows('download', $file), 'Pemilik KK harus boleh mengunduh.');
            $this->assertFalse(
                Gate::forUser($otherWarga)->allows('download', $file),
                "Data kependudukan tidak boleh publik meski klasifikasi {$classification}.",
            );
        }

        [$file] = $this->makePdfStoredFile('sensitive');
        $this->makeResidentDocument($resident, $file);

        $rtOfficerSame = $this->makeUser();
        $this->assignRole($rtOfficerSame, Role::CODE_KETUA_RT, $rwA, $rtA1);
        $rtOfficerOtherRt = $this->makeUser();
        $this->assignRole($rtOfficerOtherRt, Role::CODE_SEKRETARIS_RT, $rwA, $rtA2);
        $rtOfficerOtherRw = $this->makeUser();
        $this->assignRole($rtOfficerOtherRw, Role::CODE_KETUA_RT, $rwB, $rtB1);
        $rwOfficerSame = $this->makeUser();
        $this->assignRole($rwOfficerSame, Role::CODE_SEKRETARIS_RW, $rwA);
        $rwOfficerOther = $this->makeUser();
        $this->assignRole($rwOfficerOther, Role::CODE_KETUA_RW, $rwB);
        $bendaharaRw = $this->makeUser();
        $this->assignRole($bendaharaRw, Role::CODE_BENDAHARA_RW, $rwA);
        $expiredOfficer = $this->makeUser();
        $this->assignRole($expiredOfficer, Role::CODE_KETUA_RT, $rwA, $rtA1, [
            'valid_until' => now()->subDay()->toDateString(),
        ]);
        $futureOfficer = $this->makeUser();
        $this->assignRole($futureOfficer, Role::CODE_KETUA_RT, $rwA, $rtA1, [
            'valid_from' => now()->addDay()->toDateString(),
        ]);

        $this->assertTrue(Gate::forUser($rtOfficerSame)->allows('download', $file));
        $this->assertTrue(Gate::forUser($rwOfficerSame)->allows('download', $file));

        foreach ([
            $rtOfficerOtherRt,
            $rtOfficerOtherRw,
            $rwOfficerOther,
            $bendaharaRw,
            $expiredOfficer,
            $futureOfficer,
        ] as $user) {
            $this->assertFalse(Gate::forUser($user)->allows('download', $file));
        }
    }

    public function test_rw_logo_public_allowed_and_sensitive_requires_uploader_or_rw_admin(): void
    {
        $rw = $this->makeRw('RWL');
        $otherRw = $this->makeRw('RWO');
        $uploader = $this->makeUser();

        [$publicFile] = $this->makePdfStoredFile('public');
        $rw->forceFill(['logo_file_id' => $publicFile->getKey()])->save();

        $warga = $this->makeUser();
        $this->assertTrue(Gate::forUser($warga)->allows('download', $publicFile->fresh()));

        [$sensitiveFile] = $this->makePdfStoredFile('sensitive', [], $uploader);
        $rw->forceFill(['logo_file_id' => $sensitiveFile->getKey()])->save();
        $sensitiveFile = $sensitiveFile->fresh();

        $ketuaRw = $this->makeUser();
        $this->assignRole($ketuaRw, Role::CODE_KETUA_RW, $rw);
        $sekretarisRw = $this->makeUser();
        $this->assignRole($sekretarisRw, Role::CODE_SEKRETARIS_RW, $rw);
        $ketuaOtherRw = $this->makeUser();
        $this->assignRole($ketuaOtherRw, Role::CODE_KETUA_RW, $otherRw);
        $bendaharaRw = $this->makeUser();
        $this->assignRole($bendaharaRw, Role::CODE_BENDAHARA_RW, $rw);
        $inactive = $this->makeUser(['account_status' => User::STATUS_SUSPENDED]);

        $this->assertTrue(Gate::forUser($uploader)->allows('download', $sensitiveFile));
        $this->assertTrue(Gate::forUser($ketuaRw)->allows('download', $sensitiveFile));
        $this->assertTrue(Gate::forUser($sekretarisRw)->allows('download', $sensitiveFile));

        foreach ([$warga, $ketuaOtherRw, $bendaharaRw, $inactive] as $denied) {
            $this->assertFalse(Gate::forUser($denied)->allows('download', $sensitiveFile));
        }
    }

    public function test_officer_photo_scope_and_classification_matrix(): void
    {
        $rw = $this->makeRw('RWP');
        $otherRw = $this->makeRw('RWQ');
        $rt = $this->makeRt($rw, '01');
        $otherRt = $this->makeRt($rw, '02');
        $positionRw = OrganizationPosition::create([
            'rw_id' => $rw->getKey(),
            'rt_id' => null,
            'position_name' => 'Ketua RW',
            'scope_type' => 'rw',
        ])->refresh();
        $positionRt = OrganizationPosition::create([
            'rw_id' => $rw->getKey(),
            'rt_id' => $rt->getKey(),
            'position_name' => 'Ketua RT',
            'scope_type' => 'rt',
        ])->refresh();

        $termUser = $this->makeUser();

        [$publicFile] = $this->makePdfStoredFile('public');
        $termPublic = OfficerTerm::create([
            'position_id' => $positionRt->getKey(),
            'user_id' => $termUser->getKey(),
            'display_name' => 'Petugas',
            'term_start' => now()->subYear()->toDateString(),
            'photo_file_id' => $publicFile->getKey(),
        ])->refresh();

        $warga = $this->makeUser();
        $this->assertTrue(Gate::forUser($warga)->allows('download', $publicFile));

        [$sensitiveFile] = $this->makePdfStoredFile('sensitive');
        $termSensitive = OfficerTerm::create([
            'position_id' => $positionRt->getKey(),
            'user_id' => $termUser->getKey(),
            'display_name' => 'Petugas',
            'term_start' => now()->subYear()->toDateString(),
            'photo_file_id' => $sensitiveFile->getKey(),
        ])->refresh();
        $sensitiveFile = $sensitiveFile->fresh();

        $ketuaRtSame = $this->makeUser();
        $this->assignRole($ketuaRtSame, Role::CODE_KETUA_RT, $rw, $rt);
        $ketuaRtOther = $this->makeUser();
        $this->assignRole($ketuaRtOther, Role::CODE_KETUA_RT, $rw, $otherRt);
        $ketuaRwSame = $this->makeUser();
        $this->assignRole($ketuaRwSame, Role::CODE_KETUA_RW, $rw);
        $ketuaRwOther = $this->makeUser();
        $this->assignRole($ketuaRwOther, Role::CODE_KETUA_RW, $otherRw);

        $this->assertTrue(Gate::forUser($termUser)->allows('download', $sensitiveFile));
        $this->assertTrue(Gate::forUser($ketuaRtSame)->allows('download', $sensitiveFile));
        $this->assertTrue(Gate::forUser($ketuaRwSame)->allows('download', $sensitiveFile));
        $this->assertFalse(Gate::forUser($warga)->allows('download', $sensitiveFile));
        $this->assertFalse(Gate::forUser($ketuaRtOther)->allows('download', $sensitiveFile));
        $this->assertFalse(Gate::forUser($ketuaRwOther)->allows('download', $sensitiveFile));

        // Term tanpa foto bukan referensi file ini; hapus referensi -> orphan.
        $termPublic->delete();
        $termSensitive->delete();
        $this->assertFalse(Gate::forUser($ketuaRwSame)->allows('download', $publicFile->fresh()));
        $this->assertFalse(Gate::forUser($termUser)->allows('download', $sensitiveFile->fresh()));
    }

    public function test_orphan_ambiguous_and_soft_deleted_files_are_denied(): void
    {
        $user = $this->makeUser();
        $rw = $this->makeRw('RWO');
        $rt = $this->makeRt($rw, '01');
        $household = $this->makeHousehold($rw, $rt);
        $resident = $this->makeResident($rw, $household);

        [$orphan] = $this->makePdfStoredFile('public');
        $this->assertFalse(Gate::forUser($user)->allows('download', $orphan));

        [$ambiguous] = $this->makePdfStoredFile('public');
        $this->makeResidentDocument($resident, $ambiguous);
        $rw->forceFill(['logo_file_id' => $ambiguous->getKey()])->save();
        $this->assertFalse(
            Gate::forUser($user)->allows('download', $ambiguous->fresh()),
            'File yang direferensikan lebih dari satu entitas harus ditolak.',
        );

        [$deleted] = $this->makePdfStoredFile('public');
        $this->makeResidentDocument($resident, $deleted);
        $deleted->delete();
        $this->assertFalse(Gate::forUser($user)->allows('download', $deleted));
    }

    public function test_cash_transfer_entry_report_and_payment_access_follow_scope_and_status(): void
    {
        $rw = $this->makeRw('RWC');
        $otherRw = $this->makeRw('RWD');
        $rt1 = $this->makeRt($rw, '01');
        $rt2 = $this->makeRt($rw, '02');
        $creator = $this->makeUser();

        $rwAccount = CashAccount::create([
            'rw_id' => $rw->getKey(),
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-RW',
            'account_name' => 'Kas RW',
            'is_active' => true,
            'created_by' => $creator->getKey(),
        ])->refresh();
        $rtAccount = CashAccount::create([
            'rw_id' => $rw->getKey(),
            'scope_type' => 'rt',
            'rt_id' => $rt1->getKey(),
            'account_code' => 'KAS-RT-01',
            'account_name' => 'Kas RT 01',
            'is_active' => true,
            'created_by' => $creator->getKey(),
        ])->refresh();
        $otherRtAccount = CashAccount::create([
            'rw_id' => $rw->getKey(),
            'scope_type' => 'rt',
            'rt_id' => $rt2->getKey(),
            'account_code' => 'KAS-RT-02',
            'account_name' => 'Kas RT 02',
            'is_active' => true,
            'created_by' => $creator->getKey(),
        ])->refresh();

        $ketuaRw = $this->makeUser();
        $this->assignRole($ketuaRw, Role::CODE_KETUA_RW, $rw);
        $bendaharaRw = $this->makeUser();
        $this->assignRole($bendaharaRw, Role::CODE_BENDAHARA_RW, $rw);
        $sekretarisRw = $this->makeUser();
        $this->assignRole($sekretarisRw, Role::CODE_SEKRETARIS_RW, $rw);
        $ketuaRwOther = $this->makeUser();
        $this->assignRole($ketuaRwOther, Role::CODE_KETUA_RW, $otherRw);
        $ketuaRt1 = $this->makeUser();
        $this->assignRole($ketuaRt1, Role::CODE_KETUA_RT, $rw, $rt1);
        $ketuaRt2 = $this->makeUser();
        $this->assignRole($ketuaRt2, Role::CODE_KETUA_RT, $rw, $rt2);
        $bendaharaRt1 = $this->makeUser();
        $this->assignRole($bendaharaRt1, Role::CODE_BENDAHARA_RT, $rw, $rt1);

        // Transfer RT -> RW.
        [$transferFile] = $this->makePdfStoredFile('internal');
        $transfer = CashTransfer::create([
            'rw_id' => $rw->getKey(),
            'transfer_number' => 'TRF-001',
            'source_cash_account_id' => $rtAccount->getKey(),
            'destination_cash_account_id' => $rwAccount->getKey(),
            'amount' => 100000,
            'status' => 'sent',
            'transfer_date' => now()->toDateString(),
            'created_by' => $creator->getKey(),
            'proof_file_id' => $transferFile->getKey(),
        ])->refresh();
        $transferFile = $transferFile->fresh();

        $this->assertTrue(Gate::forUser($ketuaRw)->allows('download', $transferFile));
        $this->assertTrue(Gate::forUser($bendaharaRw)->allows('download', $transferFile));
        $this->assertTrue(Gate::forUser($bendaharaRt1)->allows('download', $transferFile));
        $this->assertFalse(Gate::forUser($sekretarisRw)->allows('download', $transferFile));
        $this->assertFalse(Gate::forUser($ketuaRt2)->allows('download', $transferFile));
        $this->assertFalse(Gate::forUser($ketuaRwOther)->allows('download', $transferFile));

        // Entri kas RT.
        [$entryFile] = $this->makePdfStoredFile('internal');
        $entry = CashEntry::create([
            'cash_account_id' => $rtAccount->getKey(),
            'entry_number' => 'ENT-001',
            'entry_date' => now()->toDateString(),
            'entry_type' => 'income',
            'amount' => 50000,
            'status' => 'posted',
            'created_by' => $creator->getKey(),
            'attachment_file_id' => $entryFile->getKey(),
        ])->refresh();
        $entryFile = $entryFile->fresh();

        $this->assertTrue(Gate::forUser($ketuaRw)->allows('download', $entryFile));
        $this->assertTrue(Gate::forUser($bendaharaRw)->allows('download', $entryFile));
        $this->assertTrue(Gate::forUser($ketuaRt1)->allows('download', $entryFile));
        $this->assertTrue(Gate::forUser($bendaharaRt1)->allows('download', $entryFile));
        $this->assertFalse(Gate::forUser($ketuaRt2)->allows('download', $entryFile));
        $this->assertFalse(Gate::forUser($sekretarisRw)->allows('download', $entryFile));

        // Rekap kas: terpublikasi + non-sensitif = publik; sensitif = hanya scope.
        [$reportPublicFile] = $this->makePdfStoredFile('public');
        $reportPublic = CashReport::create([
            'cash_account_id' => $rwAccount->getKey(),
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'report_status' => 'published',
            'pdf_file_id' => $reportPublicFile->getKey(),
        ])->refresh();
        $reportPublicFile = $reportPublicFile->fresh();

        $warga = $this->makeUser();
        $this->assertTrue(Gate::forUser($warga)->allows('download', $reportPublicFile));
        $this->assertTrue(Gate::forUser($ketuaRwOther)->allows('download', $reportPublicFile));

        [$reportSensitiveFile] = $this->makePdfStoredFile('sensitive');
        $reportSensitive = CashReport::create([
            'cash_account_id' => $rwAccount->getKey(),
            'period_start' => '2026-02-01',
            'period_end' => '2026-02-28',
            'report_status' => 'draft',
            'pdf_file_id' => $reportSensitiveFile->getKey(),
        ])->refresh();
        $reportSensitiveFile = $reportSensitiveFile->fresh();

        $this->assertFalse(Gate::forUser($warga)->allows('download', $reportSensitiveFile));
        $this->assertTrue(Gate::forUser($ketuaRw)->allows('download', $reportSensitiveFile));
        $this->assertTrue(Gate::forUser($bendaharaRw)->allows('download', $reportSensitiveFile));
        $this->assertFalse(Gate::forUser($ketuaRwOther)->allows('download', $reportSensitiveFile));
        $this->assertFalse(Gate::forUser($ketuaRt1)->allows('download', $reportSensitiveFile));

        // Pembayaran: pemilik KK/payer dan bendahara/ketua dalam scope.
        $household = $this->makeHousehold($rw, $rt1, '3201010101010001');
        $payer = $this->makeHouseholdUser($rw, $rt1, $household);
        $otherWarga = $this->makeHouseholdUser($rw, $rt1);
        [$paymentFile] = $this->makePdfStoredFile('sensitive');
        $payment = Payment::create([
            'rw_id' => $rw->getKey(),
            'household_id' => $household->getKey(),
            'cash_account_id' => $rtAccount->getKey(),
            'payment_number' => 'PAY-001',
            'payment_method' => 'bank_transfer',
            'amount' => 25000,
            'paid_at' => now(),
            'status' => 'pending_verification',
            'payer_user_id' => $payer->getKey(),
            'proof_file_id' => $paymentFile->getKey(),
        ])->refresh();
        $paymentFile = $paymentFile->fresh();

        $this->assertTrue(Gate::forUser($payer)->allows('download', $paymentFile));
        $this->assertTrue(Gate::forUser($ketuaRw)->allows('download', $paymentFile));
        $this->assertTrue(Gate::forUser($bendaharaRw)->allows('download', $paymentFile));
        $this->assertTrue(Gate::forUser($ketuaRt1)->allows('download', $paymentFile));
        $this->assertTrue(Gate::forUser($bendaharaRt1)->allows('download', $paymentFile));
        $this->assertFalse(Gate::forUser($otherWarga)->allows('download', $paymentFile));
        $this->assertFalse(Gate::forUser($ketuaRt2)->allows('download', $paymentFile));
        $this->assertFalse(Gate::forUser($ketuaRwOther)->allows('download', $paymentFile));
        $this->assertFalse(Gate::forUser($sekretarisRw)->allows('download', $paymentFile));

        // Household payment lintas RW (data tidak konsisten) wajib ditolak.
        $rwB = $this->makeRw('RWE');
        $rtB = $this->makeRt($rwB, '01');
        $householdB = $this->makeHousehold($rwB, $rtB, '3201010101019999');
        $otherRtAccount->forceFill(['rw_id' => $rwB->getKey()])->save();
        $accountB = CashAccount::create([
            'rw_id' => $rwB->getKey(),
            'scope_type' => 'rt',
            'rt_id' => $rtB->getKey(),
            'account_code' => 'KAS-B',
            'account_name' => 'Kas B',
            'is_active' => true,
            'created_by' => $creator->getKey(),
        ])->refresh();
        [$mismatchFile] = $this->makePdfStoredFile('sensitive');
        $mismatchPayment = Payment::create([
            'rw_id' => $rw->getKey(),
            'household_id' => $householdB->getKey(),
            'cash_account_id' => $accountB->getKey(),
            'payment_number' => 'PAY-MISMATCH',
            'payment_method' => 'cash',
            'amount' => 1000,
            'paid_at' => now(),
            'status' => 'verified',
            'proof_file_id' => $mismatchFile->getKey(),
        ])->refresh();

        $this->assertFalse(Gate::forUser($bendaharaRw)->allows('download', $mismatchFile->fresh()));
        $this->assertNotNull($transfer);
        $this->assertNotNull($entry);
        $this->assertNotNull($reportPublic);
        $this->assertNotNull($reportSensitive);
        $this->assertNotNull($payment);
        $this->assertNotNull($mismatchPayment);
    }

    public function test_published_cash_report_internal_and_sensitive_require_scope_while_public_rw_report_is_public(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rtA2 = $this->makeRt($rwA, '02');
        $rwB = $this->makeRw('RWB');
        $rtB1 = $this->makeRt($rwB, '01');
        $creator = $this->makeUser();

        $rwAccount = CashAccount::create([
            'rw_id' => $rwA->getKey(),
            'scope_type' => 'rw',
            'rt_id' => null,
            'account_code' => 'KAS-RW-A',
            'account_name' => 'Kas RW A',
            'is_active' => true,
            'created_by' => $creator->getKey(),
        ])->refresh();
        $rtAccount = CashAccount::create([
            'rw_id' => $rwA->getKey(),
            'scope_type' => 'rt',
            'rt_id' => $rtA1->getKey(),
            'account_code' => 'KAS-RT-A1',
            'account_name' => 'Kas RT A1',
            'is_active' => true,
            'created_by' => $creator->getKey(),
        ])->refresh();

        $wargaA = $this->makeHouseholdUser($rwA, $rtA1);
        $wargaB = $this->makeHouseholdUser($rwB, $rtB1);
        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $sekretarisRwA = $this->makeUser();
        $this->assignRole($sekretarisRwA, Role::CODE_SEKRETARIS_RW, $rwA);
        $bendaharaRwA = $this->makeUser();
        $this->assignRole($bendaharaRwA, Role::CODE_BENDAHARA_RW, $rwA);
        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);
        $ketuaRtA1 = $this->makeUser();
        $this->assignRole($ketuaRtA1, Role::CODE_KETUA_RT, $rwA, $rtA1);
        $bendaharaRtA1 = $this->makeUser();
        $this->assignRole($bendaharaRtA1, Role::CODE_BENDAHARA_RT, $rwA, $rtA1);
        $ketuaRtA2 = $this->makeUser();
        $this->assignRole($ketuaRtA2, Role::CODE_KETUA_RT, $rwA, $rtA2);
        $ketuaRtB1 = $this->makeUser();
        $this->assignRole($ketuaRtB1, Role::CODE_KETUA_RT, $rwB, $rtB1);

        // 1. Laporan RW terpublikasi + public: boleh untuk semua akun aktif.
        [$rwPublicFile] = $this->makePdfStoredFile('public');
        $this->makeCashReport($rwAccount, 'published', $rwPublicFile, '2026-01-01', '2026-01-31');

        foreach ([$wargaA, $wargaB, $ketuaRwA, $ketuaRwB, $ketuaRtA1, $ketuaRtB1] as $allowed) {
            $this->assertTrue(
                Gate::forUser($allowed)->allows('download', $rwPublicFile->fresh()),
                'Rekap RW published+public harus dapat diakses akun aktif.',
            );
        }

        // 2. Laporan RW terpublikasi + internal: wajib role/scope RW yang berwenang.
        [$rwInternalFile] = $this->makePdfStoredFile('internal');
        $this->makeCashReport($rwAccount, 'published', $rwInternalFile, '2026-02-01', '2026-02-28');

        foreach ([$ketuaRwA, $sekretarisRwA, $bendaharaRwA] as $allowed) {
            $this->assertTrue(
                Gate::forUser($allowed)->allows('download', $rwInternalFile->fresh()),
                'Pengurus RW dalam scope boleh mengunduh rekap RW internal.',
            );
        }

        foreach ([$wargaA, $wargaB, $ketuaRwB, $ketuaRtA1, $ketuaRtB1] as $denied) {
            $this->assertFalse(
                Gate::forUser($denied)->allows('download', $rwInternalFile->fresh()),
                'Rekap RW published+internal tidak boleh diakses warga atau pihak luar/tidak berwenang.',
            );
        }

        // 3. Laporan RT terpublikasi + internal: hanya role berwenang dalam scope RT/RW tersebut.
        [$rtInternalFile] = $this->makePdfStoredFile('internal');
        $this->makeCashReport($rtAccount, 'published', $rtInternalFile, '2026-01-01', '2026-01-31');

        foreach ([$ketuaRtA1, $bendaharaRtA1, $ketuaRwA, $bendaharaRwA] as $allowed) {
            $this->assertTrue(
                Gate::forUser($allowed)->allows('download', $rtInternalFile->fresh()),
                'Role berwenang dalam scope RT/RW boleh mengunduh rekap RT internal.',
            );
        }

        foreach ([$wargaA, $wargaB, $ketuaRtA2, $ketuaRwB, $ketuaRtB1] as $denied) {
            $this->assertFalse(
                Gate::forUser($denied)->allows('download', $rtInternalFile->fresh()),
                'Rekap RT internal tidak boleh lintas RT/RW atau untuk warga.',
            );
        }

        // 4. Laporan terpublikasi + sensitive tetap tidak dapat diakses publik.
        [$rwSensitiveFile] = $this->makePdfStoredFile('sensitive');
        $this->makeCashReport($rwAccount, 'published', $rwSensitiveFile, '2026-03-01', '2026-03-31');
        [$rtSensitiveFile] = $this->makePdfStoredFile('sensitive');
        $this->makeCashReport($rtAccount, 'published', $rtSensitiveFile, '2026-02-01', '2026-02-28');

        $this->assertFalse(Gate::forUser($wargaA)->allows('download', $rwSensitiveFile->fresh()));
        $this->assertFalse(Gate::forUser($wargaB)->allows('download', $rwSensitiveFile->fresh()));
        $this->assertFalse(Gate::forUser($wargaA)->allows('download', $rtSensitiveFile->fresh()));
        $this->assertTrue(Gate::forUser($ketuaRwA)->allows('download', $rwSensitiveFile->fresh()));
        $this->assertTrue(Gate::forUser($ketuaRtA1)->allows('download', $rtSensitiveFile->fresh()));

        // 5. Rekap RT terpublikasi tidak pernah dipublikasikan pada MVP, termasuk klasifikasi public.
        [$rtPublicFile] = $this->makePdfStoredFile('public');
        $this->makeCashReport($rtAccount, 'published', $rtPublicFile, '2026-03-01', '2026-03-31');
        $this->assertFalse(Gate::forUser($wargaA)->allows('download', $rtPublicFile->fresh()));
        $this->assertTrue(Gate::forUser($ketuaRtA1)->allows('download', $rtPublicFile->fresh()));
    }

    public function test_internal_rw_logo_and_officer_photo_do_not_grant_public_access(): void
    {
        $rwA = $this->makeRw('RWA');
        $rtA1 = $this->makeRt($rwA, '01');
        $rtA2 = $this->makeRt($rwA, '02');
        $rwB = $this->makeRw('RWB');
        $rtB1 = $this->makeRt($rwB, '01');
        $uploader = $this->makeUser();

        $wargaA = $this->makeHouseholdUser($rwA, $rtA1);
        $ketuaRwA = $this->makeUser();
        $this->assignRole($ketuaRwA, Role::CODE_KETUA_RW, $rwA);
        $sekretarisRwA = $this->makeUser();
        $this->assignRole($sekretarisRwA, Role::CODE_SEKRETARIS_RW, $rwA);
        $ketuaRwB = $this->makeUser();
        $this->assignRole($ketuaRwB, Role::CODE_KETUA_RW, $rwB);
        $ketuaRtA1 = $this->makeUser();
        $this->assignRole($ketuaRtA1, Role::CODE_KETUA_RT, $rwA, $rtA1);
        $ketuaRtA2 = $this->makeUser();
        $this->assignRole($ketuaRtA2, Role::CODE_KETUA_RT, $rwA, $rtA2);

        // Logo RW internal bukan akses publik; hanya pengurus RW dalam scope/pengunggah.
        [$internalLogo] = $this->makePdfStoredFile('internal', [], $uploader);
        $rwA->forceFill(['logo_file_id' => $internalLogo->getKey()])->save();
        $internalLogo = $internalLogo->fresh();

        foreach ([$uploader, $ketuaRwA, $sekretarisRwA] as $allowed) {
            $this->assertTrue(Gate::forUser($allowed)->allows('download', $internalLogo));
        }

        foreach ([$wargaA, $ketuaRwB, $ketuaRtA1] as $denied) {
            $this->assertFalse(
                Gate::forUser($denied)->allows('download', $internalLogo),
                'Logo RW internal tidak boleh mendapat akses publik/lintas scope.',
            );
        }

        // Foto pengurus internal mengikuti scope jabatan dan role pengurus.
        $positionRt = OrganizationPosition::create([
            'rw_id' => $rwA->getKey(),
            'rt_id' => $rtA1->getKey(),
            'position_name' => 'Ketua RT',
            'scope_type' => 'rt',
        ])->refresh();
        $termUser = $this->makeUser();
        [$internalPhoto] = $this->makePdfStoredFile('internal');
        OfficerTerm::create([
            'position_id' => $positionRt->getKey(),
            'user_id' => $termUser->getKey(),
            'display_name' => 'Petugas Internal',
            'term_start' => now()->subYear()->toDateString(),
            'photo_file_id' => $internalPhoto->getKey(),
        ])->refresh();
        $internalPhoto = $internalPhoto->fresh();

        foreach ([$termUser, $ketuaRtA1, $ketuaRwA] as $allowed) {
            $this->assertTrue(Gate::forUser($allowed)->allows('download', $internalPhoto));
        }

        foreach ([$wargaA, $ketuaRtA2, $ketuaRwB] as $denied) {
            $this->assertFalse(
                Gate::forUser($denied)->allows('download', $internalPhoto),
                'Foto pengurus internal tidak boleh mendapat akses publik/lintas scope.',
            );
        }

        // Pastikan media publik tetap terbuka sesuai klasifikasi public.
        [$publicLogo] = $this->makePdfStoredFile('public');
        $rwA->forceFill(['logo_file_id' => $publicLogo->getKey()])->save();
        $this->assertTrue(Gate::forUser($wargaA)->allows('download', $publicLogo->fresh()));
    }

    public function test_policy_never_allows_inactive_actor(): void
    {
        $rw = $this->makeRw('RWF');
        $rt = $this->makeRt($rw, '01');
        $household = $this->makeHousehold($rw, $rt);
        $resident = $this->makeResident($rw, $household);

        [$file] = $this->makePdfStoredFile('public');
        $this->makeResidentDocument($resident, $file);
        $rw->forceFill(['logo_file_id' => $file->getKey()])->save();
        $this->makePdfStoredFile('public');
        // File ambigu di atas ditolak; buat file logo saja untuk aktor nonaktif.
        [$logoFile] = $this->makePdfStoredFile('public');
        $rw->forceFill(['logo_file_id' => $logoFile->getKey()])->save();

        $inactive = $this->makeUser(['account_status' => User::STATUS_DISABLED]);

        $this->assertFalse(Gate::forUser($inactive)->allows('download', $logoFile->fresh()));
    }

    private function makeCashReport(
        CashAccount $account,
        string $status,
        StoredFile $file,
        string $periodStart,
        string $periodEnd,
    ): CashReport {
        return CashReport::create([
            'cash_account_id' => $account->getKey(),
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'report_status' => $status,
            'pdf_file_id' => $file->getKey(),
        ])->refresh();
    }
}
