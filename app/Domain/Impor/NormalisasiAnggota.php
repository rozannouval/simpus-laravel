<?php

declare(strict_types=1);

namespace App\Domain\Impor;

final class NormalisasiAnggota
{
    /**
     * @param  array<string, string>  $rawRow
     * @return array{
     *     valid: true,
     *     data: array{
     *         row_number: int,
     *         nim_nip: string,
     *         nama_lengkap: string,
     *         email: string,
     *         no_telepon: string,
     *         jenis_anggota: string,
     *         jurusan_prodi: string,
     *         role: string|null,
     *         status_aktif: bool|null
     *     }
     * }|array{
     *     valid: false,
     *     error: array{
     *         row_number: int,
     *         nim_nip_mentah: string,
     *         email_mentah: string,
     *         alasan: list<string>
     *     }
     * }
     */
    public function proses(int $rowNumber, array $rawRow, bool $mengandungFormulaXml = false): array
    {
        $alasan = [];

        $nimRaw = trim($rawRow['nim_nip'] ?? '');
        $namaRaw = trim($rawRow['nama_lengkap'] ?? '');
        $emailRaw = trim($rawRow['email'] ?? '');
        $teleponRaw = trim($rawRow['no_telepon'] ?? '');
        $statusRaw = trim($rawRow['jenis_anggota'] ?? $rawRow['status'] ?? '');
        $prodiRaw = trim($rawRow['jurusan_prodi'] ?? '');
        $roleRaw = trim($rawRow['role'] ?? '');
        $statusAktifRaw = trim($rawRow['status_aktif'] ?? '');

        if ($mengandungFormulaXml) {
            $alasan[] = 'Baris mengandung formula spreadsheet yang tidak diizinkan.';
        }

        // nim_nip
        if ($nimRaw === '') {
            $alasan[] = 'nim_nip wajib diisi.';
        } elseif (KontrakImporAnggota::mengandungFormulaBerbahaya($nimRaw)) {
            $alasan[] = 'nim_nip mengandung formula berbahaya.';
        } elseif (preg_match('/^[0-9]+(\.[0-9]+)?[eE][+-]?[0-9]+$/', $nimRaw) === 1) {
            $alasan[] = 'nim_nip terdeteksi dalam notasi ilmiah; format kolom sebagai teks.';
        } elseif (mb_strlen($nimRaw) > 20) {
            $alasan[] = 'nim_nip maksimal 20 karakter.';
        } elseif (preg_match('/^[A-Za-z0-9._-]+$/', $nimRaw) !== 1) {
            $alasan[] = 'nim_nip memuat karakter yang tidak diizinkan.';
        }

        // nama_lengkap
        if ($namaRaw === '') {
            $alasan[] = 'nama_lengkap wajib diisi.';
        } elseif (KontrakImporAnggota::mengandungFormulaBerbahaya($namaRaw)) {
            $alasan[] = 'nama_lengkap mengandung formula berbahaya.';
        } elseif (mb_strlen($namaRaw) > 100) {
            $alasan[] = 'nama_lengkap maksimal 100 karakter.';
        }

        // email
        $emailNorm = strtolower($emailRaw);
        if ($emailRaw === '') {
            $alasan[] = 'email wajib diisi.';
        } elseif (KontrakImporAnggota::mengandungFormulaBerbahaya($emailRaw)) {
            $alasan[] = 'email mengandung formula berbahaya.';
        } elseif (mb_strlen($emailNorm) > 100) {
            $alasan[] = 'email maksimal 100 karakter.';
        } elseif (filter_var($emailNorm, FILTER_VALIDATE_EMAIL) === false) {
            $alasan[] = 'Format email tidak valid.';
        }

        // no_telepon
        $teleponNorm = str_replace([' ', '-', '(', ')'], '', $teleponRaw);
        if ($teleponRaw === '') {
            $alasan[] = 'no_telepon wajib diisi.';
        } elseif (KontrakImporAnggota::mengandungFormulaBerbahaya($teleponNorm, allowPhonePlus: true)) {
            $alasan[] = 'no_telepon mengandung formula berbahaya.';
        } elseif (mb_strlen($teleponNorm) < 8 || mb_strlen($teleponNorm) > 15) {
            $alasan[] = 'no_telepon harus terdiri dari 8 sampai 15 karakter setelah normalisasi.';
        } elseif (preg_match('/^(\+[0-9]{8,14}|0[0-9]{7,14})$/', $teleponNorm) !== 1) {
            $alasan[] = 'no_telepon harus diawali 0 atau + dan hanya berisi angka.';
        }

        // jenis_anggota (atau alias lama: status)
        $statusLower = strtolower($statusRaw);
        $jenisAnggota = match ($statusLower) {
            'mahasiswa' => 'mahasiswa',
            'dosen' => 'dosen',
            'pegawai' => 'pegawai',
            default => '',
        };
        if ($jenisAnggota === '') {
            $alasan[] = "jenis_anggota harus 'mahasiswa', 'dosen', atau 'pegawai'.";
        }

        // jurusan_prodi (wajib untuk mahasiswa/dosen, opsional untuk pegawai)
        if ($prodiRaw === '' && $jenisAnggota !== 'pegawai') {
            $alasan[] = 'jurusan_prodi wajib diisi untuk mahasiswa dan dosen.';
        } elseif ($prodiRaw !== '' && KontrakImporAnggota::mengandungFormulaBerbahaya($prodiRaw)) {
            $alasan[] = 'jurusan_prodi mengandung formula berbahaya.';
        } elseif (mb_strlen($prodiRaw) > 50) {
            $alasan[] = 'jurusan_prodi maksimal 50 karakter.';
        }

        // role (opsional): kosong dipertahankan/default 'anggota'; pemberian petugas/pimpinan lewat impor DITOLAK
        $role = null;
        if ($roleRaw !== '') {
            if (KontrakImporAnggota::mengandungFormulaBerbahaya($roleRaw)) {
                $alasan[] = 'role mengandung formula berbahaya.';
            } else {
                $roleLower = strtolower($roleRaw);
                if ($roleLower === 'anggota') {
                    $role = 'anggota';
                } elseif (in_array($roleLower, ['petugas', 'pimpinan'], true)) {
                    $alasan[] = "Pemberian role '{$roleLower}' tidak diizinkan melalui impor anggota BAAK; gunakan alur penetapan kewenangan internal.";
                } else {
                    $alasan[] = "role '{$roleRaw}' tidak valid. Kosongkan kolom role atau isi 'anggota'.";
                }
            }
        }

        // status_aktif (opsional)
        $statusAktif = null;
        if ($statusAktifRaw !== '') {
            $statusAktifLower = strtolower($statusAktifRaw);
            if ($statusAktifLower === 'aktif') {
                $statusAktif = true;
            } elseif ($statusAktifLower === 'nonaktif') {
                $statusAktif = false;
            } else {
                $alasan[] = "status_aktif hanya boleh 'aktif', 'nonaktif', atau kosong.";
            }
        }

        if ($alasan !== []) {
            return [
                'valid' => false,
                'error' => [
                    'row_number' => $rowNumber,
                    'nim_nip_mentah' => $nimRaw,
                    'email_mentah' => $emailRaw,
                    'alasan' => $alasan,
                ],
            ];
        }

        return [
            'valid' => true,
            'data' => [
                'row_number' => $rowNumber,
                'nim_nip' => $nimRaw,
                'nama_lengkap' => $namaRaw,
                'email' => $emailNorm,
                'no_telepon' => $teleponNorm,
                'jenis_anggota' => $jenisAnggota,
                'jurusan_prodi' => $prodiRaw,
                'role' => $role,
                'status_aktif' => $statusAktif,
            ],
        ];
    }
}
