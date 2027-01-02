<?php

namespace Tests\Feature;

use App\Support\Installer\InstallerLock;
use Tests\TestCase;

class InstallerLockTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rtrw-lock-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700, true);

        config(['installer.lock_dir' => $this->directory]);
    }

    protected function tearDown(): void
    {
        foreach (scandir($this->directory) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $path = $this->directory.DIRECTORY_SEPARATOR.$item;

                if (is_dir($path)) {
                    @rmdir($path);
                } else {
                    @unlink($path);
                }
            }
        }

        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_process_lock_is_exclusive_and_releasable(): void
    {
        $lock = InstallerLock::fromConfig();

        $this->assertFalse($lock->isProcessLocked());
        $this->assertTrue($lock->acquireProcessLock());
        $this->assertTrue($lock->isProcessLocked());

        $second = InstallerLock::fromConfig();
        $this->assertFalse($second->acquireProcessLock(), 'Second concurrent lock acquisition must fail');

        $lock->releaseProcessLock();
        $this->assertFalse($lock->isProcessLocked());
    }

    public function test_stale_process_lock_is_cleared_after_ttl(): void
    {
        config(['installer.process_lock_ttl_seconds' => 900]);

        $lock = InstallerLock::fromConfig();
        $this->assertTrue($lock->acquireProcessLock());

        // Simulasikan proses pemilik lock yang benar-benar mati.
        $payload = json_decode((string) file_get_contents($lock->activePath()), true);
        $payload['pid'] = $this->deadProcessId();
        file_put_contents($lock->activePath(), json_encode($payload));
        touch($lock->activePath(), time() - 2000);

        $recovery = InstallerLock::fromConfig();
        $this->assertFalse($recovery->isProcessLocked());
        $this->assertTrue($recovery->acquireProcessLock());
    }

    public function test_active_process_lock_past_ttl_is_not_taken_over(): void
    {
        config(['installer.process_lock_ttl_seconds' => 1]);

        $owner = InstallerLock::fromConfig();
        $this->assertTrue($owner->acquireProcessLock());

        // Proses pemilik masih hidup; TTL habis saja harus tidak diambil alih.
        touch($owner->activePath(), time() - 120);

        $other = InstallerLock::fromConfig();
        $this->assertTrue($other->isProcessLocked(), 'Live owner lock must remain locked past TTL expiry');
        $this->assertFalse($other->acquireProcessLock(), 'Second request must not take over a live owner lock');

        $owner->releaseProcessLock();
        $this->assertFalse($other->isProcessLocked());
    }

    public function test_expired_lock_owner_cannot_release_a_replacement_lock(): void
    {
        config(['installer.process_lock_ttl_seconds' => 1]);

        $previousOwner = InstallerLock::fromConfig();
        $this->assertTrue($previousOwner->acquireProcessLock());

        // Simulasikan proses pemilik lama mati (PID mati, lock masih ada).
        $payload = json_decode((string) file_get_contents($previousOwner->activePath()), true);
        $this->assertIsArray($payload);
        $payload['pid'] = $this->deadProcessId();
        file_put_contents($previousOwner->activePath(), json_encode($payload));
        touch($previousOwner->activePath(), time() - 10);

        $newOwner = InstallerLock::fromConfig();
        $this->assertTrue($newOwner->acquireProcessLock(), 'New owner must acquire the stale lock');

        // Pemilik lama melepaskan lock; lock pemilik baru tidak boleh terhapus.
        $previousOwner->releaseProcessLock();

        $this->assertTrue($newOwner->isProcessLocked(), 'Old owner release must not delete the replacement lock');

        $newOwner->releaseProcessLock();
        $this->assertFalse($newOwner->isProcessLocked());
    }

    private function deadProcessId(): int
    {
        $process = proc_open([PHP_BINARY, '-r', 'exit(0);'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $pid = (int) (proc_get_status($process)['pid'] ?? 0);
        proc_close($process);

        $this->assertGreaterThan(0, $pid);

        return $pid;
    }

    public function test_final_lock_is_atomic_and_never_overwritten(): void
    {
        $lock = InstallerLock::fromConfig();

        $this->assertTrue($lock->createFinalLock());
        $this->assertTrue($lock->isFinal());
        $this->assertFalse($lock->createFinalLock());
        $this->assertFalse($lock->acquireProcessLock());
    }

    public function test_final_lock_creation_fails_for_a_blocked_destination(): void
    {
        $lock = InstallerLock::fromConfig();
        mkdir($lock->finalPath());

        $this->assertFalse($lock->createFinalLock());
        $this->assertTrue(is_dir($lock->finalPath()));
    }
}
