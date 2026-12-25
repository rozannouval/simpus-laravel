import { Head, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeftRight,
    CheckCircle2,
    Clock3,
    History,
    Plus,
    ReceiptText,
    Search,
    Undo2,
    X,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import {
    type InternalPillTone,
    InternalStatusPill,
} from '@/components/simpus/internal-ui';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { dashboard as internalDashboard } from '@/routes/internal';
import {
    bayarDenda,
    index as sirkulasiIndex,
    kembali,
    pinjamManual,
} from '@/routes/petugas/sirkulasi';
import { batal as batalAntrean } from '@/routes/petugas/sirkulasi/antrean';
import type {
    SirkulasiAktifRow,
    SirkulasiAntreanRow,
    SirkulasiBukuOption,
    SirkulasiDendaRow,
    SirkulasiPeminjamOption,
    SirkulasiRingkasan,
    SirkulasiRiwayatRow,
    SirkulasiTab,
} from '@/types/sirkulasi';

type Props = {
    activeTab: SirkulasiTab;
    search: string;
    pinjamanAktif: SirkulasiAktifRow[];
    dendaList: SirkulasiDendaRow[];
    riwayatPinjaman: SirkulasiRiwayatRow[];
    antrean: SirkulasiAntreanRow[];
    peminjamOptions: SirkulasiPeminjamOption[];
    bukuOptions: SirkulasiBukuOption[];
    ringkasan: SirkulasiRingkasan;
};

const currencyFmt = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

function SirkulasiCard({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'rounded-[22px] bg-card shadow-[var(--internal-card-shadow)]',
                className,
            )}
        >
            {children}
        </div>
    );
}

function StatusTag({ tone, label }: { tone: InternalPillTone; label: string }) {
    return <InternalStatusPill tone={tone} label={label} />;
}

function formatJenisAnggota(jenis: string): string {
    if (jenis === 'dosen') {
        return 'Dosen';
    }
    if (jenis === 'pegawai') {
        return 'Pegawai';
    }
    return 'Mahasiswa';
}

function formatMetode(metode: string): string {
    if (metode === 'qr_code') {
        return 'QR Code';
    }
    if (metode === 'manual') {
        return 'Manual';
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
    return '—';
}

export default function PetugasSirkulasiIndex({
    activeTab,
    search,
    pinjamanAktif,
    dendaList,
    riwayatPinjaman,
    antrean,
    peminjamOptions,
    bukuOptions,
    ringkasan,
}: Props) {
    const { errors } = usePage().props as {
        errors?: Record<string, string | undefined>;
    };

    const [query, setQuery] = useState(search);
    const [returnTarget, setReturnTarget] = useState<SirkulasiAktifRow | null>(
        null,
    );
    const [kondisiMap, setKondisiMap] = useState<Record<number, string>>({});
    const [submittingReturn, setSubmittingReturn] = useState(false);

    const [payTarget, setPayTarget] = useState<SirkulasiDendaRow | null>(null);
    const [metodeBayar, setMetodeBayar] = useState<'tunai' | 'transfer'>(
        'tunai',
    );
    const [submittingPay, setSubmittingPay] = useState(false);

    const [selectedNimNip, setSelectedNimNip] = useState(
        peminjamOptions[0]?.nim_nip ?? '',
    );
    const [selectedBookIds, setSelectedBookIds] = useState<number[]>([]);
    const [submittingManual, setSubmittingManual] = useState(false);

    const [cancelingId, setCancelingId] = useState<number | null>(null);

    const globalError =
        errors?.pinjam_manual ??
        errors?.pengembalian ??
        errors?.pembayaran ??
        errors?.antrean ??
        errors?.nim_nip ??
        errors?.buku_ids ??
        errors?.metode_pembayaran;

    const tabs: { key: SirkulasiTab; label: string; count: number }[] = [
        { key: 'aktif', label: 'Aktif', count: ringkasan.aktif_count },
        { key: 'denda', label: 'Denda', count: dendaList.length },
        { key: 'antrean', label: 'Antrean', count: ringkasan.antrean_count },
        { key: 'riwayat', label: 'Riwayat', count: ringkasan.riwayat_count },
        { key: 'manual', label: 'Pinjam manual', count: 0 },
    ];

    const switchTab = (tab: SirkulasiTab) => {
        if (tab === activeTab) {
            return;
        }
        router.get(
            sirkulasiIndex.url({
                query: {
                    ...(tab !== 'aktif' ? { tab } : {}),
                    ...(query.trim() ? { q: query.trim() } : {}),
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const handleSearchSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            sirkulasiIndex.url({
                query: {
                    ...(activeTab !== 'aktif' ? { tab: activeTab } : {}),
                    ...(query.trim() ? { q: query.trim() } : {}),
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const openReturnDialog = (loan: SirkulasiAktifRow) => {
        const defaults: Record<number, string> = {};
        for (const item of loan.items) {
            defaults[item.id_buku] = 'baik';
        }
        setKondisiMap(defaults);
        setReturnTarget(loan);
    };

    const submitReturn = () => {
        if (!returnTarget) {
            return;
        }
        setSubmittingReturn(true);
        router.post(
            kembali.url(returnTarget.id_transaksi),
            { kondisi_per_buku: kondisiMap },
            {
                preserveScroll: true,
                onSuccess: () => setReturnTarget(null),
                onFinish: () => setSubmittingReturn(false),
            },
        );
    };

    const openPayDialog = (row: SirkulasiDendaRow) => {
        setMetodeBayar('tunai');
        setPayTarget(row);
    };

    const submitPay = () => {
        if (!payTarget) {
            return;
        }
        setSubmittingPay(true);
        router.post(
            bayarDenda.url(payTarget.id_transaksi),
            {
                metode_pembayaran: metodeBayar,
                nominal_bayar: payTarget.nominal_denda,
            },
            {
                preserveScroll: true,
                onSuccess: () => setPayTarget(null),
                onFinish: () => setSubmittingPay(false),
            },
        );
    };

    const toggleBook = (idBuku: number) => {
        setSelectedBookIds((prev) =>
            prev.includes(idBuku)
                ? prev.filter((id) => id !== idBuku)
                : [...prev, idBuku],
        );
    };

    const submitManual = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setSubmittingManual(true);
        router.post(
            pinjamManual.url(),
            {
                nim_nip: selectedNimNip,
                buku_ids: selectedBookIds,
            },
            {
                preserveScroll: true,
                onSuccess: () => setSelectedBookIds([]),
                onFinish: () => setSubmittingManual(false),
            },
        );
    };

    const handleCancelWaitlist = (idWaitlist: number) => {
        setCancelingId(idWaitlist);
        router.post(
            batalAntrean.url(idWaitlist),
            {},
            {
                preserveScroll: true,
                onFinish: () => setCancelingId(null),
            },
        );
    };

    return (
        <>
            <Head title="Loket Sirkulasi - SiMPus" />

            <div className="flex flex-col gap-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex flex-col gap-1">
                        <h1 className="text-[24px] font-bold tracking-[-0.03em] text-foreground sm:text-[28px]">
                            Loket sirkulasi
                        </h1>
                        <p className="text-[14px] text-muted-foreground">
                            Layani peminjaman manual, verifikasi pengembalian
                            fisik, pelunasan denda, dan antrean buku.
                        </p>
                    </div>
                    <Button
                        type="button"
                        onClick={() => switchTab('manual')}
                        className="rounded-full px-5 font-semibold"
                    >
                        <Plus data-icon="inline-start" />
                        Transaksi manual
                    </Button>
                </div>

                {/* Summary Strip */}
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <SirkulasiCard className="p-4 sm:p-5">
                        <span className="text-[12px] font-medium text-muted-foreground">
                            Pinjaman aktif
                        </span>
                        <p className="mt-1 text-[26px] font-bold tracking-[-0.03em] text-foreground tabular-nums">
                            {ringkasan.aktif_count}
                        </p>
                    </SirkulasiCard>
                    <SirkulasiCard className="p-4 sm:p-5">
                        <span className="text-[12px] font-medium text-muted-foreground">
                            Terlambat
                        </span>
                        <p
                            className={cn(
                                'mt-1 text-[26px] font-bold tracking-[-0.03em] tabular-nums',
                                ringkasan.terlambat_count > 0
                                    ? 'text-[#D9534F]'
                                    : 'text-foreground',
                            )}
                        >
                            {ringkasan.terlambat_count}
                        </p>
                    </SirkulasiCard>
                    <SirkulasiCard className="p-4 sm:p-5">
                        <span className="text-[12px] font-medium text-muted-foreground">
                            Denda belum bayar
                        </span>
                        <p className="mt-1 text-[20px] font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[24px]">
                            {currencyFmt.format(
                                ringkasan.denda_belum_bayar_total,
                            )}
                        </p>
                    </SirkulasiCard>
                    <SirkulasiCard className="p-4 sm:p-5">
                        <span className="text-[12px] font-medium text-muted-foreground">
                            Antrean aktif
                        </span>
                        <p className="mt-1 text-[26px] font-bold tracking-[-0.03em] text-foreground tabular-nums">
                            {ringkasan.antrean_count}
                        </p>
                    </SirkulasiCard>
                </div>

                {globalError && (
                    <Alert className="rounded-[18px] border-[#F4C7C3] bg-[#FDF1F0] text-[#B42318]">
                        <AlertTriangle aria-hidden="true" />
                        <AlertDescription className="text-current">
                            {globalError}
                        </AlertDescription>
                    </Alert>
                )}

                <SirkulasiCard className="p-4 sm:p-6">
                    {/* Search + Tabs */}
                    <div className="flex flex-col gap-4 border-b border-border pb-4">
                        <div className="flex [scrollbar-width:none] items-center gap-1.5 overflow-x-auto [&::-webkit-scrollbar]:hidden">
                            {tabs.map((tab) => {
                                const isActive = activeTab === tab.key;
                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => switchTab(tab.key)}
                                        className={cn(
                                            'inline-flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-[13px] font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                                            isActive
                                                ? 'bg-primary text-primary-foreground'
                                                : 'bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                                        )}
                                    >
                                        <span>{tab.label}</span>
                                        {tab.key !== 'manual' && (
                                            <span
                                                className={cn(
                                                    'rounded-full px-2 py-0.5 text-[11px] tabular-nums',
                                                    isActive
                                                        ? 'bg-white/20 text-white'
                                                        : 'bg-muted text-muted-foreground',
                                                )}
                                            >
                                                {tab.count}
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>

                        {activeTab !== 'manual' && (
                            <form
                                onSubmit={handleSearchSubmit}
                                className="flex flex-wrap items-center gap-2"
                            >
                                <div className="relative min-w-0 flex-1">
                                    <Search
                                        className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <input
                                        type="search"
                                        value={query}
                                        onChange={(e) =>
                                            setQuery(e.target.value)
                                        }
                                        placeholder="Cari ID transaksi, NIM/NIP, nama, atau judul buku"
                                        className="h-[40px] w-full rounded-full border border-border bg-background pr-4 pl-10 text-[13px] text-foreground placeholder:text-muted-foreground focus-visible:outline-2 focus-visible:outline-ring"
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    className="h-[40px] rounded-full px-4"
                                >
                                    Cari
                                </Button>
                                {search && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="h-[40px] rounded-full px-3"
                                        onClick={() => {
                                            setQuery('');
                                            router.get(
                                                sirkulasiIndex.url({
                                                    query:
                                                        activeTab !== 'aktif'
                                                            ? { tab: activeTab }
                                                            : {},
                                                }),
                                            );
                                        }}
                                    >
                                        Reset
                                    </Button>
                                )}
                            </form>
                        )}
                    </div>

                    {/* Tab: Aktif */}
                    {activeTab === 'aktif' && (
                        <div className="mt-4 flex flex-col gap-3">
                            {pinjamanAktif.length === 0 ? (
                                <div className="flex flex-col items-center gap-2 py-12 text-center">
                                    <ArrowLeftRight className="size-8 text-muted-foreground" />
                                    <p className="font-semibold text-foreground">
                                        Tidak ada pinjaman aktif
                                    </p>
                                    <p className="text-[13px] text-muted-foreground">
                                        Transaksi peminjaman yang sedang
                                        berjalan akan tampil di sini.
                                    </p>
                                </div>
                            ) : (
                                pinjamanAktif.map((loan) => (
                                    <div
                                        key={loan.id_transaksi}
                                        className="flex flex-col gap-3 rounded-[18px] border border-border bg-background p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div className="flex min-w-0 flex-col gap-0.5">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="text-[14px] font-bold text-foreground tabular-nums">
                                                        {loan.id_transaksi}
                                                    </span>
                                                    <StatusTag
                                                        tone={
                                                            loan.status_efektif ===
                                                            'terlambat'
                                                                ? 'coral'
                                                                : 'mint'
                                                        }
                                                        label={
                                                            loan.status_efektif ===
                                                            'terlambat'
                                                                ? `Terlambat ${loan.hari_terlambat} hari`
                                                                : 'Dipinjam'
                                                        }
                                                    />
                                                    <StatusTag
                                                        tone="neutral"
                                                        label={formatMetode(
                                                            loan.metode_deteksi,
                                                        )}
                                                    />
                                                </div>
                                                <p className="text-[13px] text-muted-foreground">
                                                    <strong className="text-foreground">
                                                        {loan.nama_peminjam}
                                                    </strong>{' '}
                                                    · {loan.nim_nip} (
                                                    {formatJenisAnggota(
                                                        loan.jenis_anggota,
                                                    )}
                                                    )
                                                </p>
                                                <p className="text-[12px] text-muted-foreground tabular-nums">
                                                    Pinjam{' '}
                                                    {loan.tanggal_pinjam_label}{' '}
                                                    · Jatuh tempo{' '}
                                                    {loan.tanggal_kembali_label}{' '}
                                                    · Perpanjangan{' '}
                                                    {loan.jumlah_extend}×
                                                </p>
                                            </div>
                                            <Button
                                                type="button"
                                                size="sm"
                                                className="rounded-full px-4"
                                                onClick={() =>
                                                    openReturnDialog(loan)
                                                }
                                            >
                                                <Undo2 data-icon="inline-start" />
                                                Verifikasi kembali
                                            </Button>
                                        </div>

                                        <ul className="divide-y divide-border rounded-[12px] border border-border bg-card px-3">
                                            {loan.items.map((item) => (
                                                <li
                                                    key={item.id_detail}
                                                    className="flex flex-wrap items-center justify-between gap-2 py-2 text-[13px]"
                                                >
                                                    <span className="font-medium text-foreground">
                                                        {item.judul}
                                                    </span>
                                                    <span className="text-[12px] text-muted-foreground tabular-nums">
                                                        {item.kode_inventaris ??
                                                            `Buku #${item.id_buku}`}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>

                                        {loan.estimasi_denda > 0 && (
                                            <p className="text-[12px] font-medium text-[#B42318] tabular-nums">
                                                Estimasi denda berjalan:{' '}
                                                {currencyFmt.format(
                                                    loan.estimasi_denda,
                                                )}{' '}
                                                (ditagih final saat pengembalian
                                                fisik).
                                            </p>
                                        )}
                                    </div>
                                ))
                            )}
                        </div>
                    )}

                    {/* Tab: Denda */}
                    {activeTab === 'denda' && (
                        <div className="mt-4 overflow-x-auto">
                            {dendaList.length === 0 ? (
                                <div className="flex flex-col items-center gap-2 py-12 text-center">
                                    <ReceiptText className="size-8 text-muted-foreground" />
                                    <p className="font-semibold text-foreground">
                                        Belum ada catatan denda
                                    </p>
                                </div>
                            ) : (
                                <table className="w-full min-w-[640px] border-collapse text-left text-[13px]">
                                    <thead>
                                        <tr className="border-b border-border text-[12px] font-semibold text-muted-foreground">
                                            <th className="py-2.5 pr-4">
                                                Transaksi
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Peminjam
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Terlambat
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Nominal
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Status
                                            </th>
                                            <th className="py-2.5 text-right">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {dendaList.map((row) => (
                                            <tr key={row.id_denda}>
                                                <td className="py-3 pr-4 font-semibold text-foreground tabular-nums">
                                                    {row.id_transaksi}
                                                </td>
                                                <td className="py-3 pr-4">
                                                    <div className="font-medium text-foreground">
                                                        {row.nama_peminjam}
                                                    </div>
                                                    <div className="text-[12px] text-muted-foreground tabular-nums">
                                                        {row.nim_nip}
                                                    </div>
                                                </td>
                                                <td className="py-3 pr-4 text-muted-foreground tabular-nums">
                                                    {row.jumlah_hari_terlambat}{' '}
                                                    hari
                                                </td>
                                                <td className="py-3 pr-4 font-bold text-foreground tabular-nums">
                                                    {currencyFmt.format(
                                                        row.nominal_denda,
                                                    )}
                                                </td>
                                                <td className="py-3 pr-4">
                                                    <StatusTag
                                                        tone={
                                                            row.status_pembayaran ===
                                                            'lunas'
                                                                ? 'mint'
                                                                : 'coral'
                                                        }
                                                        label={
                                                            row.status_pembayaran ===
                                                            'lunas'
                                                                ? `Lunas (${formatMetodeBayar(row.metode_pembayaran)})`
                                                                : 'Belum bayar'
                                                        }
                                                    />
                                                </td>
                                                <td className="py-3 text-right">
                                                    {row.status_pembayaran ===
                                                    'lunas' ? (
                                                        <span className="text-[12px] text-muted-foreground tabular-nums">
                                                            {row.tanggal_bayar_label ??
                                                                '—'}
                                                        </span>
                                                    ) : (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            className="rounded-full px-4"
                                                            onClick={() =>
                                                                openPayDialog(
                                                                    row,
                                                                )
                                                            }
                                                        >
                                                            Catat lunas
                                                        </Button>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </div>
                    )}

                    {/* Tab: Antrean */}
                    {activeTab === 'antrean' && (
                        <div className="mt-4 overflow-x-auto">
                            {antrean.length === 0 ? (
                                <div className="flex flex-col items-center gap-2 py-12 text-center">
                                    <Clock3 className="size-8 text-muted-foreground" />
                                    <p className="font-semibold text-foreground">
                                        Tidak ada antrean aktif
                                    </p>
                                </div>
                            ) : (
                                <table className="w-full min-w-[640px] border-collapse text-left text-[13px]">
                                    <thead>
                                        <tr className="border-b border-border text-[12px] font-semibold text-muted-foreground">
                                            <th className="py-2.5 pr-4">
                                                Buku
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Pemohon
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Tanggal
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Status
                                            </th>
                                            <th className="py-2.5 text-right">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {antrean.map((row) => (
                                            <tr key={row.id_waitlist}>
                                                <td className="py-3 pr-4">
                                                    <div className="font-semibold text-foreground">
                                                        {row.judul}
                                                    </div>
                                                    <div className="text-[12px] text-muted-foreground tabular-nums">
                                                        Stok {row.tersedia}/
                                                        {row.jumlah_eksemplar}
                                                    </div>
                                                </td>
                                                <td className="py-3 pr-4">
                                                    <div className="font-medium text-foreground">
                                                        {row.nama_lengkap}
                                                    </div>
                                                    <div className="text-[12px] text-muted-foreground tabular-nums">
                                                        {row.nim_nip} ·{' '}
                                                        {formatJenisAnggota(
                                                            row.jenis_anggota,
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="py-3 pr-4 text-muted-foreground tabular-nums">
                                                    {row.tanggal_request_label}
                                                </td>
                                                <td className="py-3 pr-4">
                                                    <StatusTag
                                                        tone={
                                                            row.status ===
                                                            'tersedia'
                                                                ? 'mint'
                                                                : 'yellow'
                                                        }
                                                        label={
                                                            row.status ===
                                                            'tersedia'
                                                                ? 'Siap diambil'
                                                                : 'Menunggu'
                                                        }
                                                    />
                                                </td>
                                                <td className="py-3 text-right">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        className="rounded-full px-3"
                                                        disabled={
                                                            cancelingId ===
                                                            row.id_waitlist
                                                        }
                                                        onClick={() =>
                                                            handleCancelWaitlist(
                                                                row.id_waitlist,
                                                            )
                                                        }
                                                    >
                                                        <X data-icon="inline-start" />
                                                        Batalkan
                                                    </Button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </div>
                    )}

                    {/* Tab: Riwayat */}
                    {activeTab === 'riwayat' && (
                        <div className="mt-4 overflow-x-auto">
                            {riwayatPinjaman.length === 0 ? (
                                <div className="flex flex-col items-center gap-2 py-12 text-center">
                                    <History className="size-8 text-muted-foreground" />
                                    <p className="font-semibold text-foreground">
                                        Belum ada riwayat pengembalian
                                    </p>
                                </div>
                            ) : (
                                <table className="w-full min-w-[640px] border-collapse text-left text-[13px]">
                                    <thead>
                                        <tr className="border-b border-border text-[12px] font-semibold text-muted-foreground">
                                            <th className="py-2.5 pr-4">
                                                Transaksi
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Peminjam
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Periode
                                            </th>
                                            <th className="py-2.5 pr-4">
                                                Buku
                                            </th>
                                            <th className="py-2.5 text-right">
                                                Denda
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {riwayatPinjaman.map((row) => (
                                            <tr key={row.id_transaksi}>
                                                <td className="py-3 pr-4 font-semibold text-foreground tabular-nums">
                                                    {row.id_transaksi}
                                                </td>
                                                <td className="py-3 pr-4">
                                                    <div className="font-medium text-foreground">
                                                        {row.nama_peminjam}
                                                    </div>
                                                    <div className="text-[12px] text-muted-foreground tabular-nums">
                                                        {row.nim_nip}
                                                    </div>
                                                </td>
                                                <td className="py-3 pr-4 text-[12px] text-muted-foreground tabular-nums">
                                                    {row.tanggal_pinjam_label} →{' '}
                                                    {row.tanggal_kembali_aktual_label ??
                                                        row.tanggal_kembali_rencana_label}
                                                </td>
                                                <td className="py-3 pr-4 text-foreground">
                                                    {row.items
                                                        .map((i) => i.judul)
                                                        .join(', ')}
                                                </td>
                                                <td className="py-3 text-right font-semibold tabular-nums">
                                                    {currencyFmt.format(
                                                        row.total_denda,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </div>
                    )}

                    {/* Tab: Pinjam Manual */}
                    {activeTab === 'manual' && (
                        <form
                            onSubmit={submitManual}
                            className="mt-5 flex flex-col gap-5"
                        >
                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="manual-peminjam"
                                    className="text-[13px] font-semibold text-foreground"
                                >
                                    Peminjam aktif (mahasiswa / dosen)
                                </label>
                                <select
                                    id="manual-peminjam"
                                    value={selectedNimNip}
                                    onChange={(e) =>
                                        setSelectedNimNip(e.target.value)
                                    }
                                    className="h-[42px] max-w-md rounded-xl border border-border bg-background px-3 text-[13px] text-foreground focus-visible:outline-2 focus-visible:outline-ring"
                                >
                                    {peminjamOptions.map((a) => (
                                        <option
                                            key={a.id_anggota}
                                            value={a.nim_nip}
                                        >
                                            {a.nama_lengkap} · {a.nim_nip} (
                                            {formatJenisAnggota(
                                                a.jenis_anggota,
                                            )}
                                            )
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="flex flex-col gap-2">
                                <span className="text-[13px] font-semibold text-foreground">
                                    Pilih buku tersedia (
                                    {selectedBookIds.length} dipilih)
                                </span>
                                {bukuOptions.length === 0 ? (
                                    <p className="text-[13px] text-muted-foreground">
                                        Tidak ada koleksi fisik siap pinjam saat
                                        ini.
                                    </p>
                                ) : (
                                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                        {bukuOptions.map((b) => {
                                            const checked =
                                                selectedBookIds.includes(
                                                    b.id_buku,
                                                );
                                            return (
                                                <label
                                                    key={b.id_buku}
                                                    className={cn(
                                                        'flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition-colors',
                                                        checked
                                                            ? 'border-primary bg-primary/5'
                                                            : 'border-border bg-background hover:bg-muted/40',
                                                    )}
                                                >
                                                    <input
                                                        type="checkbox"
                                                        checked={checked}
                                                        onChange={() =>
                                                            toggleBook(
                                                                b.id_buku,
                                                            )
                                                        }
                                                        className="mt-1 size-4 accent-primary"
                                                    />
                                                    <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                                        <span className="text-[13px] font-semibold text-foreground">
                                                            {b.judul}
                                                        </span>
                                                        <span className="text-[12px] text-muted-foreground tabular-nums">
                                                            {b.pengarang} · Stok{' '}
                                                            {b.tersedia}/
                                                            {b.jumlah_eksemplar}
                                                            {b.lokasi_rak
                                                                ? ` · ${b.lokasi_rak}`
                                                                : ''}
                                                        </span>
                                                    </div>
                                                </label>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-wrap justify-end gap-2 border-t border-border pt-4">
                                <Button
                                    type="submit"
                                    disabled={
                                        submittingManual ||
                                        !selectedNimNip ||
                                        selectedBookIds.length === 0
                                    }
                                    className="rounded-full px-6 font-semibold"
                                >
                                    <CheckCircle2 data-icon="inline-start" />
                                    {submittingManual
                                        ? 'Menyimpan...'
                                        : `Simpan peminjaman (${selectedBookIds.length} buku)`}
                                </Button>
                            </div>
                        </form>
                    )}
                </SirkulasiCard>
            </div>

            {/* Dialog: Verifikasi Pengembalian Fisik */}
            <Dialog
                open={returnTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setReturnTarget(null);
                    }
                }}
            >
                <DialogContent className="internal-shell rounded-[22px] border border-border sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="text-[19px] font-bold">
                            Verifikasi pengembalian fisik
                        </DialogTitle>
                        <DialogDescription className="text-[13px] text-muted-foreground">
                            {returnTarget
                                ? `${returnTarget.id_transaksi} · ${returnTarget.nama_peminjam} (${returnTarget.nim_nip})`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>

                    {returnTarget && (
                        <div className="flex flex-col gap-4">
                            <ul className="divide-y divide-border rounded-xl border border-border">
                                {returnTarget.items.map((item) => (
                                    <li
                                        key={item.id_detail}
                                        className="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="min-w-0">
                                            <p className="text-[13px] font-semibold text-foreground">
                                                {item.judul}
                                            </p>
                                            <p className="text-[12px] text-muted-foreground tabular-nums">
                                                {item.kode_inventaris ??
                                                    `Buku #${item.id_buku}`}
                                            </p>
                                        </div>
                                        <select
                                            aria-label={`Kondisi ${item.judul}`}
                                            value={
                                                kondisiMap[item.id_buku] ??
                                                'baik'
                                            }
                                            onChange={(e) =>
                                                setKondisiMap((prev) => ({
                                                    ...prev,
                                                    [item.id_buku]:
                                                        e.target.value,
                                                }))
                                            }
                                            className="h-9 rounded-lg border border-border bg-background px-2.5 text-[13px] text-foreground"
                                        >
                                            <option value="baik">
                                                Baik (pulih stok)
                                            </option>
                                            <option value="rusak_ringan">
                                                Rusak ringan (perbaikan)
                                            </option>
                                            <option value="rusak_berat">
                                                Rusak berat (perbaikan)
                                            </option>
                                        </select>
                                    </li>
                                ))}
                            </ul>

                            {returnTarget.estimasi_denda > 0 && (
                                <p className="rounded-xl bg-[#FDF1F0] px-3.5 py-2.5 text-[12px] font-medium text-[#B42318] tabular-nums">
                                    Denda keterlambatan akan dicatat sebesar{' '}
                                    {currencyFmt.format(
                                        returnTarget.estimasi_denda,
                                    )}{' '}
                                    (status: belum bayar).
                                </p>
                            )}

                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="rounded-full"
                                    onClick={() => setReturnTarget(null)}
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="button"
                                    className="rounded-full px-5 font-semibold"
                                    disabled={submittingReturn}
                                    onClick={submitReturn}
                                >
                                    {submittingReturn
                                        ? 'Memproses...'
                                        : 'Konfirmasi kembali'}
                                </Button>
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Dialog: Pelunasan Denda */}
            <Dialog
                open={payTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPayTarget(null);
                    }
                }}
            >
                <DialogContent className="internal-shell rounded-[22px] border border-border sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-[19px] font-bold">
                            Konfirmasi pelunasan denda
                        </DialogTitle>
                        <DialogDescription className="text-[13px] text-muted-foreground">
                            {payTarget
                                ? `${payTarget.id_transaksi} · ${payTarget.nama_peminjam}`
                                : ''}
                        </DialogDescription>
                    </DialogHeader>

                    {payTarget && (
                        <div className="flex flex-col gap-4">
                            <div className="rounded-xl bg-background p-3.5 text-center">
                                <span className="text-[12px] text-muted-foreground">
                                    Nominal pelunasan penuh
                                </span>
                                <p className="mt-0.5 text-[24px] font-bold text-foreground tabular-nums">
                                    {currencyFmt.format(
                                        payTarget.nominal_denda,
                                    )}
                                </p>
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="metode-bayar"
                                    className="text-[13px] font-semibold text-foreground"
                                >
                                    Metode pembayaran
                                </label>
                                <select
                                    id="metode-bayar"
                                    value={metodeBayar}
                                    onChange={(e) =>
                                        setMetodeBayar(
                                            e.target.value as
                                                | 'tunai'
                                                | 'transfer',
                                        )
                                    }
                                    className="h-10 rounded-xl border border-border bg-background px-3 text-[13px] text-foreground"
                                >
                                    <option value="tunai">Tunai</option>
                                    <option value="transfer">
                                        Transfer bank
                                    </option>
                                </select>
                            </div>

                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="rounded-full"
                                    onClick={() => setPayTarget(null)}
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="button"
                                    className="rounded-full px-5 font-semibold"
                                    disabled={submittingPay}
                                    onClick={submitPay}
                                >
                                    {submittingPay
                                        ? 'Menyimpan...'
                                        : 'Konfirmasi lunas'}
                                </Button>
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

PetugasSirkulasiIndex.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: internalDashboard(),
        },
        {
            title: 'Loket Sirkulasi',
            href: sirkulasiIndex(),
        },
    ],
};
