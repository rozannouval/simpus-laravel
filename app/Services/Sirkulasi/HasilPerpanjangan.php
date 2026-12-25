<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

final readonly class HasilPerpanjangan
{
    public function __construct(
        public string $idTransaksi,
        public string $idAnggota,
        public string $tanggalKembaliSebelumnya,
        public string $tanggalKembaliBaru,
        public int $jumlahExtend,
    ) {}
}
