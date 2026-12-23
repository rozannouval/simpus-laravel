<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Anggota;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UnifiedAuthController extends Controller
{
    private const GENERIC_ERROR = 'NIM/NIP atau kata sandi tidak sesuai, atau akun tidak aktif.';

    public function create(Request $request): Response|RedirectResponse
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof Anggota && $user->isAktif()) {
            return $user->isInternal()
                ? redirect()->route('internal.dashboard')
                : redirect()->route('dashboard');
        }

        return Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nim_nip' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string'],
        ], [
            'nim_nip.required' => 'NIM atau NIP wajib diisi.',
            'nim_nip.max' => 'NIM atau NIP maksimal 20 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        // Preserve leading zeros by keeping identifier strictly as string
        $identifier = trim((string) $validated['nim_nip']);
        $password = (string) $validated['password'];

        $anggota = Schema::hasTable('anggota')
            ? Anggota::query()->where('nim_nip', $identifier)->first()
            : null;

        $valid = $anggota instanceof Anggota
            && $anggota->isAktif()
            && $anggota->password_hash !== null
            && $anggota->password_hash !== ''
            && Hash::check($password, $anggota->password_hash);

        if (! $valid) {
            throw ValidationException::withMessages([
                'nim_nip' => self::GENERIC_ERROR,
            ]);
        }

        Auth::guard('web')->login($anggota, false);
        $request->session()->regenerate();

        if ($anggota->isInternal() && Schema::hasTable('audit_log')) {
            AuditLog::query()->create([
                'id_anggota' => $anggota->id_anggota,
                'aksi' => 'login_internal',
                'deskripsi' => 'Login internal sebagai '.$anggota->role,
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => $request->ip(),
            ]);
        }

        return $anggota->isInternal()
            ? redirect()->route('internal.dashboard')
            : redirect()->route('dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user('web');

        if ($user instanceof Anggota && $user->isInternal() && Schema::hasTable('audit_log')) {
            AuditLog::query()->create([
                'id_anggota' => $user->id_anggota,
                'aksi' => 'logout_internal',
                'deskripsi' => 'Logout internal',
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => $request->ip(),
            ]);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
