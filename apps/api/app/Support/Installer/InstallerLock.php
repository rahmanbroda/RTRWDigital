<?php

namespace App\Support\Installer;

use RuntimeException;

/**
 * Lock instalasi dua tahap:
 *  - lock proses (`.install.lock`) diambil eksklusif sebelum mutasi;
 *  - lock final (`.install.lock.final`) hanya dibuat setelah seluruh instalasi
 *    berhasil dan terverifikasi.
 *
 * Path lock berada di luar web root (default: direktori induk apps/api).
 */
final class InstallerLock
{
    public function __construct(private readonly string $directory) {}

    public static function fromConfig(): self
    {
        return new self((string) config('installer.lock_dir', dirname(base_path())));
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function activePath(): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.'.install.lock';
    }

    public function finalPath(): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.'.install.lock.final';
    }

    public function isFinal(): bool
    {
        return is_file($this->finalPath());
    }

    public function isProcessLocked(): bool
    {
        $this->clearStaleProcessLock();

        return is_file($this->activePath());
    }

    /**
     * Ambil lock proses secara atomik. Mengembalikan false bila proses lain
     * masih memegang lock.
     */
    public function acquireProcessLock(): bool
    {
        if ($this->isFinal()) {
            return false;
        }

        $this->clearStaleProcessLock();

        $path = $this->activePath();
        $this->ensureDirectory();

        $handle = @fopen($path, 'x');

        if ($handle === false) {
            return false;
        }

        $payload = json_encode(['pid' => getmypid(), 'started_at' => time()]);
        $written = $payload !== false && @fwrite($handle, $payload) !== false;

        if ($written) {
            @fflush($handle);
        }

        @fclose($handle);
        @chmod($path, 0600);

        if (! $written) {
            @unlink($path);

            return false;
        }

        return true;
    }

    public function releaseProcessLock(): void
    {
        $path = $this->activePath();

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Buat lock final secara atomik. Tidak menimpa lock final yang sudah ada.
     */
    public function createFinalLock(): bool
    {
        $path = $this->finalPath();

        if (is_file($path)) {
            return false;
        }

        $this->ensureDirectory();

        $handle = @fopen($path, 'x');

        if ($handle === false) {
            return false;
        }

        $payload = json_encode(['completed_at' => time()]);
        $written = $payload !== false && @fwrite($handle, $payload) !== false;

        if ($written) {
            @fflush($handle);
        }

        @fclose($handle);
        @chmod($path, 0600);

        if (! $written) {
            @unlink($path);

            return false;
        }

        return true;
    }

    /**
     * Hapus lock proses yang sudah melewati TTL (proses sebelumnya mati).
     */
    public function clearStaleProcessLock(): void
    {
        $path = $this->activePath();

        if (! is_file($path)) {
            return;
        }

        $ttl = max(1, (int) config('installer.process_lock_ttl_seconds', 900));
        $modified = @filemtime($path);

        if ($modified !== false && (time() - $modified) > $ttl) {
            @unlink($path);
        }
    }

    private function ensureDirectory(): void
    {
        if (! is_dir($this->directory)) {
            if (! @mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
                throw new RuntimeException('Direktori lock installer tidak dapat dibuat.');
            }
        }
    }
}
