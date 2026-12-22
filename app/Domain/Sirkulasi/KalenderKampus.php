<?php

declare(strict_types=1);

namespace App\Domain\Sirkulasi;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final readonly class KalenderKampus
{
    public function __construct(
        private KebijakanSirkulasi $kebijakan,
    ) {}

    public function hitungJatuhTempo(
        string $jenisAnggota,
        CarbonImmutable $tanggalPinjam,
        ?CarbonImmutable $akhirSemester = null,
    ): CarbonImmutable {
        $mulai = $tanggalPinjam->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();

        if ($jenisAnggota === 'mahasiswa') {
            return $mulai->addDays($this->kebijakan->durasiPinjamMahasiswaHari);
        }

        if ($jenisAnggota === 'dosen') {
            if ($akhirSemester === null) {
                throw new InvalidArgumentException('Tanggal akhir semester wajib ditentukan untuk peminjaman dosen (keputusan D04).');
            }

            $batas = $akhirSemester->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();

            if ($batas->lessThan($mulai)) {
                throw new InvalidArgumentException('Tanggal akhir semester tidak boleh lebih awal dari tanggal pinjam.');
            }

            return $batas;
        }

        throw new InvalidArgumentException("Jenis anggota tidak dikenal: {$jenisAnggota}");
    }

    public function hitungJatuhTempoPerpanjangan(
        string $jenisAnggota,
        CarbonImmutable $jatuhTempoSaatIni,
        ?CarbonImmutable $akhirSemesterBaru = null,
    ): CarbonImmutable {
        $tenggat = $jatuhTempoSaatIni->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();

        if ($jenisAnggota === 'mahasiswa') {
            return $tenggat->addDays($this->kebijakan->durasiPerpanjanganMahasiswaHari);
        }

        if ($jenisAnggota === 'dosen') {
            if ($akhirSemesterBaru === null) {
                throw new InvalidArgumentException('Tanggal perpanjangan akhir semester wajib ditentukan untuk dosen (keputusan D04).');
            }

            $batas = $akhirSemesterBaru->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();

            if ($batas->lessThanOrEqualTo($tenggat)) {
                throw new InvalidArgumentException('Tanggal perpanjangan dosen harus setelah jatuh tempo saat ini.');
            }

            return $batas;
        }

        throw new InvalidArgumentException("Jenis anggota tidak dikenal: {$jenisAnggota}");
    }
}
