import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Download,
    FileSpreadsheet,
    FileText,
    Info,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { dashboard as internalDashboard } from '@/routes/internal';
import {
    ekspor as laporanEkspor,
    index as laporanIndex,
} from '@/routes/internal/laporan';
import type { LaporanPayload, PeriodeLaporan } from '@/types/laporan';

type Props = {
    periode: PeriodeLaporan;
    laporan: LaporanPayload;
};

const numberFmt = new Intl.NumberFormat('id-ID');

const currencyFmt = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

const PERIODE_LABELS: Record<PeriodeLaporan, string> = {
    bulan: 'Bulan',
    triwulan: 'Triwulan',
    tahun: 'Tahun',
};

export default function InternalLaporanIndex({ periode, laporan }: Props) {
    const r = laporan.ringkasan;
    const digital = laporan.tren_digital;

    const maxJudul = Math.max(
        1,
        ...laporan.distribusi_koleksi.map((d) => d.jumlah_judul),
    );
    const maxDigitalTotal = Math.max(
        1,
        ...digital.seri.map((point) => point.total),
    );

    const handlePeriodChange = (next: PeriodeLaporan) => {
        if (next === periode) {
            return;
        }
        router.get(
            laporanIndex.url({ query: { periode: next } }),
            {},
            { preserveScroll: true, replace: true },
        );
    };

    const pdfUrl = laporanEkspor.url('pdf', { query: { periode } });
    const xlsxUrl = laporanEkspor.url('xlsx', { query: { periode } });

    return (
        <>
            <Head title="Laporan & Ekspor" />

            <div className="flex flex-col gap-[18px]">
                {/* Header & Controls */}
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-col gap-1">
                        <div className="flex items-center gap-2">
                            <Link
                                href={internalDashboard.url({
                                    query: { periode },
                                })}
                                className="inline-flex size-8 items-center justify-center rounded-full bg-card text-foreground shadow-[var(--internal-card-shadow)] transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                aria-label="Kembali ke dashboard internal"
                            >
                                <ArrowLeft
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </Link>
                            <h1 className="text-[22px] leading-tight font-bold tracking-[-0.025em] text-foreground sm:text-[26px]">
                                Laporan &amp; ekspor
                            </h1>
                        </div>
                        <p className="text-[13px] text-muted-foreground">
                            {laporan.periode_label} · {laporan.periode_rentang}{' '}
                            · Diperbarui {laporan.dibuat_pada}
                        </p>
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
                                                'inline-flex h-[34px] items-center rounded-full px-3.5 text-[13px] font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring',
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
                            href={pdfUrl}
                            className="inline-flex h-[42px] items-center gap-2 rounded-full bg-primary px-4 text-[13px] font-bold text-primary-foreground shadow-[var(--internal-card-shadow)] transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            <FileText className="size-4" aria-hidden="true" />
                            <span>Unduh PDF</span>
                        </a>

                        <a
                            href={xlsxUrl}
                            className="inline-flex h-[42px] items-center gap-2 rounded-full border border-border bg-card px-4 text-[13px] font-bold text-foreground shadow-[var(--internal-card-shadow)] transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            <FileSpreadsheet
                                className="size-4 text-[#005B56] dark:text-[#7CE8D5]"
                                aria-hidden="true"
                            />
                            <span>Unduh Excel</span>
                        </a>
                    </div>
                </div>

                {/* Primary KPI Strip: explicitly separating transaksi vs unit buku */}
                <section
                    aria-label="Ringkasan utama periode laporan"
                    className="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-[18px] lg:grid-cols-4"
                >
                    <div className="internal-card flex flex-col gap-1 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Peminjaman periode
                        </span>
                        <span className="text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums">
                            {numberFmt.format(r.pinjaman_transaksi)}
                        </span>
                        <span className="mt-1 text-[12px] text-muted-foreground tabular-nums">
                            transaksi · {numberFmt.format(r.pinjaman_buku)} unit
                            buku
                        </span>
                    </div>

                    <div className="internal-card flex flex-col gap-1 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Keterlambatan periode
                        </span>
                        <span className="text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums">
                            {numberFmt.format(r.keterlambatan_transaksi)}
                        </span>
                        <span className="mt-1 text-[12px] text-muted-foreground tabular-nums">
                            transaksi · {numberFmt.format(r.keterlambatan_buku)}{' '}
                            unit buku
                        </span>
                    </div>

                    <div className="internal-card flex flex-col gap-1 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Denda diterima (lunas)
                        </span>
                        <span className="text-[26px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums">
                            {currencyFmt.format(r.denda_lunas_nominal)}
                        </span>
                        <span className="mt-1 text-[12px] text-muted-foreground tabular-nums">
                            {numberFmt.format(r.denda_lunas_transaksi)}{' '}
                            transaksi · berdasarkan tanggal bayar
                        </span>
                    </div>

                    <div className="internal-card flex flex-col gap-1 p-5">
                        <span className="text-[13px] text-muted-foreground">
                            Peminjam aktif periode
                        </span>
                        <span className="text-[30px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums">
                            {numberFmt.format(r.peminjam_aktif_periode)}
                        </span>
                        <span className="mt-1 text-[12px] text-muted-foreground tabular-nums">
                            anggota unik · {numberFmt.format(r.anggota_aktif)}{' '}
                            aktif terdaftar
                        </span>
                    </div>
                </section>

                {/* Secondary Operational Metrics */}
                <section
                    aria-label="Rincian pengembalian, denda, dan status berjalan"
                    className="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-[18px] lg:grid-cols-4"
                >
                    <div className="internal-card flex flex-col gap-1 p-4">
                        <span className="text-[12px] text-muted-foreground">
                            Pengembalian periode
                        </span>
                        <span className="text-[20px] font-bold text-foreground tabular-nums">
                            {numberFmt.format(r.pengembalian_transaksi)} tx ·{' '}
                            {numberFmt.format(r.pengembalian_buku)} buku
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1 p-4">
                        <span className="text-[12px] text-muted-foreground">
                            Rincian denda lunas
                        </span>
                        <span className="text-[13px] font-bold text-foreground tabular-nums">
                            Tunai {currencyFmt.format(r.denda_lunas_tunai)}
                        </span>
                        <span className="text-[12px] text-muted-foreground tabular-nums">
                            Transfer{' '}
                            {currencyFmt.format(r.denda_lunas_transfer)}
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1 p-4">
                        <span className="text-[12px] text-muted-foreground">
                            Tunggakan denda berjalan
                        </span>
                        <span className="text-[18px] font-bold text-foreground tabular-nums">
                            {currencyFmt.format(r.denda_belum_bayar_nominal)}
                        </span>
                        <span className="text-[12px] text-muted-foreground tabular-nums">
                            {numberFmt.format(r.denda_belum_bayar_transaksi)}{' '}
                            transaksi belum bayar
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1 p-4">
                        <span className="text-[12px] text-muted-foreground">
                            Status sirkulasi berjalan
                        </span>
                        <span className="text-[13px] font-bold text-foreground tabular-nums">
                            {numberFmt.format(r.peminjaman_aktif)} transaksi
                            aktif
                        </span>
                        <span className="text-[12px] text-muted-foreground tabular-nums">
                            {numberFmt.format(r.terlambat_buku_berjalan)} unit
                            buku terlambat saat ini
                        </span>
                    </div>
                </section>

                {/* Row 1: Anggota Aktif per Jenis + Distribusi Koleksi */}
                <section className="grid grid-cols-1 gap-[18px] lg:grid-cols-12">
                    <div className="internal-card flex flex-col gap-4 p-5 lg:col-span-5">
                        <div className="flex flex-col gap-0.5">
                            <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                Anggota aktif per jenis
                            </h2>
                            <p className="text-[12px] text-muted-foreground tabular-nums">
                                {numberFmt.format(r.anggota_aktif)} aktif dari{' '}
                                {numberFmt.format(r.anggota_total)} akun
                                terdaftar
                            </p>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-left text-[13px]">
                                <thead>
                                    <tr className="bg-background font-bold text-muted-foreground">
                                        <th
                                            scope="col"
                                            className="rounded-l-full py-2.5 pr-3 pl-4"
                                        >
                                            Jenis civitas
                                        </th>
                                        <th
                                            scope="col"
                                            className="py-2.5 pr-3 text-right"
                                        >
                                            Aktif
                                        </th>
                                        <th
                                            scope="col"
                                            className="rounded-r-full py-2.5 pr-4 text-right"
                                        >
                                            Terdaftar
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {laporan.anggota_aktif_per_jenis.map(
                                        (item) => (
                                            <tr key={item.jenis}>
                                                <td className="py-3 pr-3 pl-4 font-bold text-foreground">
                                                    {item.label}
                                                </td>
                                                <td className="py-3 pr-3 text-right text-foreground tabular-nums">
                                                    {numberFmt.format(
                                                        item.aktif,
                                                    )}
                                                </td>
                                                <td className="py-3 pr-4 text-right text-muted-foreground tabular-nums">
                                                    {numberFmt.format(
                                                        item.total,
                                                    )}
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="internal-card flex flex-col gap-4 p-5 lg:col-span-7">
                        <div className="flex flex-col gap-0.5">
                            <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                Distribusi koleksi
                            </h2>
                            <p className="text-[12px] text-muted-foreground tabular-nums">
                                {numberFmt.format(r.koleksi_total)} judul ·{' '}
                                {numberFmt.format(r.eksemplar_total)} eksemplar
                                tercatat
                            </p>
                        </div>

                        {laporan.distribusi_koleksi.length === 0 ? (
                            <p className="rounded-[16px] bg-background px-4 py-6 text-[13px] text-muted-foreground">
                                Belum ada data koleksi tercatat.
                            </p>
                        ) : (
                            <div className="flex flex-col gap-3.5">
                                {laporan.distribusi_koleksi.map((item) => {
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
                                            <div className="flex flex-wrap items-center justify-between gap-2 text-[13px]">
                                                <span className="font-bold text-foreground">
                                                    {item.label}
                                                </span>
                                                <span className="text-[12px] text-muted-foreground tabular-nums">
                                                    {numberFmt.format(
                                                        item.jumlah_judul,
                                                    )}{' '}
                                                    judul
                                                    {item.total_eksemplar > 0
                                                        ? ` · ${numberFmt.format(item.total_tersedia)}/${numberFmt.format(item.total_eksemplar)} siap`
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
                </section>

                {/* Row 2: Judul Populer Periode Ini + Tren Digital */}
                <section className="grid grid-cols-1 gap-[18px] lg:grid-cols-12">
                    <div className="internal-card flex min-w-0 flex-col gap-4 p-5 lg:col-span-7">
                        <div className="flex flex-col gap-0.5">
                            <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                Judul populer periode ini
                            </h2>
                            <p className="text-[12px] text-muted-foreground">
                                Maksimal 10 judul paling sering dipinjam pada{' '}
                                {laporan.periode_rentang}
                            </p>
                        </div>

                        {laporan.buku_populer.length === 0 ? (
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
                                                className="py-2.5 pr-3"
                                            >
                                                Rak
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
                                        {laporan.buku_populer.map((row) => (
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
                                {numberFmt.format(digital.total_judul_digital)}{' '}
                                judul digital tersedia ·{' '}
                                {numberFmt.format(digital.pengguna_unik)}{' '}
                                pengguna unik
                            </p>
                        </div>

                        <div className="grid grid-cols-3 gap-2">
                            <div className="rounded-[14px] bg-background p-3">
                                <span className="block text-[11px] text-muted-foreground">
                                    Baca daring
                                </span>
                                <span className="text-[20px] font-bold text-foreground tabular-nums">
                                    {numberFmt.format(digital.total_baca)}
                                </span>
                            </div>
                            <div className="rounded-[14px] bg-background p-3">
                                <span className="block text-[11px] text-muted-foreground">
                                    Unduh
                                </span>
                                <span className="text-[20px] font-bold text-foreground tabular-nums">
                                    {numberFmt.format(digital.total_unduh)}
                                </span>
                            </div>
                            <div className="rounded-[14px] bg-background p-3">
                                <span className="block text-[11px] text-muted-foreground">
                                    Total akses
                                </span>
                                <span className="text-[20px] font-bold text-foreground tabular-nums">
                                    {numberFmt.format(digital.total_akses)}
                                </span>
                            </div>
                        </div>

                        {digital.seri.length === 0 ? (
                            <p className="rounded-[16px] bg-background px-4 py-6 text-[13px] text-muted-foreground">
                                Belum ada aktivitas baca daring atau unduh
                                koleksi digital pada periode ini.
                            </p>
                        ) : (
                            <div className="flex flex-col gap-3">
                                {digital.seri.map((point) => {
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

                {/* Row 3: Definisi Metrik & Catatan Audit */}
                <section
                    aria-labelledby="heading-definisi-metrik"
                    className="internal-card flex flex-col gap-4 p-5"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <Info
                                className="size-4 text-[#005B56] dark:text-[#7CE8D5]"
                                aria-hidden="true"
                            />
                            <h2
                                id="heading-definisi-metrik"
                                className="text-[16px] font-bold tracking-[-0.02em] text-foreground"
                            >
                                Definisi metrik
                            </h2>
                        </div>
                        <span className="inline-flex items-center gap-1.5 text-[12px] text-muted-foreground">
                            <Download className="size-3.5" aria-hidden="true" />
                            Setiap ekspor PDF/Excel tercatat pada audit_log
                        </span>
                    </div>

                    <dl className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                        {laporan.definisi_metrik.map((item) => (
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

InternalLaporanIndex.layout = {
    breadcrumbs: [
        {
            title: 'Beranda Internal',
            href: internalDashboard(),
        },
        {
            title: 'Laporan & Ekspor',
            href: laporanIndex(),
        },
    ],
};
