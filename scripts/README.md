# SCRIPTS — RT/RW DIGITAL

| File | Kegunaan |
|---|---|
| `check-env.php` | Memeriksa PHP, ekstensi, php.ini, Node/npm/Git/Composer, dan koneksi/versi database (kredensial dibaca dari `apps/api/.env`). Jalankan: `php scripts/check-env.php` |
| `setup-local-db.ps1` | Menyiapkan database `rt_rw_digital` + user aplikasi di MySQL 8 lokal (password root diminta tersembunyi, password user dibuat acak, `.env` diperbarui, lalu verifikasi). Idempotent. |
| `dev-api.ps1` | Menjalankan Laravel di http://localhost:8000 |
| `dev-web.ps1` | Menjalankan Next.js dev server di http://localhost:3000 |

Tidak ada script di folder ini yang mengubah konfigurasi sistem atau menghapus data.
