<?php

declare(strict_types=1);

namespace App\Domain\Impor;

final readonly class HasilParseImpor
{
    /**
     * @param  list<array{
     *     row_number: int,
     *     nim_nip: string,
     *     nama_lengkap: string,
     *     email: string,
     *     no_telepon: string,
     *     jenis_anggota: string,
     *     jurusan_prodi: string,
     *     role?: string|null,
     *     status_aktif: bool|null
     * }>  $barisValid
     * @param  list<array{
     *     row_number: int,
     *     nim_nip_mentah: string,
     *     email_mentah: string,
     *     alasan: list<string>
     * }>  $barisBermasalah
     * @param  list<string>  $kesalahanFile
     */
    public function __construct(
        public array $barisValid,
        public array $barisBermasalah,
        public array $kesalahanFile,
        public int $totalBarisSumber,
    ) {}

    public function adalahValid(): bool
    {
        return $this->kesalahanFile === []
            && $this->barisBermasalah === []
            && $this->totalBarisSumber > 0;
    }
}
