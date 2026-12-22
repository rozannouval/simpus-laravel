<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PenggunaInternal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InternalAuthController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (Auth::guard('internal')->check()) {
            return redirect()->route('internal.dashboard');
        }

        return Inertia::render('auth/internal-login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string'],
        ], [
            'nip.required' => 'NIP wajib diisi.',
            'nip.max' => 'NIP maksimal 20 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $nip = trim((string) $validated['nip']);
        $password = (string) $validated['password'];

        $pengguna = PenggunaInternal::query()
            ->where('nip', $nip)
            ->first();

        if (
            $pengguna === null
            || ! $pengguna->isAktif()
            || $pengguna->password_hash === ''
            || ! Hash::check($password, $pengguna->password_hash)
        ) {
            throw ValidationException::withMessages([
                'nip' => 'NIP atau kata sandi tidak sesuai, atau akun internal tidak aktif.',
            ]);
        }

        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        Auth::guard('internal')->login($pengguna, false);
        $request->session()->regenerate();

        if (Schema::hasTable('audit_log')) {
            AuditLog::query()->create([
                'id_pengguna_internal' => $pengguna->id_pengguna,
                'aksi' => 'login_internal',
                'deskripsi' => 'Login internal sebagai '.$pengguna->role,
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => $request->ip(),
            ]);
        }

        return redirect()->route('internal.dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $pengguna = $request->user('internal');

        if ($pengguna instanceof PenggunaInternal && Schema::hasTable('audit_log')) {
            AuditLog::query()->create([
                'id_pengguna_internal' => $pengguna->id_pengguna,
                'aksi' => 'logout_internal',
                'deskripsi' => 'Logout internal',
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => $request->ip(),
            ]);
        }

        Auth::guard('internal')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('internal.login');
    }
}
