<?php

use App\Http\Controllers\Api\StoredFileDownloadController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 Routes — RT/RW Digital
|--------------------------------------------------------------------------
| File ini dimuat oleh routes/api.php di dalam grup dengan prefix /api/v1
| dan nama route api.v1.*
|
| Endpoint bisnis ditambahkan per fase sesuai docs/IMPLEMENTATION_ROADMAP.md.
| Jangan menambahkan endpoint sebelum modul, policy, dan tesnya siap.
|
| Contoh struktur yang akan datang (belum aktif):
|   Route::get('articles', [ArticleController::class, 'index'])->name('articles.index');
|   Route::post('kk-claims', [KkClaimController::class, 'store'])->name('kk-claims.store');
*/

Route::get('stored-files/{storedFile}/download', StoredFileDownloadController::class)
    ->middleware('auth:sanctum')
    ->name('stored-files.download');
