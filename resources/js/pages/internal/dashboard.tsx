import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Eye, FileSpreadsheet } from 'lucide-react';
import { PageHeader } from '@/components/simpus/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { dashboard as internalDashboard } from '@/routes/internal';
import { index as imporIndex } from '@/routes/petugas/impor-anggota';

type Ringkasan = {
    anggota_aktif: number;
    koleksi_total: number;
    eksemplar_total: number;
    peminjaman_aktif: number;
};

type Props = {
    ringkasan: Ringkasan;
};

export default function InternalDashboard({ ringkasan }: Props) {
    const { auth } = usePage().props;
    const internal = auth.internal;
    const isReadOnly = Boolean(internal?.permissions.is_read_only);
    const canImport = Boolean(internal?.permissions.can_import_anggota);

    const roleLabel = isReadOnly
        ? 'Pimpinan · Akses baca saja'
        : 'Petugas perpustakaan';

    const metrics = [
        {
            label: 'Anggota aktif',
            value: ringkasan.anggota_aktif,
            note: 'Mahasiswa dan dosen terdaftar',
        },
        {
            label: 'Judul koleksi',
            value: ringkasan.koleksi_total,
            note: 'Koleksi fisik dan digital',
        },
        {
            label: 'Salinan inventaris',
            value: ringkasan.eksemplar_total,
            note: 'Eksemplar berlabel kode inventaris',
        },
        {
            label: 'Peminjaman aktif',
            value: ringkasan.peminjaman_aktif,
            note: 'Transaksi berjalan atau terlambat',
        },
    ];

    return (
        <>
            <Head title="Dashboard Internal" />

            <div className="flex flex-col gap-10">
                <PageHeader
                    title={
                        internal
                            ? internal.nama_lengkap
                                  .replace(/\([^)]*\)/gu, '')
                                  .trim()
                            : 'Portal Internal SiMPus'
                    }
                    description={
                        internal
                            ? `NIP ${internal.nip} · ${roleLabel}`
                            : 'Panel pengelola perpustakaan STMIK-MI'
                    }
                    meta="Portal Pengelolaan Perpustakaan"
                    actions={
                        canImport ? (
                            <Button asChild>
                                <Link href={imporIndex()}>
                                    <FileSpreadsheet data-icon="inline-start" />
                                    Impor data BAAK
                                </Link>
                            </Button>
                        ) : undefined
                    }
                />

                {isReadOnly && (
                    <Alert>
                        <Eye aria-hidden="true" />
                        <AlertTitle>Mode baca saja aktif</AlertTitle>
                        <AlertDescription>
                            Akun pimpinan hanya memiliki hak pemantauan data dan
                            ringkasan layanan. Perubahan data anggota maupun
                            impor BAAK dibatasi untuk petugas perpustakaan.
                        </AlertDescription>
                    </Alert>
                )}

                <section
                    aria-label="Ringkasan layanan perpustakaan"
                    className="grid grid-cols-2 divide-y divide-border border-y border-border lg:grid-cols-4 lg:divide-x lg:divide-y-0"
                >
                    {metrics.map((metric, idx) => (
                        <div
                            key={metric.label}
                            className={
                                idx === 0
                                    ? 'flex flex-col gap-1.5 py-6 pr-6'
                                    : 'flex flex-col gap-1.5 py-6 lg:px-6'
                            }
                        >
                            <span className="text-xs text-muted-foreground">
                                {metric.label}
                            </span>
                            <span className="font-editorial text-4xl font-medium text-foreground tabular-nums">
                                {metric.value}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {metric.note}
                            </span>
                        </div>
                    ))}
                </section>

                {canImport && (
                    <section
                        aria-labelledby="heading-impor-baak"
                        className="flex flex-col items-start justify-between gap-4 border-b border-border pb-6 sm:flex-row sm:items-center"
                    >
                        <div className="flex flex-col gap-1">
                            <h2
                                id="heading-impor-baak"
                                className="font-editorial text-2xl font-medium text-foreground"
                            >
                                Sinkronisasi anggota BAAK
                            </h2>
                            <p className="max-w-xl text-sm text-muted-foreground">
                                Unggah berkas CSV atau XLSX untuk menambahkan
                                dan memperbarui data mahasiswa serta dosen
                                melalui pratinjau atomik.
                            </p>
                        </div>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={imporIndex()}>
                                Buka wizard impor
                                <ArrowRight data-icon="inline-end" />
                            </Link>
                        </Button>
                    </section>
                )}
            </div>
        </>
    );
}

InternalDashboard.layout = {
    breadcrumbs: [
        {
            title: 'Beranda Internal',
            href: internalDashboard(),
        },
    ],
};
