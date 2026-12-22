import { BookCover } from '@/components/simpus/book-cover';
import {
    getJenisKoleksiLabel,
    getKoleksiStatusInfo,
    StatusBadge,
} from '@/components/simpus/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { KoleksiItem } from '@/types/katalog';

export function BookDetailDialog({
    item,
    onClose,
}: {
    item: KoleksiItem | null;
    onClose: () => void;
}) {
    const status = item ? getKoleksiStatusInfo(item) : null;

    return (
        <Dialog
            open={item !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent className="sm:max-w-xl">
                {item && status && (
                    <>
                        <DialogHeader>
                            <DialogTitle className="font-editorial text-2xl leading-snug font-medium">
                                {item.judul}
                            </DialogTitle>
                            <DialogDescription>
                                {item.pengarang}
                                {item.tahun_terbit
                                    ? ` · ${item.tahun_terbit}`
                                    : ''}
                            </DialogDescription>
                        </DialogHeader>

                        <div className="flex flex-col gap-5 sm:flex-row">
                            <BookCover
                                judul={item.judul}
                                pengarang={item.pengarang}
                                jenis={item.jenis_koleksi}
                                lokasiRak={item.lokasi_rak}
                                coverImage={item.cover_image}
                                size="lg"
                                className="mx-auto sm:mx-0"
                            />

                            <div className="flex min-w-0 flex-1 flex-col gap-4 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <StatusBadge
                                        variant={status.variant}
                                        label={status.label}
                                    />
                                    <span className="font-mono text-xs text-muted-foreground tabular-nums">
                                        {status.stockText}
                                    </span>
                                </div>

                                <dl className="divide-y divide-border border-y border-border text-xs">
                                    <div className="flex justify-between gap-3 py-2">
                                        <dt className="text-muted-foreground">
                                            Jenis
                                        </dt>
                                        <dd className="font-medium text-foreground">
                                            {getJenisKoleksiLabel(
                                                item.jenis_koleksi,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-3 py-2">
                                        <dt className="text-muted-foreground">
                                            Lokasi rak
                                        </dt>
                                        <dd className="font-mono font-medium text-foreground tabular-nums">
                                            {item.lokasi_rak ?? 'Akses digital'}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-3 py-2">
                                        <dt className="text-muted-foreground">
                                            ISBN
                                        </dt>
                                        <dd className="font-mono font-medium text-foreground tabular-nums">
                                            {item.isbn ?? '—'}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-3 py-2">
                                        <dt className="text-muted-foreground">
                                            Penerbit
                                        </dt>
                                        <dd className="text-right font-medium text-foreground">
                                            {item.penerbit ?? '—'}
                                        </dd>
                                    </div>
                                </dl>

                                {item.sinopsis && (
                                    <p className="text-sm leading-relaxed text-muted-foreground">
                                        {item.sinopsis}
                                    </p>
                                )}
                            </div>
                        </div>

                        <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <span className="text-xs text-muted-foreground">
                                {item.jenis_koleksi === 'buku_digital'
                                    ? 'Baca daring akan tersedia setelah modul dokumen digital diaktifkan.'
                                    : status.canBorrow
                                      ? 'Gunakan pemindai QR di perpustakaan atau hubungi meja layanan untuk meminjam.'
                                      : item.tersedia <= 0
                                        ? 'Seluruh eksemplar sedang dipinjam. Hubungi petugas untuk informasi pengembalian.'
                                        : 'Koleksi ini hanya dapat dibaca di ruang baca perpustakaan.'}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onClose}
                            >
                                Tutup
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
