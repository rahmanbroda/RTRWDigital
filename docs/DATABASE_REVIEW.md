# DATABASE REVIEW — RT/RW DIGITAL v1.5

**Objek audit:** `schema_mysql_v1.5.sql` (1.825 baris), dicek silang dengan `DATABASE_DESIGN_RT_RW_Digital_v1.5.md` dan `PRD_RT_RW_Digital_v1.5.md`.
**Tanggal:** 26 Desember 2026
**Metode:** pembacaan penuh + analisis statis (regex/penghitungan). **SQL tidak dijalankan pada database berisi data penting.** Saat audit (Phase 0) MySQL 8 belum terpasang; seluruh referensi MariaDB di dokumen ini adalah catatan historis audit terhadap dokumen sumber v1.5.

> **Keputusan database (Phase 0.1):** Pemilik produk menetapkan **MySQL 8.0.16+ sebagai satu-satunya database** — lihat `docs/decisions/ADR-0002-MYSQL-ONLY.md`. MariaDB tidak didukung, sehingga baris-baris perbandingan MariaDB di dokumen ini tidak berlaku operasional. Dokumen sumber v1.5 tidak diubah.

Legenda status: ✅ valid (statis) · 🟡 valid dengan catatan · ⚠️ perlu keputusan · ❌ masalah/belum tervalidasi runtime.

---

## 1. Ringkasan Eksekutif

- Skema berisi **87 tabel** (sesuai klaim dokumen), **242 foreign key**, **74 CHECK constraint**, **63 UNIQUE key**.
- Semua tabel memakai `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` — konsisten.
- Semua PK bisnis memakai `BIGINT UNSIGNED AUTO_INCREMENT`; tabel dukungan framework memakai PK natural (string/int) — wajar.
- Seed: 8 role + 12 rule DCC (cocok dengan 12 aturan PRD §7.11). Diakhiri `-- END OF SCHEMA`.
- **Tidak ada masalah fatal yang menghalangi** konversi ke Laravel migrations, tetapi ada **1 temuan menengah yang butuh keputusan sebelum Phase 3 (Surat)** — status `letter_requests` tidak lengkap dibanding istilah PRD — dan beberapa temuan rendah (role ekstra, duplikasi template, kolom `is_secret`).
- DDL membutuhkan **MySQL 8.0.16+** agar CHECK ditegakkan. MariaDB lokal XAMPP (10.4.32) **tidak memenuhi syarat minimum** (PRD: MariaDB 10.6+).

---

## 2. Pemeriksaan Terstruktur

| # | Pemeriksaan | Hasil | Catatan |
|---|---|---|---|
| 1 | Urutan pembuatan tabel | ✅ | Tabel induk dibuat lebih dulu; FK sirkular diselesaikan via `ALTER TABLE` setelah tabel pasangannya ada: `rws.logo_file_id → stored_files`, `households.head_resident_id → residents`, `officer_terms.photo_file_id → stored_files`, `resident_documents.resident_event_id` (kolom + FK ditambah via ALTER), `cash_transfers.source_entry_id/destination_entry_id → cash_entries` |
| 2 | Primary key | ✅ | `BIGINT UNSIGNED AUTO_INCREMENT` konsisten di 81 tabel bisnis; `sessions`, `cache`, `cache_locks`, `job_batches`, `failed_jobs`(id auto), `password_reset_tokens` memakai kunci natural framework |
| 3 | Foreign key | ✅ | 242 FK; tipe kolom anak = induk (`BIGINT UNSIGNED`); mayoritas `ON DELETE RESTRICT`, `SET NULL` hanya untuk referensi opsional (creator/uploader/approver, dst.); penamaan `fk_*` unik per skema |
| 4 | FK sirkular | ✅ | `households ↔ residents`, `cash_entries ↔ cash_transfers`, `letter_attachments.source_attachment_id` (self), `cash_entries.reversal_of_id` (self): valid di InnoDB, tetapi butuh urutan insert/update yang benar di service layer & strategi khusus saat jadi migration |
| 5 | Unique constraint | 🟡 | 63 UNIQUE key; kunci penting ada: `users.household_id`, `dues(due_type_id, household_id, period_key)`, `payments.cash_entry_id`, `cash_entries(cash_account_id, entry_number)`, `cash_entries(source_type, source_id)`, `letter_attachments(letter_revision_id, letter_type_attachment_id)`, `letter_issued_documents` (nomor & urutan), `articles(rw_id, slug)`, `data_consistency_findings.finding_key`, `kk_claims.active_household_id`, `kk_claims.active_claim_hmac`. Catatan: beberapa aturan "maksimal satu default" tidak bisa lewat UNIQUE (lihat F-06/F-07) |
| 6 | Index | ✅ | Index skema scope (rt/rw + status + waktu) tersedia di tabel besar: `dues`, `payments`, `cash_entries`, `letter_requests`, `activities`, `complaints`, `sos_requests`, `audit_logs`. Nama `idx_dues_rt_period (rw_id, period_start)` agak menyesatkan tetapi benar secara teknis (F-17) |
| 7 | Tipe data | ✅ | Uang: `BIGINT UNSIGNED` (nominal positif) & `BIGINT` signed (saldo/total laporan) — tanpa FLOAT. NIK/KK/HP: ciphertext TEXT + `BINARY(32)` HMAC. Tanggal `DATE`, waktu `DATETIME`, IP `VARBINARY(16)`. Payload opsional `JSON` |
| 8 | CHECK constraint | 🟡 | 74 CHECK (status/enum, tanggal wajar, XOR subjek, scope kas, artikel rt_specific ⇒ rt_id NOT NULL, `max_advance_months <= 3`, dsb.). **Hanya ditegakkan di MySQL 8.0.16+.** Temuan status surat: F-01 |
| 9 | Engine InnoDB | ✅ | 87/87 tabel InnoDB |
| 10 | Charset/kolasi | ✅ | 87/87 `utf8mb4` + `utf8mb4_unicode_ci`; cocok dengan default koneksi MySQL Laravel (`DB_COLLATION=utf8mb4_unicode_ci`) sehingga migration tidak perlu override per kolom |
| 11 | Relasi & integritas data | 🟡 | Relasi utama sesuai ERD dokumen (§5). Aturan lintas tabel yang tidak bisa dijamin SQL (kepala KK anggota household yang sama, rt di bawah rw yang sama, kas sumber ≠ tujuan sdh CHECK, satu akun utama per KK sdh UNIQUE, dst.) terdaftar di dokumen desain §9 dan harus ditegakkan di Service Layer + Policy |
| 12 | Seed | ✅ | `roles` (8) dan `data_consistency_rules` (12) memakai INSERT biasa. Catatan: INSERT `roles` diletakkan sebelum tabel `users` (tidak ada FK ke roles saat itu — aman) |
| 13 | Tabel dukungan Laravel | 🟡 | `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` sudah ada. **`personal_access_tokens` (Sanctum) tidak ada di 87 tabel** → ditambahkan sebagai tabel framework (migration Sanctum sudah terpasang di Phase 0). `users` skema kustom (tanpa kolom `name` default Laravel) → migration users bawaan Laravel harus diganti di Phase 1 |
| 14 | Privasi pada skema | ✅ | NIK/KK/HP hanya ciphertext + hmac; `form_data_encrypted` untuk form surat; `address_snapshot` di SOS; tidak ada kolom plaintext NIK/KK |
| 15 | Kompatibilitas MariaDB 10.4 (lokal) | ❌ | Secara sintaks banyak yang kompatibel (CHECK sejak 10.2), tetapi JSON di MariaDB = alias LONGTEXT tanpa validasi, dan versi ini **di bawah syarat PRD (MariaDB 10.6+)**. Tidak diuji runtime; jangan dijadikan target |

---

## 3. Daftar Temuan

### 3.1 Temuan yang butuh keputusan / tindak lanjut

| ID | Tingkat | Temuan | Dampak | Rekomendasi | Status |
|---|---|---|---|---|---|
| F-01 | Menengah | `letter_requests.current_status` CHECK hanya: `draft, submitted, rt_review, revision_required, rt_approved, rw_review, rw_rejected, ready_to_sign, signed, completed, closed`. PRD memakai istilah **Ditolak RT**, **Dicetak**, **Dibatalkan** yang tidak ada padanannya | Tidak bisa menyimpan status "ditolak RT" di level permohonan; "dicetak"/"dibatalkan" tidak terlacak | Tambah nilai `rt_rejected`, `printed`, `cancelled` pada CHECK di skema v1.6 (migration Phase 3), atau tetapkan mapping resmi (mis. `closed` = dibatalkan) dan catat di dokumen desain | ⚠️ Keputusan sebelum Phase 3 |
| F-02 | Rendah | Role `petugas_keamanan` di-seed tetapi tidak ada di PRD §6.1/§6.3 | Hak akses tidak terdefinisi; berpotensi salah otorisasi bila dipakai | **✅ Diputuskan (Phase 0.1.1):** MVP hanya memakai **tujuh role** PRD (`ketua_rw`, `sekretaris_rw`, `bendahara_rw`, `ketua_rt`, `sekretaris_rt`, `bendahara_rt`, `warga`); `petugas_keamanan` TIDAK dibuat di seeder MVP, tidak diberi permission, tidak dipakai otorisasi; dipertimbangkan kembali nanti setelah definisi tugas & matriks akses disetujui. Penyesuaian seed 8→7 dilakukan di seeder Phase 1A — `schema_mysql_v1.5.sql` (arsip baseline) TIDAK diubah. Aturan: `docs/database/MIGRATION_STRATEGY.md` §2.2 | ✅ Keputusan ditetapkan — diterapkan di seeder Phase 1A |
| F-03 | Rendah | `letter_types.template_body` (LONGTEXT) + tabel `letter_templates.template_content` | Dua sumber template bisa beda isi | Tetapkan `letter_templates` sebagai kanonik; kolom `template_body` tidak dipakai (atau di-drop di v1.6) | ⚠️ Keputusan (Phase 3) |
| F-04 | Rendah | `settings.is_secret` ada padahal PRD melarang rahasia disimpan di `settings` | Risiko menyimpan rahasia di DB | **✅ Diputuskan (Phase 0.1):** tabel `settings` DILARANG menyimpan password, token, API key, maupun kunci enkripsi; `is_secret` hanya metadata; semua credential & kunci lewat environment/konfigurasi server; tidak disimpan di DB atau dicetak ke log. Aturan lengkap: `docs/database/MIGRATION_STRATEGY.md` (Aturan tabel `settings` & rahasia) | ✅ Keputusan ditetapkan — aturan wajib dipatuhi di Phase 1 |
| F-05 | Rendah | `letter_types.approval_rt_required`/`approval_rw_required` berpotensi menonaktifkan alur wajib RT→RW (PRD: semua surat lewat RT lalu RW) | Surat bisa lolos tanpa persetujuan | Tetapkan semantik: flag hanya untuk tahapan tambahan, atau abaikan; service wajib menegakkan RT→RW | ⚠️ Keputusan (Phase 3) |
| F-06 | Rendah | "Hanya satu `is_default` per `due_type_id`" tidak bisa dijamin UNIQUE (kolom `is_default` 0/1) | Bisa ada 2 kas default | Validasi di Service Layer saat simpan; (opsional) unique index parsial tidak didukung MySQL → pakai service + test | ✅ Diterima (service rule) |
| F-07 | Rendah | Tidak ada constraint "maks. 1 akun kas scope `rw` per RW" / "1 kas `rt` per RT" | Bisa dibuat akun kas ganda | Service Layer rule saat pembuatan kas; pertimbangkan generated column + UNIQUE di v1.6 | ✅ Diterima (service rule) |
| F-08 | Rendah | `organization_positions` tanpa UNIQUE `(rw_id, rt_id, position_name)` | Jabatan ganda dalam satu RT/RW | Tambah UNIQUE di v1.6 atau validasi service | ⚠️ Rendah |
| F-09 | Rendah | `task_swaps` CHECK mewajibkan `replacement_household_id` XOR `replacement_resident_id` NOT NULL saat pengajuan | Warga tidak bisa mengajukan penggantian tanpa langsung menunjuk pengganti; PRD TGS-02 tidak eksplisit | Klarifikasi: bila pengganti ditentukan RT, longgarkan CHECK (nullable keduanya sampai disetujui) | ⚠️ Klarifikasi (Phase 4) |
| F-10 | Info | `idx_dues_rt_period (rw_id, period_start)` namanya menyebut "rt" padahal kolomnya `rw_id` | Kosmetik | Biarkan atau rename saat migration | ℹ️ Kosmetik |
| F-11 | Info | `users` tanpa kolom `name` standar Laravel | Model `User` default perlu disesuaikan | Sudah dicatat di roadmap Phase 1: ganti migration users bawaan dengan skema v1.5 + sesuaikan model | ✅ Diterima (Phase 1) |
| F-12 | Info | `personal_access_tokens` tidak termasuk 87 tabel | Skeptis jumlah tabel | Tabel dukungan framework Sanctum (sudah dibuat di Phase 0); skema bisnis tetap 87 | ✅ Diterima |
| F-13 | Info | Kolom `relationship_to_head` bebas (tanpa CHECK) dan validasi nilai dilakukan DCC | Sesuai desain; DCC rule `DCC_INVALID_RELATIONSHIP` | Tidak ada aksi | ✅ Sesuai desain |
| F-14 | Info | `social_aid_decision_items` punya 2 UNIQUE (`(decision_id, application_id)` dan `(application_id)`) — yang kedua membuat yang pertama redundan | Tidak salah; satu aplikasi hanya bisa punya satu keputusan | Biarkan (dokumentasi) | ✅ |
| F-15 | Info | `activity_registrations`/`activity_attendances` UNIQUE dengan kolom nullable + CHECK XOR | Aman: baris non-null selalu terkunci unik oleh salah satu UNIQUE | Tidak ada aksi | ✅ |

---

## 4. Perbandingan PRD vs Database Design vs SQL

| Area | PRD v1.5 | Database Design v1.5 | SQL v1.5 | Status |
|---|---|---|---|---|
| Versi database | MySQL 8.0+ / MariaDB 10.6+ | MySQL 8.0.16+ agar CHECK aktif | Header: MySQL 8.0.16+ | 🟡 PRD perlu revisi minor (8.0.16+) atau sepakati constraint aplikasi |
| Nama tabel | usulan §12.2 (`positions`, `org_profiles`, `credit_ledger`, `letter_type_attachments`, dst.) | final §4 (87 tabel) | 87 tabel sesuai desain | ✅ PRD hanya usulan |
| Status surat | §7.5 Diajukan… Selesai; alternatif Ditolak RT/RW, Perlu Perbaikan, Dibatalkan; ada tahap Dicetak | ringkas (tidak enumerasi) | CHECK tanpa `rt_rejected/printed/cancelled` | ⚠️ F-01 |
| Status bansos | §7.12: calon, diusulkan, diteruskan, ditolak_rw, perlu_perbaikan, ditetapkan_kelurahan, tidak_ditetapkan, direalisasikan | ringkas | `candidate, proposed, forwarded, rejected_rw, needs_revision, selected_by_village, not_selected, realized, closed` | ✅ mapping 1:1 + `closed` |
| Status aduan | diterima, diproses, selesai, ditolak | ringkas | `received, in_progress, forwarded, waiting_info, resolved, rejected, closed` | ✅ superset |
| Status SOS | diterima → ditangani → selesai | ringkas | `received, acknowledged, handling, completed, cancelled` | ✅ |
| Role | 7 role aplikasi + publik + pengelola teknis (non-role) | — | 8 seed (+`petugas_keamanan`) | ✅ Keputusan Phase 0.1.1 (F-02): MVP hanya 7 role — seeder Phase 1A mengisi 7 role tanpa `petugas_keamanan`; SQL v1.5 arsip tidak diubah |
| Kategori kas | contoh di §7.4 | kategori per akun/RW | `cash_categories` | ✅ |
| Aturan `max_advance_months` | maks. 3 bulan (IUR-08) | — | CHECK `<= 3` + default 3 | ✅ |
| `letter_types` approval flags | semua surat RT→RW wajib | flags ada | flags ada | ⚠️ F-05 |
| Rekap Kas RW publik | agregat tanpa data pribadi | dari akun scope `rw` terpublikasi | `cash_reports` + `report_status` | ✅ |
| Uji skenario | — | README ZIP menyebut "Bab 14" (dokumen hanya 11 bab) | — | ℹ️ I-08 |

---

## 5. Risiko Konversi ke Laravel Migrations

Rinci di `docs/database/MIGRATION_STRATEGY.md`. Ringkasan risiko utama:

1. **FK sirkular** (`households↔residents`, `cash_entries↔cash_transfers`, self-FK): buat tabel tanpa FK sirkular lalu `Schema::table()` menambah FK di akhir migration yang sama; **jangan** mematikan FK check global.
2. **`ALTER TABLE ... ADD COLUMN`** (`resident_documents.resident_event_id`, `rws.logo_file_id`, `officer_terms.photo_file_id`): fold ke definisi `Schema::create` (kolom) dan tambahkan FK di akhir grup karena target belum ada saat create.
3. **CHECK constraint** tidak punya API schema builder: tulis via `DB::statement('ALTER TABLE ... ADD CONSTRAINT chk_... CHECK (...)')` dan guard dengan `if (DB::getDriverName() === 'mysql')`, atau andalkan validasi FormRequest + service untuk rule yang sama. **Rekomendasi: tetap pasang CHECK di MySQL (defense in depth) dan tulis test yang memverifikasi.**
4. **Default timestamp DB** (`DEFAULT CURRENT_TIMESTAMP` / `ON UPDATE CURRENT_TIMESTAMP`) vs `$table->timestamps()` Eloquent: putuskan konsisten — lihat MIGRATION_STRATEGY §4.
5. **`users` bawaan Laravel** harus diganti migration skema v1.5; hapus/hapus-buat ulang sebelum ada data produksi.
6. **`personal_access_tokens`** tetap dipakai (Sanctum), di luar 87 tabel bisnis.
7. **JSON + CHECK** hanya penuh di MySQL 8.0.16+ (bukan MariaDB 10.4 lokal).
8. Urutan migration mengikuti Database Design §11.2 dengan penyesuaian dependensi (lihat MIGRATION_STRATEGY).

---

## 6. Status Validasi & Rencana Uji Runtime

**Sudah dilakukan (Phase 0):**
- Analisis statis penuh (jumlah tabel/FK/CHECK/UNIQUE, urutan, charset, engine, FK sirkular, kesesuaian status dengan PRD).
- Verifikasi bahwa SQL **tidak dijalankan** pada database data penting.

**Belum dilakukan (menunggu environment MySQL 8.0.16+):**
1. Instal MySQL 8.0.16+ (atau 8.4 LTS) di komputer development (lihat DEVELOPMENT_GUIDE §2).
2. Buat database kosong `rt_rw_digital` charset `utf8mb4` collation `utf8mb4_unicode_ci`, user khusus aplikasi.
3. (Opsional) uji DDL mentah di database development terpisah `rt_rw_digital_ddl_test` untuk memvalidasi sintaks CHECK/FK sebelum ditulis ke migration.
4. Phase 1: tulis Laravel migrations sesuai MIGRATION_STRATEGY, jalankan `php artisan migrate` di MySQL 8.0.16+.
5. Jalankan seeder role + DCC rule; verifikasi 87 tabel bisnis + tabel framework ada; uji skenario integritas (Bab 7 Database Design): klaim KK ganda ditolak, tagihan unik per periode, pembayaran membuat 1 entri kas, transfer menghasilkan pasangan tertaut, nomor surat tidak bentrok.
6. Uji backup & restore sebelum data asli dimasukkan.

**Catatan environment saat audit:** MariaDB XAMPP 10.4.32 (port 3306) tidak memenuhi syarat minimum dan sengaja tidak dipakai menjalankan DDL (historis — sejak Phase 0.1 development memakai MySQL 8.4.13; MariaDB tidak didukung, ADR-0002).


