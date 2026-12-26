<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\TestDatabaseSafetyGuard;
use Tests\Support\Testing\TraitBootstrapProbe;
use Tests\TestCase;

/**
 * Membuktikan mekanisme preflight database safety guard pada Tests\TestCase:
 *  - guard dieksekusi SEBELUM parent::setUpTraits() / RefreshDatabase;
 *  - lingkungan testing saat ini lolos preflight dan memakai rt_rw_digital_test;
 *  - phpunit.xml memaksa env DB_CONNECTION/DB_DATABASE/DB_URL/APP_ENV.
 */
class DatabaseSafetyGuardTest extends TestCase
{
    public function test_preflight_guard_blocks_refresh_database_before_trait_bootstrap(): void
    {
        TraitBootstrapProbe::$bootstrapped = false;

        $probe = new class('probe') extends TestCase
        {
            use RefreshDatabase;
            use TraitBootstrapProbe;

            /**
             * @return array<class-string, int>
             */
            public function runSetUpTraits(): array
            {
                return $this->setUpTraits();
            }
        };

        $originalDatabase = config('database.connections.mysql.database');
        config(['database.connections.mysql.database' => TestDatabaseSafetyGuard::DEVELOPMENT_DATABASE]);

        try {
            $probe->runSetUpTraits();
            $this->fail('Preflight seharusnya menghentikan test sebelum RefreshDatabase di-boot.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('PREFLIGHT DATABASE SAFETY GAGAL', $e->getMessage());
            $this->assertStringContainsString('DEVELOPMENT', $e->getMessage());
        } finally {
            config(['database.connections.mysql.database' => $originalDatabase]);
        }

        // Bukti urutan: parent::setUpTraits() tidak pernah dieksekusi, sehingga
        // initializer trait (termasuk RefreshDatabase::refreshDatabase yang menjalankan
        // migrate:fresh) tidak berjalan — tidak ada migration/DDL apa pun.
        $this->assertFalse(
            TraitBootstrapProbe::$bootstrapped,
            'parent::setUpTraits() tidak boleh berjalan ketika preflight gagal (RefreshDatabase/DDL dilarang dieksekusi).'
        );
        $this->assertSame('rt_rw_digital_test', config('database.connections.mysql.database'), 'Konfigurasi database harus dipulihkan setelah simulasi.');
    }

    public function test_current_environment_passes_preflight_and_connects_to_test_database(): void
    {
        TestDatabaseSafetyGuard::assertConfigurationIsSafe((array) config('database'), app()->environment());

        $connection = DB::connection('mysql');
        $driver = $connection->getDriverName();
        $actualDatabase = (string) ($connection->selectOne('SELECT DATABASE() AS db')->db ?? '');

        TestDatabaseSafetyGuard::assertActualConnectionIsSafe($driver, $actualDatabase);

        $this->assertSame('mysql', $driver);
        $this->assertSame('rt_rw_digital_test', $actualDatabase);
        $this->assertNotSame('rt_rw_digital', $actualDatabase);
    }

    public function test_phpunit_environment_variables_are_forced(): void
    {
        $xml = simplexml_load_file(base_path('phpunit.xml'));
        $this->assertNotFalse($xml, 'phpunit.xml harus dapat dibaca.');

        $envs = [];
        foreach ($xml->php->env as $env) {
            $envs[(string) $env['name']] = [
                'value' => (string) $env['value'],
                'force' => (string) $env['force'],
            ];
        }

        $expected = [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => 'rt_rw_digital_test',
            'DB_URL' => '',
        ];

        foreach ($expected as $name => $value) {
            $this->assertArrayHasKey($name, $envs, "Env {$name} harus ada di phpunit.xml.");
            $this->assertSame($value, $envs[$name]['value'], "Nilai {$name} di phpunit.xml tidak sesuai.");
            $this->assertSame('true', $envs[$name]['force'], "Env {$name} di phpunit.xml harus force=\"true\".");
        }

        // PHPUnit force="true" hanya meng-override putenv + $_ENV; $_SERVER (yang
        // dibaca lebih dulu oleh Env Laravel, terutama di Windows) harus dipaksa
        // lewat pasangan <server> agar env eksternal tidak dapat mengganti target.
        $servers = [];
        foreach ($xml->php->server as $server) {
            $servers[(string) $server['name']] = (string) $server['value'];
        }

        foreach ($expected as $name => $value) {
            $this->assertArrayHasKey($name, $servers, "Env {$name} harus ada juga sebagai <server> (override \$_SERVER).");
            $this->assertSame($value, $servers[$name], "Nilai <server> {$name} di phpunit.xml tidak sesuai.");
        }
    }
}
