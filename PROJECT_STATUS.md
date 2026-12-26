# PROJECT STATUS — RT/RW DIGITAL

**Terakhir diperbarui:** 26 Desember 2026 · **Fase aktif:** Phase 1A.1 + review-fix database test safety guard selesai di branch `feat/phase-1a.1-region-population` — menunggu review sebelum Phase 1A.2

## Ringkasan

| Area | Status |
|---|---|
| Audit dokumen (PRD, DB Design, SQL) | ✅ selesai (`docs/PROJECT_ANALYSIS.md`, `docs/DATABASE_REVIEW.md`) |
| Pemeriksaan environment | ✅ selesai — **22/22 pemeriksaan lulus** (Phase 0.1.2: `DB_CONNECTION` wajib persis `mysql` tanpa default; identitas MySQL resmi via **allowlist pola awalan** `@@version_comment` — `MySQL Community Server - GPL`, `MySQL Enterprise Server - Commercial`, `MySQL Cluster Community Server - GPL` (prefix, case-sensitive); teks yang hanya memuat kata "MySQL" seperti `Not MySQL Compatible Database Server` ditolak; MariaDB/Percona/fork ditolak; versi ≥ 8.0.16; database `rt_rw_digital` cocok) |
| Arsitektur & keputusan | ✅ terdokumentasi (`docs/ARCHITECTURE.md`, `ADR-0001.md`, `ADR-0002-MYSQL-ONLY.md`) |
| Struktur monorepo | ✅ tersedia |
| Backend Laravel | ✅ Phase 1A.1: 7 tabel region/population + 7 model + test; belum ada endpoint bisnis |
| Frontend Next.js static export | ✅ terinisialisasi, build `out/` berhasil |
| Konfigurasi MySQL | ✅ `.env.example` & `.env` lokal siap; user database lokal non-root aktif; database uji `rt_rw_digital_test` tersedia |
| Keputusan MySQL-only (ADR-0002) | ✅ ditegakkan di `check-env.php`, `setup-local-db.ps1`, `.env.example`, `HealthController`, `phpunit.xml`, `DatabaseServerValidator` |
| Keputusan produk F-02 & F-04 | ✅ **F-02**: MVP 7 role PRD, `petugas_keamanan` tidak dibuat/di-permission; **F-04**: rahasia tidak disimpan di `settings` |
| Dokumentasi pengembangan & roadmap | ✅ tersedia (+ `docs/HANDOFF_PHASE_0.md`) |
| Phase 1A.1 — Region & Population | ✅ 8 migration (7 tabel + FK sirkular), 7 model Eloquent, 33 test + review-fix: preflight guard database sebelum RefreshDatabase (17 test guard/metadata tambahan) |
| Modul bisnis (87 tabel, fitur) | 🔄 **7/87 tabel** selesai (Phase 1A.1: region & population); sisanya Phase 1A.2+; **belum ada** fitur/endpoint bisnis |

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
- [x] Kredensial database diisi di `apps/api/.env` (user lokal non-root) dan `php scripts/check-env.php` 0 gagal (19 OK saat Phase 0; 21 OK setelah Phase 0.1; 22 OK sejak Phase 0.1.1)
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

## Checklist Phase 0.1.1 — Final Foundation Hardening & Keputusan F-02 (Definition of Done)

- [x] `DB_CONNECTION` divalidasi eksplisit — wajib ada dan bernilai persis `mysql` (tanpa nilai default); `sqlite`, `mariadb`, kosong, driver lain → FAIL; validasi dilakukan sebelum database dinyatakan siap
- [x] Identitas server dibuktikan dari `VERSION()` + `@@version_comment`: hanya MySQL resmi diterima; MariaDB ditolak eksplisit; Percona/produk fork ditolak; identitas tak dapat dipastikan → FAIL
- [x] Versi minimum MySQL 8.0.16 ditegakkan (8.0.15 gagal; 8.0.16 & 8.4 lulus)
- [x] Database target divalidasi: host/port/nama/username/password dipakai koneksi PDO; `SELECT DATABASE()` harus sama dengan `DB_DATABASE`
- [x] `check-env.php` dan `setup-local-db.ps1` memiliki aturan identitas yang konsisten; script setup berhenti (exit 1) sebelum CREATE/ALTER/GRANT bila pemeriksaan gagal
- [x] Output pemeriksaan tidak pernah memuat password/APP_KEY/secret
- [x] Automated regression test: `tests/Unit/DatabaseServerValidatorTest.php` (11 skenario saat Phase 0.1.1 — menjadi 16 pada Phase 0.1.2) + `tests/Feature/CheckEnvScriptTest.php` (2 test e2e)
- [x] **F-02 diputuskan & terdokumentasi**: MVP hanya 7 role PRD (`ketua_rw`, `sekretaris_rw`, `bendahara_rw`, `ketua_rt`, `sekretaris_rt`, `bendahara_rt`, `warga`); `petugas_keamanan` TIDAK dibuat di seeder MVP, tidak diberi permission, tidak dipakai otorisasi; dipertimbangkan kembali nanti setelah definisi tugas & matriks akses disetujui
- [x] Penyesuaian seed 8→7 dilakukan saat seeder Phase 1A dibuat — `schema_mysql_v1.5.sql` (arsip baseline) TIDAK diubah; rencana seeder Phase 1A: 7 role, idempotent, test memastikan `petugas_keamanan` tidak dibuat (`docs/database/MIGRATION_STRATEGY.md` §2.2)
- [x] Semua quality check dijalankan; tidak ada credential ter-commit; tidak ada migration/modul bisnis baru

## Checklist Phase 0.1.2 — Strict MySQL Product Identification & Documentation Cleanup (Definition of Done)

- [x] Identitas MySQL diperiksa memakai **allowlist pola awalan resmi (case-sensitive)**: `MySQL Community Server - GPL`, `MySQL Enterprise Server - Commercial`, `MySQL Cluster Community Server - GPL` — bukan lagi substring umum `MySQL` (`isOfficialMysqlProduct()`)
- [x] Teks `Not MySQL Compatible Database Server` / `Some Product Using MySQL Protocol` / `Unknown Database Engine` ditolak
- [x] MariaDB & Percona tetap ditolak; identitas kosong/tak jelas tetap ditolak; versi minimum 8.0.16; `DB_CONNECTION=mysql`; validasi database target tetap berlaku
- [x] `scripts/setup-local-db.ps1` memakai allowlist pola yang sama (prefix, case-sensitive) dan tetap berhenti sebelum CREATE/ALTER/GRANT bila gagal
- [x] Automated regression test ditambah (+5 test): 3 pola resmi diterima, prefix + suffix diizinkan, `Not MySQL`/`Some Product`/`Unknown` ditolak, case-sensitivity, MariaDB/Percona ditolak → `DatabaseServerValidatorTest` 16 test; total **30 tes / 101 assertion**
- [x] Angka dokumentasi diselaraskan: environment check **22 OK / 0 FAIL** sebagai hasil terbaru di seluruh dokumen
- [x] Tidak ada credential ter-commit; tidak ada migration/modul bisnis baru; engine database development tidak diubah

## Checklist Phase 1A.1 — Region & Population Migrations (Definition of Done)

- [x] 7 tabel sesuai schema_mysql_v1.5.sql lewat **8 migration**: `rws`, `rts`, `houses`, `households`, `residents`, `resident_events`, `resident_documents` + migration terpisah untuk FK sirkular `fk_households_head_resident`
- [x] `households` dibuat tanpa FK `head_resident_id`; FK ditambahkan setelah `residents` tersedia (`MIGRATION_STRATEGY.md` §2); rollback bersih tanpa tabel/FK yatim
- [x] Kolom, tipe, panjang, nullability, default, PK `BIGINT UNSIGNED AUTO_INCREMENT`, unique `uq_*`, index `idx_*`, 12 FK internal, nama constraint sesuai SQL v1.5
- [x] 4 CHECK constraint ditegakkan MySQL: `chk_households_status`, `chk_residents_gender`, `chk_residents_status`, `chk_resident_events_type` (dibuktikan test data invalid ditolak)
- [x] Kolom sensitif sesuai skema: ciphertext `TEXT`; HMAC **`BINARY(32)`** diverifikasi di MySQL (`information_schema`: `binary(32)`, bukan BLOB); tanpa kolom plaintext NIK/KK/HP
- [x] FK ditunda TIDAK dipasang: `rws.logo_file_id` + `resident_documents.file_id` (Phase 1A.3 — `stored_files`), `resident_events.recorded_by` + `resident_documents.uploaded_by` (Phase 1A.2 — `users` v1.5); diuji `test_deferred_foreign_keys_are_not_installed_yet`
- [x] 7 model Eloquent (`Rw`, `Rt`, `House`, `Household`, `Resident`, `ResidentEvent`, `ResidentDocument`): `$fillable` eksplisit, casts, relasi `belongsTo`/`hasMany`/`hasOne`/`headOfHousehold`, `SoftDeletes` (households/residents), `UPDATED_AT = null` (resident_events/resident_documents), kolom sensitif `$hidden`; tanpa accessor enkripsi, tanpa relasi ke StoredFile
- [x] Migration framework tidak diubah (`users` scaffold dipertahankan → diganti Phase 1A.2); tidak ada controller/service/FormRequest/Policy/resource/route API/frontend baru
- [x] Test: 3 file baru — `RegionPopulationSchemaTest` (14), `RegionPopulationModelTest` (8), `RegionPopulationIntegrityTest` (11) → total **63 tes lulus / 449 assertion** di MySQL `rt_rw_digital_test`
- [x] Verifikasi DB: MySQL 8.4.13; `migrate:fresh` → `rollback --step=8` (0 tabel region tersisa) → `migrate` ulang sukses **hanya di `rt_rw_digital_test`**; `migrate` aditif non-destruktif ke dev `rt_rw_digital` → **17 tabel**; `migrate:status` 12 migration `Ran`

## Review Fix Phase 1A.1 — Database Test Safety Guard (selesai)

- [x] **Preflight guard di `apps/api/tests/TestCase.php`** (`setUpTraits()` override): bila test memakai `RefreshDatabase`, `Tests\Support\TestDatabaseSafetyGuard` memvalidasi konfigurasi lalu koneksi aktual **SEBELUM `parent::setUpTraits()`** — `refreshDatabase()`/migrate:fresh tidak pernah dieksekusi bila gagal (fail closed)
- [x] Validasi konfigurasi tanpa membuka koneksi: `APP_ENV` = `testing`, `database.default` = `mysql`, `database.connections.mysql.driver` = `mysql`, `database.connections.mysql.database` persis `rt_rw_digital_test` (menolak `rt_rw_digital`/kosong/database lain), `DB_URL` kosong/null
- [x] Verifikasi koneksi aktual: driver `mysql` + `SELECT DATABASE()` = `rt_rw_digital_test`; pesan kegagalan menyebut penghentian demi keselamatan database TANPA username/password/APP_KEY/URL
- [x] `phpunit.xml`: `force="true"` pada `APP_ENV`, `DB_CONNECTION`, `DB_DATABASE`, `DB_URL` **+ pasangan `<server>`** untuk keempatnya — sebab di PHPUnit 12 `force="true"` hanya meng-override `putenv`+`$_ENV`, sedangkan Env Laravel (immutable) membaca `$_SERVER` lebih dulu (env eksternal Windows masuk `$_SERVER`)
- [x] Test guard: `tests/Unit/TestDatabaseSafetyGuardTest.php` (13 test: positif + negatif config/aktual/URL/case environment, tanpa koneksi DB) + `tests/Feature/DatabaseSafetyGuardTest.php` (3 test: urutan preflight vs bootstrap trait via `TraitBootstrapProbe`, preflight positif koneksi aktual `rt_rw_digital_test`, verifikasi force+server xml)
- [x] Simulasi override env sementara `DB_DATABASE=rt_rw_digital`: suite tetap **80 tes lulus / 964 assertion** di `rt_rw_digital_test`; dev `rt_rw_digital` tidak menerima migration/refresh (tetap **17 tabel**, 12 migrasi `Ran`); env sementara dihapus setelah simulasi
- [x] Metadata lengkap 7 tabel diuji (`test_full_column_metadata_matches_schema_and_timestamp_policy`): `column_type` + panjang VARCHAR/CHAR, `data_type`, nullability, default value, auto_increment, unsigned, tipe date/timestamp, HMAC `binary(32)`, ciphertext `text`; keputusan timestamp §4 diuji eksplisit (created_at/updated_at nullable tanpa default DB; created_at `CURRENT_TIMESTAMP` pada resident_events/resident_documents)
- [x] Total suite: **80 tes / 964 assertion** (sebelumnya 63/449); Pint lulus; dokumen sumber v1.5 tidak diubah

## Temuan yang Perlu Keputusan Pemilik Produk

| ID | Ringkas | Diperlukan sebelum |
|---|---|---|
| F-01 | Status surat di SQL belum mencakup `rt_rejected`, `printed`, `cancelled` (PRD: Ditolak RT, Dicetak, Dibatalkan) | Phase 3 (Surat) |
| F-02 | ✅ **Diputuskan (Phase 0.1.1):** MVP hanya 7 role PRD (`ketua_rw`, `sekretaris_rw`, `bendahara_rw`, `ketua_rt`, `sekretaris_rt`, `bendahara_rt`, `warga`); `petugas_keamanan` TIDAK dibuat di seeder MVP, tidak diberi permission, tidak dipakai otorisasi; dipertimbangkan kembali nanti setelah definisi tugas & matriks akses disetujui. Seeder Phase 1A: 7 role, idempotent, + test memastikan role tidak dibuat; SQL v1.5 (arsip) tidak diubah | Selesai — diterapkan di seeder Phase 1A (`MIGRATION_STRATEGY.md` §2.2) |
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
| `php scripts/check-env.php` | **22 OK, 0 FAIL** (Phase 0.1.2) — perintah nyata; DB: `DB_CONNECTION = mysql` (tanpa default), engine MySQL resmi via allowlist pola `@@version_comment` (`8.4.13 | MySQL Community Server - GPL`), versi ≥ 8.0.16, database target cocok `rt_rw_digital` (MariaDB/Percona/fork/teks "Not MySQL ..." ditolak); simulasi `DB_CONNECTION=sqlite` → 4 FAIL, exit 1 |
| `php artisan migrate` | Phase 0: 4 migrasi framework; **Phase 1A.1: 8 migrasi region & population (batch 2)** → dev `rt_rw_digital` kini **17 tabel** (10 framework/scaffold + 7 baru); `migrate:status`: 12 migration `Ran` |
| Migrasi Phase 1A.1 (`database/migrations/2026_12_26_1000*`) | 7 tabel + FK sirkular; `binary(32)` HMAC & `text` ciphertext terverifikasi di MySQL (dev); 4 CHECK aktif; 12 FK internal; 4 FK ditunda; 4 constraint/index sesuai schema v1.5 |
| Rollback & migrate ulang (khusus test DB) | `migrate:fresh` → `migrate:rollback --step=8` (0 tabel region tersisa; base 10 tabel) → `migrate` ulang (batch 2) → 17 tabel — dijalankan hanya di `rt_rw_digital_test` |
| `phpunit.xml` (database uji) | `DB_CONNECTION=mysql`, `DB_DATABASE=rt_rw_digital_test`, `DB_URL=` dengan `force="true"` + pasangan `<server>` (tidak dapat ditimpa env eksternal); dijaga `DatabaseConfigurationTest` + preflight guard `TestCase::setUpTraits()` |
| `php artisan route:list` | `/`, `/up`, `/api/health`, `/sanctum/csrf-cookie` (tidak ada route bisnis baru) |
| `php artisan test` | **80 tes lulus, 964 assertion** (63 Phase 1A.1 + 13 unit `TestDatabaseSafetyGuardTest` + 3 feature `DatabaseSafetyGuardTest` + 1 metadata lengkap) — berjalan di database uji MySQL `rt_rw_digital_test`; preflight guard dijalankan sebelum RefreshDatabase |
| Simulasi override `DB_DATABASE=rt_rw_digital` (env eksternal sementara) | Suite tetap **80 lulus / 964 assertion** (PHPUnit memakai `rt_rw_digital_test`; preflight mengonfirmasi `SELECT DATABASE()` = `rt_rw_digital_test`); dev DB tetap 17 tabel / 12 migrasi `Ran` — tanpa migration/refresh; env sementara dihapus |
| `php vendor/bin/pint --test` | lulus |
| `GET /api/health` (live `artisan serve`) | 200, JSON amplop, `X-Request-ID` header — **`status: ok`**, database `ok` (driver mysql, versi 8.4.13), storage `ok` |
| `GET /sanctum/csrf-cookie` (live) | 204 No Content + `Set-Cookie: XSRF-TOKEN` (terenkripsi) + cookie sesi; CORS `Access-Control-Allow-Origin` = origin frontend + `Allow-Credentials: true` |
| `npm run lint` | lulus (0 error) |
| `npm run typecheck` | lulus |
| `npm run build` | lulus — static export 6 halaman (`/`, `/_not-found`, `/login`, `/portal`, 404) |
| `npm run dev` + HTTP GET `/`, `/login/`, `/portal/` | 200, `lang="id"`, manifest link terpasang |
| Keamanan repo | tidak ada secret di file yang di-commit (`.env` di-ignore) |

## Hal yang Sengaja Belum Dibuat

- 80 tabel bisnis tersisa (Phase 1A.2+: roles, users v1.5, user_roles, kk_claims, organization_positions, officer_terms, stored_files, settings, audit_logs, notifications, dst.) — 7 tabel region & population sudah selesai di Phase 1A.1
- Login/registrasi/role/Policy nyata (AuthProvider masih `guest`)
- Web installer `/install`
- Semua modul bisnis (AUT/WRG/IUR/KAS/SRT/INF/KGT/TGS/ADU/SOS/DCC/BNS)
- PWA service worker & ikon PNG 192/512 (baru manifest + ikon SVG placeholder)
- Halaman status sistem Ketua RW (SYS-08)

## Langkah Berikutnya (urutan)

1. ✅ **F-02 sudah diputuskan (Phase 0.1.1)**: 7 role MVP, tanpa `petugas_keamanan` (`docs/database/MIGRATION_STRATEGY.md` §2.2). Putuskan **F-01/F-03/F-05** sebelum Phase 3.
2. ✅ **Phase 1A.1 selesai**: 7 tabel region & population + 7 model + 33 test (lihat checklist di atas). Berikutnya **Phase 1A.2**: roles, users v1.5 (ganti scaffold), user_roles, kk_claims, organization_positions, officer_terms + seeder **7 role** (idempotent; test memastikan `petugas_keamanan` tidak dibuat) + FK ditunda `resident_events.recorded_by` & `resident_documents.uploaded_by`.
3. **Phase 1A.3**: stored_files, settings (aturan rahasia §2.1), audit_logs, notifications + FK ditunda `rws.logo_file_id` & `resident_documents.file_id`.
4. Lanjut Phase 1B–1E sesuai `docs/IMPLEMENTATION_ROADMAP.md`.

> ✅ Prasyarat environment sudah terpenuhi: MySQL 8.4.13, kredensial `.env`, `check-env` 22/22 OK, migrasi tabel framework berjalan.
> Rincian serah terima Phase 0/0.1 (struktur, konfigurasi, hasil uji, temuan terbuka, perintah): `docs/HANDOFF_PHASE_0.md`.
> Phase 1A.1 (branch `feat/phase-1a.1-region-population`): 8 migration (7 tabel + FK sirkular), 7 model, total 63 tes / 449 assertion; dev DB aditif 17 tabel; FK ditunda menunggu Phase 1A.2 (`users`) & 1A.3 (`stored_files`) — lihat `docs/database/MIGRATION_STRATEGY.md` §7.
