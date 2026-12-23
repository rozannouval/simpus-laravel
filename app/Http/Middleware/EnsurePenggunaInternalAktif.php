<?php

namespace App\Http\Middleware;

use App\Models\Anggota;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePenggunaInternalAktif
{
    /**
     * Ensure the authenticated user is active and holds an internal role (petugas/pimpinan).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if (! $user instanceof Anggota) {
            return redirect()->route('login');
        }

        if (! $user->isAktif()) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'nim_nip' => 'Akun tidak aktif atau sesi telah dicabut.',
            ]);
        }

        if (! $user->isInternal()) {
            abort(403, 'Akses khusus petugas atau pimpinan perpustakaan.');
        }

        return $next($request);
    }
}
