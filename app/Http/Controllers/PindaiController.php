<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Services\Pindai\LayananPindaiQrService;
use App\Services\Sirkulasi\LayananPeminjamanService;
use App\Services\Sirkulasi\PeminjamanDitolakException;
use App\Services\Sirkulasi\TokenKonfirmasiKedaluwarsaException;
use App\Services\Sirkulasi\TokenKonfirmasiTidakValidException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PindaiController extends Controller
{
    public function __construct(
        private readonly LayananPindaiQrService $layanan,
        private readonly LayananPeminjamanService $layananPeminjaman,
    ) {}

    public function index(Request $request): Response
    {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $sekarang = CarbonImmutable::now((string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta'));

        return Inertia::render('pindai/index', [
            'ringkasanAturan' => $this->layanan->ringkasanAturan($anggota, $sekarang),
        ]);
    }

    public function cari(Request $request): JsonResponse
    {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:120'],
            'keranjang_ids' => ['nullable', 'array', 'max:20'],
            'keranjang_ids.*' => ['integer', 'min:1'],
        ]);

        /** @var list<int> $keranjangIds */
        $keranjangIds = array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) ($validated['keranjang_ids'] ?? []),
        ));

        $sekarang = CarbonImmutable::now((string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta'));
        $result = $this->layanan->cariKode(
            $anggota,
            (string) $validated['kode'],
            $keranjangIds,
            $sekarang,
        );

        $status = (int) $result['http_status'];
        unset($result['http_status']);

        return response()->json($result, $status);
    }

    public function pratinjau(Request $request): JsonResponse
    {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $validated = $request->validate([
            'buku_ids' => ['required', 'array', 'min:1', 'max:20'],
            'buku_ids.*' => ['integer', 'min:1', 'distinct'],
        ], [
            'buku_ids.required' => 'Keranjang peminjaman kosong.',
            'buku_ids.min' => 'Pilih minimal satu buku untuk pratinjau.',
            'buku_ids.*.distinct' => 'Terdapat judul buku duplikat di dalam keranjang.',
        ]);

        /** @var list<int> $bukuIds */
        $bukuIds = array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $validated['buku_ids'],
        ));

        $sekarang = CarbonImmutable::now((string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta'));
        $result = $this->layanan->pratinjauKeranjang($anggota, $bukuIds, $sekarang);

        $status = (int) $result['http_status'];
        unset($result['http_status']);

        if ($status === 200 && ($result['ok'] ?? false) === true) {
            $issued = $this->layananPeminjaman->terbitkanTokenQr(
                anggota: $anggota,
                bukuIds: $bukuIds,
                sessionId: $request->session()->getId(),
                sekarang: $sekarang,
            );
            $result['konfirmasi_token'] = $issued['token'];
            $result['id_transaksi_pratinjau'] = $issued['id_transaksi'];
        }

        return response()->json($result, $status);
    }

    public function konfirmasi(Request $request): JsonResponse
    {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $validated = $request->validate([
            'konfirmasi_token' => ['required', 'string', 'max:2000'],
            'buku_ids' => ['required', 'array', 'min:1', 'max:20'],
            'buku_ids.*' => ['integer', 'min:1', 'distinct'],
        ], [
            'konfirmasi_token.required' => 'Token konfirmasi tidak ditemukan. Silakan periksa pratinjau terlebih dahulu.',
            'buku_ids.required' => 'Keranjang peminjaman kosong.',
            'buku_ids.min' => 'Pilih minimal satu buku untuk dikonfirmasi.',
            'buku_ids.*.distinct' => 'Terdapat judul buku duplikat di dalam keranjang.',
        ]);

        /** @var list<int> $bukuIds */
        $bukuIds = array_values(array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $validated['buku_ids'],
        ));

        $sekarang = CarbonImmutable::now((string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta'));

        try {
            $hasil = $this->layananPeminjaman->konfirmasiPinjamQr(
                anggota: $anggota,
                token: (string) $validated['konfirmasi_token'],
                bukuIds: $bukuIds,
                sessionId: $request->session()->getId(),
                sekarang: $sekarang,
                ipAddress: $request->ip(),
            );
        } catch (TokenKonfirmasiTidakValidException $exception) {
            return response()->json([
                'ok' => false,
                'kode_kesalahan' => 'TOKEN_TIDAK_VALID',
                'alasan' => [$exception->getMessage()],
            ], 422);
        } catch (TokenKonfirmasiKedaluwarsaException $exception) {
            return response()->json([
                'ok' => false,
                'kode_kesalahan' => 'TOKEN_KEDALUWARSA',
                'alasan' => [$exception->getMessage()],
            ], 422);
        } catch (PeminjamanDitolakException $exception) {
            return response()->json([
                'ok' => false,
                'kode_kesalahan' => 'PINJAMAN_DITOLAK',
                'alasan' => $exception->alasan,
                'ringkasan_aturan' => $this->layanan->ringkasanAturan($anggota, $sekarang),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'idempotent' => $hasil->sudahAda,
            'id_transaksi' => $hasil->idTransaksi,
            'bukti_url' => route('pinjaman.show', $hasil->idTransaksi),
            'jumlah_buku' => $hasil->jumlahBuku,
        ]);
    }
}
