import { Link, usePage } from '@inertiajs/react';
import { BookOpen, Home, UserRound } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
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
import { index as katalogIndex } from '@/routes/katalog';
import { edit as profileEdit } from '@/routes/profile';
import type { BreadcrumbItem, NavItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

const desktopNavItems: NavItem[] = [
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

const mobileNavItems: NavItem[] = [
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

export function AppHeader({ breadcrumbs = [] }: Props) {
    const { auth } = usePage().props;
    const getInitials = useInitials();
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <>
            <header className="sticky top-0 z-30 border-b border-border bg-card">
                <div className="mx-auto flex h-16 w-full max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
                    <div className="flex items-center gap-6">
                        <Link
                            href={dashboard()}
                            prefetch
                            className="flex shrink-0 items-center rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            <AppLogo />
                        </Link>

                        <nav
                            className="hidden items-center gap-1 lg:flex"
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
                                            'inline-flex h-9 items-center gap-2 rounded-md px-3 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                                            active
                                                ? 'bg-accent text-accent-foreground'
                                                : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                        )}
                                    >
                                        {item.icon && (
                                            <item.icon
                                                className="size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                        )}
                                        <span>{item.title}</span>
                                    </Link>
                                );
                            })}
                        </nav>
                    </div>

                    <div className="flex items-center gap-2">
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Menu akun"
                                    data-test="account-menu-trigger"
                                    className="size-9 rounded-full"
                                >
                                    <Avatar className="size-8 overflow-hidden rounded-full border border-border">
                                        <AvatarFallback className="bg-accent text-xs font-semibold text-accent-foreground">
                                            {getInitials(
                                                auth.user?.nama_lengkap ?? '',
                                            )}
                                        </AvatarFallback>
                                    </Avatar>
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent className="w-60" align="end">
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
                    <div className="mx-auto flex h-11 w-full max-w-7xl items-center px-4 text-muted-foreground sm:px-6">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                </div>
            )}

            <nav
                className="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-card lg:hidden"
                aria-label="Navigasi seluler"
            >
                <div className="mx-auto grid h-16 max-w-md grid-cols-3">
                    {mobileNavItems.map((item) => {
                        const active = isCurrentOrParentUrl(item.href);

                        return (
                            <Link
                                key={item.title}
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex flex-col items-center justify-center gap-1 text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring',
                                    active
                                        ? 'text-primary'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {item.icon && (
                                    <item.icon
                                        className="size-5 shrink-0"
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
