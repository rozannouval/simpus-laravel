import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, QrCode, Search } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { BookCard } from '@/components/simpus/book-card';
import { BookCover } from '@/components/simpus/book-cover';
import { BookDetailDialog } from '@/components/simpus/book-detail-dialog';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as katalogIndex } from '@/routes/katalog';
import { index as pindaiIndex } from '@/routes/pindai';
import {
    index as pinjamanIndex,
    show as pinjamanShow,
} from '@/routes/pinjaman';
import type {
    DashboardRingkasan,
    KategoriRingkasanItem,
    PinjamanAktifItem,
} from '@/types/dashboard';
import type { KoleksiItem } from '@/types/katalog';

type Props = {
    pinjamanAktif: PinjamanAktifItem[];
    koleksiTerbaru: KoleksiItem[];
    kategoriRingkasan: KategoriRingkasanItem[];
    ringkasan: DashboardRingkasan;
};

function getFirstName(fullName: string): string {
    const cleaned = fullName.replace(/\([^)]*\)/gu, '').trim();
    const first = cleaned.split(',')[0]?.trim().split(/\s+/u)[0];
    return first || 'Anggota';
}

export default function Dashboard({
    pinjamanAktif,
    koleksiTerbaru,
    kategoriRingkasan,
    ringkasan,
}: Props) {
    const { auth } = usePage().props;
    const user = auth.user;

    const searchInputRef = useRef<HTMLInputElement>(null);
    const [searchQuery, setSearchQuery] = useState('');
    const [selectedBook, setSelectedBook] = useState<KoleksiItem | null>(null);

    const handleSearchSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const trimmed = searchQuery.trim();
        router.get(
            trimmed
                ? katalogIndex.url({ query: { q: trimmed } })
                : katalogIndex.url(),
        );
    };

    const displayFirstName = user ? getFirstName(user.nama_lengkap) : 'Anggota';

    return (
        <>
            <Head title="Beranda" />

            <div className="flex flex-col gap-7">
                <section
                    aria-label="Pencarian katalog"
                    className="flex flex-col gap-4"
                >
                    <div className="flex items-center gap-2.5">
                        <h1 className="font-display text-[28px] leading-tight font-bold tracking-tight text-foreground sm:text-[36px]">
                            Cari buku, {displayFirstName}
                        </h1>
                        {ringkasan.is_demo_env && (
                            <Badge variant="secondary" className="text-xs">
                                Demo
                            </Badge>
                        )}
                    </div>

                    <div className="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                        <form
                            onSubmit={handleSearchSubmit}
                            role="search"
                            aria-label="Pencarian buku"
                            className="flex min-w-0 flex-1 items-center gap-2"
                        >
                            <div className="relative min-w-0 flex-1">
                                <Search
                                    className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                                <Label
                                    htmlFor="dashboard-search"
                                    className="sr-only"
                                >
                                    Cari buku di katalog
                                </Label>
                                <Input
                                    ref={searchInputRef}
                                    id="dashboard-search"
                                    type="search"
                                    value={searchQuery}
                                    onChange={(e) =>
                                        setSearchQuery(e.target.value)
                                    }
                                    placeholder="Cari judul buku, pengarang, atau ISBN…"
                                    autoComplete="off"
                                    className="h-11 rounded-lg border-input bg-card pl-10 text-base shadow-[0_1px_2px_rgba(23,43,38,0.04)]"
                                />
                            </div>
                            <Button
                                type="submit"
                                className="h-11 shrink-0 px-5 font-semibold"
                            >
                                Cari
                            </Button>
                        </form>

                        <Button
                            variant="secondary"
                            className="h-11 shrink-0 px-4 font-semibold"
                            asChild
                        >
                            <Link href={pindaiIndex()}>
                                <QrCode
                                    data-icon="inline-start"
                                    strokeWidth={1.75}
                                />
                                Pindai QR
                            </Link>
                        </Button>
                    </div>
                </section>

                {ringkasan.perlu_tindakan_pesan && (
                    <Alert
                        className={cn(
                            'border-status-warning-border bg-warning text-warning-foreground',
                            ringkasan.terlambat_count > 0 &&
                                'border-status-danger-border bg-status-danger-bg text-status-danger-fg',
                        )}
                    >
                        <AlertTriangle aria-hidden="true" />
                        <AlertDescription className="text-current">
                            {ringkasan.perlu_tindakan_pesan}
                        </AlertDescription>
                    </Alert>
                )}

                {(ringkasan.denda_belum_bayar > 0 ||
                    ringkasan.antrean_aktif_count > 0) && (
                    <div className="flex flex-wrap gap-2">
                        {ringkasan.denda_belum_bayar > 0 && (
                            <Link
                                href={pinjamanIndex.url({
                                    query: { tab: 'denda' },
                                })}
                                className="inline-flex items-center gap-1.5 rounded-full border border-status-danger-border bg-status-danger-bg px-3.5 py-1.5 text-xs font-semibold text-status-danger-fg hover:opacity-90"
                            >
                                Lihat tagihan denda (Rp
                                {ringkasan.denda_belum_bayar.toLocaleString(
                                    'id-ID',
                                )}
                                )
                                <ArrowRight
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            </Link>
                        )}
                        {ringkasan.antrean_aktif_count > 0 && (
                            <Link
                                href={pinjamanIndex.url({
                                    query: { tab: 'antrean' },
                                })}
                                className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3.5 py-1.5 text-xs font-semibold text-foreground hover:bg-muted"
                            >
                                {ringkasan.antrean_aktif_count} antrean aktif
                                <ArrowRight
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            </Link>
                        )}
                    </div>
                )}

                <section
                    aria-labelledby="heading-sedang-dipinjam"
                    className="flex flex-col gap-3"
                >
                    <div className="flex items-baseline justify-between gap-2">
                        <div className="flex items-baseline gap-2">
                            <h2
                                id="heading-sedang-dipinjam"
                                className="font-display text-xl font-semibold text-foreground"
                            >
                                Sedang dipinjam
                            </h2>
                            {pinjamanAktif.length > 0 && (
                                <span className="text-sm text-muted-foreground tabular-nums">
                                    {pinjamanAktif.length} buku
                                </span>
                            )}
                        </div>
                        <Link
                            href={pinjamanIndex()}
                            className="inline-flex items-center gap-1 rounded text-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            Pinjaman saya
                            <ArrowRight
                                className="size-3.5"
                                aria-hidden="true"
                            />
                        </Link>
                    </div>

                    {pinjamanAktif.length === 0 ? (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card px-4 py-3 text-sm">
                            <span className="text-muted-foreground">
                                Tidak ada buku yang sedang dipinjam saat ini.
                            </span>
                            <Link
                                href={katalogIndex()}
                                className="inline-flex items-center gap-1 font-medium text-primary underline-offset-4 hover:underline"
                            >
                                Jelajahi katalog
                                <ArrowRight
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    ) : (
                        <div className="flex snap-x snap-mandatory [scrollbar-width:none] gap-4 overflow-x-auto pb-1 sm:grid sm:grid-cols-2 sm:overflow-visible lg:grid-cols-3 [&::-webkit-scrollbar]:hidden">
                            {pinjamanAktif.map((loan) => (
                                <article
                                    key={`${loan.id_transaksi}-${loan.id_buku}`}
                                    className="flex min-w-[280px] snap-start gap-3.5 rounded-xl border border-border bg-card p-3.5 sm:min-w-0"
                                >
                                    <BookCover
                                        judul={loan.judul}
                                        pengarang={loan.pengarang}
                                        jenis={loan.jenis_koleksi}
                                        coverImage={loan.cover_image}
                                        size="md"
                                        hideRackCode
                                        showUrgentBookmark={
                                            loan.is_paling_mendesak
                                        }
                                    />
                                    <div className="flex min-w-0 flex-1 flex-col justify-between gap-2">
                                        <div className="flex flex-col gap-0.5">
                                            <h3 className="line-clamp-2 text-[15px] leading-snug font-semibold text-foreground">
                                                {loan.judul}
                                            </h3>
                                            <p className="line-clamp-1 text-sm text-muted-foreground">
                                                {loan.pengarang}
                                            </p>
                                        </div>

                                        <div className="flex flex-col items-start gap-2">
                                            <span
                                                className={cn(
                                                    'inline-flex rounded-md px-2 py-0.5 text-xs font-medium tabular-nums',
                                                    loan.sisa_hari < 0
                                                        ? 'bg-status-danger-bg text-status-danger-fg'
                                                        : loan.sisa_hari <= 3
                                                          ? 'bg-warning text-warning-foreground'
                                                          : 'bg-muted text-muted-foreground',
                                                )}
                                            >
                                                {loan.kembali_label}
                                            </span>

                                            <Link
                                                href={pinjamanShow.url(
                                                    loan.id_transaksi,
                                                )}
                                                className="text-xs font-semibold text-primary underline-offset-4 hover:underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                Lihat bukti
                                            </Link>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <section
                    aria-labelledby="heading-baru-di-perpustakaan"
                    className="flex flex-col gap-4"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap items-center gap-3">
                            <h2
                                id="heading-baru-di-perpustakaan"
                                className="font-display text-xl font-semibold text-foreground"
                            >
                                Baru di perpustakaan
                            </h2>
                            <div className="hidden flex-wrap items-center gap-1.5 sm:flex">
                                {kategoriRingkasan.map((kat) => (
                                    <Link
                                        key={kat.value}
                                        href={katalogIndex.url({
                                            query: { jenis: kat.value },
                                        })}
                                        className="rounded-md bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground transition-colors hover:bg-secondary hover:text-secondary-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        {kat.label}
                                    </Link>
                                ))}
                            </div>
                        </div>

                        <Link
                            href={katalogIndex()}
                            className="inline-flex items-center gap-1 rounded text-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            Lihat semua
                            <ArrowRight
                                className="size-3.5"
                                aria-hidden="true"
                            />
                        </Link>
                    </div>

                    <div className="grid grid-cols-2 gap-x-5 gap-y-6 sm:grid-cols-3 lg:grid-cols-5">
                        {koleksiTerbaru.map((item) => (
                            <BookCard
                                key={item.id_buku}
                                item={item}
                                onOpenDetail={setSelectedBook}
                                showRackCode={false}
                            />
                        ))}
                    </div>
                </section>
            </div>

            <BookDetailDialog
                item={selectedBook}
                onClose={() => setSelectedBook(null)}
            />
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: dashboard(),
        },
    ],
};
