<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * End-to-end: scripts/check-env.php benar-benar memakai validator
 * App\Support\Environment\DatabaseServerValidator untuk menilai konfigurasi
 * DB_CONNECTION (ADR-0002). Hanya membaca konfigurasi/koneksi — tidak
 * mengubah database apa pun.
 */
class CheckEnvScriptTest extends TestCase
{
    /**
     * @param  array<string, string>  $env
     */
    private function runCheckEnv(array $env = []): Process
    {
        $process = new Process(
            [PHP_BINARY, base_path('../../scripts/check-env.php')],
            base_path('../..'),
            $env,
            null,
            60
        );

        $process->run();

        return $process;
    }

    public function test_check_env_fails_when_db_connection_is_not_mysql(): void
    {
        $process = $this->runCheckEnv(['DB_CONNECTION' => 'sqlite']);
        $output = $process->getOutput().$process->getErrorOutput();

        $this->assertSame(1, $process->getExitCode(), $output);
        $this->assertStringContainsString('[FAIL] DB_CONNECTION', $output);
        $this->assertStringNotContainsString('semua pemeriksaan lulus', $output);
    }

    public function test_check_env_passes_with_mysql_configuration(): void
    {
        $process = $this->runCheckEnv();
        $output = $process->getOutput().$process->getErrorOutput();

        $this->assertSame(0, $process->getExitCode(), $output);
        $this->assertStringContainsString('[OK  ] DB_CONNECTION = mysql', $output);
        $this->assertStringContainsString('semua pemeriksaan lulus', $output);
    }
}
