import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BarChart3,
    BookOpen,
    ChevronDown,
    FileText,
    HelpCircle,
    LayoutGrid,
    Menu,
    Search,
    Upload,
    Users,
} from 'lucide-react';
import {
    type CSSProperties,
    type FormEvent,
    type ReactNode,
    useEffect,
    useRef,
    useState,
} from 'react';
import {
    InternalBrandLogo,
    PastelAvatar,
} from '@/components/simpus/internal-ui';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarInset,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarProvider,
    SidebarTrigger,
    useSidebar,
} from '@/components/ui/sidebar';
import { InternalUserMenuContent } from '@/components/user-menu-content';
import { useIsMobile } from '@/hooks/use-mobile';
import { cn } from '@/lib/utils';
import { dashboard as internalDashboard } from '@/routes/internal';
import { index as laporanIndex } from '@/routes/internal/laporan';
import { index as anggotaIndex } from '@/routes/petugas/anggota';
import { index as imporIndex } from '@/routes/petugas/impor-anggota';
import { index as koleksiIndex } from '@/routes/petugas/koleksi';
import { index as sirkulasiIndex } from '@/routes/petugas/sirkulasi';
import type { BreadcrumbItem } from '@/types';

type InternalNavItem = {
    title: string;
    href: string;
    matchPrefix?: string;
    matchHash?: string;
    icon: typeof LayoutGrid;
};

function getPathnameAndHash(url: string): { pathname: string; hash: string } {
    const [withoutHash, hash = ''] = url.split('#');
    const [pathname = '/'] = withoutHash.split('?');
    return {
        pathname: pathname.replace(/\/+$/, '') || '/',
        hash: hash ? `#${hash}` : '',
    };
}

function isNavItemActive(item: InternalNavItem, currentUrl: string): boolean {
    const current = getPathnameAndHash(currentUrl);
    const target = getPathnameAndHash(item.href);

    if (item.matchHash) {
        return (
            current.pathname === target.pathname &&
            current.hash === item.matchHash
        );
    }

    if (item.matchPrefix) {
        return (
            current.pathname === item.matchPrefix ||
            current.pathname.startsWith(`${item.matchPrefix}/`)
        );
    }

    return (
        current.pathname === target.pathname &&
        current.hash !== '#analitik-koleksi'
    );
}

function MobileDrawerButton() {
    const { toggleSidebar } = useSidebar();
    return (
        <button
            type="button"
            onClick={toggleSidebar}
            aria-label="Buka menu navigasi"
            className="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-foreground transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        >
            <Menu className="size-5" aria-hidden="true" />
        </button>
    );
}

function InternalSidebar({
    items,
    onOpenHelp,
}: {
    items: InternalNavItem[];
    onOpenHelp: () => void;
}) {
    const page = usePage();
    const { state, isMobile, openMobile, setOpenMobile } = useSidebar();
    const mobileHook = useIsMobile();
    const effectiveMobile = isMobile || mobileHook;
    const isCollapsed = state === 'collapsed' && !effectiveMobile;

    useEffect(() => {
        if (!openMobile) {
            return;
        }
        const handleEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpenMobile(false);
            }
        };
        window.addEventListener('keydown', handleEscape);
        return () => window.removeEventListener('keydown', handleEscape);
    }, [openMobile, setOpenMobile]);

    return (
        <Sidebar
            collapsible="icon"
            variant="sidebar"
            className="border-r-0! bg-sidebar"
        >
            <SidebarHeader className="px-5 pt-6 pb-5 group-data-[collapsible=icon]:px-2 group-data-[collapsible=icon]:pt-5">
                <Link
                    href={internalDashboard()}
                    onClick={() => setOpenMobile(false)}
                    className="inline-flex items-center rounded-lg group-data-[collapsible=icon]:justify-center focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    aria-label="SiMPus — Beranda internal"
                >
                    <InternalBrandLogo compact={isCollapsed} />
                </Link>
            </SidebarHeader>

            <SidebarContent className="px-3.5 group-data-[collapsible=icon]:px-2">
                <SidebarMenu className="gap-2">
                    {items.map((item) => {
                        const active = isNavItemActive(item, page.url);
                        const Icon = item.icon;

                        return (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={active}
                                    tooltip={{ children: item.title }}
                                    className={cn(
                                        'h-[43px] rounded-full px-3.5 text-[14px] transition-colors group-data-[collapsible=icon]:mx-auto group-data-[collapsible=icon]:size-10! group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0!',
                                        active
                                            ? 'bg-primary! font-bold! text-primary-foreground! hover:bg-primary! hover:text-primary-foreground!'
                                            : 'font-medium text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground',
                                    )}
                                >
                                    <Link
                                        href={item.href}
                                        onClick={() => setOpenMobile(false)}
                                    >
                                        <Icon
                                            className={cn(
                                                'size-[19px]! shrink-0',
                                                active
                                                    ? 'text-[#44D7C3]'
                                                    : 'text-muted-foreground',
                                            )}
                                            strokeWidth={1.85}
                                            aria-hidden="true"
                                        />
                                        <span className="group-data-[collapsible=icon]:hidden">
                                            {item.title}
                                        </span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        );
                    })}
                </SidebarMenu>
            </SidebarContent>

            <SidebarFooter className="px-3.5 pt-2 pb-6 group-data-[collapsible=icon]:px-2">
                <SidebarMenu className="gap-1">
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            type="button"
                            onClick={() => {
                                setOpenMobile(false);
                                onOpenHelp();
                            }}
                            tooltip={{ children: 'Bantuan' }}
                            className="h-[42px] rounded-full px-3.5 text-[14px] font-medium text-sidebar-foreground group-data-[collapsible=icon]:mx-auto group-data-[collapsible=icon]:size-10! group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0! hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
                        >
                            <HelpCircle
                                className="size-[19px]! shrink-0 text-muted-foreground"
                                strokeWidth={1.85}
                                aria-hidden="true"
                            />
                            <span className="group-data-[collapsible=icon]:hidden">
                                Bantuan
                            </span>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}

export default function InternalSidebarLayout({
    children,
}: {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}) {
    const { auth, sidebarOpen } = usePage().props;
    const isPetugas = Boolean(auth.user?.permissions.can_import_anggota);
    const currentUser = auth.user;

    const [helpOpen, setHelpOpen] = useState(false);
    const [quickSearch, setQuickSearch] = useState('');
    const quickInputRef = useRef<HTMLInputElement | null>(null);

    useEffect(() => {
        document.body.classList.add('internal-shell');
        return () => {
            document.body.classList.remove('internal-shell');
        };
    }, []);

    useEffect(() => {
        if (!isPetugas) {
            return;
        }
        const handleKeyDown = (event: KeyboardEvent) => {
            if (
                event.key !== '/' ||
                event.ctrlKey ||
                event.metaKey ||
                event.altKey
            ) {
                return;
            }
            const target = event.target as HTMLElement | null;
            const tag = target?.tagName.toLowerCase();
            if (
                tag === 'input' ||
                tag === 'textarea' ||
                tag === 'select' ||
                target?.isContentEditable
            ) {
                return;
            }
            event.preventDefault();
            quickInputRef.current?.focus();
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [isPetugas]);

    const handleQuickSearchSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const trimmed = quickSearch.trim();
        router.get(
            trimmed
                ? anggotaIndex.url({ query: { q: trimmed } })
                : anggotaIndex.url(),
        );
    };

    const navItems: InternalNavItem[] = isPetugas
        ? [
              {
                  title: 'Dashboard',
                  href: internalDashboard.url(),
                  icon: LayoutGrid,
              },
              {
                  title: 'Sirkulasi',
                  href: sirkulasiIndex.url(),
                  matchPrefix: '/petugas/sirkulasi',
                  icon: ArrowLeftRight,
              },
              {
                  title: 'Koleksi',
                  href: koleksiIndex.url(),
                  matchPrefix: '/petugas/koleksi',
                  icon: BookOpen,
              },
              {
                  title: 'Anggota',
                  href: anggotaIndex.url(),
                  matchPrefix: '/petugas/anggota',
                  icon: Users,
              },
              {
                  title: 'Impor BAAK',
                  href: imporIndex.url(),
                  matchPrefix: '/petugas/impor-anggota',
                  icon: Upload,
              },
              {
                  title: 'Laporan',
                  href: laporanIndex.url(),
                  matchPrefix: '/internal/laporan',
                  icon: FileText,
              },
          ]
        : [
              {
                  title: 'Ringkasan',
                  href: internalDashboard.url(),
                  icon: LayoutGrid,
              },
              {
                  title: 'Analitik Koleksi',
                  href: `${internalDashboard.url()}#analitik-koleksi`,
                  matchHash: '#analitik-koleksi',
                  icon: BarChart3,
              },
              {
                  title: 'Laporan & Ekspor',
                  href: laporanIndex.url(),
                  matchPrefix: '/internal/laporan',
                  icon: FileText,
              },
          ];

    return (
        <div className="internal-shell min-h-svh bg-background text-foreground">
            <SidebarProvider
                defaultOpen={sidebarOpen}
                style={{ '--sidebar-width': '220px' } as CSSProperties}
            >
                <InternalSidebar
                    items={navItems}
                    onOpenHelp={() => setHelpOpen(true)}
                />

                <SidebarInset className="min-w-0 bg-background">
                    <header className="sticky top-0 z-20 px-3 pt-3 sm:px-6 sm:pt-4">
                        <div className="flex h-[56px] items-center justify-between gap-3 rounded-[26px] bg-card px-2.5 shadow-[var(--internal-card-shadow)] sm:h-[62px] sm:rounded-[31px] sm:px-4">
                            {/* Mobile Header */}
                            <div className="flex min-w-0 items-center gap-1 md:hidden">
                                <MobileDrawerButton />
                                <span
                                    className="text-[20px] font-bold tracking-[-0.04em] text-foreground"
                                    translate="no"
                                >
                                    SiMPus
                                </span>
                            </div>

                            {currentUser && (
                                <div className="flex items-center md:hidden">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <button
                                                type="button"
                                                aria-label="Menu akun"
                                                data-test="internal-account-trigger-mobile"
                                                className="inline-flex size-11 items-center justify-center rounded-full transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                <PastelAvatar
                                                    name={
                                                        currentUser.nama_lengkap
                                                    }
                                                    seed={
                                                        currentUser.id_anggota
                                                    }
                                                    size="sm"
                                                />
                                            </button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            className="internal-shell w-64 rounded-[18px] border border-border p-1.5 shadow-lg"
                                            align="end"
                                            side="bottom"
                                            sideOffset={8}
                                        >
                                            <InternalUserMenuContent
                                                user={currentUser}
                                            />
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            )}

                            {/* Desktop Header */}
                            <div className="hidden min-w-0 flex-1 items-center gap-3 md:flex">
                                <SidebarTrigger
                                    aria-label="Lipat atau buka navigasi samping"
                                    className="size-9 shrink-0 rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                                />
                                {isPetugas && (
                                    <form
                                        onSubmit={handleQuickSearchSubmit}
                                        className="relative flex w-60 items-center lg:w-[280px]"
                                        role="search"
                                    >
                                        <Search
                                            className="pointer-events-none absolute left-3.5 size-4 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                        <input
                                            ref={quickInputRef}
                                            type="search"
                                            value={quickSearch}
                                            onChange={(e) =>
                                                setQuickSearch(e.target.value)
                                            }
                                            placeholder="Cari di SiMPus"
                                            aria-label="Cari anggota di SiMPus"
                                            autoComplete="off"
                                            className="h-[38px] w-full rounded-full bg-background pr-9 pl-10 text-[13px] text-foreground placeholder:text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-ring"
                                        />
                                        <kbd
                                            aria-hidden="true"
                                            className="pointer-events-none absolute right-3.5 text-[12px] font-medium text-muted-foreground"
                                        >
                                            /
                                        </kbd>
                                    </form>
                                )}
                            </div>

                            {currentUser && (
                                <div className="hidden shrink-0 items-center md:flex">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <button
                                                type="button"
                                                data-test="internal-account-trigger"
                                                className="inline-flex h-[44px] items-center gap-2.5 rounded-full py-1 pr-3 pl-1 transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                <PastelAvatar
                                                    name={
                                                        currentUser.nama_lengkap
                                                    }
                                                    seed={
                                                        currentUser.id_anggota
                                                    }
                                                    size="md"
                                                />
                                                <span className="max-w-[200px] truncate text-[15px] font-bold tracking-[-0.02em] text-foreground">
                                                    {currentUser.nama_lengkap}
                                                </span>
                                                <ChevronDown
                                                    className="size-4 shrink-0 text-muted-foreground"
                                                    aria-hidden="true"
                                                />
                                            </button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            className="internal-shell w-64 rounded-[18px] border border-border p-1.5 shadow-lg"
                                            align="end"
                                            side="bottom"
                                            sideOffset={8}
                                        >
                                            <InternalUserMenuContent
                                                user={currentUser}
                                            />
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            )}
                        </div>
                    </header>

                    <main className="mx-auto w-full max-w-[1440px] flex-1 px-3 pt-4 pb-6 sm:px-6 sm:pt-[18px] sm:pb-8">
                        {children}
                    </main>
                </SidebarInset>
            </SidebarProvider>

            <Dialog open={helpOpen} onOpenChange={setHelpOpen}>
                <DialogContent className="internal-shell rounded-[22px] border border-border sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="text-[20px] font-bold tracking-[-0.02em]">
                            Bantuan ruang kerja SiMPus
                        </DialogTitle>
                        <DialogDescription className="text-[14px] text-muted-foreground">
                            Panduan singkat navigasi dan pintasan keyboard untuk{' '}
                            {isPetugas ? 'petugas perpustakaan' : 'pimpinan'}.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-col gap-3 text-[14px]">
                        <div className="flex items-center justify-between border-t border-border pt-3">
                            <span className="text-muted-foreground">
                                Lipat / buka sidebar
                            </span>
                            <kbd className="rounded-md bg-muted px-2 py-0.5 text-[12px] font-medium text-foreground">
                                Ctrl + B
                            </kbd>
                        </div>
                        {isPetugas && (
                            <div className="flex items-center justify-between border-t border-border pt-3">
                                <span className="text-muted-foreground">
                                    Fokus pencarian cepat
                                </span>
                                <kbd className="rounded-md bg-muted px-2 py-0.5 text-[12px] font-medium text-foreground">
                                    /
                                </kbd>
                            </div>
                        )}
                        <div className="flex items-center justify-between border-t border-border pt-3">
                            <span className="text-muted-foreground">
                                Tutup menu / dialog
                            </span>
                            <kbd className="rounded-md bg-muted px-2 py-0.5 text-[12px] font-medium text-foreground">
                                Esc
                            </kbd>
                        </div>
                        <p className="border-t border-border pt-3 text-[13px] leading-relaxed text-muted-foreground">
                            {isPetugas
                                ? 'Gunakan menu Koleksi untuk mengelola judul, stok, sampul dan label QR, menu Anggota untuk mencari dan memperbarui kontak, atau Impor BAAK untuk sinkronisasi berkas XLSX/CSV.'
                                : 'Akses pimpinan bersifat baca saja untuk memantau metrik peminjaman, keterlambatan, dan ketersediaan koleksi.'}
                        </p>
                        <div className="flex justify-end pt-1">
                            <Button
                                type="button"
                                onClick={() => setHelpOpen(false)}
                                className="rounded-full px-5"
                            >
                                Mengerti
                            </Button>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
        </div>
    );
}
