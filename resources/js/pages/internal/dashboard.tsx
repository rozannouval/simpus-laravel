import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    Calendar,
    ChevronRight,
    Clock,
    FileSpreadsheet,
    FileText,
    Info,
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
    ekspor as laporanEkspor,
    index as laporanIndex,
} from '@/routes/internal/laporan';
import {
    index as anggotaIndex,
    show as anggotaShow,
} from '@/routes/petugas/anggota';
import { index as imporIndex } from '@/routes/petugas/impor-anggota';
import { index as koleksiIndex } from '@/routes/petugas/koleksi';
import { index as sirkulasiIndex } from '@/routes/petugas/sirkulasi';
import type {
    LaporanBukuPopuler,
    LaporanDefinisiMetrik,
    LaporanDistribusiKoleksi,
    LaporanTrenDigital,
    PeriodeLaporan,
} from '@/types/laporan';

type Ringkasan = {
    anggota_total: number;
    anggota_aktif: number;
    peminjam_aktif_periode: number;
    koleksi_total: number;
    eksemplar_total: number;
    peminjaman_aktif: number;
    terlambat_count: number;
    pinjaman_periode: number;
    pinjaman_buku_periode: number;
    keterlambatan_periode: number;
    keterlambatan_buku_periode: number;
    denda_lunas_periode: number;
    denda_lunas_transaksi: number;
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
    periode: PeriodeLaporan;
    periodeRentang: string;
    hari: 7 | 30;
    ringkasan: Ringkasan;
    sirkulasiHariIni: SirkulasiHariIni;
    ketersediaanBuku: KetersediaanBuku;
    kembaliTepatWaktu: OnTimeMonthItem[];
    aktivitasSirkulasi: AktivitasSirkulasi;
    transaksiTerkini: TransaksiTerkiniRow[];
    distribusiKoleksi: LaporanDistribusiKoleksi[];
    koleksiRingkas: KoleksiRingkasRow[];
    bukuPopuler: LaporanBukuPopuler[];
    trenDigital: LaporanTrenDigital;
    definisiMetrik: LaporanDefinisiMetrik[];
};

const numberFmt = new Intl.NumberFormat('id-ID');

const currencyFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

const PERIODE_LABELS: Record<PeriodeLaporan, string> = {
    bulan: 'Bulan',
    triwulan: 'Triwulan',
    tahun: 'Tahun',
};

const PERIODE_DESC: Record<PeriodeLaporan, string> = {
    bulan: 'Bulan ini',
    triwulan: '3 bulan terakhir',
    tahun: 'Tahun ini',
};

export default function InternalDashboard({
    periode,
    periodeRentang,
    hari,
    ringkasan,
    sirkulasiHariIni,
    ketersediaanBuku,
    kembaliTepatWaktu,
    aktivitasSirkulasi,
    transaksiTerkini,
    distribusiKoleksi,
    koleksiRingkas,
    bukuPopuler,
    trenDigital,
    definisiMetrik,
}: Props) {
    const { auth } = usePage().props;
    const isReadOnly = Boolean(auth.user?.permissions.is_read_only);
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
                                    href={sirkulasiIndex()}
                                    aria-label="Buka loket sirkulasi"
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
                                href={sirkulasiIndex()}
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
                                Catat peminjaman manual, pengembalian fisik, dan
                                pelunasan denda melalui loket sirkulasi, atau
                                cari anggota langsung dari sini untuk memeriksa
                                status serta riwayat pinjaman.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="flex flex-col gap-3 pt-1">
                            <Button
                                asChild
                                className="h-11 w-full rounded-full font-bold"
                            >
                                <Link
                                    href={sirkulasiIndex.url({
                                        query: { tab: 'manual' },
                                    })}
                                    onClick={() => setScanOpen(false)}
                                >
                                    <ScanLine
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Buka loket sirkulasi
                                </Link>
                            </Button>

                            <form
                                onSubmit={handleLookupSubmit}
                                className="flex flex-col gap-3 border-t border-border pt-3"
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
                                        variant="outline"
                                        className="rounded-full font-bold"
                                    >
                                        Cari anggota
                                    </Button>
                                </div>
                            </form>
                        </div>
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
    const maxDigitalTotal = Math.max(
        1,
        ...trenDigital.seri.map((point) => point.total),
    );
    const pdfExportUrl = laporanEkspor.url('pdf', { query: { periode } });
    const xlsxExportUrl = laporanEkspor.url('xlsx', { query: { periode } });

    return (
        <>
            <Head title="Ringkasan Laporan" />

            <div className="flex flex-col gap-[18px]">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-col">
                        <h1 className="text-[22px] leading-tight font-bold tracking-[-0.025em] text-foreground sm:text-[26px]">
                            Ringkasan laporan
                        </h1>
                        <span className="mt-0.5 text-[13px] text-muted-foreground">
                            Akses baca saja · {PERIODE_DESC[periode]} (
                            {periodeRentang})
                        </span>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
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
                                            onClick={() =>
                                                handlePeriodChange(item)
                                            }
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

                        <a
                            href={pdfExportUrl}
                            className="inline-flex h-[38px] items-center gap-1.5 rounded-full bg-primary px-3.5 text-[12px] font-bold text-primary-foreground shadow-[var(--internal-card-shadow)] transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            <FileText className="size-3.5" aria-hidden="true" />
                            <span>PDF</span>
                        </a>

                        <a
                            href={xlsxExportUrl}
                            className="inline-flex h-[38px] items-center gap-1.5 rounded-full border border-border bg-card px-3.5 text-[12px] font-bold text-foreground shadow-[var(--internal-card-shadow)] transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            <FileSpreadsheet
                                className="size-3.5 text-[#005B56] dark:text-[#7CE8D5]"
                                aria-hidden="true"
                            />
                            <span>Excel</span>
                        </a>

                        <Link
                            href={laporanIndex.url({ query: { periode } })}
                            className="inline-flex h-[38px] items-center gap-1.5 rounded-full bg-card px-3.5 text-[12px] font-bold text-foreground shadow-[var(--internal-card-shadow)] transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            <span>Laporan lengkap</span>
                            <ArrowRight
                                className="size-3.5"
                                aria-hidden="true"
                            />
                        </Link>
                    </div>
                </div>

                {/* 4 KPI Strip */}
                <section
                    aria-label="Metrik periode laporan"
                    className="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-[18px] lg:grid-cols-4"
                >
                    <div className="internal-card flex flex-col gap-1 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Pinjaman ({PERIODE_DESC[periode]})
                        </span>
                        <span className="text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[34px]">
                            {numberFmt.format(ringkasan.pinjaman_periode)}
                        </span>
                        <span className="mt-1 text-[12px] text-muted-foreground tabular-nums">
                            transaksi ·{' '}
                            {numberFmt.format(ringkasan.pinjaman_buku_periode)}{' '}
                            unit buku
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Keterlambatan
                        </span>
                        <span className="text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[34px]">
                            {numberFmt.format(ringkasan.keterlambatan_periode)}
                        </span>
                        <span className="mt-1 text-[12px] text-muted-foreground tabular-nums">
                            transaksi ·{' '}
                            {numberFmt.format(
                                ringkasan.keterlambatan_buku_periode,
                            )}{' '}
                            unit buku
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Denda diterima
                        </span>
                        <span className="text-[24px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[30px]">
                            {currencyFormatter.format(
                                ringkasan.denda_lunas_periode,
                            )}
                        </span>
                        <span className="mt-1 text-[12px] text-muted-foreground tabular-nums">
                            {numberFmt.format(ringkasan.denda_lunas_transaksi)}{' '}
                            tx · berdasarkan tanggal bayar
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Anggota aktif
                        </span>
                        <span className="text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[34px]">
                            {numberFmt.format(ringkasan.anggota_aktif)}
                        </span>
                        <span className="mt-1 text-[12px] text-muted-foreground tabular-nums">
                            {numberFmt.format(ringkasan.peminjam_aktif_periode)}{' '}
                            peminjam aktif periode ini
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

                {/* Popular Books & Digital Trends */}
                <section className="grid grid-cols-1 gap-[18px] lg:grid-cols-12">
                    <div className="internal-card flex min-w-0 flex-col gap-4 p-5 lg:col-span-7">
                        <div className="flex flex-col gap-0.5">
                            <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                Judul populer periode ini
                            </h2>
                            <p className="text-[12px] text-muted-foreground">
                                Pemeringkatan berdasarkan jumlah unit buku dan
                                transaksi pada {periodeRentang}
                            </p>
                        </div>

                        {bukuPopuler.length === 0 ? (
                            <p className="rounded-[16px] bg-background px-4 py-6 text-[13px] text-muted-foreground">
                                Belum ada peminjaman tercatat pada periode ini.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-collapse text-left text-[13px]">
                                    <thead>
                                        <tr className="bg-background font-bold text-muted-foreground">
                                            <th
                                                scope="col"
                                                className="rounded-l-full py-2.5 pr-3 pl-4"
                                            >
                                                Judul
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-3"
                                            >
                                                Jenis
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-3 text-right"
                                            >
                                                Transaksi
                                            </th>
                                            <th
                                                scope="col"
                                                className="rounded-r-full py-2.5 pr-4 text-right"
                                            >
                                                Unit buku
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {bukuPopuler.map((row) => (
                                            <tr key={row.id_buku}>
                                                <td className="py-3 pr-3 pl-4 font-bold text-foreground">
                                                    <span className="line-clamp-2">
                                                        {row.judul}
                                                    </span>
                                                </td>
                                                <td className="py-3 pr-3 whitespace-nowrap text-muted-foreground">
                                                    {row.jenis_label}
                                                </td>
                                                <td className="py-3 pr-3 text-right whitespace-nowrap text-foreground tabular-nums">
                                                    {numberFmt.format(
                                                        row.jumlah_transaksi,
                                                    )}
                                                </td>
                                                <td className="py-3 pr-4 text-right font-bold whitespace-nowrap text-foreground tabular-nums">
                                                    {numberFmt.format(
                                                        row.jumlah_buku_dipinjam,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>

                    <div className="internal-card flex min-w-0 flex-col gap-4 p-5 lg:col-span-5">
                        <div className="flex flex-col gap-0.5">
                            <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                Tren koleksi digital
                            </h2>
                            <p className="text-[12px] text-muted-foreground tabular-nums">
                                {numberFmt.format(
                                    trenDigital.total_judul_digital,
                                )}{' '}
                                judul digital ·{' '}
                                {numberFmt.format(trenDigital.pengguna_unik)}{' '}
                                pengguna unik
                            </p>
                        </div>

                        <div className="grid grid-cols-3 gap-2">
                            <div className="rounded-[14px] bg-background p-3">
                                <span className="block text-[11px] text-muted-foreground">
                                    Baca
                                </span>
                                <span className="text-[20px] font-bold text-foreground tabular-nums">
                                    {numberFmt.format(trenDigital.total_baca)}
                                </span>
                            </div>
                            <div className="rounded-[14px] bg-background p-3">
                                <span className="block text-[11px] text-muted-foreground">
                                    Unduh
                                </span>
                                <span className="text-[20px] font-bold text-foreground tabular-nums">
                                    {numberFmt.format(trenDigital.total_unduh)}
                                </span>
                            </div>
                            <div className="rounded-[14px] bg-background p-3">
                                <span className="block text-[11px] text-muted-foreground">
                                    Total
                                </span>
                                <span className="text-[20px] font-bold text-foreground tabular-nums">
                                    {numberFmt.format(trenDigital.total_akses)}
                                </span>
                            </div>
                        </div>

                        {trenDigital.seri.length === 0 ? (
                            <p className="rounded-[16px] bg-background px-4 py-6 text-[13px] text-muted-foreground">
                                Belum ada aktivitas baca/unduh koleksi digital
                                pada periode ini.
                            </p>
                        ) : (
                            <div className="flex flex-col gap-3">
                                {trenDigital.seri.map((point) => {
                                    const widthPercent = Math.max(
                                        8,
                                        Math.round(
                                            (point.total / maxDigitalTotal) *
                                                100,
                                        ),
                                    );
                                    return (
                                        <div
                                            key={point.kunci}
                                            className="flex flex-col gap-1"
                                        >
                                            <div className="flex items-center justify-between text-[12px]">
                                                <span className="font-bold text-foreground">
                                                    {point.label}
                                                </span>
                                                <span className="text-muted-foreground tabular-nums">
                                                    {numberFmt.format(
                                                        point.baca,
                                                    )}{' '}
                                                    baca ·{' '}
                                                    {numberFmt.format(
                                                        point.unduh,
                                                    )}{' '}
                                                    unduh
                                                </span>
                                            </div>
                                            <div className="h-2.5 w-full overflow-hidden rounded-full bg-background">
                                                <div
                                                    className="h-full rounded-full bg-[#31CDB9]"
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
                </section>

                {/* Definisi Metrik */}
                <section
                    aria-labelledby="heading-definisi-metrik-dashboard"
                    className="internal-card flex flex-col gap-4 p-5"
                >
                    <div className="flex items-center gap-2">
                        <Info
                            className="size-4 text-[#005B56] dark:text-[#7CE8D5]"
                            aria-hidden="true"
                        />
                        <h2
                            id="heading-definisi-metrik-dashboard"
                            className="text-[16px] font-bold tracking-[-0.02em] text-foreground"
                        >
                            Definisi metrik
                        </h2>
                    </div>

                    <dl className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                        {definisiMetrik.map((item) => (
                            <div
                                key={item.metrik}
                                className="rounded-[16px] bg-background p-4"
                            >
                                <dt className="text-[13px] font-bold text-foreground">
                                    {item.metrik}
                                </dt>
                                <dd className="mt-1 text-[12px] leading-relaxed text-muted-foreground">
                                    {item.definisi}
                                </dd>
                            </div>
                        ))}
                    </dl>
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
