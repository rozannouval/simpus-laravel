import { useState } from 'react';
import { getJenisKoleksiLabel } from '@/components/simpus/status-badge';
import { cn } from '@/lib/utils';
import type { JenisKoleksi } from '@/types/katalog';

type BookCoverSize = 'xs' | 'sm' | 'md' | 'lg' | 'shelf';

type JacketPalette = {
    bg: string;
    spine: string;
    rule: string;
    text: string;
    meta: string;
};

// Controlled per-category palettes aligned with SiMPus ink-green & warm paper world
const CATEGORY_PALETTES: Record<JenisKoleksi, JacketPalette> = {
    buku_komputer: {
        bg: '#125849',
        spine: '#0C3D32',
        rule: 'rgba(247, 246, 239, 0.28)',
        text: '#F7F6EF',
        meta: 'rgba(247, 246, 239, 0.78)',
    },
    buku_umum: {
        bg: '#2B5B53',
        spine: '#1D3F39',
        rule: 'rgba(247, 246, 239, 0.28)',
        text: '#F7F6EF',
        meta: 'rgba(247, 246, 239, 0.78)',
    },
    referensi: {
        bg: '#31424A',
        spine: '#212D33',
        rule: 'rgba(247, 246, 239, 0.26)',
        text: '#F7F6EF',
        meta: 'rgba(247, 246, 239, 0.76)',
    },
    jurnal: {
        bg: '#7D3B2C',
        spine: '#5A291F',
        rule: 'rgba(252, 251, 246, 0.28)',
        text: '#FCFBF6',
        meta: 'rgba(252, 251, 246, 0.78)',
    },
    majalah: {
        bg: '#7E5A23',
        spine: '#593F18',
        rule: 'rgba(252, 251, 246, 0.28)',
        text: '#FCFBF6',
        meta: 'rgba(252, 251, 246, 0.78)',
    },
    buku_digital: {
        bg: '#1D4D58',
        spine: '#14353D',
        rule: 'rgba(247, 246, 239, 0.28)',
        text: '#F7F6EF',
        meta: 'rgba(247, 246, 239, 0.78)',
    },
};

const sizeClasses: Record<BookCoverSize, string> = {
    xs: 'w-11',
    sm: 'w-14',
    md: 'w-20 sm:w-24',
    lg: 'w-36 sm:w-44',
    shelf: 'w-full',
};

const imageDims: Record<BookCoverSize, { width: number; height: number }> = {
    xs: { width: 44, height: 66 },
    sm: { width: 56, height: 84 },
    md: { width: 96, height: 144 },
    lg: { width: 176, height: 264 },
    shelf: { width: 220, height: 330 },
};

export function BookCover({
    judul,
    pengarang,
    jenis,
    lokasiRak,
    coverImage,
    size = 'md',
    hideRackCode = false,
    showUrgentBookmark = false,
    className,
}: {
    judul: string;
    pengarang: string;
    jenis: JenisKoleksi;
    lokasiRak?: string | null;
    coverImage: string | null;
    size?: BookCoverSize;
    hideRackCode?: boolean;
    showUrgentBookmark?: boolean;
    className?: string;
}) {
    const [failed, setFailed] = useState(false);
    const showImage = Boolean(coverImage) && !failed;
    const palette = CATEGORY_PALETTES[jenis];
    const dims = imageDims[size];
    const isCompact = size === 'xs' || size === 'sm';
    const showTopMeta = !isCompact && size !== 'md';
    const showAuthorMeta = !isCompact && size !== 'md';
    const showBottomRack = !isCompact && !hideRackCode && Boolean(lokasiRak);

    return (
        <div
            className={cn(
                'book-jacket-shadow relative aspect-[2/3] shrink-0 overflow-hidden rounded-[6px]',
                sizeClasses[size],
                className,
            )}
            style={showImage ? undefined : { backgroundColor: palette.bg }}
        >
            {showUrgentBookmark && (
                <span
                    aria-hidden="true"
                    className="pointer-events-none absolute top-0 right-2.5 z-10 h-6 w-2.5 rounded-b-[2px] bg-brand-accent shadow-xs"
                />
            )}

            {showImage ? (
                <img
                    src={coverImage ?? undefined}
                    alt={`Sampul ${judul}`}
                    width={dims.width}
                    height={dims.height}
                    loading="lazy"
                    onError={() => setFailed(true)}
                    className="size-full object-cover"
                />
            ) : (
                <div
                    className="relative flex size-full flex-col justify-between"
                    style={{ color: palette.text }}
                >
                    <span
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-y-0 left-0"
                        style={{
                            width: isCompact ? '3px' : '5px',
                            backgroundColor: palette.spine,
                            borderRight: `1px solid ${palette.rule}`,
                        }}
                    />

                    <div
                        className={cn(
                            'flex h-full flex-col justify-between',
                            isCompact
                                ? 'p-1.5 pl-2.5'
                                : size === 'md'
                                  ? 'p-2.5 pl-3'
                                  : 'p-4 pl-5',
                        )}
                    >
                        {showTopMeta && (
                            <span
                                className="truncate text-[11px] font-medium"
                                style={{ color: palette.meta }}
                            >
                                {getJenisKoleksiLabel(jenis)}
                            </span>
                        )}

                        <div
                            className={cn(
                                'flex flex-col',
                                isCompact
                                    ? 'my-auto gap-0.5'
                                    : showTopMeta
                                      ? 'gap-2'
                                      : 'my-auto gap-1.5',
                            )}
                        >
                            {!isCompact && (
                                <span
                                    aria-hidden="true"
                                    className="block h-px w-6"
                                    style={{ backgroundColor: palette.rule }}
                                />
                            )}
                            <span
                                className={cn(
                                    'font-display leading-[1.15] font-semibold',
                                    size === 'xs' &&
                                        'line-clamp-3 text-[8px] leading-tight',
                                    size === 'sm' &&
                                        'line-clamp-3 text-[9px] leading-tight',
                                    size === 'md' && 'line-clamp-4 text-[11px]',
                                    size === 'shelf' &&
                                        'line-clamp-4 text-[15px]',
                                    size === 'lg' && 'line-clamp-5 text-lg',
                                )}
                            >
                                {judul}
                            </span>
                            {showAuthorMeta && (
                                <span
                                    className="line-clamp-1 text-xs leading-tight"
                                    style={{ color: palette.meta }}
                                >
                                    {pengarang}
                                </span>
                            )}
                        </div>

                        {showBottomRack && (
                            <div
                                className="truncate pt-2 text-[11px] font-medium tabular-nums"
                                style={{
                                    borderTop: `1px solid ${palette.rule}`,
                                    color: palette.meta,
                                }}
                            >
                                {lokasiRak}
                            </div>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
