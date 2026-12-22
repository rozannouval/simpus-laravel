<?php

use App\Http\Controllers\KatalogController;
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
});

require __DIR__.'/settings.php';
