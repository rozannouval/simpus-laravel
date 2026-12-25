<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

use App\Domain\Sirkulasi\AturanJenisKoleksi;
use App\Domain\Sirkulasi\EvaluasiKelayakanPinjam;
use App\Domain\Sirkulasi\KalenderKampus;
use App\Domain\Sirkulasi\KebijakanSirkulasi;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\DetailPeminjaman;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class LayananPerpanjanganService
{
    private KebijakanSirkulasi $kebijakan;

    private KalenderKampus $kalender;

    private EvaluasiKelayakanPinjam $evaluator;

    public function __construct()
    {
        $cfg = (array) config('simpus.sirkulasi', []);

        $this->kebijakan = new KebijakanSirkulasi(
            kuotaMahasiswa: (int) ($cfg['kuota_mahasiswa'] ?? 3),
            kuotaDosen: (int) ($cfg['kuota_dosen'] ?? 10),
            durasiPinjamMahasiswaHari: (int) ($cfg['durasi_pinjam_mahasiswa_hari'] ?? 7),
            durasiPerpanjanganMahasiswaHari: (int) ($cfg['durasi_perpanjangan_mahasiswa_hari'] ?? 7),
            maksPerpanjanganMahasiswa: (int) ($cfg['maks_perpanjangan_mahasiswa'] ?? 2),
            tarifDendaPerHariPerBuku: (int) ($cfg['tarif_denda_per_hari'] ?? 1000),
            izinkanPerpanjanganSaatTerlambat: (bool) ($cfg['izinkan_perpanjangan_saat_terlambat'] ?? false),
            zonaWaktu: (string) ($cfg['zona_waktu'] ?? 'Asia/Jakarta'),
        );

        $this->kalender = new KalenderKampus($this->kebijakan);
        $this->evaluator = new EvaluasiKelayakanPinjam($this->kebijakan, new AturanJenisKoleksi);
    }

    /**
     * Perpanjang jatuh tempo transaksi secara atomik (U14).
     *
     * Urutan lock konsisten: anggota -> peminjaman -> detail_peminjaman -> koleksi -> waiting_list.
     *
     * @param  (callable(string): void)|null  $sebelumAudit
     */
    public function perpanjang(
        Anggota $pelaku,
        string $idTransaksi,
        CarbonImmutable $sekarang,
        ?CarbonImmutable $akhirSemesterBaru = null,
        ?string $ipAddress = null,
        ?callable $sebelumAudit = null,
    ): HasilPerpanjangan {
        if (! $pelaku->isAktif() || ! $pelaku->bolehMeminjam()) {
            throw new PerpanjanganAntreanDitolakException(['Hanya peminjam aktif yang berhak memperpanjang masa pinjam.']);
        }

        $idTransaksi = trim($idTransaksi);
        if ($idTransaksi === '') {
            throw new PerpanjanganAntreanDitolakException(['Nomor transaksi wajib diisi.']);
        }

        $snapshot = Peminjaman::query()
            ->select(['id_transaksi', 'id_anggota'])
            ->whereKey($idTransaksi)
            ->first();

        if (! $snapshot instanceof Peminjaman) {
            throw new PerpanjanganAntreanDitolakException(['Transaksi peminjaman tidak ditemukan.']);
        }

        if ($snapshot->id_anggota !== $pelaku->id_anggota) {
            throw new PerpanjanganAntreanDitolakException(['Anda tidak berhak memperpanjang transaksi milik anggota lain.']);
        }

        return DB::transaction(function () use (
            $pelaku,
            $idTransaksi,
            $sekarang,
            $akhirSemesterBaru,
            $ipAddress,
            $sebelumAudit,
        ): HasilPerpanjangan {
            $lockedAnggota = Anggota::query()
                ->whereKey($pelaku->id_anggota)
                ->lockForUpdate()
                ->first();

            if (! $lockedAnggota instanceof Anggota || ! $lockedAnggota->isAktif() || ! $lockedAnggota->bolehMeminjam()) {
                throw new PerpanjanganAntreanDitolakException(['Akun anggota tidak aktif atau tidak berhak meminjam.']);
            }

            $peminjaman = Peminjaman::query()
                ->whereKey($idTransaksi)
                ->lockForUpdate()
                ->first();

            if (! $peminjaman instanceof Peminjaman || $peminjaman->id_anggota !== $lockedAnggota->id_anggota) {
                throw new PerpanjanganAntreanDitolakException(['Transaksi peminjaman tidak ditemukan atau tidak sesuai.']);
            }

            $details = DetailPeminjaman::query()
                ->where('id_transaksi', $peminjaman->id_transaksi)
                ->orderBy('id_detail')
                ->lockForUpdate()
                ->get();

            if ($details->isEmpty()) {
                throw new PerpanjanganAntreanDitolakException(['Transaksi peminjaman tidak memiliki detail buku.']);
            }

            // Guard R3: tolak perpanjangan induk jika sudah ada buku yang dikembalikan/ditutup
            $hasClosedDetail = $details->contains(static fn (DetailPeminjaman $d): bool => $d->status_detail !== 'dipinjam');
            if ($hasClosedDetail && $peminjaman->status !== 'dikembalikan') {
                throw new PerpanjanganAntreanDitolakException(['Perpanjangan ditolak karena sebagian buku dalam transaksi ini sudah dikembalikan.']);
            }

            $bukuIds = $details
                ->map(static fn (DetailPeminjaman $d): int => (int) $d->id_buku)
                ->unique()
                ->sort()
                ->values()
                ->all();

            // Kunci koleksi ASC agar serial terhadap LayananAntreanService (menghindari race daftar antrean vs extend)
            Koleksi::query()
                ->whereIn('id_buku', $bukuIds)
                ->orderBy('id_buku')
                ->lockForUpdate()
                ->get();

            $adaAntreanAnggotaLain = DB::table('waiting_list')
                ->whereIn('id_buku', $bukuIds)
                ->where('id_anggota', '!=', $lockedAnggota->id_anggota)
                ->whereIn('status', ['menunggu', 'tersedia'])
                ->lockForUpdate()
                ->exists();

            $tunggakanBelumBayar = (int) DB::table('denda')
                ->join('peminjaman', 'denda.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->where('peminjaman.id_anggota', $lockedAnggota->id_anggota)
                ->where('denda.status_pembayaran', 'belum_bayar')
                ->where('denda.nominal_denda', '>', 0)
                ->sum('denda.nominal_denda');

            $jatuhTempoSaatIni = CarbonImmutable::parse($peminjaman->tanggal_kembali_rencana->toDateString(), $this->kebijakan->zonaWaktu)->startOfDay();

            $hasilKelayakan = $this->evaluator->evaluasiPerpanjangan(
                jenisAnggota: $lockedAnggota->jenis_anggota,
                statusAktif: $lockedAnggota->isAktif(),
                statusTransaksi: $peminjaman->status,
                jumlahExtendSaatIni: (int) $peminjaman->jumlah_extend,
                nominalTunggakanBelumBayar: $tunggakanBelumBayar,
                adaAntreanAnggotaLain: $adaAntreanAnggotaLain,
                jatuhTempoSaatIni: $jatuhTempoSaatIni,
                tanggalSekarang: $sekarang,
            );

            if (! $hasilKelayakan->diizinkan) {
                throw new PerpanjanganAntreanDitolakException($hasilKelayakan->alasan);
            }

            try {
                $jatuhTempoBaru = $this->kalender->hitungJatuhTempoPerpanjangan(
                    jenisAnggota: $lockedAnggota->jenis_anggota,
                    jatuhTempoSaatIni: $jatuhTempoSaatIni,
                    akhirSemesterBaru: $akhirSemesterBaru,
                );
            } catch (InvalidArgumentException $exception) {
                throw new PerpanjanganAntreanDitolakException([$exception->getMessage()]);
            }

            $peminjaman->tanggal_kembali_rencana = Carbon::parse($jatuhTempoBaru->toDateString(), $this->kebijakan->zonaWaktu);
            $peminjaman->jumlah_extend = (int) $peminjaman->jumlah_extend + 1;
            $peminjaman->save();

            if ($sebelumAudit !== null) {
                $sebelumAudit($peminjaman->id_transaksi);
            }

            AuditLog::query()->create([
                'id_anggota' => $lockedAnggota->id_anggota,
                'id_pengguna_internal' => null,
                'aksi' => 'perpanjangan_pinjam',
                'deskripsi' => sprintf(
                    'Perpanjangan %s ke-%d dari %s menjadi %s.',
                    $peminjaman->id_transaksi,
                    (int) $peminjaman->jumlah_extend,
                    $jatuhTempoSaatIni->toDateString(),
                    $jatuhTempoBaru->toDateString(),
                ),
                'timestamp' => $sekarang,
                'ip_address' => $ipAddress,
            ]);

            return new HasilPerpanjangan(
                idTransaksi: $peminjaman->id_transaksi,
                idAnggota: $lockedAnggota->id_anggota,
                tanggalKembaliSebelumnya: $jatuhTempoSaatIni->toDateString(),
                tanggalKembaliBaru: $jatuhTempoBaru->toDateString(),
                jumlahExtend: (int) $peminjaman->jumlah_extend,
            );
        });
    }
}
