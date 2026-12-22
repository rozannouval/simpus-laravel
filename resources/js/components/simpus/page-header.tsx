import type { ReactNode } from 'react';
import { Separator } from '@/components/ui/separator';

export function PageHeader({
    title,
    description,
    meta,
    actions,
    withSeparator = false,
}: {
    title: string;
    description?: string;
    meta?: ReactNode;
    actions?: ReactNode;
    withSeparator?: boolean;
}) {
    return (
        <div className="flex flex-col gap-4">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div className="flex flex-col gap-1.5">
                    {meta && (
                        <div className="text-xs text-muted-foreground">
                            {meta}
                        </div>
                    )}
                    <h1 className="font-editorial text-3xl leading-[1.15] font-medium tracking-tight text-foreground sm:text-[34px]">
                        {title}
                    </h1>
                    {description && (
                        <p className="max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {actions && (
                    <div className="flex flex-wrap items-center gap-2">
                        {actions}
                    </div>
                )}
            </div>
            {withSeparator && <Separator />}
        </div>
    );
}
