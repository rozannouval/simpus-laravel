import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BookOpen,
    ClipboardList,
    FileText,
    Home,
    LayoutDashboard,
    QrCode,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { dashboard as internalDashboard } from '@/routes/internal';
import { index as laporanIndex } from '@/routes/internal/laporan';
import { index as katalogIndex } from '@/routes/katalog';
import { index as sirkulasiIndex } from '@/routes/petugas/sirkulasi';
import { index as pindaiIndex } from '@/routes/pindai';
import { index as pinjamanIndex } from '@/routes/pinjaman';
import type { BreadcrumbItem, NavItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

const TITLE_PREFIXES = new Set([
    'dr',
    'drs',
    'dra',
    'prof',
    'ir',
    'h',
    'hj',
    'kh',
]);

function getShortName(fullName: string): string {
    const cleaned = fullName.replace(/\([^)]*\)/gu, '').trim();
    const withoutSuffix = cleaned.split(',')[0]?.trim() ?? cleaned;
    const tokens = withoutSuffix
        .split(/\s+/u)
        .map((t) => t.replace(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/gu, ''))
        .filter(Boolean);

    if (tokens.length > 1) {
        const withoutPrefix = tokens.filter(
            (t) => !TITLE_PREFIXES.has(t.toLowerCase()),
        );
        if (withoutPrefix.length > 0) {
            return withoutPrefix[0];
        }
    }

    return tokens[0] ?? '';
}

export function AppHeader({ breadcrumbs = [] }: Props) {
    const { auth } = usePage().props;
    const getInitials = useInitials();
    const { isCurrentOrParentUrl } = useCurrentUrl();

    const activeName = auth.user?.nama_lengkap ?? '';
    const shortName = getShortName(activeName);

    const canBorrow = Boolean(auth.user?.permissions.can_borrow);
    const isInternal = Boolean(auth.user?.permissions.is_internal);
    const isPetugas = Boolean(auth.user?.permissions.is_petugas);
    const useInternalNav = !canBorrow && isInternal;
    const homeHref = useInternalNav ? internalDashboard() : dashboard();

    const navItems: NavItem[] = useInternalNav
        ? [
              {
                  title: 'Ruang pengelola',
                  href: internalDashboard(),
                  icon: LayoutDashboard,
              },
              {
                  title: 'Katalog',
                  href: katalogIndex(),
                  icon: BookOpen,
              },
              ...(isPetugas
                  ? [
                        {
                            title: 'Sirkulasi',
                            href: sirkulasiIndex(),
                            icon: ArrowLeftRight,
                        },
                    ]
                  : []),
              {
                  title: 'Laporan',
                  href: laporanIndex(),
                  icon: FileText,
              },
          ]
        : [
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
                  title: 'Pindai',
                  href: pindaiIndex(),
                  icon: QrCode,
              },
              {
                  title: 'Pinjaman',
                  href: pinjamanIndex(),
                  icon: ClipboardList,
              },
          ];

    return (
        <>
            <header className="sticky top-0 z-30 border-b border-border bg-background/95 backdrop-blur-sm">
                <div className="mx-auto flex h-16 w-full max-w-[1180px] items-center justify-between gap-4 px-4 sm:px-6">
                    <div className="flex min-w-0 items-center gap-8">
                        <Link
                            href={homeHref}
                            prefetch
                            className="flex shrink-0 items-center rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                        >
                            <AppLogo />
                        </Link>

                        <nav
                            className="hidden items-center gap-1 lg:flex"
                            aria-label="Navigasi utama"
                        >
                            {navItems.map((item) => {
                                const active = isCurrentOrParentUrl(item.href);

                                return (
                                    <Link
                                        key={item.title}
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'inline-flex h-9 items-center rounded-md px-3.5 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                                            active
                                                ? 'bg-secondary text-secondary-foreground'
                                                : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                                        )}
                                    >
                                        <span>{item.title}</span>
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
                                    className="inline-flex items-center gap-2.5 rounded-full py-1 pr-1 pl-1 transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:pr-2.5"
                                >
                                    <Avatar className="size-8 overflow-hidden rounded-full border border-border">
                                        <AvatarFallback className="bg-secondary text-xs font-semibold text-secondary-foreground">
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
                                {auth.user && (
                                    <UserMenuContent user={auth.user} />
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
            </header>

            {breadcrumbs.length > 1 && (
                <div className="border-b border-border bg-card/60">
                    <div className="mx-auto flex h-10 w-full max-w-[1180px] items-center px-4 text-muted-foreground sm:px-6">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                </div>
            )}

            <nav
                className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-card/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-sm lg:hidden"
                aria-label="Navigasi seluler"
            >
                <div
                    className={cn(
                        'mx-auto grid h-16 max-w-md',
                        navItems.length === 3 ? 'grid-cols-3' : 'grid-cols-4',
                    )}
                >
                    {navItems.map((item) => {
                        const active = isCurrentOrParentUrl(item.href);

                        return (
                            <Link
                                key={item.title}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'relative flex min-h-14 flex-col items-center justify-center gap-1 px-1 text-center text-[11px] leading-tight font-medium transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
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
                                <span className="max-w-full truncate">
                                    {item.title}
                                </span>
                            </Link>
                        );
                    })}
                </div>
            </nav>
        </>
    );
}
