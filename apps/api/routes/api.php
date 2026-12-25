<?php

use App\Http\Controllers\Api\HealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — RT/RW Digital
|--------------------------------------------------------------------------
| Prefix otomatis: /api
|
|   GET /api/health    Health check (PRD SYS-07) — tanpa versioning
|   /api/v1/*          Kontrak API berversi (lihat routes/api_v1.php)
|
| Semua otorisasi ditegakkan di Laravel (Policy), bukan di frontend.
*/

Route::get('health', HealthController::class)->name('api.health');

Route::prefix('v1')
    ->name('api.v1.')
    ->group(base_path('routes/api_v1.php'));
