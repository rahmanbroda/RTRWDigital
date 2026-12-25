# RT/RW Digital — Backend API (Laravel)

REST API untuk aplikasi RT/RW Digital. Semua logika bisnis dan otorisasi berada di sini.

- Framework: Laravel 13 · PHP >= 8.3 · MySQL 8.0.16+ · Laravel Sanctum (cookie/session SPA)
- Prefix API: /api/v1 · health check publik: /api/health
- Autentikasi: Sanctum SPA (/sanctum/csrf-cookie, stateful domains via env)

## Menjalankan (development)

    composer install
    copy .env.example .env      # sesuaikan DB_*, FRONTEND_URL, dst.
    php artisan key:generate
    php artisan serve --host=127.0.0.1 --port=8000

## Perintah

    php artisan route:list
    php artisan test
    php vendor/bin/pint

## Struktur Singkat

- routes/api.php — /api/health + grup v1 (memuat routes/api_v1.php)
- app/Http/Controllers/Api/ — controller API (Phase 0: HealthController)
- app/Http/Middleware/AssignRequestId.php — header X-Request-ID + konteks log
- app/Support/ApiResponse.php — amplop respons seragam
- config/{sanctum,cors,filesystems}.php — konfigurasi keamanan & storage
- tests/Feature/ — feature test (Phase 0: HealthEndpointTest)

Dokumentasi lengkap: ../../docs/ (mulai dari ARCHITECTURE.md, api/API_CONVENTIONS.md,
database/MIGRATION_STRATEGY.md, IMPLEMENTATION_ROADMAP.md).