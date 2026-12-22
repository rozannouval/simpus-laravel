import { useState } from 'react';
import { getJenisKoleksiLabel } from '@/components/simpus/status-badge';
import { cn } from '@/lib/utils';
import type { JenisKoleksi } from '@/types/katalog';

type BookCoverSize = 'sm' | 'md' | 'lg';

const sizeClasses: Record<BookCoverSize, string> = {
    sm: 'w-14',
    md: 'w-24 sm:w-28',
    lg: 'w-36 sm:w-44',
};

export function BookCover({
    judul,
    pengarang,
    jenis,
    lokasiRak,
    coverImage,
    size = 'md',
    className,
}: {
    judul: string;
    pengarang: string;
    jenis: JenisKoleksi;
    lokasiRak: string | null;
    coverImage: string | null;
    size?: BookCoverSize;
    className?: string;
}) {
    const [failed, setFailed] = useState(false);
    const showImage = Boolean(coverImage) && !failed;

    return (
        <div
            className={cn(
                'relative aspect-[2/3] shrink-0 overflow-hidden rounded-md border border-border bg-muted',
                sizeClasses[size],
                className,
            )}
        >
            {showImage ? (
                <img
                    src={coverImage ?? undefined}
                    alt={`Sampul ${judul}`}
                    loading="lazy"
                    onError={() => setFailed(true)}
                    className="size-full object-cover"
                />
            ) : (
                <div className="flex size-full flex-col justify-between bg-secondary p-2.5 text-secondary-foreground">
                    <span className="truncate text-[10px] font-medium text-muted-foreground">
                        {getJenisKoleksiLabel(jenis)}
                    </span>
                    <div className="flex flex-col gap-1">
                        <span
                            className={cn(
                                'line-clamp-3 leading-tight font-semibold text-foreground',
                                size === 'sm' ? 'text-[9px]' : 'text-xs',
                            )}
                        >
                            {judul}
                        </span>
                        {size !== 'sm' && (
                            <span className="line-clamp-1 text-[10px] text-muted-foreground">
                                {pengarang}
                            </span>
                        )}
                    </div>
                    <span className="truncate border-t border-border pt-1 text-[10px] font-medium text-muted-foreground tabular-nums">
                        {lokasiRak ?? 'Non-rak'}
                    </span>
                </div>
            )}
        </div>
    );
}
