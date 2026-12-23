import { QRCodeSVG } from 'qrcode.react';
import { cn } from '@/lib/utils';
import type { KoleksiLabelQr } from '@/types/koleksi';

export function QrLabelCard({
    label,
    size = 156,
    className,
}: {
    label: KoleksiLabelQr;
    size?: number;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex flex-col items-center gap-3 rounded-[18px] border border-border bg-white p-5 text-[#102322] print:rounded-lg print:border-[#102322] print:shadow-none',
                className,
            )}
        >
            <div className="flex w-full items-center justify-between gap-2 border-b border-[#E9EDEC] pb-2 text-[11px] font-bold tracking-wide text-[#005B56] uppercase">
                <span>SiMPus · STMIK-MI</span>
                <span>{label.jenis_label}</span>
            </div>

            <div className="rounded-xl border border-[#E9EDEC] bg-white p-3">
                <QRCodeSVG
                    value={label.kode_qr}
                    size={size}
                    level="M"
                    marginSize={1}
                    title={`Kode QR ${label.kode_qr}`}
                />
            </div>

            <div className="flex w-full flex-col items-center gap-1 text-center">
                <p className="text-[14px] font-bold tracking-tight text-[#102322] tabular-nums">
                    {label.kode_qr}
                </p>
                <p className="line-clamp-2 text-[13px] leading-snug font-bold text-[#102322]">
                    {label.judul}
                </p>
                <p className="line-clamp-1 text-[12px] text-[#536260]">
                    {label.pengarang}
                </p>
                <div className="mt-1 flex flex-wrap items-center justify-center gap-x-3 gap-y-0.5 text-[11px] text-[#536260] tabular-nums">
                    <span>ID #{label.id_buku}</span>
                    <span>Rak: {label.lokasi_rak ?? 'Digital'}</span>
                    {label.isbn && <span>ISBN: {label.isbn}</span>}
                </div>
            </div>
        </div>
    );
}
