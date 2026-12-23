<?php

namespace App\Providers;

use App\Models\Anggota;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\PenggunaInternal;
use App\Policies\AnggotaPolicy;
use App\Policies\KoleksiPolicy;
use App\Policies\PeminjamanPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
    }

    /**
     * Register authorization gates for internal staff and leadership roles.
     */
    protected function configureGates(): void
    {
        Gate::policy(Anggota::class, AnggotaPolicy::class);
        Gate::policy(Koleksi::class, KoleksiPolicy::class);
        Gate::policy(Peminjaman::class, PeminjamanPolicy::class);

        Gate::define('impor-anggota', static fn (mixed $user): bool => $user instanceof PenggunaInternal && $user->isAktif() && $user->isPetugas());
        Gate::define('kelola-perpustakaan', static fn (mixed $user): bool => $user instanceof PenggunaInternal && $user->isAktif() && $user->isPetugas());
        Gate::define('akses-laporan-pimpinan', static fn (mixed $user): bool => $user instanceof PenggunaInternal && $user->isAktif() && ($user->isPetugas() || $user->isPimpinan()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
