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

## Implementasi Penegakan (Phase 0.1)

| Titik penegakan | Perilaku |
|---|---|
| `scripts/check-env.php` | Menjalankan perintah nyata (Composer, Node ≥ 20.9, npm, Git), memeriksa ekstensi/php.ini, lalu 3 pemeriksaan DB: engine **MySQL (MariaDB ditolak eksplisit)**, versi **≥ 8.0.16**, dan **database terkonfigurasi** (`DB_DATABASE`) dapat diakses (koneksi menyertakan dbname + verifikasi `SELECT DATABASE()`), bukan sekadar koneksi ke server |
| `scripts/setup-local-db.ps1` | Membaca `VERSION()` + `@@version_comment`; **menghentikan proses** (exit 1) bila MariaDB atau versi < 8.0.16 — sebelum membuat/mengubah database atau user. Membuat `rt_rw_digital` + `rt_rw_digital_test`. Password tidak pernah ditampilkan |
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
