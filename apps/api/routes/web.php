<?php

use App\Http\Controllers\InstallController;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('install-admin', function (Request $request) {
    return Limit::perMinute(5);
});

Route::get('/', function () {
    return view('welcome');
});

Route::get('/install', [InstallController::class, 'show'])->name('install.show');
Route::get('/install/compat', [InstallController::class, 'compat'])->name('install.compat');
Route::post('/install/configure', [InstallController::class, 'configure'])->name('install.configure');
Route::post('/install/verify-connection', [InstallController::class, 'verifyConnection'])->name('install.verify-connection');
Route::post('/install/admin', [InstallController::class, 'createAdmin'])->name('install.admin')->middleware('throttle:install-admin');
