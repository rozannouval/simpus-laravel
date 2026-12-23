<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

final readonly class HasilPengembalian
{
    /**
     * @param  list<int>  $bukuDipulihkanKeStok
     * @param  list<array{id_buku: int, id_eksemplar: int, kondisi: string}>  $bukuPerluPerbaikan
     */
    public function __construct(
        public string $idTransaksi,
        public bool $sudahDikembalikan,
        public string $idAnggota,
        public string $petugasKembaliId,
        public string $tanggalKembaliAktual,
        public int $jumlahBuku,
        public int $totalHariTerlambat,
        public int $nominalDenda,
        public string $statusDenda,
        public ?int $idDenda,
        public array $bukuDipulihkanKeStok,
        public array $bukuPerluPerbaikan,
    ) {}
}
