# DEPLOYMENT — LAMP/LEMP (Production)

**Status:** baseline Phase 0. Installer web (`/install`) diimplementasikan Phase 1; contoh konfigurasi
web server di `deploy/apache/rt-rw-digital.conf` dan `deploy/nginx/rt-rw-digital.conf` adalah titik awal
yang **harus diuji di server staging** sebelum produksi.

## 1. Topologi

```text
https://rw.example.id/              → aset statis apps/web/out/ (Apache/Nginx)
https://rw.example.id/api/*         → Laravel public/index.php (PHP-FPM)
https://rw.example.id/sanctum/*     → Laravel public/index.php
https://rw.example.id/install*      → Laravel (Phase 1; 404/403 setelah lock)
apps/api/storage/app/private        → file privat (TIDAK di bawah web root)
MySQL 8.0.16+ (localhost)           → database rt_rw_digital
cron + queue worker                 → scheduler & antrean Laravel
```

Server **tidak memerlukan Node.js**. Build frontend dilakukan di mesin developer/CI.

## 2. Prasyarat Server

- Linux (Ubuntu 22.04/24.04 LTS atau Debian 12), Apache ≥2.4 atau Nginx ≥1.18, PHP-FPM 8.3+,
  MySQL 8.0.16+ (atau 8.4 LTS).
- Ekstensi PHP: `pdo_mysql, mbstring, xml, curl, zip, gd, fileinfo, openssl, bcmath, intl`.
  `intl` wajib untuk normalisasi NFKC identitas (`IdentityCipher`); tanpa itu HMAC gagal-closed.
  `IDENTITY_ENCRYPTION_KEY`/`IDENTITY_HMAC_KEY` wajib berbeda materialnya dari `APP_KEY`
  (format `base64:` Laravel ditangani) dan satu sama lain.
- `memory_limit ≥ 256M`, `upload_max_filesize ≥ 10M`, `post_max_size ≥ 10M`.
- HTTPS (Let's Encrypt) wajib; `APP_URL` & `FRONTEND_URL` memakai `https://`.

## 3. Langkah Deploy

### 3.1 Build frontend (mesin developer/CI)

```bash
cd apps/web
npm ci
NEXT_PUBLIC_API_BASE_URL= npm run build     # kosong = same-origin
# unggah apps/web/out/ ke server, mis. /var/www/rt-rw-digital/web/
```

### 3.2 Siapkan backend Laravel di server

```bash
# di /var/www/rt-rw-digital/api
composer install --no-dev --optimize-autoloader
cp .env.example .env && nano .env
#  APP_ENV=production, APP_DEBUG=false, APP_URL=https://rw.example.id,
#  DB_*, FRONTEND_URL=https://rw.example.id,
#  SANCTUM_STATEFUL_DOMAINS=rw.example.id, SESSION_DOMAIN=.rw.example.id,
#  SESSION_SECURE_COOKIE=true, IDENTITY_ENCRYPTION_KEY/HMAC_KEY (Phase 1)
php artisan key:generate
php artisan migrate --force        # Phase 1+: skema bisnis
php artisan config:cache && php artisan route:cache
chmod 600 .env
# storage/ & bootstrap/cache/ dapat ditulis user PHP-FPM
```

### 3.3 Web server

- Gunakan salah satu contoh: `deploy/apache/rt-rw-digital.conf` atau `deploy/nginx/rt-rw-digital.conf`.
- Sesuaikan `server_name`, path root static, path `public/` Laravel, socket PHP-FPM.
- Aturan penting: path `/install`, `/api`, `/sanctum` **diteruskan ke Laravel lebih dulu** daripada
  aturan static/rewrite; `out/` tidak boleh berisi fallback yang menelan `/install`.

### 3.4 Scheduler & queue

```cron
* * * * * cd /var/www/rt-rw-digital/api && php artisan schedule:run >> /dev/null 2>&1
```

Queue worker (supervisor/systemd):

```ini
[program:rt-rw-queue]
command=php /var/www/rt-rw-digital/api/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
numprocs=1
redirect_stderr=true
```

### 3.5 Backup

- `deploy/backup/backup.sh` — `mysqldump --single-transaction` + arsip `storage/app/private` + `.env`
  (terenkripsi), rotasi 14 harian / 3 bulanan, salin ke lokasi off-server.
- Uji restore minimal setiap 3 bulan (PRD §13.4).

## 4. Upgrade (SYS-10, Phase 6)

1. Backup dulu (DB + file).
2. Ganti kode `apps/api` & `out/` dengan rilis baru.
3. `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`,
   `config:cache`, `route:cache`, restart PHP-FPM & queue worker.
4. Smoke test `/api/health` + login + halaman utama.

## 5. Checklist Go-Live

- [ ] HTTPS aktif, HTTP redirect → HTTPS.
- [ ] `APP_DEBUG=false`, `APP_ENV=production`, `.env` 600, tidak ada secret di repo.
- [ ] `/install` terkunci (404/403) — diuji dari luar.
- [ ] `/api/health` → `status: ok`, database ok, storage ok.
- [ ] Scheduler & queue berjalan; log terisi.
- [ ] Backup harian jalan + uji restore.
- [ ] File privat tidak dapat diakses via URL langsung.
- [ ] Node.js tidak terpasang/berjalan di server.
