<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Resident;
use App\Models\ResidentDocument;
use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Phase1CFixtures;
use Tests\Support\Phase1DFixtures;
use Tests\TestCase;

/**
 * Phase 1D - dokumen warga privat (WRG-06/07/08): unggah via StoredFileService,
 * akses metadata/unduhan berlapis policy, validasi relasi peristiwa, audit,
 * dan pembersihan file saat gagal.
 */
class ResidentDocumentTest extends TestCase
{
    use Phase1CFixtures;
    use Phase1DFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureIdentityForTests();
        $this->seedMvpRoles();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_upload_stores_private_sensitive_file_and_owner_can_download(): void
    {
        $ctx = $this->makePhase1DContext();
        $member = $ctx['memberA1'];
        $event = $this->makeResidentEvent($member, $ctx['ketuaRtA1'], 'move_in', [
            'event_date' => '2026-01-10',
            'origin_address' => 'Alamat asal dokumen',
        ]);
        $bytes = $this->pdfBytes('DOKUMEN-KTP-MARKER');
        $upload = $this->makeUpload('KTP-anggota-rahasia.pdf', $bytes);

        $response = $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $upload,
                'document_type' => 'ktp',
                'document_date' => '2026-01-15',
                'notes' => 'Salinan KTP anggota',
                'resident_event_id' => $event->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.residentId', (int) $member->getKey())
            ->assertJsonPath('data.residentEventId', (int) $event->getKey())
            ->assertJsonPath('data.documentType', 'ktp')
            ->assertJsonPath('data.documentDate', '2026-01-15')
            ->assertJsonPath('data.notes', 'Salinan KTP anggota')
            ->assertJsonPath('data.uploadedBy', (int) $ctx['ketuaRtA1']->getKey())
            ->assertJsonPath('data.mimeType', 'application/pdf')
            ->assertJsonPath('data.sizeBytes', strlen($bytes));

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString($member->full_name, $body);
        $this->assertStringNotContainsString('nik_ciphertext', $body);
        $this->assertStringNotContainsString('storage_path', $body);
        $this->assertStringNotContainsString('KTP-anggota-rahasia.pdf', $body);

        $documentId = (int) $response->json('data.id');
        $fileId = (int) $response->json('data.fileId');
        $this->assertSame('/api/v1/stored-files/'.$fileId.'/download', $response->json('data.downloadUrl'));

        $document = ResidentDocument::query()->findOrFail($documentId);
        $file = StoredFile::query()->findOrFail($fileId);

        $this->assertSame((int) $member->getKey(), (int) $document->resident_id);
        $this->assertSame((int) $event->getKey(), (int) $document->resident_event_id);
        $this->assertSame((int) $file->getKey(), (int) $document->file_id);
        $this->assertSame((int) $ctx['ketuaRtA1']->getKey(), (int) $document->uploaded_by);
        $this->assertSame('local', $file->disk);
        $this->assertSame('sensitive', $file->classification);
        $this->assertSame('application/pdf', $file->mime_type);
        $this->assertSame(strlen($bytes), (int) $file->size_bytes);
        $this->assertSame((int) $ctx['ketuaRtA1']->getKey(), (int) $file->uploaded_by);
        $this->assertStringNotContainsString('KTP', $file->storage_path);
        $this->assertStringNotContainsString('rahasia', $file->storage_path);

        Storage::disk('local')->assertExists($file->storage_path);
        Storage::disk('public')->assertMissing($file->storage_path);
        $this->assertSame($bytes, Storage::disk('local')->get($file->storage_path));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'resident_document.uploaded',
            'entity_type' => 'resident_documents',
            'entity_id' => $documentId,
        ]);
        $audit = DB::table('audit_logs')->where('action', 'resident_document.uploaded')->first();
        $this->assertStringNotContainsString($file->storage_path, (string) $audit->after_data);
        $this->assertStringNotContainsString('KTP-anggota-rahasia.pdf', (string) $audit->after_data);
        $this->assertStringNotContainsString($ctx['headNikA1'], (string) $audit->after_data);
        $this->assertStringNotContainsString($ctx['kkA1'], (string) $audit->after_data);

        // Pemilik KK (bukan pengunggah) dan pengurus berwenang dapat mengunduh.
        foreach ([
            $ctx['ownerA1'],
            $ctx['ketuaRtA1'],
            $ctx['sekretarisRtA1'],
            $ctx['bendaharaRtA1'],
            $ctx['ketuaRwA'],
            $ctx['sekretarisRwA'],
        ] as $viewer) {
            $this->actingAsUser($viewer, 'web');
            $download = $this->get("/api/v1/stored-files/{$fileId}/download");
            $download->assertOk();
            $download->assertHeader('Content-Type', 'application/pdf');
            $download->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertSame($bytes, $download->streamedContent());
        }

        // Pihak luar/lintas RT/RW dan Bendahara RW ditolak.
        foreach ([
            $ctx['otherWargaA1'],
            $ctx['ketuaRtA2'],
            $ctx['sekretarisRtA2'],
            $ctx['bendaharaRtA2'],
            $ctx['ketuaRwB'],
            $ctx['ketuaRtB1'],
            $ctx['bendaharaRwA'],
        ] as $denied) {
            $this->actingAsUser($denied, 'web')
                ->getJson("/api/v1/stored-files/{$fileId}/download")
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN');
        }

        // Metadata dokumen tidak dapat diubah/dihapus.
        foreach ([$ctx['ketuaRwA'], $ctx['ketuaRtA1'], $ctx['ownerA1']] as $actor) {
            $this->assertFalse(Gate::forUser($actor)->allows('update', $document));
            $this->assertFalse(Gate::forUser($actor)->allows('delete', $document));
        }
    }

    public function test_document_list_and_upload_authorization_matrix(): void
    {
        $ctx = $this->makePhase1DContext();
        $member = $ctx['memberA1'];

        $uploadResponse = $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $this->makeUpload('akta.pdf', $this->pdfBytes('AKTA')),
                'document_type' => 'akta_kelahiran',
            ], ['Accept' => 'application/json'])
            ->assertCreated();
        $documentId = (int) $uploadResponse->json('data.id');

        // Dokumen warga lain tidak ikut pada daftar warga ini.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$ctx['headA1']->getKey()}/documents", [
                'file' => $this->makeUpload('kk.pdf', $this->pdfBytes('KK-DOC')),
                'document_type' => 'kartu_keluarga',
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        foreach ([
            $ctx['ownerA1'],
            $ctx['ketuaRwA'],
            $ctx['sekretarisRwA'],
            $ctx['ketuaRtA1'],
            $ctx['sekretarisRtA1'],
            $ctx['bendaharaRtA1'],
        ] as $viewer) {
            $list = $this->actingAsUser($viewer)
                ->getJson("/api/v1/residents/{$member->getKey()}/documents")
                ->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $documentId)
                ->assertJsonPath('data.0.documentType', 'akta_kelahiran');

            $listBody = (string) $list->getContent();
            $this->assertStringNotContainsString($ctx['headNikA1'], $listBody);
            $this->assertStringNotContainsString($ctx['kkA1'], $listBody);
            $this->assertStringNotContainsString('nik_ciphertext', $listBody);
            $this->assertStringNotContainsString('storage_path', $listBody);
        }

        foreach ([
            $ctx['bendaharaRwA'],
            $ctx['otherWargaA1'],
            $ctx['ketuaRtA2'],
            $ctx['sekretarisRtA2'],
            $ctx['bendaharaRtA2'],
            $ctx['ketuaRwB'],
            $ctx['ketuaRtB1'],
        ] as $denied) {
            $this->actingAsUser($denied)
                ->getJson("/api/v1/residents/{$member->getKey()}/documents")
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN');
        }

        // Unggah: hanya Sekretaris RW, Ketua/Sekretaris RT dalam scope.
        foreach ([
            $ctx['ketuaRwA'],
            $ctx['bendaharaRwA'],
            $ctx['bendaharaRtA1'],
            $ctx['ownerA1'],
            $ctx['otherWargaA1'],
            $ctx['ketuaRtA2'],
            $ctx['sekretarisRtA2'],
            $ctx['ketuaRwB'],
        ] as $denied) {
            $before = StoredFile::query()->count();

            $this->actingAsUser($denied)
                ->post("/api/v1/residents/{$member->getKey()}/documents", [
                    'file' => $this->makeUpload('ditolak.pdf', $this->pdfBytes('DITOLAK')),
                    'document_type' => 'lainnya',
                ], ['Accept' => 'application/json'])
                ->assertForbidden()
                ->assertJsonPath('code', 'FORBIDDEN');

            $this->assertSame($before, StoredFile::query()->count());
        }

        foreach ([
            $ctx['sekretarisRwA'],
            $ctx['ketuaRtA1'],
            $ctx['sekretarisRtA1'],
        ] as $allowed) {
            $this->actingAsUser($allowed)
                ->post("/api/v1/residents/{$member->getKey()}/documents", [
                    'file' => $this->makeUpload('izin-'.$allowed->username.'.pdf', $this->pdfBytes('IZIN')),
                    'document_type' => 'lainnya',
                ], ['Accept' => 'application/json'])
                ->assertCreated()
                ->assertJsonPath('data.uploadedBy', (int) $allowed->getKey());
        }

        $this->assertSame(4, ResidentDocument::query()->where('resident_id', $member->getKey())->count());
        $this->assertSame(5, StoredFile::query()->where('classification', 'sensitive')->count());
    }

    public function test_upload_validation_event_link_and_failure_cleanup(): void
    {
        $ctx = $this->makePhase1DContext();
        $member = $ctx['memberA1'];

        // Tipe file tidak diizinkan (PHP teks) ditolak tanpa menyimpan file.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $this->makeUpload('skrip.php', '<?php echo "halo";'),
                'document_type' => 'lainnya',
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // Ekstensi tidak sesuai isi PDF ditolak.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $this->makeUpload('dokumen.txt', $this->pdfBytes('SALAH-EKSTENSI')),
                'document_type' => 'lainnya',
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        // Field wajib/format divalidasi.
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $this->makeUpload('ok.pdf', $this->pdfBytes('OK')),
                'document_type' => 'tipe tidak valid!',
                'document_date' => '2999-01-01',
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['document_type', 'document_date']);

        // Peristiwa milik warga lain ditolak.
        $foreignEvent = $this->makeResidentEvent($ctx['headA1'], $ctx['ketuaRtA1'], 'move_in');
        $foreignResponse = $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $this->makeUpload('asing.pdf', $this->pdfBytes('ASING')),
                'document_type' => 'lainnya',
                'resident_event_id' => $foreignEvent->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->assertStringNotContainsString($ctx['headNikA1'], (string) $foreignResponse->getContent());

        // Peristiwa milik warga yang sama diterima.
        $ownEvent = $this->makeResidentEvent($member, $ctx['ketuaRtA1'], 'move_in');
        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $this->makeUpload('sendiri.pdf', $this->pdfBytes('SENDIRI')),
                'document_type' => 'lainnya',
                'resident_event_id' => $ownEvent->getKey(),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.residentEventId', (int) $ownEvent->getKey());

        $this->assertSame(1, StoredFile::query()->count());
        $this->assertSame(1, ResidentDocument::query()->count());

        // Warga terhapus tidak dapat diakses.
        $deletedResident = $this->makeResident($ctx['rwA'], $ctx['householdA1'], $this->uniqueDigits(16), 'Akan Dihapus');
        $deletedResident->delete();

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$deletedResident->getKey()}/documents", [
                'file' => $this->makeUpload('hapus.pdf', $this->pdfBytes('HAPUS')),
                'document_type' => 'lainnya',
            ], ['Accept' => 'application/json'])
            ->assertNotFound();

        // Kegagalan DB saat membuat metadata membersihkan file fisik + metadata.
        $beforeFiles = StoredFile::query()->count();
        $beforeDocs = ResidentDocument::query()->count();
        $armed = true;

        DB::connection()->beforeExecuting(
            function (string $query) use (&$armed): void {
                if ($armed && str_starts_with(strtolower(ltrim($query)), 'insert') && str_contains($query, 'resident_documents')) {
                    $armed = false;

                    throw new \RuntimeException('Simulasi kegagalan metadata dokumen.');
                }
            },
        );

        $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $this->makeUpload('gagal.pdf', $this->pdfBytes('GAGAL')),
                'document_type' => 'lainnya',
            ], ['Accept' => 'application/json'])
            ->assertStatus(500);

        $this->assertFalse($armed);
        $this->assertSame($beforeFiles, StoredFile::query()->count());
        $this->assertSame($beforeDocs, ResidentDocument::query()->count());
        $this->assertCount(0, StoredFile::query()->where('storage_path', 'like', 'stored-files/%')->get()
            ->filter(fn (StoredFile $file): bool => ! Storage::disk('local')->exists($file->storage_path))
            ->all());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_soft_deleted_resident_document_download_is_denied(): void
    {
        $ctx = $this->makePhase1DContext();
        $member = $ctx['memberA1'];

        $created = $this->actingAsUser($ctx['ketuaRtA1'])
            ->post("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $this->makeUpload('arsip.pdf', $this->pdfBytes('ARSIP')),
                'document_type' => 'lainnya',
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $fileId = (int) $created->json('data.fileId');
        Resident::query()->whereKey($member->getKey())->firstOrFail()->delete();

        foreach ([$ctx['ownerA1'], $ctx['ketuaRwA'], $ctx['ketuaRtA1']] as $viewer) {
            $this->actingAsUser($viewer)
                ->getJson("/api/v1/stored-files/{$fileId}/download")
                ->assertForbidden();
        }
    }

    public function test_document_upload_audit_uses_resident_rw_and_rt_scope(): void
    {
        $ctx = $this->makePhase1DContext();
        $member = $ctx['memberA1'];
        $upload = $this->makeUpload('ktp-audit.pdf', $this->pdfBytes('AUDIT-SCOPE-MARKER'));

        $response = $this->actingAsUser($ctx['ketuaRtA1'])
            ->postJson("/api/v1/residents/{$member->getKey()}/documents", [
                'file' => $upload,
                'document_type' => 'ktp',
                'document_date' => '2026-02-01',
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $documentId = (int) $response->json('data.id');
        $audit = DB::table('audit_logs')
            ->where('action', 'resident_document.uploaded')
            ->where('entity_id', $documentId)
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame((int) $ctx['rwA']->getKey(), (int) $audit->rw_id);
        $this->assertSame((int) $ctx['rtA1']->getKey(), (int) $audit->rt_id);
        $this->assertSame((int) $ctx['ketuaRtA1']->getKey(), (int) $audit->user_id);
    }

    private function makeUpload(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'phase1d_doc_');
        $this->assertIsString($path);
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function pdfBytes(string $marker = ''): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n".$marker."\n%%EOF\n";
    }
}
