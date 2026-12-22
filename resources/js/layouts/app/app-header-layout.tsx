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
            <AppHeader breadcrumbs={breadcrumbs} />
            <AppContent
                variant="header"
                className="mx-auto w-full max-w-7xl px-4 py-6 pb-24 sm:px-6 lg:pb-8"
            >
                {children}
            </AppContent>
        </AppShell>
    );
}
