# PROJECT STATUS — RT/RW DIGITAL

**Terakhir diperbarui:** 31 Desember 2026 · **Fase terakhir yang selesai:** Phase 1A.5 — Dues, Payments & Credits (1A.5a–1A.5d; `dues` sudah merged via PR #16, `payments`/`payment_logs`/`payment_allocations`/`household_credit_ledger`/`credit_allocations` pada branch `feat/phase-1a.5b-payments`, PR terbuka belum di-merge) · **Berikutnya:** Phase 1B — Layanan identitas & file privat

## Ringkasan

| Area | Status |
|---|---|
| Audit dokumen (PRD, DB Design, SQL) | ✅ selesai (`docs/PROJECT_ANALYSIS.md`, `docs/DATABASE_REVIEW.md`) |
| Pemeriksaan environment | ✅ selesai — **22/22 pemeriksaan lulus** (Phase 0.1.2: `DB_CONNECTION` wajib persis `mysql` tanpa default; identitas MySQL resmi via **allowlist pola awalan** `@@version_comment` — `MySQL Community Server - GPL`, `MySQL Enterprise Server - Commercial`, `MySQL Cluster Community Server - GPL` (prefix, case-sensitive); teks yang hanya memuat kata "MySQL" seperti `Not MySQL Compatible Database Server` ditolak; MariaDB/Percona/fork ditolak; versi ≥ 8.0.16; database `rt_rw_digital` cocok) |
| Arsitektur & keputusan | ✅ terdokumentasi (`docs/ARCHITECTURE.md`, `ADR-0001.md`, `ADR-0002-MYSQL-ONLY.md`) |
| Struktur monorepo | ✅ tersedia |
| Backend Laravel | ✅ **Phase 1A.5 selesai di level skema** (grup 06 `dues_payments_credit`): 1A.5a `dues` sudah merged ke `main` (PR #16, merge commit `1907659`); 1A.5b `payments` & `payment_logs`, 1A.5c `payment_allocations`, 1A.5d `household_credit_ledger` & `credit_allocations` diimplementasikan pada branch `feat/phase-1a.5b-payments` (PR terbuka, belum di-merge). Total **35/87 tabel bisnis terimplementasi** (30 merged + 5 pada PR terbuka); belum ada endpoint/service/Policy bisnis |
| Frontend Next.js static export | ✅ terinisialisasi, build `out/` berhasil |
| Konfigurasi MySQL | ✅ `.env.example` & `.env` lokal siap; user database lokal non-root aktif; database uji `rt_rw_digital_test` tersedia |
| Keputusan MySQL-only (ADR-0002) | ✅ ditegakkan di `check-env.php`, `setup-local-db.ps1`, `.env.example`, `HealthController`, `phpunit.xml`, `DatabaseServerValidator` |
| Keputusan produk F-02 & F-04 | ✅ **F-02**: MVP 7 role PRD, `petugas_keamanan` tidak dibuat/di-permission; **F-04**: rahasia tidak disimpan di `settings` |
| Dokumentasi pengembangan & roadmap | ✅ tersedia (+ `docs/HANDOFF_PHASE_0.md`) |
| Phase 1A.1 — Region & Population | ✅ 8 migration (7 tabel + FK sirkular), 7 model Eloquent, 33 test + review-fix: preflight guard database sebelum RefreshDatabase (17 test guard/metadata tambahan) |
| Phase 1A.2.1 — Auth Core | ✅ **Merged ke `main` melalui PR #3** — 4 migration (`roles`, `users` v1.5, `user_roles`, 2 FK users), 3 model (`Role`, `User`, `UserRole`), `RoleSeeder` 7 role idempotent, 29 test Auth Core (total suite saat itu **109 tes / 1363 assertion**); dev 19 tabel / 16 migration `Ran`; seeder dev 2× identik |
| Phase 1A.2.2 — Claims & Organization | ✅ **Merged ke `main` melalui PR #4** (merge commit `8c0199302195cf364fa01ca5302dc5e21786e833`) — 3 migration (`kk_claims`, `organization_positions`, `officer_terms`), 3 model (`KkClaim`, `OrganizationPosition`, `OfficerTerm`) + relasi balik di 5 model lama, 25 test (schema 11 / model 6 / integrity 8); suite **134 tes / 1823 assertion**; dev 22 tabel / 19 migration `Ran`; FK `officer_terms.photo_file_id` ditunda ke Phase 1A.3 (selesai di 1A.3b — PR #7) |
| Phase 1A.3 — Files & System | ✅ **Selesai (1A.3a–1A.3e) dan seluruhnya merged ke `main`** — 1A.3a Stored Files (PR #6), 1A.3b Deferred File FKs (PR #7), 1A.3c Settings (PR #8), 1A.3d Audit Logs (PR #9), **1A.3e Notifications (PR #15, merge commit `55f3834cc985ca53ed932c9183c01284e7c31029`)**; grup 03 tuntas di level skema dan sudah menjadi bagian `main` |
| Phase 1A.4 — Cash Schema | ✅ **1A.4a–1A.4d selesai & merged** (PR #10–#13): 12 tabel cash + model + relasi; grup 06 `dues_payments_credit` selesai di level skema melalui Phase 1A.5a–1A.5d (`dues` merged PR #16; lima tabel lain pada PR terbuka branch `feat/phase-1a.5b-payments`) |
| Modul bisnis (87 tabel, fitur) | 🔄 **30/87 tabel bisnis sudah merged ke `main`** (Phase 1A.1–1A.4d, PR #2–#13 + 1A.3e `notifications`, PR #15 + 1A.5a `dues`, PR #16): 7 Region & Population (1A.1), 6 Auth & Organization (1A.2), 4 Files & System (1A.3a–1A.3e), 12 Cash (1A.4a–1A.4d), 1 Dues (1A.5a). **+5 tabel pada PR terbuka Phase 1A.5b–1A.5d: `payments`, `payment_logs`, `payment_allocations`, `household_credit_ledger`, `credit_allocations`** → total implementasi termasuk PR terbuka **35/87**. **52 tabel belum diimplementasikan** — grup 07–12. **Belum ada** fitur/endpoint bisnis |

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

## Checklist Phase 1A.2.1 — Auth Core (Definition of Done)

- [x] 4 migration baru batch 3 bersifat aditif/non-destruktif: `2026_12_26_200001_create_roles_table`, `2026_12_26_200002_alter_users_table_to_v15_schema` (guard fail-closed: `users` harus kosong; hapus `name` scaffold; kolom/unique/index/FK/CHECK v1.5), `2026_12_26_200003_create_user_roles_table`, `2026_12_26_200004_add_users_foreign_keys_to_region_population_tables`
- [x] `roles`: 7 kolom, PK `id`, unique `uq_roles_code`; `users` v1.5: 19 kolom tanpa `name`, `phone_hmac BINARY(32)`, `phone_ciphertext TEXT`, default `account_status=pending`, `must_change_password=0`, `failed_login_count=0`; `user_roles`: 11 kolom; semua InnoDB + `utf8mb4_unicode_ci`
- [x] Index `users`: 4 unique (`uq_users_email`, `uq_users_household`, `uq_users_username`, `uq_users_phone_hmac`), `idx_users_status`; unique scaffold `users_email_unique` terhapus. Index `user_roles`: `uq_user_role_scope`, `idx_user_roles_user_status`, `idx_user_roles_rt`, `idx_user_roles_rw`
- [x] FK auth lengkap 9: `fk_users_household` (RESTRICT), `fk_users_created_by` (SET NULL), 5 FK `user_roles` (4 RESTRICT + `assigned_by` SET NULL), serta 2 FK Phase 1A.1 yang diselesaikan: `fk_resident_events_recorder` (RESTRICT) dan `fk_resident_documents_uploader` (SET NULL); FK `stored_files` (`rws.logo_file_id`, `resident_documents.file_id`) tetap ditunda Phase 1A.3
- [x] 3 CHECK constraint aktif & diuji menolak data invalid: `chk_users_status`, `chk_user_roles_dates`, `chk_user_roles_status`
- [x] Model `Role`, `UserRole` baru; `User` disesuaikan ke skema v1.5 (`HasApiTokens`, `SoftDeletes`, `$fillable` eksplisit, cast, relasi, `$hidden` `password`/`remember_token`/`phone_ciphertext`/`phone_hmac`, tanpa accessor enkripsi); `UserFactory` tanpa `name`; `DatabaseSeeder` hanya memanggil `RoleSeeder` (tanpa user dummy)
- [x] `RoleSeeder` tepat 7 role MVP berbasis `updateOrCreate` pada unique `code` (aditif, idempotent, tidak menghapus/menimpa data lain); `petugas_keamanan` tidak dibuat; role tidak diubah di `schema_mysql_v1.5.sql` (arsip baseline)
- [x] Batasan MySQL didokumentasikan (`MIGRATION_STRATEGY.md` §9): `uq_user_role_scope` memuat kolom nullable `rw_id`/`rt_id`, sehingga duplikat scope NULL tidak ditolak DB dan wajib ditegakkan di Service Layer Phase 1C; diuji eksplisit di `AuthCoreIntegrityTest`
- [x] 29 test baru Auth Core: `AuthCoreSchemaTest` (11), `AuthCoreModelTest` (7), `AuthCoreIntegrityTest` (8), `RoleSeederTest` (3); seluruh suite **109 tes lulus / 1363 assertion** di MySQL `rt_rw_digital_test`; rollback/fresh hanya di `rt_rw_digital_test` (19 tabel, verifikasi bersih), tidak ada operasi destruktif di dev
- [x] Verifikasi dev `rt_rw_digital`: koneksi aktif MySQL 8.4.13 (`DB_CONNECTION=mysql`, `SELECT DATABASE()` = `rt_rw_digital`); **19 tabel**, **16 migration `Ran`** (batch 1–3); schema/fk/check terverifikasi via `information_schema`
- [x] `RoleSeeder` dijalankan spesifik 2× di dev (`php artisan db:seed --class=RoleSeeder`): run 1 → 7 role id 1–7; run 2 → tetap 7 role, id/isi/timestamp identik (SHA-256 baris `2c31db221d68b2fa25e2d07cc384db23d2963fc7c609bfafd4067b0a63e4edf2`), tanpa duplikasi, `petugas_keamanan` tidak ada, `users` tetap 0 baris
- [x] Quality gate: `php -l` seluruh 18 file PHP berubah/baru lolos; `pint --test` lulus; `php artisan test` **109 lulus / 1363 assertion**; dokumentasi `PROJECT_STATUS.md`, `IMPLEMENTATION_ROADMAP.md`, `MIGRATION_STRATEGY.md` §9 diperbarui; dokumen sumber v1.5 tidak diubah
- [x] Scope dijaga: belum masuk Phase 1A.2.2 (`kk_claims`, `organization_positions`, `officer_terms`), belum ada endpoint/service/controller/Policy/FormRequest/route API/frontend baru; commit & push ke branch `feat/phase-1a.2.1-auth-core`

## Checklist Phase 1A.2.2 — Claims & Organization (Definition of Done)

- [x] 3 migration baru batch 4 bersifat aditif/non-destruktif: `2026_12_26_200005_create_kk_claims_table`, `2026_12_26_200006_create_organization_positions_table`, `2026_12_26_200007_create_officer_terms_table`
- [x] Tiga tabel baru terverifikasi di `information_schema`: `kk_claims` (21 kolom, default `claim_type=existing`/`status=pending`), `organization_positions` (9 kolom, `sort_order` default 0, `is_public` default 1), `officer_terms` (11 kolom, `term_start` NOT NULL, `term_end` NULL); ketiganya InnoDB + `utf8mb4_unicode_ci`
- [x] 11 FK aktif sesuai DDL v1.5: 7 pada `kk_claims` (`fk_kk_claims_user`, `_requested_household`, `_requested_house`, `_active_household`, `_requested_rt`, `_approved_household`, `_reviewed_by`; 5 RESTRICT + `requested_house` & `reviewed_by` SET NULL), 2 pada `organization_positions` (`fk_positions_rw`, `fk_positions_rt` RESTRICT), 2 pada `officer_terms` (`fk_officer_terms_position` RESTRICT, `fk_officer_terms_user` SET NULL)
- [x] 4 CHECK constraint aktif & diuji menolak data invalid: `chk_kk_claim_type`, `chk_kk_claim_status`, `chk_positions_scope`, `chk_officer_terms_dates`
- [x] Unique & index sesuai DDL: `uq_kk_claims_active_household`, `uq_kk_claims_active_hmac`, `idx_kk_claims_user_status`, `idx_kk_claims_rt_status`, `idx_kk_claims_kk_hmac`, `idx_positions_scope`, `idx_officer_terms_position`, `idx_officer_terms_user`
- [x] 3 model baru: `KkClaim` (cast `reviewed_at`, `$hidden` ciphertext/HMAC, tanpa cast HMAC agar byte `BINARY(32)` utuh), `OrganizationPosition` (cast `sort_order` integer, `is_public` boolean), `OfficerTerm` (cast `term_start`/`term_end` date)
- [x] Seluruh relasi balik aditif ditambahkan tanpa mengubah migration fase sebelumnya: `User` → `kkClaims`, `reviewedKkClaims`, `officerTerms`; `Household` → `kkClaimsAsRequested`, `kkClaimsAsActive`, `kkClaimsAsApproved`; `House` → `kkClaimsAsRequested`; `Rt` → `kkClaimsAsRequested`, `organizationPositions`; `Rw` → `organizationPositions`
- [x] Batasan NULL pada unique index didokumentasikan (`MIGRATION_STRATEGY.md` §10): lock `active_household_id`/`active_claim_hmac` bernilai NULL boleh berulang (semantik MySQL), duplikasi klaim aktif tetap ditolak; diuji di `ClaimsOrganizationIntegrityTest`
- [x] Case-insensitivity kolasi `utf8mb4_unicode_ci` dicatat sebagai perilaku baseline (bukan deviasi): CHECK memperlakukan `'EXISTING'` = `'existing'`; normalisasi nilai wajib di Service Layer Phase 1C
- [x] 25 test baru: `ClaimsOrganizationSchemaTest` (11 — struktur/metadata/index/FK/CHECK/FK foto tertunda), `ClaimsOrganizationModelTest` (6 — tabel/fillable/cast/hidden/relasi), `ClaimsOrganizationIntegrityTest` (8 — FK/aturan hapus/unique/CHECK/scope/tanggal/`photo_file_id`); seluruh suite **134 tes lulus / 1823 assertion** di MySQL `rt_rw_digital_test`
- [x] Migration development diterapkan secara aditif: `php artisan migrate` di `rt_rw_digital` → 3 migration `DONE` (batch 4), **22 tabel**, **19 migration `Ran`**, 0 duplikat, 0 pending; tanpa `migrate:fresh`/`db:wipe`/`rollback`/`DROP`/`TRUNCATE`
- [x] Struktur dev diverifikasi read-only via `information_schema`: 11 FK, 4 CHECK, 2 unique, index bisnis lengkap, `officer_terms.photo_file_id` **nullable tanpa FK**, InnoDB + `utf8mb4_unicode_ci`; `stored_files` tetap belum dibuat
- [x] Quality gate: `php artisan test` **134 lulus / 1823 assertion**; `pint --test` lulus tanpa pelanggaran; `php -l` 14 file PHP berubah/baru lolos; `git diff --check` bersih setelah perbaikan blank line EOF
- [x] Dokumentasi diperbarui: `MIGRATION_STRATEGY.md` (§3 status grup 02, §9 tanda 1A.2.1 merged, §10 baru), `PROJECT_STATUS.md`, `docs/IMPLEMENTATION_ROADMAP.md`; dokumen sumber v1.5 (PRD, DB Design, `schema_mysql_v1.5.sql`) **tidak diubah**
- [x] Batasan fase dijaga: FK `officer_terms.photo_file_id` ditunda ke Phase 1A.3 (selesai di 1A.3b — PR #7); belum ada endpoint/controller/service/route/Policy/FormRequest/notifikasi/upload/enkripsi identitas
- [x] **PR Phase 1A.2.2 sudah di-merge ke `main` melalui PR #4** (merge commit `8c0199302195cf364fa01ca5302dc5e21786e833`, 27 Desember 2026) — Phase 1A.2.2 tuntas secara administratif

## Checklist Phase 1A.3 — Files & System (1A.3a–1A.3e selesai; U-06 disetujui Product Owner)

- [x] **1A.3a — Stored Files (merged via PR #6, merge commit `392845cf46681ea153e70d41c2d3eb3650238b57`):** migration `2026_12_27_300001_create_stored_files_table` → tabel `stored_files` (InnoDB, `utf8mb4_unicode_ci`; unique `uq_stored_files_path` (disk, storage_path); CHECK `chk_stored_files_classification` ∈ public/internal/personal/sensitive; `sha256_hash` BINARY(32) nullable; `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP & `deleted_at` nullable = pengecualian §4 terdokumentasi); model `StoredFile` (`$timestamps = false`, SoftDeletes, FK `fk_stored_files_uploader` SET NULL, relasi `uploader()`). Test: `StoredFilesSchemaTest` (14), `StoredFileModelTest` (8), `StoredFileIntegrityTest` (12).
- [x] **1A.3b — Deferred File Foreign Keys (merged via PR #7, merge commit `826db0a685d1a2758324e22f2fa6f534242dacfe`):** migration `2026_12_27_300002_add_stored_files_foreign_keys_to_existing_tables` memasang 3 FK: `fk_rws_logo_file` (`rws.logo_file_id`, SET NULL), `fk_resident_documents_file` (`resident_documents.file_id`, RESTRICT), `fk_officer_terms_photo` (`officer_terms.photo_file_id`, SET NULL) + index pendukung; relasi aditif pada `Rw`/`ResidentDocument`/`OfficerTerm`/`StoredFile` (`logoFile()`, `file()`, `photoFile()`, `rwLogos()`, `residentDocuments()`, `officerPhotos()`); test baru `StoredFilesMigrationTest` (4) + pemutakhiran test fase sebelumnya.
- [x] **1A.3c — Settings (merged via PR #8, merge commit `3edeb840f8ac4b385f4606d3f577bc7b26938653`):** migration `2026_12_28_300001_create_settings_table` → tabel `settings` (unique `uq_settings_key`; FK `fk_settings_updated_by` SET NULL; timestamp Eloquent per §4); model `Setting` (cast `is_secret` boolean, tanpa cast `setting_value`/`value_type`, tanpa SoftDeletes, relasi `updatedBy()`); relasi balik `User::settingsUpdated()`. **F-04 dipatuhi**: tidak menyimpan rahasia (password/token/API key/kunci enkripsi) di `settings`; tidak ada `SettingSeeder`/key default yang dibuat. Test: `SettingsSchemaTest` (11), `SettingModelTest` (5), `SettingIntegrityTest` (6).
- [x] **1A.3d — Audit Logs (merged via PR #9, merge commit `a8a2e3f25ace393ca1aa248645acc065731fd114`):** migration `2026_12_28_300003_create_audit_logs_table` → tabel `audit_logs` (13 kolom urutan baseline; `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, tanpa `updated_at`/ON UPDATE; `ip_address` VARBINARY(16); FK `fk_audit_rw`/`fk_audit_rt`/`fk_audit_user` SET NULL; index `idx_audit_user_time`, `idx_audit_entity`, `idx_audit_scope_time`); model `AuditLog` (`UPDATED_AT = null`, cast JSON `before_data`/`after_data`, menyembunyikan `before_data`, `after_data`, `ip_address`, `user_agent` dari serialisasi; relasi `rw()`, `rt()`, `user()`); relasi balik `auditLogs()` pada `Rw`/`Rt`/`User`. Test: `AuditLogsSchemaTest` (13), `AuditLogModelTest` (9), `AuditLogIntegrityTest` (11) — 33 test / 196 assertion; privasi mengikuti Database Design §10.3 (sanitasi data before/after adalah tanggung jawab Audit Writer/Service fase berikutnya).
- [x] **1A.3e — Notifications (merged ke `main` melalui PR #15, merge commit `55f3834cc985ca53ed932c9183c01284e7c31029`):** migration `2026_12_28_300004_create_notifications_table` → tabel `notifications` sesuai baseline (10 kolom; `notification_type` VARCHAR(50), `title` VARCHAR(180), `message` TEXT, `target_type` VARCHAR(80) nullable, `target_id` BIGINT UNSIGNED nullable TANPA FK, `priority` VARCHAR(15) DEFAULT 'normal', `read_at` DATETIME nullable; `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP per §4 — tanpa `updated_at`); index `idx_notifications_user_read` (user_id, read_at, created_at); FK `fk_notifications_user` (user_id → users.id, ON DELETE RESTRICT); CHECK `chk_notifications_priority` ∈ low/normal/high/urgent. Model `Notification` (`UPDATED_AT = null`, cast `read_at`/`created_at` datetime, `$fillable` eksplisit — model domain Eloquent, bukan pengganti facade/trait Laravel Notification) + relasi `user()` dan balik `User::notifications()`. Test: `NotificationsSchemaTest` (10), `NotificationModelTest` (7), `NotificationsIntegrityTest` (10) — 27 test / 155 assertion; full suite **521 tes / 4742 assertion**. **Keputusan U-06:** kanal MVP hanya in-app; satu baris per penerima; jenis awal `sos.created` & `dcc.finding_created`; prioritas SOS `urgent`, DCC `normal`; status baca via `read_at`; polling dashboard maks 30 dtk; SOS mencatat notifikasi langsung setelah transaksi SOS berhasil; DCC boleh memakai Laravel database queue; tanpa penghapusan otomatis sebelum kebijakan retensi U-11; WhatsApp/SMS/email/push/WebSocket/SSE di luar MVP. **Mekanisme pengiriman (dispatcher), polling, queue worker, dan API notifikasi tetap pekerjaan fase berikutnya.** **Grup 03 tuntas di level skema dan sudah merged ke `main`.**
- [x] **Fitur bisnis 1A.3 yang tetap belum dibuat:** tidak ada `StoredFileService`/endpoint upload, tidak ada Audit Writer/Service/observer/listener/middleware, tidak ada `SettingSeeder`, tidak ada notification dispatcher/pengiriman notifikasi, SOS service, DCC service, polling frontend, queue worker, maupun API notifikasi.
- [x] **DB dev (verifikasi read-only 31 Desember 2026):** `rt_rw_digital` aktual **41 tabel / 40 migration `Ran`** (batch 1=4, 2=8, 3=4, 4=3, 5=21); migration 1A.3–1A.4d termasuk `notifications` sudah diterapkan aditif pada batch 5. Tidak ada operasi destruktif; 1A.5c–1A.5d belum diterapkan.

## Checklist Phase 1A.4 — Cash Schema (1A.4a–1A.4d selesai)

- [x] **1A.4a — Cash Accounts & Cash Categories (merged via PR #10, merge commit `7e1ba990f7c8207e2ea31e15968a7bff6ee194a2`):** migration `2026_12_28_400001_create_cash_accounts_table` (11 kolom; unique `uq_cash_accounts_code` (rw_id, account_code); index `idx_cash_accounts_scope`; FK `fk_cash_accounts_rw`/`fk_cash_accounts_rt` RESTRICT, `fk_cash_accounts_creator` SET NULL; CHECK `chk_cash_accounts_scope`, `chk_cash_accounts_kind` ∈ cash/bank/other) & `400002_create_cash_categories_table` (10 kolom; unique `uq_cash_categories_code` (rw_id, cash_account_id, category_code); index `idx_cash_categories_type`; FK `fk_cash_categories_rw`/`fk_cash_categories_account` RESTRICT; CHECK `chk_cash_categories_type` ∈ income/expense); model `CashAccount`, `CashCategory` (`$fillable` eksplisit, cast `is_active` boolean, `sort_order` integer, tanpa SoftDeletes); relasi balik aditif `Rw::cashAccounts()/cashCategories()`, `Rt::cashAccounts()`, `User::cashAccountsCreated()`. Test: 53 (schema 16 / model 8 / integrity 29) / 335 assertion.
- [x] **1A.4b — Due Types & Targets (merged via PR #11, merge commit `20c27513f3ffa77f50bc8592ef9c373ee3559180`):** migration `400003`–`400006` → tabel `due_types` (unique `uq_due_types_rw_code`; index `idx_due_types_active`; FK `fk_due_types_rw` RESTRICT, `fk_due_types_creator` SET NULL; CHECK `chk_due_types_billing` recurring/incidental, `_frequency` monthly/once, `_target` all_active/selected_rts/selected_households, `_due_day` 1–31 atau NULL, `_advance` max_advance_months ≤ 3), `due_type_rt_targets` (unique `uq_due_type_rt_target`; FK RESTRICT), `due_type_household_targets` (unique `uq_due_type_household_target`; FK RESTRICT), `due_type_cash_accounts` (unique `uq_due_type_cash_account`; index `idx_due_type_cash_default`; FK RESTRICT); model `DueType` (`rw()`, `creator()`, `rtTargets()`, `householdTargets()`, `cashAccountTargets()`), `DueTypeRtTarget`, `DueTypeHouseholdTarget`, `DueTypeCashAccount` + relasi balik `CashAccount::dueTypeTargets()`. Test: `DueTypesSchemaTest` (23), `DueTypeModelTest` (11), `DueTypeIntegrityTest` (43).
- [x] **1A.4c — Cash Transfers & Entries (merged via PR #12, merge commit `efab9f28443f59a1b4099ef1b9bdcadbd1af911e`):** migration `400007`–`400010` → tabel `cash_transfers`, `cash_entries` (+ self-FK `reversal_of_id`), `cash_transfer_logs` + migration `400009_add_cash_transfers_entry_foreign_keys` menyelesaikan FK sirkular `fk_cash_transfers_source_entry` & `fk_cash_transfers_destination_entry` (ON DELETE RESTRICT); model `CashTransfer`, `CashEntry`, `CashTransferLog` (`UPDATED_AT = null` — baseline hanya `created_at`); relasi balik aditif pada `Rw`/`CashAccount`/`User`/`StoredFile`. Test: 74 (schema 22 / model 14 / integrity 38); suite saat itu 431 tes / 4057 assertion.
- [x] **1A.4d — Cash Period Closings & Reports (merged via PR #13, merge commit `c942f397f8c4d9aa9748da09ba2346ea14741f7c`):** migration `400011`–`400013` → tabel `cash_period_closings` (unique `uq_cash_closing_account_period`; CHECK `chk_cash_closing_month` 1–12, `chk_cash_closing_status` open/closed/reopened; FK `fk_cash_closing_account` RESTRICT, `fk_cash_closing_closed_by`/`_reopened_by` SET NULL), `cash_reports` (unique `uq_cash_reports_account_period`; index `idx_cash_reports_status`; CHECK `chk_cash_report_dates` period_end ≥ period_start, `chk_cash_report_status` draft/published/archived; FK `fk_cash_reports_account` RESTRICT, `fk_cash_reports_publisher`/`fk_cash_reports_pdf` SET NULL — **FK PDF benar-benar terhubung ke `stored_files`**), `cash_report_lines` (index `idx_cash_report_lines_report`; FK `fk_cash_report_lines_report` RESTRICT, `fk_cash_report_lines_category` SET NULL; `category_id` nullable; tanpa kolom timestamp sesuai baseline); model `CashPeriodClosing`, `CashReport`, `CashReportLine` (`$timestamps = false`); relasi balik aditif `CashAccount::periodClosings()/reports()`, `CashCategory::reportLines()`, `User::periodClosingsClosed()/periodClosingsReopened()/reportsPublished()`, `StoredFile::reportPdfs()`. Test: 63 (schema 20 / model 11 / integrity 32) / 515 assertion; full suite **494 tes / 4584 assertion** (sequential, `rt_rw_digital_test`).
- [x] **Grup 06 `dues_payments_credit` — selesai di level skema (1A.5a–1A.5d):**
  - `dues`: Phase 1A.5a — **merged ke `main` melalui PR #16** (merge commit `1907659`).
  - `payments`, `payment_logs`: Phase 1A.5b — selesai (branch `feat/phase-1a.5b-payments`, PR terbuka).
  - `payment_allocations`: Phase 1A.5c — selesai (branch `feat/phase-1a.5b-payments`, PR terbuka).
  - `household_credit_ledger`, `credit_allocations`: Phase 1A.5d — selesai (branch `feat/phase-1a.5b-payments`, PR terbuka).
- [x] **Fitur bisnis 1A.4 yang tetap belum dibuat:** tidak ada service kas (perhitungan saldo, workflow tutup buku/buka kembali, generation laporan PDF/Excel), tidak ada Policy, controller/API endpoint, frontend, maupun seeder kas.
- [x] **DB dev (verifikasi read-only 31 Desember 2026):** migration 1A.4 sudah diterapkan aditif pada `rt_rw_digital` (bagian batch 5) → **41 tabel / 40 migration `Ran`**; tidak ada operasi destruktif (`migrate:fresh`/`db:wipe`/rollback) pada dev di fase-fase ini.

## Checklist Phase 1A.5a — Dues (merged ke `main` melalui PR #16)

- [x] Migration `2026_12_30_500001_create_dues_table` → tabel `dues` 15 kolom sesuai baseline v1.5 (id, rw_id, due_type_id, household_id, period_key, period_start, period_end, issued_at, due_date, amount, status, notes, generated_at, created_at, updated_at); InnoDB + `utf8mb4_unicode_ci`.
- [x] Tiga FK dengan `ON DELETE RESTRICT`: `fk_dues_rw` (rw_id → rws.id), `fk_dues_type` (due_type_id → due_types.id), `fk_dues_household` (household_id → households.id).
- [x] Unique index `uq_dues_type_household_period` (due_type_id, household_id, period_key) + tiga index sekunder baseline: `idx_dues_rw_status_due`, `idx_dues_household_status`, `idx_dues_rt_period`.
- [x] CHECK `chk_dues_status` ∈ unpaid/partial/paid/cancelled/credited; default `status` = `unpaid`.
- [x] Model `Due`: `$fillable` eksplisit (12 kolom), cast date/datetime/integer sesuai spesifikasi, tanpa SoftDeletes, timestamp Eloquent aktif (§4), relasi maju `rw()`/`dueType()`/`household()` + relasi balik aditif `Rw::dues()`/`DueType::dues()`/`Household::dues()`.
- [x] Test schema `DuesSchemaTest` — 12 test / 166 assertion.
- [x] Test model `DueModelTest` — 6 test / 44 assertion (fixture `kk_number_hmac` memakai raw binary `hash('sha256', ..., true)`).
- [x] Test integritas `DuesIntegrityTest` — 21 test / 41 assertion: FK (rw/due_type/household valid & tidak ada), delete RESTRICT (RW/DueType/Household), status default & lima status valid + penolakan status invalid oleh CHECK, unique (kombinasi duplikat ditolak; periode/household/due_type berbeda diterima), nullable (period_start/period_end/due_date/notes/generated_at).
- [x] Test delete RW mengisolasi `fk_dues_rw`: fixture memakai dua RW berbeda (`$rwForDue` sebagai `dues.rw_id` dan `$rwForParents` sebagai parent DueType/Household) sehingga penghapusan RW pertama ditolak spesifik oleh `fk_dues_rw` — tanpa mengubah migration/constraint.
- [x] Test schema lama yang terdampak disinkronkan (komentar & pesan assertion): `CashAccountsCategoriesSchemaTest`, `CashPeriodReportsSchemaTest`, `CashTransfersEntriesSchemaTest`, `DueTypesSchemaTest` — `dues` tersedia mulai Phase 1A.5a; kemudian disinkronkan kembali saat 1A.5b–1A.5d selesai sehingga seluruh enam tabel grup 06 diuji tersedia.
- [x] **PR #16 sudah merged ke `main`** (merge commit `1907659`); `dues` sudah menjadi bagian `main`. Migration 1A.5b–1A.5d dibuat pada branch lanjutan `feat/phase-1a.5b-payments`.
- [x] **DB dev (verifikasi read-only 31 Desember 2026):** `rt_rw_digital` aktual **41 tabel / 40 migration `Ran`**; migration 1A.5a `dues` sudah diterapkan pada batch 5. Tidak ada `migrate:fresh`/`db:wipe`/rollback/`DROP`/`TRUNCATE` di dev.

## Checklist Phase 1A.5b–1A.5d — Payments, Allocations & Credits (branch `feat/phase-1a.5b-payments`, PR terbuka)

- [x] **1A.5b — `payments` & `payment_logs`:** migration `2026_12_30_500002_create_payments_table` (20 kolom; unique `uq_payments_number` (rw_id, payment_number), `uq_payments_cash_entry`, `uq_payments_idempotency`; index `idx_payments_household_status`, `idx_payments_account_status`; 8 FK; CHECK `chk_payments_method` cash/bank_transfer/other, `chk_payments_status` pending_verification/verified/rejected/reversed; timestamp §4; tanpa SoftDeletes) dan `2026_12_30_500003_create_payment_logs_table` (7 kolom; `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, tanpa `updated_at`; index `idx_payment_logs_payment`; FK `fk_payment_logs_payment` RESTRICT, `fk_payment_logs_actor` SET NULL; tanpa CHECK). Model `Payment` (cast amount integer, paid_at/verified_at datetime; relasi `rw()`, `household()`, `cashAccount()`, `payer()`, `receiver()`, `verifier()`, `proof()`, `cashEntry()`, `paymentLogs()`, `paymentAllocations()`, `creditLedgerEntries()`) dan `PaymentLog` (`UPDATED_AT = null`, cast `created_at` datetime; relasi `payment()`, `actor()`). Test: `PaymentSchemaTest` (23), `PaymentModelTest` (15), `PaymentIntegrityTest` (14) — total 52 test.
- [x] **1A.5c — `payment_allocations`:** migration `2026_12_30_500004_create_payment_allocations_table` (9 kolom; tanpa `created_at`/`updated_at`; `allocated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP; unique `uq_payment_allocation_order` (payment_id, allocation_order), `uq_payment_due_allocation` (payment_id, due_id); index `idx_payment_allocations_due` (due_id, reversed_at); FK payment/due RESTRICT, creator SET NULL; tanpa CHECK). Model `PaymentAllocation` (`$timestamps = false`; fillable eksplisit tanpa `id`/`allocated_at`; cast amount/allocation_order integer, allocated_at/reversed_at datetime; relasi `payment()`, `due()`, `creator()`; relasi balik `Payment::paymentAllocations()`, `Due::paymentAllocations()`, `User::paymentAllocationsCreated()`). Test: `PaymentAllocationSchemaTest` (11), `PaymentAllocationModelTest` (5), `PaymentAllocationIntegrityTest` (13) — total 29 test.
- [x] **1A.5d — `household_credit_ledger` & `credit_allocations`:** migration `2026_12_30_500005_create_household_credit_ledger_table` (13 kolom; hanya `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP; index `idx_credit_household_date`, `idx_credit_payment`; unique `uq_credit_cash_entry`; 5 FK; CHECK `chk_credit_entry_type` credit/use/refund/adjustment_credit/adjustment_debit) dan `2026_12_30_500006_create_credit_allocations_table` (5 kolom; hanya `created_at`; unique `uq_credit_allocation_ledger_due`; index `idx_credit_allocations_due`; 2 FK; tanpa CHECK). Model `HouseholdCreditLedger` (`UPDATED_AT = null`; relasi `household()`, `payment()`, `cashAccount()`, `cashEntry()`, `creator()`, `creditAllocations()`; relasi balik `Household::creditLedgerEntries()`, `Payment::creditLedgerEntries()`, `CashAccount::creditLedgerEntries()`, `CashEntry::creditLedgerEntry()`, `User::creditLedgerEntriesCreated()`) dan `CreditAllocation` (`UPDATED_AT = null`; relasi `creditLedger()`, `due()`; relasi balik `Due::creditAllocations()`). Test: `CreditLedgerSchemaTest` (16), `CreditLedgerModelTest` (8), `CreditLedgerIntegrityTest` (23) — total 47 test.
- [x] Regression test schema lama disinkronkan (assertion diubah menjadi tabel tersedia, tidak dihapus): `CashAccountsCategoriesSchemaTest`, `CashPeriodReportsSchemaTest`, `CashTransfersEntriesSchemaTest`, `DueTypesSchemaTest`, `DuesSchemaTest`, `PaymentSchemaTest`.
- [x] Batas cakupan: tidak ada service/controller/API/workflow bisnis; aturan alokasi, saldo kredit, reversal, dan konsistensi status tetap tanggung jawab Service Layer fase berikutnya.
- [x] Validasi: test Group 06 lulus; full suite sequential di MySQL `rt_rw_digital_test` (safety guard aktif) **688 tes lulus / 5815 assertion**; `php vendor/bin/pint --test` lulus; `php -l` seluruh file PHP berubah/baru lulus; `git diff --check` bersih.
- [x] **DB dev (verifikasi read-only 31 Desember 2026):** `rt_rw_digital` aktual **41 tabel / 40 migration `Ran`** (batch 1=4, 2=8, 3=4, 4=3, 5=21). Batch 5 berisi 21 migration dari `2026_12_27_300001_create_stored_files_table` sampai `2026_12_30_500003_create_payment_logs_table` — membuktikan migration 1A.3–1A.5b pernah diterapkan aditif ke dev (termasuk 2 migration 1A.5b yang sudah ada di working tree); 3 migration 1A.5c–1A.5d (`500004`–`500006`) belum diterapkan. Tidak ada perubahan DB dilakukan saat verifikasi.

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
| `php artisan migrate` | Phase 0: 4 migrasi framework; Phase 1A.1: 8 migrasi region & population (batch 2); **Phase 1A.2.1: 4 migrasi auth core (batch 3)** → dev `rt_rw_digital` per Phase 1A.2.1 **19 tabel** (10 framework/scaffold + 7 region + `roles` + `user_roles`; `users` dikonversi v1.5); `migrate:status`: 16 migration `Ran`. Sejak Phase 1A.2.2 (PR #4) dev **22 tabel / 19 migration `Ran`**. **Verifikasi read-only 31 Desember 2026:** dev `rt_rw_digital` aktual **41 tabel / 40 migration `Ran`** (batch 1=4, 2=8, 3=4, 4=3, **5=21**); batch 5 berisi migration `2026_12_27_300001_create_stored_files_table` s.d. `2026_12_30_500003_create_payment_logs_table` (1A.3–1A.5b, termasuk `payments` & `payment_logs`), diterapkan aditif; 3 migration 1A.5c–1A.5d (`500004`–`500006`) belum diterapkan |
| Migrasi Phase 1A.1 (`database/migrations/2026_12_26_1000*`) | 7 tabel + FK sirkular; `binary(32)` HMAC & `text` ciphertext terverifikasi di MySQL (dev); 4 CHECK aktif; 12 FK internal; 4 FK ditunda saat itu; 4 constraint/index sesuai schema v1.5 |
| Migrasi Phase 1A.2.1 (`database/migrations/2026_12_26_2000*`) | `roles`, `users` v1.5 (19 kolom, tanpa `name`), `user_roles` (11 kolom), 2 FK users Phase 1A.1 selesai; 3 CHECK auth aktif; 9 FK auth; unique/index sesuai schema v1.5; FK `stored_files` tetap ditunda |
| `RoleSeeder` di dev `rt_rw_digital` | Dijalankan spesifik 2× (`db:seed --class=RoleSeeder`): run 1 → 7 role id 1–7; run 2 → tetap 7, id/isi/timestamp identik, SHA-256 baris sama, tanpa duplikasi; `petugas_keamanan` tidak ada; `users` tetap 0 |
| Rollback & migrate ulang (khusus test DB) | `migrate:fresh`/`rollback` hanya dijalankan di `rt_rw_digital_test` (19 tabel, verifikasi bersih); tidak pernah dijalankan di dev `rt_rw_digital` |
| `phpunit.xml` (database uji) | `DB_CONNECTION=mysql`, `DB_DATABASE=rt_rw_digital_test`, `DB_URL=` dengan `force="true"` + pasangan `<server>` (tidak dapat ditimpa env eksternal); dijaga `DatabaseConfigurationTest` + preflight guard `TestCase::setUpTraits()` |
| `php artisan route:list` | `/`, `/up`, `/api/health`, `/sanctum/csrf-cookie` (tidak ada route bisnis baru) |
| `php -l` file PHP berubah/baru | **18 file lolos** (migration, model, seeder, factory, test, support) — sebelum & sesudah Pint |
| `php artisan test` | **109 tes lulus, 1363 assertion** (80 sebelumnya + 29 Auth Core: `AuthCoreSchemaTest` 11, `AuthCoreIntegrityTest` 8, `AuthCoreModelTest` 7, `RoleSeederTest` 3) — berjalan di database uji MySQL `rt_rw_digital_test`; preflight guard dijalankan sebelum RefreshDatabase |
| Simulasi override `DB_DATABASE=rt_rw_digital` (env eksternal sementara) | Suite tetap **80 lulus / 964 assertion** saat Phase 1A.1 (PHPUnit memakai `rt_rw_digital_test`; preflight mengonfirmasi `SELECT DATABASE()` = `rt_rw_digital_test`); dev DB tetap 17 tabel / 12 migrasi `Ran` — tanpa migration/refresh; env sementara dihapus. Setelah Phase 1A.2.1 dev tetap utuh 19 tabel / 16 migration `Ran`; suite berjalan di `rt_rw_digital_test` |
| `php vendor/bin/pint --test` | lulus |
| `GET /api/health` (live `artisan serve`) | 200, JSON amplop, `X-Request-ID` header — **`status: ok`**, database `ok` (driver mysql, versi 8.4.13), storage `ok` |
| `GET /sanctum/csrf-cookie` (live) | 204 No Content + `Set-Cookie: XSRF-TOKEN` (terenkripsi) + cookie sesi; CORS `Access-Control-Allow-Origin` = origin frontend + `Allow-Credentials: true` |
| `npm run lint` | lulus (0 error) |
| `npm run typecheck` | lulus |
| `npm run build` | lulus — static export 6 halaman (`/`, `/_not-found`, `/login`, `/portal`, 404) |
| `npm run dev` + HTTP GET `/`, `/login/`, `/portal/` | 200, `lang="id"`, manifest link terpasang |
| Keamanan repo | tidak ada secret di file yang di-commit (`.env` di-ignore) |

## Hal yang Sengaja Belum Dibuat

- 52 tabel bisnis belum diimplementasikan — **30/87 tabel bisnis sudah merged ke `main`** (Phase 1A.1–1A.4d, PR #2–#13 + 1A.3e `notifications`, PR #15 + 1A.5a `dues`, PR #16): 7 Region & Population (1A.1), 6 Auth & Organization (1A.2.1–1A.2.2), 4 Files & System (`stored_files`, `settings`, `audit_logs`, `notifications` — 1A.3a–1A.3e), 12 Cash (1A.4a–1A.4d), 1 Dues (1A.5a). **+5 tabel grup 06 pada PR terbuka Phase 1A.5b–1A.5d: `payments`, `payment_logs`, `payment_allocations`, `household_credit_ledger`, `credit_allocations`** (total implementasi termasuk PR terbuka **35/87**). Sisanya grup 07–12 (surat, artikel/kegiatan, tugas/aduan/SOS, DCC/bantuan sosial, impor P2, seeds). Tabel framework (`cache`, `jobs`, `sessions`, dst.) tidak dihitung sebagai tabel bisnis
- Mekanisme notifikasi fase berikutnya **belum dibuat**: notification dispatcher/pengiriman in-app, polling dashboard (maks 30 dtk), queue worker untuk DCC, API notifikasi, serta SOS service & DCC service. 1A.3e hanya menyediakan tabel `notifications` + model `Notification` (+ relasi) sesuai kontrak keputusan U-06 yang disetujui Product Owner
- **DB dev aktual (verifikasi read-only 31 Desember 2026):** `rt_rw_digital` memiliki **41 tabel / 40 migration `Ran`** (batch 1–5). Migration Phase 1A.3–1A.5b sudah diterapkan aditif pada batch 5 (termasuk `dues`, `payments`, `payment_logs`); migration Phase 1A.5c–1A.5d (`payment_allocations`, `household_credit_ledger`, `credit_allocations`) belum diterapkan. Tidak ada operasi destruktif/migrasi yang dijalankan pada dev saat verifikasi. Catatan lama (22 tabel / 19 migration) sudah tidak berlaku — lihat `docs/database/MIGRATION_STRATEGY.md` §12–§13
- Service Layer belum dibuat: normalisasi nilai case-insensitive (`claim_type`, `status`, `scope_type`) serta penegakan aturan duplikasi scope/klaim aktif wajib ditegakkan di layer ini (Phase 1C) — mengingat CHECK memakai kolasi `utf8mb4_unicode_ci` dan unique index memuat kolom nullable
- Claim workflow/approval KK, endpoint/controller/routing API, authentication flow, authorization/Policy, notifikasi, upload file, enkripsi/dekripsi identitas, dan frontend untuk Phase 1A.2.2 — di luar cakupan fase ini
- Login/registrasi/role/Policy nyata (AuthProvider masih `guest`)
- Web installer `/install`
- Semua modul bisnis (AUT/WRG/IUR/KAS/SRT/INF/KGT/TGS/ADU/SOS/DCC/BNS)
- PWA service worker & ikon PNG 192/512 (baru manifest + ikon SVG placeholder)
- Halaman status sistem Ketua RW (SYS-08)

## Langkah Berikutnya (urutan)

1. ✅ **F-02 sudah diputuskan (Phase 0.1.1)**: 7 role MVP, tanpa `petugas_keamanan` (`docs/database/MIGRATION_STRATEGY.md` §2.2). Putuskan **F-01/F-03/F-05** sebelum Phase 3.
2. ✅ **Phase 1A.1 — Region & Population selesai**: 8 migration (7 tabel + FK sirkular), 7 model, 33 test; sudah merged ke `main`.
3. ✅ **Phase 1A.2.1 — Auth Core selesai**: `roles`, `users` v1.5, `user_roles`, `RoleSeeder` 7 role idempotent, 2 FK users (`fk_resident_events_recorder`, `fk_resident_documents_uploader`). **Merged ke `main` melalui PR #3.**
4. ✅ **Phase 1A.2.2 — Claims & Organization selesai**: `kk_claims`, `organization_positions`, `officer_terms` + 11 FK + 4 CHECK, 3 model baru + relasi balik, 25 test (schema/model/integrity); suite 134 tes / 1823 assertion. **Merged ke `main` melalui PR #4** (merge commit `8c0199302195cf364fa01ca5302dc5e21786e833`). Grup 02 (auth & organization) tuntas.
5. ✅ **Phase 1A.3 — Files & System (1A.3a–1A.3e):** 1A.3a `stored_files` (PR #6), 1A.3b tiga FK tertunda `fk_rws_logo_file`/`fk_resident_documents_file`/`fk_officer_terms_photo` (PR #7), 1A.3c `settings` (PR #8, F-04/§2.1 dipatuhi — tanpa rahasia), 1A.3d `audit_logs` (PR #9) — semua merged ke `main`; **1A.3e `notifications`** — keputusan U-06 disetujui Product Owner, tabel + model `Notification` diimplementasikan di branch `feat/phase-1a.3e-notifications` (menunggu review PR; 27 test baru, full suite 521 tes / 4742 assertion). Grup 03 tuntas di level skema.
6. ✅ **Phase 1A.4a–1A.4d — Cash Schema:** `cash_accounts`+`cash_categories` (PR #10), `due_types`+3 target (PR #11), `cash_transfers`/`cash_entries`/`cash_transfer_logs`+FK sirkular (PR #12), `cash_period_closings`/`cash_reports`/`cash_report_lines` (PR #13). Grup 04 & 05 tuntas; full suite 494 tes / 4584 assertion.
7. ✅ **Phase 1A.5 — Dues, Payments & Credits (1A.5a–1A.5d) selesai di level skema:** `dues` (1A.5a, merged via PR #16), `payments` & `payment_logs` (1A.5b), `payment_allocations` (1A.5c), `household_credit_ledger` & `credit_allocations` (1A.5d) pada branch `feat/phase-1a.5b-payments` (PR terbuka, belum merged). Grup 06 tuntas; belum ada service/controller/API/workflow bisnis.
8. **Berikutnya:** (a) review & merge PR Phase 1A.5; (b) menerapkan migration 1A.5c–1A.5d (`500004`–`500006`) secara aditif ke dev `rt_rw_digital` (1A.3–1A.5b sudah diterapkan); (c) Phase 1B–1E sesuai `docs/IMPLEMENTATION_ROADMAP.md` (1B enkripsi identitas & file privat, 1C auth/Policy, 1D CRUD wilayah, 1E installer — belum dimulai). Mekanisme notifikasi (dispatcher/polling/queue/API) menyusul pada fase Service/API sesuai keputusan U-06.

> ✅ Prasyarat environment sudah terpenuhi: MySQL 8.4.13, kredensial `.env`, `check-env` 22/22 OK, migrasi tabel framework berjalan.
> Rincian serah terima Phase 0/0.1 (struktur, konfigurasi, hasil uji, temuan terbuka, perintah): `docs/HANDOFF_PHASE_0.md`.
> Phase 1A.1 (branch `feat/phase-1a.1-region-population`): 8 migration (7 tabel + FK sirkular), 7 model, total 63 tes / 449 assertion; dev DB aditif 17 tabel; FK ditunda menunggu Phase 1A.2 (`users`) & 1A.3 (`stored_files`) — lihat `docs/database/MIGRATION_STRATEGY.md` §7.
> Phase 1A.2.1 (branch `feat/phase-1a.2.1-auth-core`): 4 migration batch 3 (roles, users v1.5, user_roles, 2 FK users), 3 model, RoleSeeder 7 role idempotent, total suite 109 tes / 1363 assertion; dev DB aditif 19 tabel / 16 migration `Ran`; seeder dev 2× identik; sisa FK menuju `stored_files` diselesaikan di Phase 1A.3b (PR #7) — lihat `docs/database/MIGRATION_STRATEGY.md` §9.
> Phase 1A.3–1A.4 (PR #6–#13) + 1A.3e: 18 migration, 16 tabel bisnis (`stored_files`, `settings`, `audit_logs`, `notifications` + 12 tabel cash); 1A.3e `notifications` sesuai keputusan U-06 yang disetujui Product Owner (branch `feat/phase-1a.3e-notifications`); migration fase-fase ini sudah diterapkan aditif ke dev `rt_rw_digital` pada batch 5 (terverifikasi read-only 31 Desember 2026: 41 tabel / 40 migration `Ran`) — lihat `docs/database/MIGRATION_STRATEGY.md` §11–§13.
> Phase 1A.5 (branch `feat/phase-1a.5b-payments`): 6 migration (`500001`–`500006`), 6 tabel grup 06 `dues_payments_credit` (`dues` merged via PR #16; `payments`, `payment_logs`, `payment_allocations`, `household_credit_ledger`, `credit_allocations` pada PR terbuka), 6 model (`Due`, `Payment`, `PaymentLog`, `PaymentAllocation`, `HouseholdCreditLedger`, `CreditAllocation`), relasi balik aditif; test grup 06 lengkap (schema/model/integrity). Migration `500004`–`500006` belum diterapkan ke dev — lihat `docs/database/MIGRATION_STRATEGY.md` §13.
