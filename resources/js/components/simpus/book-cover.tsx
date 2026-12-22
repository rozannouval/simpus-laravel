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

const JACKET_PALETTES: readonly JacketPalette[] = [
    {
        bg: '#1E3A5F',
        spine: '#152942',
        rule: 'rgba(246, 242, 234, 0.28)',
        text: '#F6F2EA',
        meta: 'rgba(246, 242, 234, 0.72)',
    },
    {
        bg: '#1F4238',
        spine: '#163028',
        rule: 'rgba(244, 240, 232, 0.28)',
        text: '#F4F0E8',
        meta: 'rgba(244, 240, 232, 0.72)',
    },
    {
        bg: '#6B2D32',
        spine: '#4E1F23',
        rule: 'rgba(247, 241, 235, 0.28)',
        text: '#F7F1EB',
        meta: 'rgba(247, 241, 235, 0.74)',
    },
    {
        bg: '#6A4B22',
        spine: '#4C3618',
        rule: 'rgba(248, 244, 235, 0.28)',
        text: '#F8F4EB',
        meta: 'rgba(248, 244, 235, 0.74)',
    },
    {
        bg: '#2A3038',
        spine: '#1D2228',
        rule: 'rgba(242, 239, 233, 0.26)',
        text: '#F2EFE9',
        meta: 'rgba(242, 239, 233, 0.70)',
    },
    {
        bg: '#1D4952',
        spine: '#14343B',
        rule: 'rgba(243, 241, 234, 0.28)',
        text: '#F3F1EA',
        meta: 'rgba(243, 241, 234, 0.72)',
    },
];

function getJacketPalette(seed: string): JacketPalette {
    let hash = 2166136261;
    for (let i = 0; i < seed.length; i++) {
        hash ^= seed.charCodeAt(i);
        hash = Math.imul(hash, 16777619) >>> 0;
    }

    return JACKET_PALETTES[hash % JACKET_PALETTES.length];
}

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
    const palette = getJacketPalette(`${jenis}:${judul}`);
    const dims = imageDims[size];
    const isCompact = size === 'xs' || size === 'sm';
    const showTopMeta = !isCompact && size !== 'md';
    const showAuthorMeta = !isCompact && size !== 'md';

    return (
        <div
            className={cn(
                'book-jacket-shadow relative aspect-[2/3] shrink-0 overflow-hidden rounded-[4px]',
                sizeClasses[size],
                className,
            )}
            style={showImage ? undefined : { backgroundColor: palette.bg }}
        >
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
                            width: isCompact ? '3px' : '6px',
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
                                  ? 'p-2.5 pl-3.5'
                                  : 'p-4 pl-5',
                        )}
                    >
                        {showTopMeta && (
                            <span
                                className="truncate font-mono text-[11px] leading-tight"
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
                                    'font-editorial leading-[1.18] font-medium',
                                    size === 'xs' &&
                                        'line-clamp-3 text-[8px] leading-tight',
                                    size === 'sm' &&
                                        'line-clamp-3 text-[9px] leading-tight',
                                    size === 'md' && 'line-clamp-4 text-[12px]',
                                    size === 'shelf' &&
                                        'line-clamp-4 text-[15px] sm:text-base',
                                    size === 'lg' && 'line-clamp-5 text-lg',
                                )}
                            >
                                {judul}
                            </span>
                            {showAuthorMeta && (
                                <span
                                    className="line-clamp-1 text-[11px] leading-tight"
                                    style={{ color: palette.meta }}
                                >
                                    {pengarang}
                                </span>
                            )}
                        </div>

                        {!isCompact && (
                            <div
                                className="flex items-center justify-between gap-2 pt-2 font-mono text-[10px] tabular-nums"
                                style={{
                                    borderTop: `1px solid ${palette.rule}`,
                                    color: palette.meta,
                                }}
                            >
                                <span className="truncate">
                                    {lokasiRak ?? 'DIGITAL'}
                                </span>
                            </div>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
