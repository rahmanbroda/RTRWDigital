<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 1B — endpoint unduh file privat: wajib autentikasi Sanctum,
 * fail-closed sampai policy Phase 1C tersedia, dan tidak ada akses publik.
 */
class StoredFileDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_download_requires_authentication(): void
    {
        [$file, $bytes] = $this->makeStoredFile();

        $response = $this->getJson("/api/v1/stored-files/{$file->id}/download");

        $response->assertUnauthorized();
        $this->assertStringNotContainsString($bytes, (string) $response->getContent());
    }

    public function test_authenticated_download_is_denied_by_default_fail_closed_policy(): void
    {
        [$file, $bytes] = $this->makeStoredFile();
        $user = $this->makeUser();
        $token = $user->createToken('test-token')->plainTextToken;

        $this->assertFalse(Gate::forUser($user)->allows('download', $file));

        $response = $this->withToken($token)->getJson("/api/v1/stored-files/{$file->id}/download");

        $response->assertForbidden();
        $this->assertStringNotContainsString($bytes, (string) $response->getContent());
        $this->assertStringNotContainsString('stored-files/', (string) $response->getContent());
    }

    public function test_download_returns_private_file_when_authorized_by_policy(): void
    {
        [$file, $bytes] = $this->makeStoredFile();
        $user = $this->makeUser();
        $token = $user->createToken('test-token')->plainTextToken;

        Gate::before(fn (): bool => true);

        $response = $this->withToken($token)->get("/api/v1/stored-files/{$file->id}/download");

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('laporan.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame($bytes, $response->streamedContent());
    }

    public function test_download_returns_not_found_when_physical_file_is_missing(): void
    {
        [$file] = $this->makeStoredFile();
        Storage::disk('local')->delete($file->storage_path);
        $token = $this->makeUser()->createToken('test-token')->plainTextToken;

        Gate::before(fn (): bool => true);

        $this->withToken($token)
            ->getJson("/api/v1/stored-files/{$file->id}/download")
            ->assertNotFound();
    }

    public function test_download_rejects_path_traversal_in_metadata(): void
    {
        $file = StoredFile::create([
            'disk' => 'local',
            'storage_path' => '../.env',
            'original_filename' => 'rahasia.pdf',
            'generated_filename' => 'rahasia.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 10,
            'classification' => 'sensitive',
        ]);
        $token = $this->makeUser()->createToken('test-token')->plainTextToken;

        Gate::before(fn (): bool => true);

        $response = $this->withToken($token)->getJson("/api/v1/stored-files/{$file->id}/download");

        $response->assertNotFound();
        $this->assertStringNotContainsString((string) config('app.key'), (string) $response->getContent());
    }

    /**
     * @return array{StoredFile, string}
     */
    private function makeStoredFile(): array
    {
        $bytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $path = 'stored-files/2026/12/'.bin2hex(random_bytes(16)).'.pdf';
        Storage::disk('local')->put($path, $bytes);

        $file = StoredFile::create([
            'disk' => 'local',
            'storage_path' => $path,
            'original_filename' => 'laporan.pdf',
            'generated_filename' => basename($path),
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($bytes),
            'sha256_hash' => hash('sha256', $bytes, true),
            'classification' => 'sensitive',
            'uploaded_by' => null,
        ]);

        return [$file, $bytes];
    }

    private function makeUser(): User
    {
        return User::create([
            'username' => 'pengunduh-'.bin2hex(random_bytes(6)),
            'password' => 'rahasia-uji',
        ]);
    }
}
