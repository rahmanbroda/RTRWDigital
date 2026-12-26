# HANDOFF PHASE 0 — RT/RW DIGITAL

**Tanggal:** 26 Desember 2026
**Branch Phase 0.1:** `phase-0.1/foundation-corrections` (belum di-merge ke `main`)
**Basis:** Phase 0 — Project Foundation + Phase 0.1 — Foundation Corrections + Phase 0.1.1 — Final Foundation Hardening & keputusan F-02 + Phase 0.1.2 — Strict MySQL Product Identification & Documentation Cleanup
**Status:** Environment siap; Phase 1A (migration skema) **belum dimulai — menunggu review pemilik**

> Dokumen ini tidak memuat isi `.env`, password, APP_KEY, atau credential lain.
> Semua angka hasil pengujian di bawah adalah hasil yang benar-benar dijalankan pada 26 Desember 2026.

---

## 1. Ringkasan Pekerjaan Phase 0 (+ Phase 0.1 & 0.1.1)

**Phase 0 (Project Foundation):**
1. Audit penuh PRD v1.5 (1.303 baris), Database Design v1.5 (551 baris), dan `schema_mysql_v1.5.sql`
   (1.825 baris; 87 tabel, 242 FK, 74 CHECK, 63 UNIQUE). SQL **tidak** dijalankan pada database data penting.
2. Struktur monorepo: `apps/api` (Laravel), `apps/web` (Next.js static export), `deploy/`, `docs/`, `scripts/`.
3. Backend Laravel 13: REST API `/api/v1` (kosong, siap diisi), `/api/health`, `ApiResponse`,
   middleware `X-Request-ID`, CORS ketat, Sanctum, strict model, disk privat, Pint, test.
4. Frontend Next.js 16 static export: App Router + TypeScript strict, Tailwind v4 + shadcn/ui,
   token warna PRD, halaman `/`, `/login`, `/portal` (placeholder), API client + service layer,
   `AuthProvider`, PWA manifest.
5. Dokumentasi lengkap: analisis, arsitektur, review database, roadmap, panduan pengembangan,
   ADR-0001, konvensi API & koding, strategi migrasi, panduan deployment, contoh konfigurasi
   Apache/Nginx, skrip build & backup.
6. Environment: MySQL 8.4.13 dipasang; database `rt_rw_digital` + user non-root; migrasi tabel
   framework berjalan (10 tabel).

**Phase 0.1 (Foundation Corrections — branch terpisah):**
1. `scripts/check-env.php` ditulis ulang: perintah Composer/Node ≥ 20.9/npm/Git dijalankan nyata
   (tidak ada OK palsu); database divalidasi MySQL-only (MariaDB ditolak), versi ≥ 8.0.16, dan
   koneksi memeriksa database terkonfigurasi.
2. `scripts/setup-local-db.ps1`: menolak MariaDB / MySQL < 8.0.16 sebelum membuat/mengubah apa pun;
   membuat `rt_rw_digital` + `rt_rw_digital_test`; password tidak pernah ditampilkan.
3. Sanctum SPA: `$middleware->statefulApi()` (cara Laravel 13) di `bootstrap/app.php` + 4 test baru.
4. PHPUnit dipindah ke MySQL (`rt_rw_digital_test`) + guard test `DatabaseConfigurationTest`.
5. ADR-0002 MySQL-only + konsistensi dokumentasi/skrip; F-04 ditetapkan aturannya.

**Phase 0.1.1 (Final Foundation Hardening & Keputusan F-02 — branch yang sama):**
1. Logika validasi database dipisah ke kelas murni `app/Support/Environment/DatabaseServerValidator.php`
   (dipakai `scripts/check-env.php`, aturan identik dengan `scripts/setup-local-db.ps1`).
2. `check-env.php`: **`DB_CONNECTION` wajib ada dan bernilai persis `mysql`** (tanpa default —
   `sqlite`/`mariadb`/kosong/driver lain FAIL sebelum database dinyatakan siap); identitas server
   dibuktikan dari `VERSION()` + `@@version_comment` (hanya MySQL resmi; MariaDB, Percona, fork,
   atau identitas tak jelas ditolak); versi ≥ 8.0.16; `SELECT DATABASE()` harus sama dengan `DB_DATABASE`.
3. `setup-local-db.ps1`: seluruh pemeriksaan identitas di atas dijalankan **sebelum** operasi
   CREATE DATABASE / CREATE USER / ALTER USER / GRANT; gagal → exit 1; password tidak pernah ditampilkan.
4. Automated regression test: 11 skenario `DatabaseServerValidatorTest` + 2 test e2e `CheckEnvScriptTest`.
5. **F-02 diputuskan**: MVP hanya 7 role PRD; `petugas_keamanan` tidak dibuat/di-permission/dipakai
   otorisasi; penyesuaian seed 8→7 saat seeder Phase 1A dibuat; SQL v1.5 arsip tidak diubah.

**Phase 0.1.2 (Strict MySQL Product Identification & Documentation Cleanup — branch yang sama):**
1. `DatabaseServerValidator` tidak lagi memakai substring umum `MySQL`: identitas produk diperiksa
   dengan **allowlist pola awalan resmi (case-sensitive)** — `MySQL Community Server - GPL`,
   `MySQL Enterprise Server - Commercial`, `MySQL Cluster Community Server - GPL` (helper
   `isOfficialMysqlProduct()`, `str_starts_with`); teks seperti `Not MySQL Compatible Database Server`
   / `Some Product Using MySQL Protocol` / `Unknown Database Engine` ditolak.
2. `scripts/setup-local-db.ps1` memakai allowlist yang sama (`StartsWith` ordinal, case-sensitive)
   sebelum operasi CREATE DATABASE/CREATE USER/ALTER USER/GRANT.
3. Test regresi ditambah 5 test → `DatabaseServerValidatorTest` 16 test; total **30 tes / 101 assertion**.
4. Angka dokumentasi diselaraskan: environment check **22 OK / 0 FAIL** sebagai hasil terbaru.

---

## 2. Struktur Repository

```text
RT-RW-DIGITAL/
├── apps/
│   ├── api/                     # Laravel 13 REST API
│   │   ├── app/Http/Controllers/Api/HealthController.php
│   │   ├── app/Http/Middleware/AssignRequestId.php
│   │   ├── app/Support/ApiResponse.php
│   │   ├── bootstrap/app.php    # routing, statefulApi(), AssignRequestId, JSON errors
│   │   ├── config/{app,cors,sanctum,filesystems,database,...}.php
│   │   ├── routes/{api.php,api_v1.php,web.php,console.php}
│   │   ├── database/migrations/ # 4 migrasi framework (belum ada migrasi bisnis)
│   │   ├── tests/Feature/{HealthEndpointTest,SanctumSpaConfigurationTest,DatabaseConfigurationTest,ExampleTest}.php
│   │   └── phpunit.xml          # MySQL test DB (rt_rw_digital_test)
│   └── web/                     # Next.js 16 static export
│       ├── next.config.ts       # output: export, trailingSlash, images.unoptimized
│       ├── src/app/{layout.tsx,globals.css,page.tsx,login/,portal/}
│       ├── src/lib/{api/client.ts,api/contracts.ts,env.ts,format.ts,auth/types.ts,utils.ts}
│       ├── src/providers/auth-provider.tsx
│       ├── src/services/health.service.ts
│       ├── src/components/{system-status-card.tsx,ui/*}
│       └── public/{manifest.webmanifest,icons/icon.svg}
├── deploy/{apache,nginx,scripts,backup}/ + README.md
├── docs/
│   ├── source/                  # salinan identik dokumen sumber v1.5 (arsip; tidak diubah)
│   ├── architecture/DEPLOYMENT.md
│   ├── api/API_CONVENTIONS.md
│   ├── database/MIGRATION_STRATEGY.md
│   ├── development/CODING_CONVENTIONS.md
│   ├── decisions/{ADR-0001.md, ADR-0002-MYSQL-ONLY.md}
│   ├── {PROJECT_ANALYSIS,ARCHITECTURE,DATABASE_REVIEW,IMPLEMENTATION_ROADMAP,DEVELOPMENT_GUIDE}.md
│   └── HANDOFF_PHASE_0.md       # dokumen ini
├── scripts/{check-env.php,setup-local-db.ps1,dev-api.ps1,dev-web.ps1,README.md}
├── .gitignore · README.md · PROJECT_STATUS.md
└── (dokumen sumber v1.5 asli tetap di root — tidak diubah)
```

---

## 3. Versi Teknologi (diperiksa langsung di mesin)

| Komponen | Versi terverifikasi | Sumber pemeriksaan |
|---|---|---|
| PHP CLI | 8.3.35 (XAMPP) | `php scripts/check-env.php` |
| Composer | 2.10.3 | `composer --version` |
| Node.js | 26.15.0 (minimum 20.9) | `node --version` |
| npm | 11.21.3 | `npm --version` |
| Git | 2.56.1 | `git --version` |
| Laravel Framework | 13.49.0 | `php artisan --version` / `composer show` |
| Laravel Sanctum | 4.5.0 | `composer show laravel/sanctum` |
| PHPUnit | 12.5.51 | `composer show phpunit/phpunit` |
| Laravel Pint | 1.33.0 | `composer show laravel/pint` |
| Next.js | 16.5.3 (build Turbopack) | `npm run build` |
| React | 19.3.1 | `apps/web/package.json` |
| TypeScript | 5.x (`strict: true`) | `tsconfig.json` |
| Tailwind CSS | 4.3.3 (`@tailwindcss/turbopack`) | `apps/web/package.json` |
| shadcn CLI | 4.24.1 (preset radix-nova; paket `shadcn`, `radix-ui`, `cn`) | `shadcn --version` |
| MySQL Server | 8.4.13 (Windows service `MySQL84`, port 3306) | `SELECT VERSION(), @@version_comment` |
| PHP ekstensi wajib | `pdo_mysql, mbstring, xml, curl, zip, gd, fileinfo, openssl, bcmath, intl` semua ada | `check-env.php` |
| php.ini | memory_limit 512M; upload_max_filesize 40M; post_max_size 40M | `check-env.php` |

---

## 4. Konfigurasi Backend Laravel (`apps/api`)

- **Routing** (`bootstrap/app.php`): web (`routes/web.php`), api (`routes/api.php`), commands, health `/up`.
  `/api/health` (publik) → `HealthController`; grup `/api/v1` (`routes/api_v1.php`) **sengaja kosong**
  sampai Phase 1+.
- **Middleware grup `api`**: `$middleware->statefulApi()` (Sanctum `EnsureFrontendRequestsAreStateful`
  — cookie/session SPA) + `AssignRequestId` (append) → header `X-Request-ID` di setiap respons API.
- **Error handling**: `shouldRenderJsonWhen(api/* atau expectsJson)` → error API selalu JSON.
- **Respons API**: `App\Support\ApiResponse` → `{ success, message, data, meta? }` /
  `{ success:false, message, errors, code? }` (lihat `docs/api/API_CONVENTIONS.md`).
- **CORS** (`config/cors.php`): origin dari `FRONTEND_URL`, `supports_credentials=true`,
  exposed header `X-Request-ID`, paths `api/*` + `sanctum/csrf-cookie`.
- **Sanctum** (`config/sanctum.php`): publish default; stateful domains via `SANCTUM_STATEFUL_DOMAINS`;
  endpoint `/sanctum/csrf-cookie` aktif; guard `web`.
- **Filesystem** (`config/filesystems.php`): disk `local` = `storage/app/private`, `serve => false`
  (file privat tidak pernah disajikan lewat URL route bawaan).
- **Timezone/locale** (`config/app.php` + `.env`): `APP_TIMEZONE=UTC` (default UTC),
  `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=en`.
- **Secure by default** (`AppServiceProvider`): `Model::shouldBeStrict()` (non-produksi),
  `DB::prohibitDestructiveCommands()` (produksi).
- **Health check** (`HealthController`): `status ok|degraded`, PHP, Laravel, timezone, waktu server (UTC),
  komponen `database` (status + driver + versi hanya untuk driver `mysql` — ADR-0002) dan `storage`
  (izin tulis `storage/` + `bootstrap/cache/`). Tidak mengembalikan pesan exception/host/kredensial.
- **Kunci `.env` penting** (nilai tidak ditulis di dokumen ini): `APP_*`, `DB_*` (mysql),
  `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`,
  `FILESYSTEM_DISK=local`, `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `MAIL_*`;
  placeholder `IDENTITY_ENCRYPTION_KEY` / `IDENTITY_HMAC_KEY` (wajib diisi sebelum modul WRG).
- **Test**: `tests/Feature` — `HealthEndpointTest` (4), `SanctumSpaConfigurationTest` (4),
  `DatabaseConfigurationTest` (2), `CheckEnvScriptTest` (2), `ExampleTest` (1);
  `tests/Unit` — `DatabaseServerValidatorTest` (16), `ExampleTest` (1). Total 30 test.
- **Validator lingkungan**: `app/Support/Environment/DatabaseServerValidator.php` (aturan MySQL-only
  untuk `check-env.php`, diuji unit test tanpa koneksi database).

## 5. Konfigurasi Frontend Next.js Static Export (`apps/web`)

- `next.config.ts`: `output: "export"`, `trailingSlash: true`, `images.unoptimized: true`
  (tanpa SSR/ISR/Server Actions/Middleware; tanpa `cacheComponents`).
- **Rute statis**: `/` (landing placeholder + kartu Status Sistem), `/login`, `/portal`, `404`.
  Halaman dinamis nanti memakai query parameter (mis. `/portal/surat/detail/?id=123`).
- **Design tokens**: `src/app/globals.css` (warna PRD §9.2: primary `#155EEF`, success `#16A36A`,
  warning `#E9A23B`, danger `#DC4545`, background `#F8FAFC`, dst.; radius; font Inter via `next/font`).
- **Layout**: `<html lang="id">`, metadata judul + manifest PWA, `AuthProvider`.
- **API layer**: `src/lib/api/client.ts` (`apiFetch`, `ApiError`, `fetchCsrfCookie` — otomatis
  `credentials: include` + header `X-XSRF-TOKEN` dari cookie; dokumentasi alur login Phase 1 ada di
  docblock `fetchCsrfCookie`), `src/lib/api/contracts.ts`, `src/services/health.service.ts`.
- **Utilitas**: `src/lib/format.ts` (`formatRupiah` → `Rp1.234.567`, `formatDate` → `DD-MM-YYYY`,
  `formatDateTime`, zona tampilan Asia/Jakarta), `src/lib/env.ts` (`buildApiUrl`).
- **Auth state**: `src/providers/auth-provider.tsx` (`unknown|authenticated|guest`; Phase 0 → `guest`
  karena `/api/v1/auth/me` belum ada). Tidak ada token di localStorage.
- **Env**: `NEXT_PUBLIC_API_BASE_URL` (dev `http://localhost:8000`; produksi kosong = same-origin),
  `NEXT_PUBLIC_APP_NAME`. Dibaca saat build.
- **PWA**: `public/manifest.webmanifest` + `public/icons/icon.svg` (placeholder; service worker dan
  ikon PNG 192/512 belum dibuat).
- **Scripts**: `dev`, `build`, `lint`, `typecheck` (`next start` dihapus — static export).

## 6. Konfigurasi MySQL

| Item | Nilai |
|---|---|
| Server | MySQL **8.4.13** — Windows service `MySQL84`, `127.0.0.1:3306` |
| Client | `C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe` (8.4.13) |
| Database pengembangan | `rt_rw_digital` (utf8mb4 / utf8mb4_unicode_ci) |
| Database uji PHPUnit | `rt_rw_digital_test` (utf8mb4 / utf8mb4_unicode_ci; dibuat untuk ADR-0002) |
| User aplikasi lokal | user non-root buatan pemilik proyek; kredensial **hanya** di `apps/api/.env` (tidak di-commit) |
| Koneksi Laravel | `DB_CONNECTION=mysql`, default charset `utf8mb4`, collation `utf8mb4_unicode_ci`, `strict=true` (`config/database.php` — bawaan framework tidak dihapus) |
| Timezone | Aplikasi & penyimpanan UTC (`APP_TIMEZONE=UTC`); tampilan Asia/Jakarta di frontend |
| Tabel saat ini (10) | `migrations`, `users` (scaffold Laravel — akan diganti skema v1.5 di Phase 1A), `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens`, `personal_access_tokens` |
| Migration bisnis | **Belum ada** (87 tabel v1.5 akan dibuat Phase 1A sesuai `docs/database/MIGRATION_STRATEGY.md`) |
| Keputusan | **MySQL-only (ADR-0002)** — MariaDB ditolak di `check-env.php`, `setup-local-db.ps1`, `.env.example`, `HealthController`, `phpunit.xml` |

---

## 7. Hasil Pemeriksaan Environment (`php scripts/check-env.php`)

Dijalankan 26-12-2026 setelah perbaikan Phase 0.1.1: **22 OK, 0 FAIL, exit code 0**.

| Kelompok | Hasil |
|---|---|
| PHP ≥ 8.3 | OK — 8.3.35 |
| Composer tersedia | OK — Composer 2.10.3 (perintah dijalankan) |
| Node.js ≥ 20.9 | OK — v26.15.0 (perintah dijalankan) |
| npm tersedia | OK — v11.21.3 (perintah dijalankan) |
| Git tersedia | OK — git 2.56.1 (perintah dijalankan) |
| Ekstensi PHP (10) | OK semua — pdo_mysql, mbstring, xml, curl, zip, gd, fileinfo, openssl, bcmath, intl |
| php.ini | OK — memory_limit 512M; upload 40M; post 40M |
| DB_CONNECTION | OK — `DB_CONNECTION=mysql` (wajib ada & persis `mysql`, tanpa default; simulasi `DB_CONNECTION=sqlite` → 4 FAIL, exit 1) |
| Identitas server | OK — `8.4.13 | MySQL Community Server - GPL` (allowlist pola awalan resmi: Community/Enterprise/Cluster — prefix, case-sensitive; MariaDB/Percona/fork/teks "Not MySQL ..."/identitas tak jelas ditolak) |
| Database versi | OK — MySQL 8.4.13 (minimum 8.0.16) |
| Database target | OK — database target cocok dengan DB_DATABASE ('rt_rw_digital') |

Catatan kejujuran: sebelum kredensial `.env` diisi, script melaporkan FAIL (bukan OK palsu);
sempat juga ada bug deteksi versi MySQL di Phase 0 (diperbaiki), dan Phase 0.1 menghapus `true`
hard-coded pada pemeriksaan Node/npm/Git sehingga semuanya benar-benar dieksekusi.
Phase 0.1.1 menambahkan validasi `DB_CONNECTION` eksplisit (tanpa default) dan bukti identitas
produk MySQL resmi — dibuktikan dengan simulasi `DB_CONNECTION=sqlite` (4 FAIL, exit 1) dan
unit test validator (11 skenario di Phase 0.1.1; menjadi 16 setelah Phase 0.1.2 dengan allowlist
pola awalan resmi — `Not MySQL Compatible Database Server` dkk. ditolak).

## 8. Hasil Pengujian Backend

| Perintah | Hasil (26-12-2026, branch Phase 0.1.1) |
|---|---|
| `php artisan test` | **30 tes lulus, 101 assertion** — `HealthEndpointTest` (4), `SanctumSpaConfigurationTest` (4: middleware `EnsureFrontendRequestsAreStateful` terdaftar di grup `api`, `AssignRequestId` tetap ada, `/sanctum/csrf-cookie` 204 + cookie XSRF-TOKEN, request stateful dari domain frontend memulai session), `DatabaseConfigurationTest` (2: default `mysql`, DB uji `rt_rw_digital_test`), `CheckEnvScriptTest` (2 e2e: `DB_CONNECTION=sqlite` → FAIL exit 1; konfigurasi MySQL → lulus), `DatabaseServerValidatorTest` (16 skenario termasuk allowlist pola resmi MySQL — Community/Enterprise/Cluster; `Not MySQL`/`Some Product`/`Unknown` ditolak), `ExampleTest` + Unit `ExampleTest` (2) — berjalan di MySQL `rt_rw_digital_test` |
| `php vendor/bin/pint --test` | lulus (tidak ada pelanggaran gaya) |
| `php artisan route:list` | 4 route: `GET /`, `GET /api/health`, `GET /sanctum/csrf-cookie`, `GET /up` |
| `GET /api/health` (live `artisan serve`) | HTTP 200; `Content-Type: application/json`; header `X-Request-ID` ada; `Access-Control-Allow-Origin: http://localhost:3000` + `Allow-Credentials: true` + `Expose-Headers: X-Request-ID`; body: `success: true`, `message: "Sistem sehat."`, `data.status: "ok"`, `data.components.database: {status:"ok", driver:"mysql", version:"8.4.13"}`, `storage: {status:"ok"}`, `timezone: "UTC"` |
| `GET /sanctum/csrf-cookie` (live) | HTTP 204 No Content; `Set-Cookie: XSRF-TOKEN=<terenkripsi>` + cookie sesi; CORS credentials aktif |
| Middleware API | grup `api` berisi `EnsureFrontendRequestsAreStateful` (via `statefulApi()`) + `AssignRequestId` (dibuktikan test) |
| Database dev | 10 tabel framework/scaffold (lihat §6); **tidak ada migration bisnis**; tidak ada `migrate:fresh`/`db:wipe` dijalankan |

## 9. Hasil Lint, Typecheck, dan Build Frontend

| Perintah | Hasil (26-12-2026) |
|---|---|
| `npm run lint` | lulus — exit code 0, 0 error/warning |
| `npm run typecheck` | lulus — exit code 0 (`tsc --noEmit`, strict) |
| `npm run build` | lulus — exit code 0; static export 4 rute (`/`, `/_not-found`, `/login`, `/portal`) ke `apps/web/out/`; semua `(Static)` |
| Perubahan FE Phase 0.1 | hanya dokumentasi JSDoc pada `fetchCsrfCookie()` di `src/lib/api/client.ts` (tidak ada perubahan perilaku; build & lint diverifikasi ulang) |

---

## 10. Daftar File Diubah pada Phase 0.1 & 0.1.1

**Kode & skrip**
- `scripts/check-env.php` — ditulis ulang (eksekusi perintah nyata + validasi MySQL-only + verifikasi database terkonfigurasi).
- `scripts/setup-local-db.ps1` — tolak MariaDB / MySQL < 8.0.16 sebelum mutasi; buat `rt_rw_digital_test`; password tidak ditampilkan.
- `apps/api/bootstrap/app.php` — tambah `$middleware->statefulApi();` (Sanctum SPA).
- `apps/api/app/Http/Controllers/Api/HealthController.php` — query versi hanya untuk driver `mysql`.
- `apps/api/phpunit.xml` — `DB_CONNECTION=mysql`, `DB_DATABASE=rt_rw_digital_test` (bukan sqlite).
- `apps/api/.env.example` — komentar MySQL-only (tidak ada nilai rahasia).
- `apps/api/tests/Feature/SanctumSpaConfigurationTest.php` — **baru** (4 test).
- `apps/api/tests/Feature/DatabaseConfigurationTest.php` — **baru** (2 test).
- `apps/web/src/lib/api/client.ts` — JSDoc alur CSRF sebelum login (tanpa implementasi login).

**Dokumentasi**
- `docs/decisions/ADR-0002-MYSQL-ONLY.md` — **baru**.
- `docs/HANDOFF_PHASE_0.md` — **baru** (dokumen ini).
- `PROJECT_STATUS.md` — checklist Phase 0.1, hasil uji, F-04 diputuskan, F-02 tetap terbuka.
- `docs/DATABASE_REVIEW.md` — banner MySQL-only, status F-04.
- `docs/database/MIGRATION_STRATEGY.md` — §2.1 Aturan tabel `settings` & rahasia (F-04).
- `docs/PROJECT_ANALYSIS.md`, `docs/ARCHITECTURE.md`, `docs/IMPLEMENTATION_ROADMAP.md`, `docs/DEVELOPMENT_GUIDE.md`, `README.md` — konsistensi MySQL-only + dokumen baru.
- `docs/api/API_CONVENTIONS.md` — catatan `statefulApi()` + `fetchCsrfCookie()`.
- `docs/development/CODING_CONVENTIONS.md` — test memakai MySQL test DB.
- `scripts/README.md` — deskripsi script diperbarui.

**Tidak diubah:** dokumen sumber v1.5 (root & `docs/source/`), konfigurasi bawaan framework yang tidak perlu (`config/database.php`), tidak ada migration/modul bisnis baru.

**Phase 0.1.1 (Final Foundation Hardening & F-02):**
- Baru: `apps/api/app/Support/Environment/DatabaseServerValidator.php`, `apps/api/tests/Unit/DatabaseServerValidatorTest.php`, `apps/api/tests/Feature/CheckEnvScriptTest.php`.
- Diubah: `scripts/check-env.php` (4 validasi DB via validator; `DB_CONNECTION` wajib persis `mysql` tanpa default; identitas MySQL resmi; target DB), `scripts/setup-local-db.ps1` (tolak MariaDB/Percona/non-MySQL/identitas tak jelas sebelum CREATE/ALTER/GRANT), `scripts/README.md`, `PROJECT_STATUS.md`, `docs/DATABASE_REVIEW.md` (F-02 diputuskan), `docs/database/MIGRATION_STRATEGY.md` (§2.2 aturan seeder 7 role), `docs/IMPLEMENTATION_ROADMAP.md`, `docs/DEVELOPMENT_GUIDE.md`, `docs/HANDOFF_PHASE_0.md` (dokumen ini), `docs/decisions/ADR-0002-MYSQL-ONLY.md`.

**Phase 0.1.2 (Strict MySQL Product Identification & Documentation Cleanup):**
- Diubah: `apps/api/app/Support/Environment/DatabaseServerValidator.php` (allowlist pola awalan resmi `OFFICIAL_VERSION_COMMENTS` + `isOfficialMysqlProduct()`; substring `MySQL` dihapus), `apps/api/tests/Unit/DatabaseServerValidatorTest.php` (+5 test), `scripts/setup-local-db.ps1` (allowlist pola sama, `StartsWith` ordinal), `scripts/README.md`, `PROJECT_STATUS.md`, `docs/HANDOFF_PHASE_0.md`, `docs/decisions/ADR-0002-MYSQL-ONLY.md`, `docs/DEVELOPMENT_GUIDE.md`.

## 11. Temuan yang Masih Terbuka

| ID | Ringkas | Status | Diperlukan sebelum |
|---|---|---|---|
| F-01 | Status `letter_requests.current_status` di SQL belum memuat `rt_rejected`, `printed`, `cancelled` (PRD: Ditolak RT, Dicetak, Dibatalkan) | ⚠️ Terbuka | Phase 3 (Surat) |
| F-02 | Role `petugas_keamanan` — **✅ Diputuskan Phase 0.1.1:** MVP hanya 7 role PRD (`ketua_rw`, `sekretaris_rw`, `bendahara_rw`, `ketua_rt`, `sekretaris_rt`, `bendahara_rt`, `warga`); `petugas_keamanan` TIDAK dibuat di seeder MVP, tidak diberi permission, tidak dipakai otorisasi; dipertimbangkan kembali nanti setelah definisi tugas & matriks akses disetujui; penyesuaian seed 8→7 saat seeder Phase 1A dibuat — SQL v1.5 arsip tidak diubah | ✅ Selesai — aturan: `MIGRATION_STRATEGY.md` §2.2 | Diterapkan di seeder Phase 1A |
| F-03 | Dua sumber template surat (`letter_types.template_body` vs `letter_templates`) | ⚠️ Terbuka | Phase 3 |
| F-05 | Flag `approval_rt_required`/`approval_rw_required` vs alur wajib RT→RW | ⚠️ Terbuka | Phase 3 |
| F-08 | `organization_positions` tanpa UNIQUE (rw, rt, position_name) | ⚠️ Rendah | Phase 1A |
| F-09 | `task_swaps` mewajibkan pengganti langsung saat pengajuan | ⚠️ Klarifikasi | Phase 4 |
| F-04 | `settings.is_secret` | ✅ **Diputuskan Phase 0.1** — aturan di MIGRATION_STRATEGY §2.1 | Selesai |
| U-01..U-14 | Kebutuhan belum berspesifikasi cukup (format recurrence, library PDF/Excel, sanitizer Markdown, dst.) | ℹ️ Terbuka | Sesuai fase (lihat `docs/PROJECT_ANALYSIS.md` §11) |

Catatan: `apps/api/AGENTS.md` (bawaan skeleton) meminta pemasangan Laravel Boost (`composer require laravel/boost --dev`).
Phase 0.1 **tidak** memasangnya karena menambah dev-dependency di luar lingkup; dapat dipertimbangkan kemudian bila tim membutuhkan tooling Boost.

## 12. Pekerjaan yang Belum Dimulai

- **Phase 1A:** migration skema 87 tabel v1.5 per grup + seeder **7 role MVP** (idempotent, tanpa `petugas_keamanan`, test memastikan role tidak dibuat — `MIGRATION_STRATEGY.md` §2.2) + seeder DCC rules + test struktur (MySQL 8.4) — `users` scaffold diganti skema v1.5.
- **Phase 1B–1E:** layanan enkripsi/HMAC identitas & file privat; autentikasi/role/Policy/klaim KK (AUT-01..06); CRUD wilayah/KK/warga + impor; web installer `/install` (SYS-01..06).
- **Phase 2–6:** iuran & kas; surat; artikel/kegiatan/ronda/aduan/landing; SOS/DCC/BNS/status sistem; pilot & UAT.
- Fitur non-bisnis yang belum ada: service worker PWA + ikon PNG 192/512, halaman status sistem Ketua RW (SYS-08), Panduan upgrade (SYS-10).

## 13. Perintah Menjalankan Project

```powershell
# Cek environment (harus 22 OK / 0 FAIL)
php scripts/check-env.php

# Backend — terminal 1 (http://localhost:8000)
cd apps/api; php artisan serve --host=127.0.0.1 --port=8000

# Frontend — terminal 2 (http://localhost:3000)
cd apps/web; npm run dev

# Uji cepat
curl.exe -s http://127.0.0.1:8000/api/health

# Backend quality gate
cd apps/api; php artisan test; php vendor/bin/pint --test; php artisan route:list

# Frontend quality gate & static export
cd apps/web; npm run lint; npm run typecheck; npm run build    # → out/
```

Helper: `scripts/dev-api.ps1`, `scripts/dev-web.ps1`. Detail: `docs/DEVELOPMENT_GUIDE.md`.

## 14. Rekomendasi Langkah Berikutnya

1. **Review & merge** branch `phase-0.1/foundation-corrections` ke `main` setelah pemilik produk menyetujui.
2. ✅ **F-02 sudah diputuskan (Phase 0.1.1)** — MVP 7 role, tanpa `petugas_keamanan`; seeder Phase 1A wajib mengikuti `MIGRATION_STRATEGY.md` §2.2.
3. **Mulai Phase 1A** sesuai `docs/database/MIGRATION_STRATEGY.md`: grup 01 (region/population) → 02 (auth/organization, ganti `users`) → 03 (files/system, patuhi §2.1 aturan rahasia) + seeder + test struktur di MySQL 8.4 (test DB `rt_rw_digital_test`).
4. Sebelum Phase 1B: siapkan `IDENTITY_ENCRYPTION_KEY` & `IDENTITY_HMAC_KEY` di `.env` (terpisah dari APP_KEY, tidak masuk database) — ADR lanjutan untuk kebijakan enkripsi/rotasi kunci.
5. Jangan mengubah dokumen sumber v1.5; usulkan revisi resmi (v1.6) bila F-01/F-03/F-05 diputuskan.



