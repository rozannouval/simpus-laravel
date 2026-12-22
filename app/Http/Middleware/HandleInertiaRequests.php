<?php

namespace App\Http\Middleware;

use App\Models\Anggota;
use App\Models\PenggunaInternal;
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
        $internal = $request->user('internal');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $anggota instanceof Anggota ? [
                    'id_anggota' => $anggota->id_anggota,
                    'nim_nip' => $anggota->nim_nip,
                    'nama_lengkap' => $anggota->nama_lengkap,
                    'jenis_anggota' => $anggota->jenis_anggota,
                    'status_aktif' => $anggota->isAktif(),
                    'permissions' => [
                        'can_borrow' => $anggota->isAktif(),
                        'is_staff' => false,
                    ],
                ] : null,
                'internal' => $internal instanceof PenggunaInternal ? [
                    'id_pengguna' => $internal->id_pengguna,
                    'nip' => $internal->nip,
                    'nama_lengkap' => $internal->nama_lengkap,
                    'role' => $internal->role,
                    'status_aktif' => $internal->isAktif(),
                    'permissions' => [
                        'can_import_anggota' => $internal->isAktif() && $internal->isPetugas(),
                        'is_read_only' => $internal->isPimpinan(),
                    ],
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
