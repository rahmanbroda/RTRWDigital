# ============================================================================
# RT/RW Digital — Setup database lokal MySQL 8 (development)
#
# Pemakaian (dari root repo):
#   powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup-local-db.ps1
#
# Yang dilakukan script ini:
#   1. Meminta password root MySQL 8 (input tersembunyi, tidak disimpan ke disk).
#   2. Sebelum membuat/mengubah apa pun, memeriksa identitas server:
#      hanya MySQL resmi (VERSION() + @@version_comment) versi >= 8.0.16;
#      MariaDB, Percona, produk/fork lain, atau identitas tak jelas DITOLAK
#      (exit 1) — aturan sama dengan scripts/check-env.php (DatabaseServerValidator, ADR-0002).
#   3. Membuat database `rt_rw_digital` dan `rt_rw_digital_test` (utf8mb4) bila belum ada.
#   4. Membuat/menyetel user 'rt_rw_digital'@'localhost' dengan password acak kuat
#      (hanya diberi akses ke database rt_rw_digital dan rt_rw_digital_test).
#   5. Menulis DB_USERNAME/DB_PASSWORD ke apps/api/.env (file ini TIDAK di-commit).
#   6. Memverifikasi dengan `php scripts/check-env.php`.
#
# Script ini idempotent: aman dijalankan ulang (database & user tidak dihapus).
# ============================================================================
$ErrorActionPreference = 'Stop'

# 1. Cari mysql.exe (PATH atau folder instalasi MySQL di Program Files)
$mysql = $null
$cmd = Get-Command 'mysql' -ErrorAction SilentlyContinue
if ($cmd) { $mysql = $cmd.Source }
if (-not $mysql) {
    $found = Get-ChildItem 'C:\Program Files\MySQL' -Recurse -Filter 'mysql.exe' -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending | Select-Object -First 1
    if ($found) { $mysql = $found.FullName }
}
if (-not $mysql) {
    Write-Host "mysql.exe tidak ditemukan. Pastikan MySQL 8.4 terpasang, atau tambahkan folder bin MySQL ke PATH." -ForegroundColor Red
    exit 1
}
Write-Host "mysql client : $mysql"

# 2. Password root (tersembunyi)
$secure = Read-Host "Masukkan password root MySQL 8.4" -AsSecureString
$bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
$rootPwd = [Runtime.InteropServices.Marshal]::PtrToStringAuto($bstr)
[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
if ([string]::IsNullOrEmpty($rootPwd)) {
    Write-Host "Password root kosong tidak didukung script ini." -ForegroundColor Red
    exit 1
}

function Invoke-MysqlRoot([string]$sql) {
    $env:MYSQL_PWD = $rootPwd
    try {
        $output = & $mysql -u root --default-character-set=utf8mb4 -N -B -e $sql 2>&1
        if ($LASTEXITCODE -ne 0) { throw ($output -join [Environment]::NewLine) }
        return $output
    }
    finally {
        Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    }
}

# 3. Uji koneksi root + validasi engine & versi SEBELUM mengubah apa pun.
#    Keputusan database (ADR-0002): hanya MySQL 8.0.16+; MariaDB ditolak.
try {
    $info = (Invoke-MysqlRoot 'SELECT VERSION(), @@version_comment;') | Select-Object -First 1
}
catch {
    Write-Host "Gagal terhubung sebagai root: $_" -ForegroundColor Red
    Write-Host "Pastikan service MySQL berjalan dan password benar."
    exit 1
}
$infoParts = @($info -split "`t")
$serverVersion = ''
if ($infoParts.Count -ge 1) { $serverVersion = $infoParts[0].Trim() }
$versionComment = ''
if ($infoParts.Count -ge 2) { $versionComment = $infoParts[1].Trim() }

# Aturan identik dengan App\Support\Environment\DatabaseServerValidator (check-env.php).
$combinedInfo = ("$serverVersion $versionComment").ToLower()
if ($combinedInfo.Trim() -eq '') {
    Write-Host "DITOLAK: identitas server database kosong (VERSION()/@@version_comment)." -ForegroundColor Red
    exit 1
}
if ($combinedInfo -match 'mariadb') {
    Write-Host "DITOLAK: MariaDB terdeteksi ($serverVersion | $versionComment) - TIDAK didukung (ADR-0002)." -ForegroundColor Red
    Write-Host "Proyek RT/RW Digital hanya mendukung MySQL resmi 8.0.16+ (lihat docs/decisions/ADR-0002-MYSQL-ONLY.md)."
    exit 1
}
if ($combinedInfo -match 'percona') {
    Write-Host "DITOLAK: Percona terdeteksi ($serverVersion | $versionComment) - bukan MySQL resmi (ADR-0002)." -ForegroundColor Red
    Write-Host "Proyek RT/RW Digital hanya mendukung MySQL resmi 8.0.16+ (lihat docs/decisions/ADR-0002-MYSQL-ONLY.md)."
    exit 1
}
# Allowlist komentar produk resmi MySQL (pencocokan AWALAN, case-sensitive) —
# aturan sama dengan App\Support\Environment\DatabaseServerValidator.
$officialVersionComments = @(
    'MySQL Community Server - GPL',
    'MySQL Enterprise Server - Commercial',
    'MySQL Cluster Community Server - GPL'
)
$isOfficialMysql = $false
foreach ($officialComment in $officialVersionComments) {
    if ($versionComment.StartsWith($officialComment, [System.StringComparison]::Ordinal)) {
        $isOfficialMysql = $true
        break
    }
}
# Teks yang sekadar memuat kata "MySQL" tidak cukup (mis. "Not MySQL Compatible Database Server").
if (-not $isOfficialMysql) {
    Write-Host "DITOLAK: produk database tidak dapat dipastikan sebagai MySQL resmi (@@version_comment: '$versionComment')." -ForegroundColor Red
    Write-Host "Hanya pola resmi MySQL (Community/Enterprise/Cluster) 8.0.16+ yang didukung (ADR-0002)."
    exit 1
}
if ($serverVersion -notmatch '^([0-9]+\.[0-9]+\.[0-9]+)') {
    Write-Host "DITOLAK: versi server database tidak dapat dibaca ($serverVersion)." -ForegroundColor Red
    exit 1
}
$numericVersion = $Matches[1]
if ([version]$numericVersion -lt [version]'8.0.16') {
    Write-Host "DITOLAK: MySQL $numericVersion terdeteksi; minimum yang didukung adalah MySQL 8.0.16 (ADR-0002)." -ForegroundColor Red
    exit 1
}
Write-Host "Server database     : MySQL resmi $numericVersion ($versionComment) - memenuhi syarat"

# 4. Password acak untuk user aplikasi (huruf+angka, 32 karakter)
$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
$bytes = New-Object byte[] 32
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
$rng.GetBytes($bytes)
$appPwd = -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })

# 5. Buat database + user aplikasi (idempotent)
$sql = @"
CREATE DATABASE IF NOT EXISTS rt_rw_digital CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS rt_rw_digital_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'rt_rw_digital'@'localhost' IDENTIFIED BY '$appPwd';
ALTER USER 'rt_rw_digital'@'localhost' IDENTIFIED BY '$appPwd';
GRANT ALL PRIVILEGES ON rt_rw_digital.* TO 'rt_rw_digital'@'localhost';
GRANT ALL PRIVILEGES ON rt_rw_digital_test.* TO 'rt_rw_digital'@'localhost';
FLUSH PRIVILEGES;
"@
try {
    Invoke-MysqlRoot $sql | Out-Null
    Write-Host "Database 'rt_rw_digital' + 'rt_rw_digital_test' dan user 'rt_rw_digital'@'localhost' siap (password acak, tidak ditampilkan)."
}
catch {
    Write-Host "Gagal membuat database/user: $_" -ForegroundColor Red
    exit 1
}

# 6. Tulis kredensial ke apps/api/.env (bukan ke source code / file yang di-commit)
$repoRoot = Split-Path $PSScriptRoot -Parent
$envPath = Join-Path $repoRoot 'apps\api\.env'
$examplePath = Join-Path $repoRoot 'apps\api\.env.example'
if (-not (Test-Path $envPath)) {
    Copy-Item -LiteralPath $examplePath -Destination $envPath
    Write-Host "apps/api/.env dibuat dari .env.example. Jalankan 'php artisan key:generate' bila APP_KEY kosong."
}

$content = [System.IO.File]::ReadAllText($envPath)
function Set-EnvValue([string]$text, [string]$key, [string]$value) {
    $pattern = "(?m)^$key=.*$"
    if ([regex]::IsMatch($text, $pattern)) {
        return [regex]::Replace($text, $pattern, { param($m) "$key=$value" })
    }
    return $text.TrimEnd() + "`n$key=$value`n"
}
$content = Set-EnvValue $content 'DB_CONNECTION' 'mysql'
$content = Set-EnvValue $content 'DB_HOST' '127.0.0.1'
$content = Set-EnvValue $content 'DB_PORT' '3306'
$content = Set-EnvValue $content 'DB_DATABASE' 'rt_rw_digital'
$content = Set-EnvValue $content 'DB_USERNAME' 'rt_rw_digital'
$content = Set-EnvValue $content 'DB_PASSWORD' $appPwd
[System.IO.File]::WriteAllText($envPath, $content, (New-Object System.Text.UTF8Encoding($false)))
Write-Host "apps/api/.env diperbarui (DB_USERNAME=rt_rw_digital, DB_PASSWORD=<acak 32 karakter>)."

# 7. Verifikasi environment
Push-Location $repoRoot
php scripts/check-env.php
$exitCode = $LASTEXITCODE
Pop-Location

if ($exitCode -eq 0) {
    Write-Host ""
    Write-Host "Environment SIAP. Langkah berikutnya (opsional, untuk menguji koneksi):" -ForegroundColor Green
    Write-Host "  cd apps/api; php artisan migrate"
}
else {
    Write-Host ""
    Write-Host "Masih ada pemeriksaan yang gagal - lihat output di atas." -ForegroundColor Yellow
    exit 1
}
