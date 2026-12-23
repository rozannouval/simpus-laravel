import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    Calendar,
    ChevronRight,
    Clock,
    QrCode,
    ScanLine,
    Search,
    Users,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import {
    type AvailabilitySegment,
    BookAvailabilityDonut,
    CirculationAreaChart,
    type CirculationPoint,
    type OnTimeMonthItem,
    OnTimeReturnRings,
} from '@/components/simpus/internal-charts';
import {
    InternalStatusPill,
    PastelAvatar,
} from '@/components/simpus/internal-ui';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { dashboard as internalDashboard } from '@/routes/internal';
import {
    index as anggotaIndex,
    show as anggotaShow,
} from '@/routes/petugas/anggota';
import { index as imporIndex } from '@/routes/petugas/impor-anggota';
import { index as koleksiIndex } from '@/routes/petugas/koleksi';

type Ringkasan = {
    anggota_total: number;
    anggota_aktif: number;
    koleksi_total: number;
    eksemplar_total: number;
    peminjaman_aktif: number;
    terlambat_count: number;
    pinjaman_periode: number;
    keterlambatan_periode: number;
    denda_lunas_periode: number;
};

type SirkulasiHariIni = {
    total: number;
    pinjam: number;
    kembali: number;
};

type KetersediaanBuku = {
    mode: 'eksemplar' | 'koleksi';
    total: number;
    segments: AvailabilitySegment[];
};

type AktivitasSirkulasi = {
    hari: 7 | 30;
    satuan: string;
    total_unit: number;
    total_pinjam: number;
    total_kembali: number;
    points: CirculationPoint[];
};

type TransaksiTerkiniRow = {
    id_detail: number;
    id_transaksi: string;
    id_anggota: string;
    nama_lengkap: string;
    judul_buku: string;
    aktivitas: 'peminjaman' | 'pengembalian';
    waktu: string;
};

type DistribusiItem = {
    jenis: string;
    label: string;
    jumlah_judul: number;
    total_eksemplar: number;
    total_tersedia: number;
};

type KoleksiRingkasRow = {
    id_buku: number;
    judul: string;
    jenis_label: string;
    lokasi_rak: string;
    jumlah_eksemplar: number;
    tersedia: number;
    total_pinjam: number;
};

type Props = {
    periode: 'bulan' | 'triwulan' | 'tahun';
    hari: 7 | 30;
    ringkasan: Ringkasan;
    sirkulasiHariIni: SirkulasiHariIni;
    ketersediaanBuku: KetersediaanBuku;
    kembaliTepatWaktu: OnTimeMonthItem[];
    aktivitasSirkulasi: AktivitasSirkulasi;
    transaksiTerkini: TransaksiTerkiniRow[];
    distribusiKoleksi: DistribusiItem[];
    koleksiRingkas: KoleksiRingkasRow[];
};

const numberFmt = new Intl.NumberFormat('id-ID');

const currencyFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

const PERIODE_LABELS: Record<'bulan' | 'triwulan' | 'tahun', string> = {
    bulan: 'Bulan',
    triwulan: 'Triwulan',
    tahun: 'Tahun',
};

const PERIODE_DESC: Record<'bulan' | 'triwulan' | 'tahun', string> = {
    bulan: 'Bulan ini',
    triwulan: '3 bulan terakhir',
    tahun: 'Tahun ini',
};

export default function InternalDashboard({
    periode,
    hari,
    ringkasan,
    sirkulasiHariIni,
    ketersediaanBuku,
    kembaliTepatWaktu,
    aktivitasSirkulasi,
    transaksiTerkini,
    distribusiKoleksi,
    koleksiRingkas,
}: Props) {
    const { auth } = usePage().props;
    const isReadOnly = Boolean(auth.internal?.permissions.is_read_only);
    const [scanOpen, setScanOpen] = useState(false);
    const [memberLookup, setMemberLookup] = useState('');

    const handleDayRangeChange = (nextHari: 7 | 30) => {
        if (nextHari === hari) {
            return;
        }
        router.get(
            internalDashboard.url({ query: { hari: nextHari } }),
            {},
            { preserveScroll: true, replace: true },
        );
    };

    const handlePeriodChange = (next: 'bulan' | 'triwulan' | 'tahun') => {
        if (next === periode) {
            return;
        }
        router.get(
            internalDashboard.url({ query: { periode: next } }),
            {},
            { preserveScroll: true, replace: true },
        );
    };

    const handleLookupSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const trimmed = memberLookup.trim();
        setScanOpen(false);
        router.get(
            trimmed
                ? anggotaIndex.url({ query: { q: trimmed } })
                : anggotaIndex.url(),
        );
    };

    if (!isReadOnly) {
        return (
            <>
                <Head title="Dashboard Petugas" />

                <div className="flex flex-col gap-[18px]">
                    {/* Top Row: 3 Equal Cards */}
                    <section
                        aria-label="Ringkasan operasional hari ini"
                        className="grid grid-cols-1 gap-[18px] md:grid-cols-2 xl:grid-cols-3"
                    >
                        {/* 1. Sirkulasi hari ini */}
                        <div className="internal-card flex min-h-[196px] flex-col justify-between p-5">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                    Sirkulasi hari ini
                                </h2>
                                <Link
                                    href={anggotaIndex()}
                                    aria-label="Lihat daftar anggota"
                                    className="inline-flex size-8 items-center justify-center rounded-full bg-background text-foreground transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    <ArrowUpRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </div>

                            <div className="my-2 flex flex-col gap-2">
                                <div className="flex items-baseline gap-2.5">
                                    <span className="text-[42px] leading-none font-bold tracking-[-0.04em] text-foreground tabular-nums">
                                        {numberFmt.format(
                                            sirkulasiHariIni.total,
                                        )}
                                    </span>
                                    <span className="text-[14px] text-muted-foreground">
                                        transaksi
                                    </span>
                                </div>

                                <div className="flex flex-wrap items-center gap-x-5 gap-y-1 text-[13px] text-foreground">
                                    <span className="inline-flex items-center gap-2 tabular-nums">
                                        <span
                                            aria-hidden="true"
                                            className="size-2 rounded-full bg-[#009C90]"
                                        />
                                        {numberFmt.format(
                                            sirkulasiHariIni.pinjam,
                                        )}{' '}
                                        pinjam
                                    </span>
                                    <span className="inline-flex items-center gap-2 tabular-nums">
                                        <span
                                            aria-hidden="true"
                                            className="size-2 rounded-full bg-[#FAC955]"
                                        />
                                        {numberFmt.format(
                                            sirkulasiHariIni.kembali,
                                        )}{' '}
                                        kembali
                                    </span>
                                </div>
                            </div>

                            <Button
                                type="button"
                                onClick={() => setScanOpen(true)}
                                className="h-[42px] w-full rounded-full bg-primary text-[14px] font-bold text-primary-foreground hover:bg-primary/90"
                            >
                                <ScanLine
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Pindai buku
                            </Button>
                        </div>

                        {/* 2. Ketersediaan buku */}
                        <div className="internal-card flex min-h-[196px] flex-col justify-between p-5">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                    Ketersediaan buku
                                </h2>
                                <div className="flex items-center gap-2">
                                    <span className="text-[12px] text-muted-foreground tabular-nums">
                                        {numberFmt.format(
                                            ketersediaanBuku.total,
                                        )}{' '}
                                        {ketersediaanBuku.mode === 'eksemplar'
                                            ? 'salinan'
                                            : 'unit'}
                                    </span>
                                    <Link
                                        href={koleksiIndex()}
                                        aria-label="Kelola daftar koleksi"
                                        className="inline-flex size-8 items-center justify-center rounded-full bg-background text-foreground transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        <ArrowUpRight
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </div>
                            </div>

                            <BookAvailabilityDonut
                                segments={ketersediaanBuku.segments}
                                total={ketersediaanBuku.total}
                            />
                        </div>

                        {/* 3. Kembali tepat waktu */}
                        <div className="internal-card flex min-h-[196px] flex-col justify-between p-5 md:col-span-2 xl:col-span-1">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                    Kembali tepat waktu
                                </h2>
                                <span className="text-[12px] text-muted-foreground">
                                    3 bulan
                                </span>
                            </div>

                            <OnTimeReturnRings months={kembaliTepatWaktu} />
                        </div>
                    </section>

                    {/* Middle Row: 2 Stacked KPIs Left + Wide Area Chart Right */}
                    <section
                        aria-label="Statistik anggota dan aktivitas sirkulasi"
                        className="grid grid-cols-1 gap-[18px] xl:grid-cols-12"
                    >
                        <div className="grid grid-cols-1 gap-[18px] sm:grid-cols-2 xl:col-span-4 xl:grid-cols-1">
                            {/* Anggota aktif */}
                            <div className="internal-card flex min-h-[139px] flex-col justify-between p-5">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-3">
                                        <span
                                            aria-hidden="true"
                                            className="flex size-9 shrink-0 items-center justify-center rounded-full bg-[#E1F7F2] text-[#005B56] dark:bg-[#12332C] dark:text-[#7CE8D5]"
                                        >
                                            <Users
                                                className="size-[18px]"
                                                strokeWidth={1.85}
                                            />
                                        </span>
                                        <h2 className="text-[15px] font-bold tracking-[-0.02em] text-foreground">
                                            Anggota aktif
                                        </h2>
                                    </div>
                                    <Link
                                        href={anggotaIndex.url({
                                            query: { status: 'aktif' },
                                        })}
                                        aria-label="Lihat daftar anggota aktif"
                                        className="inline-flex size-8 items-center justify-center rounded-full bg-background text-foreground transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        <ArrowUpRight
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </div>

                                <div className="flex flex-col gap-0.5 pt-2">
                                    <span className="text-[33px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums">
                                        {numberFmt.format(
                                            ringkasan.anggota_aktif,
                                        )}
                                    </span>
                                    <span className="text-[12px] text-muted-foreground tabular-nums">
                                        Dari{' '}
                                        {numberFmt.format(
                                            ringkasan.anggota_total,
                                        )}{' '}
                                        anggota
                                    </span>
                                </div>
                            </div>

                            {/* Terlambat */}
                            <div className="internal-card flex min-h-[139px] flex-col justify-between p-5">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-3">
                                        <span
                                            aria-hidden="true"
                                            className="flex size-9 shrink-0 items-center justify-center rounded-full bg-[#FFF1EB] text-[#B84D38] dark:bg-[#3A1F19] dark:text-[#F8B3A1]"
                                        >
                                            <Clock
                                                className="size-[18px]"
                                                strokeWidth={1.85}
                                            />
                                        </span>
                                        <h2 className="text-[15px] font-bold tracking-[-0.02em] text-foreground">
                                            Terlambat
                                        </h2>
                                    </div>
                                    <a
                                        href="#transaksi-terkini"
                                        aria-label="Lihat transaksi terkini"
                                        className="inline-flex size-8 items-center justify-center rounded-full bg-background text-foreground transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        <ArrowUpRight
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </a>
                                </div>

                                <div className="flex flex-col gap-0.5 pt-2">
                                    <span className="text-[33px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums">
                                        {numberFmt.format(
                                            ringkasan.terlambat_count,
                                        )}
                                    </span>
                                    <span className="text-[12px] text-muted-foreground">
                                        Buku belum kembali
                                    </span>
                                </div>
                            </div>
                        </div>

                        {/* Aktivitas sirkulasi wide card */}
                        <div className="internal-card flex min-h-[296px] flex-col justify-between p-5 xl:col-span-8">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="text-[18px] font-bold tracking-[-0.02em] text-foreground">
                                    Aktivitas sirkulasi
                                </h2>

                                <div
                                    role="group"
                                    aria-label="Pilih rentang hari aktivitas"
                                    className="inline-flex items-center gap-1 rounded-full bg-background p-1"
                                >
                                    {([7, 30] as const).map((range) => {
                                        const active = hari === range;
                                        return (
                                            <button
                                                key={range}
                                                type="button"
                                                aria-pressed={active}
                                                onClick={() =>
                                                    handleDayRangeChange(range)
                                                }
                                                className={cn(
                                                    'inline-flex h-[30px] items-center gap-1.5 rounded-full px-3 text-[12px] font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring',
                                                    active
                                                        ? 'bg-card text-foreground shadow-xs'
                                                        : 'text-muted-foreground hover:text-foreground',
                                                )}
                                            >
                                                <Calendar
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                {range} hari
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="mt-2 flex flex-wrap items-end justify-between gap-2">
                                <div className="flex items-baseline gap-2">
                                    <span className="text-[28px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums">
                                        {numberFmt.format(
                                            aktivitasSirkulasi.total_unit,
                                        )}
                                    </span>
                                    <span className="text-[13px] text-muted-foreground">
                                        {aktivitasSirkulasi.satuan}
                                    </span>
                                </div>

                                <div className="flex items-center gap-4 text-[12px] text-muted-foreground">
                                    <span className="inline-flex items-center gap-1.5">
                                        <span
                                            aria-hidden="true"
                                            className="size-2 rounded-full bg-[#009C90]"
                                        />
                                        Peminjaman (
                                        <span className="font-bold text-foreground tabular-nums">
                                            {numberFmt.format(
                                                aktivitasSirkulasi.total_pinjam,
                                            )}
                                        </span>
                                        )
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <span
                                            aria-hidden="true"
                                            className="size-2 rounded-full bg-[#31CDB9]"
                                        />
                                        Pengembalian (
                                        <span className="font-bold text-foreground tabular-nums">
                                            {numberFmt.format(
                                                aktivitasSirkulasi.total_kembali,
                                            )}
                                        </span>
                                        )
                                    </span>
                                </div>
                            </div>

                            <CirculationAreaChart
                                points={aktivitasSirkulasi.points}
                                hari={hari}
                            />
                        </div>
                    </section>

                    {/* Bottom Row: Transaksi terkini */}
                    <section
                        id="transaksi-terkini"
                        aria-labelledby="heading-transaksi-terkini"
                        className="internal-card flex flex-col gap-4 p-5"
                    >
                        <div className="flex items-center justify-between gap-3">
                            <h2
                                id="heading-transaksi-terkini"
                                className="text-[17px] font-bold tracking-[-0.02em] text-foreground"
                            >
                                Transaksi terkini
                            </h2>

                            <Link
                                href={anggotaIndex()}
                                className="inline-flex h-[34px] items-center gap-1.5 rounded-full bg-background px-4 text-[12px] font-bold text-foreground transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                <span>Lihat semua</span>
                                <ArrowRight
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>

                        {transaksiTerkini.length === 0 ? (
                            <div className="flex flex-col items-start justify-between gap-3 rounded-[16px] bg-background px-5 py-6 sm:flex-row sm:items-center">
                                <p className="text-[13px] text-muted-foreground">
                                    Belum ada transaksi peminjaman atau
                                    pengembalian tercatat. Anda dapat memeriksa
                                    daftar anggota atau mengimpor data BAAK.
                                </p>
                                <div className="flex shrink-0 flex-wrap gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        asChild
                                        className="rounded-full"
                                    >
                                        <Link href={anggotaIndex()}>
                                            Daftar anggota
                                        </Link>
                                    </Button>
                                    <Button
                                        size="sm"
                                        asChild
                                        className="rounded-full font-bold"
                                    >
                                        <Link href={imporIndex()}>
                                            Impor BAAK
                                        </Link>
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <>
                                {/* Desktop table */}
                                <div className="hidden overflow-x-auto md:block">
                                    <table className="w-full border-collapse text-left">
                                        <thead>
                                            <tr className="bg-background text-[13px] font-bold text-muted-foreground">
                                                <th
                                                    scope="col"
                                                    className="rounded-l-full py-2.5 pr-4 pl-5"
                                                >
                                                    Anggota
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="py-2.5 pr-4"
                                                >
                                                    Judul buku
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="py-2.5 pr-4"
                                                >
                                                    Aktivitas
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="py-2.5 pr-4"
                                                >
                                                    Waktu (WIB)
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="rounded-r-full py-2.5 pr-5 text-right"
                                                >
                                                    <span className="sr-only">
                                                        Detail
                                                    </span>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border text-[14px]">
                                            {transaksiTerkini.map((row) => (
                                                <tr
                                                    key={row.id_detail}
                                                    className="transition-colors hover:bg-background/60"
                                                >
                                                    <td className="py-3 pr-4 pl-5">
                                                        <Link
                                                            href={anggotaShow(
                                                                row.id_anggota,
                                                            )}
                                                            className="flex items-center gap-3 font-bold text-foreground hover:text-primary"
                                                        >
                                                            <PastelAvatar
                                                                name={
                                                                    row.nama_lengkap
                                                                }
                                                                seed={
                                                                    row.id_anggota
                                                                }
                                                                size="sm"
                                                            />
                                                            <span className="truncate">
                                                                {
                                                                    row.nama_lengkap
                                                                }
                                                            </span>
                                                        </Link>
                                                    </td>
                                                    <td className="py-3 pr-4 text-foreground">
                                                        {row.judul_buku}
                                                    </td>
                                                    <td className="py-3 pr-4 whitespace-nowrap">
                                                        <InternalStatusPill
                                                            tone={
                                                                row.aktivitas ===
                                                                'pengembalian'
                                                                    ? 'yellow'
                                                                    : 'mint'
                                                            }
                                                            label={
                                                                row.aktivitas ===
                                                                'pengembalian'
                                                                    ? 'Pengembalian'
                                                                    : 'Peminjaman'
                                                            }
                                                        />
                                                    </td>
                                                    <td className="py-3 pr-4 whitespace-nowrap text-muted-foreground tabular-nums">
                                                        {row.waktu}
                                                    </td>
                                                    <td className="py-3 pr-4 text-right">
                                                        <Link
                                                            href={anggotaShow(
                                                                row.id_anggota,
                                                            )}
                                                            aria-label={`Lihat rincian ${row.nama_lengkap}`}
                                                            className="inline-flex size-8 items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                                                        >
                                                            <ChevronRight
                                                                className="size-4"
                                                                aria-hidden="true"
                                                            />
                                                        </Link>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                {/* Mobile compact list */}
                                <ul className="flex flex-col divide-y divide-border md:hidden">
                                    {transaksiTerkini.map((row) => (
                                        <li key={row.id_detail}>
                                            <Link
                                                href={anggotaShow(
                                                    row.id_anggota,
                                                )}
                                                className="flex min-h-[56px] items-center gap-3 py-3"
                                            >
                                                <PastelAvatar
                                                    name={row.nama_lengkap}
                                                    seed={row.id_anggota}
                                                    size="sm"
                                                />
                                                <div className="flex min-w-0 flex-1 flex-col leading-tight">
                                                    <span className="truncate text-[14px] font-bold text-foreground">
                                                        {row.nama_lengkap}
                                                    </span>
                                                    <span className="mt-0.5 truncate text-[12px] text-muted-foreground">
                                                        {row.judul_buku} ·{' '}
                                                        {row.waktu}
                                                    </span>
                                                </div>
                                                <InternalStatusPill
                                                    tone={
                                                        row.aktivitas ===
                                                        'pengembalian'
                                                            ? 'yellow'
                                                            : 'mint'
                                                    }
                                                    label={
                                                        row.aktivitas ===
                                                        'pengembalian'
                                                            ? 'Kembali'
                                                            : 'Pinjam'
                                                    }
                                                />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </section>
                </div>

                {/* Honest Pindai Buku Dialog */}
                <Dialog open={scanOpen} onOpenChange={setScanOpen}>
                    <DialogContent className="internal-shell rounded-[22px] border border-border sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2 text-[20px] font-bold tracking-[-0.02em]">
                                <QrCode
                                    className="size-5 text-primary"
                                    aria-hidden="true"
                                />
                                Pindai buku
                            </DialogTitle>
                            <DialogDescription className="text-[13px] leading-relaxed text-muted-foreground">
                                Pemindaian QR sirkulasi belum diaktifkan karena
                                menunggu penyelesaian modul transaksi dan
                                keputusan format QR kampus (D02). Untuk saat
                                ini, cari anggota langsung untuk memeriksa
                                status dan riwayat pinjaman.
                            </DialogDescription>
                        </DialogHeader>

                        <form
                            onSubmit={handleLookupSubmit}
                            className="flex flex-col gap-3 pt-1"
                        >
                            <div className="relative">
                                <Label
                                    htmlFor="modal-cari-anggota"
                                    className="sr-only"
                                >
                                    Cari anggota dengan NIM, NIP, atau nama
                                </Label>
                                <Search
                                    className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <input
                                    id="modal-cari-anggota"
                                    type="search"
                                    value={memberLookup}
                                    onChange={(e) =>
                                        setMemberLookup(e.target.value)
                                    }
                                    placeholder="Ketik nama, NIM, NIP atau prodi…"
                                    className="h-11 w-full rounded-full bg-background pr-4 pl-10 text-[14px] text-foreground placeholder:text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-ring"
                                />
                            </div>
                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="rounded-full"
                                    onClick={() => setScanOpen(false)}
                                >
                                    Tutup
                                </Button>
                                <Button
                                    type="submit"
                                    className="rounded-full font-bold"
                                >
                                    Cari anggota
                                </Button>
                            </div>
                        </form>
                    </DialogContent>
                </Dialog>
            </>
        );
    }

    // Pimpinan Read-Only View
    const maxJudul = Math.max(
        1,
        ...distribusiKoleksi.map((d) => d.jumlah_judul),
    );

    return (
        <>
            <Head title="Ringkasan Laporan" />

            <div className="flex flex-col gap-[18px]">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-col">
                        <h1 className="text-[22px] leading-tight font-bold tracking-[-0.025em] text-foreground sm:text-[26px]">
                            Ringkasan laporan
                        </h1>
                        <span className="mt-0.5 text-[13px] text-muted-foreground">
                            Akses baca saja · {PERIODE_DESC[periode]}
                        </span>
                    </div>

                    <div
                        role="group"
                        aria-label="Pilih periode laporan"
                        className="inline-flex items-center gap-1 rounded-full bg-card p-1 shadow-[var(--internal-card-shadow)]"
                    >
                        {(['bulan', 'triwulan', 'tahun'] as const).map(
                            (item) => {
                                const active = periode === item;
                                return (
                                    <button
                                        key={item}
                                        type="button"
                                        aria-pressed={active}
                                        onClick={() => handlePeriodChange(item)}
                                        className={cn(
                                            'inline-flex h-[34px] items-center rounded-full px-4 text-[13px] font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring',
                                            active
                                                ? 'bg-primary text-primary-foreground'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {PERIODE_LABELS[item]}
                                    </button>
                                );
                            },
                        )}
                    </div>
                </div>

                {/* 4 KPI Strip */}
                <section
                    aria-label="Metrik periode laporan"
                    className="grid grid-cols-2 gap-3 sm:gap-[18px] lg:grid-cols-4"
                >
                    <div className="internal-card flex flex-col gap-1.5 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Pinjaman ({PERIODE_DESC[periode]})
                        </span>
                        <span className="text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[34px]">
                            {numberFmt.format(ringkasan.pinjaman_periode)}
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1.5 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Keterlambatan
                        </span>
                        <span className="text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[34px]">
                            {numberFmt.format(ringkasan.keterlambatan_periode)}
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1.5 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Denda diterima
                        </span>
                        <span className="text-[24px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[30px]">
                            {currencyFormatter.format(
                                ringkasan.denda_lunas_periode,
                            )}
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1.5 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Anggota aktif
                        </span>
                        <span className="text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[34px]">
                            {numberFmt.format(ringkasan.anggota_aktif)}
                        </span>
                    </div>
                </section>

                {/* Analytics Grid */}
                <section
                    id="analitik-koleksi"
                    aria-labelledby="heading-distribusi-koleksi"
                    className="grid grid-cols-1 gap-[18px] lg:grid-cols-12"
                >
                    <div className="flex flex-col gap-[18px] lg:col-span-5">
                        <div className="internal-card flex flex-col gap-3 p-5">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                    Ketersediaan buku
                                </h2>
                                <span className="text-[12px] text-muted-foreground tabular-nums">
                                    {numberFmt.format(ketersediaanBuku.total)}{' '}
                                    {ketersediaanBuku.mode === 'eksemplar'
                                        ? 'salinan'
                                        : 'unit'}
                                </span>
                            </div>
                            <BookAvailabilityDonut
                                segments={ketersediaanBuku.segments}
                                total={ketersediaanBuku.total}
                            />
                        </div>

                        <div className="internal-card flex flex-col gap-4 p-5">
                            <div className="flex flex-col gap-0.5">
                                <h2
                                    id="heading-distribusi-koleksi"
                                    className="text-[17px] font-bold tracking-[-0.02em] text-foreground"
                                >
                                    Distribusi koleksi
                                </h2>
                                <p className="text-[12px] text-muted-foreground tabular-nums">
                                    {numberFmt.format(ringkasan.koleksi_total)}{' '}
                                    judul ·{' '}
                                    {numberFmt.format(
                                        ringkasan.eksemplar_total,
                                    )}{' '}
                                    eksemplar tercatat
                                </p>
                            </div>

                            {distribusiKoleksi.length === 0 ? (
                                <p className="text-[13px] text-muted-foreground">
                                    Belum ada data koleksi untuk ditampilkan.
                                </p>
                            ) : (
                                <div className="flex flex-col gap-3.5">
                                    {distribusiKoleksi.map((item) => {
                                        const widthPercent = Math.max(
                                            8,
                                            Math.round(
                                                (item.jumlah_judul / maxJudul) *
                                                    100,
                                            ),
                                        );

                                        return (
                                            <div
                                                key={item.jenis}
                                                className="flex flex-col gap-1.5"
                                            >
                                                <div className="flex items-center justify-between text-[13px]">
                                                    <span className="font-bold text-foreground">
                                                        {item.label}
                                                    </span>
                                                    <span className="text-[12px] text-muted-foreground tabular-nums">
                                                        {item.jumlah_judul}{' '}
                                                        judul
                                                        {item.total_eksemplar >
                                                        0
                                                            ? ` · ${item.total_tersedia}/${item.total_eksemplar} siap`
                                                            : ''}
                                                    </span>
                                                </div>
                                                <div className="h-2.5 w-full overflow-hidden rounded-full bg-background">
                                                    <div
                                                        className="h-full rounded-full bg-[#009C90]"
                                                        style={{
                                                            width: `${widthPercent}%`,
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    </div>

                    <div className="internal-card flex min-w-0 flex-col gap-4 p-5 lg:col-span-7">
                        <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                            Ringkasan ketersediaan judul
                        </h2>

                        {koleksiRingkas.length === 0 ? (
                            <div className="rounded-[16px] bg-background px-5 py-8 text-[13px] text-muted-foreground">
                                Belum ada data koleksi tercatat.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-left text-[13px]">
                                    <thead>
                                        <tr className="bg-background font-bold text-muted-foreground">
                                            <th
                                                scope="col"
                                                className="rounded-l-full py-2.5 pr-3 pl-4"
                                            >
                                                Judul koleksi
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-3"
                                            >
                                                Jenis
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-3"
                                            >
                                                Rak
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-3"
                                            >
                                                Tersedia
                                            </th>
                                            <th
                                                scope="col"
                                                className="rounded-r-full py-2.5 pr-4 text-right"
                                            >
                                                Total pinjam
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {koleksiRingkas.map((row) => (
                                            <tr key={row.id_buku}>
                                                <td className="py-3 pr-3 pl-4 font-bold text-foreground">
                                                    <span className="line-clamp-2">
                                                        {row.judul}
                                                    </span>
                                                </td>
                                                <td className="py-3 pr-3 whitespace-nowrap text-muted-foreground">
                                                    {row.jenis_label}
                                                </td>
                                                <td className="py-3 pr-3 whitespace-nowrap text-foreground tabular-nums">
                                                    {row.lokasi_rak}
                                                </td>
                                                <td className="py-3 pr-3 whitespace-nowrap text-foreground tabular-nums">
                                                    {row.tersedia} /{' '}
                                                    {row.jumlah_eksemplar}
                                                </td>
                                                <td className="py-3 pr-4 text-right font-bold whitespace-nowrap text-foreground tabular-nums">
                                                    {row.total_pinjam}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </section>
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
