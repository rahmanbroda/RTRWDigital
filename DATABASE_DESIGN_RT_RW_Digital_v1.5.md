# DATABASE DESIGN — RT/RW DIGITAL v1.5

**Dokumen:** ERD Final dan Database Schema  
**Versi:** 1.0 (turunan PRD RT/RW Digital v1.5)  
**Tanggal:** 26 Desember 2026  
**Database:** MySQL 8.0.16+ / InnoDB / utf8mb4  
**Backend target:** Laravel REST API  
**Sumber kebutuhan:** `PRD_RT_RW_Digital_v1.5.md`

---

## 1. Tujuan dan status dokumen

Dokumen ini menurunkan kebutuhan data pada PRD v1.5 menjadi desain relasional yang dapat digunakan sebagai dasar Laravel migrations, model Eloquent, service layer, API, dan implementasi frontend.

Dokumen berpasangan dengan berkas:

- `schema_mysql_v1.5.sql` — DDL MySQL untuk tabel, indeks, constraint, dan seed awal role serta aturan DCC.
- `DATABASE_DESIGN_RT_RW_Digital_v1.5.md` — penjelasan ERD, kamus data ringkas, aturan integritas, dan transaksi bisnis.

**Status:** baseline teknis untuk review dan implementasi migration. DDL bukan pengganti review DBA, pengujian pada versi MySQL target, dan uji pemulihan backup sebelum produksi.

## 2. Keputusan yang dikunci

| Area | Keputusan |
|---|---|
| Cakupan awal | Satu instalasi untuk satu RW dengan beberapa RT; struktur tetap memiliki `rw_id` agar dapat diperluas |
| Akun warga | Hybrid; satu akun utama per KK pada MVP |
| Registrasi | Klaim mandiri atas KK yang sudah didata, atau permohonan pendataan baru; diverifikasi RT |
| Bantuan pengurus | Pengurus dapat membuat akun KK untuk warga yang memerlukan bantuan |
| Peran | Satu akun dapat memiliki beberapa role/penugasan, termasuk akun pengurus yang juga terhubung dengan KK sendiri |
| Keuangan | Kas RW dan setiap Kas RT merupakan buku kas terpisah |
| Setoran RT ↔ RW | Transfer antar-kas tertaut dengan status dana dalam perjalanan dan konfirmasi penerimaan |
| Iuran | Jenis/tagihan dikelola tingkat RW; uang masuk ke kas aktual yang menerima pembayaran |
| Surat | Semua permohonan melalui RT lalu RW; lampiran berupa slot per jenis surat; revisi disimpan sebagai histori |
| Teknologi data | MySQL 8.0.16+ sebagai target DDL; MariaDB memerlukan uji kompatibilitas tersendiri |
| Identitas | NIK/KK disimpan terenkripsi; HMAC blind index dipakai untuk deteksi duplikasi |
| File | File privat disimpan di luar web root; akses melalui endpoint terotorisasi |

## 3. Konvensi database

### 3.1 Engine, charset, dan tipe data

- Storage engine: InnoDB.
- Charset: `utf8mb4`.
- Collation: `utf8mb4_unicode_ci` untuk kompatibilitas yang luas.
- Primary key: `BIGINT UNSIGNED AUTO_INCREMENT` secara konsisten.
- Foreign key: `BIGINT UNSIGNED` dengan tipe yang sama.
- Nominal rupiah: `BIGINT UNSIGNED` untuk nilai transaksi positif; nilai saldo agregat dapat memakai `BIGINT` signed.
- NIK, nomor KK, nomor telepon, kode RT, dan nomor surat: tipe teks, bukan integer.
- Tanggal kejadian: `DATE`; waktu kejadian: `DATETIME`.
- Waktu server/database disimpan UTC. Antarmuka menampilkan `Asia/Jakarta`.
- Payload terstruktur opsional menggunakan `JSON`; informasi pribadi dalam payload form harus dienkripsi sebelum disimpan.

### 3.2 Versi MySQL

DDL ini menggunakan `CHECK` constraints yang ditegakkan pada MySQL 8.0.16+. PRD v1.5 menyebut MySQL 8.0+; untuk menjamin constraint `CHECK` benar-benar dijalankan, target instalasi sebaiknya dinaikkan secara eksplisit menjadi **MySQL 8.0.16 atau lebih baru**. Jika menerima MySQL 8.0 lebih lama atau MariaDB, jalankan test kompatibilitas dan jangan mengandalkan `CHECK` saja.

### 3.3 Soft delete dan penghapusan

- Data transaksi, pembayaran, surat, dokumen, keputusan bansos, serta log tidak dihapus permanen melalui UI.
- Data master yang sudah dipakai transaksi dinonaktifkan/diarsipkan, bukan dihapus.
- `deleted_at` hanya digunakan pada data tertentu yang memang mendukung soft delete.
- Foreign key umumnya menggunakan `RESTRICT` agar histori tidak hilang akibat penghapusan induk.
- `SET NULL` hanya digunakan untuk referensi opsional, misalnya pengguna yang sudah tidak aktif sebagai pencatat historis.

## 4. Ringkasan domain dan tabel

| Domain | Tabel | Kegunaan |
|---|---|---|
| Wilayah | `rws`, `rts`, `houses` | RW, RT, dan lokasi rumah |
| Kependudukan | `households`, `residents`, `resident_events`, `resident_documents` | KK, anggota, peristiwa warga, dokumen |
| Akun dan organisasi | `users`, `roles`, `user_roles`, `kk_claims`, `organization_positions`, `officer_terms` | Akun KK, klaim mandiri, role, masa jabatan |
| File dan sistem | `stored_files`, `settings`, `notifications`, `audit_logs`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` | Metadata file privat, konfigurasi, notifikasi, audit, dan tabel dukungan Laravel |
| Iuran | `due_types`, `due_type_rt_targets`, `due_type_household_targets`, `due_type_cash_accounts`, `dues`, `payments`, `payment_allocations`, `household_credit_ledger`, `credit_allocations`, `payment_logs` | Jenis iuran, tagihan, pembayaran, alokasi, kredit, histori |
| Kas | `cash_accounts`, `cash_categories`, `cash_entries`, `cash_transfers`, `cash_transfer_logs`, `cash_period_closings`, `cash_reports`, `cash_report_lines` | Kas RT/RW terpisah, transfer, tutup buku, publikasi rekap |
| Surat | `letter_types`, `letter_type_attachments`, `letter_templates`, `letter_number_sequences`, `letter_requests`, `letter_revisions`, `letter_attachments`, `letter_approvals`, `letter_issued_documents`, `letter_logs` | Permohonan, lampiran per slot, revisi, persetujuan, nomor resmi |
| Artikel | `articles` | Pengumuman, berita, UMKM dalam satu tabel |
| Kegiatan | `activity_series`, `activities`, `activity_zones`, `activity_registrations`, `activity_attendances`, `activity_photos`, `activity_followups`, `minutes` | Agenda, RSVP, kehadiran, dokumentasi, notulensi |
| Ronda | `task_types`, `tasks`, `task_assignments`, `task_swaps`, `task_logs` | Jadwal dan penugasan ronda/tugas |
| Aduan dan SOS | `complaints`, `complaint_attachments`, `complaint_logs`, `sos_requests`, `sos_logs` | Aduan privat dan permintaan darurat |
| DCC | `data_consistency_rules`, `data_consistency_findings` | Aturan pemeriksaan dan temuan kualitas data |
| Bansos | `social_aid_types`, `social_aid_eligibility`, `social_aid_marks`, `social_aid_applications`, `social_aid_decisions`, `social_aid_decision_items`, `social_aid_distributions`, `social_aid_logs` | Usulan, hasil keputusan kelurahan, realisasi, histori |
| P2 | `newcomers`, `visitors`, `assets`, `asset_loans` | Pendatang, buku tamu, inventaris, peminjaman |
| Import | `data_import_batches`, `data_import_rows` | Pratinjau, validasi, dan histori impor CSV/Excel |

## 5. ERD final per domain

Diagram dibagi per domain agar mudah dibaca. Semua relasi yang ditampilkan merujuk ke tabel pada DDL.

### 5.1 Wilayah, KK, warga, akun, dan role

```mermaid
erDiagram
    RWS ||--|{ RTS : memiliki
    RTS ||--o{ HOUSES : memiliki
    RTS ||--o{ HOUSEHOLDS : menaungi
    HOUSES ||--o{ HOUSEHOLDS : lokasi
    HOUSEHOLDS o|--o{ RESIDENTS : berisi
    HOUSEHOLDS ||--o| USERS : akun_utama
    RESIDENTS ||--o{ RESIDENT_EVENTS : mengalami
    RESIDENTS ||--o{ RESIDENT_DOCUMENTS : memiliki
    USERS ||--o{ KK_CLAIMS : mengajukan
    HOUSEHOLDS ||--o{ KK_CLAIMS : diklaim
    USERS ||--o{ USER_ROLES : mendapat
    ROLES ||--o{ USER_ROLES : mendefinisikan
    RWS ||--o{ ORGANIZATION_POSITIONS : memiliki
    RTS ||--o{ ORGANIZATION_POSITIONS : memiliki
    ORGANIZATION_POSITIONS ||--o{ OFFICER_TERMS : riwayat
    USERS ||--o{ OFFICER_TERMS : menjabat
```

**Aturan utama:** `users.household_id` bersifat nullable untuk akun yang belum lolos klaim dan memiliki unique index. Sesudah klaim disetujui, satu akun utama dihubungkan ke satu KK. Satu akun dapat memperoleh beberapa baris `user_roles` untuk penugasan pengurus.

### 5.2 Iuran, pembayaran, kredit KK, kas dan transfer

```mermaid
erDiagram
    RWS ||--o{ DUE_TYPES : mengatur
    DUE_TYPES ||--o{ DUES : menghasilkan
    HOUSEHOLDS ||--o{ DUES : ditagih
    DUE_TYPES ||--o{ DUE_TYPE_RT_TARGETS : target
    RTS ||--o{ DUE_TYPE_RT_TARGETS : sasaran
    DUE_TYPES ||--o{ DUE_TYPE_HOUSEHOLD_TARGETS : target
    HOUSEHOLDS ||--o{ DUE_TYPE_HOUSEHOLD_TARGETS : sasaran
    CASH_ACCOUNTS ||--o{ PAYMENTS : menerima
    HOUSEHOLDS ||--o{ PAYMENTS : membayar
    PAYMENTS ||--o{ PAYMENT_ALLOCATIONS : dialokasikan
    DUES ||--o{ PAYMENT_ALLOCATIONS : dilunasi
    HOUSEHOLDS ||--o{ HOUSEHOLD_CREDIT_LEDGER : memiliki
    HOUSEHOLD_CREDIT_LEDGER ||--o{ CREDIT_ALLOCATIONS : dipakai
    DUES ||--o{ CREDIT_ALLOCATIONS : dilunasi_kredit
    CASH_ACCOUNTS ||--o{ CASH_ENTRIES : memiliki
    CASH_CATEGORIES ||--o{ CASH_ENTRIES : kategori
    CASH_TRANSFERS ||--o{ CASH_ENTRIES : membentuk
    CASH_ACCOUNTS ||--o{ CASH_TRANSFERS : sumber_tujuan
    CASH_ACCOUNTS ||--o{ CASH_PERIOD_CLOSINGS : ditutup
    CASH_ACCOUNTS ||--o{ CASH_REPORTS : direkap
    CASH_REPORTS ||--o{ CASH_REPORT_LINES : rincian
```

**Aturan utama:** Kas RT dan Kas RW berbeda akun serta saldo. Pembayaran yang diverifikasi menciptakan satu entri pada kas yang benar-benar menerima dana. Setoran RT ke RW memakai `cash_transfers` dan entri kas pasangan yang tertaut.

### 5.3 Permohonan surat, lampiran, revisi dan nomor resmi

```mermaid
erDiagram
    LETTER_TYPES ||--o{ LETTER_TYPE_ATTACHMENTS : mendefinisikan
    LETTER_TYPES ||--o{ LETTER_TEMPLATES : memakai
    LETTER_TYPES ||--o{ LETTER_REQUESTS : jenis
    HOUSEHOLDS ||--o{ LETTER_REQUESTS : pemohon
    USERS ||--o{ LETTER_REQUESTS : mengajukan
    LETTER_REQUESTS ||--|{ LETTER_REVISIONS : memiliki
    LETTER_REVISIONS ||--o{ LETTER_ATTACHMENTS : memuat
    LETTER_TYPE_ATTACHMENTS ||--o{ LETTER_ATTACHMENTS : slot
    STORED_FILES ||--o{ LETTER_ATTACHMENTS : file
    LETTER_REVISIONS ||--o{ LETTER_APPROVALS : diperiksa
    LETTER_REQUESTS ||--o{ LETTER_LOGS : histori
    LETTER_REQUESTS ||--o| LETTER_ISSUED_DOCUMENTS : menghasilkan
    LETTER_NUMBER_SEQUENCES ||--o{ LETTER_ISSUED_DOCUMENTS : nomor
```

**Aturan utama:** satu slot lampiran per jenis surat menampung satu file untuk satu revisi. File lama tidak ditimpa; revisi baru dapat merujuk file yang dipertahankan. Nomor surat resmi baru dialokasikan setelah persetujuan akhir yang diwajibkan.

### 5.4 Artikel, kegiatan, ronda, aduan dan SOS

```mermaid
erDiagram
    USERS ||--o{ ARTICLES : menulis
    RWS ||--o{ ARTICLES : memiliki
    ACTIVITIES ||--o{ ACTIVITY_ZONES : membagi
    ACTIVITIES ||--o{ ACTIVITY_REGISTRATIONS : menerima
    ACTIVITIES ||--o{ ACTIVITY_ATTENDANCES : mencatat
    ACTIVITIES ||--o{ ACTIVITY_PHOTOS : dokumentasi
    ACTIVITIES ||--o{ ACTIVITY_FOLLOWUPS : tindak_lanjut
    ACTIVITIES ||--o{ MINUTES : notulensi
    ACTIVITY_SERIES ||--o{ ACTIVITIES : menghasilkan
    TASK_TYPES ||--o{ TASKS : mengelompokkan
    TASKS ||--o{ TASK_ASSIGNMENTS : menugaskan
    TASK_ASSIGNMENTS ||--o{ TASK_SWAPS : dapat_diganti
    TASKS ||--o{ TASK_LOGS : kejadian
    HOUSEHOLDS ||--o{ COMPLAINTS : melaporkan
    COMPLAINTS ||--o{ COMPLAINT_LOGS : histori
    COMPLAINTS ||--o{ COMPLAINT_ATTACHMENTS : lampiran
    HOUSEHOLDS ||--o{ SOS_REQUESTS : mengirim
    SOS_REQUESTS ||--o{ SOS_LOGS : histori
```

### 5.5 DCC, bansos, file, audit dan sistem

```mermaid
erDiagram
    DATA_CONSISTENCY_RULES ||--o{ DATA_CONSISTENCY_FINDINGS : menghasilkan
    SOCIAL_AID_TYPES ||--o{ SOCIAL_AID_ELIGIBILITY : kriteria
    HOUSEHOLDS ||--o{ SOCIAL_AID_ELIGIBILITY : dinilai
    SOCIAL_AID_TYPES ||--o{ SOCIAL_AID_MARKS : program
    HOUSEHOLDS ||--o{ SOCIAL_AID_MARKS : ditandai
    SOCIAL_AID_TYPES ||--o{ SOCIAL_AID_APPLICATIONS : jenis
    HOUSEHOLDS ||--o{ SOCIAL_AID_APPLICATIONS : diusulkan
    SOCIAL_AID_APPLICATIONS ||--o{ SOCIAL_AID_LOGS : histori
    SOCIAL_AID_DECISIONS ||--o{ SOCIAL_AID_DECISION_ITEMS : memuat
    SOCIAL_AID_APPLICATIONS ||--o| SOCIAL_AID_DECISION_ITEMS : diputuskan
    SOCIAL_AID_APPLICATIONS ||--o{ SOCIAL_AID_DISTRIBUTIONS : direalisasikan
    USERS ||--o{ AUDIT_LOGS : melakukan
    USERS ||--o{ NOTIFICATIONS : menerima
    USERS ||--o{ STORED_FILES : mengunggah
```

## 6. Kamus data ringkas

Kamus ini menyoroti kolom penting. Daftar lengkap kolom, tipe, indeks, dan FK ada di `schema_mysql_v1.5.sql`.

### 6.1 Wilayah dan kependudukan

| Tabel | Kolom utama | Keterangan |
|---|---|---|
| `rws` | `code`, `name`, `village_name`, `address`, `logo_file_id` | Profil RW dan informasi publik |
| `rts` | `rw_id`, `rt_number`, `name`, `is_active` | RT berada di bawah satu RW |
| `houses` | `rt_id`, `house_code`, `street_name`, `house_number`, `occupancy_status` | Unit/alamat rumah |
| `households` | `rw_id`, `rt_id`, `house_id`, `kk_number_ciphertext`, `kk_number_hmac`, `head_resident_id`, `household_status` | Unit KK dan status aktifnya |
| `residents` | `household_id` (nullable selama impor/pembersihan), `nik_ciphertext`, `nik_hmac`, `full_name`, `birth_date`, `relationship_to_head`, `resident_status` | Individu; dapat sementara belum tertaut agar DCC dapat menemukan warga tanpa KK |
| `resident_events` | `resident_id`, `event_type`, `event_date`, `origin_address`, `destination_address`, `recorded_by` | Kelahiran, kematian, pindah masuk/keluar |
| `resident_documents` | `resident_id`, `resident_event_id`, `document_type`, `file_id` | Dokumen penduduk/peristiwa |
| `stored_files` | `disk`, `storage_path`, `mime_type`, `size_bytes`, `sha256_hash`, `classification` | Metadata file privat |

**Catatan integritas:** `residents.household_id` dibuat nullable agar data impor yang belum lengkap dapat masuk karantina/pemeriksaan DCC (WRG: warga tanpa KK); data aktif yang telah diverifikasi wajib ditautkan ke KK melalui service. `households.rt_id` adalah RT operasional saat ini. `houses.rt_id` juga menunjukkan RT lokasi rumah. Bila KK menempati rumah yang berpindah cakupan, pembaruan keduanya harus dilakukan melalui service transaction dan ketidakcocokan dapat ditemukan DCC.

### 6.2 Akun dan organisasi

| Tabel | Kolom utama | Keterangan |
|---|---|---|
| `users` | `household_id`, `username`, `phone_ciphertext`, `phone_hmac`, `password`, `account_status`, `must_change_password` | Akun login; satu akun utama per KK |
| `roles` | `code`, `name` | Master role aplikasi |
| `user_roles` | `user_id`, `role_id`, `rw_id`, `rt_id`, `valid_from`, `valid_until`, `assignment_status` | Penugasan role dan scope wilayah |
| `kk_claims` | `user_id`, `claim_type`, `requested_household_id`, `requested_house_id`, `active_household_id`, `active_claim_hmac`, `requested_rt_id`, `status`, `reviewed_by` | Registrasi/klaim mandiri dan verifikasi; dua unique lock mencegah klaim KK aktif ganda |
| `organization_positions` | `rw_id`, `rt_id`, `position_name`, `scope_type` | Jabatan organisasi yang tampil publik/internal |
| `officer_terms` | `position_id`, `user_id`, `term_start`, `term_end`, `display_name` | Histori masa jabatan |

`users.household_id` unik. Pengurus yang juga warga menggunakan satu akun yang sama dan mendapat beberapa assignment pada `user_roles`.

### 6.3 Iuran dan pembayaran

| Tabel | Kolom utama | Keterangan |
|---|---|---|
| `due_types` | `code`, `billing_type`, `frequency`, `amount`, `target_mode`, `max_advance_months` | Definisi iuran rutin/insidental |
| `due_type_rt_targets` | `due_type_id`, `rt_id` | Target iuran berdasarkan RT |
| `due_type_household_targets` | `due_type_id`, `household_id` | Target iuran KK tertentu |
| `due_type_cash_accounts` | `due_type_id`, `cash_account_id`, `is_default` | Kas penerimaan yang diizinkan |
| `dues` | `due_type_id`, `household_id`, `period_key`, `amount`, `status` | Tagihan per KK dan periode |
| `payments` | `household_id`, `cash_account_id`, `payment_method`, `amount`, `status`, `proof_file_id`, `cash_entry_id` | Pembayaran aktual |
| `payment_allocations` | `payment_id`, `due_id`, `amount`, `reversed_at` | Pembagian pembayaran ke tagihan |
| `household_credit_ledger` | `household_id`, `payment_id`, `entry_type`, `amount`, `cash_entry_id` | Saldo kredit/kelebihan pembayaran |
| `credit_allocations` | `credit_ledger_id`, `due_id`, `amount` | Penggunaan saldo kredit untuk tagihan |
| `payment_logs` | `payment_id`, `from_status`, `to_status`, `action_note` | Histori verifikasi/koreksi pembayaran |

### 6.4 Kas

| Tabel | Kolom utama | Keterangan |
|---|---|---|
| `cash_accounts` | `rw_id`, `scope_type`, `rt_id`, `account_code`, `account_name` | Satu akun Kas RW dan akun Kas RT sesuai konfigurasi |
| `cash_categories` | `cash_account_id`, `category_type`, `category_code`, `name` | Kategori per akun kas atau kategori RW |
| `cash_entries` | `cash_account_id`, `category_id`, `transfer_id`, `entry_type`, `amount`, `status`, `source_type`, `source_id` | Baris buku kas yang menjadi sumber saldo |
| `cash_transfers` | `source_cash_account_id`, `destination_cash_account_id`, `amount`, `status`, `source_entry_id`, `destination_entry_id` | Transfer RT↔RW atau antar-akun yang diizinkan |
| `cash_transfer_logs` | `cash_transfer_id`, `from_status`, `to_status`, `note` | Histori transfer |
| `cash_period_closings` | `cash_account_id`, `period_year`, `period_month`, `closing_balance`, `status` | Tutup buku bulanan per akun |
| `cash_reports` | `cash_account_id`, `period_start`, `period_end`, `report_status`, totals, `published_at` | Snapshot rekap per akun/periode |
| `cash_report_lines` | `cash_report_id`, `category_id`, `entry_type`, `line_label`, `amount` | Baris agregat laporan |

### 6.5 Surat

| Tabel | Kolom utama | Keterangan |
|---|---|---|
| `letter_types` | `code`, `name`, `number_format`, approval flags | Jenis surat dan aturan alur |
| `letter_type_attachments` | `slot_key`, `label`, `is_required`, `allowed_extensions`, `max_size_bytes`, `sort_order` | Definisi slot wajib/opsional |
| `letter_templates` | `letter_type_id`, `version_no`, `template_content` | Versi template surat |
| `letter_number_sequences` | `rw_id`, `letter_type_id`, `sequence_year`, `last_number` | Counter penomoran terkunci per transaksi |
| `letter_requests` | `household_id`, `letter_type_id`, `submission_mode`, `current_status`, `current_revision_no` | Identitas permohonan permanen |
| `letter_revisions` | `letter_request_id`, `revision_no`, `revision_status`, `submitted_at` | Versi pengajuan |
| `letter_attachments` | `letter_revision_id`, `letter_type_attachment_id`, `stored_file_id`, `source_attachment_id` | File per slot/per revisi |
| `letter_approvals` | `letter_revision_id`, `approval_level`, `decision`, `slot_id`, `decided_by` | Persetujuan RT/RW dan alasan per slot |
| `letter_issued_documents` | `letter_request_id`, `letter_number`, `sequence_year`, `sequence_number`, `pdf_file_id` | Nomor surat final dan file terbit |
| `letter_logs` | `letter_request_id`, `from_status`, `to_status`, `note` | Histori perubahan status |

### 6.6 Konten, kegiatan, ronda, aduan, SOS

| Tabel | Kolom utama | Keterangan |
|---|---|---|
| `articles` | `article_type`, `title`, `slug`, `body_markdown`, `visibility`, `status`, `rt_id` | Pengumuman, berita, UMKM; satu mesin artikel |
| `activity_series` | `recurrence_rule`, `starts_on`, `ends_on` | Aturan kegiatan berulang |
| `activities` | `activity_type`, `starts_at`, `location`, `visibility`, `rsvp_enabled` | Satu kejadian kegiatan |
| `activity_zones` | `activity_id`, `zone_name`, `responsible_user_id` | Pembagian zona kerja bakti |
| `activity_registrations` | `activity_id`, `household_id` atau `resident_id`, `registration_status` | RSVP per KK atau individu |
| `activity_attendances` | `activity_id`, `household_id` atau `resident_id`, `attendance_status` | Kehadiran |
| `activity_photos` | `activity_id`, `file_id` | Dokumentasi |
| `activity_followups` | `activity_id`, `decision_text`, `responsible_user_id`, `status` | Tindak lanjut rapat |
| `minutes` | `activity_id`, `minutes_content`, `visibility` | Notulensi rapat |
| `task_types` | `name`, `code` | Jenis penugasan |
| `tasks` | `rt_id`, `task_type_id`, `period_start`, `period_end`, `assignment_mode` | Periode ronda/tugas |
| `task_assignments` | `task_id`, `household_id` atau `resident_id`, `scheduled_date` | Penugasan aktual |
| `task_swaps` | `task_assignment_id`, replacement target, `status` | Permohonan tukar jadwal |
| `task_logs` | `task_id`, `event_at`, `event_description` | Log kejadian ronda |
| `complaints` | `household_id`, `rt_id`, `category`, `status`, `priority` | Aduan privat |
| `complaint_attachments` | `complaint_id`, `file_id` | Lampiran aduan |
| `complaint_logs` | `complaint_id`, `from_status`, `to_status`, `is_visible_to_reporter` | Histori tanggapan |
| `sos_requests` | `household_id`, `rt_id`, `incident_type`, `status`, `address_snapshot` | SOS warga |
| `sos_logs` | `sos_request_id`, `from_status`, `to_status`, `note` | Histori SOS |

### 6.7 DCC, bansos, dan P2

| Tabel | Kolom utama | Keterangan |
|---|---|---|
| `data_consistency_rules` | `rule_code`, `severity`, `rule_config` | Definisi rule DCC |
| `data_consistency_findings` | `rule_id`, `entity_type`, `entity_id`, `finding_key`, `finding_status` | Hasil scan DCC |
| `social_aid_types` | `code`, `name`, `aid_form`, `period_label` | Jenis program bantuan |
| `social_aid_eligibility` | `household_id`, kriteria terpisah | Data kelayakan terbatas |
| `social_aid_marks` | `social_aid_type_id`, `household_id`, `marked_by` | Penandaan calon oleh RT |
| `social_aid_applications` | `household_id`, `originating_rt_id`, `application_status` | Usulan RT→RW→kelurahan |
| `social_aid_decisions` | `decision_number`, `decision_date`, `decision_file_id` | Dokumen keputusan eksternal |
| `social_aid_decision_items` | `decision_id`, `application_id`, `result_status` | Hasil terpilih/tidak dipilih per KK |
| `social_aid_distributions` | `application_id`, `distribution_date`, `distribution_form` | Realisasi penyaluran |
| `social_aid_logs` | `application_id`, `from_status`, `to_status`, `reason` | Histori status |
| `newcomers`, `visitors` | Identitas minimum dan catatan masa tinggal/kunjungan | P2; akses terbatas |
| `assets`, `asset_loans` | Aset, jumlah, peminjam, persetujuan, tanggal kembali | P2 |
| `data_import_batches`, `data_import_rows` | Sumber file, hasil validasi per baris | Impor CSV/Excel yang dapat diaudit |

## 7. Aturan integritas dan transaksi bisnis

### 7.1 Registrasi mandiri dan satu akun utama per KK

**Alur existing KK:**
1. Pengguna membuat akun dengan status `pending` dan mengirim `kk_claims`.
2. Klaim existing KK menyimpan `active_household_id`; klaim KK baru menggunakan `active_claim_hmac`. Keduanya menjadi lock unik selama klaim aktif.
3. Sebelum verifikasi, pengguna tidak memperoleh `users.household_id` dan tidak dapat mengakses data privat KK.
4. Ketua/Sekretaris RT memeriksa kecocokan identitas di luar akses publik.
5. Ketika disetujui, satu transaksi database mengisi `users.household_id`, mengaktifkan akun, dan mengubah klaim menjadi `approved`.
6. Unique key pada `users.household_id` mencegah akun utama kedua untuk KK yang sama.
7. Klaim yang ditolak/ditarik harus membersihkan `active_household_id`, sehingga dapat diajukan ulang dengan histori lama tetap tersimpan.

**Alur KK belum ada:** klaim disimpan sebagai `new_household`; pengurus meninjau, membuat rumah/KK/warga dari data tervalidasi, kemudian menghubungkan akun. Jangan mengizinkan pembuatan KK duplikat hanya karena pengguna mengirim formulir baru.

**Mode dibantu pengurus:** pengurus membuat akun dengan password awal acak, password ditampilkan sekali, disimpan hanya dalam bentuk hash oleh Laravel, dan `must_change_password = 1`.

### 7.2 Iuran, pembayaran, alokasi, dan kredit

1. `due_types` mendefinisikan iuran, target, nominal, periode, dan kas penerimaan yang diizinkan.
2. Job pembuat tagihan menghasilkan satu `dues` per KK/jenis/periode. Unique key `(due_type_id, household_id, period_key)` membuat job idempotent.
3. Pembayaran transfer yang belum diverifikasi berstatus `pending_verification` dan belum membuat `cash_entries`.
4. Setelah pembayaran diverifikasi, proses dalam satu DB transaction:
   - kunci baris tagihan terkait memakai `SELECT ... FOR UPDATE`;
   - validasi nilai pembayaran, kas penerima, serta akun KK;
   - buat satu `cash_entries` yang terkait dengan pembayaran;
   - buat `payment_allocations` ke tunggakan tertua lebih dahulu;
   - bila pembayaran di muka diizinkan, buat tagihan mendatang maksimal tiga bulan;
   - kelebihan setelah alokasi masuk `household_credit_ledger` sebagai `credit`;
   - perbarui status tagihan berdasarkan total alokasi pembayaran terverifikasi dan alokasi kredit.
5. Kredit digunakan melalui `household_credit_ledger` bertipe `use` dan `credit_allocations` yang menunjuk tagihan tujuan.
6. Refund kredit harus menghasilkan pengeluaran nyata dari kas yang berwenang dan baris kredit `refund` yang menunjuk `cash_entry_id`.
7. Pembalikan pembayaran harus membalik alokasi dan entri kas terkait; jangan menghapus pembayaran/entri asal.
8. `payments.cash_entry_id` unik; `cash_entries(source_type, source_id)` membantu mencegah pencatatan kas dua kali. Service tetap harus memeriksa idempotensi.

**Rumus status tagihan:** status `unpaid`, `partial`, atau `paid` dihitung dari jumlah alokasi pembayaran terverifikasi yang belum dibalik ditambah alokasi kredit yang sah. `cancelled` ditentukan oleh aturan tagihan/peristiwa warga; tagihan yang sudah dibayar tidak dihapus ketika warga pindah.

### 7.3 Pemisahan Kas RT dan Kas RW

- Setiap RT mempunyai `cash_accounts` dengan `scope_type='rt'` dan `rt_id` terisi.
- Kas RW memakai `scope_type='rw'` dan `rt_id IS NULL`.
- `cash_entries` merupakan buku besar per akun. Saldo dihitung dari entri `posted`, bukan angka yang diedit manual di tabel akun.
- Bendahara RT hanya mengelola kas RT yang ditugaskan.
- Bendahara RW mengelola Kas RW dan melihat Kas RT secara baca-saja untuk rekonsiliasi.
- Ketua RW dapat melihat seluruh ringkasan sesuai kewenangan, tetapi perubahan tetap mengikuti otorisasi transaksi.

**Transfer RT → RW:**
1. Pembuat memilih akun sumber dan tujuan yang berbeda, masih dalam RW yang sama.
2. Saat transfer ditandai `sent`, sistem membuat entri `transfer_out` yang diposting pada akun sumber dan menandai transfer `sent`.
3. Dana yang belum diterima ditampilkan sebagai dana dalam perjalanan, bukan sebagai saldo kas tujuan.
4. Ketika penerima mengonfirmasi, sistem membuat satu entri `transfer_in` pada akun tujuan dan menandai transfer `received`.
5. Kedua entri menyimpan `transfer_id` yang sama.
6. Laporan arus kas eksternal tidak menjumlahkan `transfer_out`/`transfer_in` sebagai pendapatan/beban. Laporan saldo aset konsolidasi perlu menampilkan dana dalam perjalanan secara terpisah agar total tidak tampak hilang.
7. Transfer yang ditolak/dibatalkan setelah dikirim memerlukan pembalikan yang dapat ditelusuri; tidak boleh menghapus entri sumber.
8. Semua perubahan status tersimpan di `cash_transfer_logs` dan `audit_logs`.

### 7.4 Pembayaran ke kas yang menerima dana

- Pembayaran tunai yang diterima Bendahara RT masuk ke akun Kas RT terkait.
- Transfer langsung ke rekening RW masuk ke Kas RW setelah diverifikasi oleh pejabat yang berwenang.
- Bukti transfer yang belum diverifikasi tidak menambah saldo akun mana pun.
- Iuran dan kas adalah dua laporan berbeda: laporan iuran merekap kewajiban dan pembayaran KK; laporan kas menunjukkan uang yang benar-benar diterima/dikeluarkan setiap akun.
- Transfer internal antar-kas tidak boleh menggandakan pendapatan iuran.

### 7.5 Penutupan kas dan laporan publik

- Penutupan periode bersifat per akun kas dan per bulan.
- Setelah tutup buku, transaksi mundur ditolak kecuali periode dibuka kembali oleh pejabat berwenang dengan alasan tercatat.
- `cash_reports` adalah snapshot laporan pada periode saat diterbitkan; bila laporan diterbitkan ulang, simpan histori/revisi publikasi melalui pengembangan lanjutan atau arsip report lama.
- Landing page hanya menerima laporan dari akun `scope_type='rw'` yang dipublikasikan.
- Publik hanya melihat agregat kategori, jumlah pemasukan, jumlah pengeluaran, dan saldo; tidak melihat nama pembayar, KK, RT tertentu, bukti, atau detail privat.

### 7.6 Administrasi surat dan nomor resmi

- `letter_requests.id` adalah identitas permanen permohonan; tidak berubah selama revisi.
- `letter_revisions` menyimpan urutan revisi.
- `letter_attachments` menghubungkan satu slot ke satu file pada satu revisi.
- Untuk lampiran yang dipertahankan pada pengajuan ulang, buat hubungan lampiran revisi baru yang dapat menunjuk `source_attachment_id`; jangan menimpa atau menghapus file lama.
- Pemeriksa dapat menolak dengan `slot_id` sehingga warga tahu slot mana yang harus diperbaiki.
- Semua surat diperiksa RT lalu RW sesuai PRD.
- Nomor surat resmi dialokasikan setelah persetujuan yang diperlukan, saat masuk status siap tanda tangan.
- Alokasi nomor harus dilakukan di dalam transaksi dan mengunci baris `letter_number_sequences` (`SELECT ... FOR UPDATE`) agar dua permohonan tidak memperoleh nomor sama.
- Nomor urut terpisah per RW, jenis surat, dan tahun sesuai pola konfigurasi.
- `letter_issued_documents` memisahkan nomor surat resmi dari request ID dan revision number.
- PDF final hanya dapat diakses pemohon dan pengurus berwenang.

### 7.7 Artikel dan landing page

- `articles.article_type`: `announcement`, `news`, `umkm`.
- `visibility`: `public`, `residents`, `rt_specific`.
- Jika `rt_specific`, `rt_id` wajib.
- Body disimpan sebagai Markdown yang disanitasi di backend; jangan mengeksekusi MDX/JSX tidak tepercaya.
- Artikel UMKM tetap artikel biasa dan tidak memiliki direktori/kontak/kategori/galeri terpisah.
- Landing page hanya mengambil artikel `published` dengan `visibility='public'`.

### 7.8 Kegiatan dan ronda

- Kegiatan (KGT) dan ronda/penugasan (TGS) adalah entitas terpisah, meskipun UI disatukan dalam halaman Agenda & Ronda.
- `activity_series` menyimpan aturan berulang; `activities` menyimpan kejadian aktual.
- `activity_attendances` harus terkait tepat ke satu subjek: satu KK atau satu warga (XOR).
- `tasks.assignment_mode` menentukan penugasan per KK atau per individu.
- Penggantian jadwal harus disetujui pengurus RT dan dicatat pada `task_swaps` serta audit log.

### 7.9 Aduan dan SOS

- Aduan hanya terlihat oleh pelapor, pengurus RT asal, serta pengurus RW yang berwenang.
- SOS hanya terlihat oleh pelapor, pengurus RT terkait, dan pengurus RW.
- SOS tidak muncul di landing page dan tidak dianggap sebagai panggilan ke layanan gawat darurat resmi.
- Semua perubahan status wajib menghasilkan log.
- Untuk target notifikasi ≤30 detik, Laravel scheduler/queue/polling harus diuji; keberhasilan insert database saja tidak memenuhi acceptance criteria notifikasi.

### 7.10 Bansos

- `social_aid_eligibility` terpisah dari data penduduk umum.
- RT menandai dan mengusulkan; RW memverifikasi/meneruskan; kelurahan/desa menetapkan di luar aplikasi.
- `social_aid_decision_items` hanya boleh dibuat berdasarkan `social_aid_decisions` yang memiliki nomor, tanggal, dan otoritas penerbit.
- Tidak ada aksi sistem untuk menetapkan calon penerima oleh RT/RW.
- Warga hanya dapat melihat status KK sendiri.
- Ekspor daftar bansos dibatasi dan selalu diaudit.

### 7.11 DCC

- Rule DCC menggunakan kode unik dan dapat diaktif/nonaktifkan.
- `finding_key` harus deterministik, misalnya hash dari rule + entitas + nilai penyebab, agar scan berulang tidak membuat temuan duplikat tanpa batas.
- Temuan bersifat peringatan; pengurus memperbaiki sumber data, lalu job scan berikutnya menyelesaikan temuan.
- Penandaan `reviewed` harus menyimpan aktor, waktu, dan alasan.
- Perbaikan dari temuan tetap melalui service yang sama dengan edit warga normal dan wajib membuat audit log.

## 8. Indeks dan constraint penting

| Area | Constraint/indeks | Tujuan |
|---|---|---|
| Nomor KK | Unique `(rw_id, kk_number_hmac)` | Mencegah KK ganda tanpa plaintext index |
| NIK | Unique `(rw_id, nik_hmac)` | Mendeteksi NIK ganda |
| Akun KK | Unique `users.household_id` | Maksimal satu akun utama per KK |
| Klaim KK | Unique `kk_claims.active_household_id` | Mengunci klaim aktif untuk KK yang sama |
| Role | Index user + status dan RT + status | Query otorisasi per penugasan |
| Tagihan | Unique `(due_type_id, household_id, period_key)` | Job tagihan idempotent |
| Pembayaran | Unique nomor pembayaran dan cash entry | Mencegah duplikasi penerimaan |
| Alokasi | Unique `(payment_id, allocation_order)` dan `(payment_id, due_id)` | Mencegah baris alokasi ganda dalam satu pembayaran |
| Kas | Unique `(cash_account_id, entry_number)` | Nomor buku kas unik per akun |
| Transfer | Unique nomor transfer dan referensi entri sumber/tujuan | Transfer dapat ditelusuri |
| Surat | Unique slot per revisi | Satu file aktif per slot/revisi |
| Nomor surat | Unique nomor resmi per RW; unique urut per RW/jenis/tahun | Mencegah nomor surat bentrok |
| Artikel | Unique slug per RW | URL artikel unik dalam RW |
| Aduan/SOS | Unique nomor per RW | Referensi layanan stabil |
| Bansos | Unique aplikasi per jenis bantuan/KK dan hasil keputusan per aplikasi | Mencegah aplikasi/keputusan ganda |

## 9. Aturan yang harus ditegakkan di Laravel Service Layer

Constraint SQL tidak cukup untuk semua aturan lintas tabel. Implementasikan melalui service dan database transaction:

1. Validasi bahwa `rt_id` berada di bawah `rw_id` yang sama.
2. Validasi bahwa rumah, KK, dan RT konsisten.
3. Validasi bahwa `head_resident_id` merupakan anggota household yang sama.
4. Validasi satu akun utama aktif per KK dan satu klaim aktif per KK.
5. Validasi role dan scope pengguna pada setiap request.
6. Validasi bahwa akun kas tujuan dan sumber berada dalam RW yang sama serta memiliki scope yang diizinkan.
7. Validasi bahwa kategori kas milik akun/scope yang benar.
8. Validasi jumlah pembayaran tidak melebihi jumlah yang belum dibayar ditambah kebijakan kredit yang diizinkan.
9. Lock tagihan dan ledger kredit saat mengalokasikan pembayaran/kredit.
10. Validasi maksimal pembayaran di muka tiga bulan.
11. Validasi kas penerima sesuai rekening/akun yang ditentukan jenis iuran.
12. Pastikan satu pembayaran terverifikasi hanya menghasilkan satu entri kas.
13. Pastikan transfer internal membuat entri pasangan tepat satu kali.
14. Pastikan transfer internal tidak dihitung sebagai pemasukan/pengeluaran eksternal.
15. Pastikan request surat hanya dapat diproses oleh RT asal lalu RW.
16. Pastikan file lampiran cocok dengan slot, tipe, ukuran, dan revisi yang sedang aktif.
17. Pastikan penomoran surat dialokasikan atomik.
18. Pastikan hasil keputusan bansos mempunyai dokumen eksternal.
19. Pastikan artikel `rt_specific` mempunyai `rt_id` dan hanya terlihat untuk audiens yang tepat.
20. Pastikan SOS dan aduan tidak dapat dibaca publik.
21. Pastikan file sensitif selalu diunduh melalui authorization check.
22. Pastikan perubahan penting membuat audit log tanpa merekam password, token, ciphertext rahasia, atau isi berkas.

## 10. Keamanan identitas dan dokumen

### 10.1 Enkripsi NIK/KK

- `nik_ciphertext` dan `kk_number_ciphertext` menyimpan ciphertext hasil enkripsi aplikasi.
- `nik_hmac` dan `kk_number_hmac` menyimpan HMAC/blind index deterministik untuk deteksi duplikasi.
- Kunci enkripsi dan HMAC harus berbeda, berasal dari secret configuration, tidak ditulis di source code dan tidak disimpan pada tabel `settings`.
- Rotasi kunci harus direncanakan; simpan `key_version` di pengembangan berikutnya jika mendukung rotasi multi-versi.
- Jangan menulis nilai asli NIK/KK ke log, URL, exception, atau export yang tidak diizinkan.
- Masking tampilan menjadi default; dekripsi hanya untuk role yang berwenang dan tercatat bila aksesnya sensitif.

### 10.2 File privat

- `stored_files.storage_path` tidak boleh berada di folder publik yang dapat diakses langsung.
- File diunduh melalui controller yang memeriksa pemilik, role, scope RT/RW, status dokumen, dan klasifikasi.
- Gunakan nama file acak; simpan nama asli hanya sebagai metadata.
- Validasi MIME dari isi file, bukan hanya ekstensi.
- Batas ukuran global dan per-slot tetap mengikuti PRD.
- Lakukan pemindaian file jika infrastruktur memungkinkan.

### 10.3 Audit

`audit_logs` menyimpan aktor, aksi, entitas, ID entitas, scope, waktu, request ID, dan before/after JSON yang telah disanitasi. Hindari mencatat password, token, data NIK/KK plaintext, atau isi sensitif lengkap.

## 11. Pemetaan ke Laravel

### 11.1 Model Eloquent yang disarankan

Buat model sesuai tabel/domain, misalnya:

- `Rw`, `Rt`, `House`, `Household`, `Resident`, `ResidentEvent`.
- `User`, `Role`, `UserRole`, `KkClaim`, `OrganizationPosition`, `OfficerTerm`.
- `DueType`, `Due`, `Payment`, `PaymentAllocation`, `HouseholdCreditLedger`, `CreditAllocation`.
- `CashAccount`, `CashCategory`, `CashEntry`, `CashTransfer`, `CashReport`.
- `LetterType`, `LetterRequest`, `LetterRevision`, `LetterAttachment`, `LetterApproval`, `LetterIssuedDocument`.
- `Article`, `Activity`, `Task`, `Complaint`, `SosRequest`, `SocialAidApplication` dan lainnya.

### 11.2 Struktur migration

Urutan migration harus mengikuti dependensi foreign key. Contoh pemisahan berkas:

1. `0001_create_region_and_population_tables`
2. `0002_create_auth_and_organization_tables`
3. `0003_create_files_audit_notification_tables`
4. `0004_create_cash_account_and_due_type_tables`
5. `0005_create_cash_transfer_and_entry_tables`
6. `0006_create_dues_payments_and_credit_tables`
7. `0007_create_letter_tables`
8. `0008_create_article_and_activity_tables`
9. `0009_create_task_complaint_sos_tables`
10. `0010_create_dcc_and_social_aid_tables`
11. `0011_create_p2_and_import_tables`
12. `0012_add_circular_foreign_keys_and_constraints`
13. `0013_seed_roles_dcc_rules_and_default_settings`

Nama final migration mengikuti konvensi timestamp Laravel. Jangan menjalankan SQL DDL ini langsung di produksi sebelum dikonversi/ditinjau sebagai migration yang dapat di-rollback dan diuji.

### 11.3 Service yang wajib dipisahkan

- `KkRegistrationService`
- `ResidentEventService`
- `DueGenerationService`
- `PaymentVerificationService`
- `PaymentAllocationService`
- `HouseholdCreditService`
- `CashPostingService`
- `CashTransferService`
- `CashClosingService`
- `CashReportService`
- `LetterWorkflowService`
- `LetterNumberingService`
- `PrivateFileService`
- `DataConsistencyCheckService`
- `SocialAidWorkflowService`
- `SosNotificationService`

Service keuangan dan penomoran surat wajib memakai database transaction serta row locking untuk mencegah race condition.

## 12. Peta endpoint API terhadap domain

| Domain | Endpoint versi produksi yang disarankan |
|---|---|
| Auth/akun | `/api/v1/auth/*`, `/api/v1/kk-claims/*`, `/api/v1/users/*`, `/api/v1/roles/*` |
| Wilayah/warga | `/api/v1/rws`, `/api/v1/rts`, `/api/v1/houses`, `/api/v1/households`, `/api/v1/residents`, `/api/v1/resident-events` |
| Iuran | `/api/v1/due-types`, `/api/v1/dues`, `/api/v1/payments`, `/api/v1/payment-allocations`, `/api/v1/household-credits` |
| Kas | `/api/v1/cash-accounts`, `/api/v1/cash-entries`, `/api/v1/cash-transfers`, `/api/v1/cash-reports`, `/api/v1/cash-period-closings` |
| Surat | `/api/v1/letter-types`, `/api/v1/letters`, `/api/v1/letters/{id}/revisions`, `/api/v1/letters/{id}/approvals`, `/api/v1/letters/{id}/document` |
| Artikel | `/api/v1/articles` |
| Kegiatan | `/api/v1/activities`, `/api/v1/activity-registrations`, `/api/v1/activity-attendances`, `/api/v1/minutes` |
| Ronda | `/api/v1/tasks`, `/api/v1/task-assignments`, `/api/v1/task-swaps`, `/api/v1/task-logs` |
| Aduan/SOS | `/api/v1/complaints`, `/api/v1/sos-requests` |
| DCC | `/api/v1/data-consistency/rules`, `/findings`, `/run` |
| Bansos | `/api/v1/social-aid/types`, `/applications`, `/decisions`, `/distributions` |
| Sistem | `/api/health`, endpoint installer hanya sebelum lock |

Semua endpoint yang melakukan perubahan state harus memakai Form Request validation, Policy authorization, dan service domain.

## 13. Seed data minimum

Seeder awal minimal harus membuat:

1. Role: `ketua_rw`, `sekretaris_rw`, `bendahara_rw`, `ketua_rt`, `sekretaris_rt`, `bendahara_rt`, `petugas_keamanan`, `warga`.
2. Rule DCC awal sesuai PRD.
3. Tabel dukungan Laravel (`sessions`, `cache`, `jobs`, `failed_jobs`, `password_reset_tokens`) sesuai driver yang dipilih pada `.env`.
4. Setting default nonrahasia: timezone `Asia/Jakarta`, locale `id`, format tanggal `d-m-Y`, mata uang `IDR`.
5. Konfigurasi upload default sesuai PRD.
6. Status instalasi awal belum selesai; installer lock tidak boleh dibuat sebelum proses instalasi berhasil.

Akun Ketua RW pertama dibuat installer satu kali; jangan menaruh akun/password default pada seeder.

## 14. Skenario pengujian database wajib

### Kependudukan dan akun
- NIK sama pada dua warga di satu RW ditolak atau ditandai sesuai kebijakan import.
- Nomor KK duplikat ditolak.
- Satu KK tidak dapat memiliki dua akun utama aktif.
- Dua klaim aktif terhadap KK yang sama tidak dapat berjalan bersamaan.
- Akun yang belum diverifikasi tidak dapat membaca detail KK.
- Pengurus RT A tidak dapat query warga RT B melalui API.

### Iuran dan kas
- Job tagihan yang dijalankan dua kali tidak menghasilkan tagihan ganda.
- Pembayaran belum diverifikasi tidak mengubah saldo kas dan status lunas.
- Pembayaran tunai ke RT menambah kas RT, bukan kas RW.
- Transfer langsung ke rekening RW menambah kas RW setelah verifikasi.
- Pembayaran parsial menghasilkan sisa yang benar.
- Pembayaran multi-bulan mengalokasikan tunggakan terlama lebih dahulu.
- Kelebihan bayar masuk kredit dan dapat ditelusuri ke pembayaran asal.
- Pembayaran yang sudah diposting tidak dapat dihapus.
- Transfer RT→RW mengurangi kas sumber saat dikirim, menambah kas tujuan saat diterima, dan tidak dihitung sebagai pemasukan eksternal.
- Bendahara RW tidak dapat mengubah entri kas RT.
- Laporan publik tidak menampilkan data pribadi atau kas RT.

### Surat
- Slot wajib yang belum diunggah mencegah pengajuan.
- Satu slot tidak menerima lebih dari satu file aktif per revisi.
- Pengajuan ulang mempertahankan file lama dan menyimpan histori revisi.
- Penolakan RT tidak masuk antrean RW.
- Nomor surat tidak duplikat pada request bersamaan.
- Dokumen hanya bisa diakses pemohon/pengurus yang berwenang.

### Layanan lain
- Artikel RT hanya terlihat oleh RT sasaran.
- Aduan dan SOS tidak muncul pada landing page publik.
- Bansos tidak memiliki aksi penetapan oleh RT/RW tanpa dokumen keputusan eksternal.
- DCC tidak membuat duplikasi temuan pada scan berulang.
- Soft delete/nonaktif tidak menghilangkan histori keuangan dan surat.

## 15. Risiko desain dan keputusan yang tetap perlu dikonfigurasi

| Topik | Penanganan |
|---|---|
| Target MySQL 8.0+ vs CHECK constraints | Tetapkan minimum MySQL 8.0.16+ atau ganti seluruh CHECK dengan validasi/test alternatif sebelum mendukung versi lebih lama |
| MariaDB | Uji seluruh migration, generated/index, JSON, dan constraint di versi minimum yang dipilih; jangan mengklaim kompatibel sebelum test |
| Satu akun per KK | Model utama sudah ditetapkan; akses akun tambahan individu dapat menjadi fase lanjutan |
| Satu KK pindah RT | Perbarui household/house secara transaksional dan simpan event historis |
| Setoran RT ke RW | Gunakan `cash_transfers` dan dua cash entries tertaut; jangan input dua transaksi eksternal manual |
| Kredit KK | Saldo merupakan ledger, bukan kolom angka yang diedit; setiap pemakaian/refund memiliki baris riwayat |
| Nomor surat | Tentukan pola final per jenis surat sebelum rilis modul surat |
| Data bansos | Tentukan atribut minimal; hindari mengumpulkan data yang tidak diperlukan |
| Retensi | Tinjau legal/operasional sebelum data nyata dimasukkan; jangan jadikan angka retensi sebagai pengganti dasar pemrosesan |
| Installer | Hanya Laravel yang memutuskan akses `/install`; file `.env` tidak boleh dapat diunduh/dibaca publik |

## 16. File implementasi

- `schema_mysql_v1.5.sql` — DDL baseline MySQL.
- `DATABASE_DESIGN_RT_RW_Digital_v1.5.md` — dokumen desain ini.

**Langkah setelah review:** konversi DDL ke Laravel migrations, tambahkan model/relationships, policies, services dan test. Jangan langsung menghubungkan frontend sebelum kontrak API dan status workflow disepakati.
