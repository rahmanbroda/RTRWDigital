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
// Prioritas kredensial: variabel environment → apps/api/.env → default.
$envFile = dirname(__DIR__).'/apps/api/.env';
$dotenv = [];
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $dotenv[trim($key)] = trim($value, " \t\"'");
    }
}
$get = static function (string $key, string $default) use ($dotenv): string {
    $env = getenv($key);

    return $env !== false ? (string) $env : ($dotenv[$key] ?? $default);
};
$dbHost = $get('DB_HOST', '127.0.0.1');
$dbPort = $get('DB_PORT', '3306');
$dbUser = $get('DB_USERNAME', 'root');
$dbPass = $get('DB_PASSWORD', '');
$dbName = $get('DB_DATABASE', '');
$dsn = "mysql:host={$dbHost};port={$dbPort}".($dbName !== '' ? ";dbname={$dbName}" : '');
try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_TIMEOUT => 3,
    ]);
    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $numericVersion = (string) preg_replace('/^([0-9]+\.[0-9]+\.[0-9]+).*/', '$1', $version);
    $isMariaDb = stripos($version, 'MariaDB') !== false;
    // MySQL VERSION() mengembalikan "8.4.13" (tanpa kata "MySQL"), jadi deteksi
    // dilakukan dengan menyingkirkan MariaDB lalu membandingkan versi numerik.
    $isMysql8 = ! $isMariaDb && version_compare($numericVersion, '8.0.16', '>=');
    $isMariaDb106 = $isMariaDb && version_compare($numericVersion, '10.6.0', '>=');
    $detail = $version.($dbName !== '' ? " | database '{$dbName}' terhubung sebagai '{$dbUser}'" : " | koneksi '{$dbUser}'");
    $add('Database server >= MySQL 8.0.16 / MariaDB 10.6', $isMysql8 || $isMariaDb106, $detail);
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
