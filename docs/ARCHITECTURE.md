# ARCHITECTURE — RT/RW DIGITAL

**Status:** Baseline Phase 0 (26 Desember 2026) — sesuai PRD v1.5 §10–§11 dan ADR-0001.

## 1. Prinsip Arsitektur

1. **API-first & separation of concerns** — frontend dan backend terpisah total. Frontend Next.js
   hanya bertugas merender UI dan memanggil REST API; **semua logika bisnis, validasi, dan
   otorisasi berada di Laravel**.
2. **Static export frontend** — Next.js dibangun menjadi aset statis (`out/`) di komputer
   developer/CI. Server produksi **tidak menjalankan Node.js**.
3. **Laravel sebagai satu-satunya pintu data** — tidak ada akses langsung ke database dari
   frontend, tidak ada URL publik untuk file privat.
4. **Secure by default** — otorisasi per endpoint (Policy), file privat, secret di `.env`,
   audit log, installer terkunci.
5. **Konvensi API konsisten** — versioning `/api/v1`, amplop respons seragam, request ID.

## 2. Diagram Sistem

```text
┌──────────────────────────┐        ┌──────────────────────────────┐
│  Browser (PWA)           │        │  Server LAMP/LEMP            │
│                          │ HTTPS  │                              │
│  Next.js static export   │───────►│  Apache / Nginx              │
│  (HTML+JS+CSS dari out/) │        │   ├── /* → out/ (statis)     │
│  - React 19 + App Router │        │   ├── /api/* ─────────┐      │
│  - shadcn/ui + Tailwind  │        │   ├── /sanctum/* ─────┤      │
│  - fetch ke /api (JSON)  │◄───────│   └── /install ───────┤      │
│  - cookie session (Sanctum)│      │                       ▼      │
└──────────────────────────┘        │  PHP-FPM → Laravel API       │
                                    │   routes → middleware →      │
                                    │   controller → FormRequest → │
                                    │   Policy → Service → Model   │
                                    │   ──────► MySQL 8.0.16+      │
                                    │   ──────► storage/app/private│
                                    │  Queue worker + Scheduler    │
                                    │  (cron: schedule:run)        │
                                    └──────────────────────────────┘
```

## 3. Frontend — Next.js Static Export (apps/web)

| Aspek | Implementasi |
|---|---|
| Framework | Next.js 16 App Router, React 19, TypeScript `strict: true` |
| Output | `output: "export"` + `trailingSlash: true` → `out/` berisi `index.html` per rute |
| Dilarang | SSR, ISR, Server Actions, `middleware.ts`, optimasi gambar server (`images.unoptimized: true`) |
| Halaman dinamis | Query parameter, mis. `/portal/surat/detail/?id=123` (PRD §10.2) |
| PWA | `public/manifest.webmanifest` + metadata manifest; service worker/cache offline data pribadi **belum** dibuat (hanya aset statis, tanpa transaksi offline) |
| Styling | Tailwind CSS v4 + shadcn/ui (preset radix/nova) — token warna PRD §9.2 di `src/app/globals.css` |
| Font | Inter via `next/font/google` (diunduh saat build, tidak butuh runtime fetch) |
| Env | `NEXT_PUBLIC_API_BASE_URL` (dev: `http://localhost:8000`, produksi: kosong = same-origin) |

Struktur `apps/web/src`:

```text
src/
├── app/                    # Rute App Router
│   ├── layout.tsx          # Root layout: lang="id", Inter, metadata, AuthProvider
│   ├── globals.css         # Design tokens PRD + Tailwind + shadcn
│   ├── page.tsx            # Landing placeholder (memuat SystemStatusCard)
│   ├── login/page.tsx      # Placeholder halaman masuk
│   └── portal/page.tsx     # Placeholder portal warga
├── components/
│   ├── ui/                 # Komponen shadcn/ui (button, card, input, label, alert, badge, separator, skeleton)
│   └── system-status-card.tsx
├── lib/
│   ├── api/client.ts       # HTTP client tunggal (credentials, XSRF, ApiError)
│   ├── api/contracts.ts    # Tipe ApiEnvelope / error / pagination
│   ├── auth/types.ts       # Tipe AuthState/AuthUser/AuthRole
│   ├── env.ts              # Akses NEXT_PUBLIC_* + buildApiUrl()
│   ├── format.ts           # formatRupiah, formatDate DD-MM-YYYY, Asia/Jakarta
│   └── utils.ts            # cn() (dari paket "cn" shadcn v4)
├── providers/auth-provider.tsx  # State autentikasi global (status unknown/authenticated/guest)
└── services/health.service.ts   # Layer service — satu-satunya tempat komponen memanggil API
```

**Aturan lapisan frontend:** komponen → `services/*` → `lib/api/client.ts` → HTTP.
Komponen tidak memanggil `fetch` langsung sehingga implementasi backend/mock dapat
dipertukarkan tanpa menyentuh UI (STEP 7).

## 4. Backend — Laravel REST API (apps/api)

Versi terpasang: **Laravel 13.49.0**, PHP 8.3+, Sanctum 4.5 (`install:api`), MySQL.

Alur request (lapisan yang wajib diikuti saat modul dibangun):

```text
routes/api_v1.php
  → middleware (api group: AssignRequestId + auth:sanctum untuk rute terproteksi)
  → Controller (thin: panggil service, kembalikan ApiResponse/Resource)
  → FormRequest (validasi input + authorize)
  → Policy/Gate (cek role + scope rw/rt + kepemilikan)
  → Service (app/Services/<Domain>: transaksi DB, row lock, aturan bisnis lintas tabel)
  → Eloquent Model (relasi, casts) → MySQL
  → ApiResponse::success()/error() atau JsonResource
```

Struktur yang disiapkan (sebagian sudah berisi, sebagian diisi pada fase berikutnya):

```text
apps/api/
├── app/
│   ├── Http/
│   │   ├── Controllers/Api/HealthController.php   # /api/health (Phase 0)
│   │   ├── Middleware/AssignRequestId.php         # X-Request-ID (Phase 0)
│   │   ├── Requests/                              # FormRequest per endpoint (Phase 1+)
│   │   └── Resources/                             # API Resource (Phase 1+)
│   ├── Models/                                    # Eloquent (Phase 1+, 87 tabel)
│   ├── Policies/                                  # Otorisasi per resource (Phase 1+)
│   ├── Services/                                  # Business logic + transaksi (Phase 1+)
│   ├── Support/ApiResponse.php                    # Amplop respons API (Phase 0)
│   └── Providers/AppServiceProvider.php           # Strict model + larangan perintah destruktif di produksi
├── bootstrap/app.php                              # routing api/web, middleware, JSON errors
├── config/{app,cors,sanctum,filesystems,database,...}.php
├── routes/api.php                                 # /api/health + grup v1
├── routes/api_v1.php                              # endpoint berversi (kosong di Phase 0)
├── database/migrations/                           # framework + personal_access_tokens (Phase 0); bisnis di Phase 1+
└── tests/Feature/HealthEndpointTest.php
```

Catatan Phase 0:
- `AppServiceProvider`: `Model::shouldBeStrict()` (non-produksi) dan `DB::prohibitDestructiveCommands()`
  (produksi) aktif — kesalahan lazy-load/fillable cepat terdeteksi; data produksi aman dari `migrate:fresh`.
- `config/filesystems.php`: disk `local` (root `storage/app/private`) `serve => false` — file privat
  tidak pernah disajikan lewat URL route bawaan Laravel.
- Migration bawaan Laravel (`users`, `cache`, `jobs`) masih berupa scaffold; **diganti migration
  skema v1.5 pada Phase 1** (lihat MIGRATION_STRATEGY).

## 5. Komunikasi Frontend ↔ Backend (Sanctum SPA)

1. Satu top-level domain (produksi): frontend statis di `https://rw.example.id/`, API di
   `https://rw.example.id/api/*` (same-origin → cookie aman, CORS tidak dibutuhkan).
2. Development: frontend `http://localhost:3000`, API `http://localhost:8000` (CORS
   `supports_credentials=true`, origin dari `FRONTEND_URL`; **gunakan `localhost` di kedua sisi**,
   jangan campur `127.0.0.1` agar cookie `XSRF-TOKEN` terbaca).
3. Alur login (Phase 1): `GET /sanctum/csrf-cookie` → `POST /api/v1/auth/login` (cookie sesi +
   `XSRF-TOKEN`) → request berikutnya menyertakan cookie; header `X-XSRF-TOKEN` otomatis dipasang
   `apiFetch()` untuk method non-GET.
4. Frontend **tidak menyimpan token di localStorage**; state user diambil dari `GET /api/v1/auth/me`
   (dipanggil oleh `AuthProvider`).
5. `SANCTUM_STATEFUL_DOMAINS` dan `SESSION_DOMAIN` diatur di `.env`; lihat `.env.example`.

Respons API memakai amplop seragam (lihat `docs/api/API_CONVENTIONS.md`):

```json
{ "success": true, "message": "OK", "data": { }, "meta": { } }
{ "success": false, "message": "...", "errors": { }, "code": "..." }
```

Setiap respons API membawa header `X-Request-ID` (dari klien bila valid, atau UUID baru) dan
request ID masuk ke konteks Log (PRD §11).

## 6. Database (MySQL)

- Target **MySQL 8.0.16+** — satu-satunya database yang didukung (ADR-0002; MariaDB ditolak) — InnoDB, `utf8mb4` / `utf8mb4_unicode_ci` (default koneksi Laravel sudah sama).
- Waktu disimpan **UTC** (`APP_TIMEZONE=UTC`); tampilan `Asia/Jakarta` diformat di frontend (`lib/format.ts`).
- Skema bisnis 87 tabel (lihat `docs/DATABASE_REVIEW.md`) — belum dibuat di Phase 0.
- Driver session/cache/queue: database (tanpa Redis, cocok LAMP/LEMP).
- NIK/KK: ciphertext + HMAC blind index; kunci terpisah di `.env` (placeholder `IDENTITY_ENCRYPTION_KEY`,
  `IDENTITY_HMAC_KEY` disiapkan di `.env.example`, wajib diisi sebelum modul WRG aktif).

## 7. File Storage Privat

- Disk `local` Laravel = `storage/app/private` (di luar web root; `serve=false`).
- Metadata file di tabel `stored_files` (disk, path, mime, size, sha256, classification, uploader).
- Semua unduhan lewat endpoint terotorisasi yang memeriksa pemilik/role/scope/status dokumen.
- Batas: gambar ≤2MB, PDF ≤5MB (default; slot surat dapat lebih ketat), validasi MIME dari isi file.
- Nama file acak; nama asli hanya metadata; berkas revisi surat lama tidak ditimpa.

## 8. PDF Generator & Excel Export (rencana — belum diinstal)

- **PDF** (SRT-04, KAS-05, laporan): kandidat `barryvdh/laravel-dompdf` (PHP murni, cocok LAMP tanpa Node).
  Jangan pakai pendekatan berbasis browser headless (butuh Node/Chromium — bertentangan dengan PRD).
  Diputuskan saat Phase 2/3 (lihat U-02).
- **Excel/CSV** (KAS-05, WRG-04/05, DCC-04): kandidat `openspout/openspout` atau `maatwebsite/excel`
  (keduanya PHP murni). Impor warga memakai tabel `data_import_batches`/`data_import_rows` untuk
  pratinjau & validasi per baris. Diputuskan saat Phase 1/2 (U-03).

## 9. Notification, Queue, dan Scheduler

- **Notifikasi in-app** disimpan di tabel `notifications` (target type/id, priority, read_at).
  Untuk SOS: dashboard pengurus yang terbuka melakukan **polling ≤ 30 detik** (PRD §7.10) —
  bukan push background (ditunda ke fase berikutnya).
- **Queue**: driver `database` (`.env`: `QUEUE_CONNECTION=database`, tabel `jobs`/`failed_jobs`).
  Worker dijalankan lewat supervisor/systemd di produksi.
- **Scheduler** (cron `* * * * * php artisan schedule:run`): kandidat job per fase —
  pembuatan tagihan bulanan (Phase 2), notifikasi jatuh tempo, kegiatan berulang (Phase 4),
  DCC harian di antrean (Phase 5), backup harian (Phase 6), pengingat penerbitan rekap Kas RW.
- Semua job harus **idempotent** (contoh: unique `dues(due_type_id, household_id, period_key)`).

## 10. Web Installer (rencana Phase 1, SYS-01..06)

- Route `/install` **ditangani Laravel** (aturan web server meneruskan `/install*` ke Laravel lebih
  dulu; jangan mengandalkan static export untuk menegakkan lock).
- Status instalasi = file lock (mis. `storage/app/install.lock`) + belum ada admin awal.
  Setelah lock, semua route installer → 404/403 (target ≤200 ms).
- Langkah (PRD §7.14): compatibility check (PHP ≥8.3, 10 ekstensi, **MySQL ≥ 8.0.16 — MariaDB ditolak (ADR-0002)**, izin tulis,
  upload ≥10M, memori ≥256M) → form konfigurasi (DB, SMTP opsional, domain/session Sanctum) →
  uji koneksi DB → tulis `.env` (target permission 600, APP_KEY baru) → runner migrasi/seeder
  terbatas (tanpa shell bebas dari input) → akun Ketua RW pertama → profil RW → lock atomik.
- Keamanan: token/nonce sekali pakai, rate limit, CSRF, validasi ketat, gagal di tengah bisa diulang
  tanpa duplikasi admin/migrasi. UI installer boleh memakai aset build frontend; keputusan akses
  selalu server-side.
- **Phase 0 belum membangun installer** — hanya menyiapkan konfigurasi environment dan health check.

## 11. Health Check & Status Sistem

- `GET /api/health` (Phase 0, selesai): JSON amplop berisi status aplikasi, PHP, Laravel, timezone,
  waktu server (UTC), komponen `database` (status + driver + versi untuk MySQL) dan `storage`
  (izin tulis `storage/` + `bootstrap/cache/`). Tidak membocorkan host/user/password.
  Mengembalikan HTTP 200 dengan `data.status = "ok" | "degraded"`.
- `GET /up` (bawaan Laravel) tetap tersedia sebagai health check ringan.
- Halaman **Status Sistem** untuk Ketua RW (SYS-08, Phase 5) akan menampilkan DB, queue,
  scheduler/cron, versi, ruang disk dari data internal (bukan endpoint publik).

## 12. Deployment LAMP/LEMP

Ringkas (detail: `docs/architecture/DEPLOYMENT.md` + contoh konfigurasi di `deploy/`):

1. Build frontend di mesin developer/CI: `npm ci && npm run build` → unggah `apps/web/out/` ke web root.
2. Laravel: unggah `apps/api/`, `composer install --no-dev --optimize-autoloader`, `.env` produksi
   (APP_ENV=production, APP_DEBUG=false, DB MySQL, FRONTEND_URL, SANCTUM_STATEFUL_DOMAINS,
   SESSION_SECURE_COOKIE=true), `php artisan migrate --force`, `config:cache`, `route:cache`.
3. Web server: `/` → static `out/`; `/api/*`, `/sanctum/*`, `/install` → Laravel `public/index.php`
   via PHP-FPM. Docroot Laravel tidak pernah menjadi root situs.
4. Cron scheduler + queue worker (supervisor/systemd); log rotate; HTTPS wajib; backup harian.
5. **Node.js tidak dijalankan di server.**

## 13. Struktur Repositori

```text
RT-RW-DIGITAL/
├── apps/
│   ├── api/            # Laravel REST API
│   └── web/            # Next.js static export
├── deploy/
│   ├── apache/         # contoh vhost Apache (static + proxy Laravel)
│   ├── nginx/          # contoh server block Nginx + PHP-FPM
│   ├── scripts/        # build-web.sh
│   └── backup/         # backup.sh (mysqldump + berkas privat)
├── docs/
│   ├── source/         # salinan dokumen sumber v1.5 (tidak diubah)
│   ├── architecture/   # DEPLOYMENT.md
│   ├── database/       # MIGRATION_STRATEGY.md
│   ├── api/            # API_CONVENTIONS.md
│   ├── development/    # CODING_CONVENTIONS.md
│   ├── decisions/      # ADR-0001.md
│   ├── PROJECT_ANALYSIS.md
│   ├── ARCHITECTURE.md
│   ├── DATABASE_REVIEW.md
│   ├── IMPLEMENTATION_ROADMAP.md
│   └── DEVELOPMENT_GUIDE.md
├── scripts/            # check-env.php, dev-api.ps1, dev-web.ps1
├── .gitignore
├── README.md
└── PROJECT_STATUS.md
```

## 14. Baseline Keamanan yang Sudah Diterapkan (Phase 0)

| Kontrol | Implementasi |
|---|---|
| JSON error untuk API | `bootstrap/app.php` → `shouldRenderJsonWhen(api/* atau expectsJson)` |
| Request ID | `AssignRequestId` middleware pada grup API |
| CORS ketat | `config/cors.php`: origin dari `FRONTEND_URL`, credentials true, exposed `X-Request-ID` |
| Cookie/session | `SANCTUM_STATEFUL_DOMAINS` via `.env`; session driver database |
| File privat | disk `local` `serve => false`; folder `storage/app/private` di luar web root |
| Model ketat | `Model::shouldBeStrict()` di non-produksi |
| Proteksi data produksi | `DB::prohibitDestructiveCommands()` di produksi |
| Secret | `.env` tidak di-commit (`.gitignore`); `.env.example` tanpa nilai rahasia |
| Health check aman | tidak mengembalikan pesan exception, host, atau kredensial |
| Password | bcrypt (default Laravel), Argon2id dapat diaktifkan saat AUT dibangun |


