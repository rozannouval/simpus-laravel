import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    BookOpen,
    Clock3,
    Download,
    MapPin,
    QrCode,
} from 'lucide-react';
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
import { index as pindaiIndex } from '@/routes/pindai';
import type { KoleksiItem } from '@/types/katalog';

type Props = {
    isSyntheticDemo: boolean;
    item: KoleksiItem;
    backUrl: string;
};

export default function KatalogShow({ isSyntheticDemo, item, backUrl }: Props) {
    const status = getKoleksiStatusInfo(item);
    const isDigital = item.jenis_koleksi === 'buku_digital';
    const isReadingRoomOnly =
        item.jenis_koleksi === 'referensi' ||
        item.jenis_koleksi === 'jurnal' ||
        item.jenis_koleksi === 'majalah';
    const isOutOfStock = !isDigital && !isReadingRoomOnly && item.tersedia <= 0;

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
                            <Alert>
                                <Download aria-hidden="true" />
                                <AlertTitle>Akses koleksi digital</AlertTitle>
                                <AlertDescription>
                                    Buku elektronik tidak mengurangi stok fisik.
                                    Pembacaan daring akan aktif setelah berkas
                                    terlindungi tersedia pada layanan
                                    perpustakaan.
                                </AlertDescription>
                            </Alert>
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
                            <Alert className="border-status-warning-border bg-warning text-warning-foreground">
                                <Clock3 aria-hidden="true" />
                                <AlertTitle>Stok sedang habis</AlertTitle>
                                <AlertDescription className="text-current">
                                    Seluruh eksemplar sedang dipinjam. Hubungi
                                    petugas perpustakaan untuk pencatatan
                                    antrean.
                                </AlertDescription>
                            </Alert>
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
                                <Button variant="secondary" asChild>
                                    <Link href={pindaiIndex()}>
                                        <QrCode data-icon="inline-start" />
                                        Pindai QR
                                    </Link>
                                </Button>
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
