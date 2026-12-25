<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\Koleksi;
use App\Services\Digital\LayananBerkasDigitalService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DigitalKoleksiController extends Controller
{
    public function baca(
        Request $request,
        int $idBuku,
        LayananBerkasDigitalService $service,
    ): StreamedResponse {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $koleksi = Koleksi::query()->findOrFail($idBuku);
        abort_unless(Gate::forUser($anggota)->allows('readDigital', $koleksi), 403);

        $safePath = $service->resolveExistingSafePath($koleksi);
        abort_if($safePath === null, 404, 'Berkas digital belum tersedia.');

        $stream = $service->disk()->readStream($safePath);
        abort_if(! is_resource($stream), 404, 'Berkas digital belum tersedia.');

        $sekarang = CarbonImmutable::now((string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta'));
        $service->catatAksesAudit($anggota, $koleksi, 'baca_digital', $request->ip(), $sekarang);

        $filename = $service->buildDownloadFilename($koleksi, $safePath);

        return response()->stream(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function unduh(
        Request $request,
        int $idBuku,
        LayananBerkasDigitalService $service,
    ): StreamedResponse {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $koleksi = Koleksi::query()->findOrFail($idBuku);
        abort_unless(Gate::forUser($anggota)->allows('downloadDigital', $koleksi), 403);

        $safePath = $service->resolveExistingSafePath($koleksi);
        abort_if($safePath === null, 404, 'Berkas digital belum tersedia.');

        $sekarang = CarbonImmutable::now((string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta'));
        $kuota = $service->cekKuotaUnduhHarian($anggota, $sekarang);

        abort_unless(
            $kuota['boleh'],
            429,
            'Batas unduhan harian koleksi digital tercapai ('.$kuota['batas'].' kali/hari). Anda tetap dapat membaca daring.',
        );

        $stream = $service->disk()->readStream($safePath);
        abort_if(! is_resource($stream), 404, 'Berkas digital belum tersedia.');

        $service->catatAksesAudit($anggota, $koleksi, 'unduh_digital', $request->ip(), $sekarang);

        $filename = $service->buildDownloadFilename($koleksi, $safePath);
        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ];
        if ($anggota->isDosen()) {
            $headers['X-Simpus-Lisensi-Cetak'] = 'sesuai-lisensi-dosen';
        }

        return response()->stream(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers);
    }
}
