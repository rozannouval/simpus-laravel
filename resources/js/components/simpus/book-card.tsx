import { MapPin } from 'lucide-react';
import { BookCover } from '@/components/simpus/book-cover';
import {
    getJenisKoleksiLabel,
    getKoleksiStatusInfo,
    StatusBadge,
} from '@/components/simpus/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import type { KoleksiItem } from '@/types/katalog';

export function BookCard({
    item,
    onOpenDetail,
}: {
    item: KoleksiItem;
    onOpenDetail: (item: KoleksiItem) => void;
}) {
    const status = getKoleksiStatusInfo(item);

    return (
        <Card className="h-full gap-0 py-0 shadow-none transition-colors hover:border-primary/40">
            <CardContent className="flex h-full gap-4 p-4">
                <BookCover
                    judul={item.judul}
                    pengarang={item.pengarang}
                    jenis={item.jenis_koleksi}
                    lokasiRak={item.lokasi_rak}
                    coverImage={item.cover_image}
                    size="md"
                />

                <div className="flex min-w-0 flex-1 flex-col justify-between gap-3">
                    <div className="flex flex-col gap-1.5">
                        <div className="flex flex-wrap items-center gap-1.5">
                            <StatusBadge
                                variant={status.variant}
                                label={status.label}
                            />
                            <span className="text-xs text-muted-foreground">
                                {getJenisKoleksiLabel(item.jenis_koleksi)}
                            </span>
                        </div>

                        <h2 className="line-clamp-2 text-sm leading-snug font-semibold text-foreground sm:text-base">
                            {item.judul}
                        </h2>

                        <p className="line-clamp-1 text-xs text-muted-foreground sm:text-sm">
                            {item.pengarang}
                            {item.tahun_terbit ? ` · ${item.tahun_terbit}` : ''}
                        </p>
                    </div>

                    <div className="flex flex-col gap-2.5 border-t border-border pt-2.5">
                        <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-1 font-medium text-foreground">
                                <MapPin
                                    className="size-3.5 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                {item.lokasi_rak ?? 'Koleksi digital'}
                            </span>
                            <span className="tabular-nums">
                                {status.stockText}
                            </span>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="w-full"
                            onClick={() => onOpenDetail(item)}
                        >
                            Lihat rincian
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
