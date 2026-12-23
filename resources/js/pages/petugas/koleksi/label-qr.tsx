import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { QrLabelCard } from '@/components/simpus/qr-label-card';
import { Button } from '@/components/ui/button';
import { show as koleksiShow } from '@/routes/petugas/koleksi';
import type { KoleksiLabelQr } from '@/types/koleksi';

type Props = {
    labelQr: KoleksiLabelQr;
    backUrl?: string;
};

export default function PetugasKoleksiLabelQr({ labelQr, backUrl }: Props) {
    return (
        <>
            <Head title={`Label QR · ${labelQr.judul}`} />

            <div className="flex flex-col gap-[18px]">
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Link
                        href={backUrl ?? koleksiShow.url(labelQr.id_buku)}
                        className="inline-flex w-fit items-center gap-1.5 rounded-full px-1 py-1 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Kembali ke detail koleksi
                    </Link>

                    <Button
                        type="button"
                        onClick={() => window.print()}
                        className="h-[42px] rounded-full px-5 font-bold"
                    >
                        <Printer className="size-4" aria-hidden="true" />
                        Cetak label
                    </Button>
                </div>

                <div className="flex justify-center py-4 print:py-0">
                    <QrLabelCard
                        label={labelQr}
                        size={220}
                        className="w-full max-w-sm shadow-[var(--internal-card-shadow)]"
                    />
                </div>

                <p className="text-center text-[13px] text-muted-foreground print:hidden">
                    Label ini dibuat langsung saat halaman dibuka tanpa
                    menyimpan gambar QR di basis data.
                </p>
            </div>
        </>
    );
}
