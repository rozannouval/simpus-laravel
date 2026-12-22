import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const SPINE_STRIP = [
    { color: '#1E3A5F', height: '72%', width: 'w-7' },
    { color: '#6B2D32', height: '86%', width: 'w-9' },
    { color: '#1F4238', height: '64%', width: 'w-6' },
    { color: '#6A4B22', height: '92%', width: 'w-8' },
    { color: '#2A3038', height: '78%', width: 'w-10' },
    { color: '#1D4952', height: '68%', width: 'w-7' },
    { color: '#1E3A5F', height: '82%', width: 'w-6' },
];

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="grid min-h-svh bg-background lg:grid-cols-12">
            <aside className="hidden flex-col justify-between border-r border-border bg-secondary/70 p-10 lg:col-span-5 lg:flex xl:col-span-6 xl:p-14">
                <Link
                    href={home()}
                    className="inline-flex w-fit items-center rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                >
                    <AppLogo />
                </Link>

                <div className="flex max-w-md flex-col gap-6">
                    <h2 className="font-editorial text-4xl leading-[1.12] font-medium tracking-tight text-foreground xl:text-[44px]">
                        Ruang baca digital kampus STMIK-MI
                    </h2>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        Telusuri katalog koleksi fisik maupun digital, pantau
                        masa pinjam, dan kelola layanan sirkulasi perpustakaan
                        dari satu tempat.
                    </p>

                    <div
                        aria-hidden="true"
                        className="mt-4 flex h-28 items-end gap-2 border-b border-border/80 pb-2"
                    >
                        {SPINE_STRIP.map((spine, index) => (
                            <span
                                key={index}
                                className={`${spine.width} rounded-t-[3px]`}
                                style={{
                                    height: spine.height,
                                    backgroundColor: spine.color,
                                }}
                            />
                        ))}
                    </div>
                </div>

                <p className="font-mono text-xs text-muted-foreground">
                    Perpustakaan STMIK-MI · Layanan Akademik
                </p>
            </aside>

            <main className="flex flex-col items-center justify-center p-6 sm:p-10 lg:col-span-7 xl:col-span-6">
                <div className="flex w-full max-w-sm flex-col gap-7">
                    <div className="flex flex-col items-center gap-5 lg:items-start">
                        <Link
                            href={home()}
                            className="inline-flex items-center rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring lg:hidden"
                        >
                            <AppLogo />
                        </Link>

                        <div className="flex flex-col gap-1.5 text-center lg:text-left">
                            <h1 className="font-editorial text-3xl leading-tight font-medium tracking-tight text-foreground">
                                {title}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>

                    {children}
                </div>
            </main>
        </div>
    );
}
