import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function EmptyState({
    icon,
    title,
    description,
    action,
    className,
}: {
    icon?: ReactNode;
    title: string;
    description: string;
    action?: ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center gap-3 rounded-lg border border-dashed border-border bg-card px-6 py-12 text-center',
                className,
            )}
        >
            {icon && (
                <div className="flex size-10 items-center justify-center rounded-md bg-muted text-muted-foreground">
                    {icon}
                </div>
            )}
            <div className="flex max-w-md flex-col gap-1">
                <h2 className="text-base font-semibold text-foreground">
                    {title}
                </h2>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            {action && <div className="pt-1">{action}</div>}
        </div>
    );
}
