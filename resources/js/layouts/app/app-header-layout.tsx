import { AppContent } from '@/components/app-content';
import { AppHeader } from '@/components/app-header';
import { AppShell } from '@/components/app-shell';
import type { AppLayoutProps } from '@/types';

export default function AppHeaderLayout({
    children,
    breadcrumbs,
}: AppLayoutProps) {
    return (
        <AppShell variant="header">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground"
            >
                Lewati ke konten utama
            </a>
            <AppHeader breadcrumbs={breadcrumbs} />
            <AppContent
                id="main-content"
                variant="header"
                className="mx-auto w-full max-w-[1180px] px-4 py-6 pb-24 sm:px-6 lg:py-7 lg:pb-12"
            >
                {children}
            </AppContent>
        </AppShell>
    );
}
