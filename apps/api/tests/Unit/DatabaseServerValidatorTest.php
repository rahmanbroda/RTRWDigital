<?php

namespace Tests\Unit;

use App\Support\Environment\DatabaseServerValidator;
use PHPUnit\Framework\TestCase;

/**
 * Automated regression test untuk aturan identifikasi & validasi server
 * database (ADR-0002 MySQL-only). Menguji logika validator yang sama dengan
 * yang dipakai scripts/check-env.php — tanpa menyentuh database development.
 */
class DatabaseServerValidatorTest extends TestCase
{
    public function test_valid_mysql_8_4_passes_all_database_checks(): void
    {
        $this->assertTrue(DatabaseServerValidator::validateConnectionName('mysql')['ok']);
        $this->assertTrue(DatabaseServerValidator::validateServerIdentity('8.4.13', 'MySQL Community Server - GPL')['ok']);
        $this->assertTrue(DatabaseServerValidator::validateMinimumVersion('8.4.13', 'MySQL Community Server - GPL')['ok']);
        $this->assertTrue(DatabaseServerValidator::validateDatabaseTarget('rt_rw_digital', 'rt_rw_digital')['ok']);
    }

    public function test_connection_name_sqlite_is_rejected(): void
    {
        $result = DatabaseServerValidator::validateConnectionName('sqlite');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('sqlite', $result['message']);
    }

    public function test_connection_name_mariadb_is_rejected(): void
    {
        $this->assertFalse(DatabaseServerValidator::validateConnectionName('mariadb')['ok']);
    }

    public function test_connection_name_empty_or_missing_is_rejected(): void
    {
        $this->assertFalse(DatabaseServerValidator::validateConnectionName('')['ok']);
        $this->assertFalse(DatabaseServerValidator::validateConnectionName(null)['ok']);
        // Harus persis huruf kecil "mysql" — tanpa default & tanpa normalisasi.
        $this->assertFalse(DatabaseServerValidator::validateConnectionName('MySQL')['ok']);
        $this->assertFalse(DatabaseServerValidator::validateConnectionName('pgsql')['ok']);
    }

    public function test_mariadb_server_is_rejected(): void
    {
        $result = DatabaseServerValidator::validateServerIdentity('10.6.14-MariaDB', 'mariadb.org binary distribution');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('MariaDB', $result['message']);

        // Versi MariaDB yang tinggi pun tetap ditolak (bukan MySQL).
        $this->assertFalse(DatabaseServerValidator::validateMinimumVersion('10.6.14-MariaDB', 'mariadb.org binary distribution')['ok']);
    }

    public function test_mysql_8_0_15_is_rejected(): void
    {
        $result = DatabaseServerValidator::validateMinimumVersion('8.0.15', 'MySQL Community Server - GPL');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('8.0.16', $result['message']);
    }

    public function test_mysql_8_0_16_is_accepted(): void
    {
        $this->assertTrue(DatabaseServerValidator::validateMinimumVersion('8.0.16', 'MySQL Community Server - GPL')['ok']);
    }

    public function test_mysql_8_4_is_accepted(): void
    {
        $this->assertTrue(DatabaseServerValidator::validateMinimumVersion('8.4.13', 'MySQL Community Server - GPL')['ok']);
        $this->assertTrue(DatabaseServerValidator::validateMinimumVersion('8.4.0', 'MySQL Community Server - GPL')['ok']);
    }

    public function test_percona_is_rejected(): void
    {
        $result = DatabaseServerValidator::validateServerIdentity('8.0.35-27', 'Percona Server (GPL), Release 27, Revision 2b8b1e2');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Percona', $result['message']);
        $this->assertFalse(DatabaseServerValidator::validateMinimumVersion('8.0.35-27', 'Percona Server (GPL)')['ok']);
    }

    public function test_unknowable_server_identity_is_rejected(): void
    {
        $this->assertFalse(DatabaseServerValidator::validateServerIdentity('8.0.36', '')['ok']);
        $this->assertFalse(DatabaseServerValidator::validateServerIdentity('8.0.36', 'Some Unknown Database Engine')['ok']);
        $this->assertFalse(DatabaseServerValidator::validateServerIdentity('', '')['ok']);
        $this->assertFalse(DatabaseServerValidator::validateServerIdentity(null, null)['ok']);
        $this->assertFalse(DatabaseServerValidator::validateMinimumVersion('8.0.36', 'Some Unknown Database Engine')['ok']);
    }

    public function test_database_target_mismatch_is_rejected(): void
    {
        $result = DatabaseServerValidator::validateDatabaseTarget('other_db', 'rt_rw_digital');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('tidak sama', $result['message']);
        $this->assertFalse(DatabaseServerValidator::validateDatabaseTarget('rt_rw_digital', '')['ok']);
        $this->assertFalse(DatabaseServerValidator::validateDatabaseTarget('', 'rt_rw_digital')['ok']);
    }

    public function test_official_mysql_version_comments_are_accepted(): void
    {
        $officialComments = [
            'MySQL Community Server - GPL',
            'MySQL Enterprise Server - Commercial',
            'MySQL Cluster Community Server - GPL',
        ];

        foreach ($officialComments as $comment) {
            $identity = DatabaseServerValidator::validateServerIdentity('8.4.13', $comment);
            $this->assertTrue($identity['ok'], "Komentar resmi harus diterima: {$comment}");
            $this->assertTrue(DatabaseServerValidator::validateMinimumVersion('8.4.13', $comment)['ok']);
            $this->assertTrue(DatabaseServerValidator::isOfficialMysqlProduct($comment));
        }
    }

    public function test_official_version_comment_prefix_match_is_allowed(): void
    {
        $this->assertTrue(
            DatabaseServerValidator::validateServerIdentity('8.4.13', 'MySQL Community Server - GPL (distribution build 2026)')['ok']
        );
    }

    public function test_version_comment_merely_containing_mysql_word_is_rejected(): void
    {
        $fakeComments = [
            'Not MySQL Compatible Database Server',
            'Some Product Using MySQL Protocol',
            'Unknown Database Engine',
        ];

        foreach ($fakeComments as $comment) {
            $identity = DatabaseServerValidator::validateServerIdentity('8.4.13', $comment);
            $this->assertFalse($identity['ok'], "Komentar non-resmi harus ditolak: {$comment}");
            $this->assertFalse(DatabaseServerValidator::validateMinimumVersion('8.4.13', $comment)['ok']);
            $this->assertFalse(DatabaseServerValidator::isOfficialMysqlProduct($comment));
        }
    }

    public function test_official_identity_match_is_case_sensitive(): void
    {
        $this->assertFalse(DatabaseServerValidator::validateServerIdentity('8.4.13', 'mysql community server - gpl')['ok']);
        $this->assertFalse(DatabaseServerValidator::validateServerIdentity('8.4.13', 'MYSQL ENTERPRISE SERVER - COMMERCIAL')['ok']);
    }

    public function test_mariadb_and_percona_version_comments_are_rejected(): void
    {
        $this->assertFalse(DatabaseServerValidator::validateServerIdentity('8.0.35', 'MariaDB Server')['ok']);
        $this->assertFalse(DatabaseServerValidator::validateServerIdentity('8.0.35', 'Percona Server (GPL), Release 27')['ok']);
        $this->assertFalse(DatabaseServerValidator::isOfficialMysqlProduct('MariaDB Server'));
        $this->assertFalse(DatabaseServerValidator::isOfficialMysqlProduct('Percona Server (GPL), Release 27'));
    }
}
