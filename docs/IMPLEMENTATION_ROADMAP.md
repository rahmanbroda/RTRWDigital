# IMPLEMENTATION ROADMAP — RT/RW DIGITAL

**Basis:** PRD v1.5 §15 (6 tahap) + Phase 0 tambahan untuk fondasi repositori.
Setiap fase harus lulus gerbang kualitasnya sebelum lanjut; jangan melompati fase.

## Prinsip Eksekusi

1. Satu fase = satu tujuan yang dapat diuji. Tidak ada modul yang dikerjakan "sekalian".
2. Setiap endpoint punya: FormRequest (validasi), Policy (otorisasi), Service (aturan bisnis +
   transaksi), Feature test (termasuk kasus lintas RT/negative).
3. Skema database mengikuti `schema_mysql_v1.5.sql` (lihat `docs/database/MIGRATION_STRATEGY.md`);
   perubahan skema apa pun harus lewat dokumentasi keputusan (ADR / catatan revisi).
4. Definition of Done per fitur: kode + tes lulus + dokumentasi API diperbarui + UI terhubung +
   tidak ada data sensitif di log/respons publik.
5. Environment target: PHP 8.3+, MySQL 8.0.16+ lokal & server. Tanpa Redis/Node di server.

---

## Phase 0 — Project Foundation ✅ (selesai 26 Desember 2026)

| Deliverable | Status |
|---|---|
| Audit PRD, Database Design, SQL schema (`PROJECT_ANALYSIS.md`, `DATABASE_REVIEW.md`) | ✅ |
| Pemeriksaan environment + `scripts/check-env.php` | ✅ (MySQL 8.4.13; 22/22 pemeriksaan lulus — Phase 0.1.1: `DB_CONNECTION` + identitas MySQL resmi + versi + database target) |
| Arsitektur terdokumentasi (`ARCHITECTURE.md`, `ADR-0001.md`) | ✅ |
| Struktur monorepo (apps/api, apps/web, deploy, docs, scripts) | ✅ |
| Laravel 13.49: MySQL `.env.example`, Sanctum, API `/api/v1`, `/api/health`, `ApiResponse`, `AssignRequestId`, CORS ketat, strict model, Pint, 6 tes lulus | ✅ |
| Next.js 16.5 static export: App Router TS, Tailwind v4 + shadcn/ui (radix/nova), token warna PRD, `apiFetch` + service layer, `AuthProvider`, PWA manifest, halaman `/`, `/login`, `/portal`; lint + typecheck + build `out/` lulus | ✅ |
| Dokumentasi pengembangan, roadmap, status proyek | ✅ |
| Modul bisnis | Sengaja **belum** dibuat |

---

## Phase 1 — Fondasi Data, Autentikasi, Installer, Kependudukan

Tujuan: installer bersih → terkunci; login/role/Policy berjalan; data RT/rumah/KK/warga; registrasi hybrid.
Prasyarat: **MySQL 8.0.16+ terpasang**, `IDENTITY_ENCRYPTION_KEY` & `IDENTITY_HMAC_KEY` dibuat.

### 1A. Migrations & Model dasar

**Progress Phase 1A (sub-tahap):**
- ✅ **1A.1 — Region & Population (selesai)**: 8 migration (`rws`, `rts`, `houses`, `households`, `residents`, `resident_events`, `resident_documents` + FK sirkular `fk_households_head_resident`) + 7 model (`Rw`, `Rt`, `House`, `Household`, `Resident`, `ResidentEvent`, `ResidentDocument`) + 33 test (schema, relasi, integritas). FK ditunda: `rws.logo_file_id`, `resident_documents.file_id`.
- ✅ **1A.2.1 — Auth Core (merged ke `main` melalui PR #3)**: 4 migration (`roles`, `users` v1.5, `user_roles`, 2 FK users), 3 model (`Role`, `User`, `UserRole`), seeder 7 role MVP (F-02; `RoleSeeder`, idempotent), 29 test Auth Core (total suite 109 tes / 1363 assertion). FK `fk_resident_events_recorder` & `fk_resident_documents_uploader` selesai; dev `rt_rw_digital` 19 tabel / 16 migration `Ran`; `RoleSeeder` dev dijalankan 2× idempotent.
- ✅ **1A.2.2 — Claims & Organization (merged ke `main` melalui PR #4)**: 3 migration (`kk_claims`, `organization_positions`, `officer_terms`), 3 model (`KkClaim`, `OrganizationPosition`, `OfficerTerm`) + relasi balik pada `User`/`Household`/`House`/`Rt`/`Rw`, 25 test (schema 11 / model 6 / integrity 8), suite 134 tes / 1823 assertion, Pint & PHP lint lulus; migration dev aditif diterapkan → 22 tabel / 19 migration `Ran`; merge commit `8c0199302195cf364fa01ca5302dc5e21786e833`. FK `fk_officer_terms_photo` (`officer_terms.photo_file_id`) masih ditunda ke Phase 1A.3.
- ✅ **1A.3 — Files & System (1A.3a–1A.3e; seluruhnya merged ke `main`)**: 1A.3a `stored_files` + model `StoredFile` (PR #6); 1A.3b tiga FK tertunda `fk_rws_logo_file` (SET NULL), `fk_resident_documents_file` (RESTRICT), `fk_officer_terms_photo` (SET NULL) (PR #7); 1A.3c `settings` + model `Setting` + `User::settingsUpdated()` — aturan rahasia F-04/§2.1 dipatuhi, tanpa `SettingSeeder` (PR #8); 1A.3d `audit_logs` + model `AuditLog` (`UPDATED_AT = null`, atribut sensitif hidden) + `auditLogs()` pada `Rw`/`Rt`/`User` (PR #9); **1A.3e `notifications`** + model `Notification` + `User::notifications()` — **merged ke `main` melalui PR #15** (merge commit `55f3834cc985ca53ed932c9183c01284e7c31029`) sesuai keputusan U-06 (kanal MVP in-app; satu baris per penerima; jenis awal `sos.created` & `dcc.finding_created`; prioritas SOS `urgent`/DCC `normal`; status via `read_at`; polling dashboard maks 30 dtk; SOS langsung setelah transaksi berhasil; DCC boleh Laravel database queue; tanpa auto-delete sebelum U-11; kanal lain di luar MVP). **Dispatcher/pengiriman, polling, queue worker, API notifikasi tetap pekerjaan fase berikutnya.** Grup 03 tuntas di level skema dan sudah menjadi bagian `main`.
- ✅ **1A.4 — Cash Schema (1A.4a–1A.4d selesai; merged via PR #10–#13)**: 1A.4a `cash_accounts`+`cash_categories` (PR #10); 1A.4b `due_types`+3 tabel target (PR #11); 1A.4c `cash_transfers`+`cash_entries`+`cash_transfer_logs` + FK sirkular `fk_cash_transfers_source_entry`/`_destination_entry` (PR #12); 1A.4d `cash_period_closings`+`cash_reports`+`cash_report_lines`, FK PDF laporan ke `stored_files` (PR #13). Grup 04 & 05 tuntas; full suite saat PR #13: 494 tes / 4584 assertion. DB dev `rt_rw_digital` (verifikasi read-only 31 Desember 2026): 41 tabel / 40 migration `Ran`; migration 1A.3–1A.5b sudah diterapkan aditif pada batch 5, 1A.5c–1A.5d belum.
- ✅ **1A.5a — Dues (merged ke `main` melalui PR #16, merge commit `1907659`)**: migration `2026_12_30_500001_create_dues_table` + model `Due` + relasi balik `Rw::dues()`/`DueType::dues()`/`Household::dues()`; 15 kolom sesuai baseline v1.5, tiga FK `ON DELETE RESTRICT` (`fk_dues_rw`, `fk_dues_type`, `fk_dues_household`), unique `uq_dues_type_household_period`, tiga index sekunder baseline, CHECK `chk_dues_status` (unpaid/partial/paid/cancelled/credited), InnoDB + `utf8mb4_unicode_ci`, timestamp §4, tanpa SoftDeletes. Test: `DuesSchemaTest` (12), `DueModelTest` (6), `DuesIntegrityTest` (21).
- ✅ **1A.5b–1A.5d — Payments, Allocations & Credits (merged ke `main` melalui PR #17, merge commit `1e3c609`)**:
  - **1A.5b `payments` & `payment_logs`:** migration `500002`/`500003`; model `Payment` & `PaymentLog`; `PaymentSchemaTest` (23), `PaymentModelTest` (15), `PaymentIntegrityTest` (14).
  - **1A.5c `payment_allocations`:** migration `500004`; model `PaymentAllocation`; `PaymentAllocationSchemaTest` (11), `PaymentAllocationModelTest` (5), `PaymentAllocationIntegrityTest` (13).
  - **1A.5d `household_credit_ledger` & `credit_allocations`:** migration `500005`/`500006`; model `HouseholdCreditLedger` & `CreditAllocation`; `CreditLedgerSchemaTest` (16), `CreditLedgerModelTest` (8), `CreditLedgerIntegrityTest` (23).
- ✅ **Grup 06 `dues_payments_credit` — selesai di level skema (1A.5a–1A.5d)**: enam tabel (`dues`, `payments`, `payment_logs`, `payment_allocations`, `household_credit_ledger`, `credit_allocations`) + model + relasi + test schema/model/integrity; belum ada service/controller/API/workflow bisnis. DB dev `rt_rw_digital` (verifikasi read-only 31 Desember 2026): **41 tabel / 40 migration `Ran`** (1A.3–1A.5b sudah diterapkan aditif pada batch 5; 1A.5c–1A.5d belum). Full suite sequential di `rt_rw_digital_test`: **688 tes lulus / 5815 assertion**; Pint, PHP lint, dan `git diff --check` lulus.

- Ganti migration `users` bawaan dengan skema v1.5; sesuaikan model `User` (tanpa kolom `name`; `HasApiTokens`).
- Migration per grup sesuai MIGRATION_STRATEGY §3: region & population, auth & organization, files/audit/notification, settings; framework tables tetap.
- Seeder: **7 role MVP** (F-02 diputuskan Phase 0.1.1 — `petugas_keamanan` TIDAK dibuat; seeder idempotent; tambah test memastikan role tersebut tidak ada; lihat `MIGRATION_STRATEGY.md` §2.2), settings awal (patuhi aturan rahasia §2.1).
- Enum PHP untuk status (AccountStatus, ResidentStatus, dst.).
- **Exit:** `php artisan migrate:fresh --seed` di MySQL 8.0.16+ bersih; jumlah/struktur tabel terverifikasi test.

### 1B. Layanan identitas (enkripsi + HMAC) & file privat ✅ (merged ke `main` melalui PR #18, merge commit `a10ca5a530a7d6a09239d97d2b14c7feed0662d7`)
- [x] `IdentityCipher`: AES-256-GCM (nonce acak 12 byte, tag 16 byte, envelope berversi) dengan kunci enkripsi/HMAC terpisah dari environment (`config/identity.php`); material kunci wajib berbeda dari `APP_KEY` (dibandingkan setelah decoding byte sebenarnya, termasuk format `base64:` Laravel) dan satu sama lain; `hmac()` blind index SHA-256 biner 32 byte setelah normalisasi NFKC wajib via ext-intl (fail-closed bila `Normalizer` tidak tersedia/gagal) + `mask()` helper; fail-closed untuk kunci hilang/salah/identik/sama dengan `APP_KEY`, ciphertext/tag rusak, tanpa log plaintext/secret.
- [x] `StoredFileService`: validasi MIME dari isi file (`finfo`) + ekstensi, batas ukuran gambar 2 MB/PDF 5 MB (slot dapat lebih ketat), nama acak 128-bit, disk `local` privat (`storage/app/private`, tanpa URL publik), metadata `stored_files` (sha256 mentah, `uploaded_by`), pembersihan file orphan saat storage/DB gagal, respons unduhan aman (`nosniff`, `private, no-store`, validasi path/realpath).
- [x] Endpoint unduh berotorisasi fail-closed: `GET /api/v1/stored-files/{storedFile}/download` dengan `auth:sanctum` + `StoredFilePolicy` default-deny sampai aturan pemilik/role/scope/status/klasifikasi Phase 1C tersedia (aturan nyata diterapkan Phase 1C di bawah); tanpa sesi 401, terautentikasi 403, tidak ada akses publik langsung.
- [x] Konfigurasi & `.env.example`: `IDENTITY_ENCRYPTION_KEY`, `IDENTITY_HMAC_KEY`, `IDENTITY_KEY_VERSION`, batas file privat, dan requirement platform `ext-intl` di `composer.json`/`composer.lock` (placeholder kosong + generator, tanpa secret ter-commit). Tidak ada migration/tabel baru; baseline SQL/PRD tidak diubah.
- [x] Test: `IdentityCipherTest` (18), `StoredFileServiceTest` (9), `StoredFileDownloadTest` (5) — 32 test / 259 assertion; full suite sequential di `rt_rw_digital_test` **720 tes lulus / 6074 assertion**, Pint, PHP lint, dan `git diff --check` lulus; DB dev `rt_rw_digital` tidak disentuh.
- **Exit:** ✅ unit test roundtrip + duplikasi via HMAC; ✅ file privat tidak bisa diakses tanpa izin (auth + policy fail-closed). Aturan otorisasi nyata sudah diterapkan Phase 1C; upload API, integrasi dekripsi kependudukan, dan audit akses sensitif tersisa untuk fase berikutnya.

### 1C. Autentikasi, Role, Policy (AUT-01..06) ✅ (branch `feat/phase-1c-auth-role-policy`, PR #19 terbuka belum di-merge)
- [x] **Autentikasi Sanctum SPA:** `POST /api/v1/auth/login` (username atau nomor HP via HMAC), `POST /api/v1/auth/logout`, `GET /api/v1/auth/me`, `POST /api/v1/auth/change-password`, `POST /api/v1/auth/register`; cookie/session saja (tanpa Bearer/PAT untuk SPA), CSRF + regenerasi/invalidasi sesi; hanya akun `active`; pesan gagal generik; lock 5 kegagalan/15 menit per akun + rate limit IP 30/900 dtk; audit login tanpa identifier mentah.
- [x] **Gate wajib ganti kata sandi (AUT-04):** middleware `account.active` + `password.changed`; saat `must_change_password = true` hanya `me`/`logout`/`change-password` yang boleh diakses (endpoint lain 403 `MUST_CHANGE_PASSWORD`); ganti sandi memperbarui `password_changed_at`, menghapus flag, dan mengakhiri sesi lain.
- [x] **Role/scope & Policy:** hanya 7 role MVP (tanpa `petugas_keamanan`); helper scope + validitas tanggal; `RoleAssignmentService` menolak role non-MVP/scope tidak konsisten dan men-dedupe scope nullable; `UserPolicy`, `HouseholdPolicy`, `KkClaimPolicy`, `StoredFilePolicy` region-scoped fail-closed (tanpa `Gate::before`); `ketua_rw` pengelola role, `bendahara_*` tanpa kelola akun KK, akun officer tanpa KK hanya `ketua_rw`; isolasi lintas RT/RW diuji.
- [x] **Klaim KK (AUT-02):** `existing`/`new_household`; HMAC + ciphertext identitas (tanpa plaintext); lock unik `active_household_id`/`active_claim_hmac`; status `pending`/`needs_revision`/`approved`/`rejected`/`withdrawn`; approve `new_household` membuat KK + kepala keluarga dalam satu transaksi (`lockForUpdate`); verifikasi Ketua RT pada RT tujuan; payload bermask; visibilitas pemilik/pengurus dalam scope.
- [x] **Akun bantuan (AUT-03), reset kata sandi (AUT-06), audit:** password sementara CSPRNG 16 karakter tampil sekali, di-hash, `must_change_password = true`, role `warga`, HP terenkripsi; reset oleh pengurus dalam scope + invalidasi sesi/token + audit `audit_logs` (aktor, target, scope, request ID) dengan sanitasi rekursif rahasia.
- [x] **Integrasi `IdentityCipher`:** `IdentityService` untuk HP/KK/NIK (ciphertext + HMAC blind index NFKC via ext-intl), model tanpa accessor plaintext; gagal-closed bila kunci identitas hilang/tidak valid.
- [x] **`StoredFilePolicy` nyata** (menggantikan default-deny Phase 1B): validasi metadata file + tepat satu relasi entitas + aturan pemilik/role/scope RT-RW/klasifikasi/status per entitas (logo RW, dokumen warga, foto pengurus, transfer/entri/laporan kas, pembayaran); orphan/metadata invalid/lintas scope ditolak; tanpa bypass `sensitive`; endpoint unduh memakai Gate + stream privat.
- [x] **Frontend:** `/login`, `/register` (akun + klaim KK), `/portal` dengan `AuthProvider` `/api/v1/auth/me` nyata, gate wajib ganti sandi, status/revisi/tarik klaim, panel verifikasi klaim Ketua RT ter-scope; tidak ada password/token/NIK/KK di localStorage; `npm run lint`, `typecheck`, `build` lulus.
- [x] **Test & quality gate:** 61 test Phase 1C / 1259 assertion (`AuthFlowTest`, `RegionPolicyTest`, `AccountManagementTest`, `StoredFilePolicyTest`, `StoredFileDownloadTest`, `KkClaimWorkflowTest`, `AssistedAccountTest`, `PasswordResetAuditTest`, `IdentityIntegrationTest`); full suite sequential di `rt_rw_digital_test` (safety guard) **776 tes lulus / 7316 assertion**; Pint, `php -l` 49 file PHP, `composer validate`, `git diff --check` lulus. Tidak ada migration/tabel baru; DB dev `rt_rw_digital` tidak disentuh (tetap 41 tabel / 40 migration `Ran`).
- [x] **Exit AUT-01..06:** login/logout/sesi, gate ganti sandi, klaim KK existing/new_household, akun bantuan, reset+audit, isolasi RT/RW, dan penolakan akun utama kedua untuk KK yang sama lulus test. **Batasan:** UI pengelolaan akun/role/reset, upload file, keyring rotasi kunci, dan modul Phase 1D belum dibuat.

### 1D. Wilayah, Rumah, KK, Warga, Peristiwa (WRG-01..04, 06..08) ✅ (branch `feat/phase-1d-region-population`)
- CRUD RW/RT/rumah/KK/warga dengan `rw_id` konsisten & service validasi (kepala KK anggota household sama, rt di bawah rw sama).
- Impor CSV/Excel bertahap: unggah → `data_import_batches` → validasi baris → pratinjau → komit; tolak duplikat via HMAC.
- Peristiwa warga; dampak tagihan dieksekusi di Phase 2 (event dicatat + flag).
- ✅ Frontend terhubung ke `/data` (wilayah, rumah, KK, warga, peristiwa, dokumen, impor).
- ✅ Test: `RegionCrudTest`, `PopulationCrudTest`, `ResidentEventTest`, `ResidentDocumentTest`, `DataImportTest`, `DataImportSchemaTest`; full suite **801 tes lulus / 8492 assertion**.
- **Exit:** AC WRG-01..04, WRG-07 lulus; impor campuran invalid/valid bekerja.

### 1E. Web Installer (SYS-01..06)
- Route `/install` Laravel + lock file + nonce; compatibility check; tulis `.env` (600); runner migrasi/seeder terbatas; Ketua RW pertama; profil RW; lock atomik; 404/403 setelah lock.
- **Status (2 Januari 2027):** diimplementasikan pada branch `feat/phase-1e-web-installer` (PR #21 terbuka, belum di-merge). `InstallController` (`show`, `compat`, `configure`, `verifyConnection`, `createAdmin`), route bernama `install.*` dengan `throttle:install`, `BootstrapInstaller` untuk fresh install tanpa `APP_KEY`/tabel `sessions`, validasi database MySQL resmi via `DatabaseServerValidator`, `EnvFileWriter` atomik 0600, `InstallerLock` (lock proses + lock final), nonce single-use ber-TTL, `Rw` + akun Ketua RW + `UserRole` dalam transaksi. Perbaikan lanjutan: tahap `configure` membuang `bootstrap/cache/config.php` lama sebelum `.env` ditulis (gagal = error tanpa perubahan DB/.env) agar bootstrap berikutnya membaca konfigurasi baru, dan migrasi/seeder tetap hanya berjalan setelah target runtime tervalidasi; lock proses tidak diambil alih hanya karena TTL bila proses pemilik masih hidup, stale hanya bila TTL lewat dan proses terbukti mati, dengan pembersihan/pelepasan di bawah `flock` + verifikasi token/inode/isi. Test terfokus installer 45 lulus / 416 assertion, 0 incomplete; full suite 856 tes / 9001 assertion lulus, 0 skipped/incomplete; tanpa migration/tabel baru; dev DB tidak disentuh.
- **Exit:** uji instalasi bersih (PRD §7.14 & §13.8) lulus; kegagalan tengah proses dapat diulang tanpa duplikat.

Urutan aman: **1A → 1B → 1C → 1D → 1E** (installer memakai semuanya).

---

## Phase 2 — Iuran & Keuangan (IUR, KAS)

- Skema: `cash_accounts`, `cash_categories`, `due_types` (+targets), `dues`, `payments`, `payment_allocations`, `household_credit_ledger`, `credit_allocations`, `payment_logs`, `cash_entries`, `cash_transfers`, `cash_transfer_logs`, `cash_period_closings`, `cash_reports`, `cash_report_lines`.
  - Catatan status (sinkron 31 Desember 2026): 12 tabel skema kas/due-type (`cash_accounts`, `cash_categories`, `due_types` + 3 target, `cash_transfers`, `cash_entries`, `cash_transfer_logs`, `cash_period_closings`, `cash_reports`, `cash_report_lines`) sudah dibuat di level database pada Phase 1A.4a–1A.4d (PR #10–#13, merged ke `main`); enam tabel grup 06 (`dues`, `payments`, `payment_logs`, `payment_allocations`, `household_credit_ledger`, `credit_allocations`) sudah dibuat di level skema pada Phase 1A.5a–1A.5d (`dues` merged via PR #16; lima tabel lain merged via PR #17, merge commit `1e3c609`). Ruang lingkup Phase 2 tetap berupa service bisnis, Policy, endpoint, dan UI untuk modul ini.
- Services inti:
  - `DueGenerator` — job bulanan idempotent (`period_key` unik); insidental P1.
  - `PaymentService` — catat tunai/transfer; `pending_verification` → verifikasi → 1× `cash_entries` → alokasi tertua → maju maks. 3 bulan → kredit KK; pembalikan/koreksi + alasan + audit.
  - `CashTransferService` — draft → sent (`transfer_out`, dana perjalanan) → received (`transfer_in`, `transfer_id` sama); tolak/batal dengan pembalikan.
  - `CashReportService` — rekap bulanan per kategori (PDF/Excel), publikasi rekap Kas RW (agregat), tutup buku per akun.
- Policy: isolasi kas RT; Bendahara RW read-only kas RT; Warga hanya KK sendiri.
- Frontend: jenis iuran, tagihan & pembayaran (bukti transfer), tunggakan, kas RW/RT, transfer, rekonsiliasi, laporan.
- **Exit:** AC IUR-02,03,04,06,07,08,10 dan KAS-01,03,06,07,08,10 lulus dengan data uji; laporan gabungan tidak menggandakan transfer.

---

## Phase 3 — Administrasi Surat (SRT)

- Skema: `letter_types`, `letter_type_attachments`, `letter_templates`, `letter_number_sequences`, `letter_requests`, `letter_revisions`, `letter_attachments`, `letter_approvals`, `letter_issued_documents`, `letter_logs`.
- **Selesaikan F-01 (status), F-03 (template kanonik), F-05 (approval flags) sebelum mulai.**
- Services: pengajuan + slot lampiran (validasi tipe/ukuran per slot di backend); alur RT→RW (approval per level & per slot); revisi baru mempertahankan berkas (`source_attachment_id`); alokasi nomor atomik saat `ready_to_sign` (`SELECT ... FOR UPDATE`); PDF (dompdf) dengan kop, nomor, ruang tanda tangan; catat tanda tangan & selesai; arsip/histori.
- Frontend: jenis surat & slot, form pengajuan, detail/status/timeline, revisi, antrean verifikasi RT/RW, preview & cetak PDF, arsip.
- **Exit:** AC SRT-01..08 (≥2 lampiran selesai; pengajuan ulang `request_id` sama, `revision_number` baru; nomor resmi hanya saat siap tanda tangan; tombol kirim nonaktif bila slot wajib kosong).

---

## Phase 4 — Artikel, Kegiatan, Ronda, Aduan, Landing Page

- Skema: `articles`, `activity_series`, `activities` (+zones, registrations, attendances, photos, followups, minutes), `task_types`, `tasks`, `task_assignments`, `task_swaps`, `task_logs`, `complaints` (+attachments, logs).
- Artikel: Markdown disanitasi whitelist (U-04), visibilitas & status, feed publik/dalam, landing page publik (profil, pengurus, artikel, agenda, rekap Kas RW terbit).
- Kegiatan: CRUD, jadwal berulang (job scheduler, U-01), RSVP, kehadiran, dokumentasi, notulensi, tindak lanjut.
- Ronda: jadwal manual per periode (KK/individu), penggantian (putuskan F-09), log kejadian, rekap.
- Aduan: kirim → RT → teruskan RW → tanggapan → selesai/ditolak beralasan; log visible to reporter; tidak tampil publik.
- **Exit:** AC INF-01..04, UMK-01, PUB-01..03, KGT-01..07, TGS-01..04, ADU-01..04 lulus; tidak ada data pribadi di landing.

---

## Phase 5 — Layanan Tambahan (SOS, DCC, BNS, Status Sistem)

- Skema: `sos_requests`, `sos_logs`, `data_consistency_rules` (seed 12), `data_consistency_findings`, `social_aid_types`, `social_aid_eligibility`, `social_aid_marks`, `social_aid_applications`, `social_aid_decisions`, `social_aid_decision_items`, `social_aid_distributions`, `social_aid_logs`.
- SOS: tombol konfirmasi + teks keterbatasan; notifikasi in-app (polling ≤30 dtk); status received→acknowledged→handling→completed; histori pelapor.
- DCC: 12 rule engine di antrean (job harian, U-09), `finding_key` deterministik, review dengan alasan, ekspor CSV, notifikasi pengurus RT.
- BNS: kelayakan terpisah, usulan → verifikasi RW → keputusan kelurahan (nomor/tanggal/dokumen) → realisasi; tidak ada aksi menetapkan oleh RT/RW; warga lihat status KK sendiri; ekspor terbatas + audit.
- Status sistem (SYS-08): halaman Ketua RW (DB, queue, scheduler, versi, disk) tanpa rahasia.
- **Exit:** AC SOS-01..05, DCC-01..05, BNS-02..09 lulus.

---

## Phase 6 — Pilot & UAT

- Pilot 1 RT selama 2 minggu; pelatihan; perbaikan temuan; deployment final LAMP/LEMP (`deploy/` + DEPLOYMENT.md); backup harian + uji restore; panduan upgrade (SYS-10).
- **Exit (PRD §15):** pengurus mandiri menyelesaikan tugas dasar; seluruh AC P0 lulus; tidak ada cacat tinggi; rekonsiliasi, surat, SOS, BNS, installer lulus uji.

---

## P2 — Setelah MVP Stabil (bukan sekarang)

WhatsApp Business API, payment gateway (QRIS/VA), OTP, multi-RW/SaaS, integrasi DTKS, inventaris (`assets`, `asset_loans`), pendatang & buku tamu (`newcomers`, `visitors`), akun individual anggota keluarga, penugasan umum (TGS-06).

---

## Risiko & Mitigasi Ringkas

| Risiko | Mitigasi |
|---|---|
| Database lokal tidak memenuhi syarat | ✅ Selesai (Phase 0.1): MySQL 8.4.13 terpasang; MariaDB tidak didukung (ADR-0002); `scripts/check-env.php` menolak MariaDB dan versi < 8.0.16 |
| Kompleksitas transaksi keuangan (alokasi, kredit, transfer tertaut) | Service layer + test skenario AC + row lock; jangan di controller |
| FK sirkular & CHECK di migration | MIGRATION_STRATEGY §2–§3 + uji di MySQL 8 |
| Data pribadi (NIK/KK) bocor | Enkripsi + HMAC + masking + policy; jangan log plaintext |
| Scope creep ke P2 | Ikuti fase; P2 eksplisit ditunda |
| Perbedaan istilah status PRD vs SQL | Selesaikan F-01 sebelum Phase 3; catat keputusan di ADR |

**Langkah segera (kondisi terkini 1 Januari 2027):** review & merge PR #19 Phase 1C (`feat/phase-1c-auth-role-policy`: autentikasi Sanctum SPA, gate wajib ganti kata sandi, role/Policy region-scoped, klaim KK, akun bantuan, reset kata sandi + audit, `StoredFilePolicy` nyata, frontend login/klaim/verifikasi; 61 test Phase 1C; full suite 776 tes / 7316 assertion) → Phase 1D (CRUD wilayah/rumah/KK/warga + impor) → 1E. Phase 1B sudah merged ke `main` via PR #18 (merge commit `a10ca5a530a7d6a09239d97d2b14c7feed0662d7`); Phase 1A.5 via PR #17 (merge commit `1e3c609`). Penerapan migration 1A.5c–1A.5d (`500004`–`500006`) ke dev `rt_rw_digital` tetap langkah operasional terpisah (dev aktual 41 tabel / 40 migration `Ran`, tidak diubah pada Phase 1C). Keputusan U-06 sudah disetujui (1A.3e notifications merged via PR #15); mekanisme pengiriman/polling/queue/API menyusul fase Service/API.
