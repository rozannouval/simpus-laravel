<?php

namespace App\Providers;

use App\Models\Anggota;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\WaitingList;
use App\Policies\AnggotaPolicy;
use App\Policies\KoleksiPolicy;
use App\Policies\PeminjamanPolicy;
use App\Policies\WaitingListPolicy;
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
     * Register authorization gates based on unified Anggota role & jenis_anggota.
     */
    protected function configureGates(): void
    {
        Gate::policy(Anggota::class, AnggotaPolicy::class);
        Gate::policy(Koleksi::class, KoleksiPolicy::class);
        Gate::policy(Peminjaman::class, PeminjamanPolicy::class);
        Gate::policy(WaitingList::class, WaitingListPolicy::class);

        Gate::define('impor-anggota', static fn (mixed $user): bool => $user instanceof Anggota && $user->isAktif() && $user->isPetugas());
        Gate::define('kelola-perpustakaan', static fn (mixed $user): bool => $user instanceof Anggota && $user->isAktif() && $user->isPetugas());
        Gate::define('akses-laporan-pimpinan', static fn (mixed $user): bool => $user instanceof Anggota && $user->isAktif() && $user->isInternal());
        Gate::define('pinjam-buku', static fn (mixed $user): bool => $user instanceof Anggota && $user->bolehMeminjam());
        Gate::define('ubah-role-anggota', static fn (mixed $user): bool => false);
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
