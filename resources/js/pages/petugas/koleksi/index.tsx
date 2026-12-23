import { Head, Link, router } from '@inertiajs/react';
import {
    BookOpen,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Plus,
    QrCode,
    RotateCcw,
    Search,
    SlidersHorizontal,
    X,
} from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { BookCover } from '@/components/simpus/book-cover';
import {
    type InternalPillTone,
    InternalStatusPill,
} from '@/components/simpus/internal-ui';
import { getJenisKoleksiLabel } from '@/components/simpus/status-badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { cn } from '@/lib/utils';
import {
    create as koleksiCreate,
    index as koleksiIndex,
    labelQr as koleksiLabelQr,
    show as koleksiShow,
} from '@/routes/petugas/koleksi';
import type { JenisOption } from '@/types/katalog';
import type {
    KoleksiAdminFilters,
    KoleksiAdminListItem,
    KoleksiAdminPagination,
    KoleksiAdminRingkasan,
} from '@/types/koleksi';

type Props = {
    koleksi: KoleksiAdminListItem[];
    pagination: KoleksiAdminPagination;
    ringkasan: KoleksiAdminRingkasan;
    filters: KoleksiAdminFilters;
    jenisOptions: JenisOption[];
};

const numberFmt = new Intl.NumberFormat('id-ID');

const KETERSEDIAAN_LABELS: Record<string, string> = {
    tersedia: 'Siap dipinjam',
    habis: 'Stok habis',
    baca_di_tempat: 'Baca di tempat',
    digital: 'Digital',
};

function buildQueryParams(
    filters: KoleksiAdminFilters,
    page?: number,
): Record<string, string | number> {
    const query: Record<string, string | number> = {};
    if (filters.q.trim() !== '') {
        query.q = filters.q.trim();
    }
    if (filters.jenis !== '') {
        query.jenis = filters.jenis;
    }
    if (filters.ketersediaan !== '') {
        query.ketersediaan = filters.ketersediaan;
    }
    if (page && page > 1) {
        query.page = page;
    }
    return query;
}

function getStatusPillMeta(item: KoleksiAdminListItem): {
    label: string;
    tone: InternalPillTone;
} {
    if (item.jenis_koleksi === 'buku_digital') {
        return { label: 'Digital', tone: 'neutral' };
    }
    if (
        item.jenis_koleksi === 'referensi' ||
        item.jenis_koleksi === 'jurnal' ||
        item.jenis_koleksi === 'majalah'
    ) {
        return { label: 'Baca di tempat', tone: 'neutral' };
    }
    if (item.tersedia <= 0) {
        return { label: 'Habis', tone: 'coral' };
    }
    if (item.tersedia === 1) {
        return { label: 'Tersisa 1', tone: 'yellow' };
    }
    return { label: 'Tersedia', tone: 'mint' };
}

export default function PetugasKoleksiIndex({
    koleksi,
    pagination,
    ringkasan,
    filters,
    jenisOptions,
}: Props) {
    const [searchText, setSearchText] = useState(filters.q);
    const [filterOpen, setFilterOpen] = useState(false);
    const [draftJenis, setDraftJenis] = useState(filters.jenis);
    const [draftKetersediaan, setDraftKetersediaan] = useState(
        filters.ketersediaan,
    );
    const debounceRef = useRef<number | null>(null);

    useEffect(() => {
        setSearchText(filters.q);
    }, [filters.q]);

    useEffect(() => {
        if (filterOpen) {
            setDraftJenis(filters.jenis);
            setDraftKetersediaan(filters.ketersediaan);
        }
    }, [filterOpen, filters.jenis, filters.ketersediaan]);

    useEffect(() => {
        return () => {
            if (debounceRef.current !== null) {
                window.clearTimeout(debounceRef.current);
            }
        };
    }, []);

    const activeFilterCount =
        (filters.jenis !== '' ? 1 : 0) + (filters.ketersediaan !== '' ? 1 : 0);
    const hasAnyFilter = activeFilterCount > 0 || filters.q !== '';

    const visitWithFilters = (next: Partial<KoleksiAdminFilters>) => {
        const merged: KoleksiAdminFilters = {
            q: next.q ?? filters.q,
            jenis: next.jenis ?? filters.jenis,
            ketersediaan: next.ketersediaan ?? filters.ketersediaan,
        };

        router.get(
            koleksiIndex.url({ query: buildQueryParams(merged) }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const handleSearchChange = (value: string) => {
        setSearchText(value);
        if (debounceRef.current !== null) {
            window.clearTimeout(debounceRef.current);
        }
        debounceRef.current = window.setTimeout(() => {
            visitWithFilters({ q: value });
        }, 250);
    };

    const handleSearchSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (debounceRef.current !== null) {
            window.clearTimeout(debounceRef.current);
        }
        visitWithFilters({ q: searchText });
    };

    const handleApplySheetFilters = () => {
        setFilterOpen(false);
        visitWithFilters({
            jenis: draftJenis,
            ketersediaan: draftKetersediaan,
        });
    };

    const handleReset = () => {
        if (debounceRef.current !== null) {
            window.clearTimeout(debounceRef.current);
        }
        setSearchText('');
        setDraftJenis('');
        setDraftKetersediaan('');
        setFilterOpen(false);
        router.get(
            koleksiIndex.url(),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const detailQuery = useMemo(
        () => buildQueryParams(filters, pagination.current_page),
        [filters, pagination.current_page],
    );

    const startRow =
        pagination.total === 0
            ? 0
            : (pagination.current_page - 1) * pagination.per_page + 1;
    const endRow =
        pagination.total === 0
            ? 0
            : Math.min(pagination.total, startRow + koleksi.length - 1);

    const kpiCards = [
        {
            key: '',
            label: 'Total judul',
            shortLabel: 'Judul',
            value: ringkasan.total,
            icon: BookOpen,
            iconWrap:
                'bg-[#EAF1F1] text-[#005B56] dark:bg-[#16302E] dark:text-[#7CE8D5]',
        },
        {
            key: 'tersedia',
            label: 'Siap dipinjam',
            shortLabel: 'Tersedia',
            value: ringkasan.siap_pinjam,
            icon: CheckCircle2,
            iconWrap:
                'bg-[#DBF6F0] text-[#009C90] dark:bg-[#12332C] dark:text-[#44D7C3]',
        },
        {
            key: 'habis',
            label: 'Stok habis',
            shortLabel: 'Habis',
            value: ringkasan.stok_habis,
            icon: Clock,
            iconWrap:
                'bg-[#FFF0EB] text-[#9C432D] dark:bg-[#3A1F19] dark:text-[#F8B3A1]',
        },
    ];

    return (
        <>
            <Head title="Daftar Koleksi" />

            <div className="flex flex-col gap-[18px]">
                <div className="flex items-center justify-between gap-3">
                    <h1 className="text-[22px] leading-tight font-bold tracking-[-0.025em] text-foreground sm:text-[26px]">
                        Daftar koleksi
                    </h1>

                    <Button
                        asChild
                        className="h-[42px] shrink-0 rounded-full bg-primary px-4 text-[13px] font-bold text-primary-foreground hover:bg-primary/90 sm:px-5 sm:text-[14px]"
                    >
                        <Link href={koleksiCreate()}>
                            <Plus className="size-4" aria-hidden="true" />
                            <span className="sm:hidden">Tambah</span>
                            <span className="hidden sm:inline">
                                Tambah koleksi
                            </span>
                        </Link>
                    </Button>
                </div>

                <section
                    aria-label="Filter cepat ketersediaan koleksi"
                    className="grid grid-cols-3 gap-2.5 sm:gap-[18px]"
                >
                    {kpiCards.map((card) => {
                        const isActive = filters.ketersediaan === card.key;
                        const Icon = card.icon;

                        return (
                            <button
                                key={card.label}
                                type="button"
                                aria-pressed={isActive}
                                onClick={() =>
                                    visitWithFilters({ ketersediaan: card.key })
                                }
                                className="internal-card relative flex min-h-[92px] flex-col items-start justify-center overflow-hidden px-3.5 py-3.5 text-left transition-transform hover:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:min-h-[113px] sm:flex-row sm:items-center sm:justify-start sm:gap-4 sm:px-5 sm:py-5"
                            >
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'hidden size-10 shrink-0 items-center justify-center rounded-full sm:flex',
                                        card.iconWrap,
                                    )}
                                >
                                    <Icon
                                        className="size-[19px]"
                                        strokeWidth={1.85}
                                    />
                                </span>
                                <div className="flex min-w-0 flex-col gap-0.5">
                                    <span className="truncate text-[12px] text-muted-foreground sm:hidden">
                                        {card.shortLabel}
                                    </span>
                                    <span className="hidden truncate text-[14px] text-muted-foreground sm:block">
                                        {card.label}
                                    </span>
                                    <span className="text-[24px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[32px]">
                                        {numberFmt.format(card.value)}
                                    </span>
                                </div>

                                {isActive && (
                                    <span
                                        aria-hidden="true"
                                        className="absolute inset-x-4 bottom-0 h-[3px] rounded-full bg-[#005B56] sm:inset-x-5 dark:bg-[#44D7C3]"
                                    />
                                )}
                            </button>
                        );
                    })}
                </section>

                <section
                    aria-label="Tabel daftar koleksi"
                    className="internal-card flex flex-col gap-4 p-4 sm:p-5"
                >
                    <div className="flex flex-col gap-3">
                        <div className="flex items-center justify-between gap-2.5">
                            <form
                                onSubmit={handleSearchSubmit}
                                className="relative min-w-0 flex-1 sm:max-w-[420px]"
                                role="search"
                            >
                                <Label
                                    htmlFor="koleksi-search"
                                    className="sr-only"
                                >
                                    Cari judul, pengarang, ISBN, atau rak
                                </Label>
                                <Search
                                    className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <input
                                    id="koleksi-search"
                                    type="search"
                                    value={searchText}
                                    onChange={(e) =>
                                        handleSearchChange(e.target.value)
                                    }
                                    placeholder="Cari judul, pengarang, ISBN atau rak"
                                    autoComplete="off"
                                    className="h-[42px] w-full rounded-full bg-background pr-4 pl-10 text-[13px] text-foreground placeholder:text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-ring sm:text-[14px]"
                                />
                            </form>

                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setFilterOpen(true)}
                                className="h-[42px] shrink-0 rounded-full bg-background px-4 text-[13px] font-bold text-foreground hover:bg-muted sm:px-5"
                            >
                                <SlidersHorizontal
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                <span>Filter</span>
                                {activeFilterCount > 0 && (
                                    <span className="inline-flex size-5 items-center justify-center rounded-full bg-primary text-[11px] font-bold text-primary-foreground tabular-nums">
                                        {activeFilterCount}
                                    </span>
                                )}
                            </Button>
                        </div>

                        {hasAnyFilter && (
                            <div className="flex flex-wrap items-center gap-2 text-[12px]">
                                {filters.q !== '' && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSearchText('');
                                            visitWithFilters({ q: '' });
                                        }}
                                        className="inline-flex h-7 items-center gap-1 rounded-full bg-secondary px-3 font-medium text-secondary-foreground hover:bg-accent"
                                    >
                                        <span>Kata kunci: {filters.q}</span>
                                        <X
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                    </button>
                                )}
                                {filters.jenis !== '' && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            visitWithFilters({ jenis: '' })
                                        }
                                        className="inline-flex h-7 items-center gap-1 rounded-full bg-secondary px-3 font-medium text-secondary-foreground hover:bg-accent"
                                    >
                                        <span>
                                            Jenis:{' '}
                                            {jenisOptions.find(
                                                (o) =>
                                                    o.value === filters.jenis,
                                            )?.label ?? filters.jenis}
                                        </span>
                                        <X
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                    </button>
                                )}
                                {filters.ketersediaan !== '' && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            visitWithFilters({
                                                ketersediaan: '',
                                            })
                                        }
                                        className="inline-flex h-7 items-center gap-1 rounded-full bg-secondary px-3 font-medium text-secondary-foreground hover:bg-accent"
                                    >
                                        <span>
                                            Status:{' '}
                                            {KETERSEDIAAN_LABELS[
                                                filters.ketersediaan
                                            ] ?? filters.ketersediaan}
                                        </span>
                                        <X
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                    </button>
                                )}
                                <button
                                    type="button"
                                    onClick={handleReset}
                                    className="inline-flex h-7 items-center gap-1 rounded-full px-2.5 font-bold text-muted-foreground hover:bg-muted hover:text-foreground"
                                >
                                    <RotateCcw
                                        className="size-3"
                                        aria-hidden="true"
                                    />
                                    Reset
                                </button>
                            </div>
                        )}
                    </div>

                    {koleksi.length === 0 ? (
                        <div className="flex flex-col items-center gap-3 rounded-[18px] bg-background px-6 py-12 text-center">
                            <BookOpen
                                className="size-8 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <div className="flex flex-col gap-1">
                                <p className="text-[15px] font-bold text-foreground">
                                    Belum ada koleksi yang cocok
                                </p>
                                <p className="text-[13px] text-muted-foreground">
                                    Ubah kata kunci pencarian, atur ulang
                                    filter, atau tambahkan koleksi baru.
                                </p>
                            </div>
                            {hasAnyFilter ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={handleReset}
                                    className="rounded-full"
                                >
                                    Atur ulang filter
                                </Button>
                            ) : (
                                <Button asChild className="rounded-full">
                                    <Link href={koleksiCreate()}>
                                        Tambah koleksi pertama
                                    </Link>
                                </Button>
                            )}
                        </div>
                    ) : (
                        <>
                            {/* Desktop Table */}
                            <div className="hidden overflow-x-auto md:block">
                                <table className="w-full border-collapse text-left text-[14px]">
                                    <thead>
                                        <tr className="border-b border-border text-[12px] font-bold text-muted-foreground">
                                            <th className="py-3 pr-4">Judul</th>
                                            <th className="px-3 py-3 whitespace-nowrap">
                                                Jenis
                                            </th>
                                            <th className="px-3 py-3 whitespace-nowrap">
                                                Rak
                                            </th>
                                            <th className="px-3 py-3 whitespace-nowrap">
                                                Stok
                                            </th>
                                            <th className="px-3 py-3 whitespace-nowrap">
                                                Status
                                            </th>
                                            <th className="py-3 pl-3 text-right whitespace-nowrap">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {koleksi.map((item) => {
                                            const pill =
                                                getStatusPillMeta(item);
                                            const isDigital =
                                                item.jenis_koleksi ===
                                                'buku_digital';

                                            return (
                                                <tr
                                                    key={item.id_buku}
                                                    className="transition-colors hover:bg-background/60"
                                                >
                                                    <td className="py-3 pr-4">
                                                        <div className="flex min-w-[240px] items-center gap-3">
                                                            <BookCover
                                                                judul={
                                                                    item.judul
                                                                }
                                                                pengarang={
                                                                    item.pengarang
                                                                }
                                                                jenis={
                                                                    item.jenis_koleksi
                                                                }
                                                                lokasiRak={
                                                                    item.lokasi_rak
                                                                }
                                                                coverImage={
                                                                    item.cover_image
                                                                }
                                                                size="xs"
                                                            />
                                                            <div className="flex min-w-0 flex-col gap-0.5">
                                                                <Link
                                                                    href={koleksiShow.url(
                                                                        item.id_buku,
                                                                        {
                                                                            query: detailQuery,
                                                                        },
                                                                    )}
                                                                    className="line-clamp-1 font-bold text-foreground hover:text-primary hover:underline"
                                                                >
                                                                    {item.judul}
                                                                </Link>
                                                                <span className="line-clamp-1 text-[12px] text-muted-foreground tabular-nums">
                                                                    {
                                                                        item.pengarang
                                                                    }
                                                                    {item.isbn
                                                                        ? ` · ${item.isbn}`
                                                                        : ''}
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="px-3 py-3 text-[13px] whitespace-nowrap text-muted-foreground">
                                                        {getJenisKoleksiLabel(
                                                            item.jenis_koleksi,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3 text-[13px] font-medium whitespace-nowrap text-foreground tabular-nums">
                                                        {item.lokasi_rak ??
                                                            'Digital'}
                                                    </td>
                                                    <td className="px-3 py-3 text-[13px] whitespace-nowrap tabular-nums">
                                                        {isDigital ? (
                                                            <span className="text-muted-foreground">
                                                                Non-fisik
                                                            </span>
                                                        ) : (
                                                            <div className="flex flex-col">
                                                                <span className="font-bold text-foreground">
                                                                    {
                                                                        item.tersedia
                                                                    }
                                                                    /
                                                                    {
                                                                        item.jumlah_eksemplar
                                                                    }
                                                                </span>
                                                                {item.dipinjam_count >
                                                                    0 && (
                                                                    <span className="text-[11px] text-muted-foreground">
                                                                        {
                                                                            item.dipinjam_count
                                                                        }{' '}
                                                                        dipinjam
                                                                    </span>
                                                                )}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3 whitespace-nowrap">
                                                        <InternalStatusPill
                                                            tone={pill.tone}
                                                            label={pill.label}
                                                        />
                                                    </td>
                                                    <td className="py-3 pl-3 text-right whitespace-nowrap">
                                                        <div className="inline-flex items-center gap-1.5">
                                                            <Button
                                                                asChild
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-9 rounded-full bg-background px-3.5 text-[12px] font-bold hover:bg-muted"
                                                            >
                                                                <Link
                                                                    href={koleksiLabelQr.url(
                                                                        item.id_buku,
                                                                        {
                                                                            query: detailQuery,
                                                                        },
                                                                    )}
                                                                    aria-label={`Label QR ${item.judul}`}
                                                                >
                                                                    <QrCode
                                                                        className="size-3.5"
                                                                        aria-hidden="true"
                                                                    />
                                                                    <span>
                                                                        QR
                                                                    </span>
                                                                </Link>
                                                            </Button>
                                                            <Button
                                                                asChild
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-9 rounded-full px-3.5 text-[12px] font-bold"
                                                            >
                                                                <Link
                                                                    href={koleksiShow.url(
                                                                        item.id_buku,
                                                                        {
                                                                            query: detailQuery,
                                                                        },
                                                                    )}
                                                                >
                                                                    Kelola
                                                                </Link>
                                                            </Button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Mobile Compact Rows */}
                            <div className="flex flex-col divide-y divide-border md:hidden">
                                {koleksi.map((item) => {
                                    const pill = getStatusPillMeta(item);
                                    const isDigital =
                                        item.jenis_koleksi === 'buku_digital';

                                    return (
                                        <div
                                            key={item.id_buku}
                                            className="flex items-start gap-3 py-3.5"
                                        >
                                            <BookCover
                                                judul={item.judul}
                                                pengarang={item.pengarang}
                                                jenis={item.jenis_koleksi}
                                                lokasiRak={item.lokasi_rak}
                                                coverImage={item.cover_image}
                                                size="xs"
                                            />
                                            <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                                <div className="flex items-start justify-between gap-2">
                                                    <Link
                                                        href={koleksiShow.url(
                                                            item.id_buku,
                                                            {
                                                                query: detailQuery,
                                                            },
                                                        )}
                                                        className="line-clamp-2 text-[14px] leading-snug font-bold text-foreground hover:underline"
                                                    >
                                                        {item.judul}
                                                    </Link>
                                                </div>
                                                <p className="truncate text-[12px] text-muted-foreground tabular-nums">
                                                    {item.pengarang} ·{' '}
                                                    {item.lokasi_rak ??
                                                        'Digital'}
                                                </p>
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <div className="flex items-center gap-2">
                                                        <InternalStatusPill
                                                            tone={pill.tone}
                                                            label={pill.label}
                                                        />
                                                        {!isDigital && (
                                                            <span className="text-[12px] font-medium text-muted-foreground tabular-nums">
                                                                {item.tersedia}/
                                                                {
                                                                    item.jumlah_eksemplar
                                                                }{' '}
                                                                eks
                                                            </span>
                                                        )}
                                                    </div>
                                                    <Link
                                                        href={koleksiShow.url(
                                                            item.id_buku,
                                                            {
                                                                query: detailQuery,
                                                            },
                                                        )}
                                                        className="inline-flex min-h-11 items-center rounded-full px-3 text-[13px] font-bold text-primary hover:bg-muted"
                                                    >
                                                        Kelola
                                                    </Link>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            {/* Pagination */}
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-[13px] text-muted-foreground">
                                <span className="tabular-nums">
                                    Menampilkan {startRow}–{endRow} dari{' '}
                                    {numberFmt.format(pagination.total)} judul ·{' '}
                                    {numberFmt.format(
                                        ringkasan.total_eksemplar,
                                    )}{' '}
                                    eksemplar
                                </span>

                                <div className="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={!pagination.prev_page_url}
                                        onClick={() => {
                                            if (pagination.prev_page_url) {
                                                router.get(
                                                    pagination.prev_page_url,
                                                    {},
                                                    {
                                                        preserveState: true,
                                                        preserveScroll: true,
                                                    },
                                                );
                                            }
                                        }}
                                        className="h-9 rounded-full px-3"
                                    >
                                        <ChevronLeft
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Sebelumnya</span>
                                    </Button>
                                    <span className="px-1 font-medium text-foreground tabular-nums">
                                        {pagination.current_page}/
                                        {pagination.last_page}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={!pagination.next_page_url}
                                        onClick={() => {
                                            if (pagination.next_page_url) {
                                                router.get(
                                                    pagination.next_page_url,
                                                    {},
                                                    {
                                                        preserveState: true,
                                                        preserveScroll: true,
                                                    },
                                                );
                                            }
                                        }}
                                        className="h-9 rounded-full px-3"
                                    >
                                        <span>Berikutnya</span>
                                        <ChevronRight
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                </div>
                            </div>
                        </>
                    )}
                </section>
            </div>

            <Sheet open={filterOpen} onOpenChange={setFilterOpen}>
                <SheetContent className="internal-shell flex flex-col gap-5">
                    <SheetHeader>
                        <SheetTitle className="text-[20px] font-bold tracking-[-0.02em]">
                            Filter koleksi
                        </SheetTitle>
                        <SheetDescription className="text-[13px] text-muted-foreground">
                            Saring daftar koleksi berdasarkan jenis dan status
                            ketersediaan.
                        </SheetDescription>
                    </SheetHeader>

                    <div className="flex flex-col gap-4 px-4">
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="filter-jenis-koleksi">
                                Jenis koleksi
                            </Label>
                            <Select
                                value={draftJenis || 'all'}
                                onValueChange={(value) =>
                                    setDraftJenis(value === 'all' ? '' : value)
                                }
                            >
                                <SelectTrigger
                                    id="filter-jenis-koleksi"
                                    className="h-11 rounded-full"
                                >
                                    <SelectValue placeholder="Semua jenis" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup>
                                        <SelectItem value="all">
                                            Semua jenis
                                        </SelectItem>
                                        {jenisOptions.map((option) => (
                                            <SelectItem
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </SelectItem>
                                        ))}
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="filter-ketersediaan">
                                Ketersediaan
                            </Label>
                            <Select
                                value={draftKetersediaan || 'all'}
                                onValueChange={(value) =>
                                    setDraftKetersediaan(
                                        value === 'all' ? '' : value,
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="filter-ketersediaan"
                                    className="h-11 rounded-full"
                                >
                                    <SelectValue placeholder="Semua status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup>
                                        <SelectItem value="all">
                                            Semua status
                                        </SelectItem>
                                        <SelectItem value="tersedia">
                                            Siap dipinjam
                                        </SelectItem>
                                        <SelectItem value="habis">
                                            Stok habis
                                        </SelectItem>
                                        <SelectItem value="baca_di_tempat">
                                            Baca di tempat
                                        </SelectItem>
                                        <SelectItem value="digital">
                                            Digital
                                        </SelectItem>
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <SheetFooter className="mt-auto flex flex-row justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={handleReset}
                            className="rounded-full"
                        >
                            Reset
                        </Button>
                        <Button
                            type="button"
                            onClick={handleApplySheetFilters}
                            className="rounded-full font-bold"
                        >
                            Terapkan filter
                        </Button>
                    </SheetFooter>
                </SheetContent>
            </Sheet>
        </>
    );
}
