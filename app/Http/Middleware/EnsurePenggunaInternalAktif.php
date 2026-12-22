<?php

namespace App\Http\Middleware;

use App\Models\Anggota;
use App\Models\PenggunaInternal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePenggunaInternalAktif
{
    /**
     * Ensure the authenticated internal user is active and isolate member sessions.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $internal = $request->user('internal');

        if ($internal instanceof PenggunaInternal) {
            if (! $internal->isAktif()) {
                Auth::guard('internal')->logout();

                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('internal.login')->withErrors([
                    'nip' => 'Akun internal tidak aktif atau sesi telah dicabut.',
                ]);
            }

            Auth::shouldUse('internal');

            return $next($request);
        }

        if ($request->user('web') instanceof Anggota) {
            abort(403, 'Akses khusus petugas atau pimpinan perpustakaan.');
        }

        return redirect()->route('internal.login');
    }
}
