<?php

namespace App\Http\Controllers\Internal;

use App\Domain\Laporan\GeneratorLaporanPdf;
use App\Domain\Laporan\GeneratorLaporanXlsx;
use App\Http\Controllers\Controller;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Services\Laporan\LayananLaporanPerpustakaanService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LaporanController extends Controller
{
    public function index(
        Request $request,
        LayananLaporanPerpustakaanService $laporanService,
    ): Response {
        $user = $request->user('web');
        abort_unless($user instanceof Anggota && Gate::forUser($user)->allows('akses-laporan-pimpinan'), 403);

        $validated = $request->validate([
            'periode' => ['nullable', 'string', 'in:bulan,triwulan,tahun'],
        ]);

        $periode = $laporanService->normalisasiPeriode(
            isset($validated['periode']) ? (string) $validated['periode'] : null,
        );
        $laporan = $laporanService->bangunLaporan($periode);

        return Inertia::render('internal/laporan/index', [
            'periode' => $periode,
            'laporan' => $laporan,
        ]);
    }

    public function ekspor(
        Request $request,
        string $format,
        LayananLaporanPerpustakaanService $laporanService,
        GeneratorLaporanPdf $pdfGenerator,
        GeneratorLaporanXlsx $xlsxGenerator,
    ): HttpResponse {
        $user = $request->user('web');
        abort_unless($user instanceof Anggota && Gate::forUser($user)->allows('akses-laporan-pimpinan'), 403);

        $normalizedFormat = strtolower($format);
        abort_unless(in_array($normalizedFormat, ['pdf', 'xlsx'], true), 404);

        $validated = $request->validate([
            'periode' => ['nullable', 'string', 'in:bulan,triwulan,tahun'],
        ]);

        $periode = $laporanService->normalisasiPeriode(
            isset($validated['periode']) ? (string) $validated['periode'] : null,
        );
        $zonaWaktu = (string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta');
        $sekarang = CarbonImmutable::now($zonaWaktu);
        $laporan = $laporanService->bangunLaporan($periode, $sekarang);

        if ($normalizedFormat === 'pdf') {
            $binary = $pdfGenerator->buat($laporan);
            $contentType = 'application/pdf';
        } else {
            $binary = $xlsxGenerator->buat($laporan);
            $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }

        AuditLog::query()->create([
            'id_anggota' => $user->id_anggota,
            'id_pengguna_internal' => $user->id_anggota,
            'aksi' => 'ekspor_laporan',
            'deskripsi' => sprintf(
                'Ekspor laporan %s periode %s (%s s.d. %s).',
                strtoupper($normalizedFormat),
                $periode,
                $laporan['periode_mulai'],
                $laporan['periode_selesai'],
            ),
            'timestamp' => $sekarang,
            'ip_address' => $request->ip(),
        ]);

        $filename = sprintf(
            'laporan-simpus-%s-%s.%s',
            $periode,
            $laporan['periode_selesai'],
            $normalizedFormat,
        );

        return response($binary, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
