<?php

declare(strict_types=1);

namespace App\Domain\Sirkulasi;

use Carbon\CarbonImmutable;

final readonly class EvaluasiKelayakanPinjam
{
    public function __construct(
        private KebijakanSirkulasi $kebijakan,
        private AturanJenisKoleksi $aturanJenis,
    ) {}

    /**
     * @param  list<array{jenis_koleksi: string, jumlah_eksemplar: int|null, tersedia: int|null}>  $daftarItem
     */
    public function evaluasiPinjam(
        string $jenisAnggota,
        bool $statusAktif,
        int $jumlahPinjamanAktif,
        int $jumlahItemKeranjang,
        int $nominalTunggakanBelumBayar,
        array $daftarItem,
    ): HasilKelayakan {
        $alasan = [];

        if (! $statusAktif) {
            $alasan[] = 'Akun anggota tidak aktif.';
        }

        if ($nominalTunggakanBelumBayar > 0) {
            $alasan[] = 'Masih terdapat tunggakan denda yang belum dibayar.';
        }

        if ($jumlahItemKeranjang <= 0) {
            $alasan[] = 'Keranjang peminjaman kosong.';
        }

        $kuota = $this->kebijakan->kuotaUntuk($jenisAnggota);
        if ($kuota <= 0) {
            $alasan[] = 'Jenis anggota tidak memiliki kuota peminjaman.';
        } elseif ($jumlahPinjamanAktif + $jumlahItemKeranjang > $kuota) {
            $alasan[] = "Jumlah buku melebihi kuota aktif ({$kuota} buku).";
        }

        foreach ($daftarItem as $item) {
            $jenis = $item['jenis_koleksi'];

            if ($this->aturanJenis->adalahDigital($jenis)) {
                $alasan[] = 'Koleksi digital tidak dipinjam secara fisik.';

                continue;
            }

            if ($this->aturanJenis->hanyaBacaDiTempat($jenis)) {
                $alasan[] = "Koleksi jenis {$jenis} hanya dapat dibaca di tempat.";

                continue;
            }

            if (! $this->aturanJenis->bolehDipinjamKeluar($jenis)) {
                $alasan[] = "Jenis koleksi {$jenis} tidak dapat dipinjam keluar.";

                continue;
            }

            $total = $item['jumlah_eksemplar'];
            $tersedia = $item['tersedia'];

            if ($total === null || $tersedia === null || ! $this->aturanJenis->stokFisikValid($total, $tersedia)) {
                $alasan[] = 'Data stok koleksi tidak valid dan memerlukan koreksi petugas.';

                continue;
            }

            if ($tersedia <= 0) {
                $alasan[] = 'Stok koleksi sedang habis.';
            }
        }

        return $alasan === []
            ? HasilKelayakan::izinkan()
            : HasilKelayakan::tolak($alasan);
    }

    public function evaluasiPerpanjangan(
        string $jenisAnggota,
        bool $statusAktif,
        string $statusTransaksi,
        int $jumlahExtendSaatIni,
        int $nominalTunggakanBelumBayar,
        bool $adaAntreanAnggotaLain,
        CarbonImmutable $jatuhTempoSaatIni,
        CarbonImmutable $tanggalSekarang,
    ): HasilKelayakan {
        $alasan = [];

        if (! $statusAktif) {
            $alasan[] = 'Akun anggota tidak aktif.';
        }

        if ($statusTransaksi === 'dikembalikan') {
            $alasan[] = 'Transaksi sudah dikembalikan dan tidak dapat diperpanjang.';
        }

        if ($nominalTunggakanBelumBayar > 0) {
            $alasan[] = 'Perpanjangan diblokir karena masih ada tunggakan denda.';
        }

        if ($adaAntreanAnggotaLain) {
            $alasan[] = 'Perpanjangan diblokir karena buku sedang diantre anggota lain.';
        }

        if ($jenisAnggota === 'mahasiswa' && $jumlahExtendSaatIni >= $this->kebijakan->maksPerpanjanganMahasiswa) {
            $alasan[] = "Perpanjangan maksimal {$this->kebijakan->maksPerpanjanganMahasiswa} kali sudah tercapai.";
        }

        $tenggat = $jatuhTempoSaatIni->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();
        $hariIni = $tanggalSekarang->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();
        $terlambat = $statusTransaksi === 'terlambat' || $hariIni->greaterThan($tenggat);

        if ($terlambat && ! $this->kebijakan->izinkanPerpanjanganSaatTerlambat) {
            $alasan[] = 'Pinjaman yang sudah melewati jatuh tempo tidak dapat diperpanjang.';
        }

        return $alasan === []
            ? HasilKelayakan::izinkan()
            : HasilKelayakan::tolak($alasan);
    }
}
