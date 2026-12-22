<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\PenggunaInternal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class InternalDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $internal = $request->user('internal');
        abort_unless($internal instanceof PenggunaInternal, 403);

        $ringkasan = [
            'anggota_aktif' => Schema::hasTable('anggota')
                ? DB::table('anggota')->where('status_aktif', true)->count()
                : 0,
            'koleksi_total' => Schema::hasTable('koleksi')
                ? DB::table('koleksi')->count()
                : 0,
            'eksemplar_total' => Schema::hasTable('eksemplar')
                ? DB::table('eksemplar')->count()
                : 0,
            'peminjaman_aktif' => Schema::hasTable('peminjaman')
                ? DB::table('peminjaman')->whereIn('status', ['dipinjam', 'terlambat'])->count()
                : 0,
        ];

        return Inertia::render('internal/dashboard', [
            'ringkasan' => $ringkasan,
        ]);
    }
}
