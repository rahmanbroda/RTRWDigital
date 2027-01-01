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

        touch($lock->activePath(), time() - 2000);

        $recovery = InstallerLock::fromConfig();
        $this->assertFalse($recovery->isProcessLocked());
        $this->assertTrue($recovery->acquireProcessLock());
    }

    public function test_expired_lock_owner_cannot_release_a_replacement_lock(): void
    {
        config(['installer.process_lock_ttl_seconds' => 1]);

        $previousOwner = InstallerLock::fromConfig();
        $this->assertTrue($previousOwner->acquireProcessLock());
        touch($previousOwner->activePath(), time() - 10);

        $newOwner = InstallerLock::fromConfig();
        $this->assertTrue($newOwner->acquireProcessLock());

        $previousOwner->releaseProcessLock();

        $this->assertTrue($newOwner->isProcessLocked());

        $newOwner->releaseProcessLock();
        $this->assertFalse($newOwner->isProcessLocked());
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
