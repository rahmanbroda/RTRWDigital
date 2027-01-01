<?php

use Illuminate\Support\Facades\RateLimiter;
use App\Http\Controllers\InstallController;

RateLimiter::for('install-admin', function (Request $request) {
    return limit(5, 60); // 5 attempts per 60 seconds
});

Route::get('/', function () {
    return view('welcome');
});

$install = new InstallController();
Route::get('/install', [$install, 'show']);
Route::get('/install/compat', [$install, 'compat']);
Route::post('/install/configure', [$install, 'configure']);
Route::post('/install/verify-connection', [$install, 'verifyConnection']);
Route::post('/install/admin', [$install, 'createAdmin']);
