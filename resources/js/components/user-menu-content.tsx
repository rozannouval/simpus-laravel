import { Link, router } from '@inertiajs/react';
import {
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
import { logout } from '@/routes';
import { logout as internalLogout } from '@/routes/internal';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { InternalUser, User } from '@/types';

type Props = {
    user: User;
};

type InternalProps = {
    internal: InternalUser;
};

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

    const roleLabel = user.jenis_anggota === 'dosen' ? 'Dosen' : 'Mahasiswa';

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
                            {user.nim_nip} · {roleLabel}
                        </span>
                    </div>
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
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

export function InternalUserMenuContent({ internal }: InternalProps) {
    const cleanup = useMobileNavigation();
    const getInitials = useInitials();

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    const roleLabel =
        internal.role === 'pimpinan' ? 'Pimpinan' : 'Petugas Perpustakaan';

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2.5 px-2 py-2 text-left">
                    <Avatar className="size-9 overflow-hidden rounded-full border border-border">
                        <AvatarFallback className="bg-secondary text-xs font-medium text-foreground">
                            {getInitials(internal.nama_lengkap)}
                        </AvatarFallback>
                    </Avatar>
                    <div className="grid min-w-0 flex-1 leading-tight">
                        <span className="truncate text-sm font-medium text-foreground">
                            {internal.nama_lengkap}
                        </span>
                        <span className="truncate font-mono text-xs text-muted-foreground tabular-nums">
                            {internal.nip} · {roleLabel}
                        </span>
                    </div>
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <AppearanceSelector />
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="flex w-full cursor-pointer items-center text-destructive focus:text-destructive"
                    href={internalLogout()}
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
