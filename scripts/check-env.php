<?php

/**
 * RT/RW Digital — Development Environment Check
 *
 * Pemakaian (dari root repository):
 *   php scripts/check-env.php
 *
 * Script ini hanya MEMERIKSA. Tidak membuat database, tidak menjalankan migrasi,
 * dan tidak mengubah konfigurasi sistem. Hasil DB bersifat informatif.
 */

declare(strict_types=1);

$rows = [];

$add = static function (string $name, bool $ok, string $detail) use (&$rows): void {
    $rows[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail];
};

// 1. Runtime minimum
$add('PHP >= 8.3', version_compare(PHP_VERSION, '8.3.0', '>='), PHP_VERSION);
$add('Composer tersedia', trim((string) shell_exec('composer --version 2>&1')) !== '' && str_contains((string) shell_exec('composer --version 2>&1'), 'Composer'), trim((string) shell_exec('composer --version 2>&1')));
$add('Node.js tersedia', true, trim((string) shell_exec('node --version 2>&1')));
$add('npm tersedia', true, trim((string) shell_exec('npm --version 2>&1')));
$add('Git tersedia', true, trim((string) shell_exec('git --version 2>&1')));

// 2. Ekstensi PHP yang disyaratkan PRD (SYS-01)
$requiredExtensions = [
    'pdo_mysql', 'mbstring', 'xml', 'curl', 'zip',
    'gd', 'fileinfo', 'openssl', 'bcmath', 'intl',
];
foreach ($requiredExtensions as $extension) {
    $add("Ekstensi PHP: {$extension}", extension_loaded($extension), extension_loaded($extension) ? 'tersedia' : 'TIDAK tersedia');
}

// 3. Direktif php.ini yang disyaratkan installer (informasi)
$toBytes = static function (string $value): int {
    $value = trim($value);
    $unit = strtolower(substr($value, -1));
    $number = (int) $value;

    return match ($unit) {
        'g' => $number * 1024 ** 3,
        'm' => $number * 1024 ** 2,
        'k' => $number * 1024,
        default => $number,
    };
};

$memoryLimit = (string) ini_get('memory_limit');
$uploadMax = (string) ini_get('upload_max_filesize');
$postMax = (string) ini_get('post_max_size');
$add('memory_limit >= 256M', $toBytes($memoryLimit) >= 256 * 1024 ** 2, $memoryLimit);
$add('upload_max_filesize >= 10M', $toBytes($uploadMax) >= 10 * 1024 ** 2, $uploadMax);
$add('post_max_size >= 10M', $toBytes($postMax) >= 10 * 1024 ** 2, $postMax);

// 4. Koneksi database lokal (informatif, read-only)
$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbUser = getenv('DB_USERNAME') ?: 'root';
$dbPass = getenv('DB_PASSWORD') ?: '';
try {
    $pdo = new PDO("mysql:host={$dbHost};port={$dbPort}", $dbUser, $dbPass, [
        PDO::ATTR_TIMEOUT => 3,
    ]);
    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $isMysql8 = str_contains($version, 'MySQL') && version_compare(preg_replace('/^.*?(\d+\.\d+\.\d+).*$/', '$1', $version), '8.0.16', '>=');
    $isMariaDb106 = str_contains($version, 'MariaDB') && version_compare(preg_replace('/^.*?(\d+\.\d+\.\d+).*$/', '$1', $version), '10.6.0', '>=');
    $add('Database server >= MySQL 8.0.16 / MariaDB 10.6', $isMysql8 || $isMariaDb106, $version);
} catch (Throwable $e) {
    $add('Database server >= MySQL 8.0.16 / MariaDB 10.6', false, 'tidak dapat terhubung: '.$e->getMessage());
}

// Output
$failed = 0;
foreach ($rows as $row) {
    $status = $row['ok'] ? 'OK  ' : 'FAIL';
    if (! $row['ok']) {
        $failed++;
    }
    printf("[%s] %-46s %s\n", $status, $row['name'], $row['detail']);
}

echo PHP_EOL.'Ringkasan: '.($failed === 0 ? 'semua pemeriksaan lulus.' : "{$failed} pemeriksaan gagal.").PHP_EOL;

exit($failed === 0 ? 0 : 1);
