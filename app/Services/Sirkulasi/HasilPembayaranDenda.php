<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

final readonly class HasilPembayaranDenda
{
    public function __construct(
        public string $idTransaksi,
        public int $idDenda,
        public bool $sudahLunas,
        public string $idAnggota,
        public int $nominalDenda,
        public string $metodePembayaran,
        public string $tanggalBayar,
        public string $statusPembayaran,
        public string $statusDendaTransaksi,
    ) {}
}
