import { Form, Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Upload,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import {
    DataTable,
    type DataTableColumn,
} from '@/components/simpus/data-table';
import { InternalStatusPill } from '@/components/simpus/internal-ui';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { dashboard as internalDashboard } from '@/routes/internal';
import { index as anggotaIndex } from '@/routes/petugas/anggota';
import {
    batal,
    index as imporIndex,
    konfirmasi,
    pratinjau as imporPratinjau,
    template as imporTemplate,
    unduhKesalahan,
} from '@/routes/petugas/impor-anggota';
import type {
    BarisBermasalah,
    BarisPratinjauValid,
    HasilImpor,
    PratinjauImpor,
} from '@/types/impor';

type Props = {
    step: number;
    pratinjau: PratinjauImpor | null;
    hasil: HasilImpor | null;
    batas: {
        max_mib: number;
        max_rows: number;
        ttl_menit: number;
    };
};

type FilterKategori = 'semua' | 'bermasalah' | 'baru' | 'berubah' | 'tetap';

type UnifiedRow =
    | {
          kind: 'valid';
          row_number: number;
          kategori: 'baru' | 'berubah' | 'tetap';
          data: BarisPratinjauValid;
      }
    | {
          kind: 'error';
          row_number: number;
          kategori: 'bermasalah';
          data: BarisBermasalah;
      };

const STEPS = [
    { number: 1, label: 'Unggah' },
    { number: 2, label: 'Periksa' },
    { number: 3, label: 'Konfirmasi' },
    { number: 4, label: 'Hasil' },
];

export default function ImporAnggotaPage({
    step: serverStep,
    pratinjau,
    hasil,
    batas,
}: Props) {
    const [confirming, setConfirming] = useState(false);
    const [showUploadForm, setShowUploadForm] = useState(false);
    const [filter, setFilter] = useState<FilterKategori>('semua');

    const activeStep = showUploadForm
        ? 1
        : serverStep === 4
          ? 4
          : confirming && pratinjau?.bisa_konfirmasi
            ? 3
            : pratinjau
              ? 2
              : 1;

    const allRows: UnifiedRow[] = pratinjau
        ? [
              ...pratinjau.bermasalah.map((data) => ({
                  kind: 'error' as const,
                  row_number: data.row_number,
                  kategori: 'bermasalah' as const,
                  data,
              })),
              ...pratinjau.baru.map((data) => ({
                  kind: 'valid' as const,
                  row_number: data.row_number,
                  kategori: 'baru' as const,
                  data,
              })),
              ...pratinjau.berubah.map((data) => ({
                  kind: 'valid' as const,
                  row_number: data.row_number,
                  kategori: 'berubah' as const,
                  data,
              })),
              ...pratinjau.tetap.map((data) => ({
                  kind: 'valid' as const,
                  row_number: data.row_number,
                  kategori: 'tetap' as const,
                  data,
              })),
          ].sort((a, b) => a.row_number - b.row_number)
        : [];

    const filteredRows =
        filter === 'semua'
            ? allRows
            : allRows.filter((row) => row.kategori === filter);

    const columns: DataTableColumn<UnifiedRow>[] = [
        {
            key: 'baris',
            header: 'Baris',
            className: 'whitespace-nowrap tabular-nums text-muted-foreground',
            cell: (row) => `#${row.row_number}`,
        },
        {
            key: 'kategori',
            header: 'Kategori',
            className: 'whitespace-nowrap',
            cell: (row) => {
                if (row.kategori === 'bermasalah') {
                    return (
                        <InternalStatusPill tone="coral" label="Bermasalah" />
                    );
                }
                if (row.kategori === 'baru') {
                    return <InternalStatusPill tone="mint" label="Baru" />;
                }
                if (row.kategori === 'berubah') {
                    return <InternalStatusPill tone="yellow" label="Berubah" />;
                }
                return <InternalStatusPill tone="neutral" label="Tetap" />;
            },
        },
        {
            key: 'identitas',
            header: 'NIM / NIP',
            className: 'whitespace-nowrap font-medium tabular-nums',
            cell: (row) =>
                row.kind === 'error'
                    ? row.data.nim_nip_mentah || '—'
                    : row.data.nim_nip,
        },
        {
            key: 'detail',
            header: 'Rincian / alasan',
            cell: (row) => {
                if (row.kind === 'error') {
                    return (
                        <ul className="flex flex-col gap-0.5 text-xs text-status-danger-fg">
                            {row.data.alasan.map((msg, idx) => (
                                <li key={idx}>{msg}</li>
                            ))}
                        </ul>
                    );
                }

                if (row.kategori === 'berubah') {
                    return (
                        <ul className="flex flex-col gap-0.5 text-xs">
                            {row.data.perubahan.map((chg) => (
                                <li key={chg.bidang}>
                                    <span className="font-medium text-foreground">
                                        {chg.bidang}:
                                    </span>{' '}
                                    <span className="text-muted-foreground line-through">
                                        {chg.lama || '—'}
                                    </span>{' '}
                                    →{' '}
                                    <span className="font-medium text-foreground">
                                        {chg.baru || '—'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    );
                }

                return (
                    <div className="flex flex-col gap-0.5 text-xs">
                        <span className="font-medium text-foreground">
                            {row.data.nama_lengkap}
                        </span>
                        <span className="text-muted-foreground">
                            {row.data.email} · {row.data.jenis_anggota} ·{' '}
                            {row.data.jurusan_prodi || '—'} · role:{' '}
                            {row.data.role}
                        </span>
                    </div>
                );
            },
        },
    ];

    const handleCancel = () => {
        setConfirming(false);
        setShowUploadForm(false);
        router.post(batal.url());
    };

    const handleDownloadErrors = () => {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = unduhKesalahan.url();
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        if (csrfMeta) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = '_token';
            input.value = csrfMeta.getAttribute('content') ?? '';
            form.appendChild(input);
        }
        document.body.appendChild(form);
        form.submit();
        form.remove();
    };

    return (
        <>
            <Head title="Impor Data Anggota" />

            <div className="flex flex-col gap-[18px]">
                <div className="flex flex-col gap-1">
                    <h1 className="text-[22px] leading-tight font-bold tracking-[-0.025em] text-foreground sm:text-[26px]">
                        Impor data anggota kampus
                    </h1>
                    <p className="text-[13px] text-muted-foreground sm:text-[14px]">
                        Unggah berkas XLSX atau CSV dari BAAK, periksa setiap
                        baris, lalu konfirmasi sebelum sinkronisasi.
                    </p>
                </div>

                <ol
                    aria-label="Tahapan impor anggota"
                    className="grid grid-cols-2 gap-2.5 sm:grid-cols-4"
                >
                    {STEPS.map((item) => {
                        const isActive = item.number === activeStep;
                        const isDone = item.number < activeStep;
                        return (
                            <li
                                key={item.number}
                                aria-current={isActive ? 'step' : undefined}
                                className={`flex items-center gap-2 rounded-full px-4 py-2.5 text-[13px] font-bold ${
                                    isActive
                                        ? 'bg-primary text-primary-foreground'
                                        : isDone
                                          ? 'bg-[#DEF6EE] text-[#065D4E] dark:bg-[#12332C] dark:text-[#7CE8D5]'
                                          : 'bg-card text-muted-foreground shadow-[var(--internal-card-shadow)]'
                                }`}
                            >
                                <span className="tabular-nums">
                                    {item.number}.
                                </span>
                                <span>{item.label}</span>
                            </li>
                        );
                    })}
                </ol>

                {activeStep === 1 && (
                    <Card className="internal-card border-0">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <FileSpreadsheet
                                    className="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                1. Unggah berkas anggota
                            </CardTitle>
                            <CardDescription>
                                Maksimal {batas.max_mib} MiB dan{' '}
                                {batas.max_rows.toLocaleString('id-ID')} baris
                                data. Kolom wajib: nim_nip, nama_lengkap, email,
                                no_telepon, status, jurusan_prodi.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-5">
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    asChild
                                    className="rounded-full"
                                >
                                    <a href={imporTemplate.url('csv')}>
                                        <Download data-icon="inline-start" />
                                        Unduh template CSV
                                    </a>
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    asChild
                                    className="rounded-full"
                                >
                                    <a href={imporTemplate.url('xlsx')}>
                                        <Download data-icon="inline-start" />
                                        Unduh template XLSX
                                    </a>
                                </Button>
                            </div>

                            <Form
                                {...imporPratinjau.form()}
                                encType="multipart/form-data"
                                onSuccess={() => {
                                    setShowUploadForm(false);
                                    setConfirming(false);
                                    setFilter('semua');
                                }}
                                className="flex flex-col gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="flex flex-col gap-2">
                                            <Label htmlFor="file-impor">
                                                Pilih berkas (.csv atau .xlsx)
                                            </Label>
                                            <Input
                                                id="file-impor"
                                                type="file"
                                                name="file"
                                                accept=".csv,.xlsx"
                                                required
                                                className="h-11 rounded-[14px] bg-background"
                                                aria-invalid={Boolean(
                                                    errors.file,
                                                )}
                                            />
                                            {errors.file && (
                                                <p className="text-sm text-destructive">
                                                    {errors.file}
                                                </p>
                                            )}
                                        </div>

                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                className="h-11 rounded-full px-6 font-bold"
                                            >
                                                {processing ? (
                                                    <Spinner data-icon="inline-start" />
                                                ) : (
                                                    <Upload data-icon="inline-start" />
                                                )}
                                                Periksa berkas
                                            </Button>

                                            {pratinjau && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setShowUploadForm(false)
                                                    }
                                                >
                                                    Kembali ke pratinjau
                                                </Button>
                                            )}
                                        </div>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                )}

                {activeStep === 2 && pratinjau && (
                    <div className="flex flex-col gap-4">
                        {pratinjau.kesalahan_file.length > 0 && (
                            <Alert variant="destructive">
                                <XCircle aria-hidden="true" />
                                <AlertTitle>Berkas ditolak</AlertTitle>
                                <AlertDescription>
                                    <ul className="list-disc pl-4">
                                        {pratinjau.kesalahan_file.map(
                                            (err, idx) => (
                                                <li key={idx}>{err}</li>
                                            ),
                                        )}
                                    </ul>
                                </AlertDescription>
                            </Alert>
                        )}

                        {pratinjau.ringkasan.bermasalah > 0 && (
                            <Alert variant="destructive">
                                <AlertTriangle aria-hidden="true" />
                                <AlertTitle>
                                    Konfirmasi diblokir (
                                    {pratinjau.ringkasan.bermasalah} baris
                                    bermasalah)
                                </AlertTitle>
                                <AlertDescription>
                                    Perbaiki seluruh baris bermasalah di berkas
                                    sumber, lalu unggah ulang. Tidak ada data
                                    akun yang diubah.
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                            {[
                                {
                                    label: 'Total baris',
                                    value: pratinjau.ringkasan.total,
                                },
                                {
                                    label: 'Baru',
                                    value: pratinjau.ringkasan.baru,
                                },
                                {
                                    label: 'Berubah',
                                    value: pratinjau.ringkasan.berubah,
                                },
                                {
                                    label: 'Tetap',
                                    value: pratinjau.ringkasan.tetap,
                                },
                                {
                                    label: 'Bermasalah',
                                    value: pratinjau.ringkasan.bermasalah,
                                },
                            ].map((stat) => (
                                <Card
                                    key={stat.label}
                                    className="internal-card gap-1 border-0 py-3"
                                >
                                    <CardContent className="flex flex-col gap-0.5 px-4">
                                        <span className="text-xs text-muted-foreground">
                                            {stat.label}
                                        </span>
                                        <span className="text-xl font-semibold text-foreground tabular-nums">
                                            {stat.value}
                                        </span>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <ToggleGroup
                                type="single"
                                value={filter}
                                onValueChange={(value) => {
                                    if (value) {
                                        setFilter(value as FilterKategori);
                                    }
                                }}
                                variant="outline"
                                size="sm"
                                aria-label="Filter kategori baris"
                            >
                                <ToggleGroupItem value="semua">
                                    Semua
                                </ToggleGroupItem>
                                <ToggleGroupItem value="bermasalah">
                                    Bermasalah
                                </ToggleGroupItem>
                                <ToggleGroupItem value="baru">
                                    Baru
                                </ToggleGroupItem>
                                <ToggleGroupItem value="berubah">
                                    Berubah
                                </ToggleGroupItem>
                                <ToggleGroupItem value="tetap">
                                    Tetap
                                </ToggleGroupItem>
                            </ToggleGroup>

                            <div className="flex flex-wrap gap-2">
                                {pratinjau.ringkasan.bermasalah > 0 && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={handleDownloadErrors}
                                    >
                                        <Download data-icon="inline-start" />
                                        Unduh kesalahan CSV
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setShowUploadForm(true)}
                                >
                                    <Upload data-icon="inline-start" />
                                    Unggah ulang
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={handleCancel}
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={!pratinjau.bisa_konfirmasi}
                                    onClick={() => setConfirming(true)}
                                >
                                    Lanjut ke konfirmasi
                                    <ArrowRight data-icon="inline-end" />
                                </Button>
                            </div>
                        </div>

                        <DataTable
                            columns={columns}
                            rows={filteredRows}
                            rowKey={(row) =>
                                `${row.kategori}-${row.row_number}`
                            }
                            emptyTitle="Tidak ada baris pada kategori ini"
                            emptyDescription="Pilih kategori lain untuk melihat rincian hasil pemeriksaan berkas."
                        />
                    </div>
                )}

                {activeStep === 3 && pratinjau && (
                    <Card className="internal-card border-0">
                        <CardHeader>
                            <CardTitle className="text-base">
                                3. Konfirmasi pratinjau impor
                            </CardTitle>
                            <CardDescription>
                                Berkas {pratinjau.nama_file} (
                                {pratinjau.format.toUpperCase()}) tidak memiliki
                                baris bermasalah.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            Ringkasan: {pratinjau.ringkasan.baru} baru,{' '}
                            {pratinjau.ringkasan.berubah} berubah,{' '}
                            {pratinjau.ringkasan.tetap} tetap (total{' '}
                            {pratinjau.ringkasan.total} baris). Pratinjau
                            berlaku {batas.ttl_menit} menit sejak diperiksa.
                        </CardContent>
                        <CardFooter className="flex flex-wrap justify-between gap-2">
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setConfirming(false)}
                                >
                                    <ArrowLeft data-icon="inline-start" />
                                    Kembali
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={handleCancel}
                                >
                                    Batal
                                </Button>
                            </div>
                            <Form {...konfirmasi.form()}>
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="token"
                                            value={pratinjau.token}
                                        />
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {processing && (
                                                <Spinner data-icon="inline-start" />
                                            )}
                                            Konfirmasi pratinjau
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </CardFooter>
                    </Card>
                )}

                {activeStep === 4 && hasil && (
                    <Card className="internal-card border-0">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <CheckCircle2
                                    className="size-4 text-status-available-fg"
                                    aria-hidden="true"
                                />
                                4. Ringkasan pratinjau selesai
                            </CardTitle>
                            <CardDescription>
                                Referensi {hasil.referensi} · {hasil.waktu}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-3 text-sm">
                            <Alert>
                                <AlertTitle>Status simulasi</AlertTitle>
                                <AlertDescription>
                                    {hasil.pesan}
                                </AlertDescription>
                            </Alert>
                            <p className="text-muted-foreground tabular-nums">
                                Baru: {hasil.ringkasan.baru} · Berubah:{' '}
                                {hasil.ringkasan.berubah} · Tetap:{' '}
                                {hasil.ringkasan.tetap} · Bermasalah:{' '}
                                {hasil.ringkasan.bermasalah} (total{' '}
                                {hasil.ringkasan.total} baris).
                            </p>
                        </CardContent>
                        <CardFooter className="flex flex-wrap gap-2">
                            <Button asChild>
                                <Link href={anggotaIndex()}>Lihat anggota</Link>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => router.get(imporIndex.url())}
                            >
                                Impor lagi
                            </Button>
                        </CardFooter>
                    </Card>
                )}
            </div>
        </>
    );
}

ImporAnggotaPage.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: internalDashboard(),
        },
        {
            title: 'Impor Anggota',
            href: imporIndex(),
        },
    ],
};
