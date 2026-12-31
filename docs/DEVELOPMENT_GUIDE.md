# DEVELOPMENT GUIDE — RT/RW DIGITAL

Panduan instalasi dan menjalankan project pada komputer development (Windows).
Dokumen ini ditulis berdasarkan kondisi nyata mesin pengembangan saat Phase 0 (26 Desember 2026).

## 1. Prasyarat

| Software | Versi minimum | Status di mesin ini (26-12-2026) |
|---|---|---|
| Git | terbaru | ✅ 2.56.1 |
| PHP CLI | ≥ 8.3 + ekstensi `pdo_mysql, mbstring, xml, curl, zip, gd, fileinfo, openssl, bcmath, intl` | ✅ 8.3.35 (XAMPP, semua ekstensi ada) |
| Composer | 2.x | ✅ 2.10.3 |
| Node.js + npm | Node ≥ 20.9 (dipakai Next 16) | ✅ Node 26.15.0 / npm 11.21.3 |
| **MySQL** | **8.0.16+ — satu-satunya database; MariaDB ditolak (ADR-0002)** | ✅ MySQL 8.4.13 (service `MySQL84`, port 3306); kredensial `.env` lokal terisi, `check-env` 22/22 OK |

Cek otomatis dari root repo:

```powershell
php scripts/check-env.php
```

> **Catatan Phase 1B:** ekstensi PHP `intl` (`Normalizer`) wajib tersedia untuk normalisasi
> NFKC identitas di `IdentityCipher`; tanpa `intl` atau bila normalisasi gagal, HMAC ditolak
> fail-closed. `IDENTITY_ENCRYPTION_KEY` dan `IDENTITY_HMAC_KEY` wajib berbeda materialnya dari
> `APP_KEY` (dibandingkan setelah decoding, termasuk format `base64:` Laravel) dan satu sama lain.

> **Catatan Phase 1C:** autentikasi SPA memakai cookie/session Sanctum (tanpa Bearer token).
> Halaman `/login`, `/register`, `/portal` tersedia pada build static export; pastikan
> `SANCTUM_STATEFUL_DOMAINS` memuat origin frontend (`localhost:3000`) dan browser memakai
> host yang konsisten. Isi `IDENTITY_ENCRYPTION_KEY`/`IDENTITY_HMAC_KEY` di `.env` lokal agar
> login via nomor HP dan enkripsi identitas klaim KK berfungsi; tanpa kunci tersebut login
> nomor HP gagal-closed (login username tetap dapat). Jangan menyimpan password/token/NIK/KK
> di localStorage.

Semua baris harus `OK` sebelum Phase 1 dimulai. Kondisi mesin ini saat ini: **22/22 OK** —
MySQL 8.4.13, database `rt_rw_digital` terhubung, migrasi tabel framework sudah dijalankan.
`check-env.php` menjalankan perintah sungguhan (Composer, Node ≥ 20.9, npm, Git), lalu memvalidasi
database lewat `DatabaseServerValidator`: `DB_CONNECTION` wajib persis `mysql` (tanpa default),
identitas server harus terbukti MySQL resmi lewat **allowlist pola awalan** `@@version_comment`
(`MySQL Community Server - GPL` / `MySQL Enterprise Server - Commercial` /
`MySQL Cluster Community Server - GPL`, prefix case-sensitive — MariaDB, Percona, fork, teks yang
hanya memuat kata "MySQL" seperti `Not MySQL Compatible Database Server`, atau identitas tak jelas
→ FAIL), versi ≥ 8.0.16, dan `SELECT DATABASE()` harus sama dengan `DB_DATABASE`.

## 2. Menyiapkan Database MySQL 8 (sudah terpasang: MySQL 8.4.13)

Di mesin ini MySQL **8.4.13** sudah terpasang sebagai Windows service `MySQL84` pada port 3306.
Langkah yang tersisa hanya membuat database + user aplikasi lalu mengisi `apps/api/.env`.
Pilih salah satu cara:

### Cara A — manual (SQL)

Buka **MySQL 8.4 Command Line Client** (atau `"C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe" -u root -p`), lalu:

```sql
CREATE DATABASE rt_rw_digital CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'rt_rw_digital'@'localhost' IDENTIFIED BY 'GANTI_DENGAN_PASSWORD_KUAT';
GRANT ALL PRIVILEGES ON rt_rw_digital.* TO 'rt_rw_digital'@'localhost';
FLUSH PRIVILEGES;
```

Lalu sesuaikan `apps/api/.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=rt_rw_digital
DB_USERNAME=rt_rw_digital
DB_PASSWORD=password_yang_anda_buat
```

### Cara B — otomatis (script repo)

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup-local-db.ps1
```

Script meminta password root secara tersembunyi (tidak disimpan), **menghentikan proses bila server
bukan MySQL 8.0.16+ (MariaDB ditolak — ADR-0002)** sebelum membuat/mengubah apa pun, membuat database
`rt_rw_digital` + `rt_rw_digital_test` dan user `rt_rw_digital` dengan password acak 32 karakter
(password tidak pernah ditampilkan), menulis ke `apps/api/.env` (file ini tidak di-commit), lalu
menjalankan verifikasi. Idempotent — aman dijalankan ulang.

### Verifikasi

```powershell
php scripts/check-env.php        # harus 0 gagal (MySQL 8.4.13, database rt_rw_digital)
cd apps/api; php artisan migrate # opsional: membuat tabel framework (sessions, cache, jobs, personal_access_tokens)
cd apps/api; php artisan test    # memakai database uji MySQL rt_rw_digital_test (ADR-0002)
```

Catatan: migration yang ada saat ini baru tabel framework. Migration skema bisnis 87 tabel dimulai
di Phase 1 (lihat `docs/database/MIGRATION_STRATEGY.md`).

**MariaDB tidak didukung.** Keputusan pemilik produk (ADR-0002): MySQL 8.0.16+ adalah satu-satunya
database untuk pengembangan, pengujian, dan deployment; `check-env.php` dan `setup-local-db.ps1`
menolak MariaDB, Percona/produk fork, identitas server yang tidak jelas, maupun MySQL < 8.0.16;
`DB_CONNECTION` wajib bernilai persis `mysql`.

## 3. Setup Backend (Laravel — apps/api)

```powershell
cd apps/api
composer install
copy .env.example .env          # sudah ada .env lokal; file ini tidak di-commit
php artisan key:generate        # hanya jika APP_KEY masih kosong
```

Sesuaikan `apps/api/.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306                 # 3307 bila MySQL di port lain
DB_DATABASE=rt_rw_digital
DB_USERNAME=rt_rw_digital
DB_PASSWORD=password_anda
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:3000
SANCTUM_STATEFUL_DOMAINS=localhost:3000,127.0.0.1:3000,localhost,127.0.0.1
```

Catatan Phase 0:
- Migration yang ada baru **tabel framework** (users scaffold, cache, jobs, personal_access_tokens).
  Migration skema bisnis 87 tabel dimulai di Phase 1 (lihat `docs/database/MIGRATION_STRATEGY.md`).
- `.env` sudah berisi APP_KEY lokal; jangan copy `.env` ini ke server.

Jalankan backend:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Uji: buka http://localhost:8000/api/health — harus mengembalikan JSON dengan header `X-Request-ID`.
`data.status` bernilai `degraded` jika database belum siap (contoh: MySQL belum terpasang).

Test & format:

```powershell
php artisan test
php vendor/bin/pint --test   # atau: php vendor/bin/pint  untuk merapikan
```

`php artisan test` membutuhkan database uji MySQL `rt_rw_digital_test` (dibuat oleh
`scripts/setup-local-db.ps1` atau manual) — lihat `apps/api/phpunit.xml`. Testing tidak memakai
sqlite (ADR-0002).

## 4. Setup Frontend (Next.js — apps/web)

```powershell
cd apps/web
npm install
copy .env.example .env.local   # sudah ada .env.local lokal berisi NEXT_PUBLIC_API_BASE_URL=http://localhost:8000
npm run dev
```

Buka http://localhost:3000 — halaman beranda menampilkan kartu **Status Sistem** yang memanggil
`GET /api/health` dari backend (pastikan backend berjalan di :8000). Halaman Phase 1C:
`/login` (username/nomor HP + kata sandi), `/register` (akun + klaim KK), `/portal` (status
klaim, ganti kata sandi wajib, verifikasi klaim Ketua RT).

Penting untuk dev lintas port (Sanctum cookie): akses frontend lewat `http://localhost:3000`
dan backend `http://localhost:8000` (jangan campur `localhost` dengan `127.0.0.1` di browser,
karena cookie mengikuti host).

Quality check frontend:

```powershell
npm run lint        # ESLint
npm run typecheck   # tsc --noEmit (strict)
npm run build       # static export → folder out/
```

## 5. Menjalankan Project (2 terminal)

```powershell
# Terminal 1 — backend
cd apps/api; php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2 — frontend
cd apps/web; npm run dev
```

Atau gunakan helper: `scripts/dev-api.ps1` dan `scripts/dev-web.ps1`.

## 6. Static Export & Pratinjau Produksi

```powershell
cd apps/web
npm run build        # menghasilkan apps/web/out/
```

`out/` berisi `index.html`, folder per rute (`login/`, `register/`, `portal/`), `manifest.webmanifest`, `_next/*`.
Untuk pencobaan lokal, sajikan `out/` dengan web server statis apa pun (atau konfigurasi
`deploy/nginx/*.conf` / `deploy/apache/*.conf` pada server Linux). **Jangan** pakai `next start`
(script sudah dihapus) — static export tidak memerlukan Node.js.

## 7. Perintah Penting (cheat sheet)

| Tujuan | Perintah |
|---|---|
| Cek environment | `php scripts/check-env.php` |
| Daftar route API | `cd apps/api; php artisan route:list` |
| Test backend | `cd apps/api; php artisan test` |
| Rapikan kode PHP | `cd apps/api; php vendor/bin/pint` |
| Info aplikasi Laravel | `cd apps/api; php artisan about` |
| Lint FE | `cd apps/web; npm run lint` |
| Typecheck FE | `cd apps/web; npm run typecheck` |
| Build static export | `cd apps/web; npm run build` |
| Tambah komponen shadcn | `cd apps/web; npx shadcn@latest add <nama>` |

## 8. Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| `/api/health` → `database.status = error` | Database belum ada / kredensial salah / server DB mati | Pasang MySQL 8.0.16+, buat DB & user, cocokkan `.env`, cek `php scripts/check-env.php` |
| `check-env.php` → "MariaDB terdeteksi ... TIDAK didukung" | Server database bukan MySQL | Pasang MySQL 8.0.16+ (ADR-0002); MariaDB tidak didukung |
| `SQLSTATE[HY000] [2002]` koneksi ditolak | MySQL tidak berjalan di port yang dituju | Jalankan service MySQL / sesuaikan `DB_PORT` |
| Frontend tidak bisa menghubungi API | Backend mati / `.env.local` salah | Pastikan `php artisan serve` jalan; cek `NEXT_PUBLIC_API_BASE_URL`; restart `npm run dev` |
| CORS/cookie gagal saat login (Phase 1+) | Host tidak konsisten (`localhost` vs `127.0.0.1`) | Gunakan `localhost:3000` dan `localhost:8000`; pastikan `SANCTUM_STATEFUL_DOMAINS` memuat keduanya |
| `npm run build` gagal unduh Google Font | Tidak ada internet saat build | Build butuh internet sekali untuk `next/font` Inter (atau ganti ke font lokal) |
| Port 8000/3000 dipakai | Proses lama masih jalan | Hentikan proses pemakai port (`Get-NetTCPConnection -LocalPort 8000`) |

## 9. Konvensi & Referensi

- Analisis kebutuhan: `docs/PROJECT_ANALYSIS.md`
- Arsitektur: `docs/ARCHITECTURE.md`
- Review database & temuan: `docs/DATABASE_REVIEW.md`
- Strategi migration: `docs/database/MIGRATION_STRATEGY.md`
- Konvensi API: `docs/api/API_CONVENTIONS.md`
- Konvensi koding: `docs/development/CODING_CONVENTIONS.md`
- Keputusan arsitektur: `docs/decisions/ADR-0001.md`
- Roadmap: `docs/IMPLEMENTATION_ROADMAP.md`
- Status keseluruhan: `PROJECT_STATUS.md`

## 10. Catatan Status Phase 0

- `apps/api/.env` & `apps/web/.env.local` sudah dibuat untuk mesin ini dan **tidak di-commit**.
- `.env.example` kedua app tersedia tanpa rahasia.
- Migration bisnis (87 tabel) **belum dibuat** — sengaja; mulai Phase 1 sesuai roadmap.
- Folder `docs/source/` berisi salinan dokumen sumber v1.5 (asli di root repo tidak disentuh).
- Paket ZIP database adalah duplikat identik file dokumen (hash SHA-256 sama) + README; tidak perlu diekstrak ulang.

