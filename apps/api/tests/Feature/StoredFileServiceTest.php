<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\StoredFile;
use App\Models\User;
use App\Services\StoredFileService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 1B — StoredFileService: validasi MIME konten/ekstensi/ukuran, nama
 * acak anti-traversal, metadata stored_files, disk local privat, serta
 * pembersihan file yatim saat penyimpanan/metadata gagal.
 */
class StoredFileServiceTest extends TestCase
{
    use RefreshDatabase;

    private StoredFileService $service;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->service = new StoredFileService;
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_private_upload_defaults_match_prd_and_local_disk_is_not_public(): void
    {
        $this->assertSame(2 * 1024 * 1024, config('filesystems.private_uploads.max_image_bytes'));
        $this->assertSame(5 * 1024 * 1024, config('filesystems.private_uploads.max_pdf_bytes'));
        $this->assertSame('local', config('filesystems.private_uploads.disk'));
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
        $this->assertStringStartsWith(storage_path('app/private'), config('filesystems.disks.local.root'));
        $this->assertStringNotContainsString('public', config('filesystems.disks.local.root'));
    }

    public function test_store_valid_pdf_persists_metadata_and_private_file(): void
    {
        $uploader = $this->makeUser();
        $bytes = $this->pdfBytes('laporan-iuran');
        $file = $this->makeUpload('Laporan Iuran.pdf', $bytes);

        $stored = $this->service->store($file, $uploader, 'sensitive');

        $this->assertSame('local', $stored->disk);
        $this->assertMatchesRegularExpression('#^stored-files/\d{4}/\d{2}/[a-f0-9]{32}\.pdf$#', $stored->storage_path);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.pdf$/', $stored->generated_filename);
        $this->assertSame('Laporan Iuran.pdf', $stored->original_filename);
        $this->assertSame('application/pdf', $stored->mime_type);
        $this->assertSame('pdf', $stored->extension);
        $this->assertSame(strlen($bytes), $stored->size_bytes);
        $this->assertSame(hash('sha256', $bytes, true), $stored->sha256_hash);
        $this->assertSame('sensitive', $stored->classification);
        $this->assertSame($uploader->id, $stored->uploaded_by);
        $this->assertNotNull($stored->uploaded_at);

        $this->assertDatabaseHas('stored_files', [
            'id' => $stored->id,
            'disk' => 'local',
            'storage_path' => $stored->storage_path,
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($bytes),
            'classification' => 'sensitive',
            'uploaded_by' => $uploader->id,
        ]);

        $this->assertTrue(Storage::disk('local')->exists($stored->storage_path));
        $this->assertSame($bytes, Storage::disk('local')->get($stored->storage_path));
        $this->assertStringNotContainsString((string) $stored->storage_path, $stored->original_filename);
        $this->assertSame([$stored->storage_path], Storage::disk('local')->allFiles());
    }

    public function test_store_valid_images_uses_detected_mime_and_extension(): void
    {
        $uploader = $this->makeUser();
        $cases = [
            ['image.png', $this->pngBytes(), 'image/png', 'png'],
            ['foto.jpg', $this->jpegBytes(), 'image/jpeg', 'jpg'],
            ['foto.jpeg', $this->jpegBytes(), 'image/jpeg', 'jpg'],
            ['poster.webp', $this->webpBytes(), 'image/webp', 'webp'],
        ];

        foreach ($cases as $index => [$filename, $bytes, $expectedMime, $expectedExtension]) {
            $stored = $this->service->store($this->makeUpload($filename, $bytes), $uploader->id, 'personal');

            $this->assertSame($expectedMime, $stored->mime_type, $filename);
            $this->assertSame($expectedExtension, $stored->extension, $filename);
            $this->assertSame($uploader->id, $stored->uploaded_by);
            $this->assertSame('personal', $stored->classification);
            $this->assertSame($bytes, Storage::disk('local')->get($stored->storage_path), $filename);
            $this->assertMatchesRegularExpression('#^stored-files/\d{4}/\d{2}/[a-f0-9]{32}\.'.preg_quote($expectedExtension, '#').'$#', $stored->storage_path);
        }

        $this->assertSame(count($cases), StoredFile::query()->count());
    }

    public function test_store_rejects_spoofed_mime_extensions_and_disallowed_types(): void
    {
        $invalidUploads = [
            ['palsu.pdf', 'ini teks bukan pdf sama sekali'],
            ['palsu.pdf', $this->pngBytes()],
            ['gambar.png', $this->pdfBytes()],
            ['skrip.php', $this->pdfBytes()],
            ['catatan.txt', 'isi teks biasa'],
            ['tanpa-ekstensi', $this->pdfBytes()],
        ];

        foreach ($invalidUploads as [$filename, $bytes]) {
            try {
                $this->service->store($this->makeUpload($filename, $bytes));
                $this->fail("Upload tidak valid harus ditolak: {$filename}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('file', $e->errors());
            }
        }

        $this->assertSame(0, StoredFile::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_store_rejects_empty_oversized_image_oversized_pdf_and_stricter_slot_limit(): void
    {
        $this->assertRejectedValidation('kosong.pdf', '');
        $this->assertRejectedValidation('besar.png', $this->pngBytes().str_repeat("\0", 2 * 1024 * 1024));
        $this->assertRejectedValidation('besar.pdf', $this->pdfBytes().str_repeat('0', 5 * 1024 * 1024));

        $tooLargeForSlot = $this->pdfBytes(str_repeat('a', 200));
        $this->expectException(ValidationException::class);

        try {
            $this->service->store($this->makeUpload('slot.pdf', $tooLargeForSlot), null, 'internal', 100);
        } finally {
            $this->assertSame(0, StoredFile::query()->count());
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }

    public function test_store_rejects_invalid_classification_and_max_bytes(): void
    {
        foreach ([
            fn () => $this->service->store($this->makeUpload('valid.pdf', $this->pdfBytes()), null, 'rahasia'),
            fn () => $this->service->store($this->makeUpload('valid.pdf', $this->pdfBytes()), null, 'internal', 0),
        ] as $callback) {
            try {
                $callback();
                $this->fail('Argumen tidak valid harus ditolak.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, StoredFile::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_store_randomizes_name_and_neutralizes_path_traversal(): void
    {
        $uploader = $this->makeUser();
        $bytes = $this->pdfBytes('traversal');

        $first = $this->service->store($this->makeUpload('../../../etc/passwd.pdf', $bytes), $uploader);
        $second = $this->service->store($this->makeUpload('..\\..\\windows\\system32\\evil.pdf', $bytes), $uploader);

        $this->assertSame('passwd.pdf', $first->original_filename);
        $this->assertSame('evil.pdf', $second->original_filename);
        $this->assertNotSame($first->storage_path, $second->storage_path);
        $this->assertNotSame($first->generated_filename, $second->generated_filename);

        foreach ([$first, $second] as $stored) {
            $this->assertStringNotContainsString('..', $stored->storage_path);
            $this->assertStringNotContainsString('passwd', $stored->generated_filename);
            $this->assertStringNotContainsString('evil', $stored->generated_filename);
            $this->assertStringNotContainsString('etc', $stored->storage_path);
            $this->assertMatchesRegularExpression('#^stored-files/\d{4}/\d{2}/[a-f0-9]{32}\.pdf$#', $stored->storage_path);
            $this->assertTrue(Storage::disk('local')->exists($stored->storage_path));
        }

        $this->assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_storage_failure_does_not_create_metadata_or_orphan_file(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->twice()->andReturn(false, true);
        $disk->shouldReceive('writeStream')->once()->andReturn(false);
        $disk->shouldReceive('delete')->once()->andReturn(true);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        try {
            $this->service->store($this->makeUpload('gagal.pdf', $this->pdfBytes()));
            $this->fail('Kegagalan penyimpanan harus melempar RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Gagal menyimpan file privat', $e->getMessage());
        }

        $this->assertSame(0, StoredFile::query()->count());
    }

    public function test_database_failure_removes_stored_file_and_logs_without_sensitive_values(): void
    {
        Log::spy();

        $filename = 'dokumen-rahasia-pdf.pdf';
        $bytes = $this->pdfBytes('isi-rahasia-tidak-boleh-masuk-log');

        StoredFile::creating(function (): void {
            throw new RuntimeException('simulasi kegagalan database');
        });

        try {
            $this->service->store($this->makeUpload($filename, $bytes), $this->makeUser());
            $this->fail('Kegagalan database harus melempar RuntimeException.');
        } catch (RuntimeException $e) {
            $this->assertSame('Gagal mencatat metadata file privat.', $e->getMessage());
            $this->assertStringNotContainsString($filename, $e->getMessage());
            $this->assertStringNotContainsString($bytes, $e->getMessage());
            $this->assertNull($e->getPrevious());
        } finally {
            StoredFile::flushEventListeners();
        }

        $this->assertSame(0, StoredFile::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context = []) use ($filename, $bytes): bool {
            $logged = $message.' '.json_encode($context);

            return ! str_contains($logged, $filename) && ! str_contains($logged, $bytes);
        });
    }

    private function assertRejectedValidation(string $filename, string $bytes): void
    {
        try {
            $this->service->store($this->makeUpload($filename, $bytes));
            $this->fail("Upload seharusnya ditolak: {$filename}.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }

        $this->assertSame(0, StoredFile::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function makeUser(): User
    {
        return User::create([
            'username' => 'uploader-'.bin2hex(random_bytes(6)),
            'password' => 'rahasia-uji',
        ]);
    }

    private function makeUpload(string $name, string $bytes): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'stored_file_test_');
        $this->assertIsString($tempPath);
        file_put_contents($tempPath, $bytes);
        $this->tempFiles[] = $tempPath;

        return new UploadedFile($tempPath, $name, null, null, true);
    }

    private function pdfBytes(string $marker = ''): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n".$marker."\n%%EOF\n";
    }

    private function pngBytes(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nWQAAAAASUVORK5CYII=', true);
    }

    private function jpegBytes(): string
    {
        return "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";
    }

    private function webpBytes(): string
    {
        return "RIFF\x1A\x00\x00\x00WEBPVP8 \x0E\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00";
    }
}
