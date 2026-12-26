# PROJECT STATUS — RT/RW DIGITAL

**Terakhir diperbarui:** 26 Desember 2026 · **Fase aktif:** Phase 0 selesai, menunggu Phase 1

## Ringkasan

| Area | Status |
|---|---|
| Audit dokumen (PRD, DB Design, SQL) | ✅ selesai (`docs/PROJECT_ANALYSIS.md`, `docs/DATABASE_REVIEW.md`) |
| Pemeriksaan environment | ✅ selesai — MySQL 8.4.13 terpasang (service `MySQL84`, port 3306); kredensial `.env` menunggu disesuaikan |
| Arsitektur & keputusan | ✅ terdokumentasi (`docs/ARCHITECTURE.md`, `ADR-0001.md`) |
| Struktur monorepo | ✅ tersedia |
| Backend Laravel | ✅ terinisialisasi & berjalan (tanpa modul bisnis) |
| Frontend Next.js static export | ✅ terinisialisasi, build `out/` berhasil |
| Konfigurasi MySQL | ✅ `.env.example` & `.env` lokal siap (kredensial user menunggu MySQL 8) |
| Dokumentasi pengembangan & roadmap | ✅ tersedia |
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
- [ ] Kredensial database diisi di `apps/api/.env` (database & user dibuat manual oleh pemilik) dan `php scripts/check-env.php` 0 gagal (**aksi pemilik proyek** — lihat DEVELOPMENT_GUIDE §2)

## Temuan yang Perlu Keputusan Pemilik Produk

| ID | Ringkas | Diperlukan sebelum |
|---|---|---|
| F-01 | Status surat di SQL belum mencakup `rt_rejected`, `printed`, `cancelled` (PRD: Ditolak RT, Dicetak, Dibatalkan) | Phase 3 (Surat) |
| F-02 | Role `petugas_keamanan` ada di seed SQL, tidak ada di PRD | Phase 1A (seeder roles) |
| F-03 | Dua sumber template surat (`letter_types.template_body` vs `letter_templates`) | Phase 3 |
| F-05 | Approval flags `letter_types` vs alur wajib RT→RW | Phase 3 |
| F-04 | Kolom `settings.is_secret` vs larangan rahasia di `settings` | Phase 1 (kebijakan) |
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
| `php scripts/check-env.php` | 18 OK, 1 FAIL — baris database `Access denied` untuk root (kredensial `.env` belum disesuaikan) |
| `php artisan route:list` | `/`, `/up`, `/api/health`, `/sanctum/csrf-cookie` |
| `php artisan test` | **6 tes lulus, 28 assertion** (health endpoint + request id + JSON 404) |
| `php vendor/bin/pint --test` | lulus |
| `GET /api/health` (live `artisan serve`) | 200, JSON amplop, `X-Request-ID` header, database `error` (saat diuji: MySQL 8 belum terpasang/kredensial belum ada), storage `ok` |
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

1. **Pemilik proyek:** sesuaikan `apps/api/.env` dengan database & user yang sudah dibuat manual (DB_DATABASE/DB_USERNAME/DB_PASSWORD) — atau jalankan `scripts/setup-local-db.ps1`.
2. Jalankan `php scripts/check-env.php` → harus 0 gagal (baris database OK, MySQL 8.4.13). Opsional: `cd apps/api; php artisan migrate` untuk menguji koneksi (tabel framework).
3. Putuskan F-02 (role) sebelum seeder; F-01/F-03/F-05 sebelum Phase 3.
4. Mulai **Phase 1A**: migration skema v1.5 per grup (`docs/database/MIGRATION_STRATEGY.md`) + test struktur.
5. Lanjut Phase 1B–1E sesuai `docs/IMPLEMENTATION_ROADMAP.md`.
