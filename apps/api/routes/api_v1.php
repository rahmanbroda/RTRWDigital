<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HouseholdAccountController;
use App\Http\Controllers\Api\KkClaimController;
use App\Http\Controllers\Api\StoredFileDownloadController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserRoleController;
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
| Batas autentikasi Phase 1C:
| - Publik: login & registrasi mandiri (akun tetap pending sampai verifikasi).
| - `auth:sanctum` + `account.active`: me, logout, ganti kata sandi sendiri.
|   Ketiganya tetap boleh diakses saat `must_change_password = true`.
| - `auth:sanctum` + `account.active` + `password.changed`: seluruh endpoint
|   bisnis lain (klaim KK, akun/role, unduhan file privat).
*/

Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');

Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::post('auth/change-password', [AuthController::class, 'changePassword'])->name('auth.change-password');

    Route::middleware('password.changed')->group(function (): void {
        Route::get('kk-claims', [KkClaimController::class, 'index'])->name('kk-claims.index');
        Route::get('kk-claims/{kkClaim}', [KkClaimController::class, 'show'])->name('kk-claims.show');
        Route::patch('kk-claims/{kkClaim}', [KkClaimController::class, 'update'])->name('kk-claims.update');
        Route::post('kk-claims/{kkClaim}/withdraw', [KkClaimController::class, 'withdraw'])->name('kk-claims.withdraw');
        Route::post('kk-claims/{kkClaim}/review', [KkClaimController::class, 'review'])->name('kk-claims.review');

        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::post('users/{user}/roles', [UserRoleController::class, 'store'])->name('users.roles.store');
        Route::delete('users/{user}/roles/{userRole}', [UserRoleController::class, 'destroy'])->name('users.roles.destroy');

        Route::post('households/{household}/account', [HouseholdAccountController::class, 'store'])
            ->name('households.account.store');

        Route::get('stored-files/{storedFile}/download', StoredFileDownloadController::class)
            ->name('stored-files.download');
    });
});
