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
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user instanceof Anggota ? [
                    'id_anggota' => $user->id_anggota,
                    'nim_nip' => $user->nim_nip,
                    'nama_lengkap' => $user->nama_lengkap,
                    'jenis_anggota' => $user->jenis_anggota,
                    'status_aktif' => $user->isAktif(),
                    'permissions' => [
                        'can_borrow' => $user->isAktif(),
                        'is_staff' => false,
                    ],
                ] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
