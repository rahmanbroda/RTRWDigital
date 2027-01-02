<?php

use App\Http\Controllers\InstallController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

RateLimiter::for('install', function (Request $request) {
    $perMinute = max(1, (int) config('installer.rate_limit_per_minute', 10));

    return Limit::perMinute($perMinute)->by($request->ip());
});

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('throttle:install')
    ->prefix('install')
    ->name('install.')
    ->group(function (): void {
        Route::get('/', [InstallController::class, 'show'])->name('show');
        Route::get('/compat', [InstallController::class, 'compat'])->name('compat');
        Route::post('/configure', [InstallController::class, 'configure'])->name('configure');
        Route::post('/verify-connection', [InstallController::class, 'verifyConnection'])->name('verify-connection');
        Route::post('/admin', [InstallController::class, 'createAdmin'])->name('admin');
    });
