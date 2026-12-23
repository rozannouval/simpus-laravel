<?php

declare(strict_types=1);

namespace App\Domain\Impor;

final class KontrakImporAnggota
{
    public const MAX_BYTES = 5_242_880;

    public const MAX_ROWS = 5_000;

    /**
     * @var list<string>
     */
    public const HEADER_WAJIB = [
        'nim_nip',
        'nama_lengkap',
        'email',
        'no_telepon',
        'jurusan_prodi',
    ];

    /**
     * Canonical template header columns matching the unified anggota schema.
     *
     * @var list<string>
     */
    public const HEADER_TEMPLATE = [
        'nim_nip',
        'nama_lengkap',
        'email',
        'no_telepon',
        'jenis_anggota',
        'jurusan_prodi',
        'role',
        'status_aktif',
    ];

    /**
     * @var list<string>
     */
    public const HEADER_JENIS_ALIASES = [
        'jenis_anggota',
        'status',
    ];

    /**
     * @var list<string>
     */
    public const HEADER_OPSIONAL = [
        'jenis_anggota',
        'status',
        'role',
        'status_aktif',
    ];

    /**
     * @var list<string>
     */
    public const HEADER_HAK_AKSES_TERLARANG = [
        'peran',
        'is_admin',
        'admin',
        'petugas',
        'hak_akses',
        'akses',
        'level',
    ];

    /**
     * @param  list<string>  $rawHeaders
     * @return list<string>
     */
    public static function validasiHeaders(array $rawHeaders): array
    {
        $errors = [];
        $normalized = array_map(
            static fn (string $h): string => strtolower(trim($h)),
            $rawHeaders,
        );

        $seen = [];
        $allowed = [...self::HEADER_WAJIB, ...self::HEADER_OPSIONAL];

        foreach ($normalized as $index => $header) {
            if ($header === '') {
                $errors[] = 'Kolom ke-'.($index + 1).' memiliki header kosong.';

                continue;
            }

            if (in_array($header, $seen, true)) {
                $errors[] = "Header ganda ditemukan: '{$header}'.";

                continue;
            }

            $seen[] = $header;

            if (in_array($header, self::HEADER_HAK_AKSES_TERLARANG, true)) {
                $errors[] = "Kolom hak akses '{$header}' tidak diizinkan pada impor anggota.";

                continue;
            }

            if (! in_array($header, $allowed, true)) {
                $errors[] = "Kolom tidak dikenal: '{$header}'.";
            }
        }

        foreach (self::HEADER_WAJIB as $required) {
            if (! in_array($required, $seen, true)) {
                $errors[] = "Header wajib tidak ditemukan: '{$required}'.";
            }
        }

        $hasJenis = in_array('jenis_anggota', $seen, true);
        $hasStatus = in_array('status', $seen, true);
        if (! $hasJenis && ! $hasStatus) {
            $errors[] = "Header kategori wajib ditemukan: 'jenis_anggota' (atau 'status').";
        } elseif ($hasJenis && $hasStatus) {
            $errors[] = "Gunakan salah satu header kategori saja: 'jenis_anggota' atau 'status'.";
        }

        return $errors;
    }

    public static function mengandungFormulaBerbahaya(string $value, bool $allowPhonePlus = false): bool
    {
        if ($value === '') {
            return false;
        }

        $first = $value[0];

        if ($first === '=' || $first === '@' || $first === "\t" || $first === "\r") {
            return true;
        }

        if ($first === '+') {
            if ($allowPhonePlus && preg_match('/^\+[0-9]{8,14}$/', $value) === 1) {
                return false;
            }

            return true;
        }

        if ($first === '-') {
            return true;
        }

        return false;
    }

    public static function amankanSelCsv(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $first = $value[0];
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
