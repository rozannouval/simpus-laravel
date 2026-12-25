import { Form, Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    Save,
    UserX,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import {
    type InternalPillTone,
    InternalStatusPill,
    PastelAvatar,
} from '@/components/simpus/internal-ui';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { Spinner } from '@/components/ui/spinner';
import { dashboard as internalDashboard } from '@/routes/internal';
import {
    aktifkan,
    index as anggotaIndex,
    nonaktifkan,
    show as anggotaShow,
    update as anggotaUpdate,
} from '@/routes/petugas/anggota';
import { index as sirkulasiIndex } from '@/routes/petugas/sirkulasi';
import type {
    AnggotaDetail,
    AuditAnggotaItem,
    RiwayatPinjamanRingkas,
} from '@/types/anggota';

type Props = {
    anggota: AnggotaDetail;
    riwayatPinjaman: RiwayatPinjamanRingkas[];
    auditLogs: AuditAnggotaItem[];
    backUrl?: string;
};

const currencyFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

function getLoanStatusMeta(status: RiwayatPinjamanRingkas['status']): {
    label: string;
    tone: InternalPillTone;
} {
    if (status === 'terlambat') {
        return { label: 'Terlambat', tone: 'coral' };
    }
    if (status === 'dipinjam') {
        return { label: 'Dipinjam', tone: 'yellow' };
    }

    return { label: 'Dikembalikan', tone: 'mint' };
}

export default function AnggotaShow({
    anggota,
    riwayatPinjaman,
    auditLogs,
    backUrl,
}: Props) {
    const [statusDialogOpen, setStatusDialogOpen] = useState(false);

    const jenisLabel =
        anggota.jenis_anggota === 'dosen'
            ? 'Dosen'
            : anggota.jenis_anggota === 'pegawai'
              ? 'Pegawai'
              : 'Mahasiswa';
    const roleLabel =
        anggota.role === 'pimpinan'
            ? 'Pimpinan'
            : anggota.role === 'petugas'
              ? 'Petugas'
              : 'Anggota';

    const statusFormDefinition = anggota.status_aktif
        ? nonaktifkan.form(anggota.id_anggota)
        : aktifkan.form(anggota.id_anggota);

    return (
        <>
            <Head title={`Anggota · ${anggota.nama_lengkap}`} />

            <div className="flex flex-col gap-[18px]">
                <div className="flex flex-col gap-3">
                    <Link
                        href={backUrl ?? anggotaIndex.url()}
                        className="inline-flex w-fit items-center gap-1.5 rounded-full px-1 py-1 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Kembali ke daftar anggota
                    </Link>

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex min-w-0 items-center gap-3.5">
                            <PastelAvatar
                                name={anggota.nama_lengkap}
                                seed={anggota.id_anggota}
                                size="lg"
                            />
                            <div className="flex min-w-0 flex-col">
                                <h1 className="truncate text-[22px] leading-tight font-bold tracking-[-0.025em] text-foreground sm:text-[26px]">
                                    {anggota.nama_lengkap}
                                </h1>
                                <span className="mt-0.5 text-[13px] text-muted-foreground tabular-nums">
                                    {anggota.nim_nip} · {jenisLabel} ·{' '}
                                    {roleLabel}
                                </span>
                            </div>
                        </div>

                        <div className="flex items-center gap-2">
                            <InternalStatusPill
                                tone={
                                    anggota.role === 'pimpinan'
                                        ? 'yellow'
                                        : anggota.role === 'petugas'
                                          ? 'neutral'
                                          : 'mint'
                                }
                                label={roleLabel}
                            />
                            <InternalStatusPill
                                tone={anggota.status_aktif ? 'mint' : 'coral'}
                                label={
                                    anggota.status_aktif ? 'Aktif' : 'Nonaktif'
                                }
                            />
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-[18px] lg:grid-cols-12">
                    <div className="flex min-w-0 flex-col gap-[18px] lg:col-span-7">
                        <section
                            aria-labelledby="heading-identitas-induk"
                            className="internal-card flex flex-col gap-4 p-5 sm:p-6"
                        >
                            <div className="flex flex-col gap-1">
                                <h2
                                    id="heading-identitas-induk"
                                    className="text-[17px] font-bold tracking-[-0.02em] text-foreground"
                                >
                                    Identitas kampus
                                </h2>
                                <p className="text-[13px] text-muted-foreground">
                                    Bidang identitas induk dan role hak akses
                                    bersifat baca saja pada formulir ini.
                                </p>
                            </div>

                            <dl className="divide-y divide-border text-[14px]">
                                <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                    <dt className="text-muted-foreground">
                                        ID Anggota
                                    </dt>
                                    <dd className="font-medium text-foreground tabular-nums sm:col-span-2">
                                        {anggota.id_anggota}
                                    </dd>
                                </div>
                                <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                    <dt className="text-muted-foreground">
                                        NIM / NIP
                                    </dt>
                                    <dd className="font-medium text-foreground tabular-nums sm:col-span-2">
                                        {anggota.nim_nip}
                                    </dd>
                                </div>
                                <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                    <dt className="text-muted-foreground">
                                        Jenis anggota
                                    </dt>
                                    <dd className="text-foreground sm:col-span-2">
                                        {jenisLabel}
                                    </dd>
                                </div>
                                <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                    <dt className="text-muted-foreground">
                                        Hak akses (role)
                                    </dt>
                                    <dd className="text-foreground sm:col-span-2">
                                        {roleLabel}
                                    </dd>
                                </div>
                                <div className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-3">
                                    <dt className="text-muted-foreground">
                                        Tanggal terdaftar
                                    </dt>
                                    <dd className="text-foreground tabular-nums sm:col-span-2">
                                        {anggota.tanggal_daftar ?? '—'}
                                    </dd>
                                </div>
                            </dl>
                        </section>

                        <section
                            aria-labelledby="heading-edit-terbatas"
                            className="internal-card flex flex-col gap-5 p-5 sm:p-6"
                        >
                            <div className="flex flex-col gap-1">
                                <h2
                                    id="heading-edit-terbatas"
                                    className="text-[17px] font-bold tracking-[-0.02em] text-foreground"
                                >
                                    Perbarui kontak &amp; prodi
                                </h2>
                                <p className="text-[13px] text-muted-foreground">
                                    Setiap perubahan dicatat ke audit log atas
                                    nama petugas yang sedang masuk.
                                </p>
                            </div>

                            <Form
                                {...anggotaUpdate.form(anggota.id_anggota)}
                                options={{ preserveScroll: true }}
                                className="flex flex-col gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="flex flex-col gap-2">
                                            <Label htmlFor="nama_lengkap">
                                                Nama lengkap
                                            </Label>
                                            <Input
                                                id="nama_lengkap"
                                                name="nama_lengkap"
                                                defaultValue={
                                                    anggota.nama_lengkap
                                                }
                                                required
                                                maxLength={100}
                                                aria-invalid={Boolean(
                                                    errors.nama_lengkap,
                                                )}
                                                className="h-11 rounded-[14px] bg-background"
                                            />
                                            <InputError
                                                message={errors.nama_lengkap}
                                            />
                                        </div>

                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div className="flex flex-col gap-2">
                                                <Label htmlFor="email">
                                                    Email
                                                </Label>
                                                <Input
                                                    id="email"
                                                    name="email"
                                                    type="email"
                                                    defaultValue={
                                                        anggota.email ?? ''
                                                    }
                                                    maxLength={100}
                                                    spellCheck={false}
                                                    aria-invalid={Boolean(
                                                        errors.email,
                                                    )}
                                                    className="h-11 rounded-[14px] bg-background"
                                                />
                                                <InputError
                                                    message={errors.email}
                                                />
                                            </div>

                                            <div className="flex flex-col gap-2">
                                                <Label htmlFor="no_telepon">
                                                    Nomor telepon
                                                </Label>
                                                <Input
                                                    id="no_telepon"
                                                    name="no_telepon"
                                                    type="tel"
                                                    inputMode="tel"
                                                    defaultValue={
                                                        anggota.no_telepon ?? ''
                                                    }
                                                    maxLength={15}
                                                    aria-invalid={Boolean(
                                                        errors.no_telepon,
                                                    )}
                                                    className="h-11 rounded-[14px] bg-background tabular-nums"
                                                />
                                                <InputError
                                                    message={errors.no_telepon}
                                                />
                                            </div>
                                        </div>

                                        <div className="flex flex-col gap-2">
                                            <Label htmlFor="jurusan_prodi">
                                                Program studi / unit
                                            </Label>
                                            <Input
                                                id="jurusan_prodi"
                                                name="jurusan_prodi"
                                                defaultValue={
                                                    anggota.jurusan_prodi ?? ''
                                                }
                                                maxLength={50}
                                                aria-invalid={Boolean(
                                                    errors.jurusan_prodi,
                                                )}
                                                className="h-11 rounded-[14px] bg-background"
                                            />
                                            <InputError
                                                message={errors.jurusan_prodi}
                                            />
                                        </div>

                                        <div className="pt-1">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                className="h-11 rounded-full px-6 font-bold"
                                            >
                                                {processing ? (
                                                    <Spinner data-icon="inline-start" />
                                                ) : (
                                                    <Save data-icon="inline-start" />
                                                )}
                                                Simpan perubahan
                                            </Button>
                                        </div>
                                    </>
                                )}
                            </Form>
                        </section>

                        <section
                            id="riwayat-pinjaman"
                            aria-labelledby="heading-riwayat-pinjaman"
                            className="internal-card flex flex-col gap-4 p-5 sm:p-6"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2
                                    id="heading-riwayat-pinjaman"
                                    className="text-[17px] font-bold tracking-[-0.02em] text-foreground"
                                >
                                    Riwayat pinjaman
                                </h2>
                                <div className="flex flex-wrap items-center gap-3">
                                    <span className="text-[12px] text-muted-foreground tabular-nums">
                                        {riwayatPinjaman.length} transaksi
                                        terakhir
                                    </span>
                                    {anggota.jenis_anggota !== 'pegawai' && (
                                        <Link
                                            href={sirkulasiIndex.url({
                                                query: { q: anggota.nim_nip },
                                            })}
                                            className="inline-flex h-[32px] items-center gap-1.5 rounded-full bg-background px-3.5 text-[12px] font-bold text-foreground transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            <span>Buka di sirkulasi</span>
                                            <ArrowRight
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                        </Link>
                                    )}
                                </div>
                            </div>

                            {riwayatPinjaman.length === 0 ? (
                                <p className="rounded-[16px] bg-background px-4 py-6 text-[13px] text-muted-foreground">
                                    Belum ada riwayat peminjaman untuk anggota
                                    ini. Riwayat transaksi tidak dapat dihapus.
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
                                                    ID Transaksi
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="py-2.5 pr-3"
                                                >
                                                    Tanggal
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="py-2.5 pr-3"
                                                >
                                                    Buku
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="py-2.5 pr-3"
                                                >
                                                    Status
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="rounded-r-full py-2.5 pr-4 text-right"
                                                >
                                                    Denda
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border">
                                            {riwayatPinjaman.map((row) => {
                                                const meta = getLoanStatusMeta(
                                                    row.status,
                                                );

                                                return (
                                                    <tr key={row.id_transaksi}>
                                                        <td className="py-3 pr-3 pl-4 font-medium whitespace-nowrap text-foreground tabular-nums">
                                                            {row.id_transaksi}
                                                        </td>
                                                        <td className="py-3 pr-3 whitespace-nowrap tabular-nums">
                                                            <div className="flex flex-col">
                                                                <span className="text-foreground">
                                                                    {
                                                                        row.tanggal_pinjam
                                                                    }
                                                                </span>
                                                                <span className="text-[12px] text-muted-foreground">
                                                                    Tenggat{' '}
                                                                    {
                                                                        row.tanggal_kembali_rencana
                                                                    }
                                                                </span>
                                                            </div>
                                                        </td>
                                                        <td className="py-3 pr-3 whitespace-nowrap text-foreground tabular-nums">
                                                            {row.jumlah_buku}{' '}
                                                            unit
                                                        </td>
                                                        <td className="py-3 pr-3 whitespace-nowrap">
                                                            <InternalStatusPill
                                                                tone={meta.tone}
                                                                label={
                                                                    meta.label
                                                                }
                                                            />
                                                        </td>
                                                        <td className="py-3 pr-4 text-right font-medium whitespace-nowrap text-foreground tabular-nums">
                                                            {row.total_denda > 0
                                                                ? currencyFormatter.format(
                                                                      row.total_denda,
                                                                  )
                                                                : '—'}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </section>
                    </div>

                    <aside className="flex flex-col gap-[18px] lg:col-span-5">
                        <section
                            aria-labelledby="heading-status-akun"
                            className="internal-card flex flex-col gap-4 p-5 sm:p-6"
                        >
                            <h2
                                id="heading-status-akun"
                                className="text-[17px] font-bold tracking-[-0.02em] text-foreground"
                            >
                                Status keanggotaan
                            </h2>

                            {(anggota.pinjaman_terbuka_count > 0 ||
                                anggota.denda_belum_bayar > 0) && (
                                <Alert className="rounded-[16px]">
                                    <AlertTriangle aria-hidden="true" />
                                    <AlertTitle>
                                        Perlu perhatian sebelum penonaktifan
                                    </AlertTitle>
                                    <AlertDescription>
                                        {anggota.pinjaman_terbuka_count > 0 && (
                                            <span>
                                                Masih terdapat{' '}
                                                {anggota.pinjaman_terbuka_count}{' '}
                                                pinjaman terbuka.{' '}
                                            </span>
                                        )}
                                        {anggota.denda_belum_bayar > 0 && (
                                            <span>
                                                Tunggakan denda:{' '}
                                                {currencyFormatter.format(
                                                    anggota.denda_belum_bayar,
                                                )}
                                                .
                                            </span>
                                        )}
                                    </AlertDescription>
                                </Alert>
                            )}

                            <p className="text-[13px] leading-relaxed text-muted-foreground">
                                {anggota.status_aktif
                                    ? 'Akun aktif dapat masuk dan meminjam koleksi. Penonaktifan segera memutus akses login pada permintaan berikutnya tanpa menghapus riwayat.'
                                    : 'Akun ini sedang nonaktif dan ditolak saat login. Aktifkan kembali dengan mencantumkan alasan resmi.'}
                            </p>

                            <div>
                                <Button
                                    type="button"
                                    variant={
                                        anggota.status_aktif
                                            ? 'destructive'
                                            : 'default'
                                    }
                                    className="h-11 rounded-full px-5 font-bold"
                                    onClick={() => setStatusDialogOpen(true)}
                                >
                                    {anggota.status_aktif ? (
                                        <>
                                            <UserX data-icon="inline-start" />
                                            Nonaktifkan anggota
                                        </>
                                    ) : (
                                        <>
                                            <CheckCircle2 data-icon="inline-start" />
                                            Aktifkan kembali
                                        </>
                                    )}
                                </Button>
                            </div>
                        </section>

                        <section
                            aria-labelledby="heading-audit-anggota"
                            className="internal-card flex flex-col gap-4 p-5 sm:p-6"
                        >
                            <h2
                                id="heading-audit-anggota"
                                className="text-[17px] font-bold tracking-[-0.02em] text-foreground"
                            >
                                Catatan audit terbaru
                            </h2>

                            {auditLogs.length === 0 ? (
                                <p className="text-[13px] text-muted-foreground">
                                    Belum ada catatan audit untuk anggota ini.
                                </p>
                            ) : (
                                <ol className="divide-y divide-border">
                                    {auditLogs.map((log) => (
                                        <li
                                            key={log.id_log}
                                            className="flex flex-col gap-1 py-3 text-[12px]"
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="font-bold text-foreground">
                                                    {log.aksi}
                                                </span>
                                                <span className="text-muted-foreground tabular-nums">
                                                    {log.timestamp ?? '—'}
                                                </span>
                                            </div>
                                            <p className="leading-relaxed text-muted-foreground">
                                                {log.deskripsi}
                                            </p>
                                            {log.pelaku_nama && (
                                                <span className="text-muted-foreground">
                                                    Oleh: {log.pelaku_nama}
                                                </span>
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </section>
                    </aside>
                </div>
            </div>

            <Dialog open={statusDialogOpen} onOpenChange={setStatusDialogOpen}>
                <DialogContent className="internal-shell rounded-[22px] border border-border sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-[20px] font-bold tracking-[-0.02em]">
                            {anggota.status_aktif
                                ? 'Nonaktifkan anggota'
                                : 'Aktifkan kembali anggota'}
                        </DialogTitle>
                        <DialogDescription className="text-[13px] text-muted-foreground">
                            {anggota.status_aktif
                                ? `Masukkan alasan penonaktifan untuk ${anggota.nama_lengkap}. Riwayat peminjaman dan denda tetap tersimpan.`
                                : `Masukkan alasan pengaktifan kembali untuk ${anggota.nama_lengkap}.`}
                        </DialogDescription>
                    </DialogHeader>

                    <Form
                        {...statusFormDefinition}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setStatusDialogOpen(false)}
                        className="flex flex-col gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="flex flex-col gap-2">
                                    <Label htmlFor="alasan-status">
                                        Alasan perubahan status
                                    </Label>
                                    <textarea
                                        id="alasan-status"
                                        name="alasan"
                                        rows={3}
                                        required
                                        minLength={10}
                                        maxLength={255}
                                        placeholder="Contoh: Cuti akademik semester genap sesuai surat BAAK…"
                                        aria-invalid={Boolean(errors.alasan)}
                                        className="w-full rounded-[14px] border border-input bg-background px-3.5 py-2.5 text-[14px] text-foreground placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none"
                                    />
                                    <InputError message={errors.alasan} />
                                </div>

                                <DialogFooter className="gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="rounded-full"
                                        onClick={() =>
                                            setStatusDialogOpen(false)
                                        }
                                    >
                                        Batal
                                    </Button>
                                    <Button
                                        type="submit"
                                        variant={
                                            anggota.status_aktif
                                                ? 'destructive'
                                                : 'default'
                                        }
                                        className="rounded-full font-bold"
                                        disabled={processing}
                                    >
                                        {processing && (
                                            <Spinner data-icon="inline-start" />
                                        )}
                                        {anggota.status_aktif
                                            ? 'Konfirmasi nonaktifkan'
                                            : 'Konfirmasi aktifkan'}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </>
    );
}

AnggotaShow.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: internalDashboard(),
        },
        {
            title: 'Daftar Anggota',
            href: anggotaIndex(),
        },
        {
            title: 'Detail Anggota',
            href: anggotaShow(''),
        },
    ],
};
