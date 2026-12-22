import { BookCover } from '@/components/simpus/book-cover';
import {
    getKoleksiStatusInfo,
    type StatusVariant,
} from '@/components/simpus/status-badge';
import { cn } from '@/lib/utils';
import type { KoleksiItem } from '@/types/katalog';

const dotColorClasses: Record<StatusVariant, string> = {
    available: 'bg-status-available-fg',
    warning: 'bg-status-warning-fg',
    danger: 'bg-status-danger-fg',
    info: 'bg-status-info-fg',
    neutral: 'bg-muted-foreground',
};

export function BookCard({
    item,
    onOpenDetail,
    showRackCode = true,
}: {
    item: KoleksiItem;
    onOpenDetail: (item: KoleksiItem) => void;
    showRackCode?: boolean;
}) {
    const status = getKoleksiStatusInfo(item);

    return (
        <button
            type="button"
            onClick={() => onOpenDetail(item)}
            className="group flex h-full w-full flex-col justify-start gap-2.5 rounded-lg text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
        >
            <div className="transition-transform duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:-translate-y-0.5">
                <BookCover
                    judul={item.judul}
                    pengarang={item.pengarang}
                    jenis={item.jenis_koleksi}
                    lokasiRak={item.lokasi_rak}
                    coverImage={item.cover_image}
                    size="shelf"
                    hideRackCode={!showRackCode}
                />
            </div>

            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <h3 className="line-clamp-2 text-[15px] leading-snug font-semibold text-foreground transition-colors group-hover:text-primary">
                    {item.judul}
                </h3>

                <p className="line-clamp-1 text-sm text-muted-foreground">
                    {item.pengarang}
                </p>

                <div className="mt-auto flex items-center justify-between gap-2 pt-1.5 text-xs text-muted-foreground">
                    <span className="inline-flex min-w-0 items-center gap-1.5">
                        <span
                            aria-hidden="true"
                            className={cn(
                                'size-1.5 shrink-0 rounded-full',
                                dotColorClasses[status.variant],
                            )}
                        />
                        <span className="truncate">{status.label}</span>
                    </span>
                    {showRackCode && (
                        <span className="shrink-0 tabular-nums">
                            {item.lokasi_rak ?? 'Digital'}
                        </span>
                    )}
                </div>
            </div>
        </button>
    );
}
