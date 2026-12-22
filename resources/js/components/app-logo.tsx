export default function AppLogo() {
    return (
        <span className="inline-flex items-center gap-2.5" translate="no">
            <svg
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                aria-hidden="true"
                className="shrink-0 text-primary"
            >
                <path
                    d="M4.5 4.75A1.75 1.75 0 0 1 6.25 3h11.5A1.75 1.75 0 0 1 19.5 4.75v14.5a1.75 1.75 0 0 1-1.75 1.75H6.25A1.75 1.75 0 0 1 4.5 19.25V4.75Z"
                    stroke="currentColor"
                    strokeWidth="1.75"
                />
                <path d="M8.5 3.5v17" stroke="currentColor" strokeWidth="1.5" />
                <path
                    d="M12 8.25h4.25M12 11.75h3"
                    stroke="currentColor"
                    strokeWidth="1.5"
                    strokeLinecap="round"
                />
            </svg>
            <span className="inline-flex items-baseline gap-2 leading-none">
                <span className="font-editorial text-[20px] font-medium tracking-tight text-foreground">
                    SiMPus
                </span>
                <span
                    className="hidden h-3.5 w-px self-center bg-border sm:inline-block"
                    aria-hidden="true"
                />
                <span className="hidden font-mono text-[11px] font-normal text-muted-foreground sm:inline">
                    STMIK-MI
                </span>
            </span>
        </span>
    );
}
