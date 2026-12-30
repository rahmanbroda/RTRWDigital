# RT/RW Digital

Sistem informasi manajemen dan pelayanan masyarakat tingkat RT/RW — PWA untuk satu RW dengan
beberapa RT: data kependudukan, iuran, kas RT dan kas RW terpisah, surat pengantar, artikel &
UMKM, kegiatan, ronda, aduan, SOS, pemeriksaan konsistensi data (DCC), dan bantuan sosial (BNS).

> **Status:** Phase 0 — Project Foundation selesai (26 Desember 2026). Modul bisnis belum dibangun.
> Lihat [PROJECT_STATUS.md](PROJECT_STATUS.md).

## Teknologi

| Lapisan | Teknologi |
|---|---|
| Backend | Laravel 13 (PHP 8.3+, wajib ekstensi `intl`), REST API `/api/v1`, Laravel Sanctum (cookie/session SPA) |
| Frontend | Next.js 16 (App Router, TypeScript, **static export**), Tailwind CSS v4, shadcn/ui, Lucide |
| Database | MySQL 8.0.16+ (InnoDB, utf8mb4) — satu-satunya database; MariaDB tidak didukung (ADR-0002) |
| Deployment | LAMP/LEMP tanpa Node.js runtime di server |

## Struktur Repositori

```text
apps/
├── api/     Laravel REST API
└── web/     Next.js static export
deploy/      contoh konfigurasi Apache/Nginx, skrip build & backup
docs/        analisis, arsitektur, review DB, roadmap, panduan, ADR (+ salinan dokumen sumber v1.5)
scripts/     check-env.php, dev-api.ps1, dev-web.ps1
PROJECT_STATUS.md
```

## Quick Start (Development)

Prasyarat: PHP ≥ 8.3 + ekstensi, Composer, Node.js ≥ 20.9, **MySQL 8.0.16+** (lihat
[`docs/DEVELOPMENT_GUIDE.md`](docs/DEVELOPMENT_GUIDE.md) untuk instalasi MySQL 8).

```powershell
# 1. Cek environment
php scripts/check-env.php

# 2. Backend (terminal 1)
cd apps/api
composer install
copy .env.example .env        # sesuaikan DB_* ; php artisan key:generate bila APP_KEY kosong
php artisan serve --host=127.0.0.1 --port=8000

# 3. Frontend (terminal 2)
cd apps/web
npm install
copy .env.example .env.local  # NEXT_PUBLIC_API_BASE_URL=http://localhost:8000
npm run dev
```

- Backend: http://localhost:8000/api/health
- Frontend: http://localhost:3000
- Build static export: `cd apps/web; npm run build` → `apps/web/out/`

## Dokumentasi

| Dokumen | Isi |
|---|---|
| [docs/PROJECT_ANALYSIS.md](docs/PROJECT_ANALYSIS.md) | Analisis PRD: modul, kebutuhan, role, aturan bisnis, ketergantungan, inkonsistensi |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Arsitektur sistem & alur frontend–backend–database |
| [docs/DATABASE_REVIEW.md](docs/DATABASE_REVIEW.md) | Audit Database Design & SQL schema + daftar temuan |
| [docs/IMPLEMENTATION_ROADMAP.md](docs/IMPLEMENTATION_ROADMAP.md) | Fase pengembangan, dependensi, gerbang kualitas |
| [docs/DEVELOPMENT_GUIDE.md](docs/DEVELOPMENT_GUIDE.md) | Instalasi & menjalankan project lokal |
| [docs/decisions/ADR-0001.md](docs/decisions/ADR-0001.md) | Keputusan arsitektur utama (monorepo, static export, Sanctum SPA) |
| [docs/decisions/ADR-0002-MYSQL-ONLY.md](docs/decisions/ADR-0002-MYSQL-ONLY.md) | Keputusan database: MySQL 8.0.16+ satu-satunya, MariaDB ditolak |
| [docs/HANDOFF_PHASE_0.md](docs/HANDOFF_PHASE_0.md) | Dokumen serah terima Phase 0 / 0.1 |
| [docs/api/API_CONVENTIONS.md](docs/api/API_CONVENTIONS.md) | Konvensi REST API (amplop, versi, error, pagination) |
| [docs/development/CODING_CONVENTIONS.md](docs/development/CODING_CONVENTIONS.md) | Standar koding FE & BE |
| [docs/database/MIGRATION_STRATEGY.md](docs/database/MIGRATION_STRATEGY.md) | Rencana konversi SQL → Laravel migrations |
| [docs/architecture/DEPLOYMENT.md](docs/architecture/DEPLOYMENT.md) | Panduan deployment LAMP/LEMP |
| [PROJECT_STATUS.md](PROJECT_STATUS.md) | Checklist & status pekerjaan |

Sumber kebenaran produk & data (v1.5, tidak diubah):

- `PRD_RT_RW_Digital_v1.5.md`
- `DATABASE_DESIGN_RT_RW_Digital_v1.5.md`
- `schema_mysql_v1.5.sql` (salinan di `docs/source/`)

## Kontribusi

Ikuti `docs/development/CODING_CONVENTIONS.md` dan roadmap fase. Jangan membuat keputusan produk
yang bertentangan dengan PRD; catat keputusan teknis penting sebagai ADR di `docs/decisions/`.
