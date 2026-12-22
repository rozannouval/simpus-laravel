import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { edit } from '@/routes/profile';
import type { ProfilAnggota } from '@/types';

type Props = {
    profil: ProfilAnggota;
};

export default function Profile({ profil }: Props) {
    const jenisLabel = profil.jenis_anggota === 'dosen' ? 'Dosen' : 'Mahasiswa';

    const items = [
        { label: 'ID Anggota', value: profil.id_anggota },
        { label: 'NIM / NIP', value: profil.nim_nip },
        { label: 'Nama lengkap', value: profil.nama_lengkap },
        { label: 'Jenis akun', value: jenisLabel },
        { label: 'Program studi / unit', value: profil.jurusan_prodi ?? '—' },
        { label: 'Email', value: profil.email ?? '—' },
        { label: 'Nomor telepon', value: profil.no_telepon ?? '—' },
        { label: 'Tanggal terdaftar', value: profil.tanggal_daftar ?? '—' },
    ];

    return (
        <>
            <Head title="Profil" />

            <h1 className="sr-only">Profil Anggota</h1>

            <div className="space-y-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        variant="small"
                        title="Profil"
                        description="Data induk keanggotaan berasal dari kampus dan bersifat baca saja."
                    />
                    <Badge
                        variant={
                            profil.status_aktif ? 'default' : 'destructive'
                        }
                    >
                        {profil.status_aktif ? 'Aktif' : 'Nonaktif'}
                    </Badge>
                </div>

                <dl className="divide-y rounded-md border">
                    {items.map((item) => (
                        <div
                            key={item.label}
                            className="grid grid-cols-1 gap-1 px-4 py-3 text-sm sm:grid-cols-3 sm:gap-4"
                        >
                            <dt className="font-medium text-muted-foreground">
                                {item.label}
                            </dt>
                            <dd className="break-words text-foreground sm:col-span-2">
                                {item.value}
                            </dd>
                        </div>
                    ))}
                </dl>

                <p className="text-sm text-muted-foreground">
                    Jika terdapat ketidaksesuaian data, silakan hubungi petugas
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
            title: 'Profil',
            href: edit(),
        },
    ],
};
