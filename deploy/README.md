# DEPLOY — RT/RW DIGITAL

Folder ini berisi titik awal konfigurasi deployment LAMP/LEMP (Phase 6 menguji dan menyempurnakannya):

| Path | Isi |
|---|---|
| `apache/rt-rw-digital.conf` | Contoh VirtualHost: static `out/` + Alias `/api`, `/sanctum`, `/install` ke Laravel |
| `nginx/rt-rw-digital.conf` | Contoh server block: static `out/` + PHP-FPM untuk `/api`, `/sanctum`, `/install` |
| `scripts/build-web.sh` | Build frontend static export dari mesin dev/CI (lint, typecheck, build) |
| `backup/backup.sh` | Backup harian DB + file privat + rotasi 14 harian/3 bulanan + opsi enkripsi & off-site |

Panduan lengkap: `docs/architecture/DEPLOYMENT.md`.

Catatan penting:
- Server produksi **tidak** memerlukan Node.js.
- `/install` wajib ditangani Laravel (bukan halaman statis) dan mengembalikan 404/403 setelah terkunci.
- File privat (`apps/api/storage/app/private`) tidak pernah berada di bawah web root.
- Contoh konfigurasi belum diuji di server nyata — verifikasi di staging sebelum go-live.
