import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { PageHeader } from '@/components/simpus/page-header';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profil saya',
        href: editProfile(),
        icon: null,
    },
    {
        title: 'Keamanan akun',
        href: editSecurity(),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div className="flex flex-col gap-8">
            <PageHeader
                title="Akun"
                description="Informasi keanggotaan kampus dan pengaturan kata sandi akun SiMPus Anda."
                withSeparator
            />

            <div className="flex flex-col gap-8 lg:flex-row lg:gap-12">
                <aside className="w-full lg:w-52">
                    <nav
                        className="flex flex-row gap-2 lg:flex-col lg:gap-1"
                        aria-label="Navigasi Akun"
                    >
                        {sidebarNavItems.map((item, index) => {
                            const active = isCurrentOrParentUrl(item.href);

                            return (
                                <Button
                                    key={`${toUrl(item.href)}-${index}`}
                                    size="sm"
                                    variant="ghost"
                                    asChild
                                    className={cn(
                                        'justify-start lg:w-full',
                                        active
                                            ? 'bg-secondary font-medium text-foreground'
                                            : 'text-muted-foreground',
                                    )}
                                >
                                    <Link href={item.href}>{item.title}</Link>
                                </Button>
                            );
                        })}
                    </nav>
                </aside>

                <Separator className="lg:hidden" />

                <div className="min-w-0 flex-1">
                    <section className="max-w-xl">{children}</section>
                </div>
            </div>
        </div>
    );
}
