<?php

declare(strict_types=1);

namespace App\Domain\Sirkulasi;

final class AturanJenisKoleksi
{
    /**
     * @var list<string>
     */
    private const BOLEH_PINJAM_KELUAR = ['buku_komputer', 'buku_umum'];

    /**
     * @var list<string>
     */
    private const HANYA_BACA_DI_TEMPAT = ['majalah', 'jurnal', 'referensi'];

    public function bolehDipinjamKeluar(string $jenisKoleksi): bool
    {
        return in_array($jenisKoleksi, self::BOLEH_PINJAM_KELUAR, true);
    }

    public function hanyaBacaDiTempat(string $jenisKoleksi): bool
    {
        return in_array($jenisKoleksi, self::HANYA_BACA_DI_TEMPAT, true);
    }

    public function adalahDigital(string $jenisKoleksi): bool
    {
        return $jenisKoleksi === 'buku_digital';
    }

    public function stokFisikValid(int $jumlahEksemplar, int $tersedia): bool
    {
        return $jumlahEksemplar >= 0
            && $tersedia >= 0
            && $tersedia <= $jumlahEksemplar;
    }
}
