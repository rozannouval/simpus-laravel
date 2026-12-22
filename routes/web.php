<?php

use App\Http\Controllers\KatalogController;
use App\Http\Controllers\Petugas\ImporAnggotaController;
use App\Http\Middleware\EnsureAnggotaAktif;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', EnsureAnggotaAktif::class])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::get('katalog', [KatalogController::class, 'index'])->name('katalog.index');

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
