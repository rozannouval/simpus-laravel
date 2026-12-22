import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const SPINE_STRIP = [
    { color: '#125849', height: '78%', width: 'w-8' },
    { color: '#2b7a67', height: '64%', width: 'w-6' },
    { color: '#a44129', height: '86%', width: 'w-9' },
    { color: '#173b32', height: '72%', width: 'w-7' },
    { color: '#8a5f1d', height: '92%', width: 'w-8' },
    { color: '#3b4f4a', height: '68%', width: 'w-7' },
    { color: '#1d5e58', height: '82%', width: 'w-6' },
];

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="grid min-h-svh bg-background lg:grid-cols-12">
            <aside className="hidden flex-col justify-between border-r border-border bg-secondary/45 p-12 lg:col-span-5 lg:flex xl:col-span-6 xl:p-14">
                <Link
                    href={home()}
                    className="inline-flex w-fit items-center rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                >
                    <AppLogo />
                </Link>

                <div className="flex max-w-md flex-col gap-5">
                    <h2 className="font-display text-4xl leading-[1.1] font-bold tracking-tight text-foreground xl:text-[42px]">
                        Perpustakaan kampus dalam satu kartu
                    </h2>
                    <p className="text-base leading-relaxed text-muted-foreground">
                        Temukan buku, pantau masa pinjam, dan kelola layanan
                        perpustakaan STMIK-MI dengan cepat dari perangkat apa
                        pun.
                    </p>

                    <div
                        aria-hidden="true"
                        className="mt-5 flex h-28 items-end gap-2 border-b border-border pb-2"
                    >
                        {SPINE_STRIP.map((spine, index) => (
                            <span
                                key={index}
                                className={`${spine.width} relative overflow-hidden rounded-t-[3px]`}
                                style={{
                                    height: spine.height,
                                    backgroundColor: spine.color,
                                }}
                            >
                                {index === 2 && (
                                    <span className="absolute top-0 right-1.5 h-5 w-2 rounded-b-[2px] bg-brand-accent" />
                                )}
                            </span>
                        ))}
                    </div>
                </div>

                <p className="text-sm text-muted-foreground">
                    Perpustakaan STMIK-MI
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
                            <h1 className="font-display text-3xl leading-tight font-bold tracking-tight text-foreground">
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
