<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Notifikasi\HasilPengirimanNotifikasi;
use App\Services\Notifikasi\LayananNotifikasiSimulasiService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class KirimNotifikasiSimulasiCommand extends Command
{
    protected $signature = 'simpus:kirim-notifikasi
        {--jenis=semua : Jenis notifikasi (semua|pengingat_h3|terlambat|denda|buku_tersedia|koleksi_baru)}
        {--tanggal= : Tanggal acuan YYYY-MM-DD (Asia/Jakarta)}';

    protected $description = 'Mengirim notifikasi SiMPus melalui kanal simulasi lokal dengan deduplikasi audit_log (pra-D07).';

    public function handle(LayananNotifikasiSimulasiService $service): int
    {
        $jenis = strtolower(trim((string) $this->option('jenis')));
        $jenisDiizinkan = ['semua', ...LayananNotifikasiSimulasiService::SEMUA_JENIS];

        if (! in_array($jenis, $jenisDiizinkan, true)) {
            $this->error("Opsi --jenis [{$jenis}] tidak valid. Pilihan: ".implode(', ', $jenisDiizinkan).'.');

            return self::FAILURE;
        }

        $zonaWaktu = (string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta');
        $rawTanggal = $this->option('tanggal');
        $waktuAcuan = null;

        if ($rawTanggal !== null && trim((string) $rawTanggal) !== '') {
            $tanggalStr = trim((string) $rawTanggal);
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $tanggalStr, $zonaWaktu);
            if (! $parsed instanceof CarbonImmutable || $parsed->toDateString() !== $tanggalStr) {
                $this->error("Opsi --tanggal [{$tanggalStr}] harus berformat YYYY-MM-DD yang valid.");

                return self::FAILURE;
            }
            $waktuAcuan = $parsed->setTime(7, 0, 0);
        }

        /** @var list<HasilPengirimanNotifikasi> $hasilList */
        $hasilList = match ($jenis) {
            LayananNotifikasiSimulasiService::JENIS_PENGINGAT_H3 => [$service->kirimPengingatH3($waktuAcuan)],
            LayananNotifikasiSimulasiService::JENIS_TERLAMBAT => [$service->kirimNotifikasiTerlambat($waktuAcuan)],
            LayananNotifikasiSimulasiService::JENIS_DENDA => [$service->kirimNotifikasiDenda($waktuAcuan)],
            LayananNotifikasiSimulasiService::JENIS_BUKU_TERSEDIA => [$service->kirimNotifikasiBukuTersedia($waktuAcuan)],
            LayananNotifikasiSimulasiService::JENIS_KOLEKSI_BARU => [$service->kirimNotifikasiKoleksiBaru($waktuAcuan)],
            default => array_values($service->jalankanSemuaTerjadwal($waktuAcuan)),
        };

        $rows = [];
        $adaGagal = false;

        foreach ($hasilList as $hasil) {
            if ($hasil->gagal > 0) {
                $adaGagal = true;
            }

            $rows[] = [
                $hasil->jenis,
                $hasil->tanggalAcuan,
                $hasil->kandidat,
                $hasil->terkirim,
                $hasil->dilewatiDuplikat,
                $hasil->dilewatiTidakLayak,
                $hasil->gagal,
            ];
        }

        $this->table(
            ['Jenis', 'Tanggal', 'Kandidat', 'Terkirim', 'Duplikat', 'Tidak Layak', 'Gagal'],
            $rows,
        );

        return $adaGagal ? self::FAILURE : self::SUCCESS;
    }
}
