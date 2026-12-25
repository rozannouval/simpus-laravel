import { Link } from '@inertiajs/react';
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
import { show as katalogShow } from '@/routes/katalog';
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
                            <DialogTitle className="font-display text-2xl leading-snug font-bold">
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

                        <DialogFooter className="flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <span className="text-xs text-muted-foreground">
                                {item.jenis_koleksi === 'buku_digital'
                                    ? 'Buka rincian buku untuk membaca daring atau mengunduh PDF sesuai hak akses akun kampus.'
                                    : status.canBorrow
                                      ? 'Gunakan pemindai QR di perpustakaan atau kunjungi loket sirkulasi untuk meminjam.'
                                      : item.tersedia <= 0
                                        ? 'Seluruh eksemplar sedang dipinjam. Buka rincian buku untuk mendaftar antrean.'
                                        : 'Koleksi ini hanya dapat dibaca di ruang baca perpustakaan.'}
                            </span>
                            <div className="flex shrink-0 items-center justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Tutup
                                </Button>
                                <Button asChild>
                                    <Link
                                        href={katalogShow(item.id_buku)}
                                        onClick={onClose}
                                    >
                                        Lihat rincian
                                    </Link>
                                </Button>
                            </div>
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
