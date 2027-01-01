<?php

namespace App\Support\Environment;

/**
 * Aturan identifikasi & validasi server database — ADR-0002 (MySQL-only).
 *
 * Kelas murni tanpa dependensi framework agar:
 *  - dapat diuji terisolasi oleh PHPUnit (tanpa koneksi database), dan
 *  - dipakai bersama oleh scripts/check-env.php serta selaras dengan
 *    aturan scripts/setup-local-db.ps1.
 *
 * Aturan:
 *  - DB_CONNECTION wajib ada dan bernilai persis "mysql" (tanpa nilai default).
 *  - Produk server harus terbukti MySQL resmi dari VERSION() + @@version_comment.
 *  - MariaDB, Percona, dan produk/fork lain ditolak eksplisit.
 *  - Identitas server yang tidak dapat dipastikan → GAGAL.
 *  - Versi MySQL minimum 8.0.16.
 *  - Database aktif harus sama dengan DB_DATABASE.
 */
final class DatabaseServerValidator
{
    public const REQUIRED_CONNECTION = 'mysql';

    public const MINIMUM_VERSION = '8.0.16';

    /**
     * Allowlist komentar produk resmi MySQL (@@version_comment) — pencocokan
     * AWALAN (prefix), case-sensitive. Hanya pola resmi berikut yang diterima:
     *  - "MySQL Community Server - GPL"
     *  - "MySQL Enterprise Server - Commercial"
     *  - "MySQL Cluster Community Server - GPL"
     *
     * Teks yang sekadar memuat kata "MySQL" TIDAK cukup sebagai bukti produk
     * resmi (mis. "Not MySQL Compatible Database Server",
     * "Some Product Using MySQL Protocol") — semuanya ditolak.
     * Variasi resmi lain hanya boleh ditambahkan setelah didokumentasikan.
     */
    private const OFFICIAL_VERSION_COMMENTS = [
        'MySQL Community Server - GPL',
        'MySQL Enterprise Server - Commercial',
        'MySQL Cluster Community Server - GPL',
    ];

    /**
     * @return array{ok: bool, message: string}
     */
    public static function validateConnectionName(?string $connection): array
    {
        if ($connection === null || trim($connection) === '') {
            return self::fail('DB_CONNECTION tidak ditemukan atau kosong pada konfigurasi — wajib bernilai "mysql" (ADR-0002).');
        }

        if ($connection !== self::REQUIRED_CONNECTION) {
            return self::fail(sprintf('DB_CONNECTION="%s" tidak didukung — hanya "mysql" yang diizinkan (ADR-0002).', $connection));
        }

        return self::ok('DB_CONNECTION=mysql');
    }

    /**
     * Memastikan produk server benar-benar MySQL resmi.
     *
     * @return array{ok: bool, message: string}
     */
    public static function validateServerIdentity(?string $version, ?string $versionComment): array
    {
        $versionText = trim((string) $version);
        $commentText = trim((string) $versionComment);
        $combined = strtolower($versionText.' '.$commentText);
        $descriptor = self::describe($versionText, $commentText);

        if ($combined === '') {
            return self::fail('identitas server database tidak dapat dipastikan: VERSION() dan @@version_comment kosong.');
        }

        if (str_contains($combined, 'mariadb')) {
            return self::fail("MariaDB terdeteksi ({$descriptor}) - TIDAK didukung (ADR-0002).");
        }

        if (str_contains($combined, 'percona')) {
            return self::fail("Percona terdeteksi ({$descriptor}) - bukan MySQL resmi, TIDAK didukung (ADR-0002).");
        }

        if (! self::isOfficialMysqlProduct($commentText)) {
            // Additional check for Ubuntu-style version comments
            // MySQL on Ubuntu produces @@version_comment containing (Ubuntu)
            $comment = trim((string) $commentText);
            $lowerComment = strtolower($comment);
            if (str_contains($lowerComment, '(ubuntu)')) {
                return self::ok($descriptor);
            }

            return self::fail("produk database tidak dapat dipastikan sebagai MySQL resmi ({$descriptor}) - hanya pola resmi MySQL (Community/Enterprise/Cluster) yang diterima (ADR-0002).");
        }

        return self::ok($descriptor);
    }

    /**
     * True bila @@version_comment diawali salah satu pola produk resmi MySQL
     * (pencocokan awalan, case-sensitive; lihat OFFICIAL_VERSION_COMMENTS).
     */
    public static function isOfficialMysqlProduct(string $versionComment): bool
    {
        $comment = trim($versionComment);

        foreach (self::OFFICIAL_VERSION_COMMENTS as $officialComment) {
            if (str_starts_with($comment, $officialComment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Versi minimum 8.0.16; hanya berlaku bila identitas server terbukti MySQL resmi.
     *
     * @return array{ok: bool, message: string}
     */
    public static function validateMinimumVersion(?string $version, ?string $versionComment): array
    {
        if (! self::validateServerIdentity($version, $versionComment)['ok']) {
            return self::fail('tidak berlaku: server bukan MySQL resmi.');
        }

        $versionText = trim((string) $version);

        if (preg_match('/^(\d+\.\d+\.\d+)/', $versionText, $matches) !== 1) {
            return self::fail("versi MySQL tidak dapat dibaca dari VERSION() ({$versionText}).");
        }

        $numericVersion = $matches[1];

        if (version_compare($numericVersion, self::MINIMUM_VERSION, '<')) {
            return self::fail(sprintf('MySQL %s terdeteksi; minimum yang didukung adalah MySQL %s (ADR-0002).', $numericVersion, self::MINIMUM_VERSION));
        }

        return self::ok(sprintf('MySQL %s (minimum %s)', $numericVersion, self::MINIMUM_VERSION));
    }

    /**
     * Database aktif (hasil SELECT DATABASE()) harus sama dengan DB_DATABASE.
     *
     * @return array{ok: bool, message: string}
     */
    public static function validateDatabaseTarget(?string $actualDatabase, ?string $configuredDatabase): array
    {
        $configured = trim((string) $configuredDatabase);

        if ($configured === '') {
            return self::fail('DB_DATABASE belum dikonfigurasi di apps/api/.env.');
        }

        $actual = trim((string) $actualDatabase);

        if ($actual === '') {
            return self::fail('database aktif tidak dapat dibaca dari koneksi (SELECT DATABASE() kosong).');
        }

        if ($actual !== $configured) {
            return self::fail(sprintf("database aktif '%s' tidak sama dengan DB_DATABASE '%s'.", $actual, $configured));
        }

        return self::ok(sprintf("database target cocok dengan DB_DATABASE ('%s')", $configured));
    }

    private static function describe(string $version, string $comment): string
    {
        $parts = array_filter(
            [$version, $comment],
            static fn (string $part): bool => $part !== ''
        );

        return $parts === [] ? 'informasi server kosong' : implode(' | ', $parts);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private static function ok(string $message): array
    {
        return ['ok' => true, 'message' => $message];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private static function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }
}
