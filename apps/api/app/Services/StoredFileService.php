<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Penyimpanan file privat pada disk `local` (storage/app/private, di luar web root).
 *
 * - MIME dideteksi dari isi file (finfo), bukan dari MIME/ekstensi klien.
 * - Hanya PDF dan gambar JPG/PNG/WEBP sesuai PRD 13.3; ekstensi wajib cocok dengan MIME.
 * - Batas default: gambar 2 MB, PDF 5 MB; slot dapat membatasi lebih ketat via $maxBytes.
 * - Nama file acak 128-bit; path relatif aman tanpa komponen asli/traversal.
 * - Metadata dicatat ke `stored_files`; kegagalan DB menghapus file fisik (anti-orphan).
 * - Unduhan hanya lewat endpoint berotorisasi; disk `local` `serve=false` tanpa URL publik.
 */
class StoredFileService
{
    public const DISK = 'local';

    private const MAX_ORIGINAL_FILENAME_LENGTH = 255;

    /**
     * @var array<string, array{extension: string, extensions: list<string>, limit: string}>
     */
    private const ALLOWED_TYPES = [
        'application/pdf' => [
            'extension' => 'pdf',
            'extensions' => ['pdf'],
            'limit' => 'max_pdf_bytes',
        ],
        'image/jpeg' => [
            'extension' => 'jpg',
            'extensions' => ['jpg', 'jpeg'],
            'limit' => 'max_image_bytes',
        ],
        'image/png' => [
            'extension' => 'png',
            'extensions' => ['png'],
            'limit' => 'max_image_bytes',
        ],
        'image/webp' => [
            'extension' => 'webp',
            'extensions' => ['webp'],
            'limit' => 'max_image_bytes',
        ],
    ];

    /**
     * @var list<string>
     */
    private const CLASSIFICATIONS = ['public', 'internal', 'personal', 'sensitive'];

    private int $maxImageBytes;

    private int $maxPdfBytes;

    public function __construct()
    {
        $configuredDisk = (string) config('filesystems.private_uploads.disk', self::DISK);

        if ($configuredDisk !== self::DISK) {
            throw new RuntimeException('StoredFileService hanya mendukung disk privat lokal.');
        }

        $this->maxImageBytes = (int) config('filesystems.private_uploads.max_image_bytes', 2 * 1024 * 1024);
        $this->maxPdfBytes = (int) config('filesystems.private_uploads.max_pdf_bytes', 5 * 1024 * 1024);

        if ($this->maxImageBytes <= 0 || $this->maxPdfBytes <= 0) {
            throw new RuntimeException('Batas ukuran file privat tidak valid.');
        }
    }

    /**
     * Validasi dan simpan file privat, lalu catat metadata ke `stored_files`.
     *
     * @param  User|int|null  $uploader  Pengunggah (model User atau ID) untuk kolom `uploaded_by`.
     * @param  string  $classification  Salah satu: public, internal, personal, sensitive.
     * @param  int|null  $maxBytes  Batas ukuran tambahan (mis. batas slot surat), dalam byte.
     *
     * @throws ValidationException jika file tidak valid/melampaui batas.
     * @throws RuntimeException jika penyimpanan fisik/database gagal (tanpa meninggalkan orphan).
     */
    public function store(
        UploadedFile $file,
        User|int|null $uploader = null,
        string $classification = 'internal',
        ?int $maxBytes = null,
    ): StoredFile {
        if (! in_array($classification, self::CLASSIFICATIONS, true)) {
            throw new InvalidArgumentException('Klasifikasi file tidak valid.');
        }

        if ($maxBytes !== null && $maxBytes <= 0) {
            throw new InvalidArgumentException('Batas ukuran file harus lebih dari 0.');
        }

        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'file' => ['File yang diunggah tidak valid.'],
            ]);
        }

        $originalFilename = $this->sanitizeOriginalFilename((string) $file->getClientOriginalName());
        $clientExtension = strtolower((string) pathinfo($originalFilename, PATHINFO_EXTENSION));
        $sourcePath = $file->getRealPath();

        if (! is_string($sourcePath) || $sourcePath === '' || ! is_file($sourcePath)) {
            throw ValidationException::withMessages([
                'file' => ['File yang diunggah tidak dapat dibaca.'],
            ]);
        }

        $size = filesize($sourcePath);

        if ($size === false) {
            throw ValidationException::withMessages([
                'file' => ['Ukuran file tidak dapat dibaca.'],
            ]);
        }

        if ($size === 0) {
            throw ValidationException::withMessages([
                'file' => ['File tidak boleh kosong.'],
            ]);
        }

        $mimeType = $this->detectMimeFromContent($sourcePath);
        $definition = self::ALLOWED_TYPES[$mimeType] ?? null;

        if ($definition === null) {
            throw ValidationException::withMessages([
                'file' => ['Tipe file tidak diizinkan.'],
            ]);
        }

        if (! in_array($clientExtension, $definition['extensions'], true)) {
            throw ValidationException::withMessages([
                'file' => ['Ekstensi file tidak sesuai dengan isi file.'],
            ]);
        }

        $limit = $definition['limit'] === 'max_pdf_bytes' ? $this->maxPdfBytes : $this->maxImageBytes;

        if ($maxBytes !== null) {
            $limit = min($limit, $maxBytes);
        }

        if ($size > $limit) {
            throw ValidationException::withMessages([
                'file' => ['Ukuran file melebihi batas maksimum.'],
            ]);
        }

        $sha256Hash = hash_file('sha256', $sourcePath, true);

        if (! is_string($sha256Hash) || strlen($sha256Hash) !== 32) {
            throw new RuntimeException('Gagal menghitung hash file.');
        }

        $disk = Storage::disk(self::DISK);

        $generatedFilename = '';
        $storagePath = '';

        $chosen = false;

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $generatedFilename = bin2hex(random_bytes(16)).'.'.$definition['extension'];
            $storagePath = 'stored-files/'.now()->format('Y/m').'/'.$generatedFilename;

            if (! $disk->exists($storagePath)) {
                $chosen = true;
                break;
            }
        }

        if (! $chosen) {
            throw new RuntimeException('Gagal menentukan nama file acak yang unik.');
        }

        $stream = fopen($sourcePath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Gagal membuka file sementara.');
        }

        try {
            $written = $disk->writeStream($storagePath, $stream);
        } catch (Throwable $e) {
            $this->deletePhysicalFile($disk, $storagePath);
            Log::error('StoredFileService: gagal menyimpan file privat.', [
                'disk' => self::DISK,
                'storage_path' => $storagePath,
            ]);

            throw new RuntimeException('Gagal menyimpan file privat.', 0, $e);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($written !== true) {
            $this->deletePhysicalFile($disk, $storagePath);
            Log::error('StoredFileService: gagal menyimpan file privat.', [
                'disk' => self::DISK,
                'storage_path' => $storagePath,
            ]);

            throw new RuntimeException('Gagal menyimpan file privat.');
        }

        $storedSize = null;

        try {
            $storedSize = $disk->size($storagePath);
        } catch (Throwable) {
            $storedSize = null;
        }

        if ($storedSize !== $size) {
            $this->deletePhysicalFile($disk, $storagePath);
            Log::error('StoredFileService: verifikasi file tersimpan gagal.', [
                'disk' => self::DISK,
                'storage_path' => $storagePath,
            ]);

            throw new RuntimeException('Verifikasi file tersimpan gagal.');
        }

        $uploaderId = $uploader instanceof User ? (int) $uploader->getKey() : $uploader;

        try {
            $storedFile = StoredFile::create([
                'disk' => self::DISK,
                'storage_path' => $storagePath,
                'original_filename' => $originalFilename,
                'generated_filename' => $generatedFilename,
                'mime_type' => $mimeType,
                'extension' => $definition['extension'],
                'size_bytes' => $size,
                'sha256_hash' => $sha256Hash,
                'classification' => $classification,
                'uploaded_by' => $uploaderId,
            ]);
        } catch (Throwable $e) {
            $this->deletePhysicalFile($disk, $storagePath);
            Log::error('StoredFileService: gagal mencatat metadata file; file fisik dibersihkan.', [
                'disk' => self::DISK,
                'storage_path' => $storagePath,
                'exception' => $e::class,
            ]);

            // Jangan teruskan exception database: pesan QueryException dapat memuat binding
            // seperti original_filename/hash yang tidak boleh bocor ke log/respons.
            throw new RuntimeException('Gagal mencatat metadata file privat.');
        }

        return $storedFile->refresh();
    }

    /**
     * Bangun respons unduhan privat untuk file yang SUDAH lolos otorisasi
     * (controller wajib memanggil Gate/Policy sebelum method ini).
     *
     * @throws NotFoundHttpException jika metadata tidak aman atau file fisik tidak ada.
     */
    public function downloadResponse(StoredFile $storedFile): StreamedResponse
    {
        if ($storedFile->disk !== self::DISK) {
            throw new NotFoundHttpException('File tidak ditemukan.');
        }

        $storagePath = (string) $storedFile->storage_path;

        if (! $this->isSafeStoragePath($storagePath)) {
            throw new NotFoundHttpException('File tidak ditemukan.');
        }

        $disk = Storage::disk(self::DISK);

        try {
            if (! $disk->exists($storagePath)) {
                throw new NotFoundHttpException('File tidak ditemukan.');
            }

            $root = realpath($disk->path(''));
            $realPath = realpath($disk->path($storagePath));

            if (
                $root === false
                || $realPath === false
                || ! str_starts_with($realPath, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)
            ) {
                throw new NotFoundHttpException('File tidak ditemukan.');
            }
        } catch (NotFoundHttpException $e) {
            throw $e;
        } catch (Throwable) {
            throw new NotFoundHttpException('File tidak ditemukan.');
        }

        $downloadName = $this->sanitizeOriginalFilename((string) $storedFile->original_filename);
        $mimeType = (string) ($storedFile->mime_type ?: 'application/octet-stream');

        return $disk->download($storagePath, $downloadName, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Deteksi MIME dari isi file (magic bytes/finfo).
     */
    private function detectMimeFromContent(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($path);

        if (! is_string($mimeType) || $mimeType === '') {
            throw ValidationException::withMessages([
                'file' => ['Tipe file tidak dapat dideteksi.'],
            ]);
        }

        return strtolower($mimeType);
    }

    private function sanitizeOriginalFilename(string $filename): string
    {
        $filename = str_replace('\\', '/', $filename);
        $filename = basename($filename);

        $cleaned = preg_replace('/[\x00-\x1F\x7F]/u', '', $filename);

        if (! is_string($cleaned)) {
            $cleaned = preg_replace('/[\x00-\x1F\x7F]/', '', $filename) ?? '';
        }

        $cleaned = trim($cleaned);

        if ($cleaned === '' || $cleaned === '.' || $cleaned === '..') {
            return 'file';
        }

        if (mb_strlen($cleaned, 'UTF-8') > self::MAX_ORIGINAL_FILENAME_LENGTH) {
            $cleaned = mb_substr($cleaned, 0, self::MAX_ORIGINAL_FILENAME_LENGTH, 'UTF-8');
        }

        return $cleaned;
    }

    private function isSafeStoragePath(string $storagePath): bool
    {
        if ($storagePath === '' || strlen($storagePath) > 500) {
            return false;
        }

        if (str_contains($storagePath, "\0") || str_contains($storagePath, '\\')) {
            return false;
        }

        if (str_starts_with($storagePath, '/')) {
            return false;
        }

        foreach (explode('/', $storagePath) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    private function deletePhysicalFile(Filesystem $disk, string $storagePath): void
    {
        try {
            if ($disk->exists($storagePath)) {
                $disk->delete($storagePath);
            }
        } catch (Throwable) {
            Log::error('StoredFileService: gagal menghapus file fisik yatim.', [
                'disk' => self::DISK,
                'storage_path' => $storagePath,
            ]);
        }
    }
}
