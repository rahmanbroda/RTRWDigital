<?php

/**
 * RT/RW Digital — Development Environment Check
 *
 * Pemakaian (dari root repository):
 *   php scripts/check-env.php
 *
 * Script ini hanya MEMERIKSA. Tidak membuat database, tidak menjalankan migrasi,
 * dan tidak mengubah konfigurasi sistem.
 *
 * Keputusan database (ADR-0002): proyek HANYA mendukung MySQL 8.0.16+.
 * MariaDB ditolak secara eksplisit. Koneksi wajib ke database yang
 * dikonfigurasi (DB_DATABASE), bukan sekadar terhubung ke server.
 */

declare(strict_types=1);

$rows = [];

$add = static function (string $name, bool $ok, string $detail) use (&$rows): void {
    $rows[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail];
};

/**
 * Menjalankan perintah shell sungguhan dan mengembalikan status + baris pertama keluaran.
 *
 * @return array{ok: bool, output: string}
 */
$run = static function (string $command): array {
    $lines = [];
    $exitCode = 1;
    @exec($command.' 2>&1', $lines, $exitCode);

    $firstLine = '';
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line !== '') {
            $firstLine = $line;
            break;
        }
    }

    return ['ok' => $exitCode === 0 && $firstLine !== '', 'output' => $firstLine];
};

$matchVersion = static function (string $text, string $pattern): ?string {
    return preg_match($pattern, $text, $matches) === 1 ? $matches[1] : null;
};

// 1. PHP minimum
$add('PHP >= 8.3', version_compare(PHP_VERSION, '8.3.0', '>='), PHP_VERSION);

// 2. Composer — benar-benar dijalankan
$composer = $run('composer --version');
$composerDetected = $composer['ok'] && stripos($composer['output'], 'Composer') !== false;
$add('Composer tersedia', $composerDetected, $composer['output'] !== '' ? $composer['output'] : 'perintah composer tidak dapat dijalankan');

// 3. Node.js >= 20.9 — benar-benar dijalankan
$node = $run('node --version');
$nodeVersion = $node['ok'] ? $matchVersion($node['output'], '/v?(\d+\.\d+\.\d+)/') : null;
$add(
    'Node.js >= 20.9',
    $nodeVersion !== null && version_compare($nodeVersion, '20.9.0', '>='),
    $nodeVersion !== null ? $node['output'].' (minimum v20.9)' : ($node['output'] !== '' ? $node['output'] : 'perintah node tidak dapat dijalankan')
);

// 4. npm — benar-benar dijalankan
$npm = $run('npm --version');
$npmVersion = $npm['ok'] ? $matchVersion($npm['output'], '/(\d+\.\d+\.\d+)/') : null;
$add('npm tersedia', $npmVersion !== null, $npmVersion !== null ? 'v'.$npmVersion : ($npm['output'] !== '' ? $npm['output'] : 'perintah npm tidak dapat dijalankan'));

// 5. Git — benar-benar dijalankan
$git = $run('git --version');
$gitDetected = $git['ok'] && stripos($git['output'], 'git version') !== false;
$add('Git tersedia', $gitDetected, $git['output'] !== '' ? $git['output'] : 'perintah git tidak dapat dijalankan');

// 6. Ekstensi PHP yang disyaratkan PRD (SYS-01)
$requiredExtensions = [
    'pdo_mysql', 'mbstring', 'xml', 'curl', 'zip',
    'gd', 'fileinfo', 'openssl', 'bcmath', 'intl',
];
foreach ($requiredExtensions as $extension) {
    $add("Ekstensi PHP: {$extension}", extension_loaded($extension), extension_loaded($extension) ? 'tersedia' : 'TIDAK tersedia');
}

// 7. Direktif php.ini yang disyaratkan installer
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

// 8. Database — MySQL 8.0.16+ saja (ADR-0002), koneksi ke database terkonfigurasi.
// Prioritas kredensial: variabel environment -> apps/api/.env -> default.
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

$engineCheck = 'Database engine: MySQL (bukan MariaDB)';
$versionCheck = 'Database MySQL >= 8.0.16';
$databaseCheck = $dbName !== '' ? "Database '{$dbName}' dapat diakses" : 'Database terkonfigurasi dapat diakses';

if ($dbName === '') {
    $message = 'DB_DATABASE belum dikonfigurasi di apps/api/.env';
    $add($engineCheck, false, $message);
    $add($versionCheck, false, $message);
    $add($databaseCheck, false, $message);
} else {
    try {
        $pdo = new PDO(
            "mysql:host={$dbHost};port={$dbPort};dbname={$dbName}",
            $dbUser,
            $dbPass,
            [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        $serverInfo = $pdo->query('SELECT VERSION() AS version, @@version_comment AS comment')->fetch(PDO::FETCH_ASSOC) ?: [];
        $version = (string) ($serverInfo['version'] ?? '');
        $comment = (string) ($serverInfo['comment'] ?? '');
        $engineText = trim($version.' | '.$comment);

        $isMariaDb = stripos($version, 'MariaDB') !== false || stripos($comment, 'MariaDB') !== false;
        $numericVersion = preg_match('/^(\d+\.\d+\.\d+)/', $version, $versionMatch) === 1 ? $versionMatch[1] : '0.0.0';
        $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

        $add(
            $engineCheck,
            ! $isMariaDb,
            $isMariaDb ? "MariaDB terdeteksi ({$engineText}) - TIDAK didukung (ADR-0002)" : $engineText
        );
        $add(
            $versionCheck,
            ! $isMariaDb && version_compare($numericVersion, '8.0.16', '>='),
            $isMariaDb ? 'tidak berlaku untuk MariaDB' : $numericVersion.' (minimum 8.0.16)'
        );
        $add(
            $databaseCheck,
            $database === $dbName,
            $database === $dbName ? "terhubung sebagai '{$dbUser}'" : "database aktif '{$database}' tidak sama dengan konfigurasi"
        );
    } catch (Throwable $e) {
        $message = 'tidak dapat terhubung: '.$e->getMessage();
        $add($engineCheck, false, $message);
        $add($versionCheck, false, $message);
        $add($databaseCheck, false, $message);
    }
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