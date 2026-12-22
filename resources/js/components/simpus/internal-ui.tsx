import { cn } from '@/lib/utils';

export function InternalBrandLogo({ compact = false }: { compact?: boolean }) {
    return (
        <span className="inline-flex items-center gap-2.5" translate="no">
            <svg
                width="34"
                height="30"
                viewBox="0 0 36 32"
                fill="none"
                aria-hidden="true"
                className="shrink-0"
            >
                <path d="M1 3Q11 2 17 9v21Q10 24 1 24Z" fill="#005B56" />
                <path d="M19 8Q25 2 35 3v21Q25 24 19 30Z" fill="#009C90" />
                <path d="M19 16Q25 10 35 11v13Q25 24 19 30Z" fill="#17BCAE" />
                <path d="M26 3l5-1v11.5l-2.5-2L26 13.5Z" fill="#FAC955" />
            </svg>
            {!compact && (
                <span className="text-[22px] leading-none font-bold tracking-[-0.04em] text-foreground">
                    SiMPus
                </span>
            )}
        </span>
    );
}

const AVATAR_TONES = [
    'bg-[#DBF4ED] text-[#00645A] dark:bg-[#14352E] dark:text-[#7CE8D5]',
    'bg-[#FFEDC3] text-[#815E1B] dark:bg-[#3B2E12] dark:text-[#FDE194]',
    'bg-[#E7E8FC] text-[#515E9A] dark:bg-[#232645] dark:text-[#BCC3F5]',
    'bg-[#FBE3DA] text-[#92452F] dark:bg-[#3E2118] dark:text-[#F7B7A6]',
    'bg-[#D9EBF5] text-[#2F5E77] dark:bg-[#172E3B] dark:text-[#A2D1EB]',
];

function computeInitials(name: string): string {
    const parts = name
        .trim()
        .split(/\s+/)
        .filter((part) => part.length > 0);
    if (parts.length === 0) {
        return '?';
    }
    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }
    return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
}

function hashSeed(seed: string | number): number {
    if (typeof seed === 'number') {
        return Math.abs(Math.floor(seed));
    }
    let acc = 0;
    for (let i = 0; i < seed.length; i += 1) {
        acc = (acc * 31 + seed.charCodeAt(i)) % 100000;
    }
    return Math.abs(acc);
}

export function PastelAvatar({
    name,
    seed,
    size = 'md',
    className,
}: {
    name: string;
    seed?: string | number;
    size?: 'sm' | 'md' | 'lg';
    className?: string;
}) {
    const toneClass =
        AVATAR_TONES[hashSeed(seed ?? name) % AVATAR_TONES.length];
    const sizeClass =
        size === 'sm'
            ? 'size-8 text-[11px]'
            : size === 'lg'
              ? 'size-10 text-[13px]'
              : 'size-[38px] text-[12px]';

    return (
        <span
            aria-hidden="true"
            className={cn(
                'inline-flex shrink-0 items-center justify-center rounded-full font-bold tracking-tight select-none',
                toneClass,
                sizeClass,
                className,
            )}
        >
            {computeInitials(name)}
        </span>
    );
}

export type InternalPillTone = 'mint' | 'yellow' | 'coral' | 'neutral';

const PILL_STYLES: Record<InternalPillTone, { wrap: string; dot: string }> = {
    mint: {
        wrap: 'bg-[#DEF6EE] text-[#065D4E] dark:bg-[#12332C] dark:text-[#7CE8D5]',
        dot: 'bg-[#065D4E] dark:bg-[#7CE8D5]',
    },
    yellow: {
        wrap: 'bg-[#FFF4D7] text-[#765207] dark:bg-[#3B2D12] dark:text-[#FDE194]',
        dot: 'bg-[#765207] dark:bg-[#FDE194]',
    },
    coral: {
        wrap: 'bg-[#FFF0EB] text-[#9C432D] dark:bg-[#3A1F19] dark:text-[#F8B3A1]',
        dot: 'bg-[#9C432D] dark:bg-[#F8B3A1]',
    },
    neutral: {
        wrap: 'bg-muted text-muted-foreground',
        dot: 'bg-muted-foreground',
    },
};

export function InternalStatusPill({
    tone,
    label,
    className,
}: {
    tone: InternalPillTone;
    label: string;
    className?: string;
}) {
    const styles = PILL_STYLES[tone];

    return (
        <span
            className={cn(
                'inline-flex h-[26px] items-center gap-1.5 rounded-full px-3 text-[12px] font-bold whitespace-nowrap',
                styles.wrap,
                className,
            )}
        >
            <span
                aria-hidden="true"
                className={cn('size-1.5 shrink-0 rounded-full', styles.dot)}
            />
            <span>{label}</span>
        </span>
    );
}
