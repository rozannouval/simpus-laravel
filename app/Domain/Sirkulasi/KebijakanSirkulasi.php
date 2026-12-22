<?php

declare(strict_types=1);

namespace App\Domain\Sirkulasi;

final readonly class KebijakanSirkulasi
{
    public function __construct(
        public int $kuotaMahasiswa = 3,
        public int $kuotaDosen = 10,
        public int $durasiPinjamMahasiswaHari = 7,
        public int $durasiPerpanjanganMahasiswaHari = 7,
        public int $maksPerpanjanganMahasiswa = 2,
        public int $tarifDendaPerHariPerBuku = 1000,
        public bool $izinkanPerpanjanganSaatTerlambat = false,
        public string $zonaWaktu = 'Asia/Jakarta',
    ) {}

    public function kuotaUntuk(string $jenisAnggota): int
    {
        return match ($jenisAnggota) {
            'mahasiswa' => $this->kuotaMahasiswa,
            'dosen' => $this->kuotaDosen,
            default => 0,
        };
    }
}
