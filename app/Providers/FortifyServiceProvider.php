<?php

namespace App\Providers;

use App\Models\Anggota;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify authentication against the Anggota model.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?Anggota {
            $nimNip = $request->input(Fortify::username());
            $password = $request->input('password');

            if (! is_string($nimNip) || ! is_string($password)) {
                return null;
            }

            $nimNip = trim($nimNip);

            if ($nimNip === '' || $password === '') {
                return null;
            }

            $anggota = Anggota::query()
                ->where('nim_nip', $nimNip)
                ->first();

            if (
                $anggota === null
                || ! $anggota->isAktif()
                || $anggota->password_hash === null
                || $anggota->password_hash === ''
                || ! Hash::check($password, $anggota->password_hash)
            ) {
                return null;
            }

            if (Auth::guard('internal')->check()) {
                Auth::guard('internal')->logout();
            }

            return $anggota;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $identifier = $request->input(Fortify::username());
            $normalized = is_string($identifier) ? trim($identifier) : '';
            $throttleKey = Str::transliterate(Str::lower($normalized).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('internal-login', function (Request $request) {
            $identifier = $request->input('nip');
            $normalized = is_string($identifier) ? trim($identifier) : '';
            $throttleKey = Str::transliterate('internal|'.Str::lower($normalized).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
