import { Link, router } from '@inertiajs/react';
import {
    BookOpen,
    LayoutDashboard,
    LogOut,
    Monitor,
    Moon,
    ShieldCheck,
    Sun,
    UserRound,
} from 'lucide-react';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { type Appearance, useAppearance } from '@/hooks/use-appearance';
import { useInitials } from '@/hooks/use-initials';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { cn } from '@/lib/utils';
import { dashboard, logout } from '@/routes';
import { dashboard as internalDashboard } from '@/routes/internal';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { JenisAnggota, User } from '@/types';

type Props = {
    user: User;
};

function labelJenisAnggota(jenis: JenisAnggota): string {
    if (jenis === 'dosen') {
        return 'Dosen';
    }
    if (jenis === 'pegawai') {
        return 'Pegawai';
    }
    return 'Mahasiswa';
}

const appearanceOptions: Array<{
    value: Appearance;
    label: string;
    icon: typeof Sun;
}> = [
    { value: 'light', label: 'Terang', icon: Sun },
    { value: 'dark', label: 'Gelap', icon: Moon },
    { value: 'system', label: 'Sistem', icon: Monitor },
];

function AppearanceSelector() {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <div className="flex flex-col gap-1.5 px-2 py-2">
            <span className="text-xs text-muted-foreground">
                Preferensi tampilan
            </span>
            <div
                className="grid grid-cols-3 gap-1 rounded-md bg-secondary p-1"
                role="group"
                aria-label="Pilih tema tampilan"
            >
                {appearanceOptions.map((option) => {
                    const active = appearance === option.value;
                    const Icon = option.icon;

                    return (
                        <button
                            key={option.value}
                            type="button"
                            aria-pressed={active}
                            onClick={() => updateAppearance(option.value)}
                            className={cn(
                                'inline-flex h-7 items-center justify-center gap-1 rounded-[4px] px-2 text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring',
                                active
                                    ? 'bg-card text-foreground shadow-[0_1px_2px_rgba(26,25,23,0.08)]'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Icon
                                className="size-3 shrink-0"
                                aria-hidden="true"
                            />
                            <span>{option.label}</span>
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

export function UserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();
    const getInitials = useInitials();

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    const jenisLabel = labelJenisAnggota(user.jenis_anggota);

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2.5 px-2 py-2 text-left">
                    <Avatar className="size-9 overflow-hidden rounded-full border border-border">
                        <AvatarFallback className="bg-secondary text-xs font-medium text-foreground">
                            {getInitials(user.nama_lengkap)}
                        </AvatarFallback>
                    </Avatar>
                    <div className="grid min-w-0 flex-1 leading-tight">
                        <span className="truncate text-sm font-medium text-foreground">
                            {user.nama_lengkap}
                        </span>
                        <span className="truncate font-mono text-xs text-muted-foreground tabular-nums">
                            {user.nim_nip} · {jenisLabel}
                        </span>
                    </div>
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                {user.permissions.is_internal && (
                    <DropdownMenuItem asChild>
                        <Link
                            className="flex w-full cursor-pointer items-center"
                            href={internalDashboard()}
                            prefetch
                            onClick={cleanup}
                            data-test="switch-to-internal"
                        >
                            <LayoutDashboard className="mr-2" />
                            Ruang pengelola
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                    <Link
                        className="flex w-full cursor-pointer items-center"
                        href={editProfile()}
                        prefetch
                        onClick={cleanup}
                    >
                        <UserRound className="mr-2" />
                        Profil saya
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link
                        className="flex w-full cursor-pointer items-center"
                        href={editSecurity()}
                        prefetch
                        onClick={cleanup}
                    >
                        <ShieldCheck className="mr-2" />
                        Keamanan akun
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <AppearanceSelector />
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="flex w-full cursor-pointer items-center text-destructive focus:text-destructive"
                    href={logout()}
                    method="post"
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut className="mr-2" />
                    Keluar
                </Link>
            </DropdownMenuItem>
        </>
    );
}

export function InternalUserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();
    const getInitials = useInitials();

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    const roleLabel =
        user.role === 'pimpinan' ? 'Pimpinan' : 'Petugas Perpustakaan';
    const jenisLabel = labelJenisAnggota(user.jenis_anggota);

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2.5 px-2 py-2 text-left">
                    <Avatar className="size-9 overflow-hidden rounded-full border border-border">
                        <AvatarFallback className="bg-secondary text-xs font-medium text-foreground">
                            {getInitials(user.nama_lengkap)}
                        </AvatarFallback>
                    </Avatar>
                    <div className="grid min-w-0 flex-1 leading-tight">
                        <span className="truncate text-sm font-medium text-foreground">
                            {user.nama_lengkap}
                        </span>
                        <span className="truncate text-xs text-muted-foreground tabular-nums">
                            {user.nim_nip} · {jenisLabel} ({roleLabel})
                        </span>
                    </div>
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                {user.permissions.can_borrow && (
                    <DropdownMenuItem asChild>
                        <Link
                            className="flex w-full cursor-pointer items-center"
                            href={dashboard()}
                            prefetch
                            onClick={cleanup}
                            data-test="switch-to-member"
                        >
                            <BookOpen className="mr-2" />
                            Ruang anggota
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                    <Link
                        className="flex w-full cursor-pointer items-center"
                        href={editProfile()}
                        prefetch
                        onClick={cleanup}
                    >
                        <UserRound className="mr-2" />
                        Profil akun
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link
                        className="flex w-full cursor-pointer items-center"
                        href={editSecurity()}
                        prefetch
                        onClick={cleanup}
                    >
                        <ShieldCheck className="mr-2" />
                        Keamanan akun
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <AppearanceSelector />
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="flex w-full cursor-pointer items-center text-destructive focus:text-destructive"
                    href={logout()}
                    method="post"
                    as="button"
                    onClick={handleLogout}
                    data-test="internal-logout-button"
                >
                    <LogOut className="mr-2" />
                    Keluar
                </Link>
            </DropdownMenuItem>
        </>
    );
}
