<?php

namespace App\Support\Installer;

use RuntimeException;

/**
 * Lock instalasi dua tahap. The lock files live outside the web root.
 */
final class InstallerLock
{
    private ?string $ownerToken = null;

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

    public function pendingPath(): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.'.install.lock.pending';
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

    public function acquireProcessLock(): bool
    {
        if ($this->isFinal()) {
            return false;
        }

        $this->clearStaleProcessLock();
        $this->ensureDirectory();

        $token = bin2hex(random_bytes(32));
        $payload = json_encode([
            'pid' => getmypid(),
            'started_at' => time(),
            'owner_token' => $token,
        ], JSON_THROW_ON_ERROR);

        if (! $this->writeExclusive($this->activePath(), $payload)) {
            return false;
        }

        $this->ownerToken = $token;

        return true;
    }

    public function releaseProcessLock(): void
    {
        if ($this->ownerToken === null) {
            return;
        }

        $this->removeOwnedLock($this->activePath(), $this->ownerToken);
        $this->ownerToken = null;
    }

    public function createFinalLock(): bool
    {
        if (is_file($this->finalPath())) {
            return false;
        }

        $this->ensureDirectory();
        $this->ownerToken ??= bin2hex(random_bytes(32));

        $payload = json_encode([
            'completed_at' => time(),
            'owner_token' => $this->ownerToken,
        ], JSON_THROW_ON_ERROR);

        return $this->writeExclusive($this->finalPath(), $payload);
    }

    public function createPendingLock(string $username, string $rwCode): bool
    {
        $this->ensureDirectory();
        $this->ownerToken ??= bin2hex(random_bytes(32));

        $payload = json_encode([
            'started_at' => time(),
            'owner_token' => $this->ownerToken,
            'username' => $username,
            'rw_code' => $rwCode,
        ], JSON_THROW_ON_ERROR);

        return $this->writeExclusive($this->pendingPath(), $payload);
    }

    /**
     * @return array{started_at: int, owner_token: string, username: string, rw_code: string}|null
     */
    public function pendingState(): ?array
    {
        if (! is_file($this->pendingPath())) {
            return null;
        }

        $contents = @file_get_contents($this->pendingPath());
        $payload = $contents === false ? null : json_decode($contents, true);

        if (
            ! is_array($payload)
            || ! is_int($payload['started_at'] ?? null)
            || ! is_string($payload['owner_token'] ?? null)
            || ! is_string($payload['username'] ?? null)
            || ! is_string($payload['rw_code'] ?? null)
        ) {
            throw new RuntimeException('Status pemulihan installer tidak valid.');
        }

        return $payload;
    }

    public function removePendingLock(): bool
    {
        if (! is_file($this->pendingPath())) {
            return true;
        }

        return @unlink($this->pendingPath());
    }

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

    private function writeExclusive(string $path, string $payload): bool
    {
        $handle = @fopen($path, 'x');

        if ($handle === false) {
            return false;
        }

        $written = false;

        try {
            if (! flock($handle, LOCK_EX) || ! $this->writeAll($handle, $payload) || ! fflush($handle)) {
                return false;
            }

            if (function_exists('fsync') && ! fsync($handle)) {
                return false;
            }

            if (! @chmod($path, 0600)) {
                return false;
            }

            $written = true;

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);

            if (! $written) {
                @unlink($path);
            }
        }
    }

    private function writeAll(mixed $handle, string $payload): bool
    {
        $offset = 0;
        $length = strlen($payload);

        while ($offset < $length) {
            $written = @fwrite($handle, substr($payload, $offset));

            if ($written === false || $written === 0) {
                return false;
            }

            $offset += $written;
        }

        return true;
    }

    private function removeOwnedLock(string $path, string $token): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $contents = @file_get_contents($path);

        if ($contents === false) {
            return false;
        }

        $payload = json_decode($contents, true);

        if (! is_array($payload) || ! is_string($payload['owner_token'] ?? null)) {
            return false;
        }

        if (! hash_equals($payload['owner_token'], $token)) {
            return false;
        }

        return @unlink($path);
    }

    private function ensureDirectory(): void
    {
        if (! is_dir($this->directory)) {
            if (! @mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
                throw new RuntimeException('Direktori lock installer tidak dapat dibuat.');
            }
        }

        if (! is_writable($this->directory)) {
            throw new RuntimeException('Direktori lock installer tidak dapat ditulis.');
        }
    }
}
