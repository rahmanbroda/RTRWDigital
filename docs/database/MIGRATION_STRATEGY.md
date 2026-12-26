# MIGRATION STRATEGY — DARI schema_mysql_v1.5.sql KE LARAVEL MIGRATIONS

**Status:** Phase 1A.1 selesai — grup 01 (region & population) sudah diimplementasikan (8 migration, 7 model, 33 test; lihat §7). Grup 02+ belum.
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
02 auth_organization: roles, users (v1.5), user_roles, kk_claims, organization_positions, officer_terms
03 files_system: stored_files, settings, audit_logs, notifications
   (+ FK rws.logo_file_id, officer_terms.photo_file_id)
04 cash_accounts_due_types: cash_accounts, cash_categories, due_types, due_type_rt_targets,
   due_type_household_targets, due_type_cash_accounts
05 cash_transfer_entries: cash_transfers, cash_entries, cash_transfer_logs, cash_period_closings,
   cash_reports, cash_report_lines (+ FK sirkular transfer↔entry)
06 dues_payments_credit: dues, payments, payment_allocations, payment_logs,
   household_credit_ledger, credit_allocations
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
| `resident_events.recorded_by` | `users.id` | `fk_resident_events_recorder` | RESTRICT | **Phase 1A.2** (setelah `users` v1.5) |
| `resident_documents.uploaded_by` | `users.id` | `fk_resident_documents_uploader` | SET NULL | **Phase 1A.2** (setelah `users` v1.5) |
| `rws.logo_file_id` | `stored_files.id` | `fk_rws_logo_file` | SET NULL | **Phase 1A.3** (setelah `stored_files`) |
| `resident_documents.file_id` | `stored_files.id` | `fk_resident_documents_file` | RESTRICT | **Phase 1A.3** (setelah `stored_files`) |

Catatan penting untuk Phase 1A.2/1A.3:
1. Tabel `users` saat ini masih **scaffold Laravel** — FK `recorded_by`/`uploaded_by` baru dipasang **setelah** migration `users` v1.5 menggantikannya; jangan menambah FK ke tabel scaffold.
2. Tabel `stored_files` dibuat di Phase 1A.3 (grup 03); FK `file_id`/`logo_file_id` ditambahkan setelahnya (lihat §2 — pola `Schema::table`).
3. Test `RegionPopulationSchemaTest::test_deferred_foreign_keys_are_not_installed_yet` harus diperbarui saat FK ditunda mulai dipasang (hapus entri terkait dari daftar `$deferred`).

## 8. Perlindungan Database Uji (Review Fix Phase 1A.1)

- **Preflight guard sebelum `RefreshDatabase`**: `apps/api/tests/TestCase.php` meng-override `setUpTraits()`. Untuk test class yang memakai `RefreshDatabase`, `Tests\Support\TestDatabaseSafetyGuard` memvalidasi konfigurasi (APP_ENV `testing`, `database.default` & `connections.mysql.driver` = `mysql`, `connections.mysql.database` persis `rt_rw_digital_test`, `DB_URL` kosong) lalu **koneksi aktual** (driver `mysql` + `SELECT DATABASE()` = `rt_rw_digital_test`) **SEBELUM `parent::setUpTraits()`**. Fail closed: satu kondisi gagal → exception dengan pesan `PREFLIGHT DATABASE SAFETY GAGAL ...` tanpa credential — `refreshDatabase()`/`migrate:fresh` tidak pernah dieksekusi.
- **Dilarang**: `rt_rw_digital` (development) tidak boleh menerima `migrate:fresh`, `db:wipe`, rollback, `DROP`, atau `TRUNCATE` dari test; tidak ada fallback otomatis ke database development.
- **`phpunit.xml`**: `force="true"` pada `APP_ENV`, `DB_CONNECTION`, `DB_DATABASE`, `DB_URL` **+ pasangan `<server>`** untuk keempat variabel. Alasan teknis: di PHPUnit 12 `force="true"` hanya meng-override `putenv`+`$_ENV`; Env Laravel (Dotenv immutable) membaca `$_SERVER` lebih dulu dan di Windows environment eksternal masuk ke `$_SERVER` — pasangan `<server>` memaksa `$_SERVER` sehingga env luar tidak dapat mengganti target database test.
- **Simulasi override (hasil nyata)**: env `DB_DATABASE=rt_rw_digital` diekspor sementara untuk seluruh suite → tetap **80 tes lulus / 964 assertion** di `rt_rw_digital_test` (preflight mengonfirmasi `SELECT DATABASE()` = `rt_rw_digital_test`); sebelum/sesudah simulasi dev `rt_rw_digital` tetap **17 tabel & 12 migrasi `Ran`** (tanpa migration/refresh); env sementara dihapus setelahnya.
- **Test guard**: `tests/Unit/TestDatabaseSafetyGuardTest.php` (13 test — positif + negatif config/aktual/URL/environment, tanpa koneksi DB) dan `tests/Feature/DatabaseSafetyGuardTest.php` (3 test — urutan preflight sebelum bootstrap trait lewat `TraitBootstrapProbe`, preflight positif koneksi aktual, verifikasi `force="true"` + `<server>` pada phpunit.xml).
- **Metadata lengkap**: `RegionPopulationSchemaTest::test_full_column_metadata_matches_schema_and_timestamp_policy` memeriksa `column_type` (+panjang VARCHAR/CHAR), `data_type`, nullability, default value, auto_increment, unsigned, tipe date/timestamp, HMAC `binary(32)`, ciphertext `text` untuk seluruh kolom 7 tabel. Keputusan timestamp §4 (nullable tanpa default DB vs `created_at` `CURRENT_TIMESTAMP`) diuji eksplisit — perbedaan yang disengaja terhadap teks DDL v1.5.

