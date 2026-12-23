<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Anggota;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the authenticated member's read-only profile page.
     */
    public function edit(Request $request): Response
    {
        $anggota = $request->user();

        abort_unless($anggota instanceof Anggota, 403);

        return Inertia::render('settings/profile', [
            'profil' => [
                'id_anggota' => $anggota->id_anggota,
                'nim_nip' => $anggota->nim_nip,
                'nama_lengkap' => $anggota->nama_lengkap,
                'email' => $anggota->email,
                'no_telepon' => $anggota->no_telepon,
                'jenis_anggota' => $anggota->jenis_anggota,
                'role' => $anggota->role ?: 'anggota',
                'jurusan_prodi' => $anggota->jurusan_prodi,
                'status_aktif' => $anggota->isAktif(),
                'tanggal_daftar' => $anggota->tanggal_daftar?->toDateString(),
            ],
        ]);
    }
}
