<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Anggota;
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

class UnifiedAuthController extends Controller
{
    private const GENERIC_ERROR = 'NIM/NIP atau kata sandi tidak sesuai, atau akun tidak aktif.';

    public function create(Request $request): Response|RedirectResponse
    {
        if (Auth::guard('internal')->check()) {
            return redirect()->route('internal.dashboard');
        }

        if (Auth::guard('web')->check()) {
            return redirect()->route('dashboard');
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
        $internal = Schema::hasTable('pengguna_internal')
            ? PenggunaInternal::query()->where('nip', $identifier)->first()
            : null;

        $anggotaValid = $anggota !== null
            && $anggota->isAktif()
            && $anggota->password_hash !== null
            && $anggota->password_hash !== ''
            && Hash::check($password, $anggota->password_hash);

        $internalValid = $internal !== null
            && $internal->isAktif()
            && $internal->password_hash !== ''
            && Hash::check($password, $internal->password_hash);

        // Fail closed when both tables match the same identifier & password
        if ($anggotaValid && $internalValid) {
            Auth::guard('web')->logout();
            Auth::guard('internal')->logout();

            if (Schema::hasTable('audit_log')) {
                AuditLog::query()->create([
                    'aksi' => 'login_ambigu_ditolak',
                    'deskripsi' => 'Percobaan login ditolak karena kecocokan ganda antar tabel identitas.',
                    'timestamp' => Carbon::now('Asia/Jakarta'),
                    'ip_address' => $request->ip(),
                ]);
            }

            throw ValidationException::withMessages([
                'nim_nip' => self::GENERIC_ERROR,
            ]);
        }

        if ($internalValid) {
            if (Auth::guard('web')->check()) {
                Auth::guard('web')->logout();
            }

            Auth::guard('internal')->login($internal, false);
            $request->session()->regenerate();

            if (Schema::hasTable('audit_log')) {
                AuditLog::query()->create([
                    'id_pengguna_internal' => $internal->id_pengguna,
                    'aksi' => 'login_internal',
                    'deskripsi' => 'Login internal sebagai '.$internal->role,
                    'timestamp' => Carbon::now('Asia/Jakarta'),
                    'ip_address' => $request->ip(),
                ]);
            }

            return redirect()->route('internal.dashboard');
        }

        if ($anggotaValid) {
            if (Auth::guard('internal')->check()) {
                Auth::guard('internal')->logout();
            }

            Auth::guard('web')->login($anggota, false);
            $request->session()->regenerate();

            return redirect()->route('dashboard');
        }

        throw ValidationException::withMessages([
            'nim_nip' => self::GENERIC_ERROR,
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $internal = $request->user('internal');

        if ($internal instanceof PenggunaInternal && Schema::hasTable('audit_log')) {
            AuditLog::query()->create([
                'id_pengguna_internal' => $internal->id_pengguna,
                'aksi' => 'logout_internal',
                'deskripsi' => 'Logout internal',
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => $request->ip(),
            ]);
        }

        Auth::guard('web')->logout();
        Auth::guard('internal')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
