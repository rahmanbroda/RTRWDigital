# PROJECT STATUS — RT/RW DIGITAL

**Terakhir diperbarui:** 26 Desember 2026 · **Fase aktif:** Phase 0.1 (Foundation Corrections) selesai di branch `phase-0.1/foundation-corrections` — menunggu review pemilik sebelum Phase 1A

## Ringkasan

| Area | Status |
|---|---|
| Audit dokumen (PRD, DB Design, SQL) | ✅ selesai (`docs/PROJECT_ANALYSIS.md`, `docs/DATABASE_REVIEW.md`) |
| Pemeriksaan environment | ✅ selesai — **21/21 pemeriksaan lulus** (Phase 0.1: perintah dijalankan nyata; MySQL 8.4.13; database `rt_rw_digital` terhubung; MariaDB ditolak) |
| Arsitektur & keputusan | ✅ terdokumentasi (`docs/ARCHITECTURE.md`, `ADR-0001.md`, `ADR-0002-MYSQL-ONLY.md`) |
| Struktur monorepo | ✅ tersedia |
| Backend Laravel | ✅ terinisialisasi & berjalan (tanpa modul bisnis) |
| Frontend Next.js static export | ✅ terinisialisasi, build `out/` berhasil |
| Konfigurasi MySQL | ✅ `.env.example` & `.env` lokal siap; user database lokal non-root aktif; database uji `rt_rw_digital_test` tersedia |
| Keputusan MySQL-only (ADR-0002) | ✅ ditegakkan di `check-env.php`, `setup-local-db.ps1`, `.env.example`, `HealthController`, `phpunit.xml` |
| Dokumentasi pengembangan & roadmap | ✅ tersedia (+ `docs/HANDOFF_PHASE_0.md`) |
| Modul bisnis (87 tabel, fitur) | ⏳ belum dimulai — Phase 1 |

## Checklist Phase 0 (Definition of Done)

- [x] Seluruh dokumen sumber dibaca penuh (PRD 1.303 baris, DB Design 551 baris, SQL 1.825 baris / 87 tabel)
- [x] Laporan audit tersedia + temuan ketidaksesuaian (F-01..F-15)
- [x] Environment diperiksa (`scripts/check-env.php`) dan gap dilaporkan
- [x] Arsitektur terdokumentasi (frontend static export, backend REST, Sanctum, MySQL, file privat, PWA, PDF/Excel rencana, notifikasi, queue/scheduler, installer, health check, LAMP/LEMP)
- [x] Struktur repository sesuai target (apps/, deploy/, docs/, scripts/, README.md, PROJECT_STATUS.md)
- [x] Dokumen sumber disalin ke `docs/source/` (asli tidak diubah)
- [x] Laravel 13.49 diinisialisasi di `apps/api` (MySQL config, Sanctum/cookie SPA, `/api/v1`, `/api/health`, `ApiResponse`, `AssignRequestId`, CORS, strict model, private disk, Pint, 6 tes lulus)
- [x] Next.js 16.5 diinisialisasi di `apps/web` (App Router TS, Tailwind v4 + shadcn/ui radix/nova, token warna PRD, layout `lang=id` + Inter + manifest PWA, `apiFetch` + service layer, `AuthProvider`, halaman `/`, `/login`, `/portal`; lint + typecheck + build lulus; dev & static export teruji)
- [x] Konfigurasi MySQL tersedia di `.env.example` (+ `.env` lokal)
- [x] Static export berhasil diuji (`apps/web/out/` berisi index/login/portal/404/manifest, ±1 MB)
- [x] Dokumentasi pengembangan & roadmap tersedia
- [x] Tidak ada modul bisnis yang dibuat tergesa-gesa
- [x] MySQL 8.4.13 terpasang (service `MySQL84`, port 3306)
- [x] Kredensial database diisi di `apps/api/.env` (user lokal non-root) dan `php scripts/check-env.php` 0 gagal (19 OK saat Phase 0; 21 OK setelah Phase 0.1)
- [x] Migrasi tabel framework berjalan di MySQL 8.4.13 (users scaffold, cache, cache_locks, jobs, job_batches, failed_jobs, sessions, password_reset_tokens, personal_access_tokens)

## Checklist Phase 0.1 — Foundation Corrections (Definition of Done)

- [x] `check-env.php` menjalankan perintah sungguhan (Composer, Node ≥ 20.9, npm, Git) — tidak ada OK palsu
- [x] Validasi database hanya menerima MySQL 8.0.16+; MariaDB ditolak eksplisit; koneksi memeriksa database terkonfigurasi (`DB_DATABASE` + `SELECT DATABASE()`)
- [x] `setup-local-db.ps1` memeriksa versi/engine sebelum membuat/mengubah; berhenti bila MariaDB atau < 8.0.16; password tidak pernah ditampilkan
- [x] Middleware Sanctum SPA via `$middleware->statefulApi()` di `bootstrap/app.php` (cara Laravel 13) + test (`SanctumSpaConfigurationTest`)
- [x] Dokumentasi penggunaan CSRF (`fetchCsrfCookie()`) di `apps/web/src/lib/api/client.ts` + `docs/api/API_CONVENTIONS.md` §6 (login TIDAK diimplementasikan)
- [x] `docs/decisions/ADR-0002-MYSQL-ONLY.md` tersedia + konsistensi MySQL-only di dokumentasi & skrip
- [x] F-04 tercatat dan aturan implementasinya ditetapkan (`docs/database/MIGRATION_STRATEGY.md` §2.1)
- [x] Testing pindah ke MySQL (`phpunit.xml` → `rt_rw_digital_test`) + guard `DatabaseConfigurationTest`
- [x] `docs/HANDOFF_PHASE_0.md` tersedia
- [x] Semua tes relevan dijalankan dan lulus (dicatat di bawah)
- [x] Tidak ada credential ter-commit; tidak ada migration/modul bisnis baru

## Temuan yang Perlu Keputusan Pemilik Produk

| ID | Ringkas | Diperlukan sebelum |
|---|---|---|
| F-01 | Status surat di SQL belum mencakup `rt_rejected`, `printed`, `cancelled` (PRD: Ditolak RT, Dicetak, Dibatalkan) | Phase 3 (Surat) |
| F-02 | Role `petugas_keamanan` ada di seed SQL, tidak ada di PRD — **tetap belum diputuskan**; JANGAN mengaktifkan atau memberi permission kepada role ini tanpa keputusan produk (seeder Phase 1A perlu konfirmasi) | Phase 1A (seeder roles) |
| F-03 | Dua sumber template surat (`letter_types.template_body` vs `letter_templates`) | Phase 3 |
| F-05 | Approval flags `letter_types` vs alur wajib RT→RW | Phase 3 |
| F-04 | ✅ **Diputuskan (Phase 0.1):** tabel `settings` DILARANG menyimpan password/token/API key/kunci enkripsi; `is_secret` hanya metadata; credential & kunci lewat environment/konfigurasi server; tidak di DB/log — aturan lengkap di `docs/database/MIGRATION_STRATEGY.md` §2.1 | Selesai |
| F-09 | `task_swaps` mewajibkan pengganti langsung saat pengajuan | Phase 4 |

## Versi Teknologi Terpasang (terverifikasi)

| Komponen | Versi |
|---|---|
| PHP | 8.3.35 (XAMPP) |
| Laravel Framework | 13.49.0 |
| Laravel Sanctum | 4.5.0 |
| PHPUnit | 12.5.51 |
| Laravel Pint | 1.33.0 |
| Composer | 2.10.3 |
| Node.js | 26.15.0 |
| npm | 11.21.3 |
| Next.js | 16.5.3 (Turbopack build) |
| React | 19.3.1 |
| TypeScript | 5.x (`strict: true`) |
| Tailwind CSS | 4.3.3 |
| shadcn CLI | 4.24.1 (preset radix-nova, paket `shadcn`, `radix-ui`, `cn`) |
| Git | 2.56.1 |
| Database lokal | ✅ MySQL 8.4.13 (service `MySQL84`, port 3306) |

## Hasil Pemeriksaan & Testing Phase 0

| Pemeriksaan | Hasil |
|---|---|
| `php scripts/check-env.php` | **21 OK, 0 FAIL** (Phase 0.1) — Composer/Node ≥ 20.9/npm/Git dijalankan nyata; database: engine MySQL (MariaDB ditolak), versi 8.4.13, database `rt_rw_digital` dapat diakses |
| `php artisan migrate` (framework) | 4 migrasi lulus di MySQL 8.4.13; total 10 tabel (9 tabel framework + `users` scaffold) |
| `phpunit.xml` (database uji) | `DB_CONNECTION=mysql`, `DB_DATABASE=rt_rw_digital_test` — database uji terpisah (bukan sqlite); dijaga `DatabaseConfigurationTest` |
| `php artisan route:list` | `/`, `/up`, `/api/health`, `/sanctum/csrf-cookie` |
| `php artisan test` | **12 tes lulus, 39 assertion** (health endpoint, request id, JSON 404, Sanctum SPA middleware + CSRF cookie, konfigurasi DB MySQL-only) — berjalan di database uji MySQL `rt_rw_digital_test` |
| `php vendor/bin/pint --test` | lulus |
| `GET /api/health` (live `artisan serve`) | 200, JSON amplop, `X-Request-ID` header — **`status: ok`**, database `ok` (driver mysql, versi 8.4.13), storage `ok` |
| `GET /sanctum/csrf-cookie` (live) | 204 No Content + `Set-Cookie: XSRF-TOKEN` (terenkripsi) + cookie sesi; CORS `Access-Control-Allow-Origin` = origin frontend + `Allow-Credentials: true` |
| `npm run lint` | lulus (0 error) |
| `npm run typecheck` | lulus |
| `npm run build` | lulus — static export 6 halaman (`/`, `/_not-found`, `/login`, `/portal`, 404) |
| `npm run dev` + HTTP GET `/`, `/login/`, `/portal/` | 200, `lang="id"`, manifest link terpasang |
| Keamanan repo | tidak ada secret di file yang di-commit (`.env` di-ignore) |

## Hal yang Sengaja Belum Dibuat

- 87 tabel bisnis & seluruh migration skema v1.5
- Login/registrasi/role/Policy nyata (AuthProvider masih `guest`)
- Web installer `/install`
- Semua modul bisnis (AUT/WRG/IUR/KAS/SRT/INF/KGT/TGS/ADU/SOS/DCC/BNS)
- PWA service worker & ikon PNG 192/512 (baru manifest + ikon SVG placeholder)
- Halaman status sistem Ketua RW (SYS-08)

## Langkah Berikutnya (urutan)

1. Putuskan **F-02** (role `petugas_keamanan`) sebelum seeder Phase 1A; **F-01/F-03/F-05** sebelum Phase 3.
2. Mulai **Phase 1A**: migration skema v1.5 per grup (`docs/database/MIGRATION_STRATEGY.md`) + test struktur di MySQL 8.4.13.
3. Lanjut Phase 1B–1E sesuai `docs/IMPLEMENTATION_ROADMAP.md`.

> ✅ Prasyarat environment sudah terpenuhi: MySQL 8.4.13, kredensial `.env`, `check-env` 21/21 OK, migrasi tabel framework berjalan.
> Rincian serah terima Phase 0/0.1 (struktur, konfigurasi, hasil uji, temuan terbuka, perintah): `docs/HANDOFF_PHASE_0.md`.
