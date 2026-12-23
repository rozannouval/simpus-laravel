<?php

declare(strict_types=1);

namespace App\Domain\Impor;

final class KlasifikasiPratinjauAnggota
{
    /**
     * @param  list<array{
     *     nim_nip: string,
     *     nama_lengkap: string,
     *     email: string|null,
     *     no_telepon: string|null,
     *     jenis_anggota: string,
     *     jurusan_prodi: string|null,
     *     role?: string,
     *     status_aktif: bool
     * }>  $existingMembers
     * @return array{
     *     baru: list<array<string, mixed>>,
     *     berubah: list<array<string, mixed>>,
     *     tetap: list<array<string, mixed>>,
     *     bermasalah: list<array{row_number: int, nim_nip_mentah: string, email_mentah: string, alasan: list<string>}>,
     *     ringkasan: array{baru: int, berubah: int, tetap: int, bermasalah: int, total: int}
     * }
     */
    public function klasifikasikan(HasilParseImpor $hasil, array $existingMembers = []): array
    {
        $byNim = [];
        $emailOwner = [];

        foreach ($existingMembers as $member) {
            $byNim[$member['nim_nip']] = $member;
            if ($member['email'] !== null && $member['email'] !== '') {
                $emailOwner[strtolower($member['email'])] = $member['nim_nip'];
            }
        }

        $baru = [];
        $berubah = [];
        $tetap = [];
        $bermasalah = $hasil->barisBermasalah;

        foreach ($hasil->barisValid as $row) {
            $nim = $row['nim_nip'];
            $email = $row['email'];
            $rowRole = $row['role'] ?? null;

            if (isset($emailOwner[$email]) && $emailOwner[$email] !== $nim) {
                $bermasalah[] = [
                    'row_number' => $row['row_number'],
                    'nim_nip_mentah' => $nim,
                    'email_mentah' => $email,
                    'alasan' => ["Email '{$email}' sudah dipakai oleh NIM/NIP '{$emailOwner[$email]}'."],
                ];

                continue;
            }

            if (! isset($byNim[$nim])) {
                $baru[] = [
                    'row_number' => $row['row_number'],
                    'kategori' => 'baru',
                    'nim_nip' => $nim,
                    'nama_lengkap' => $row['nama_lengkap'],
                    'email' => $email,
                    'no_telepon' => $row['no_telepon'],
                    'jenis_anggota' => $row['jenis_anggota'],
                    'jurusan_prodi' => $row['jurusan_prodi'],
                    'role' => 'anggota',
                    'status_aktif' => $row['status_aktif'] ?? true,
                    'perubahan' => [],
                ];

                continue;
            }

            $existing = $byNim[$nim];
            $existingRole = $existing['role'] ?? 'anggota';

            if ($rowRole !== null && $rowRole !== $existingRole) {
                $bermasalah[] = [
                    'row_number' => $row['row_number'],
                    'nim_nip_mentah' => $nim,
                    'email_mentah' => $email,
                    'alasan' => ["Perubahan role dari '{$existingRole}' menjadi '{$rowRole}' tidak diizinkan melalui impor anggota BAAK."],
                ];

                continue;
            }

            $perubahan = [];

            foreach (['nama_lengkap', 'email', 'no_telepon', 'jenis_anggota', 'jurusan_prodi'] as $field) {
                $lama = (string) ($existing[$field] ?? '');
                $nilaiBaru = (string) $row[$field];
                if ($lama !== $nilaiBaru) {
                    $perubahan[] = [
                        'bidang' => $field,
                        'lama' => $lama,
                        'baru' => $nilaiBaru,
                    ];
                }
            }

            if ($row['status_aktif'] !== null && $existing['status_aktif'] !== $row['status_aktif']) {
                $perubahan[] = [
                    'bidang' => 'status_aktif',
                    'lama' => $existing['status_aktif'] ? 'aktif' : 'nonaktif',
                    'baru' => $row['status_aktif'] ? 'aktif' : 'nonaktif',
                ];
            }

            if ($perubahan !== []) {
                $berubah[] = [
                    'row_number' => $row['row_number'],
                    'kategori' => 'berubah',
                    'nim_nip' => $nim,
                    'nama_lengkap' => $row['nama_lengkap'],
                    'email' => $email,
                    'no_telepon' => $row['no_telepon'],
                    'jenis_anggota' => $row['jenis_anggota'],
                    'jurusan_prodi' => $row['jurusan_prodi'],
                    'role' => $existingRole,
                    'status_aktif' => $row['status_aktif'] ?? $existing['status_aktif'],
                    'perubahan' => $perubahan,
                ];
            } else {
                $tetap[] = [
                    'row_number' => $row['row_number'],
                    'kategori' => 'tetap',
                    'nim_nip' => $nim,
                    'nama_lengkap' => $row['nama_lengkap'],
                    'email' => $email,
                    'no_telepon' => $row['no_telepon'],
                    'jenis_anggota' => $row['jenis_anggota'],
                    'jurusan_prodi' => $row['jurusan_prodi'],
                    'role' => $existingRole,
                    'status_aktif' => $existing['status_aktif'],
                    'perubahan' => [],
                ];
            }
        }

        usort($bermasalah, static fn (array $a, array $b): int => $a['row_number'] <=> $b['row_number']);

        return [
            'baru' => $baru,
            'berubah' => $berubah,
            'tetap' => $tetap,
            'bermasalah' => $bermasalah,
            'ringkasan' => [
                'baru' => count($baru),
                'berubah' => count($berubah),
                'tetap' => count($tetap),
                'bermasalah' => count($bermasalah),
                'total' => count($baru) + count($berubah) + count($tetap) + count($bermasalah),
            ],
        ];
    }
}
