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

        // A final lock may have been created between the initial check above
        // and acquiring the process lock (e.g. another request finished the
        // installation in between). Never hand out the process lock once
        // installation is complete: release what was just acquired (the
        // token-checked removal cannot delete a later owner's lock) and fail.
        if ($this->isFinal()) {
            $this->releaseProcessLock();

            return false;
        }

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

        // 'r+' (never 'c+'): a lock deleted between is_file() and fopen()
        // must not be resurrected as an empty lock file.
        $handle = @fopen($path, 'r+');

        if ($handle === false) {
            return;
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return;
            }

            rewind($handle);
            $contents = stream_get_contents($handle);

            if ($contents === false) {
                return;
            }

            $payload = json_decode($contents, true);

            if (! $this->lockPayloadIsStale(is_array($payload) ? $payload : [])) {
                return;
            }

            $this->unlinkIfUnchanged($path, $handle, $contents);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * A lock is stale only when its TTL has elapsed AND the owning process
     * is no longer running. TTL expiry alone must not hand the lock to a
     * second request while the first owner is still active, and unknown
     * liveness fails closed (not stale). A missing/invalid PID (legacy or
     * corrupt lock payload) is stale once the TTL has elapsed so recovery
     * remains possible.
     *
     * @param  array<string, mixed>  $payload
     */
    private function lockPayloadIsStale(array $payload): bool
    {
        $ttl = max(1, (int) config('installer.process_lock_ttl_seconds', 900));
        $modified = @filemtime($this->activePath());

        if ($modified === false) {
            return false;
        }

        $reference = $modified;
        $startedAt = $payload['started_at'] ?? null;

        if (is_int($startedAt) && $startedAt > 0) {
            $reference = min($reference, $startedAt);
        }

        if ((time() - $reference) <= $ttl) {
            return false;
        }

        $pid = (int) ($payload['pid'] ?? 0);

        if ($pid <= 0) {
            return true;
        }

        return $this->processIsAlive($pid) === false;
    }

    private function processIsAlive(int $pid): ?bool
    {
        if ($pid === getmypid()) {
            return true;
        }

        if (function_exists('posix_kill')) {
            if (@posix_kill($pid, 0)) {
                return true;
            }

            // ESRCH (3): no such process. EPERM (1): process exists but is
            // owned by another user. Anything else is indeterminate.
            $errno = function_exists('posix_get_last_error') ? (int) posix_get_last_error() : 0;

            return match ($errno) {
                3 => false,
                1 => true,
                default => null,
            };
        }

        if (DIRECTORY_SEPARATOR === '\\') {
            $lines = [];
            $exitCode = 1;
            @exec('tasklist /FI "PID eq '.$pid.'" /NH /FO CSV', $lines, $exitCode);

            if ($exitCode !== 0 || $lines === []) {
                return null;
            }

            foreach ($lines as $line) {
                $fields = str_getcsv((string) $line);

                if (isset($fields[1]) && (int) $fields[1] === $pid) {
                    return true;
                }
            }

            return false;
        }

        // Liveness cannot be determined on this platform.
        return null;
    }

    /**
     * Remove $path only when it is still the same file (inode and contents)
     * that was examined under the exclusive flock, so a lock re-acquired
     * between the staleness/ownership check and the removal is not deleted
     * by the stale or previous owner. Cooperating removers serialize on
     * flock() of the same inode; the inode + contents re-check additionally
     * guards the path-replacement race on platforms without inode numbers.
     *
     * @param  resource  $handle
     */
    private function unlinkIfUnchanged(string $path, $handle, string $expectedContents): void
    {
        $locked = (array) @fstat($handle);
        $current = @stat($path);

        if (! is_array($current)) {
            return;
        }

        $lockedInode = (int) ($locked['ino'] ?? 0);
        $currentInode = (int) ($current['ino'] ?? 0);

        if ($lockedInode > 0 && $currentInode > 0 && $lockedInode !== $currentInode) {
            return;
        }

        // Re-read through the locked handle itself: on Windows a separate
        // fopen() may be refused while the exclusive flock is held.
        rewind($handle);
        $contents = stream_get_contents($handle);

        if ($contents === false || ! hash_equals($expectedContents, $contents)) {
            return;
        }

        @unlink($path);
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

        // 'r+' (never 'c+'): releasing must never resurrect a deleted lock.
        $handle = @fopen($path, 'r+');

        if ($handle === false) {
            return false;
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return false;
            }

            rewind($handle);
            $contents = stream_get_contents($handle);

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

            $this->unlinkIfUnchanged($path, $handle, $contents);

            return ! is_file($path);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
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
