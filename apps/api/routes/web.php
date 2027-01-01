<?php

use Illuminate\Support\Facades\RateLimiter;
use App\Http\Controllers\InstallController;

RateLimiter::for('install-admin', function (Request $request) {
    return limit(5, 60); // 5 attempts per 60 seconds
});

Route::get('/', function () {
    return view('welcome');
});

Route::get('/install', [InstallController::class, 'show']);
Route::get('/install/compat', [InstallController::class, 'compat']);
Route::post('/install/configure', [InstallController::class, 'configure']);
Route::post('/install/verify-connection', [InstallController::class, 'verifyConnection']);
Route::post('/install/admin', [InstallController::class, 'createAdmin']);
