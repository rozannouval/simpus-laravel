import { BookOpen } from 'lucide-react';

export default function AppLogo() {
    return (
        <div className="flex items-center gap-2.5">
            <div className="flex size-8 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground">
                <BookOpen className="size-4" aria-hidden="true" />
            </div>
            <div className="grid text-left leading-tight">
                <span className="text-sm font-semibold tracking-tight text-foreground">
                    SiMPus
                </span>
                <span className="text-[11px] font-medium text-muted-foreground">
                    STMIK-MI
                </span>
            </div>
        </div>
    );
}
