import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, BookOpen, Clock3, QrCode, Search } from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { BookCard } from '@/components/simpus/book-card';
import { BookCover } from '@/components/simpus/book-cover';
import { BookDetailDialog } from '@/components/simpus/book-detail-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as katalogIndex } from '@/routes/katalog';
import type {
    DashboardRingkasan,
    KategoriRingkasanItem,
    PinjamanAktifItem,
} from '@/types/dashboard';
import type { KoleksiItem } from '@/types/katalog';

type Props = {
    pinjamanAktif: PinjamanAktifItem[];
    koleksiTerbaru: KoleksiItem[];
    bukuPopuler: KoleksiItem[];
    kategoriRingkasan: KategoriRingkasanItem[];
    ringkasan: DashboardRingkasan;
};

const dateFormatter = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const fullDateFormatter = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

const currencyFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

function formatShortDate(isoDate: string): string {
    const parsed = new Date(`${isoDate}T00:00:00`);
    if (Number.isNaN(parsed.getTime())) {
        return isoDate;
    }

    return dateFormatter.format(parsed);
}

function getDueBadgeInfo(sisaHari: number): {
    label: string;
    className: string;
} {
    if (sisaHari < 0) {
        return {
            label: `Terlambat ${Math.abs(sisaHari)} hari`,
            className: 'bg-status-danger-bg text-status-danger-fg',
        };
    }

    if (sisaHari === 0) {
        return {
            label: 'Jatuh tempo hari ini',
            className: 'bg-status-warning-bg text-status-warning-fg',
        };
    }

    if (sisaHari <= 3) {
        return {
            label: `${sisaHari} hari lagi`,
            className: 'bg-status-warning-bg text-status-warning-fg',
        };
    }

    return {
        label: `${sisaHari} hari lagi`,
        className: 'bg-secondary text-muted-foreground',
    };
}

function getFirstName(fullName: string): string {
    const cleaned = fullName.replace(/\([^)]*\)/gu, '').trim();
    const first = cleaned.split(',')[0]?.trim().split(/\s+/u)[0];
    return first || 'Anggota';
}

export default function Dashboard({
    pinjamanAktif,
    koleksiTerbaru,
    bukuPopuler,
    kategoriRingkasan,
    ringkasan,
}: Props) {
    const { auth } = usePage().props;
    const user = auth.user;

    const searchInputRef = useRef<HTMLInputElement>(null);
    const [searchQuery, setSearchQuery] = useState('');
    const [selectedBook, setSelectedBook] = useState<KoleksiItem | null>(null);
    const [qrDialogOpen, setQrDialogOpen] = useState(false);
    const [qrInput, setQrInput] = useState('');

    const todayLabel = useMemo(() => fullDateFormatter.format(new Date()), []);

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent) => {
            if (
                event.key !== '/' ||
                event.metaKey ||
                event.ctrlKey ||
                event.altKey
            ) {
                return;
            }

            const target = event.target as HTMLElement | null;
            const tag = target?.tagName.toLowerCase();
            if (
                tag === 'input' ||
                tag === 'textarea' ||
                tag === 'select' ||
                target?.isContentEditable
            ) {
                return;
            }

            event.preventDefault();
            searchInputRef.current?.focus();
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);

    const handleSearchSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const trimmed = searchQuery.trim();
        router.get(
            trimmed
                ? katalogIndex.url({ query: { q: trimmed } })
                : katalogIndex.url(),
        );
    };

    const handleQrSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const normalized = qrInput.trim();
        if (!normalized) {
            return;
        }

        const matchedId = normalized.match(/^SIMPUS:BOOK:(\d+)$/i)?.[1];
        if (matchedId) {
            const found = [...koleksiTerbaru, ...bukuPopuler].find(
                (item) => String(item.id_buku) === matchedId,
            );
            if (found) {
                setQrDialogOpen(false);
                setQrInput('');
                setSelectedBook(found);
                return;
            }
        }

        setQrDialogOpen(false);
        setQrInput('');
        router.get(katalogIndex.url({ query: { q: normalized } }));
    };

    const roleLabel = user?.jenis_anggota === 'dosen' ? 'Dosen' : 'Mahasiswa';
    const displayFirstName = user ? getFirstName(user.nama_lengkap) : 'Anggota';
    const hasPreviewLoans = pinjamanAktif.some((item) => item.is_preview);

    return (
        <>
            <Head title="Beranda" />

            <div className="flex flex-col gap-10">
                <section
                    aria-label="Sapaan dan pencarian katalog"
                    className="flex flex-col gap-6 border-b border-border pb-8"
                >
                    <div className="flex flex-col gap-1.5">
                        <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-muted-foreground">
                            <span>{todayLabel}</span>
                            {user && (
                                <>
                                    <span aria-hidden="true">·</span>
                                    <span>{roleLabel}</span>
                                    <span aria-hidden="true">·</span>
                                    <span className="font-mono tabular-nums">
                                        {user.nim_nip}
                                    </span>
                                </>
                            )}
                            {ringkasan.is_local_preview && (
                                <>
                                    <span aria-hidden="true">·</span>
                                    <span className="rounded bg-secondary px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                                        Mode pratinjau demo
                                    </span>
                                </>
                            )}
                        </div>
                        <h1 className="font-editorial text-3xl leading-[1.12] font-medium tracking-tight text-foreground sm:text-[40px]">
                            Selamat datang, {displayFirstName}
                        </h1>
                    </div>

                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <form
                            onSubmit={handleSearchSubmit}
                            role="search"
                            aria-label="Pencarian katalog cepat"
                            className="relative flex min-w-0 flex-1 items-center"
                        >
                            <Search
                                className="pointer-events-none absolute left-3.5 size-4 text-muted-foreground"
                                strokeWidth={1.75}
                                aria-hidden="true"
                            />
                            <Label
                                htmlFor="dashboard-search"
                                className="sr-only"
                            >
                                Cari koleksi perpustakaan
                            </Label>
                            <Input
                                ref={searchInputRef}
                                id="dashboard-search"
                                type="search"
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                placeholder="Cari judul, pengarang, ISBN…"
                                autoComplete="off"
                                className="h-12 rounded-lg border-border bg-card pr-20 pl-10 text-sm shadow-[0_1px_2px_rgba(26,25,23,0.04)] placeholder:text-muted-foreground/80 sm:pr-28"
                            />
                            <div className="absolute right-2 flex items-center gap-1.5">
                                <kbd
                                    aria-hidden="true"
                                    className="hidden rounded border border-border bg-secondary px-1.5 py-0.5 font-mono text-[11px] text-muted-foreground sm:inline-block"
                                >
                                    /
                                </kbd>
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="secondary"
                                    className="h-8 px-3 text-xs"
                                >
                                    Cari
                                </Button>
                            </div>
                        </form>

                        <Button
                            type="button"
                            size="lg"
                            className="h-12 shrink-0 px-5"
                            onClick={() => setQrDialogOpen(true)}
                        >
                            <QrCode
                                data-icon="inline-start"
                                strokeWidth={1.75}
                            />
                            Scan QR Code
                        </Button>
                    </div>
                </section>

                <div className="grid grid-cols-1 gap-10 lg:grid-cols-12 lg:gap-8">
                    <div className="flex min-w-0 flex-col gap-12 lg:col-span-8">
                        <section
                            aria-labelledby="heading-pinjaman-aktif"
                            className="flex flex-col gap-4"
                        >
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <div className="flex items-baseline gap-2.5">
                                    <h2
                                        id="heading-pinjaman-aktif"
                                        className="font-editorial text-2xl font-medium text-foreground"
                                    >
                                        Pinjaman aktif
                                    </h2>
                                    <span className="font-mono text-xs text-muted-foreground tabular-nums">
                                        {pinjamanAktif.length}
                                    </span>
                                </div>
                                {hasPreviewLoans && (
                                    <span className="text-xs text-muted-foreground">
                                        Contoh tampilan pinjaman lokal
                                    </span>
                                )}
                            </div>

                            {pinjamanAktif.length === 0 ? (
                                <div className="flex flex-col items-start justify-between gap-4 rounded-xl border border-dashed border-border bg-card/60 px-6 py-7 sm:flex-row sm:items-center">
                                    <div className="flex flex-col gap-1">
                                        <p className="text-sm font-medium text-foreground">
                                            Belum ada buku yang sedang dipinjam
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            Jelajahi katalog koleksi atau pindai
                                            kode QR pada rak buku saat
                                            berkunjung.
                                        </p>
                                    </div>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={katalogIndex()}>
                                            Jelajahi katalog
                                            <ArrowRight data-icon="inline-end" />
                                        </Link>
                                    </Button>
                                </div>
                            ) : (
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    {pinjamanAktif.map((loan) => {
                                        const dueInfo = getDueBadgeInfo(
                                            loan.sisa_hari,
                                        );

                                        return (
                                            <article
                                                key={`${loan.id_transaksi}-${loan.id_buku}`}
                                                className="flex gap-4 rounded-xl border border-border bg-card p-4 shadow-[0_1px_2px_rgba(26,25,23,0.04)] transition-colors hover:border-primary/35"
                                            >
                                                <BookCover
                                                    judul={loan.judul}
                                                    pengarang={loan.pengarang}
                                                    jenis={loan.jenis_koleksi}
                                                    lokasiRak={loan.lokasi_rak}
                                                    coverImage={
                                                        loan.cover_image
                                                    }
                                                    size="md"
                                                />
                                                <div className="flex min-w-0 flex-1 flex-col justify-between gap-3">
                                                    <div className="flex flex-col gap-1">
                                                        <h3 className="line-clamp-2 text-sm leading-snug font-medium text-foreground">
                                                            {loan.judul}
                                                        </h3>
                                                        <p className="line-clamp-1 text-xs text-muted-foreground">
                                                            {loan.pengarang}
                                                        </p>
                                                    </div>

                                                    <div className="flex flex-col gap-1.5 border-t border-border pt-2.5">
                                                        <div className="flex items-center justify-between gap-2 text-xs">
                                                            <span className="inline-flex items-center gap-1 text-muted-foreground">
                                                                <Clock3
                                                                    className="size-3.5 shrink-0"
                                                                    strokeWidth={
                                                                        1.75
                                                                    }
                                                                    aria-hidden="true"
                                                                />
                                                                <span className="tabular-nums">
                                                                    {formatShortDate(
                                                                        loan.tanggal_jatuh_tempo,
                                                                    )}
                                                                </span>
                                                            </span>
                                                        </div>
                                                        <div className="flex items-center justify-between gap-2">
                                                            <span
                                                                className={cn(
                                                                    'inline-flex rounded px-1.5 py-0.5 text-[11px] font-medium tabular-nums',
                                                                    dueInfo.className,
                                                                )}
                                                            >
                                                                {dueInfo.label}
                                                            </span>
                                                            <span className="font-mono text-[11px] text-muted-foreground tabular-nums">
                                                                {loan.lokasi_rak ??
                                                                    loan.id_transaksi}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </article>
                                        );
                                    })}
                                </div>
                            )}
                        </section>

                        <section
                            aria-labelledby="heading-koleksi-terbaru"
                            className="flex flex-col gap-5"
                        >
                            <div className="flex items-baseline justify-between gap-4">
                                <h2
                                    id="heading-koleksi-terbaru"
                                    className="font-editorial text-2xl font-medium text-foreground"
                                >
                                    Koleksi terbaru
                                </h2>
                                <Link
                                    href={katalogIndex()}
                                    className="inline-flex items-center gap-1 rounded text-sm font-medium text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    Lihat semua
                                    <ArrowRight
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </div>

                            <div className="grid grid-cols-2 gap-x-5 gap-y-7 sm:grid-cols-4">
                                {koleksiTerbaru.map((item) => (
                                    <BookCard
                                        key={item.id_buku}
                                        item={item}
                                        onOpenDetail={setSelectedBook}
                                    />
                                ))}
                            </div>
                        </section>

                        <section
                            aria-labelledby="heading-kategori"
                            className="flex flex-col gap-4"
                        >
                            <h2
                                id="heading-kategori"
                                className="font-editorial text-2xl font-medium text-foreground"
                            >
                                Eksplorasi kategori
                            </h2>

                            <div className="grid grid-cols-1 divide-y divide-border border-y border-border sm:grid-cols-2 sm:gap-x-8 sm:divide-y-0">
                                {kategoriRingkasan.map((kategori) => (
                                    <Link
                                        key={kategori.value}
                                        href={katalogIndex.url({
                                            query: { jenis: kategori.value },
                                        })}
                                        className="group flex items-start justify-between gap-4 py-3.5 transition-colors hover:text-primary focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:border-b sm:border-border"
                                    >
                                        <div className="flex min-w-0 flex-col gap-0.5">
                                            <span className="text-sm font-medium text-foreground transition-colors group-hover:text-primary">
                                                {kategori.label}
                                            </span>
                                            <span className="line-clamp-1 text-xs text-muted-foreground">
                                                {kategori.description}
                                            </span>
                                        </div>
                                        <span className="shrink-0 font-mono text-xs text-muted-foreground tabular-nums">
                                            {kategori.jumlah}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        </section>
                    </div>

                    <aside className="flex flex-col gap-10 lg:col-span-4 lg:border-l lg:border-border lg:pl-8">
                        <section
                            aria-labelledby="heading-pengingat"
                            className="flex flex-col gap-4"
                        >
                            <h2
                                id="heading-pengingat"
                                className="font-editorial text-xl font-medium text-foreground"
                            >
                                Pengingat &amp; status
                            </h2>

                            <dl className="divide-y divide-border border-y border-border text-sm">
                                <div className="flex items-center justify-between gap-3 py-3">
                                    <dt className="text-muted-foreground">
                                        Jatuh tempo terdekat
                                    </dt>
                                    <dd className="font-medium text-foreground tabular-nums">
                                        {ringkasan.tenggat_terdekat
                                            ? formatShortDate(
                                                  ringkasan.tenggat_terdekat,
                                              )
                                            : 'Tidak ada'}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-3 py-3">
                                    <dt className="text-muted-foreground">
                                        Status pinjaman
                                    </dt>
                                    <dd
                                        className={cn(
                                            'font-medium tabular-nums',
                                            ringkasan.terlambat_count > 0
                                                ? 'text-status-danger-fg'
                                                : 'text-foreground',
                                        )}
                                    >
                                        {ringkasan.terlambat_count > 0
                                            ? `${ringkasan.terlambat_count} terlambat`
                                            : ringkasan.pinjaman_aktif_count > 0
                                              ? `${ringkasan.pinjaman_aktif_count} berjalan`
                                              : 'Tertib'}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-3 py-3">
                                    <dt className="text-muted-foreground">
                                        Tagihan denda
                                    </dt>
                                    <dd className="font-mono font-medium text-foreground tabular-nums">
                                        {currencyFormatter.format(
                                            ringkasan.denda_belum_bayar,
                                        )}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-3 py-3">
                                    <dt className="text-muted-foreground">
                                        Total koleksi katalog
                                    </dt>
                                    <dd className="font-mono font-medium text-foreground tabular-nums">
                                        {ringkasan.total_koleksi} judul
                                    </dd>
                                </div>
                            </dl>

                            <p className="text-xs leading-relaxed text-muted-foreground">
                                Pengaturan profil dan keamanan akun tersedia
                                melalui menu akun di sudut kanan atas.
                            </p>
                        </section>

                        <section
                            aria-labelledby="heading-buku-populer"
                            className="flex flex-col gap-4"
                        >
                            <div className="flex items-baseline justify-between gap-2">
                                <h2
                                    id="heading-buku-populer"
                                    className="font-editorial text-xl font-medium text-foreground"
                                >
                                    Sering dipinjam
                                </h2>
                                <span className="text-xs text-muted-foreground">
                                    Pilihan kampus
                                </span>
                            </div>

                            <ol className="flex flex-col divide-y divide-border border-y border-border">
                                {bukuPopuler.map((item, idx) => (
                                    <li key={item.id_buku}>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setSelectedBook(item)
                                            }
                                            className="group flex w-full items-center gap-3.5 py-3 text-left transition-colors focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            <span className="w-5 shrink-0 font-mono text-xs text-muted-foreground tabular-nums">
                                                {String(idx + 1).padStart(
                                                    2,
                                                    '0',
                                                )}
                                            </span>
                                            <BookCover
                                                judul={item.judul}
                                                pengarang={item.pengarang}
                                                jenis={item.jenis_koleksi}
                                                lokasiRak={item.lokasi_rak}
                                                coverImage={item.cover_image}
                                                size="xs"
                                            />
                                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                                <span className="line-clamp-2 text-sm leading-snug font-medium text-foreground transition-colors group-hover:text-primary">
                                                    {item.judul}
                                                </span>
                                                <span className="line-clamp-1 text-xs text-muted-foreground">
                                                    {item.pengarang}
                                                </span>
                                            </div>
                                        </button>
                                    </li>
                                ))}
                            </ol>
                        </section>
                    </aside>
                </div>
            </div>

            <BookDetailDialog
                item={selectedBook}
                onClose={() => setSelectedBook(null)}
            />

            <Dialog open={qrDialogOpen} onOpenChange={setQrDialogOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="font-editorial text-2xl font-medium">
                            Pindai kode QR buku
                        </DialogTitle>
                        <DialogDescription>
                            Pemindaian kamera langsung akan diaktifkan pada
                            perangkat HTTPS. Untuk sementara, masukkan kode QR
                            atau kode rak buku di bawah ini.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleQrSubmit}
                        className="flex flex-col gap-4"
                    >
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="qr-code-input">
                                Kode QR atau kata kunci buku
                            </Label>
                            <Input
                                id="qr-code-input"
                                value={qrInput}
                                onChange={(e) => setQrInput(e.target.value)}
                                placeholder="Contoh: SIMPUS:BOOK:101 atau RAK-TI-02…"
                                autoComplete="off"
                                spellCheck={false}
                                className="font-mono text-sm"
                            />
                        </div>

                        {koleksiTerbaru[0] && (
                            <button
                                type="button"
                                onClick={() =>
                                    setQrInput(
                                        `SIMPUS:BOOK:${koleksiTerbaru[0].id_buku}`,
                                    )
                                }
                                className="inline-flex items-center gap-2 self-start rounded-md bg-secondary px-2.5 py-1.5 text-xs text-foreground transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                <QrCode
                                    className="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>
                                    Coba kode:{' '}
                                    <span className="font-mono">
                                        SIMPUS:BOOK:{koleksiTerbaru[0].id_buku}
                                    </span>
                                </span>
                            </button>
                        )}

                        <DialogFooter className="gap-2 sm:justify-between">
                            <Button
                                type="button"
                                variant="ghost"
                                asChild
                                onClick={() => setQrDialogOpen(false)}
                            >
                                <Link href={katalogIndex()}>
                                    <BookOpen data-icon="inline-start" />
                                    Buka katalog
                                </Link>
                            </Button>
                            <Button type="submit">Cari koleksi</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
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
