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

    public function test_process_lock_cannot_be_acquired_after_installation_completes(): void
    {
        $lock = InstallerLock::fromConfig();
        $this->assertTrue($lock->createFinalLock());

        $other = InstallerLock::fromConfig();
        $this->assertFalse($other->acquireProcessLock());
        $this->assertFileDoesNotExist($other->activePath(), 'No process lock may be left behind after final lock exists');
        $this->assertFalse($other->isProcessLocked());
    }

    public function test_final_lock_appearing_during_acquisition_releases_process_lock(): void
    {
        // Urutan yang disimulasikan pada dua proses anak:
        // 1) proses pengambil-alih melewati pemeriksaan final lock awal
        //    (belum ada final lock) lalu terblokir pada flock saat
        //    membersihkan lock basi yang masih ditahan proses lain;
        // 2) saat masih terblokir, final lock dibuat (instalasi selesai);
        // 3) setelah flock dilepas, proses pengambil-alih memperoleh
        //    process lock dan wajib melepaskannya kembali lalu gagal.
        $directory = $this->directory;
        $activePath = $directory.DIRECTORY_SEPARATOR.'.install.lock';
        $finalPath = $directory.DIRECTORY_SEPARATOR.'.install.lock.final';
        $readyPath = $directory.DIRECTORY_SEPARATOR.'holder.ready';
        $attemptingPath = $directory.DIRECTORY_SEPARATOR.'acquirer.attempting';
        $resultPath = $directory.DIRECTORY_SEPARATOR.'acquirer.result';
        $logPath = $directory.DIRECTORY_SEPARATOR.'children.log';
        $holderScript = $directory.DIRECTORY_SEPARATOR.'holder.php';
        $acquirerScript = $directory.DIRECTORY_SEPARATOR.'acquirer.php';

        file_put_contents($activePath, json_encode([
            'pid' => $this->deadProcessId(),
            'started_at' => time() - 100,
            'owner_token' => str_repeat('a', 64),
        ], JSON_THROW_ON_ERROR));
        touch($activePath, time() - 100);

        file_put_contents($holderScript, sprintf(
            <<<'PHP'
            <?php
            $active = %s;
            $final = %s;
            $ready = %s;
            $attempting = %s;
            $handle = fopen($active, 'r+');
            if ($handle === false) { exit(2); }
            if (! flock($handle, LOCK_EX)) { exit(3); }
            file_put_contents($ready, 'ready');
            $deadline = microtime(true) + 20;
            while (! is_file($attempting) && microtime(true) < $deadline) { usleep(5000); }
            usleep(200000);
            file_put_contents($final, json_encode(['completed_at' => time(), 'owner_token' => 'final-during-acquire']));
            flock($handle, LOCK_UN);
            fclose($handle);
            exit(0);
            PHP,
            var_export($activePath, true),
            var_export($finalPath, true),
            var_export($readyPath, true),
            var_export($attemptingPath, true),
        ));

        file_put_contents($acquirerScript, sprintf(
            <<<'PHP'
            <?php
            $directory = %s;
            $attempting = %s;
            $result = %s;
            $base = %s;
            require $base.'/vendor/autoload.php';
            $app = require $base.'/bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();
            config(['installer.lock_dir' => $directory, 'installer.process_lock_ttl_seconds' => 1]);
            file_put_contents($attempting, 'attempting');
            $lock = new App\Support\Installer\InstallerLock($directory);
            $acquired = $lock->acquireProcessLock();
            file_put_contents($result, $acquired ? 'acquired' : 'rejected');
            exit($acquired ? 42 : 0);
            PHP,
            var_export($directory, true),
            var_export($attemptingPath, true),
            var_export($resultPath, true),
            var_export(base_path(), true),
        ));

        $this->assertNotFalse($this->startChild($holderScript, $logPath));
        $holder = $this->lastChildProcess;
        $acquirer = null;

        try {
            $this->assertTrue(
                $this->waitForFile($readyPath, 15),
                'Holder child did not take the flock. Log: '.(string) @file_get_contents($logPath),
            );

            $this->assertNotFalse($this->startChild($acquirerScript, $logPath));
            $acquirer = $this->lastChildProcess;

            $this->assertSame(0, proc_close($holder), 'Holder child failed. Log: '.(string) @file_get_contents($logPath));
            $holder = null;

            $this->assertSame(
                0,
                proc_close($acquirer),
                'Acquirer must reject the process lock once the final lock exists. Log: '.(string) @file_get_contents($logPath),
            );
            $acquirer = null;
        } finally {
            foreach ([$holder, $acquirer] as $process) {
                if (is_resource($process)) {
                    $status = proc_get_status($process);

                    if ($status['running'] ?? false) {
                        proc_terminate($process);
                    }

                    proc_close($process);
                }
            }
        }

        $this->assertFileExists($finalPath);
        $this->assertSame('rejected', (string) file_get_contents($resultPath));
        $this->assertFileDoesNotExist(
            $activePath,
            'Process lock acquired before the recheck must be released when the final lock appears.',
        );

        $afterFinal = InstallerLock::fromConfig();
        $this->assertFalse($afterFinal->acquireProcessLock());
        $this->assertFileDoesNotExist($afterFinal->activePath());
    }

    /** @var resource|null */
    private $lastChildProcess = null;

    /**
     * @return resource|false
     */
    private function startChild(string $script, string $logPath)
    {
        $process = proc_open(
            [PHP_BINARY, $script],
            [0 => ['pipe', 'r'], 1 => ['file', $logPath, 'a'], 2 => ['file', $logPath, 'a']],
            $pipes,
        );

        $this->lastChildProcess = is_resource($process) ? $process : null;

        return $process;
    }

    private function waitForFile(string $path, int $timeoutSeconds): bool
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            if (is_file($path)) {
                return true;
            }

            usleep(10000);
        }

        return is_file($path);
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
