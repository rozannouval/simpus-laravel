import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowLeftRight,
    BookOpen,
    Clock3,
    Download,
    MapPin,
    QrCode,
} from 'lucide-react';
import { useState } from 'react';
import { BookCover } from '@/components/simpus/book-cover';
import { PageHeader } from '@/components/simpus/page-header';
import {
    getJenisKoleksiLabel,
    getKoleksiStatusInfo,
    StatusBadge,
} from '@/components/simpus/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { index as katalogIndex } from '@/routes/katalog';
import { index as sirkulasiIndex } from '@/routes/petugas/sirkulasi';
import { index as pindaiIndex } from '@/routes/pindai';
import { index as pinjamanIndex } from '@/routes/pinjaman';
import { store as antreanStore } from '@/routes/pinjaman/antrean';
import type { KoleksiItem } from '@/types/katalog';

type AksesDigital = {
    tersedia_berkas: boolean;
    boleh_baca: boolean;
    boleh_unduh: boolean;
    batas_unduh_harian: number | null;
    sisa_unduh_harian: number | null;
    catatan_lisensi: string;
};

type Props = {
    isSyntheticDemo: boolean;
    item: KoleksiItem;
    antreanSaya?: {
        id_waitlist: number;
        status: string;
        tanggal_request: string | null;
    } | null;
    aksesDigital?: AksesDigital | null;
    backUrl: string;
};

export default function KatalogShow({
    isSyntheticDemo,
    item,
    antreanSaya = null,
    aksesDigital = null,
    backUrl,
}: Props) {
    const { auth, errors } = usePage().props as {
        auth?: {
            user?: {
                permissions?: {
                    can_borrow?: boolean;
                    is_petugas?: boolean;
                };
            } | null;
        };
        errors?: Record<string, string | undefined>;
    };
    const [joiningWaitlist, setJoiningWaitlist] = useState(false);

    const canBorrow = Boolean(auth?.user?.permissions?.can_borrow);
    const isPetugas = Boolean(auth?.user?.permissions?.is_petugas);
    const status = getKoleksiStatusInfo(item);
    const isDigital = item.jenis_koleksi === 'buku_digital';
    const isReadingRoomOnly =
        item.jenis_koleksi === 'referensi' ||
        item.jenis_koleksi === 'jurnal' ||
        item.jenis_koleksi === 'majalah';
    const isOutOfStock = !isDigital && !isReadingRoomOnly && item.tersedia <= 0;

    const handleJoinWaitlist = () => {
        setJoiningWaitlist(true);
        router.post(
            antreanStore.url(),
            { id_buku: item.id_buku },
            {
                preserveScroll: true,
                onFinish: () => setJoiningWaitlist(false),
            },
        );
    };

    return (
        <>
            <Head title={item.judul} />

            <div className="flex flex-col gap-7">
                <Link
                    href={backUrl}
                    className="inline-flex w-fit items-center gap-1.5 rounded text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Kembali ke katalog
                </Link>

                <div className="grid grid-cols-1 gap-8 md:grid-cols-12">
                    <div className="flex flex-col items-center gap-4 md:col-span-4 md:items-start">
                        <BookCover
                            judul={item.judul}
                            pengarang={item.pengarang}
                            jenis={item.jenis_koleksi}
                            lokasiRak={item.lokasi_rak}
                            coverImage={item.cover_image}
                            size="lg"
                            className="w-48 sm:w-56 md:w-full md:max-w-[260px]"
                        />

                        {isSyntheticDemo && (
                            <span className="text-xs text-muted-foreground">
                                Koleksi contoh pengembangan
                            </span>
                        )}
                    </div>

                    <div className="flex min-w-0 flex-col gap-6 md:col-span-8">
                        <PageHeader
                            title={item.judul}
                            description={`${item.pengarang}${item.tahun_terbit ? ` · ${item.tahun_terbit}` : ''}`}
                            actions={
                                <div className="flex shrink-0 items-center gap-2 whitespace-nowrap">
                                    <StatusBadge
                                        variant={status.variant}
                                        label={status.label}
                                    />
                                    <span className="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                                        {status.stockText}
                                    </span>
                                </div>
                            }
                        />

                        <dl className="divide-y divide-border border-y border-border text-sm">
                            <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                <dt className="text-muted-foreground">
                                    Jenis koleksi
                                </dt>
                                <dd className="font-medium text-foreground sm:col-span-2">
                                    {getJenisKoleksiLabel(item.jenis_koleksi)}
                                </dd>
                            </div>
                            <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                <dt className="text-muted-foreground">
                                    Kategori
                                </dt>
                                <dd className="text-foreground sm:col-span-2">
                                    {item.kategori ?? '—'}
                                </dd>
                            </div>
                            <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                <dt className="text-muted-foreground">
                                    Lokasi rak
                                </dt>
                                <dd className="inline-flex items-center gap-1.5 font-medium text-foreground tabular-nums sm:col-span-2">
                                    <MapPin
                                        className="size-4 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    {item.lokasi_rak ?? 'Akses digital'}
                                </dd>
                            </div>
                            <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                <dt className="text-muted-foreground">ISBN</dt>
                                <dd className="text-foreground tabular-nums sm:col-span-2">
                                    {item.isbn ?? '—'}
                                </dd>
                            </div>
                            <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                <dt className="text-muted-foreground">
                                    Penerbit
                                </dt>
                                <dd className="text-foreground sm:col-span-2">
                                    {item.penerbit ?? '—'}
                                </dd>
                            </div>
                        </dl>

                        {item.sinopsis && (
                            <section
                                aria-labelledby="heading-sinopsis"
                                className="flex flex-col gap-2"
                            >
                                <h2
                                    id="heading-sinopsis"
                                    className="font-display text-lg font-semibold text-foreground"
                                >
                                    Sinopsis
                                </h2>
                                <p className="text-base leading-relaxed text-muted-foreground">
                                    {item.sinopsis}
                                </p>
                            </section>
                        )}

                        {isDigital ? (
                            <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4">
                                <div className="flex items-start gap-2.5">
                                    <Download
                                        className="mt-0.5 size-4 shrink-0 text-primary"
                                        aria-hidden="true"
                                    />
                                    <div className="flex flex-col gap-0.5">
                                        <span className="text-sm font-semibold text-foreground">
                                            Akses koleksi digital
                                        </span>
                                        <p className="text-xs leading-relaxed text-muted-foreground">
                                            {aksesDigital?.catatan_lisensi ??
                                                'Buku elektronik tidak mengurangi stok fisik dan dilindungi otorisasi akun kampus.'}
                                            {aksesDigital &&
                                                aksesDigital.batas_unduh_harian !==
                                                    null && (
                                                    <>
                                                        {' '}
                                                        Sisa unduhan hari ini:{' '}
                                                        <strong className="text-foreground tabular-nums">
                                                            {
                                                                aksesDigital.sisa_unduh_harian
                                                            }
                                                            /
                                                            {
                                                                aksesDigital.batas_unduh_harian
                                                            }
                                                        </strong>
                                                        .
                                                    </>
                                                )}
                                        </p>
                                    </div>
                                </div>

                                {aksesDigital?.tersedia_berkas ? (
                                    <div className="flex flex-wrap gap-2">
                                        {aksesDigital.boleh_baca && (
                                            <Button
                                                variant="secondary"
                                                size="sm"
                                                asChild
                                            >
                                                <a
                                                    href={`/katalog/${item.id_buku}/baca`}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                >
                                                    <BookOpen data-icon="inline-start" />
                                                    Baca daring
                                                </a>
                                            </Button>
                                        )}
                                        {aksesDigital.boleh_unduh && (
                                            <Button size="sm" asChild>
                                                <a
                                                    href={`/katalog/${item.id_buku}/unduh`}
                                                >
                                                    <Download data-icon="inline-start" />
                                                    Unduh PDF
                                                </a>
                                            </Button>
                                        )}
                                    </div>
                                ) : (
                                    <p className="text-xs text-muted-foreground">
                                        Berkas PDF terlindungi belum tersedia
                                        untuk judul ini.
                                    </p>
                                )}
                            </div>
                        ) : isReadingRoomOnly ? (
                            <Alert>
                                <BookOpen aria-hidden="true" />
                                <AlertTitle>Hanya baca di tempat</AlertTitle>
                                <AlertDescription>
                                    Koleksi ini tidak dapat dipinjam keluar.
                                    Silakan baca di ruang baca perpustakaan pada
                                    rak {item.lokasi_rak ?? 'terkait'}.
                                </AlertDescription>
                            </Alert>
                        ) : isOutOfStock ? (
                            <div className="flex flex-col gap-3 rounded-xl border border-status-warning-border bg-warning p-4 text-warning-foreground">
                                <div className="flex items-start gap-2.5">
                                    <Clock3
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <div className="flex flex-col gap-0.5">
                                        <span className="text-sm font-semibold">
                                            Stok sedang habis
                                        </span>
                                        <p className="text-xs leading-relaxed">
                                            {antreanSaya
                                                ? antreanSaya.status ===
                                                  'tersedia'
                                                    ? 'Satu salinan sudah dialokasikan untuk Anda. Segera kunjungi loket perpustakaan.'
                                                    : 'Anda sudah berada dalam daftar antrean buku ini.'
                                                : 'Seluruh eksemplar sedang dipinjam. Anda dapat masuk daftar antrean agar diprioritaskan saat buku kembali.'}
                                        </p>
                                    </div>
                                </div>

                                {errors?.antrean && (
                                    <div className="flex items-start gap-2 rounded-lg bg-card px-3 py-2 text-xs text-status-danger-fg">
                                        <AlertTriangle
                                            className="mt-0.5 size-3.5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>{errors.antrean}</span>
                                    </div>
                                )}

                                {canBorrow && (
                                    <div className="flex flex-wrap gap-2">
                                        {antreanSaya ? (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <Link
                                                    href={pinjamanIndex.url({
                                                        query: {
                                                            tab: 'antrean',
                                                        },
                                                    })}
                                                >
                                                    Lihat antrean saya
                                                </Link>
                                            </Button>
                                        ) : (
                                            <Button
                                                type="button"
                                                size="sm"
                                                disabled={joiningWaitlist}
                                                onClick={handleJoinWaitlist}
                                            >
                                                <Clock3 data-icon="inline-start" />
                                                {joiningWaitlist
                                                    ? 'Mendaftarkan...'
                                                    : 'Daftar antrean'}
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </div>
                        ) : (
                            <div className="flex flex-wrap items-center gap-3 rounded-xl border border-border bg-card p-4">
                                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span className="text-sm font-semibold text-foreground">
                                        Siap dipinjam ({item.tersedia}/
                                        {item.jumlah_eksemplar} eksemplar)
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        Kode label:{' '}
                                        <span className="font-semibold text-foreground tabular-nums">
                                            SIMPUS:BOOK:{item.id_buku}
                                        </span>
                                    </span>
                                </div>
                                {canBorrow ? (
                                    <Button variant="secondary" asChild>
                                        <Link href={pindaiIndex()}>
                                            <QrCode data-icon="inline-start" />
                                            Pindai QR
                                        </Link>
                                    </Button>
                                ) : isPetugas ? (
                                    <Button variant="secondary" asChild>
                                        <Link
                                            href={sirkulasiIndex.url({
                                                query: { tab: 'manual' },
                                            })}
                                        >
                                            <ArrowLeftRight data-icon="inline-start" />
                                            Loket sirkulasi
                                        </Link>
                                    </Button>
                                ) : null}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

KatalogShow.layout = {
    breadcrumbs: [
        {
            title: 'Katalog',
            href: katalogIndex(),
        },
        {
            title: 'Rincian Buku',
            href: katalogIndex(),
        },
    ],
};
