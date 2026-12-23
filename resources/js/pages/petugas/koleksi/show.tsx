import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Printer, Save, Trash2 } from 'lucide-react';
import { type ChangeEvent, type FormEvent, useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { BookCover } from '@/components/simpus/book-cover';
import {
    type InternalPillTone,
    InternalStatusPill,
} from '@/components/simpus/internal-ui';
import { QrLabelCard } from '@/components/simpus/qr-label-card';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    destroy as koleksiDestroy,
    index as koleksiIndex,
    labelQr as koleksiLabelQr,
    update as koleksiUpdate,
} from '@/routes/petugas/koleksi';
import type { JenisKoleksi, JenisOption } from '@/types/katalog';
import type { KoleksiAdminDetail, KoleksiLabelQr } from '@/types/koleksi';

type Props = {
    koleksi: KoleksiAdminDetail;
    labelQr: KoleksiLabelQr;
    jenisOptions: JenisOption[];
    backUrl?: string;
};

function getHeaderPill(detail: KoleksiAdminDetail): {
    label: string;
    tone: InternalPillTone;
} {
    if (detail.jenis_koleksi === 'buku_digital') {
        return { label: 'Digital', tone: 'neutral' };
    }
    if (
        detail.jenis_koleksi === 'referensi' ||
        detail.jenis_koleksi === 'jurnal' ||
        detail.jenis_koleksi === 'majalah'
    ) {
        return { label: 'Baca di tempat', tone: 'neutral' };
    }
    if (detail.tersedia <= 0) {
        return { label: 'Stok habis', tone: 'coral' };
    }
    if (detail.tersedia === 1) {
        return { label: 'Tersisa 1', tone: 'yellow' };
    }
    return { label: 'Tersedia', tone: 'mint' };
}

export default function PetugasKoleksiShow({
    koleksi,
    labelQr,
    jenisOptions,
    backUrl,
}: Props) {
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);

    const form = useForm<{
        _method: 'patch';
        judul: string;
        pengarang: string;
        penerbit: string;
        isbn: string;
        tahun_terbit: string;
        jenis_koleksi: JenisKoleksi;
        kategori: string;
        jumlah_eksemplar: string;
        tersedia: string;
        lokasi_rak: string;
        sinopsis: string;
        rfid_tag_id: string;
        cover: File | null;
        hapus_sampul: boolean;
    }>({
        _method: 'patch',
        judul: koleksi.judul,
        pengarang: koleksi.pengarang ?? '',
        penerbit: koleksi.penerbit ?? '',
        isbn: koleksi.isbn ?? '',
        tahun_terbit:
            koleksi.tahun_terbit !== null ? String(koleksi.tahun_terbit) : '',
        jenis_koleksi: koleksi.jenis_koleksi,
        kategori: koleksi.kategori ?? '',
        jumlah_eksemplar: String(koleksi.jumlah_eksemplar),
        tersedia: String(koleksi.tersedia),
        lokasi_rak: koleksi.lokasi_rak ?? '',
        sinopsis: koleksi.sinopsis ?? '',
        rfid_tag_id: koleksi.rfid_tag_id ?? '',
        cover: null,
        hapus_sampul: false,
    });

    const isDigital = form.data.jenis_koleksi === 'buku_digital';
    const headerPill = getHeaderPill(koleksi);

    useEffect(() => {
        return () => {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }
        };
    }, [previewUrl]);

    const handleJenisChange = (value: string) => {
        const nextJenis = value as JenisKoleksi;
        form.setData((prev) => ({
            ...prev,
            jenis_koleksi: nextJenis,
            jumlah_eksemplar:
                nextJenis === 'buku_digital' ? '0' : prev.jumlah_eksemplar,
            tersedia: nextJenis === 'buku_digital' ? '0' : prev.tersedia,
            lokasi_rak: nextJenis === 'buku_digital' ? '' : prev.lokasi_rak,
        }));
    };

    const handleCoverChange = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
        setPreviewUrl(file ? URL.createObjectURL(file) : null);
        form.setData((prev) => ({
            ...prev,
            cover: file,
            hapus_sampul: file ? false : prev.hapus_sampul,
        }));
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        // Use POST with _method=patch + forceFormData so PHP populates $_FILES reliably
        form.post(koleksiUpdate.url(koleksi.id_buku), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (previewUrl) {
                    URL.revokeObjectURL(previewUrl);
                    setPreviewUrl(null);
                }
                form.setData((prev) => ({
                    ...prev,
                    cover: null,
                    hapus_sampul: false,
                }));
            },
        });
    };

    const handleDelete = () => {
        setDeleting(true);
        router.delete(koleksiDestroy.url(koleksi.id_buku), {
            onFinish: () => {
                setDeleting(false);
                setDeleteOpen(false);
            },
        });
    };

    const hapusError = (form.errors as Record<string, string | undefined>)
        .hapus;

    return (
        <>
            <Head title={`Kelola · ${koleksi.judul}`} />

            <div className="flex flex-col gap-[18px]">
                <div className="flex flex-col gap-3">
                    <Link
                        href={backUrl ?? koleksiIndex.url()}
                        className="inline-flex w-fit items-center gap-1.5 rounded-full px-1 py-1 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Kembali ke daftar koleksi
                    </Link>

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex min-w-0 items-center gap-3.5">
                            <BookCover
                                judul={koleksi.judul}
                                pengarang={koleksi.pengarang ?? 'Anonim'}
                                jenis={koleksi.jenis_koleksi}
                                lokasiRak={koleksi.lokasi_rak}
                                coverImage={previewUrl ?? koleksi.cover_image}
                                size="xs"
                            />
                            <div className="flex min-w-0 flex-col">
                                <h1 className="line-clamp-2 text-[20px] leading-tight font-bold tracking-[-0.025em] text-foreground sm:text-[26px]">
                                    {koleksi.judul}
                                </h1>
                                <span className="mt-0.5 text-[13px] text-muted-foreground tabular-nums">
                                    ID #{koleksi.id_buku} · {koleksi.kode_qr}
                                </span>
                            </div>
                        </div>

                        <InternalStatusPill
                            tone={headerPill.tone}
                            label={headerPill.label}
                        />
                    </div>
                </div>

                {/* Stock & Protection Summary */}
                <section
                    aria-label="Ringkasan stok dan riwayat"
                    className="grid grid-cols-2 gap-3 sm:grid-cols-5"
                >
                    <div className="internal-card flex flex-col gap-1 p-4">
                        <span className="text-[12px] text-muted-foreground">
                            Total eksemplar
                        </span>
                        <span className="text-[24px] leading-none font-bold text-foreground tabular-nums">
                            {koleksi.jumlah_eksemplar}
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1 p-4">
                        <span className="text-[12px] text-muted-foreground">
                            Tersedia
                        </span>
                        <span className="text-[24px] leading-none font-bold text-foreground tabular-nums">
                            {koleksi.tersedia}
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1 p-4">
                        <span className="text-[12px] text-muted-foreground">
                            Sedang dipinjam
                        </span>
                        <span className="text-[24px] leading-none font-bold text-foreground tabular-nums">
                            {koleksi.sedang_dipinjam_count}
                        </span>
                    </div>
                    <div className="internal-card flex flex-col gap-1 p-4">
                        <span className="text-[12px] text-muted-foreground">
                            Riwayat pinjam
                        </span>
                        <span className="text-[24px] leading-none font-bold text-foreground tabular-nums">
                            {koleksi.riwayat_count}
                        </span>
                    </div>
                    <div className="internal-card col-span-2 flex flex-col gap-1 p-4 sm:col-span-1">
                        <span className="text-[12px] text-muted-foreground">
                            Antrean
                        </span>
                        <span className="text-[24px] leading-none font-bold text-foreground tabular-nums">
                            {koleksi.antrean_count}
                        </span>
                    </div>
                </section>

                {hapusError && (
                    <Alert className="border-status-danger-border bg-status-danger-bg text-status-danger-fg">
                        <AlertTriangle aria-hidden="true" />
                        <AlertTitle>Penghapusan ditolak</AlertTitle>
                        <AlertDescription className="text-current">
                            {hapusError}
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid grid-cols-1 gap-[18px] lg:grid-cols-12">
                    <form
                        onSubmit={handleSubmit}
                        className="internal-card flex flex-col gap-4 p-5 lg:col-span-8"
                    >
                        <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                            Perbarui metadata & stok
                        </h2>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-1.5 sm:col-span-2">
                                <Label htmlFor="edit-judul">
                                    Judul koleksi *
                                </Label>
                                <Input
                                    id="edit-judul"
                                    value={form.data.judul}
                                    onChange={(e) =>
                                        form.setData('judul', e.target.value)
                                    }
                                    required
                                    maxLength={200}
                                />
                                <InputError message={form.errors.judul} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-pengarang">
                                    Pengarang
                                </Label>
                                <Input
                                    id="edit-pengarang"
                                    value={form.data.pengarang}
                                    onChange={(e) =>
                                        form.setData(
                                            'pengarang',
                                            e.target.value,
                                        )
                                    }
                                    maxLength={100}
                                />
                                <InputError message={form.errors.pengarang} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-penerbit">Penerbit</Label>
                                <Input
                                    id="edit-penerbit"
                                    value={form.data.penerbit}
                                    onChange={(e) =>
                                        form.setData('penerbit', e.target.value)
                                    }
                                    maxLength={100}
                                />
                                <InputError message={form.errors.penerbit} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-jenis">
                                    Jenis koleksi *
                                </Label>
                                <Select
                                    value={form.data.jenis_koleksi}
                                    onValueChange={handleJenisChange}
                                >
                                    <SelectTrigger id="edit-jenis">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectGroup>
                                            {jenisOptions.map((option) => (
                                                <SelectItem
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </SelectItem>
                                            ))}
                                        </SelectGroup>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={form.errors.jenis_koleksi}
                                />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-kategori">Kategori</Label>
                                <Input
                                    id="edit-kategori"
                                    value={form.data.kategori}
                                    onChange={(e) =>
                                        form.setData('kategori', e.target.value)
                                    }
                                    maxLength={50}
                                />
                                <InputError message={form.errors.kategori} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-isbn">ISBN</Label>
                                <Input
                                    id="edit-isbn"
                                    value={form.data.isbn}
                                    onChange={(e) =>
                                        form.setData('isbn', e.target.value)
                                    }
                                    maxLength={20}
                                />
                                <InputError message={form.errors.isbn} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-tahun">Tahun terbit</Label>
                                <Input
                                    id="edit-tahun"
                                    type="number"
                                    min={1901}
                                    max={new Date().getFullYear() + 1}
                                    value={form.data.tahun_terbit}
                                    onChange={(e) =>
                                        form.setData(
                                            'tahun_terbit',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.tahun_terbit}
                                />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-total">
                                    Jumlah eksemplar *
                                </Label>
                                <Input
                                    id="edit-total"
                                    type="number"
                                    min={koleksi.sedang_dipinjam_count}
                                    max={9999}
                                    disabled={isDigital}
                                    value={
                                        isDigital
                                            ? '0'
                                            : form.data.jumlah_eksemplar
                                    }
                                    onChange={(e) =>
                                        form.setData(
                                            'jumlah_eksemplar',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.jumlah_eksemplar}
                                />
                                {koleksi.sedang_dipinjam_count > 0 && (
                                    <span className="text-[12px] text-muted-foreground">
                                        Minimal {koleksi.sedang_dipinjam_count}{' '}
                                        karena sedang dipinjam.
                                    </span>
                                )}
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-tersedia">
                                    Stok tersedia *
                                </Label>
                                <Input
                                    id="edit-tersedia"
                                    type="number"
                                    min={0}
                                    max={9999}
                                    disabled={isDigital}
                                    value={isDigital ? '0' : form.data.tersedia}
                                    onChange={(e) =>
                                        form.setData('tersedia', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.tersedia} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-rak">Lokasi rak</Label>
                                <Input
                                    id="edit-rak"
                                    disabled={isDigital}
                                    value={
                                        isDigital ? '' : form.data.lokasi_rak
                                    }
                                    onChange={(e) =>
                                        form.setData(
                                            'lokasi_rak',
                                            e.target.value,
                                        )
                                    }
                                    maxLength={20}
                                />
                                <InputError message={form.errors.lokasi_rak} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="edit-rfid">Kode RFID</Label>
                                <Input
                                    id="edit-rfid"
                                    value={form.data.rfid_tag_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'rfid_tag_id',
                                            e.target.value,
                                        )
                                    }
                                    maxLength={50}
                                />
                                <InputError message={form.errors.rfid_tag_id} />
                            </div>

                            <div className="flex flex-col gap-1.5 sm:col-span-2">
                                <Label htmlFor="edit-sinopsis">Sinopsis</Label>
                                <textarea
                                    id="edit-sinopsis"
                                    rows={4}
                                    value={form.data.sinopsis}
                                    onChange={(e) =>
                                        form.setData('sinopsis', e.target.value)
                                    }
                                    maxLength={5000}
                                    className="w-full rounded-xl border border-input bg-card px-3 py-2 text-[14px] text-foreground placeholder:text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-ring"
                                />
                                <InputError message={form.errors.sinopsis} />
                            </div>

                            <div className="flex flex-col gap-2 sm:col-span-2">
                                <Label htmlFor="edit-cover">
                                    Ganti sampul (JPG, PNG, WebP maks 2 MB)
                                </Label>
                                <Input
                                    id="edit-cover"
                                    type="file"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    onChange={handleCoverChange}
                                />
                                <InputError message={form.errors.cover} />

                                {koleksi.has_cover && !previewUrl && (
                                    <div className="flex items-center gap-2 pt-1">
                                        <Checkbox
                                            id="hapus_sampul"
                                            checked={form.data.hapus_sampul}
                                            onCheckedChange={(checked) =>
                                                form.setData(
                                                    'hapus_sampul',
                                                    checked === true,
                                                )
                                            }
                                        />
                                        <Label
                                            htmlFor="hapus_sampul"
                                            className="text-[13px] font-normal text-muted-foreground"
                                        >
                                            Hapus sampul tersimpan saat ini
                                        </Label>
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="flex justify-end pt-2">
                            <Button
                                type="submit"
                                disabled={form.processing}
                                className="h-[44px] rounded-full px-6 font-bold"
                            >
                                {form.processing ? (
                                    <Spinner className="size-4" />
                                ) : (
                                    <Save
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                )}
                                Simpan perubahan
                            </Button>
                        </div>
                    </form>

                    <aside className="flex flex-col gap-[18px] lg:col-span-4">
                        <section className="internal-card flex flex-col gap-4 p-5">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                    Label QR judul
                                </h2>
                            </div>

                            <QrLabelCard label={labelQr} size={148} />

                            <Button
                                asChild
                                variant="secondary"
                                className="h-[42px] w-full rounded-full font-bold"
                            >
                                <Link
                                    href={koleksiLabelQr.url(koleksi.id_buku)}
                                >
                                    <Printer
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Cetak label QR
                                </Link>
                            </Button>
                        </section>

                        <section className="internal-card flex flex-col gap-3 p-5">
                            <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                Hapus koleksi
                            </h2>

                            {koleksi.bisa_dihapus ? (
                                <>
                                    <p className="text-[13px] leading-relaxed text-muted-foreground">
                                        Koleksi ini belum memiliki riwayat
                                        peminjaman, antrean, maupun salinan yang
                                        sedang digunakan.
                                    </p>
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        onClick={() => setDeleteOpen(true)}
                                        className="h-[42px] w-full rounded-full font-bold"
                                    >
                                        <Trash2
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Hapus koleksi
                                    </Button>
                                </>
                            ) : (
                                <p className="rounded-xl bg-background px-3.5 py-3 text-[13px] leading-relaxed text-muted-foreground">
                                    {koleksi.alasan_tidak_bisa_dihapus}
                                </p>
                            )}
                        </section>
                    </aside>
                </div>
            </div>

            <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
                <DialogContent className="internal-shell rounded-[22px] border border-border sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-[20px] font-bold tracking-[-0.02em]">
                            Hapus koleksi ini?
                        </DialogTitle>
                        <DialogDescription className="text-[14px] text-muted-foreground">
                            Tindakan ini akan menghapus metadata &ldquo;
                            {koleksi.judul}&rdquo; secara permanen dan dicatat
                            pada audit log.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDeleteOpen(false)}
                            className="rounded-full"
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={deleting}
                            onClick={handleDelete}
                            className="rounded-full font-bold"
                        >
                            {deleting ? (
                                <Spinner className="size-4" />
                            ) : (
                                <Trash2 className="size-4" aria-hidden="true" />
                            )}
                            Ya, hapus
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
