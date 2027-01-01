<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DataImportController;
use App\Http\Controllers\Api\HouseController;
use App\Http\Controllers\Api\HouseholdAccountController;
use App\Http\Controllers\Api\HouseholdController;
use App\Http\Controllers\Api\KkClaimController;
use App\Http\Controllers\Api\ResidentController;
use App\Http\Controllers\Api\ResidentDocumentController;
use App\Http\Controllers\Api\ResidentEventController;
use App\Http\Controllers\Api\RtController;
use App\Http\Controllers\Api\RwProfileController;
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

        // Phase 1D - Wilayah & kependudukan (WRG-01..04, 06..08)
        Route::get('rw-profile', [RwProfileController::class, 'show'])->name('rw-profile.show');
        Route::patch('rw-profile', [RwProfileController::class, 'update'])->name('rw-profile.update');

        Route::get('rts', [RtController::class, 'index'])->name('rts.index');
        Route::post('rts', [RtController::class, 'store'])->name('rts.store');
        Route::get('rts/{rt}', [RtController::class, 'show'])->name('rts.show');
        Route::patch('rts/{rt}', [RtController::class, 'update'])->name('rts.update');
        Route::delete('rts/{rt}', [RtController::class, 'destroy'])->name('rts.destroy');

        Route::get('houses', [HouseController::class, 'index'])->name('houses.index');
        Route::post('houses', [HouseController::class, 'store'])->name('houses.store');
        Route::get('houses/{house}', [HouseController::class, 'show'])->name('houses.show');
        Route::patch('houses/{house}', [HouseController::class, 'update'])->name('houses.update');
        Route::delete('houses/{house}', [HouseController::class, 'destroy'])->name('houses.destroy');

        Route::get('households', [HouseholdController::class, 'index'])->name('households.index');
        Route::post('households', [HouseholdController::class, 'store'])->name('households.store');
        Route::get('households/{household}', [HouseholdController::class, 'show'])->name('households.show');
        Route::patch('households/{household}', [HouseholdController::class, 'update'])->name('households.update');
        Route::delete('households/{household}', [HouseholdController::class, 'destroy'])->name('households.destroy');
        Route::get('households/{household}/events', [ResidentEventController::class, 'indexForHousehold'])
            ->name('households.events.index');
        Route::post('households/{household}/events', [ResidentEventController::class, 'store'])
            ->name('households.events.store');

        Route::get('residents', [ResidentController::class, 'index'])->name('residents.index');
        Route::post('residents', [ResidentController::class, 'store'])->name('residents.store');
        Route::get('residents/{resident}', [ResidentController::class, 'show'])->name('residents.show');
        Route::patch('residents/{resident}', [ResidentController::class, 'update'])->name('residents.update');
        Route::delete('residents/{resident}', [ResidentController::class, 'destroy'])->name('residents.destroy');
        Route::get('residents/{resident}/events', [ResidentEventController::class, 'indexForResident'])
            ->name('residents.events.index');
        Route::get('residents/{resident}/documents', [ResidentDocumentController::class, 'index'])
            ->name('residents.documents.index');
        Route::post('residents/{resident}/documents', [ResidentDocumentController::class, 'store'])
            ->name('residents.documents.store');

        Route::get('events', [ResidentEventController::class, 'index'])->name('events.index');
        Route::get('events/{residentEvent}', [ResidentEventController::class, 'show'])->name('events.show');

        Route::get('data-imports', [DataImportController::class, 'index'])->name('data-imports.index');
        Route::post('data-imports', [DataImportController::class, 'store'])->name('data-imports.store');
        Route::get('data-imports/{batch}', [DataImportController::class, 'show'])->name('data-imports.show');
        Route::get('data-imports/{batch}/rows', [DataImportController::class, 'rows'])->name('data-imports.rows');
        Route::post('data-imports/{batch}/validate', [DataImportController::class, 'validateBatch'])
            ->name('data-imports.validate');
        Route::post('data-imports/{batch}/commit', [DataImportController::class, 'commit'])
            ->name('data-imports.commit');
        Route::post('data-imports/{batch}/cancel', [DataImportController::class, 'cancel'])
            ->name('data-imports.cancel');
    });
});
