<?php

use App\Http\Controllers\Auth\UnifiedAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DigitalKoleksiController;
use App\Http\Controllers\Internal\InternalDashboardController;
use App\Http\Controllers\Internal\LaporanController;
use App\Http\Controllers\KatalogController;
use App\Http\Controllers\Petugas\AnggotaController;
use App\Http\Controllers\Petugas\ImporAnggotaController;
use App\Http\Controllers\Petugas\KoleksiController;
use App\Http\Controllers\Petugas\SirkulasiController;
use App\Http\Controllers\PindaiController;
use App\Http\Controllers\PinjamanSayaController;
use App\Http\Middleware\EnsureAnggotaAktif;
use App\Http\Middleware\EnsurePenggunaInternalAktif;
use App\Models\Anggota;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $user = Auth::guard('web')->user();

    if ($user instanceof Anggota && $user->isAktif()) {
        return $user->isInternal()
            ? redirect()->route('internal.dashboard')
            : redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

Route::get('login', [UnifiedAuthController::class, 'create'])->name('login');
Route::post('login', [UnifiedAuthController::class, 'store'])
    ->middleware('throttle:login')
    ->name('login.store');
Route::post('logout', [UnifiedAuthController::class, 'destroy'])->name('logout');

// Preserve legacy internal URLs safely by redirecting to unified /login
Route::get('internal/login', static fn () => redirect()->route('login'))->name('internal.login');
Route::post('internal/logout', [UnifiedAuthController::class, 'destroy'])->name('internal.logout');

Route::middleware(['auth', EnsureAnggotaAktif::class])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('katalog', [KatalogController::class, 'index'])->name('katalog.index');
    Route::get('katalog/{idBuku}', [KatalogController::class, 'show'])
        ->whereNumber('idBuku')
        ->name('katalog.show');
    Route::get('katalog/{idBuku}/baca', [DigitalKoleksiController::class, 'baca'])
        ->whereNumber('idBuku')
        ->name('katalog.digital.baca');
    Route::get('katalog/{idBuku}/unduh', [DigitalKoleksiController::class, 'unduh'])
        ->whereNumber('idBuku')
        ->name('katalog.digital.unduh');

    Route::prefix('pindai')
        ->name('pindai.')
        ->middleware('can:pinjam-buku')
        ->group(function () {
            Route::get('/', [PindaiController::class, 'index'])->name('index');
            Route::post('cari', [PindaiController::class, 'cari'])->name('cari');
            Route::post('pratinjau', [PindaiController::class, 'pratinjau'])->name('pratinjau');
            Route::post('konfirmasi', [PindaiController::class, 'konfirmasi'])->name('konfirmasi');
        });

    Route::prefix('pinjaman')
        ->name('pinjaman.')
        ->middleware('can:pinjam-buku')
        ->group(function () {
            Route::get('/', [PinjamanSayaController::class, 'index'])->name('index');
            Route::post('antrean', [PinjamanSayaController::class, 'daftarAntrean'])->name('antrean.store');
            Route::post('antrean/{idWaitlist}/batal', [PinjamanSayaController::class, 'batalkanAntrean'])
                ->whereNumber('idWaitlist')
                ->name('antrean.cancel');
            Route::get('{idTransaksi}', [PinjamanSayaController::class, 'show'])
                ->where('idTransaksi', '[A-Za-z0-9\-_]+')
                ->name('show');
            Route::post('{idTransaksi}/perpanjang', [PinjamanSayaController::class, 'perpanjang'])
                ->where('idTransaksi', '[A-Za-z0-9\-_]+')
                ->name('extend');
        });
});

Route::middleware([EnsurePenggunaInternalAktif::class])->group(function () {
    Route::get('internal/dashboard', [InternalDashboardController::class, 'index'])->name('internal.dashboard');

    Route::prefix('internal/laporan')
        ->name('internal.laporan.')
        ->middleware('can:akses-laporan-pimpinan')
        ->group(function () {
            Route::get('/', [LaporanController::class, 'index'])->name('index');
            Route::get('ekspor/{format}', [LaporanController::class, 'ekspor'])
                ->whereIn('format', ['pdf', 'xlsx'])
                ->name('ekspor');
        });

    Route::prefix('petugas/sirkulasi')
        ->name('petugas.sirkulasi.')
        ->middleware('can:kelola-perpustakaan')
        ->group(function () {
            Route::get('/', [SirkulasiController::class, 'index'])->name('index');
            Route::post('pinjam-manual', [SirkulasiController::class, 'pinjamManual'])->name('pinjam-manual');
            Route::post('{idTransaksi}/kembali', [SirkulasiController::class, 'kembalikan'])
                ->where('idTransaksi', '[A-Za-z0-9\-_]+')
                ->name('kembali');
            Route::post('{idTransaksi}/bayar-denda', [SirkulasiController::class, 'bayarDenda'])
                ->where('idTransaksi', '[A-Za-z0-9\-_]+')
                ->name('bayar-denda');
            Route::post('antrean/{idWaitlist}/batal', [SirkulasiController::class, 'batalkanAntrean'])
                ->whereNumber('idWaitlist')
                ->name('antrean.batal');
        });

    Route::prefix('petugas/koleksi')
        ->name('petugas.koleksi.')
        ->group(function () {
            Route::get('/', [KoleksiController::class, 'index'])
                ->middleware('can:viewAny,App\Models\Koleksi')
                ->name('index');
            Route::get('buat', [KoleksiController::class, 'create'])
                ->middleware('can:create,App\Models\Koleksi')
                ->name('create');
            Route::post('/', [KoleksiController::class, 'store'])
                ->middleware('can:create,App\Models\Koleksi')
                ->name('store');
            Route::get('{koleksi}', [KoleksiController::class, 'show'])
                ->whereNumber('koleksi')
                ->middleware('can:view,koleksi')
                ->name('show');
            Route::patch('{koleksi}', [KoleksiController::class, 'update'])
                ->whereNumber('koleksi')
                ->middleware('can:update,koleksi')
                ->name('update');
            Route::delete('{koleksi}', [KoleksiController::class, 'destroy'])
                ->whereNumber('koleksi')
                ->middleware('can:delete,koleksi')
                ->name('destroy');
            Route::get('{koleksi}/label-qr', [KoleksiController::class, 'labelQr'])
                ->whereNumber('koleksi')
                ->middleware('can:view,koleksi')
                ->name('label-qr');
        });

    Route::prefix('petugas/anggota')
        ->name('petugas.anggota.')
        ->group(function () {
            Route::get('/', [AnggotaController::class, 'index'])
                ->middleware('can:viewAny,App\Models\Anggota')
                ->name('index');
            Route::get('{anggota}', [AnggotaController::class, 'show'])
                ->middleware('can:view,anggota')
                ->name('show');
            Route::patch('{anggota}', [AnggotaController::class, 'update'])
                ->middleware('can:update,anggota')
                ->name('update');
            Route::post('{anggota}/nonaktifkan', [AnggotaController::class, 'deactivate'])
                ->middleware('can:deactivate,anggota')
                ->name('nonaktifkan');
            Route::post('{anggota}/aktifkan', [AnggotaController::class, 'activate'])
                ->middleware('can:activate,anggota')
                ->name('aktifkan');
        });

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
