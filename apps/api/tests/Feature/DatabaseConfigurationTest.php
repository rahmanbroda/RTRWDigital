<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Penjaga keputusan database (ADR-0002 MySQL-only) pada lingkungan testing:
 * - koneksi default wajib `mysql`;
 * - PHPUnit wajib memakai database uji terpisah `rt_rw_digital_test`,
 *   bukan database pengembangan `rt_rw_digital`.
 */
class DatabaseConfigurationTest extends TestCase
{
    public function test_default_database_connection_is_mysql(): void
    {
        $this->assertSame('mysql', config('database.default'));
    }

    public function test_testing_uses_dedicated_mysql_test_database(): void
    {
        $this->assertSame('rt_rw_digital_test', config('database.connections.mysql.database'));
    }
}
