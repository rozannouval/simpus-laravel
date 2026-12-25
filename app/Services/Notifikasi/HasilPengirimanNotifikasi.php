<?php

declare(strict_types=1);

namespace App\Services\Notifikasi;

final readonly class HasilPengirimanNotifikasi
{
    public function __construct(
        public string $jenis,
        public int $kandidat,
        public int $terkirim,
        public int $dilewatiDuplikat,
        public int $dilewatiTidakLayak,
        public int $gagal,
        public string $tanggalAcuan,
    ) {}
}
