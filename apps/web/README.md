# RT/RW Digital — Frontend (Next.js Static Export)

PWA frontend untuk aplikasi RT/RW Digital. Static export — tanpa SSR/ISR/Server Actions/Middleware;
semua data diambil dari Laravel REST API.

- Framework: Next.js 16 (App Router) · React 19 · TypeScript strict
- UI: Tailwind CSS v4 · shadcn/ui (radix/nova) · Lucide icons
- Design tokens: warna PRD 9.2 di src/app/globals.css
- Output build: out/ (disajikan Apache/Nginx; bukan next start)

## Menjalankan (development)

    npm install
    copy .env.example .env.local   # NEXT_PUBLIC_API_BASE_URL=http://localhost:8000
    npm run dev                    # http://localhost:3000

## Perintah

    npm run lint
    npm run typecheck
    npm run build      # static export -> out/
    npx shadcn@latest add <komponen>

## Struktur Singkat

- src/app/ — rute App Router (/, /login, /portal); halaman dinamis memakai query param
- src/components/ui/ — komponen shadcn/ui; src/components/ — komponen fitur
- src/lib/api/client.ts + contracts.ts — HTTP client tunggal (apiFetch, ApiError, XSRF/credential)
- src/lib/env.ts, src/lib/format.ts (formatRupiah, formatDate DD-MM-YYYY, Asia/Jakarta)
- src/services/ — layer service (satu-satunya tempat komponen memanggil API)
- src/providers/auth-provider.tsx — state autentikasi global (unknown/authenticated/guest)
- public/manifest.webmanifest + public/icons/icon.svg — fondasi PWA

Dokumentasi lengkap: ../../docs/ (mulai dari ARCHITECTURE.md, development/CODING_CONVENTIONS.md).