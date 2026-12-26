# ============================================================================
# RT/RW Digital — Setup database lokal MySQL 8 (development)
#
# Pemakaian (dari root repo):
#   powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup-local-db.ps1
#
# Yang dilakukan script ini:
#   1. Meminta password root MySQL 8 (input tersembunyi, tidak disimpan ke disk).
#   2. Membuat database `rt_rw_digital` (utf8mb4 / utf8mb4_unicode_ci) bila belum ada.
#   3. Membuat/menyetel user 'rt_rw_digital'@'localhost' dengan password acak kuat
#      (hanya diberi akses ke database rt_rw_digital).
#   4. Menulis DB_USERNAME/DB_PASSWORD ke apps/api/.env (file ini TIDAK di-commit).
#   5. Memverifikasi dengan `php scripts/check-env.php`.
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

# 3. Uji koneksi root + versi server
try {
    $version = (Invoke-MysqlRoot 'SELECT VERSION();') | Select-Object -First 1
    Write-Host "Terhubung ke server : $version"
}
catch {
    Write-Host "Gagal terhubung sebagai root: $_" -ForegroundColor Red
    Write-Host "Pastikan service MySQL84 berjalan dan password benar."
    exit 1
}
if ($version -notmatch '^8\.') {
    Write-Host "Peringatan: versi server bukan MySQL 8.x ($version). PRD meminta MySQL 8.0.16+." -ForegroundColor Yellow
}

# 4. Password acak untuk user aplikasi (huruf+angka, 32 karakter)
$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
$bytes = New-Object byte[] 32
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
$rng.GetBytes($bytes)
$appPwd = -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })

# 5. Buat database + user aplikasi (idempotent)
$sql = @"
CREATE DATABASE IF NOT EXISTS rt_rw_digital CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'rt_rw_digital'@'localhost' IDENTIFIED BY '$appPwd';
ALTER USER 'rt_rw_digital'@'localhost' IDENTIFIED BY '$appPwd';
GRANT ALL PRIVILEGES ON rt_rw_digital.* TO 'rt_rw_digital'@'localhost';
FLUSH PRIVILEGES;
"@
try {
    Invoke-MysqlRoot $sql | Out-Null
    Write-Host "Database 'rt_rw_digital' dan user 'rt_rw_digital'@'localhost' siap (password acak, tidak ditampilkan)."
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
