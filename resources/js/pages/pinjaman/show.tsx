import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Printer,
    QrCode,
    RotateCcw,
} from 'lucide-react';
import { useState } from 'react';
import { BookCover } from '@/components/simpus/book-cover';
import { StatusBadge } from '@/components/simpus/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as pindaiIndex } from '@/routes/pindai';
import {
    extend as pinjamanExtend,
    index as pinjamanIndex,
} from '@/routes/pinjaman';
import type { BuktiPeminjaman } from '@/types/pinjaman';

type Props = {
    bukti: BuktiPeminjaman;
};

const currencyFmt = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

function formatMetode(metode: string): string {
    if (metode === 'qr_code') {
        return 'QR Code (Mandiri)';
    }
    if (metode === 'manual') {
        return 'Manual (Loket Petugas)';
    }
    return 'RFID';
}

function formatKondisi(kondisi: string): string {
    if (kondisi === 'rusak_ringan') {
        return 'Rusak ringan';
    }
    if (kondisi === 'rusak_berat') {
        return 'Rusak berat';
    }
    return 'Baik';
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

export default function PinjamanShow({ bukti }: Props) {
    const { errors } = usePage().props as {
        errors?: Record<string, string | undefined>;
    };
    const [extending, setExtending] = useState(false);

    const handleExtend = () => {
        setExtending(true);
        router.post(
            pinjamanExtend.url(bukti.id_transaksi),
            {},
            {
                preserveScroll: true,
                onFinish: () => setExtending(false),
            },
        );
    };

    const statusVariant =
        bukti.status_efektif === 'dikembalikan'
            ? 'available'
            : bukti.status_efektif === 'terlambat'
              ? 'danger'
              : 'warning';
    const statusLabel =
        bukti.status_efektif === 'dikembalikan'
            ? 'Dikembalikan'
            : bukti.status_efektif === 'terlambat'
              ? 'Terlambat'
              : 'Dipinjam';

    return (
        <>
            <Head title={`Bukti Pinjaman · ${bukti.id_transaksi}`} />

            <div className="mx-auto flex max-w-3xl flex-col gap-6">
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Link
                        href={pinjamanIndex()}
                        className="inline-flex w-fit items-center gap-1.5 rounded text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Kembali ke Pinjaman saya
                    </Link>

                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => window.print()}
                    >
                        <Printer data-icon="inline-start" />
                        Cetak bukti
                    </Button>
                </div>

                {errors?.perpanjangan && (
                    <Alert className="border-status-danger-border bg-status-danger-bg text-status-danger-fg print:hidden">
                        <AlertTriangle aria-hidden="true" />
                        <AlertDescription className="text-current">
                            {errors.perpanjangan}
                        </AlertDescription>
                    </Alert>
                )}

                {bukti.status_efektif === 'dipinjam' && (
                    <Alert className="border-status-available-border bg-status-available-bg text-status-available-fg print:hidden">
                        <CheckCircle2 aria-hidden="true" />
                        <AlertTitle>Peminjaman tercatat</AlertTitle>
                        <AlertDescription className="text-current">
                            Simpan nomor transaksi{' '}
                            <strong className="tabular-nums">
                                {bukti.id_transaksi}
                            </strong>{' '}
                            sebagai bukti resmi saat pengembalian di meja
                            layanan.
                        </AlertDescription>
                    </Alert>
                )}

                <section
                    aria-label="Bukti transaksi peminjaman"
                    className="flex flex-col gap-6 rounded-xl border border-border bg-card p-5 sm:p-7 print:border-[#172B26] print:shadow-none"
                >
                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-border pb-4">
                        <div className="flex flex-col gap-1">
                            <span className="text-xs font-semibold tracking-wider text-primary uppercase">
                                Bukti Peminjaman · SiMPus STMIK-MI
                            </span>
                            <h1 className="font-display text-2xl font-bold text-foreground tabular-nums sm:text-3xl">
                                {bukti.id_transaksi}
                            </h1>
                            {bukti.kembali_ringkas && (
                                <span className="text-sm font-medium text-muted-foreground">
                                    {bukti.kembali_ringkas}
                                </span>
                            )}
                        </div>
                        <StatusBadge
                            variant={statusVariant}
                            label={statusLabel}
                        />
                    </div>

                    <dl className="grid grid-cols-1 gap-x-6 gap-y-3 border-b border-border pb-5 text-sm sm:grid-cols-2">
                        <div className="flex flex-col gap-0.5">
                            <dt className="text-xs text-muted-foreground">
                                Peminjam
                            </dt>
                            <dd className="font-semibold text-foreground">
                                {bukti.anggota.nama_lengkap}
                            </dd>
                        </div>
                        <div className="flex flex-col gap-0.5">
                            <dt className="text-xs text-muted-foreground">
                                NIM / NIP
                            </dt>
                            <dd className="font-semibold text-foreground tabular-nums">
                                {bukti.anggota.nim_nip} (
                                {bukti.anggota.jenis_anggota === 'dosen'
                                    ? 'Dosen'
                                    : bukti.anggota.jenis_anggota === 'pegawai'
                                      ? 'Pegawai'
                                      : 'Mahasiswa'}
                                )
                            </dd>
                        </div>
                        <div className="flex flex-col gap-0.5">
                            <dt className="text-xs text-muted-foreground">
                                Tanggal pinjam
                            </dt>
                            <dd className="font-medium text-foreground tabular-nums">
                                {bukti.tanggal_pinjam_label}
                            </dd>
                        </div>
                        <div className="flex flex-col gap-0.5">
                            <dt className="text-xs text-muted-foreground">
                                Jatuh tempo rencana
                            </dt>
                            <dd className="font-semibold text-foreground tabular-nums">
                                {bukti.tanggal_kembali_label}
                            </dd>
                        </div>
                        {bukti.tanggal_kembali_aktual_label && (
                            <div className="flex flex-col gap-0.5">
                                <dt className="text-xs text-muted-foreground">
                                    Tanggal kembali aktual
                                </dt>
                                <dd className="font-medium text-foreground tabular-nums">
                                    {bukti.tanggal_kembali_aktual_label}
                                </dd>
                            </div>
                        )}
                        <div className="flex flex-col gap-0.5">
                            <dt className="text-xs text-muted-foreground">
                                Metode transaksi
                            </dt>
                            <dd className="font-medium text-foreground">
                                {formatMetode(bukti.metode_deteksi)}
                                {bukti.petugas_nama
                                    ? ` · ${bukti.petugas_nama}`
                                    : ''}
                            </dd>
                        </div>
                    </dl>

                    <div className="flex flex-col gap-3">
                        <h2 className="font-display text-lg font-semibold text-foreground">
                            Daftar buku ({bukti.items.length})
                        </h2>

                        <ul className="divide-y divide-border rounded-lg border border-border">
                            {bukti.items.map((item) => (
                                <li
                                    key={item.id_detail}
                                    className="flex items-start gap-3.5 p-3.5"
                                >
                                    <BookCover
                                        judul={item.judul}
                                        pengarang={item.pengarang}
                                        jenis={item.jenis_koleksi}
                                        lokasiRak={item.lokasi_rak}
                                        coverImage={item.cover_image}
                                        size="xs"
                                    />
                                    <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                        <span className="text-sm leading-snug font-semibold text-foreground">
                                            {item.judul}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            {item.pengarang}
                                            {item.lokasi_rak
                                                ? ` · Rak ${item.lokasi_rak}`
                                                : ''}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            Kondisi:{' '}
                                            {formatKondisi(item.kondisi_buku)} ·
                                            Status:{' '}
                                            {item.status_detail ===
                                            'dikembalikan'
                                                ? 'Dikembalikan'
                                                : item.status_detail ===
                                                    'hilang'
                                                  ? 'Hilang'
                                                  : 'Dipinjam'}
                                        </span>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>

                    {bukti.estimasi_denda_berjalan > 0 && (
                        <Alert className="border-status-danger-border bg-status-danger-bg text-status-danger-fg">
                            <AlertTriangle aria-hidden="true" />
                            <AlertTitle>Estimasi denda berjalan</AlertTitle>
                            <AlertDescription className="text-current tabular-nums">
                                {currencyFmt.format(
                                    bukti.estimasi_denda_berjalan,
                                )}{' '}
                                ({bukti.hari_terlambat_berjalan} hari ×{' '}
                                {bukti.items.length} buku ×{' '}
                                {currencyFmt.format(bukti.tarif_denda_per_hari)}
                                ). Nominal final dihitung petugas saat
                                pengembalian fisik.
                            </AlertDescription>
                        </Alert>
                    )}

                    {bukti.denda && (
                        <div className="flex flex-col gap-1 rounded-lg bg-background p-4 text-sm">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-semibold text-foreground">
                                    Catatan denda final
                                </span>
                                <StatusBadge
                                    variant={
                                        bukti.denda.status_pembayaran ===
                                        'lunas'
                                            ? 'available'
                                            : 'danger'
                                    }
                                    label={
                                        bukti.denda.status_pembayaran ===
                                        'lunas'
                                            ? 'Lunas'
                                            : 'Belum bayar'
                                    }
                                />
                            </div>
                            <p className="text-xs text-muted-foreground tabular-nums">
                                {currencyFmt.format(bukti.denda.nominal_denda)}{' '}
                                ({bukti.denda.jumlah_hari_terlambat} hari
                                terlambat)
                                {bukti.denda.tanggal_bayar_label
                                    ? ` · Dibayar ${bukti.denda.tanggal_bayar_label} (${formatMetodeBayar(bukti.denda.metode_pembayaran)})`
                                    : ''}
                            </p>
                        </div>
                    )}

                    {(bukti.status_efektif === 'dipinjam' ||
                        bukti.status_efektif === 'terlambat') &&
                        !bukti.bisa_diperpanjang &&
                        bukti.alasan_perpanjangan_diblokir.length > 0 && (
                            <p className="rounded-lg bg-background px-3.5 py-2.5 text-xs text-muted-foreground print:hidden">
                                Perpanjangan belum tersedia:{' '}
                                {bukti.alasan_perpanjangan_diblokir.join(' ')}
                            </p>
                        )}

                    <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-4 print:hidden">
                        <Button variant="outline" asChild>
                            <Link href={pinjamanIndex()}>
                                Lihat semua pinjaman
                            </Link>
                        </Button>
                        <div className="flex flex-wrap items-center gap-2">
                            {bukti.bisa_diperpanjang && (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    disabled={extending}
                                    onClick={handleExtend}
                                >
                                    <RotateCcw data-icon="inline-start" />
                                    {extending
                                        ? 'Memperpanjang...'
                                        : 'Perpanjang (+7 hari)'}
                                </Button>
                            )}
                            <Button asChild className="font-semibold">
                                <Link href={pindaiIndex()}>
                                    <QrCode data-icon="inline-start" />
                                    Pindai buku lain
                                </Link>
                            </Button>
                        </div>
                    </div>
                </section>
            </div>
        </>
    );
}

PinjamanShow.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: dashboard(),
        },
        {
            title: 'Pinjaman Saya',
            href: pinjamanIndex(),
        },
        {
            title: 'Bukti Transaksi',
            href: pinjamanIndex(),
        },
    ],
};
