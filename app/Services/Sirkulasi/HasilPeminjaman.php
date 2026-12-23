<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

final readonly class HasilPeminjaman
{
    public function __construct(
        public string $idTransaksi,
        public bool $sudahAda,
        public string $idAnggota,
        public string $tanggalPinjam,
        public string $tanggalKembaliRencana,
        public string $metodeDeteksi,
        public ?string $petugasId,
        public int $jumlahBuku,
    ) {}
}
