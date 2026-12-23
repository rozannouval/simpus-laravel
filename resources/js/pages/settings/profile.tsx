import { Head } from '@inertiajs/react';
import { StatusBadge } from '@/components/simpus/status-badge';
import { edit } from '@/routes/profile';
import type { ProfilAnggota } from '@/types';

type Props = {
    profil: ProfilAnggota;
};

export default function Profile({ profil }: Props) {
    const jenisLabel =
        profil.jenis_anggota === 'dosen'
            ? 'Dosen'
            : profil.jenis_anggota === 'pegawai'
              ? 'Pegawai'
              : 'Mahasiswa';
    const roleLabel =
        profil.role === 'pimpinan'
            ? 'Pimpinan'
            : profil.role === 'petugas'
              ? 'Petugas'
              : 'Anggota';

    const items = [
        { label: 'ID Anggota', value: profil.id_anggota, mono: true },
        { label: 'NIM / NIP', value: profil.nim_nip, mono: true },
        { label: 'Nama lengkap', value: profil.nama_lengkap, mono: false },
        { label: 'Jenis akun', value: jenisLabel, mono: false },
        { label: 'Hak akses (role)', value: roleLabel, mono: false },
        {
            label: 'Program studi / unit',
            value: profil.jurusan_prodi ?? '—',
            mono: false,
        },
        { label: 'Email', value: profil.email ?? '—', mono: false },
        {
            label: 'Nomor telepon',
            value: profil.no_telepon ?? '—',
            mono: true,
        },
        {
            label: 'Tanggal terdaftar',
            value: profil.tanggal_daftar ?? '—',
            mono: true,
        },
    ];

    return (
        <>
            <Head title="Profil saya" />

            <div className="flex flex-col gap-6">
                <div className="flex items-start justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <h2 className="font-editorial text-2xl font-medium text-foreground">
                            Profil saya
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Data induk keanggotaan berasal dari kampus dan
                            bersifat baca saja.
                        </p>
                    </div>
                    <StatusBadge
                        variant={profil.status_aktif ? 'available' : 'danger'}
                        label={profil.status_aktif ? 'Aktif' : 'Nonaktif'}
                    />
                </div>

                <dl className="divide-y divide-border border-y border-border">
                    {items.map((item) => (
                        <div
                            key={item.label}
                            className="grid grid-cols-1 gap-1 py-3.5 text-sm sm:grid-cols-3 sm:gap-4"
                        >
                            <dt className="text-muted-foreground">
                                {item.label}
                            </dt>
                            <dd
                                className={
                                    item.mono
                                        ? 'font-mono break-words text-foreground tabular-nums sm:col-span-2'
                                        : 'break-words text-foreground sm:col-span-2'
                                }
                            >
                                {item.value}
                            </dd>
                        </div>
                    ))}
                </dl>

                <p className="text-xs leading-relaxed text-muted-foreground">
                    Jika terdapat ketidaksesuaian data, hubungi petugas
                    perpustakaan untuk pengajuan koreksi melalui data resmi
                    kampus.
                </p>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profil saya',
            href: edit(),
        },
    ],
};
