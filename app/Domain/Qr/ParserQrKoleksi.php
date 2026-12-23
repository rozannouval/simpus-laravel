<?php

declare(strict_types=1);

namespace App\Domain\Qr;

final class ParserQrKoleksi
{
    private const MAX_MYSQL_INT = '2147483647';

    public static function parse(string $raw): HasilParseQr
    {
        if ($raw === '') {
            return HasilParseQr::invalid(
                'KOSONG',
                'Kode QR kosong. Pindai label QR resmi SiMPus (SIMPUS:BOOK:<ID>).',
            );
        }

        $lower = strtolower($raw);
        if (
            str_contains($lower, '://')
            || str_starts_with($lower, 'http://')
            || str_starts_with($lower, 'https://')
            || str_starts_with($lower, 'www.')
        ) {
            return HasilParseQr::invalid(
                'URL_DITOLAK',
                'Tautan URL tidak diterima. Pindai label QR resmi SiMPus (SIMPUS:BOOK:<ID>).',
            );
        }

        if (preg_match('/^SIMPUS:BOOK:INV-/i', $raw) === 1) {
            return HasilParseQr::invalid(
                'INVENTARIS_BELUM_AKTIF',
                'Format kode inventaris per salinan belum diaktifkan. Gunakan label QR judul (SIMPUS:BOOK:<ID>).',
            );
        }

        if (preg_match('/^SIMPUS:BOOK:0[0-9]*$/', $raw) === 1) {
            return HasilParseQr::invalid(
                'FORMAT_NOL_AWAL',
                'ID buku pada kode QR tidak boleh bernilai nol atau diawali angka nol.',
            );
        }

        $matches = [];
        if (preg_match('/^SIMPUS:BOOK:([1-9][0-9]*)$/', $raw, $matches) !== 1) {
            return HasilParseQr::invalid(
                'FORMAT_TIDAK_VALID',
                'Format kode QR tidak dikenali. Gunakan format resmi SIMPUS:BOOK:<ID>.',
            );
        }

        $digits = $matches[1];
        if (
            strlen($digits) > strlen(self::MAX_MYSQL_INT)
            || (strlen($digits) === strlen(self::MAX_MYSQL_INT) && strcmp($digits, self::MAX_MYSQL_INT) > 0)
        ) {
            return HasilParseQr::invalid(
                'ID_DI_LUAR_RENTANG',
                'ID buku pada kode QR di luar rentang yang didukung.',
            );
        }

        return HasilParseQr::valid((int) $digits);
    }
}
