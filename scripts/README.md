# SCRIPTS — RT/RW DIGITAL

| File | Kegunaan |
|---|---|
| `check-env.php` | Memeriksa PHP ≥ 8.3, Composer, Node ≥ 20.9, npm, Git (perintah dijalankan nyata), ekstensi & php.ini, lalu database: engine MySQL (**MariaDB ditolak**), versi ≥ 8.0.16, dan database terkonfigurasi (`DB_DATABASE`). Kredensial dibaca dari `apps/api/.env`. Jalankan: `php scripts/check-env.php` |
| `setup-local-db.ps1` | Menyiapkan database `rt_rw_digital` + `rt_rw_digital_test` dan user aplikasi di MySQL 8 lokal. Menolak MariaDB / MySQL < 8.0.16 sebelum mengubah apa pun; password root diminta tersembunyi, password user dibuat acak (tidak pernah ditampilkan), `.env` diperbarui, lalu verifikasi. Idempotent. |
| `dev-api.ps1` | Menjalankan Laravel di http://localhost:8000 |
| `dev-web.ps1` | Menjalankan Next.js dev server di http://localhost:3000 |

Tidak ada script di folder ini yang mengubah konfigurasi sistem atau menghapus data.
