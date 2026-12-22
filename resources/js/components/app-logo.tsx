export default function AppLogo({ compact = false }: { compact?: boolean }) {
    return (
        <span className="inline-flex items-center gap-2.5" translate="no">
            <svg
                width="26"
                height="26"
                viewBox="0 0 28 28"
                fill="none"
                aria-hidden="true"
                className="shrink-0"
            >
                <rect
                    x="3"
                    y="3"
                    width="22"
                    height="22"
                    rx="6"
                    className="fill-primary"
                />
                <path
                    d="M9 8.5h10a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1v-10a1 1 0 0 1 1-1Z"
                    className="stroke-primary-foreground"
                    strokeWidth="1.6"
                />
                <path
                    d="M14.5 7.5v7.5l2.25-1.5L19 15V7.5"
                    className="fill-brand-accent"
                />
            </svg>
            {!compact && (
                <span className="inline-flex flex-col leading-none">
                    <span className="font-display text-[19px] font-bold tracking-tight text-foreground">
                        SiMPus
                    </span>
                    <span className="mt-0.5 text-[11px] font-medium text-muted-foreground">
                        STMIK-MI
                    </span>
                </span>
            )}
        </span>
    );
}
