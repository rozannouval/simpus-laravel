<?php

declare(strict_types=1);

namespace App\Domain\Sirkulasi;

use Carbon\CarbonImmutable;

final readonly class KalkulatorDenda
{
    public function __construct(
        private KebijakanSirkulasi $kebijakan,
    ) {}

    public function hitungHariTerlambat(
        CarbonImmutable $jatuhTempo,
        CarbonImmutable $tanggalKembaliAktual,
    ): int {
        $tenggat = $jatuhTempo->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();
        $kembali = $tanggalKembaliAktual->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();

        if ($kembali->lessThanOrEqualTo($tenggat)) {
            return 0;
        }

        return (int) $tenggat->diffInDays($kembali);
    }

    /**
     * @param  list<CarbonImmutable>  $tanggalKembaliPerBuku
     * @return array{hari_per_buku: list<int>, total_hari: int, nominal: int}
     */
    public function hitung(
        string $jenisAnggota,
        CarbonImmutable $jatuhTempo,
        array $tanggalKembaliPerBuku,
    ): array {
        $hariPerBuku = array_map(
            fn (CarbonImmutable $tanggalKembali): int => $this->hitungHariTerlambat($jatuhTempo, $tanggalKembali),
            $tanggalKembaliPerBuku,
        );

        $totalHari = array_sum($hariPerBuku);
        $nominal = $jenisAnggota === 'dosen'
            ? 0
            : $totalHari * $this->kebijakan->tarifDendaPerHariPerBuku;

        return [
            'hari_per_buku' => $hariPerBuku,
            'total_hari' => $totalHari,
            'nominal' => $nominal,
        ];
    }
}
