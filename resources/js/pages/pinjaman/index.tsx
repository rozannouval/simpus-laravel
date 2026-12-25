import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    BookOpen,
    Clock3,
    History,
    QrCode,
    ReceiptText,
    RotateCcw,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { BookCover } from '@/components/simpus/book-cover';
import { EmptyState } from '@/components/simpus/empty-state';
import { PageHeader } from '@/components/simpus/page-header';
import { StatusBadge } from '@/components/simpus/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as katalogIndex, show as katalogShow } from '@/routes/katalog';
import { index as pindaiIndex } from '@/routes/pindai';
import {
    extend as pinjamanExtend,
    index as pinjamanIndex,
    show as pinjamanShow,
} from '@/routes/pinjaman';
import { cancel as antreanCancel } from '@/routes/pinjaman/antrean';
import type {
    AntreanSayaItem,
    DendaSayaItem,
    PinjamanAktifCard,
    PinjamanSayaRingkasan,
    PinjamanTab,
    RiwayatPinjamanCard,
} from '@/types/pinjaman';

type Props = {
    activeTab: PinjamanTab;
    pinjamanAktif: PinjamanAktifCard[];
    riwayatPinjaman: RiwayatPinjamanCard[];
    antrean: AntreanSayaItem[];
    denda: DendaSayaItem[];
    ringkasan: PinjamanSayaRingkasan;
};

const currencyFmt = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

function formatMetode(metode: string): string {
    if (metode === 'qr_code') {
        return 'QR Code';
    }
    if (metode === 'manual') {
        return 'Loket manual';
    }
    return 'RFID';
}

function formatMetodeBayar(metode: string | null): string {
    if (metode === 'tunai') {
        return 'Tunai';
    }
    if (metode === 'transfer') {
        return 'Transfer';
    }
    if (metode === 'e_wallet') {
        return 'E-Wallet';
    }
    return '—';
}

function getWaitlistBadge(status: string): {
    variant: 'available' | 'warning' | 'danger' | 'neutral';
    label: string;
} {
    if (status === 'tersedia') {
        return { variant: 'available', label: 'Siap diambil' };
    }
    if (status === 'menunggu') {
        return { variant: 'warning', label: 'Menunggu' };
    }
    if (status === 'dibatalkan') {
        return { variant: 'danger', label: 'Dibatalkan' };
    }
    if (status === 'kedaluwarsa') {
        return { variant: 'danger', label: 'Kedaluwarsa' };
    }
    return { variant: 'neutral', label: 'Selesai' };
}

export default function PinjamanIndex({
    activeTab,
    pinjamanAktif,
    riwayatPinjaman,
    antrean,
    denda,
    ringkasan,
}: Props) {
    const { errors } = usePage().props as {
        errors?: Record<string, string | undefined>;
    };
    const [extendingId, setExtendingId] = useState<string | null>(null);
    const [cancelingWaitlistId, setCancelingWaitlistId] = useState<
        number | null
    >(null);

    const actionError = errors?.perpanjangan ?? errors?.antrean;

    const tabs: { key: PinjamanTab; label: string; count: number }[] = [
        { key: 'aktif', label: 'Aktif', count: ringkasan.aktif_count },
        { key: 'riwayat', label: 'Riwayat', count: ringkasan.riwayat_count },
        { key: 'antrean', label: 'Antrean', count: ringkasan.antrean_count },
        { key: 'denda', label: 'Denda', count: denda.length },
    ];

    const switchTab = (tab: PinjamanTab) => {
        if (tab === activeTab) {
            return;
        }
        router.get(
            pinjamanIndex.url({ query: tab === 'aktif' ? {} : { tab } }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const handleExtend = (idTransaksi: string) => {
        setExtendingId(idTransaksi);
        router.post(
            pinjamanExtend.url(idTransaksi),
            {},
            {
                preserveScroll: true,
                onFinish: () => setExtendingId(null),
            },
        );
    };

    const handleCancelWaitlist = (idWaitlist: number) => {
        setCancelingWaitlistId(idWaitlist);
        router.post(
            antreanCancel.url(idWaitlist),
            {},
            {
                preserveScroll: true,
                onFinish: () => setCancelingWaitlistId(null),
            },
        );
    };

    return (
        <>
            <Head title="Pinjaman Saya" />

            <div className="flex flex-col gap-7">
                <PageHeader
                    title="Pinjaman saya"
                    description="Pantau buku yang sedang dipinjam, riwayat transaksi, antrean, dan rincian tagihan denda Anda."
                    meta={`Kuota ${ringkasan.buku_aktif_count}/${ringkasan.kuota_maks} buku`}
                    actions={
                        <Button asChild className="font-semibold">
                            <Link href={pindaiIndex()}>
                                <QrCode data-icon="inline-start" />
                                Pindai QR
                            </Link>
                        </Button>
                    }
                />

                {/* Summary Strip */}
                <section
                    aria-label="Ringkasan pinjaman"
                    className="grid grid-cols-2 gap-3 sm:grid-cols-4"
                >
                    <div className="flex flex-col gap-1 rounded-xl border border-border bg-card p-4">
                        <span className="text-xs text-muted-foreground">
                            Buku aktif
                        </span>
                        <span className="font-display text-2xl font-bold text-foreground tabular-nums">
                            {ringkasan.buku_aktif_count}
                        </span>
                    </div>
                    <div className="flex flex-col gap-1 rounded-xl border border-border bg-card p-4">
                        <span className="text-xs text-muted-foreground">
                            Terlambat
                        </span>
                        <span
                            className={cn(
                                'font-display text-2xl font-bold tabular-nums',
                                ringkasan.terlambat_count > 0
                                    ? 'text-status-danger-fg'
                                    : 'text-foreground',
                            )}
                        >
                            {ringkasan.terlambat_count}
                        </span>
                    </div>
                    <div className="flex flex-col gap-1 rounded-xl border border-border bg-card p-4">
                        <span className="text-xs text-muted-foreground">
                            Antrean aktif
                        </span>
                        <span className="font-display text-2xl font-bold text-foreground tabular-nums">
                            {ringkasan.antrean_count}
                        </span>
                    </div>
                    <div className="flex flex-col gap-1 rounded-xl border border-border bg-card p-4">
                        <span className="text-xs text-muted-foreground">
                            Denda belum bayar
                        </span>
                        <span
                            className={cn(
                                'font-display text-xl font-bold tabular-nums sm:text-2xl',
                                ringkasan.denda_belum_bayar_total > 0
                                    ? 'text-status-danger-fg'
                                    : 'text-foreground',
                            )}
                        >
                            {currencyFmt.format(
                                ringkasan.denda_belum_bayar_total,
                            )}
                        </span>
                    </div>
                </section>

                {actionError && (
                    <Alert className="border-status-danger-border bg-status-danger-bg text-status-danger-fg">
                        <AlertTriangle aria-hidden="true" />
                        <AlertDescription className="text-current">
                            {actionError}
                        </AlertDescription>
                    </Alert>
                )}

                {/* Tabs */}
                <div
                    role="tablist"
                    aria-label="Kategori pinjaman saya"
                    className="flex [scrollbar-width:none] gap-1 overflow-x-auto border-b border-border pb-px [&::-webkit-scrollbar]:hidden"
                >
                    {tabs.map((tab) => {
                        const isActive = activeTab === tab.key;
                        return (
                            <button
                                key={tab.key}
                                type="button"
                                role="tab"
                                aria-selected={isActive}
                                onClick={() => switchTab(tab.key)}
                                className={cn(
                                    'inline-flex shrink-0 items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
                                    isActive
                                        ? 'border-primary text-primary'
                                        : 'border-transparent text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <span>{tab.label}</span>
                                <span
                                    className={cn(
                                        'rounded-full px-2 py-0.5 text-xs tabular-nums',
                                        isActive
                                            ? 'bg-secondary text-secondary-foreground'
                                            : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {tab.count}
                                </span>
                            </button>
                        );
                    })}
                </div>

                {/* Tab Panels */}
                {activeTab === 'aktif' && (
                    <section
                        aria-label="Pinjaman aktif"
                        className="flex flex-col gap-4"
                    >
                        {pinjamanAktif.length === 0 ? (
                            <EmptyState
                                icon={
                                    <BookOpen
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                }
                                title="Belum ada pinjaman aktif"
                                description="Cari buku di katalog lalu pindai label QR untuk meminjam."
                                action={
                                    <div className="flex flex-wrap justify-center gap-2">
                                        <Button asChild>
                                            <Link href={pindaiIndex()}>
                                                Pindai QR
                                            </Link>
                                        </Button>
                                        <Button variant="outline" asChild>
                                            <Link href={katalogIndex()}>
                                                Jelajahi katalog
                                            </Link>
                                        </Button>
                                    </div>
                                }
                            />
                        ) : (
                            pinjamanAktif.map((loan) => (
                                <article
                                    key={loan.id_transaksi}
                                    className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 sm:p-5"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-3">
                                        <div className="flex min-w-0 flex-col gap-0.5">
                                            <span className="text-xs font-semibold text-muted-foreground tabular-nums">
                                                {loan.id_transaksi} ·{' '}
                                                {formatMetode(
                                                    loan.metode_deteksi,
                                                )}
                                            </span>
                                            <span className="text-sm font-medium text-foreground">
                                                Pinjam{' '}
                                                {loan.tanggal_pinjam_label} ·{' '}
                                                <strong
                                                    className={cn(
                                                        loan.status_efektif ===
                                                            'terlambat' &&
                                                            'text-status-danger-fg',
                                                    )}
                                                >
                                                    {loan.kembali_ringkas}
                                                </strong>
                                            </span>
                                        </div>

                                        <div className="flex items-center gap-2">
                                            <StatusBadge
                                                variant={
                                                    loan.status_efektif ===
                                                    'terlambat'
                                                        ? 'danger'
                                                        : loan.sisa_hari <= 2
                                                          ? 'warning'
                                                          : 'available'
                                                }
                                                label={
                                                    loan.status_efektif ===
                                                    'terlambat'
                                                        ? 'Terlambat'
                                                        : 'Dipinjam'
                                                }
                                            />
                                        </div>
                                    </div>

                                    <ul className="divide-y divide-border">
                                        {loan.items.map((item) => (
                                            <li
                                                key={item.id_detail}
                                                className="flex items-start gap-3 py-2.5 first:pt-0 last:pb-0"
                                            >
                                                <BookCover
                                                    judul={item.judul}
                                                    pengarang={item.pengarang}
                                                    jenis={item.jenis_koleksi}
                                                    lokasiRak={item.lokasi_rak}
                                                    coverImage={
                                                        item.cover_image
                                                    }
                                                    size="xs"
                                                />
                                                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                                    <span className="line-clamp-2 text-sm font-semibold text-foreground">
                                                        {item.judul}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {item.pengarang}
                                                        {item.lokasi_rak
                                                            ? ` · ${item.lokasi_rak}`
                                                            : ''}
                                                    </span>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>

                                    {loan.estimasi_denda_berjalan > 0 && (
                                        <div className="flex items-start gap-2 rounded-lg border border-status-danger-border bg-status-danger-bg px-3.5 py-2.5 text-xs text-status-danger-fg">
                                            <AlertTriangle
                                                className="mt-0.5 size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            <span>
                                                Estimasi denda berjalan:{' '}
                                                <strong className="tabular-nums">
                                                    {currencyFmt.format(
                                                        loan.estimasi_denda_berjalan,
                                                    )}
                                                </strong>{' '}
                                                (terlambat{' '}
                                                {loan.hari_terlambat_berjalan}{' '}
                                                hari). Tagihan final dihitung
                                                petugas saat pengembalian fisik.
                                            </span>
                                        </div>
                                    )}

                                    {!loan.bisa_diperpanjang &&
                                        loan.alasan_perpanjangan_diblokir
                                            .length > 0 && (
                                            <p className="text-xs text-muted-foreground">
                                                Perpanjangan belum tersedia:{' '}
                                                {loan.alasan_perpanjangan_diblokir.join(
                                                    ' ',
                                                )}
                                            </p>
                                        )}

                                    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3">
                                        <span className="text-xs text-muted-foreground tabular-nums">
                                            Perpanjangan: {loan.jumlah_extend}
                                            {loan.maks_extend > 0
                                                ? `/${loan.maks_extend} kali`
                                                : ' kali'}
                                        </span>
                                        <div className="flex flex-wrap items-center gap-2">
                                            {loan.bisa_diperpanjang && (
                                                <Button
                                                    type="button"
                                                    variant="secondary"
                                                    size="sm"
                                                    disabled={
                                                        extendingId ===
                                                        loan.id_transaksi
                                                    }
                                                    onClick={() =>
                                                        handleExtend(
                                                            loan.id_transaksi,
                                                        )
                                                    }
                                                >
                                                    <RotateCcw data-icon="inline-start" />
                                                    {extendingId ===
                                                    loan.id_transaksi
                                                        ? 'Memperpanjang...'
                                                        : 'Perpanjang (+7 hari)'}
                                                </Button>
                                            )}
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <Link
                                                    href={pinjamanShow.url(
                                                        loan.id_transaksi,
                                                    )}
                                                >
                                                    Lihat bukti
                                                    <ArrowRight data-icon="inline-end" />
                                                </Link>
                                            </Button>
                                        </div>
                                    </div>
                                </article>
                            ))
                        )}
                    </section>
                )}

                {activeTab === 'riwayat' && (
                    <section
                        aria-label="Riwayat peminjaman"
                        className="flex flex-col gap-4"
                    >
                        {riwayatPinjaman.length === 0 ? (
                            <EmptyState
                                icon={
                                    <History
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                }
                                title="Belum ada riwayat peminjaman"
                                description="Transaksi yang sudah selesai dikembalikan akan muncul di sini."
                            />
                        ) : (
                            riwayatPinjaman.map((loan) => (
                                <article
                                    key={loan.id_transaksi}
                                    className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 sm:p-5"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-col gap-0.5">
                                            <span className="text-xs font-semibold text-muted-foreground tabular-nums">
                                                {loan.id_transaksi} ·{' '}
                                                {formatMetode(
                                                    loan.metode_deteksi,
                                                )}
                                            </span>
                                            <span className="text-sm text-foreground">
                                                {loan.tanggal_pinjam_label} →{' '}
                                                {loan.tanggal_kembali_aktual_label ??
                                                    loan.tanggal_kembali_rencana_label}
                                            </span>
                                        </div>
                                        <StatusBadge
                                            variant="available"
                                            label="Dikembalikan"
                                        />
                                    </div>

                                    <p className="text-sm text-muted-foreground">
                                        {loan.items
                                            .map((item) => item.judul)
                                            .join(', ')}
                                    </p>

                                    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3 text-xs">
                                        <span className="text-muted-foreground tabular-nums">
                                            Denda:{' '}
                                            <strong className="text-foreground">
                                                {currencyFmt.format(
                                                    loan.total_denda,
                                                )}
                                            </strong>
                                        </span>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={pinjamanShow.url(
                                                    loan.id_transaksi,
                                                )}
                                            >
                                                Lihat bukti
                                            </Link>
                                        </Button>
                                    </div>
                                </article>
                            ))
                        )}
                    </section>
                )}

                {activeTab === 'antrean' && (
                    <section
                        aria-label="Antrean buku"
                        className="flex flex-col gap-4"
                    >
                        {antrean.length === 0 ? (
                            <EmptyState
                                icon={
                                    <Clock3
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                }
                                title="Tidak ada antrean"
                                description="Saat buku sedang habis, permintaan antrean Anda akan tercatat di sini."
                            />
                        ) : (
                            antrean.map((item) => {
                                const badge = getWaitlistBadge(item.status);
                                return (
                                    <article
                                        key={item.id_waitlist}
                                        className="flex items-start gap-4 rounded-xl border border-border bg-card p-4"
                                    >
                                        <BookCover
                                            judul={item.judul}
                                            pengarang={item.pengarang}
                                            jenis={item.jenis_koleksi}
                                            lokasiRak={item.lokasi_rak}
                                            coverImage={item.cover_image}
                                            size="sm"
                                        />
                                        <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <Link
                                                    href={katalogShow.url(
                                                        item.id_buku,
                                                    )}
                                                    className="line-clamp-2 font-semibold text-foreground hover:text-primary hover:underline"
                                                >
                                                    {item.judul}
                                                </Link>
                                                <StatusBadge
                                                    variant={badge.variant}
                                                    label={badge.label}
                                                />
                                            </div>
                                            <span className="text-xs text-muted-foreground">
                                                {item.pengarang} · Diminta{' '}
                                                {item.tanggal_request_label}
                                            </span>
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                Stok saat ini: {item.tersedia}/
                                                {item.jumlah_eksemplar} eks
                                            </span>
                                            {(item.status === 'menunggu' ||
                                                item.status === 'tersedia') && (
                                                <div className="mt-1 flex flex-wrap items-center gap-2">
                                                    {item.status ===
                                                        'tersedia' && (
                                                        <span className="text-xs font-medium text-status-available-fg">
                                                            Segera kunjungi
                                                            loket perpustakaan.
                                                            Jika dibatalkan,
                                                            slot akan dialihkan
                                                            ke pengantre
                                                            berikutnya.
                                                        </span>
                                                    )}
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={
                                                            cancelingWaitlistId ===
                                                            item.id_waitlist
                                                        }
                                                        onClick={() =>
                                                            handleCancelWaitlist(
                                                                item.id_waitlist,
                                                            )
                                                        }
                                                    >
                                                        <X data-icon="inline-start" />
                                                        {cancelingWaitlistId ===
                                                        item.id_waitlist
                                                            ? 'Membatalkan...'
                                                            : 'Batalkan antrean'}
                                                    </Button>
                                                </div>
                                            )}
                                        </div>
                                    </article>
                                );
                            })
                        )}
                    </section>
                )}

                {activeTab === 'denda' && (
                    <section
                        aria-label="Rincian denda"
                        className="flex flex-col gap-4"
                    >
                        {denda.length === 0 ? (
                            <EmptyState
                                icon={
                                    <ReceiptText
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                }
                                title="Tidak ada tagihan denda"
                                description="Anda tidak memiliki catatan denda keterlambatan."
                            />
                        ) : (
                            denda.map((row) => (
                                <article
                                    key={row.id_denda}
                                    className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 sm:p-5"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="flex flex-col gap-0.5">
                                            <span className="text-xs font-semibold text-muted-foreground tabular-nums">
                                                {row.id_transaksi}
                                            </span>
                                            <span className="font-display text-xl font-bold text-foreground tabular-nums">
                                                {currencyFmt.format(
                                                    row.nominal_denda,
                                                )}
                                            </span>
                                        </div>
                                        <StatusBadge
                                            variant={
                                                row.status_pembayaran ===
                                                'lunas'
                                                    ? 'available'
                                                    : 'danger'
                                            }
                                            label={
                                                row.status_pembayaran ===
                                                'lunas'
                                                    ? 'Lunas'
                                                    : 'Belum bayar'
                                            }
                                        />
                                    </div>

                                    <p className="text-xs text-muted-foreground tabular-nums">
                                        Rincian: {row.jumlah_hari_terlambat}{' '}
                                        hari ×{' '}
                                        {currencyFmt.format(row.tarif_per_hari)}{' '}
                                        · Jatuh tempo{' '}
                                        {row.tanggal_kembali_rencana_label}
                                        {row.tanggal_kembali_aktual_label
                                            ? ` · Kembali ${row.tanggal_kembali_aktual_label}`
                                            : ''}
                                    </p>

                                    {row.items.length > 0 && (
                                        <p className="text-sm text-foreground">
                                            {row.items
                                                .map((item) => item.judul)
                                                .join(', ')}
                                        </p>
                                    )}

                                    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3 text-xs text-muted-foreground">
                                        <span>
                                            {row.status_pembayaran === 'lunas'
                                                ? `Dibayar ${row.tanggal_bayar_label ?? '—'} · ${formatMetodeBayar(row.metode_pembayaran)}`
                                                : 'Selesaikan pembayaran di meja layanan perpustakaan.'}
                                        </span>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={pinjamanShow.url(
                                                    row.id_transaksi,
                                                )}
                                            >
                                                Bukti transaksi
                                            </Link>
                                        </Button>
                                    </div>
                                </article>
                            ))
                        )}
                    </section>
                )}
            </div>
        </>
    );
}

PinjamanIndex.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: dashboard(),
        },
        {
            title: 'Pinjaman Saya',
            href: pinjamanIndex(),
        },
    ],
};
