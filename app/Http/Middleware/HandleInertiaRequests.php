<?php

namespace App\Http\Middleware;

use App\Models\Anggota;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $anggota = $request->user('web');
        $isAnggota = $anggota instanceof Anggota;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $isAnggota ? [
                    'id_anggota' => $anggota->id_anggota,
                    'nim_nip' => $anggota->nim_nip,
                    'nama_lengkap' => $anggota->nama_lengkap,
                    'jenis_anggota' => $anggota->jenis_anggota,
                    'role' => $anggota->role ?: 'anggota',
                    'status_aktif' => $anggota->isAktif(),
                    'permissions' => [
                        'can_borrow' => $anggota->bolehMeminjam(),
                        'is_staff' => $anggota->isPetugas(),
                        'is_petugas' => $anggota->isAktif() && $anggota->isPetugas(),
                        'is_pimpinan' => $anggota->isAktif() && $anggota->isPimpinan(),
                        'is_internal' => $anggota->isAktif() && $anggota->isInternal(),
                        'can_import_anggota' => $anggota->isAktif() && $anggota->isPetugas(),
                        'is_read_only' => $anggota->isPimpinan(),
                    ],
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
