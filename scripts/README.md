# SCRIPTS — RT/RW DIGITAL

| File | Kegunaan |
|---|---|
| `check-env.php` | 22 pemeriksaan: PHP ≥ 8.3, Composer, Node ≥ 20.9, npm, Git (perintah dijalankan nyata), ekstensi & php.ini, lalu database via `DatabaseServerValidator`: `DB_CONNECTION` wajib persis `mysql` (tanpa default), engine MySQL resmi via allowlist pola awalan `@@version_comment` (`MySQL Community Server - GPL` / `MySQL Enterprise Server - Commercial` / `MySQL Cluster Community Server - GPL`, prefix case-sensitive — teks "Not MySQL ..." ditolak; **MariaDB/Percona/fork ditolak**), versi ≥ 8.0.16, database target (`SELECT DATABASE()` == `DB_DATABASE`). Kredensial dibaca dari `apps/api/.env`; password tidak pernah ditampilkan. Jalankan: `php scripts/check-env.php` |
| `setup-local-db.ps1` | Menyiapkan database `rt_rw_digital` + `rt_rw_digital_test` dan user aplikasi di MySQL 8 lokal. Sebelum operasi apa pun: memvalidasi identitas server dengan allowlist pola awalan resmi yang sama dengan validator PHP (hanya MySQL resmi 8.0.16+; MariaDB/Percona/produk lain/teks non-resmi ditolak → exit 1). Password root diminta tersembunyi, password user dibuat acak (tidak pernah ditampilkan), `.env` diperbarui, lalu verifikasi. Idempotent. |
| `dev-api.ps1` | Menjalankan Laravel di http://localhost:8000 |
| `dev-web.ps1` | Menjalankan Next.js dev server di http://localhost:3000 |

Tidak ada script di folder ini yang mengubah konfigurasi sistem atau menghapus data.
