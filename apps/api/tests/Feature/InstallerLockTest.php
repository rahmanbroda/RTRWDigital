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
                @unlink($this->directory.DIRECTORY_SEPARATOR.$item);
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

    public function test_final_lock_is_atomic_and_never_overwritten(): void
    {
        $lock = InstallerLock::fromConfig();

        $this->assertTrue($lock->createFinalLock());
        $this->assertTrue($lock->isFinal());
        $this->assertFalse($lock->createFinalLock());
        $this->assertFalse($lock->acquireProcessLock());
    }
}
