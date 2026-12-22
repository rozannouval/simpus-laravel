import { Link, usePage } from '@inertiajs/react';
import { BookOpen, FileSpreadsheet, Home, UserRound } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    InternalUserMenuContent,
    UserMenuContent,
} from '@/components/user-menu-content';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { dashboard as internalDashboard } from '@/routes/internal';
import { index as katalogIndex } from '@/routes/katalog';
import { index as imporIndex } from '@/routes/petugas/impor-anggota';
import { edit as profileEdit } from '@/routes/profile';
import type { BreadcrumbItem, NavItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

const memberDesktopNavItems: NavItem[] = [
    {
        title: 'Beranda',
        href: dashboard(),
        icon: Home,
    },
    {
        title: 'Katalog',
        href: katalogIndex(),
        icon: BookOpen,
    },
];

const memberMobileNavItems: NavItem[] = [
    {
        title: 'Beranda',
        href: dashboard(),
        icon: Home,
    },
    {
        title: 'Katalog',
        href: katalogIndex(),
        icon: BookOpen,
    },
    {
        title: 'Akun',
        href: profileEdit(),
        icon: UserRound,
    },
];

function getShortName(fullName: string): string {
    const cleaned = fullName.replace(/\([^)]*\)/gu, '').trim();
    return cleaned.split(/\s+/u)[0] ?? '';
}

export function AppHeader({ breadcrumbs = [] }: Props) {
    const { auth } = usePage().props;
    const getInitials = useInitials();
    const { isCurrentOrParentUrl } = useCurrentUrl();

    const isInternal = Boolean(auth.internal && !auth.user);
    const homeHref = isInternal ? internalDashboard() : dashboard();
    const activeName =
        auth.user?.nama_lengkap ?? auth.internal?.nama_lengkap ?? '';
    const shortName = getShortName(activeName);

    const desktopNavItems: NavItem[] = isInternal
        ? [
              {
                  title: 'Beranda',
                  href: internalDashboard(),
                  icon: Home,
              },
              ...(auth.internal?.permissions.can_import_anggota
                  ? [
                        {
                            title: 'Impor BAAK',
                            href: imporIndex(),
                            icon: FileSpreadsheet,
                        },
                    ]
                  : []),
          ]
        : memberDesktopNavItems;

    const mobileNavItems: NavItem[] = isInternal
        ? desktopNavItems
        : memberMobileNavItems;

    const mobileGridCols =
        mobileNavItems.length === 1
            ? 'grid-cols-1'
            : mobileNavItems.length === 2
              ? 'grid-cols-2'
              : 'grid-cols-3';

    return (
        <>
            <header className="sticky top-0 z-30 border-b border-border bg-background/90 backdrop-blur-sm">
                <div className="mx-auto flex h-16 w-full max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                    <div className="flex min-w-0 items-center gap-8">
                        <Link
                            href={homeHref}
                            prefetch
                            className="flex shrink-0 items-center rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                        >
                            <AppLogo />
                        </Link>

                        <nav
                            className="hidden h-16 items-center gap-1 lg:flex"
                            aria-label="Navigasi utama"
                        >
                            {desktopNavItems.map((item) => {
                                const active = isCurrentOrParentUrl(item.href);

                                return (
                                    <Link
                                        key={item.title}
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'relative inline-flex h-16 items-center px-3.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
                                            active
                                                ? 'text-foreground'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        <span>{item.title}</span>
                                        {active && (
                                            <span
                                                aria-hidden="true"
                                                className="absolute inset-x-3 bottom-0 h-[2px] rounded-t-full bg-primary"
                                            />
                                        )}
                                    </Link>
                                );
                            })}
                        </nav>
                    </div>

                    <div className="flex shrink-0 items-center">
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button
                                    type="button"
                                    aria-label="Menu akun"
                                    data-test="account-menu-trigger"
                                    className="inline-flex items-center gap-2.5 rounded-full py-1 pr-1 pl-1 transition-colors hover:bg-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:pr-2.5"
                                >
                                    <Avatar className="size-8 overflow-hidden rounded-full border border-border">
                                        <AvatarFallback className="bg-secondary text-xs font-medium text-foreground">
                                            {getInitials(activeName)}
                                        </AvatarFallback>
                                    </Avatar>
                                    {shortName && (
                                        <span className="hidden max-w-28 truncate text-sm font-medium text-foreground sm:inline">
                                            {shortName}
                                        </span>
                                    )}
                                </button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent className="w-64" align="end">
                                {auth.user ? (
                                    <UserMenuContent user={auth.user} />
                                ) : auth.internal ? (
                                    <InternalUserMenuContent
                                        internal={auth.internal}
                                    />
                                ) : null}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
            </header>

            {breadcrumbs.length > 1 && (
                <div className="border-b border-border bg-card/60">
                    <div className="mx-auto flex h-10 w-full max-w-7xl items-center px-4 text-muted-foreground sm:px-6 lg:px-8">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                </div>
            )}

            <nav
                className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-card/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-sm lg:hidden"
                aria-label="Navigasi seluler"
            >
                <div
                    className={cn('mx-auto grid h-16 max-w-md', mobileGridCols)}
                >
                    {mobileNavItems.map((item) => {
                        const active = isCurrentOrParentUrl(item.href);

                        return (
                            <Link
                                key={item.title}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'relative flex min-h-14 flex-col items-center justify-center gap-1 text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
                                    active
                                        ? 'text-primary'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {active && (
                                    <span
                                        aria-hidden="true"
                                        className="absolute inset-x-6 top-0 h-[2px] rounded-b-full bg-primary"
                                    />
                                )}
                                {item.icon && (
                                    <item.icon
                                        className="size-4 shrink-0"
                                        strokeWidth={1.75}
                                        aria-hidden="true"
                                    />
                                )}
                                <span>{item.title}</span>
                            </Link>
                        );
                    })}
                </div>
            </nav>
        </>
    );
}
