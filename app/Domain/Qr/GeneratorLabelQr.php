<?php

declare(strict_types=1);

namespace App\Domain\Qr;

use App\Models\Koleksi;

final class GeneratorLabelQr
{
    /**
     * @return array{
     *     id_buku: int,
     *     kode_qr: string,
     *     judul: string,
     *     pengarang: string,
     *     isbn: string|null,
     *     lokasi_rak: string|null,
     *     jenis_koleksi: string,
     *     jenis_label: string
     * }
     */
    public static function untukKoleksi(Koleksi $koleksi): array
    {
        return [
            'id_buku' => $koleksi->id_buku,
            'kode_qr' => $koleksi->kodeQr(),
            'judul' => $koleksi->judul,
            'pengarang' => $koleksi->pengarang ?? 'Anonim',
            'isbn' => $koleksi->isbn,
            'lokasi_rak' => $koleksi->lokasi_rak,
            'jenis_koleksi' => $koleksi->jenis_koleksi,
            'jenis_label' => Koleksi::JENIS_LABELS[$koleksi->jenis_koleksi] ?? $koleksi->jenis_koleksi,
        ];
    }
}
