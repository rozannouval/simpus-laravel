<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

final readonly class HasilAntrean
{
    public function __construct(
        public int $idWaitlist,
        public int $idBuku,
        public string $idAnggota,
        public string $status,
        public string $tanggalRequest,
        public bool $sudahAda = false,
        public bool $sudahDibatalkan = false,
        public ?int $penerimaBerikutnyaIdWaitlist = null,
        public ?string $penerimaBerikutnyaIdAnggota = null,
    ) {}
}
