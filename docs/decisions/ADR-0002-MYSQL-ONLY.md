# ADR-0002 — MySQL-Only (Satu-satunya Database yang Didukung)

- **Status:** Accepted
- **Tanggal:** 26 Desember 2026
- **Konteks:** Phase 0.1 — Foundation Corrections
- **Pemilik keputusan:** Pemilik produk RT/RW Digital
- **Terkait:** ADR-0001, PRD v1.5 §4.1/§12.1, Database Design v1.5 §3.2, `schema_mysql_v1.5.sql`

## Konteks

Dokumen sumber v1.5 (PRD §4.1, Database Design §2) menyebut MySQL 8.0+ sebagai target utama
dan membuka opsi MariaDB 10.6+ "setelah uji kompatibilitas tersendiri". Selama Phase 0,
lingkungan pengembangan sempat hanya memiliki MariaDB 10.4.32 (bawaan XAMPP) — di bawah syarat
minimum dan tidak pernah diuji. Pemilik produk kemudian memasang **MySQL 8.4 LTS** sebagai
target pengembangan dan menetapkan keputusan: **MySQL adalah satu-satunya database proyek.**

## Keputusan

1. **Database resmi proyek: MySQL 8.0.16+** (CHECK constraint ditegakkan sejak versi ini).
2. **Target development yang digunakan: MySQL 8.4** (8.4.13 terpasang sebagai service Windows `MySQL84`, port 3306).
3. **MariaDB tidak digunakan** — tidak menjadi target pengembangan maupun deployment, dan tidak
   ada jalur dukungan resmi untuknya.
4. **Seluruh migration, testing, dan deployment wajib menggunakan MySQL**
   (database uji PHPUnit: `rt_rw_digital_test`; database pengembangan: `rt_rw_digital`).
5. **Dokumen sumber v1.5 tetap dipertahankan sebagai arsip baseline dan tidak diubah** tanpa
   revisi resmi. Referensi MariaDB di PRD/Database Design/README paket ZIP dicatat sebagai
   historis; keputusan operasional proyek mengikuti ADR ini.

## Implementasi Penegakan (Phase 0.1 & 0.1.1)

| Titik penegakan | Perilaku |
|---|---|
| `scripts/check-env.php` | Menjalankan perintah nyata (Composer, Node ≥ 20.9, npm, Git), memeriksa ekstensi/php.ini, lalu 4 pemeriksaan DB via `DatabaseServerValidator`: (1) `DB_CONNECTION` wajib ada & persis `mysql` (tanpa default — `sqlite`/`mariadb`/kosong/driver lain FAIL, validasi sebelum DB dinyatakan siap); (2) identitas MySQL resmi = **allowlist pola awalan** pada `@@version_comment` — `MySQL Community Server - GPL` / `MySQL Enterprise Server - Commercial` / `MySQL Cluster Community Server - GPL` (prefix, case-sensitive; teks yang hanya memuat kata "MySQL" seperti `Not MySQL Compatible Database Server` ditolak), MariaDB/Percona/fork/identitas tak jelas ditolak; (3) versi ≥ 8.0.16; (4) host/port/database/username dipakai koneksi PDO + `SELECT DATABASE()` harus sama dengan `DB_DATABASE`. Output tidak memuat password/secret |
| `scripts/setup-local-db.ps1` | Membaca `VERSION()` + `@@version_comment`; **menghentikan proses** (exit 1) sebelum CREATE/ALTER/GRANT bila MariaDB, Percona, produk non-MySQL (allowlist pola awalan resmi yang sama dengan validator PHP — `StartsWith` ordinal, case-sensitive), identitas kosong, atau versi < 8.0.16. Membuat `rt_rw_digital` + `rt_rw_digital_test`. Password tidak pernah ditampilkan |
| `apps/api/app/Support/Environment/DatabaseServerValidator.php` | Kelas validasi murni (tanpa framework) dipakai `check-env.php`; aturannya identik dengan `setup-local-db.ps1`. Diuji regresi: `tests/Unit/DatabaseServerValidatorTest.php` (16 skenario: MySQL 8.4/8.0.16 + 3 pola resmi lulus; 8.0.15, sqlite, mariadb, kosong, MariaDB, Percona, `Not MySQL Compatible Database Server`, `Some Product Using MySQL Protocol`, `Unknown Database Engine`, case salah, identitas kosong, mismatch DB gagal) + `tests/Feature/CheckEnvScriptTest.php` (2 test e2e) |
| `apps/api/.env.example` | `DB_CONNECTION=mysql`; komentar tegas MySQL-only |
| `apps/api/app/Http/Controllers/Api/HealthController.php` | Query versi hanya untuk driver `mysql` |
| `apps/api/phpunit.xml` | Test memakai `DB_CONNECTION=mysql` + `DB_DATABASE=rt_rw_digital_test` (bukan sqlite) |
| `apps/api/tests/Feature/DatabaseConfigurationTest.php` | Guard test: default connection `mysql`, database uji `rt_rw_digital_test` |
| Konfigurasi bawaan Laravel (`config/database.php`) | Tidak dihapus (berisi definisi koneksi bawaan framework); `DB_CONNECTION=mysql` ditegakkan lewat `.env`/`.env.example` |

## Konsekuensi

**Positif**
- Tidak ada lagi ambiguitas kompatibilitas (JSON, CHECK, kolasi, generated index) — semua
  pengujian berjalan di engine yang sama dengan produksi.
- Pemeriksaan environment dan installer tidak memberi "OK palsu" untuk server yang tidak didukung.

**Negatif / risiko**
- Tim tidak dapat memakai stack bawaan XAMPP (MariaDB) untuk database; MySQL 8 harus terpasang.
- Database uji `rt_rw_digital_test` wajib tersedia sebelum `php artisan test` dijalankan
  (dibuat oleh `scripts/setup-local-db.ps1` atau manual).
- Referensi MariaDB pada dokumen sumber v1.5 menjadi tidak berlaku secara operasional —
  dijelaskan oleh ADR ini tanpa mengubah dokumen sumber.

## Tindak Lanjut

- Update PRD/Database Design pada revisi resmi berikutnya (v1.6) agar selaras dengan ADR ini.
- Phase 1A: migration skema 87 tabel diuji hanya di MySQL 8.0.16+ (pengembangan 8.4).
