<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Internal\InternalAuthController;
use App\Http\Controllers\Internal\InternalDashboardController;
use App\Http\Controllers\KatalogController;
use App\Http\Controllers\Petugas\ImporAnggotaController;
use App\Http\Middleware\EnsureAnggotaAktif;
use App\Http\Middleware\EnsurePenggunaInternalAktif;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (Auth::guard('internal')->check()) {
        return redirect()->route('internal.dashboard');
    }

    return Auth::guard('web')->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::get('internal/login', [InternalAuthController::class, 'create'])->name('internal.login');
Route::post('internal/login', [InternalAuthController::class, 'store'])
    ->middleware('throttle:internal-login')
    ->name('internal.login.store');
Route::post('internal/logout', [InternalAuthController::class, 'destroy'])->name('internal.logout');

Route::middleware(['auth', EnsureAnggotaAktif::class])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('katalog', [KatalogController::class, 'index'])->name('katalog.index');
});

Route::middleware([EnsurePenggunaInternalAktif::class])->group(function () {
    Route::get('internal/dashboard', [InternalDashboardController::class, 'index'])->name('internal.dashboard');

    Route::prefix('petugas/impor-anggota')
        ->name('petugas.impor-anggota.')
        ->middleware('can:impor-anggota')
        ->group(function () {
            Route::get('/', [ImporAnggotaController::class, 'index'])->name('index');
            Route::get('template/{format}', [ImporAnggotaController::class, 'template'])
                ->whereIn('format', ['csv', 'xlsx'])
                ->name('template');
            Route::post('pratinjau', [ImporAnggotaController::class, 'pratinjau'])->name('pratinjau');
            Route::post('konfirmasi', [ImporAnggotaController::class, 'konfirmasi'])->name('konfirmasi');
            Route::post('unduh-kesalahan', [ImporAnggotaController::class, 'unduhKesalahan'])->name('unduh-kesalahan');
            Route::post('batal', [ImporAnggotaController::class, 'batal'])->name('batal');
        });
});

require __DIR__.'/settings.php';
