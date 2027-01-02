# MIGRATION STRATEGY — DARI schema_mysql_v1.5.sql KE LARAVEL MIGRATIONS

**Status (disinkronkan 1 Januari 2027):** Grup 01 `region_population` ✅ selesai (Phase 1A.1, PR #2); Grup 02 `auth_organization` ✅ tuntas (Phase 1A.2.1 PR #3 + Phase 1A.2.2 PR #4) — lihat §7, §9, §10; Grup 03 `files_system` ✅ **selesai dan seluruhnya merged** — `stored_files` (1A.3a, PR #6), FK file tertunda (1A.3b, PR #7), `settings` (1A.3c, PR #8), `audit_logs` (1A.3d, PR #9), `notifications` (**1A.3e, merged via PR #15**, merge commit `55f3834cc985ca53ed932c9183c01284e7c31029`) — lihat §11; Grup 04 `cash_accounts_due_types` ✅ selesai (1A.4a PR #10 + 1A.4b PR #11); Grup 05 `cash_transfer_entries` ✅ selesai (1A.4c PR #12 + 1A.4d PR #13, termasuk FK sirkular transfer↔entry); Grup 06 `dues_payments_credit` ✅ **selesai di level skema** — `dues` (1A.5a) sudah merged via PR #16 (merge commit `1907659`); `payments`, `payment_logs` (1A.5b), `payment_allocations` (1A.5c), `household_credit_ledger`, `credit_allocations` (1A.5d) sudah merged via PR #17 (merge commit `1e3c609`). Lihat §11–§13. **DB development `rt_rw_digital` (verifikasi read-only 31 Desember 2026): 41 tabel / 40 migration `Ran`** (batch 1=4, 2=8, 3=4, 4=3, 5=21); migration 1A.3–1A.5b sudah diterapkan aditif pada batch 5, sedangkan migration 1A.5c–1A.5d (`500004`–`500006`) belum diterapkan. **Phase 1B — Identity & Private Files sudah merged ke `main` via PR #18 (merge commit `a10ca5a530a7d6a09239d97d2b14c7feed0662d7`): tidak ada migration/skema baru** — lihat §14. **Phase 1E — Web Installer (branch `feat/phase-1e-web-installer`, PR #21 terbuka, belum merged): tidak ada migration/skema baru.** Installer menjalankan `migrate --force` non-destruktif + `RoleSeeder` saja pada database target yang sudah diverifikasi (`DatabaseServerValidator`, MySQL resmi 8.0.16+); database development `rt_rw_digital` dan database test `rt_rw_digital_test` (di produksi) ditolak sebagai target. Lock installer berada di luar web root. **Phase 1B — Identity & Private Files sudah merged ke `main` via PR #18 (merge commit `a10ca5a530a7d6a09239d97d2b14c7feed0662d7`): tidak ada migration/skema baru** — lihat §14. **Phase 1C — Autentikasi, Role & Policy** merged via PR #19 (merge commit `1bf6967b35dbcf2e6f65a503c6f144b5b49f3542`); **Phase 1D — Wilayah & Kependudukan** merged via PR #20 (merge commit `042b99f391cd6651b809c27064ea7902180df9e0`) dengan 2 migration impor data (`data_import_batches`, `data_import_rows`).
**Sumber kebenaran:** `schema_mysql_v1.5.sql` (87 tabel) — jangan menyimpang tanpa ADR.

## 1. Prinsip

1. Setiap tabel bisnis dibuat lewat migration Laravel; **DDL mentah tidak dijalankan langsung** di produksi.
2. Urutan migration mengikuti dependensi FK (basis: Database Design §11.2, disesuaikan).
3. Nama tabel, kolom, index, unique, FK, CHECK mengikuti SQL v1.5. Perbedaan yang diperlukan
   (mis. perbaikan temuan audit) harus lewat ADR + catatan revisi.
4. Migration harus dapat dijalankan ulang dari nol di MySQL 8.0.16+ (`migrate:fresh --seed`).
5. Seeder idempotent (roles, DCC rules, settings awal).

## 2. Penanganan Kasus Khusus DDL

| Kasus di SQL | Strategi Laravel |
|---|---|
| FK sirkular `households.head_resident_id → residents` | Kolom `head_resident_id` BIGINT UNSIGNED NULL dibuat tanpa FK; setelah `residents` dibuat (grup sama) tambah FK via `Schema::table('households', ...)` |
| FK sirkular `cash_entries.transfer_id → cash_transfers` & `cash_transfers.source_entry_id/destination_entry_id → cash_entries` | Buat `cash_transfers` (tanpa FK entry), buat `cash_entries` (dengan FK `transfer_id`), lalu `Schema::table('cash_transfers')` tambah 2 FK + unique |
| Self-FK `cash_entries.reversal_of_id`, `letter_attachments.source_attachment_id` | Ditambahkan via `Schema::table` setelah tabel ada |
| `ALTER TABLE ... ADD COLUMN` (`resident_documents.resident_event_id`, `rws.logo_file_id`, `officer_terms.photo_file_id`, refs ke `stored_files`) | Kolom dimasukkan di `Schema::create`; FK ke `stored_files` ditambahkan di akhir migration grup setelah `stored_files` dibuat |
| CHECK constraint (74 buah) | Schema builder tanpa API CHECK → `DB::statement('ALTER TABLE ... ADD CONSTRAINT chk_... CHECK (...)')` (guard `if (DB::getDriverName() === 'mysql')`). Tetap tulis test yang membuktikan constraint menolak data invalid |
| Default `CURRENT_TIMESTAMP` / `ON UPDATE CURRENT_TIMESTAMP` | **Keputusan:** gunakan gaya standar Laravel (nullable timestamps, Eloquent mengisi); kolom waktu non-timestamp (`posted_at`, `verified_at`, dst.) nullable DATETIME. Jangan campur dua gaya |
| `BINARY(32)` HMAC & sha256 | `$table->binary(...)` panjang 32 (atau raw statement); cast model harus mempertahankan byte |
| JSON (`rule_config`, `before_data`, `after_data`, `row_payload`, `other_criteria`, `validation_errors`) | `$table->json(...)` + cast `array` |
| Tabel framework (`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`) | Sudah tersedia dari Laravel + `personal_access_tokens` dari Sanctum |
| `users` skema v1.5 (tanpa kolom `name`; `household_id` UNIQUE; dst.) | Ganti migration `users` bawaan dengan skema SQL; sesuaikan model `User` (`fillable`, relasi, casts, `HasApiTokens`) |
| Kolasi | Default koneksi MySQL Laravel `utf8mb4` + `utf8mb4_unicode_ci` — cocok dengan SQL |

## 2.1 Aturan tabel `settings` & rahasia (F-04 — ditetapkan Phase 0.1)

Wajib dipatuhi saat tabel `settings` (grup 03) diimplementasikan dan dipakai modul berikutnya:

1. Tabel `settings` **tidak boleh** digunakan untuk menyimpan password, token, API key, maupun kunci enkripsi (termasuk kunci enkripsi/HMAC identitas).
2. Kolom `is_secret`, apabila dipertahankan, **hanya berfungsi sebagai metadata** penanda — bukan mekanisme penyimpanan rahasia.
3. Semua credential dan kunci enkripsi disimpan melalui **environment/konfigurasi server** (`.env`/secret manager server), bukan database.
4. Jangan menyimpan nilai rahasia di database dan jangan mencetaknya di log, pesan error, atau respons API.
5. Seeder/test dilarang menuliskan nilai rahasia nyata ke `settings`; gunakan nilai contoh yang aman atau kosong.

## 2.2 Aturan seeder role Phase 1A (F-02 — diputuskan Phase 0.1.1)

Keputusan pemilik produk atas temuan F-02 — wajib dipatuhi saat seeder dibuat di Phase 1A:

1. MVP hanya memakai **tujuh role** yang tercantum dalam PRD v1.5: `ketua_rw`, `sekretaris_rw`, `bendahara_rw`, `ketua_rt`, `sekretaris_rt`, `bendahara_rt`, `warga`.
2. Role `petugas_keamanan` **tidak dibuat** dalam seeder MVP, **tidak diberi permission**, dan **tidak boleh dipakai untuk otorisasi**.
3. Seeder roles harus **idempotent** (mis. `upsert`/`firstOrCreate` berbasis `code`) dan hanya mengisi tujuh role tersebut.
4. Tambahkan test yang memastikan: jumlah role setelah seeding = 7 dan `petugas_keamanan` **tidak ada** di tabel `roles`.
5. Jangan membuat permission/ability untuk role yang belum disetujui.
6. Dokumen sumber `schema_mysql_v1.5.sql` (INSERT 8 role termasuk `petugas_keamanan`) tetap dipertahankan sebagai arsip baseline dan **tidak diubah**; penyesuaian seed dari 8 menjadi 7 role dilakukan ketika seeder Phase 1A dibuat, bukan dengan mengubah SQL sumber.
7. Role tersebut dapat dipertimbangkan kembali pada pengembangan berikutnya setelah definisi tugas dan matriks akses disetujui.

## 3. Urutan Migration yang Direncanakan (Phase 1+)

```text
00 framework (Laravel): cache, cache_locks, jobs, job_batches, failed_jobs, sessions,
   password_reset_tokens, personal_access_tokens (Sanctum); users(scaffold → diganti)
01 region_population ✅ TERIMPLEMENTASI (Phase 1A.1): rws, rts, houses, households, residents, resident_events, resident_documents
   (+ FK sirkular households.head_resident_id → residents via migration terpisah; resident_documents.resident_event_id)
02 auth_organization ✅ TERIMPLEMENTASI & MERGED: roles, users (v1.5), user_roles (Phase 1A.2.1 — PR #3);
   kk_claims, organization_positions, officer_terms (Phase 1A.2.2 — PR #4). Grup 02 TUNTAS.
03 files_system ✅ SELESAI & MERGED: stored_files ✅ (1A.3a — PR #6), settings ✅ (1A.3c — PR #8), audit_logs ✅
   (1A.3d — PR #9), notifications ✅ (1A.3e — PR #15); FK file tertunda ✅ (1A.3b — PR #7: fk_rws_logo_file,
   fk_resident_documents_file, fk_officer_terms_photo)
04 cash_accounts_due_types ✅ SELESAI (1A.4a — PR #10: cash_accounts, cash_categories; 1A.4b — PR #11:
   due_types, due_type_rt_targets, due_type_household_targets, due_type_cash_accounts)
05 cash_transfer_entries ✅ SELESAI (1A.4c — PR #12: cash_transfers, cash_entries, cash_transfer_logs
   + FK sirkular fk_cash_transfers_source_entry/fk_cash_transfers_destination_entry; 1A.4d — PR #13:
   cash_period_closings,
   cash_reports, cash_report_lines (+ FK sirkular transfer↔entry)
06 dues_payments_credit ✅ SELESAI DI LEVEL SKEMA (Phase 1A.5a–1A.5d): dues (1A.5a — merged via PR #16);
   payments & payment_logs (1A.5b), payment_allocations (1A.5c),
   household_credit_ledger & credit_allocations (1A.5d) — pada branch feat/phase-1a.5b-payments (PR terbuka, belum merged)
07 letters: letter_types, letter_type_attachments, letter_templates, letter_number_sequences,
   letter_requests, letter_revisions, letter_attachments, letter_approvals,
   letter_issued_documents, letter_logs
08 article_activity: articles, activity_series, activities, activity_zones, activity_registrations,
   activity_attendances, activity_photos, activity_followups, minutes
09 task_complaint_sos: task_types, tasks, task_assignments, task_swaps, task_logs,
   complaints, complaint_attachments, complaint_logs, sos_requests, sos_logs
10 dcc_social_aid: data_consistency_rules, data_consistency_findings, social_aid_types,
   social_aid_eligibility, social_aid_marks, social_aid_applications, social_aid_decisions,
   social_aid_decision_items, social_aid_distributions, social_aid_logs
11 p2_import: newcomers, visitors, assets, asset_loans, data_import_batches, data_import_rows
12 seeds: 7 role MVP (F-02: TANPA petugas_keamanan), data_consistency_rules (12), settings awal
```

Catatan urutan: `users.household_id → households` (grup 01) dan `user_roles/kk_claims → users`.
Pisahkan pembuatan `users` di grup 02 setelah `households`, atau buat kolom tanpa FK dulu lalu
`Schema::table` menambah FK — pilih satu dan konsisten. `activities.series_id → activity_series`
dibuat berurutan dalam grup 08. `letter_approvals.slot_id → letter_type_attachments` tersedia lebih dulu.

> Catatan Phase 1A.1: `households` dibuat **tanpa** FK `head_resident_id` (kolom saja) dan FK
> `fk_households_head_resident` ditambahkan lewat migration terpisah setelah `residents` ada —
> pola yang sama disarankan untuk FK sirkular lain di grup berikutnya.

## 4. Keputusan Gaya yang Perlu Dijaga Konsisten

- **Timestamps**: nullable DATETIME/TIMESTAMP standar Laravel; jangan campur dengan default DB.
  Tabel tanpa `updated_at` di SQL (mis. `notifications`, `*_logs`) → `timestamp('created_at')->useCurrent()`.
- **Nama constraint** mengikuti SQL v1.5 (`fk_*`, `uq_*`, `chk_*`) agar mudah dicocokkan dengan dokumen.
- Jika temuan audit (mis. F-01 `rt_rejected/printed/cancelled`) mengubah CHECK/kolom →
  catat ADR revisi + update dokumen desain. (F-02 sudah diputuskan: lihat §2.2.)

## 5. Verifikasi Setelah Setiap Grup Migration

1. `php artisan migrate:fresh` di MySQL 8.0.16+ — tanpa error.
2. Test struktur: jumlah tabel bisnis = 87 (+ tabel framework), FK/UNIQUE penting ada.
3. Test integritas (Database Design §7): klaim KK ganda ditolak, `dues` unik per periode,
   `payments.cash_entry_id` unik, transfer pasangan tertaut, nomor surat unik.
4. Seeder idempotent (jalankan 2× — tidak duplikat).
5. Backup/restore database development diuji sebelum memasukkan data asli.

## 6. Yang Sengaja Belum Dilakukan di Phase 0

- Tidak ada migration bisnis yang dibuat (baru tabel framework + `personal_access_tokens`).
- `schema_mysql_v1.5.sql` belum dieksekusi di database mana pun (menunggu MySQL 8.0.16+).
- Tidak ada perubahan pada dokumen sumber di root repo / `docs/source/`.

## 7. Status Implementasi Phase 1A.1 (Grup 01) & Foreign Key Ditunda

**Grup 01 `region_population` — selesai (Phase 1A.1, branch `feat/phase-1a.1-region-population`):**

| # | Migration | Tabel / objek |
|---|---|---|
| 1 | `2026_12_26_100001_create_rws_table` | `rws` |
| 2 | `2026_12_26_100002_create_rts_table` | `rts` |
| 3 | `2026_12_26_100003_create_houses_table` | `houses` |
| 4 | `2026_12_26_100004_create_households_table` | `households` (tanpa FK `head_resident_id`; CHECK `chk_households_status`) |
| 5 | `2026_12_26_100005_create_residents_table` | `residents` (CHECK `chk_residents_gender`, `chk_residents_status`) |
| 6 | `2026_12_26_100006_add_households_head_resident_foreign_key` | FK sirkular `fk_households_head_resident` (SET NULL) |
| 7 | `2026_12_26_100007_create_resident_events_table` | `resident_events` (CHECK `chk_resident_events_type`) |
| 8 | `2026_12_26_100008_create_resident_documents_table` | `resident_documents` |

- Model Eloquent: `Rw`, `Rt`, `House`, `Household`, `Resident`, `ResidentEvent`, `ResidentDocument`.
- CHECK constraint via `DB::statement()` (MySQL 8.0.16+), nama sesuai SQL v1.5.
- HMAC memakai `$table->binary($column, 32, true)` → terverifikasi `BINARY(32)` di MySQL (bukan BLOB).
- Timestamp mengikuti §4: `$table->timestamps()` (nullable) untuk tabel ber-`updated_at`; `resident_events` & `resident_documents` memakai `timestamp('created_at')->useCurrent()`.
- Test: `RegionPopulationSchemaTest` (14), `RegionPopulationModelTest` (8), `RegionPopulationIntegrityTest` (11) — berjalan di MySQL `rt_rw_digital_test` (RefreshDatabase).
- Jangan menjalankan `migrate:fresh` pada `rt_rw_digital` (hanya `rt_rw_digital_test`); di dev cukup `php artisan migrate` (aditif).

**Foreign key yang SENGAJA DITUNDA (wajib diselesaikan pada sub-tahap berikut):**

| Kolom | Tabel target | Nama constraint (SQL v1.5) | ON DELETE | Diselesaikan di |
|---|---|---|---|---|
| `resident_events.recorded_by` | `users.id` | `fk_resident_events_recorder` | RESTRICT | ✅ **Phase 1A.2.1** |
| `resident_documents.uploaded_by` | `users.id` | `fk_resident_documents_uploader` | SET NULL | ✅ **Phase 1A.2.1** |
| `rws.logo_file_id` | `stored_files.id` | `fk_rws_logo_file` | SET NULL | ✅ **Phase 1A.3b** (PR #7 — terpasang) |
| `resident_documents.file_id` | `stored_files.id` | `fk_resident_documents_file` | RESTRICT | ✅ **Phase 1A.3b** (PR #7 — terpasang) |

Catatan penting untuk Phase 1A.2/1A.3:
1. Sejak Phase 1A.2.1, tabel `users` sudah memakai skema v1.5 dan FK `recorded_by`/`uploaded_by` sudah terpasang. Jangan menambah FK ke tabel `users` scaffold (sudah tidak ada).
2. Tabel `stored_files` dibuat di Phase 1A.3 (grup 03); FK `file_id`/`logo_file_id` ditambahkan setelahnya (lihat §2 — pola `Schema::table`).
3. Test `RegionPopulationSchemaTest` sudah diperbarui: FK `recorded_by`/`uploaded_by` dihapus dari daftar `$deferred` (kini diuji terpasang di `AuthCoreSchemaTest`); yang masih diuji ditunda hanya FK menuju `stored_files`.

## 8. Perlindungan Database Uji (Review Fix Phase 1A.1)

- **Preflight guard sebelum `RefreshDatabase`**: `apps/api/tests/TestCase.php` meng-override `setUpTraits()`. Untuk test class yang memakai `RefreshDatabase`, `Tests\Support\TestDatabaseSafetyGuard` memvalidasi konfigurasi (APP_ENV `testing`, `database.default` & `connections.mysql.driver` = `mysql`, `connections.mysql.database` persis `rt_rw_digital_test`, `DB_URL` kosong) lalu **koneksi aktual** (driver `mysql` + `SELECT DATABASE()` = `rt_rw_digital_test`) **SEBELUM `parent::setUpTraits()`**. Fail closed: satu kondisi gagal → exception dengan pesan `PREFLIGHT DATABASE SAFETY GAGAL ...` tanpa credential — `refreshDatabase()`/`migrate:fresh` tidak pernah dieksekusi.
- **Dilarang**: `rt_rw_digital` (development) tidak boleh menerima `migrate:fresh`, `db:wipe`, rollback, `DROP`, atau `TRUNCATE` dari test; tidak ada fallback otomatis ke database development.
- **`phpunit.xml`**: `force="true"` pada `APP_ENV`, `DB_CONNECTION`, `DB_DATABASE`, `DB_URL` **+ pasangan `<server>`** untuk keempat variabel. Alasan teknis: di PHPUnit 12 `force="true"` hanya meng-override `putenv`+`$_ENV`; Env Laravel (Dotenv immutable) membaca `$_SERVER` lebih dulu dan di Windows environment eksternal masuk ke `$_SERVER` — pasangan `<server>` memaksa `$_SERVER` sehingga env luar tidak dapat mengganti target database test.
- **Simulasi override (hasil nyata)**: env `DB_DATABASE=rt_rw_digital` diekspor sementara untuk seluruh suite → tetap **80 tes lulus / 964 assertion** di `rt_rw_digital_test` (preflight mengonfirmasi `SELECT DATABASE()` = `rt_rw_digital_test`); sebelum/sesudah simulasi dev `rt_rw_digital` tetap **17 tabel & 12 migrasi `Ran`** (tanpa migration/refresh); env sementara dihapus setelahnya.
- **Test guard**: `tests/Unit/TestDatabaseSafetyGuardTest.php` (13 test — positif + negatif config/aktual/URL/environment, tanpa koneksi DB) dan `tests/Feature/DatabaseSafetyGuardTest.php` (3 test — urutan preflight sebelum bootstrap trait lewat `TraitBootstrapProbe`, preflight positif koneksi aktual, verifikasi `force="true"` + `<server>` pada phpunit.xml).
- **Metadata lengkap**: `RegionPopulationSchemaTest::test_full_column_metadata_matches_schema_and_timestamp_policy` memeriksa `column_type` (+panjang VARCHAR/CHAR), `data_type`, nullability, default value, auto_increment, unsigned, tipe date/timestamp, HMAC `binary(32)`, ciphertext `text` untuk seluruh kolom 7 tabel. Keputusan timestamp §4 (nullable tanpa default DB vs `created_at` `CURRENT_TIMESTAMP`) diuji eksplisit — perbedaan yang disengaja terhadap teks DDL v1.5.

## 9. Status Implementasi Phase 1A.2.1 (Grup 02 Bagian Pertama — Auth Core)

**Grup 02 bagian pertama `auth_core` — selesai (Phase 1A.2.1, branch `feat/phase-1a.2.1-auth-core`, sudah di-merge ke `main` via PR #3):**

| # | Migration | Tabel / objek |
|---|---|---|
| 1 | `2026_12_26_200001_create_roles_table` | `roles` (7 kolom, unique `uq_roles_code`) |
| 2 | `2026_12_26_200002_alter_users_table_to_v15_schema` | `users` v1.5: konversi scaffold → 19 kolom (hapus `name`; guard fail-closed bila `users` berisi data); unique `uq_users_email`/`uq_users_household`/`uq_users_username`/`uq_users_phone_hmac`; index `idx_users_status`; FK `fk_users_household` (RESTRICT), `fk_users_created_by` (SET NULL); CHECK `chk_users_status` |
| 3 | `2026_12_26_200003_create_user_roles_table` | `user_roles` (11 kolom); unique `uq_user_role_scope`; index `idx_user_roles_user_status`/`_rt`/`_rw`; 5 FK (`fk_user_roles_user`, `_role`, `_rw`, `_rt` RESTRICT; `_assigned_by` SET NULL); CHECK `chk_user_roles_dates`, `chk_user_roles_status` |
| 4 | `2026_12_26_200004_add_users_foreign_keys_to_region_population_tables` | Menyelesaikan 2 FK tertunda Phase 1A.1: `fk_resident_events_recorder` (`recorded_by → users.id`, RESTRICT) dan `fk_resident_documents_uploader` (`uploaded_by → users.id`, SET NULL) |

- **Model & factory**: `Role` dan `UserRole` baru; `User` disesuaikan ke skema v1.5 (tanpa `name`; `HasApiTokens`, `SoftDeletes`, `$fillable`, cast, relasi, `$hidden` untuk `password`/`remember_token`/`phone_ciphertext`/`phone_hmac`); `UserFactory` memakai `username` tanpa `name`; tidak ada accessor enkripsi identitas (Phase 1B).
- **Seeder**: `RoleSeeder` mengisi tepat 7 role MVP sesuai §2.2 lewat `updateOrCreate` pada unique `code` (idempotent); `DatabaseSeeder` hanya memanggil `RoleSeeder` dan tidak membuat user dummy. Role `petugas_keamanan` tidak dibuat.
- **Timestamp**: `roles`, `users`, `user_roles` memakai `$table->timestamps()` nullable tanpa default DB sesuai §4 (keputusan disengaja; `users.created_at`/`updated_at` mewarisi bentuk scaffold).
- **Keterbatasan MySQL (didokumentasikan, baseline tidak diubah)**: `uq_user_role_scope (user_id, role_id, rw_id, rt_id, assignment_status)` memuat kolom nullable `rw_id`/`rt_id`. MySQL menganggap NULL berbeda pada unique index, sehingga penugasan ber-scope NULL (role RW/global) tidak ter-deduplikasi otomatis oleh index; aturan duplikasi scope **wajib** ditegakkan di Service Layer (Phase 1C — sudah diterapkan di `RoleAssignmentService`). Diuji eksplisit di `AuthCoreIntegrityTest`.
- **FK belum selesai**: FK menuju `stored_files` tetap ditunda ke Phase 1A.3 — `rws.logo_file_id`, `resident_documents.file_id`, dan (dari Phase 1A.2.2) `officer_terms.photo_file_id` (lihat §10 dan §7).
- **Test baru (29)**: `AuthCoreSchemaTest` (11 — struktur/kolom/metadata/index/FK/CHECK), `AuthCoreModelTest` (7 — model/cast/hidden/SoftDeletes/Sanctum/relasi), `AuthCoreIntegrityTest` (8 — FK/CHECK/unique/aturan hapus + batasan NULL), `RoleSeederTest` (3 — tepat 7 role, idempotent, tanpa `petugas_keamanan`). Total suite: **109 tes lulus / 1363 assertion** di `rt_rw_digital_test`; `pint --test` lulus; `php -l` seluruh file PHP perubahan lolos.
- **Verifikasi dev `rt_rw_digital`** (aditif, non-destruktif): koneksi aktif MySQL 8.4.13, `SELECT DATABASE()` = `rt_rw_digital`; **19 tabel**, **16 migration `Ran`** (batch 1–3). `RoleSeeder` dijalankan spesifik 2× via `php artisan db:seed --class=RoleSeeder`: eksekusi 1 menghasilkan 7 role (id 1–7); eksekusi 2 tetap 7 role dengan id/isi/timestamp identik (SHA-256 baris sama), tanpa duplikasi, `petugas_keamanan` tidak ada, `users` tetap kosong. `migrate:fresh`/`rollback` tidak dijalankan di dev (hanya di `rt_rw_digital_test` pada verifikasi sebelumnya).
- **Belum termasuk 1A.2.1**: `kk_claims`, `organization_positions`, `officer_terms` (Phase 1A.2.2); enum PHP; endpoint/controller/service auth.

## 10. Status Implementasi Phase 1A.2.2 (Grup 02 Bagian Kedua — KK Claims & Organization)

**Grup 02 bagian kedua `claims_organization` — SELESAI dan MERGED ke `main` (Phase 1A.2.2). Grup 02 (auth & organization) kini TUNTAS.**

- **Status:** selesai dan merged ke `main`
- **PR:** [#4 — Claims & Organization](https://github.com/rahmanbroda/RTRWDigital/pull/4)
- **Merge commit:** `8c0199302195cf364fa01ca5302dc5e21786e833`
- **Branch implementasi:** `feat/phase-1a.2.2-claims-organization`
- **Commit implementasi:** `5d865c7ec0ac26f8304c72f376182f1db97abf5a`

| # | Migration | Tabel / objek |
|---|---|---|
| 1 | `2026_12_26_200005_create_kk_claims_table` | `kk_claims` (21 kolom); unique `uq_kk_claims_active_household` (`active_household_id`), `uq_kk_claims_active_hmac` (`active_claim_hmac`); index `idx_kk_claims_user_status` (`user_id`,`status`), `idx_kk_claims_rt_status` (`requested_rt_id`,`status`), `idx_kk_claims_kk_hmac` (`requested_kk_hmac`); 7 FK; CHECK `chk_kk_claim_type`, `chk_kk_claim_status` |
| 2 | `2026_12_26_200006_create_organization_positions_table` | `organization_positions` (9 kolom); index `idx_positions_scope` (`rw_id`,`scope_type`,`rt_id`,`sort_order`); FK `fk_positions_rw`, `fk_positions_rt`; CHECK `chk_positions_scope` |
| 3 | `2026_12_26_200007_create_officer_terms_table` | `officer_terms` (11 kolom); index `idx_officer_terms_position` (`position_id`,`term_start`,`term_end`), `idx_officer_terms_user` (`user_id`); FK `fk_officer_terms_position`, `fk_officer_terms_user`; CHECK `chk_officer_terms_dates`; **`photo_file_id` nullable TANPA FK** (ditunda ke Phase 1A.3) |

**Foreign key `kk_claims` (7, nama & aturan hapus sesuai SQL v1.5):**

| Constraint | Kolom | Target | ON DELETE |
|---|---|---|---|
| `fk_kk_claims_user` | `user_id` | `users.id` | RESTRICT |
| `fk_kk_claims_requested_household` | `requested_household_id` | `households.id` | RESTRICT |
| `fk_kk_claims_requested_house` | `requested_house_id` | `houses.id` | SET NULL |
| `fk_kk_claims_active_household` | `active_household_id` | `households.id` | RESTRICT |
| `fk_kk_claims_requested_rt` | `requested_rt_id` | `rts.id` | RESTRICT |
| `fk_kk_claims_approved_household` | `approved_household_id` | `households.id` | RESTRICT |
| `fk_kk_claims_reviewed_by` | `reviewed_by` | `users.id` | SET NULL |

**Foreign key & CHECK `organization_positions` / `officer_terms`:**

| Constraint | Kolom | Target / Aturan | ON DELETE |
|---|---|---|---|
| `fk_positions_rw` | `rw_id` | `rws.id` | RESTRICT |
| `fk_positions_rt` | `rt_id` | `rts.id` | RESTRICT |
| `chk_positions_scope` | `scope_type`,`rt_id` | `(scope_type='rw' AND rt_id IS NULL) OR (scope_type='rt' AND rt_id IS NOT NULL)` | — |
| `fk_officer_terms_position` | `position_id` | `organization_positions.id` | RESTRICT |
| `fk_officer_terms_user` | `user_id` | `users.id` | SET NULL |
| `chk_officer_terms_dates` | `term_start`,`term_end` | `term_end IS NULL OR term_end >= term_start` | — |

- **Model**: `KkClaim`, `OrganizationPosition`, `OfficerTerm` baru. `KkClaim` menyembunyikan `requested_kk_ciphertext`/`requested_kk_hmac`/`claimant_nik_ciphertext`/`claimant_nik_hmac`/`active_claim_hmac` dari serialisasi dan **tidak** men-cast kolom HMAC (byte `BINARY(32)` dipertahankan); cast hanya `reviewed_at` → `datetime`. `OrganizationPosition` men-cast `sort_order` → `integer`, `is_public` → `boolean`. `OfficerTerm` men-cast `term_start`/`term_end` → `date`. Tidak ada accessor enkripsi identitas (Phase 1B).
- **Relasi**: `KkClaim` → `user`, `requestedHousehold`, `requestedHouse`, `activeHousehold`, `requestedRt`, `approvedHousehold`, `reviewedBy`; `OrganizationPosition` → `rw`, `rt`, `officerTerms`; `OfficerTerm` → `position`, `user`. Relasi balik ditambahkan secara **aditif** pada model fase sebelumnya (tanpa mengubah kolom/migration lama): `User` → `kkClaims`, `reviewedKkClaims`, `officerTerms`; `Household` → `kkClaimsAsRequested`, `kkClaimsAsActive`, `kkClaimsAsApproved`; `House` → `kkClaimsAsRequested`; `Rt` → `kkClaimsAsRequested`, `organizationPositions`; `Rw` → `organizationPositions`.
- **Timestamp**: ketiga tabel memakai `$table->timestamps()` nullable tanpa default DB sesuai §4 (disengaja; berbeda dari teks DDL v1.5 yang menulis `CURRENT_TIMESTAMP`/`ON UPDATE CURRENT_TIMESTAMP`).
- **HMAC**: `active_claim_hmac`, `requested_kk_hmac`, `claimant_nik_hmac` memakai `$table->binary($kolom, 32, true)` → `BINARY(32)` di MySQL (bukan BLOB).
- **CHECK**: dipasang via `DB::statement()` dengan guard driver MySQL; nama identik SQL v1.5. `chk_officer_terms_dates` dipasang pada fase ini karena DDL v1.5 menempatkannya di dalam `CREATE TABLE` (bukan pada `ALTER TABLE` terpisah seperti FK foto).

**Catatan case-insensitivity kolasi (perilaku baseline, bukan deviasi):**
Kolasi `utf8mb4_unicode_ci` bersifat case-insensitive, sehingga CHECK `chk_kk_claim_type`/`chk_kk_claim_status` memperlakukan `'EXISTING'`/`'APPROVED'` setara dengan `'existing'`/`'approved'`. Baseline v1.5 **tidak diubah**; normalisasi huruf wajib dilakukan di Service Layer/FormRequest Phase 1C agar nilai tersimpan konsisten. Diuji eksplisit di `ClaimsOrganizationIntegrityTest`.

**Batasan NULL pada unique index `kk_claims` (didokumentasikan):**
`uq_kk_claims_active_household` & `uq_kk_claims_active_hmac` adalah unique index pada kolom nullable. MySQL menganggap NULL berbeda sehingga klaim yang sudah selesai (lock dikosongkan) boleh berulang — semantik yang memang diinginkan; duplikasi klaim **aktif** (NOT NULL) tetap ditolak database. Diuji di `ClaimsOrganizationIntegrityTest`.

**Foreign key yang SENGAJA DITUNDA:**

| Kolom | Tabel target | Nama constraint (SQL v1.5) | ON DELETE | Diselesaikan di |
|---|---|---|---|---|
| `officer_terms.photo_file_id` | `stored_files.id` | `fk_officer_terms_photo` | SET NULL | ✅ **Phase 1A.3b** (PR #7 — terpasang) |

**Diselesaikan di Phase 1A.3b (PR #7):** `fk_officer_terms_photo` terpasang (`photo_file_id` → `stored_files.id`, SET NULL) setelah `stored_files` tersedia; diuji di `ClaimsOrganizationSchemaTest::test_officer_terms_photo_foreign_key_is_installed` (test "still deferred" dari Phase 1A.2.2 telah dip rename sesuai kondisi terkini).

**Test baru (25 test):**

| Test class | Jumlah | Cakupan |
|---|---|---|
| `ClaimsOrganizationSchemaTest` | 11 | tabel & urutan kolom, metadata lengkap (tipe/nullability/default/auto_increment), unique + index sekunder, 11 FK, FK foto tertunda, 4 CHECK, InnoDB + `utf8mb4_unicode_ci`, tabel fase sebelumnya utuh |
| `ClaimsOrganizationModelTest` | 6 | pemetaan tabel, `$fillable`, casts, `$hidden`, relasi `KkClaim`/`OrganizationPosition`/`OfficerTerm` + relasi balik pada model lama |
| `ClaimsOrganizationIntegrityTest` | 8 | FK & aturan hapus `kk_claims`, unique lock household & HMAC + semantik NULL, CHECK type/status + default DDL, `chk_positions_scope`, CHECK tanggal jabatan, FK posisi/user, `photo_file_id` tanpa FK |

**Hasil validasi aktual (dijalankan, bukan estimasi):**

| Pemeriksaan | Hasil |
|---|---|
| `php artisan test` (seluruh suite, `rt_rw_digital_test`) | **134 test lulus / 1823 assertion** (sebelumnya 109 / 1363 → +25 test / +460 assertion) |
| `php artisan test --filter=ClaimsOrganizationSchemaTest` | 11 test / 342 assertion lulus |
| `php artisan test --filter=ClaimsOrganizationModelTest` | 6 test / 54 assertion lulus |
| `php artisan test --filter=ClaimsOrganizationIntegrityTest` | 8 test / 64 assertion lulus |
| `php vendor/bin/pint --test` | **lulus**, tanpa pelanggaran |
| `php -l` 14 file PHP yang berubah | **lolos semua** |
| Safety guard database | aktif — `TestDatabaseSafetyGuard` berjalan sebelum `RefreshDatabase`; seluruh test di `rt_rw_digital_test` |

Database development `rt_rw_digital` **tidak** menerima `migrate:fresh`, `db:wipe`, rollback, `DROP`, atau `TRUNCATE` pada fase ini.

**Batasan cakupan implementasi Phase 1A.2.2 (fitur yang tetap belum dibuat):** meskipun PR #4 sudah merged, fitur-fitur berikut **sengaja tidak termasuk** ruang lingkup Phase 1A.2.2 dan tetap menjadi pekerjaan fase berikutnya sesuai roadmap — bukan bagian yang ikut selesai oleh merge tersebut:

- **Claim service dan workflow approval** KK (pengajuan → review → keputusan → pengisian lock `active_*`).
- **Endpoint, controller, dan routing** API (belum ada satu pun route bisnis).
- **Authentication flow** (login/registrasi/sesi) dan **authorization/Policy**.
- **Notifikasi** dan **upload file**.
- **Enkripsi/dekripsi identitas** (algoritma ciphertext + HMAC ditetapkan di Phase 1B/1C).
- **Service Layer Phase 1C** — termasuk normalisasi nilai case-insensitive dan penegakan aturan duplikasi scope/klaim aktif. **Catatan (1 Januari 2027): butir-butir tersebut (auth/Policy, klaim KK, dedupe scope) sudah diimplementasikan pada Phase 1C; lihat §15.**

Tabel `stored_files`, `settings`, dan `audit_logs` dibuat di Phase 1A.3a/1A.3c/1A.3d (PR #6/#8/#9, merged ke `main`); `notifications` dibuat di Phase 1A.3e setelah keputusan Product Owner U-06 disetujui (lihat §11).

## 11. Status Implementasi Phase 1A.3 (Grup 03 — Files & System; Selesai 1A.3a–1A.3e)

**Grup 03 `files_system` — selesai dan seluruhnya merged ke `main`: 1A.3a–1A.3d (PR #6–#9) dan 1A.3e `notifications` (PR #15, merge commit `55f3834cc985ca53ed932c9183c01284e7c31029`) setelah keputusan Product Owner U-06 disetujui. Seluruh tabel grup 03 sudah diimplementasikan dan menjadi bagian `main` — grup 03 tuntas di level skema.**

| Sub-fase | PR | Merge commit | Migration | Tabel / objek |
|---|---|---|---|---|
| 1A.3a Stored Files | #6 | `392845cf46681ea153e70d41c2d3eb3650238b57` | `2026_12_27_300001_create_stored_files_table` | `stored_files` + model `StoredFile` |
| 1A.3b Deferred File FKs | #7 | `826db0a685d1a2758324e22f2fa6f534242dacfe` | `2026_12_27_300002_add_stored_files_foreign_keys_to_existing_tables` | `fk_rws_logo_file` (SET NULL), `fk_resident_documents_file` (RESTRICT), `fk_officer_terms_photo` (SET NULL) |
| 1A.3c Settings | #8 | `3edeb840f8ac4b385f4606d3f577bc7b26938653` | `2026_12_28_300001_create_settings_table` | `settings` + model `Setting` |
| 1A.3d Audit Logs | #9 | `a8a2e3f25ace393ca1aa248645acc065731fd114` | `2026_12_28_300003_create_audit_logs_table` | `audit_logs` + model `AuditLog` |
| 1A.3e Notifications | #15 | `55f3834cc985ca53ed932c9183c01284e7c31029` | `2026_12_28_300004_create_notifications_table` | `notifications` + model `Notification` |

- **1A.3a**: `stored_files` sesuai baseline — InnoDB, `utf8mb4_unicode_ci`, unique `uq_stored_files_path` (disk, storage_path), CHECK `chk_stored_files_classification` (public/internal/personal/sensitive), `sha256_hash` BINARY(32); `uploaded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP & `deleted_at` nullable = pengecualian §4 terdokumentasi. Model `StoredFile`: `$timestamps = false`, SoftDeletes, FK `fk_stored_files_uploader` (SET NULL), relasi `uploader()`.
- **1A.3b**: tiga FK tertunda (§7/§10) terpasang via `Schema::table` (pola §2) + index pendukung; relasi aditif pada `Rw`/`ResidentDocument`/`OfficerTerm`/`StoredFile` (`logoFile()`, `file()`, `photoFile()`, `rwLogos()`, `residentDocuments()`, `officerPhotos()`).
- **1A.3c**: F-04/§2.1 dipatuhi — `settings` tidak menyimpan rahasia; `is_secret` hanya metadata; tidak ada `SettingSeeder`/key default. Model `Setting`: cast `is_secret` boolean, tanpa cast `setting_value`/`value_type`, relasi `updatedBy()`; balik `User::settingsUpdated()`.
- **1A.3d**: `audit_logs` — `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP (tanpa `updated_at`, tanpa ON UPDATE); `ip_address` VARBINARY(16); FK `fk_audit_rw`/`fk_audit_rt`/`fk_audit_user` (SET NULL); index `idx_audit_user_time`, `idx_audit_entity`, `idx_audit_scope_time`. Model `AuditLog`: `UPDATED_AT = null`, cast JSON `before_data`/`after_data`, menyembunyikan `before_data`, `after_data`, `ip_address`, `user_agent` dari serialisasi; relasi `rw()`, `rt()`, `user()`; balik `auditLogs()` pada `Rw`/`Rt`/`User`. Privasi mengikuti Database Design §10.3 — sanitasi data before/after adalah tanggung jawab Audit Writer/Service fase berikutnya.
- **1A.3e — Notifications (merged ke `main` melalui PR #15, merge commit `55f3834cc985ca53ed932c9183c01284e7c31029`; keputusan Product Owner U-06 disetujui):** `notifications` sesuai baseline — 10 kolom (`notification_type` VARCHAR(50), `title` VARCHAR(180), `message` TEXT, `target_type` VARCHAR(80) NULL, `target_id` BIGINT UNSIGNED NULL tanpa FK, `priority` VARCHAR(15) DEFAULT 'normal', `read_at` DATETIME NULL; `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP per §4, tanpa `updated_at`); index `idx_notifications_user_read` (user_id, read_at, created_at); FK `fk_notifications_user` (user_id → users.id, ON DELETE RESTRICT); CHECK `chk_notifications_priority` ∈ low/normal/high/urgent. Model `Notification`: `UPDATED_AT = null`, cast `read_at`/`created_at` datetime, `$fillable` eksplisit, relasi `user()` + balik `User::notifications()` — model domain Eloquent, bukan pengganti facade/trait Laravel Notification. **Keputusan U-06:** kanal MVP in-app; satu baris per penerima; jenis awal `sos.created` & `dcc.finding_created`; penerima SOS pengurus aktif RT asal + pengurus RW, DCC pengurus aktif RT terkait; prioritas SOS `urgent`, DCC `normal`; status via `read_at`; polling dashboard maks 30 dtk; SOS langsung setelah transaksi berhasil; DCC boleh Laravel database queue; tanpa auto-delete sebelum kebijakan retensi U-11; WhatsApp/SMS/email/push/WebSocket/SSE di luar MVP. **Test:** `NotificationsSchemaTest` (10), `NotificationModelTest` (7), `NotificationsIntegrityTest` (10) — 27 test / 155 assertion; full suite 521 tes / 4742 assertion. Dispatcher/pengiriman, polling, queue worker, dan API notifikasi tetap pekerjaan fase berikutnya.
- **Test (kondisi terkini, MySQL `rt_rw_digital_test`, safety guard §8 aktif):** `StoredFilesSchemaTest` (14), `StoredFileModelTest` (8), `StoredFileIntegrityTest` (12), `StoredFilesMigrationTest` (4); `SettingsSchemaTest` (11), `SettingModelTest` (5), `SettingIntegrityTest` (6); `AuditLogsSchemaTest` (13), `AuditLogModelTest` (9), `AuditLogIntegrityTest` (11); `NotificationsSchemaTest` (10), `NotificationModelTest` (7), `NotificationsIntegrityTest` (10).
- **DB dev:** migration 1A.3 belum diterapkan pada `rt_rw_digital` (`php artisan migrate` aditif = langkah operasional tertunda); tidak ada `migrate:fresh`/`db:wipe`/rollback di dev.

## 12. Status Implementasi Phase 1A.4 (Grup 04 & 05 — Cash Schema)

**Grup 04 `cash_accounts_due_types` ✅ selesai (PR #10–#11, merged ke `main`). Grup 05 `cash_transfer_entries` ✅ selesai (PR #12–#13, merged ke `main`, termasuk FK sirkular transfer↔entry). Grup 06 `dues_payments_credit` ✅ selesai di level skema (1A.5a–1A.5d); `dues` merged via PR #16, lima tabel lain pada branch `feat/phase-1a.5b-payments` (PR terbuka, belum merged) — lihat §13.**

| Sub-fase | PR | Merge commit | Migration | Tabel |
|---|---|---|---|---|
| 1A.4a Cash Accounts & Cash Categories | #10 | `7e1ba990f7c8207e2ea31e15968a7bff6ee194a2` | `2026_12_28_400001_create_cash_accounts_table`, `…_400002_create_cash_categories_table` | `cash_accounts`, `cash_categories` |
| 1A.4b Due Types & Targets | #11 | `20c27513f3ffa77f50bc8592ef9c373ee3559180` | `…_400003_create_due_types_table` s.d. `…_400006_create_due_type_cash_accounts_table` | `due_types`, `due_type_rt_targets`, `due_type_household_targets`, `due_type_cash_accounts` |
| 1A.4c Cash Transfers & Entries | #12 | `efab9f28443f59a1b4099ef1b9bdcadbd1af911e` | `…_400007_create_cash_transfers_table`, `…_400008_create_cash_entries_table`, `…_400009_add_cash_transfers_entry_foreign_keys`, `…_400010_create_cash_transfer_logs_table` | `cash_transfers`, `cash_entries` (+ self-FK `reversal_of_id`), `cash_transfer_logs`; FK sirkular `fk_cash_transfers_source_entry` & `fk_cash_transfers_destination_entry` (RESTRICT) |
| 1A.4d Cash Period Closings & Reports | #13 | `c942f397f8c4d9aa9748da09ba2346ea14741f7c` | `…_400011_create_cash_period_closings_table`, `…_400012_create_cash_reports_table`, `…_400013_create_cash_report_lines_table` | `cash_period_closings`, `cash_reports` (FK PDF → `stored_files`), `cash_report_lines` (tanpa kolom timestamp, `category_id` nullable) |

- **1A.4a/1A.4b (12 tabel cash + due-type sampai sini):** model `CashAccount`, `CashCategory`, `DueType`, `DueTypeRtTarget`, `DueTypeHouseholdTarget`, `DueTypeCashAccount` (`$fillable` eksplisit, cast boolean/integer sesuai kolom, tanpa SoftDeletes); CHECK baseline (`chk_cash_accounts_scope`/`_kind`, `chk_cash_categories_type`, `chk_due_types_billing`/`_frequency`/`_target`/`_due_day`/`_advance`) ditegakkan MySQL via `DB::statement()` (§2).
- **1A.4c/1A.4d:** model `CashTransfer`, `CashEntry`, `CashTransferLog` (`UPDATED_AT = null` — baseline hanya `created_at`), `CashPeriodClosing`, `CashReport`, `CashReportLine` (`$timestamps = false` — baseline tanpa kolom timestamp); FK sirkular 1A.4c dan FK PDF `fk_cash_reports_pdf` → `stored_files` (1A.4d) mengikuti nama constraint baseline (§3).
- **Test (kondisi terkini, MySQL `rt_rw_digital_test`, safety guard §8 aktif):** 1A.4a: 53 (schema 16 / model 8 / integrity 29); 1A.4b: 77 (`DueTypesSchemaTest` 23, `DueTypeModelTest` 11, `DueTypeIntegrityTest` 43); 1A.4c: 74 (schema 22 / model 14 / integrity 38); 1A.4d: 63 (schema 20 / model 11 / integrity 32); full suite saat PR #13 **494 tes / 4584 assertion** (sequential).
- **DB dev (verifikasi read-only 31 Desember 2026):** `rt_rw_digital` aktual **41 tabel / 40 migration `Ran`** (batch 1=4, 2=8, 3=4, 4=3, 5=21); batch 5 mencakup migration 1A.3–1A.4d termasuk `notifications`, 1A.5a `dues`, dan 1A.5b `payments`/`payment_logs` — sudah diterapkan aditif. Catatan lama 22 tabel / 19 migration sudah tidak berlaku. Tidak ada `migrate:fresh`/`db:wipe`/rollback/DROP di dev; 1A.5c–1A.5d belum diterapkan.
- **Batasan cakupan:** service kas (perhitungan saldo, workflow tutup buku/buka kembali, generation laporan PDF/Excel), Policy, endpoint/controller, frontend, dan seeder kas belum dibuat — pekerjaan fase Service/Policy berikutnya; aturan bisnis tidak ditambahkan ke DB di luar baseline (§2).

## 13. Status Implementasi Phase 1A.5 (Grup 06 — Dues, Payments & Credits; Selesai di Level Skema)

**Grup 06 `dues_payments_credit` ✅ selesai di level skema (1A.5a–1A.5d).** `dues` (1A.5a) sudah merged ke `main` melalui PR #16 (merge commit `1907659`); `payments`, `payment_logs` (1A.5b), `payment_allocations` (1A.5c), `household_credit_ledger`, `credit_allocations` (1A.5d) sudah merged via PR #17 (merge commit `1e3c609`). Belum ada service/controller/API/workflow bisnis.

| Sub-fase | Migration | Tabel / model | Test |
|---|---|---|---|
| 1A.5a Dues | `2026_12_30_500001_create_dues_table` | `dues` + `Due` | `DuesSchemaTest` (12), `DueModelTest` (6), `DuesIntegrityTest` (21) |
| 1A.5b Payments & Payment Logs | `2026_12_30_500002_create_payments_table`, `2026_12_30_500003_create_payment_logs_table` | `payments` + `Payment`, `payment_logs` + `PaymentLog` | `PaymentSchemaTest` (23), `PaymentModelTest` (15), `PaymentIntegrityTest` (14) |
| 1A.5c Payment Allocations | `2026_12_30_500004_create_payment_allocations_table` | `payment_allocations` + `PaymentAllocation` | `PaymentAllocationSchemaTest` (11), `PaymentAllocationModelTest` (5), `PaymentAllocationIntegrityTest` (13) |
| 1A.5d Credit Ledger & Allocations | `2026_12_30_500005_create_household_credit_ledger_table`, `2026_12_30_500006_create_credit_allocations_table` | `household_credit_ledger` + `HouseholdCreditLedger`, `credit_allocations` + `CreditAllocation` | `CreditLedgerSchemaTest` (16), `CreditLedgerModelTest` (8), `CreditLedgerIntegrityTest` (23) |

- **1A.5b:** `payments` — 20 kolom; unique `uq_payments_number` (rw_id, payment_number), `uq_payments_cash_entry`, `uq_payments_idempotency`; index `idx_payments_household_status`, `idx_payments_account_status`; 8 FK (rw/household/cash_account/cash_entry RESTRICT; payer/receiver/verifier/proof SET NULL); CHECK `chk_payments_method` (cash/bank_transfer/other) & `chk_payments_status` (pending_verification/verified/rejected/reversed); timestamp Eloquent §4. `payment_logs` — 7 kolom; hanya `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP (§4); index `idx_payment_logs_payment`; FK payment RESTRICT, actor SET NULL. Model `Payment` & `PaymentLog` (`UPDATED_AT = null`), relasi balik aditif termasuk `Payment::paymentAllocations()` & `Payment::creditLedgerEntries()`.
- **1A.5c:** `payment_allocations` — 9 kolom; tanpa `created_at`/`updated_at`; `allocated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP; unique `uq_payment_allocation_order` (payment_id, allocation_order), `uq_payment_due_allocation` (payment_id, due_id); index `idx_payment_allocations_due` (due_id, reversed_at); FK payment/due RESTRICT, creator SET NULL; tanpa CHECK. Model `PaymentAllocation` (`$timestamps = false`), cast amount/allocation_order integer, allocated_at/reversed_at datetime; relasi balik `Due::paymentAllocations()`, `User::paymentAllocationsCreated()`.
- **1A.5d:** `household_credit_ledger` — 13 kolom; hanya `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP; index `idx_credit_household_date` (household_id, entry_date), `idx_credit_payment`; unique `uq_credit_cash_entry` (cash_entry_id); FK household/payment/cash_account/cash_entry RESTRICT, creator SET NULL; CHECK `chk_credit_entry_type` (credit/use/refund/adjustment_credit/adjustment_debit). `credit_allocations` — 5 kolom; hanya `created_at`; unique `uq_credit_allocation_ledger_due` (credit_ledger_id, due_id); index `idx_credit_allocations_due`; FK ledger/due RESTRICT; tanpa CHECK. Model `HouseholdCreditLedger` (`UPDATED_AT = null`, relasi `household()`, `payment()`, `cashAccount()`, `cashEntry()`, `creator()`, `creditAllocations()`) & `CreditAllocation` (`UPDATED_AT = null`, relasi `creditLedger()`, `due()`); relasi balik aditif `Household::creditLedgerEntries()`, `CashAccount::creditLedgerEntries()`, `CashEntry::creditLedgerEntry()`, `User::creditLedgerEntriesCreated()`, `Due::creditAllocations()`.
- **Test:** regresi schema lama (`CashAccountsCategoriesSchemaTest`, `CashPeriodReportsSchemaTest`, `CashTransfersEntriesSchemaTest`, `DueTypesSchemaTest`, `DuesSchemaTest`, `PaymentSchemaTest`) diperbarui agar seluruh enam tabel grup 06 diuji tersedia (assertion tidak dihapus). Full suite sequential di MySQL `rt_rw_digital_test` (safety guard §8 aktif): **688 tes lulus / 5815 assertion** (Pint & PHP lint lulus).
- **DB dev (verifikasi read-only 31 Desember 2026):** `rt_rw_digital` aktual **41 tabel / 40 migration `Ran`** (batch 1=4, 2=8, 3=4, 4=3, **5=21**). Batch 5 berisi 21 migration dari `2026_12_27_300001_create_stored_files_table` sampai `2026_12_30_500003_create_payment_logs_table` — membuktikan 1A.3–1A.5b sudah diterapkan aditif ke dev (termasuk 2 migration 1A.5b yang sudah ada di working tree), sehingga catatan lama 22 tabel / 19 migration tidak lagi aktual. Tiga migration 1A.5c–1A.5d (`500004`–`500006`) belum diterapkan; penerapan aditif via `php artisan migrate` adalah langkah operasional berikutnya. Verifikasi dilakukan read-only (SELECT), tanpa DDL/DML dan tanpa `migrate:fresh`/`db:wipe`/rollback.
- **Batasan cakupan:** aturan bisnis alokasi pembayaran (urutan alokasi tertua, plafon 3 bulan, reversal + alasan), saldo kredit KK, refund, dan workflow pembayaran tetap tanggung jawab Service Layer fase berikutnya; tidak ada constraint/kolom tambahan di luar baseline v1.5 (§2).

## 14. Status Implementasi Phase 1B — Identity & Private Files (Tanpa Perubahan Skema)

**Phase 1B ✅ selesai dan merged ke `main` melalui PR #18 (merge commit `a10ca5a530a7d6a09239d97d2b14c7feed0662d7`). Tidak ada migration, tabel, kolom, index, atau constraint baru; baseline v1.5 tidak diubah.** Metadata file privat memakai tabel `stored_files` yang sudah ada (Phase 1A.3a); kolom `disk` menyimpan nama disk Laravel `local` (default DB `private` tetap dipertahankan tanpa perubahan skema).

- **`IdentityCipher` (`app/Services/IdentityCipher.php`, `config/identity.php`):** AES-256-GCM dengan nonce acak 12 byte dan tag 16 byte per enkripsi; envelope `gcm:v1:<key_version>:<base64(nonce|tag|ciphertext)>` (AAD memuat versi) untuk kolom `TEXT`. Kunci `IDENTITY_ENCRYPTION_KEY` dan `IDENTITY_HMAC_KEY` berasal dari environment (config), masing-masing 32 byte (64 hex/base64/raw, termasuk prefix `base64:`), wajib berbeda satu sama lain dan materialnya wajib berbeda dari `APP_KEY` (dibandingkan setelah decoding ke byte sebenarnya; format `base64:` Laravel ditangani), tidak disimpan di DB/`settings`/source. Fail-closed untuk kunci hilang/tidak valid/identik/sama dengan `APP_KEY`, ciphertext rusak, versi salah, kunci salah, atau tag tidak valid; exception generik tanpa plaintext/kunci, parameter sensitif memakai `#[SensitiveParameter]`, tanpa logging secret. `hmac()` mengembalikan HMAC-SHA256 biner 32 byte setelah normalisasi identitas **NFKC wajib via ext-intl** (tanpa fallback diam-diam; gagal fail-closed bila `Normalizer` tidak tersedia atau normalisasi gagal), hapus spasi/pemisah umum, lowercase — sehingga cocok dengan kolom `BINARY(32)` dan unique index existing serta konsisten lintas environment; `mask()` menyamarkan tampilan (NIK/KK 16 karakter: 4 awal + bintang + 4 akhir). `key_version` di envelope menyiapkan rotasi bertahap; keyring multi-versi belum diimplementasikan.
- **`StoredFileService` (`app/Services/StoredFileService.php`, `config/filesystems.php`):** menyimpan file privat ke disk `local` (root `storage/app/private`, `serve=false`) dengan nama acak 128-bit `stored-files/Y/m/<hex>.<ext>`; validasi MIME dari isi file via `finfo`, kecocokan ekstensi, allowlist PDF/JPG/PNG/WEBP, batas default gambar 2 MB & PDF 5 MB (`filesystems.private_uploads`) dengan batas slot lebih ketat via `$maxBytes`; metadata ke `stored_files` (`disk=local`, `sha256_hash` 32 byte mentah, `uploaded_by`, `uploaded_at` dari DB); kegagalan storage/verifikasi/DB membersihkan file fisik (anti-orphan) dan tidak mencatat nama asli/isi file; nama asli hanya metadata tersanitasi (path traversal dinetralkan). `downloadResponse()` memvalidasi disk/path/`realpath` di dalam root privat dan mengirim attachment dengan `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`.
- **Endpoint unduh privat:** `GET /api/v1/stored-files/{storedFile}/download` (`api.v1.stored-files.download`) dengan `auth:sanctum`; otorisasi lewat `StoredFilePolicy` yang terdaftar di `AppServiceProvider`. Pada Phase 1B policy bersifat fail-closed/default-deny untuk semua pengguna terautentikasi (401 tanpa sesi, 403 terautentikasi) sampai aturan pemilik/role/scope RT-RW/status/klasifikasi Phase 1C tersedia; tidak ada akses publik langsung. **Pada Phase 1C policy diganti aturan nyata (lihat §15) dan endpoint ditambah middleware `account.active` + `password.changed`.**
- **Konfigurasi & `.env.example`:** `config/identity.php` (kunci & versi), `config/filesystems.php` (`private_uploads`), `composer.json`/`composer.lock` mewajibkan platform `ext-intl` (tanpa library pihak ketiga tambahan), dan placeholder kosong di `.env.example` (`IDENTITY_ENCRYPTION_KEY`, `IDENTITY_HMAC_KEY`, `IDENTITY_KEY_VERSION`, `STORED_FILE_MAX_IMAGE_BYTES`, `STORED_FILE_MAX_PDF_BYTES`) beserta catatan material kunci vs `APP_KEY` dan ext-intl; tidak ada secret ter-commit.
- **Test & quality gate:** `IdentityCipherTest` (18 test / 121 assertion), `StoredFileServiceTest` (9), `StoredFileDownloadTest` (5) = **32 test / 259 assertion**; full suite sequential di `rt_rw_digital_test` (safety guard §8 aktif) **720 tes lulus / 6074 assertion**; `pint --test`, `php -l` file PHP berubah/baru, dan `git diff --check` lulus.
- **DB dev:** tidak ada migration/DDL/DML/seeder yang dijalankan pada `rt_rw_digital` pada Phase 1B; skema dev tidak berubah (tetap 41 tabel / 40 migration `Ran` per verifikasi read-only sebelumnya). Seluruh test hanya memakai `rt_rw_digital_test`.
- **Batasan cakupan:** belum ada endpoint upload/pengelolaan file, aturan otorisasi nyata (Phase 1C), integrasi dekripsi `IdentityCipher` ke Service/API kependudukan, audit akses file sensitif, atau keyring rotasi multi-versi; semuanya pekerjaan Phase 1C+.

## 15. Status Implementasi Phase 1C — Autentikasi, Role & Policy (Tanpa Perubahan Skema)

**Phase 1C 🚧 diimplementasikan pada branch `feat/phase-1c-auth-role-policy` (PR #19 terbuka, belum di-merge). Tidak ada migration, tabel, kolom, index, atau constraint baru; baseline v1.5 tidak diubah.** Seluruh tabel/constraint yang dibutuhkan (`roles`, `users`, `user_roles`, `kk_claims`, `households`, `residents`, `houses`, `stored_files`, `audit_logs`, `sessions`, `personal_access_tokens`, dll.) sudah tersedia dari fase sebelumnya.

- **Autentikasi & gate:** route Sanctum SPA (`auth/login`, `auth/register` publik; `auth/me`, `auth/logout`, `auth/change-password` dengan `auth:sanctum` + `account.active`; endpoint lain dengan `password.changed`); rate limit login 5 kegagalan/15 menit per akun + IP; lock `failed_login_count`/`locked_until`; sesi diregenerasi/diinvalidasi; tidak ada Bearer token SPA.
- **Role, scope & Policy:** hanya 7 role MVP; `RoleAssignmentService` menegakkan scope dan dedupe nullable scope (kompensasi keterbatasan unique index MySQL §9); `UserPolicy`, `HouseholdPolicy`, `KkClaimPolicy`, `StoredFilePolicy` region-scoped fail-closed, tanpa `Gate::before`.
- **Klaim KK (AUT-02):** `existing`/`new_household`; ciphertext + HMAC (`requested_kk_*`, `claimant_nik_*`) dan lock unik `active_household_id`/`active_claim_hmac`; transaksi `lockForUpdate()`; status `pending`/`needs_revision`/`approved`/`rejected`/`withdrawn`; approve `new_household` membuat `households` + `residents` kepala keluarga dalam satu transaksi; verifikasi Ketua RT scope; payload bermask.
- **Akun bantuan, reset & audit:** password sementara CSPRNG 16 karakter tampil sekali, hash bcrypt, `must_change_password = true`, role `warga`; reset oleh pengurus scope + invalidasi sesi/token; `AuditService` menulis `audit_logs` dengan sanitasi rahasia.
- **Integrasi identitas:** `IdentityService` membungkus `IdentityCipher` untuk HP pengguna/klaim; tidak ada kolom/accessor plaintext baru; kunci hilang gagal-closed.
- **`StoredFilePolicy` nyata:** validasi metadata + relasi tunggal + aturan pemilik/role/scope/klasifikasi/status per entitas; hanya `public` pada rekap Kas RW `published` yang membuka akses tanpa cek role/scope (rekap Kas RT tidak pernah publik; `internal`/`personal`/`sensitive` wajib role/scope; logo/foto `internal` wajib role/scope); menolak orphan/ambiguous/lintas scope; tanpa bypass `sensitive`. Kegagalan invalidasi sesi/token saat ganti/reset kata sandi membatalkan transaksi dengan respons generik dan log aman.
- **Test & quality gate:** 61 test Phase 1C / 1259 assertion; full suite sequential di `rt_rw_digital_test` (safety guard §8) **776 tes lulus / 7316 assertion**; Pint, `php -l` 49 file, `composer validate`, frontend `lint`/`typecheck`/`build`, dan `git diff --check` lulus.
- **DB dev:** tidak ada migration/DDL/DML/seeder yang dijalankan pada `rt_rw_digital` pada Phase 1C; skema dev tidak berubah (tetap 41 tabel / 40 migration `Ran` per verifikasi read-only sebelumnya). Seluruh test hanya memakai `rt_rw_digital_test`.
- **Batasan cakupan:** belum ada endpoint upload/pengelolaan file, modul kependudukan Phase 1D, installer, UI pengelolaan akun/role/reset, keyring rotasi multi-versi, atau notifikasi.
