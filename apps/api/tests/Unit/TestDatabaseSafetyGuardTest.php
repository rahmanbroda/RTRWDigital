<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestDatabaseSafetyGuard;

/**
 * Unit test logika preflight database safety guard (tanpa koneksi database):
 * seluruh skenario positif & negatif diuji pada kelas validator sebenarnya,
 * bukan dengan memeriksa teks kode.
 */
class TestDatabaseSafetyGuardTest extends TestCase
{
    public function test_safe_testing_configuration_and_actual_connection_are_accepted(): void
    {
        $this->expectNotToPerformAssertions();

        TestDatabaseSafetyGuard::assertConfigurationIsSafe($this->safeConfig(), 'testing');
        TestDatabaseSafetyGuard::assertActualConnectionIsSafe('mysql', 'rt_rw_digital_test');
    }

    public function test_development_database_is_rejected(): void
    {
        $config = $this->safeConfig();
        $config['connections']['mysql']['database'] = 'rt_rw_digital';

        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertConfigurationIsSafe($config, 'testing'),
            ['DEVELOPMENT', 'rt_rw_digital', 'tidak ada fallback otomatis']
        );
    }

    public function test_sqlite_default_connection_is_rejected(): void
    {
        $config = $this->safeConfig();
        $config['default'] = 'sqlite';

        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertConfigurationIsSafe($config, 'testing'),
            ["database.default harus 'mysql'"]
        );
    }

    public function test_non_mysql_mysql_driver_configuration_is_rejected(): void
    {
        $config = $this->safeConfig();
        $config['connections']['mysql']['driver'] = 'sqlite';

        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertConfigurationIsSafe($config, 'testing'),
            ["database.connections.mysql.driver harus 'mysql'"]
        );
    }

    public function test_empty_database_target_is_rejected(): void
    {
        $config = $this->safeConfig();
        $config['connections']['mysql']['database'] = '';

        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertConfigurationIsSafe($config, 'testing'),
            ["database.connections.mysql.database harus persis 'rt_rw_digital_test'"]
        );
    }

    public function test_other_database_target_is_rejected(): void
    {
        $config = $this->safeConfig();
        $config['connections']['mysql']['database'] = 'some_other_database';

        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertConfigurationIsSafe($config, 'testing'),
            ['some_other_database']
        );
    }

    public function test_db_url_is_rejected_and_its_value_never_leaked(): void
    {
        $config = $this->safeConfig();
        $config['connections']['mysql']['url'] = 'mysql://user:SuperSecret123@127.0.0.1/rt_rw_digital';

        $message = $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertConfigurationIsSafe($config, 'testing'),
            ['DB_URL', 'harus kosong']
        );

        $this->assertStringNotContainsString('SuperSecret123', $message, 'Pesan kegagalan tidak boleh memuat nilai URL/credential.');
        $this->assertStringNotContainsString('mysql://', $message, 'Pesan kegagalan tidak boleh memuat nilai URL.');
    }

    public function test_non_testing_app_environment_is_rejected(): void
    {
        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertConfigurationIsSafe($this->safeConfig(), 'production'),
            ["APP_ENV harus 'testing'"]
        );
    }

    public function test_actual_non_mysql_driver_is_rejected(): void
    {
        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertActualConnectionIsSafe('sqlite', ''),
            ['driver koneksi aktual harus']
        );
    }

    public function test_actual_development_database_is_rejected(): void
    {
        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertActualConnectionIsSafe('mysql', 'rt_rw_digital'),
            ['DEVELOPMENT', 'SELECT DATABASE()']
        );
    }

    public function test_actual_empty_database_is_rejected(): void
    {
        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertActualConnectionIsSafe('mysql', ''),
            ['kosong']
        );
    }

    public function test_actual_other_database_is_rejected(): void
    {
        $this->assertRejected(
            fn () => TestDatabaseSafetyGuard::assertActualConnectionIsSafe('mysql', 'other_db'),
            ['other_db']
        );
    }

    public function test_failure_message_always_carries_safety_prefix(): void
    {
        $message = TestDatabaseSafetyGuard::failureMessage(['contoh kegagalan']);

        $this->assertStringContainsString('PREFLIGHT DATABASE SAFETY GAGAL', $message);
        $this->assertStringContainsString('keselamatan database', $message);
        $this->assertStringContainsString('tidak ada migration/refresh/DDL dijalankan', $message);
    }

    /**
     * @param  list<string>  $expectedMessageParts
     */
    private function assertRejected(callable $callback, array $expectedMessageParts): string
    {
        try {
            $callback();
        } catch (RuntimeException $e) {
            $message = $e->getMessage();

            $this->assertStringContainsString('PREFLIGHT DATABASE SAFETY GAGAL', $message);
            foreach ($expectedMessageParts as $part) {
                $this->assertStringContainsString($part, $message);
            }

            return $message;
        }

        $this->fail('Guard seharusnya menolak konfigurasi/koneksi ini.');
    }

    /**
     * @return array<string, mixed>
     */
    private function safeConfig(): array
    {
        return [
            'default' => 'mysql',
            'connections' => [
                'mysql' => [
                    'driver' => 'mysql',
                    'url' => null,
                    'database' => 'rt_rw_digital_test',
                ],
            ],
        ];
    }
}
