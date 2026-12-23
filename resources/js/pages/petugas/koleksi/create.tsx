import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ImagePlus, Save, Trash2 } from 'lucide-react';
import { type ChangeEvent, type FormEvent, useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
    index as koleksiIndex,
    store as koleksiStore,
} from '@/routes/petugas/koleksi';
import type { JenisKoleksi, JenisOption } from '@/types/katalog';

type Props = {
    jenisOptions: JenisOption[];
};

export default function PetugasKoleksiCreate({ jenisOptions }: Props) {
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);

    const form = useForm<{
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
    }>({
        judul: '',
        pengarang: '',
        penerbit: '',
        isbn: '',
        tahun_terbit: '',
        jenis_koleksi: 'buku_komputer',
        kategori: '',
        jumlah_eksemplar: '1',
        tersedia: '1',
        lokasi_rak: '',
        sinopsis: '',
        rfid_tag_id: '',
        cover: null,
    });

    const isDigital = form.data.jenis_koleksi === 'buku_digital';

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
                nextJenis === 'buku_digital'
                    ? '0'
                    : prev.jumlah_eksemplar === '0'
                      ? '1'
                      : prev.jumlah_eksemplar,
            tersedia:
                nextJenis === 'buku_digital'
                    ? '0'
                    : prev.tersedia === '0'
                      ? '1'
                      : prev.tersedia,
            lokasi_rak: nextJenis === 'buku_digital' ? '' : prev.lokasi_rak,
        }));
    };

    const handleCoverChange = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
        setPreviewUrl(file ? URL.createObjectURL(file) : null);
        form.setData('cover', file);
    };

    const handleClearCover = () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
        setPreviewUrl(null);
        form.setData('cover', null);
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(koleksiStore.url(), {
            forceFormData: true,
        });
    };

    return (
        <>
            <Head title="Tambah Koleksi" />

            <div className="flex flex-col gap-[18px]">
                <div className="flex flex-col gap-2">
                    <Link
                        href={koleksiIndex()}
                        className="inline-flex w-fit items-center gap-1.5 rounded-full px-1 py-1 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Kembali ke daftar koleksi
                    </Link>

                    <h1 className="text-[22px] leading-tight font-bold tracking-[-0.025em] text-foreground sm:text-[26px]">
                        Tambah koleksi baru
                    </h1>
                </div>

                <form
                    onSubmit={handleSubmit}
                    className="grid grid-cols-1 gap-[18px] lg:grid-cols-12"
                >
                    <section className="internal-card flex flex-col gap-4 p-5 lg:col-span-8">
                        <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                            Metadata koleksi
                        </h2>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-1.5 sm:col-span-2">
                                <Label htmlFor="judul">Judul koleksi *</Label>
                                <Input
                                    id="judul"
                                    value={form.data.judul}
                                    onChange={(e) =>
                                        form.setData('judul', e.target.value)
                                    }
                                    required
                                    maxLength={200}
                                    placeholder="Masukkan judul lengkap"
                                />
                                <InputError message={form.errors.judul} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="pengarang">Pengarang</Label>
                                <Input
                                    id="pengarang"
                                    value={form.data.pengarang}
                                    onChange={(e) =>
                                        form.setData(
                                            'pengarang',
                                            e.target.value,
                                        )
                                    }
                                    maxLength={100}
                                    placeholder="Nama penulis"
                                />
                                <InputError message={form.errors.pengarang} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="penerbit">Penerbit</Label>
                                <Input
                                    id="penerbit"
                                    value={form.data.penerbit}
                                    onChange={(e) =>
                                        form.setData('penerbit', e.target.value)
                                    }
                                    maxLength={100}
                                    placeholder="Nama penerbit"
                                />
                                <InputError message={form.errors.penerbit} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="jenis_koleksi">
                                    Jenis koleksi *
                                </Label>
                                <Select
                                    value={form.data.jenis_koleksi}
                                    onValueChange={handleJenisChange}
                                >
                                    <SelectTrigger id="jenis_koleksi">
                                        <SelectValue placeholder="Pilih jenis" />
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
                                <Label htmlFor="kategori">Kategori</Label>
                                <Input
                                    id="kategori"
                                    value={form.data.kategori}
                                    onChange={(e) =>
                                        form.setData('kategori', e.target.value)
                                    }
                                    maxLength={50}
                                    placeholder="Mis. Rekayasa Perangkat Lunak"
                                />
                                <InputError message={form.errors.kategori} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="isbn">ISBN</Label>
                                <Input
                                    id="isbn"
                                    value={form.data.isbn}
                                    onChange={(e) =>
                                        form.setData('isbn', e.target.value)
                                    }
                                    maxLength={20}
                                    placeholder="978-602-..."
                                />
                                <InputError message={form.errors.isbn} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="tahun_terbit">
                                    Tahun terbit
                                </Label>
                                <Input
                                    id="tahun_terbit"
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
                                    placeholder="2026"
                                />
                                <InputError
                                    message={form.errors.tahun_terbit}
                                />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="jumlah_eksemplar">
                                    Jumlah eksemplar *
                                </Label>
                                <Input
                                    id="jumlah_eksemplar"
                                    type="number"
                                    min={0}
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
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="tersedia">
                                    Stok tersedia *
                                </Label>
                                <Input
                                    id="tersedia"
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
                                <Label htmlFor="lokasi_rak">Lokasi rak</Label>
                                <Input
                                    id="lokasi_rak"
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
                                    placeholder={
                                        isDigital
                                            ? 'Tidak berlaku untuk digital'
                                            : 'Mis. RAK-TI-02'
                                    }
                                />
                                <InputError message={form.errors.lokasi_rak} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="rfid_tag_id">
                                    Kode RFID (opsional)
                                </Label>
                                <Input
                                    id="rfid_tag_id"
                                    value={form.data.rfid_tag_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'rfid_tag_id',
                                            e.target.value,
                                        )
                                    }
                                    maxLength={50}
                                    placeholder="Kosongkan jika belum ada"
                                />
                                <InputError message={form.errors.rfid_tag_id} />
                            </div>

                            <div className="flex flex-col gap-1.5 sm:col-span-2">
                                <Label htmlFor="sinopsis">Sinopsis</Label>
                                <textarea
                                    id="sinopsis"
                                    rows={4}
                                    value={form.data.sinopsis}
                                    onChange={(e) =>
                                        form.setData('sinopsis', e.target.value)
                                    }
                                    maxLength={5000}
                                    placeholder="Ringkasan singkat isi koleksi"
                                    className="w-full rounded-xl border border-input bg-card px-3 py-2 text-[14px] text-foreground placeholder:text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-ring"
                                />
                                <InputError message={form.errors.sinopsis} />
                            </div>
                        </div>

                        {isDigital && (
                            <p className="rounded-xl bg-background px-4 py-3 text-[13px] text-muted-foreground">
                                Koleksi digital otomatis memakai stok fisik 0/0
                                dan tanpa lokasi rak fisik. Pengunggahan berkas
                                digital terlindungi akan diaktifkan pada tahap
                                layanan digital.
                            </p>
                        )}
                    </section>

                    <aside className="flex flex-col gap-[18px] lg:col-span-4">
                        <section className="internal-card flex flex-col gap-4 p-5">
                            <h2 className="text-[17px] font-bold tracking-[-0.02em] text-foreground">
                                Sampul buku
                            </h2>

                            <div className="flex aspect-[2/3] w-44 items-center justify-center self-center overflow-hidden rounded-xl border border-dashed border-border bg-background">
                                {previewUrl ? (
                                    <img
                                        src={previewUrl}
                                        alt="Pratinjau sampul baru"
                                        className="size-full object-cover"
                                    />
                                ) : (
                                    <div className="flex flex-col items-center gap-2 px-4 text-center text-[12px] text-muted-foreground">
                                        <ImagePlus
                                            className="size-6"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            JPG, PNG, atau WebP maks 2 MB
                                        </span>
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-col gap-2">
                                <Label htmlFor="cover">Unggah sampul</Label>
                                <Input
                                    id="cover"
                                    type="file"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    onChange={handleCoverChange}
                                />
                                <InputError message={form.errors.cover} />
                            </div>

                            {previewUrl && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={handleClearCover}
                                    className="w-fit rounded-full text-destructive"
                                >
                                    <Trash2
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Hapus pilihan
                                </Button>
                            )}
                        </section>

                        <div className="flex flex-col gap-2 sm:flex-row lg:flex-col">
                            <Button
                                type="submit"
                                disabled={form.processing}
                                className="h-[44px] w-full rounded-full font-bold"
                            >
                                {form.processing ? (
                                    <Spinner className="size-4" />
                                ) : (
                                    <Save
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                )}
                                Simpan koleksi
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                className="h-[44px] w-full rounded-full"
                            >
                                <Link href={koleksiIndex()}>Batal</Link>
                            </Button>
                        </div>
                    </aside>
                </form>
            </div>
        </>
    );
}
