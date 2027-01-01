<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InstallController;

Route::get('/', function () {
    return view('welcome');
});

$install = new InstallController();
Route::get('/install', [$install, 'show']);
Route::get('/install/compat', [$install, 'compat']);
Route::post('/install/configure', [$install, 'configure']);
Route::post('/install/admin', [$install, 'createAdmin']);
