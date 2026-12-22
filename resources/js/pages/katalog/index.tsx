import { Head, Link, router } from '@inertiajs/react';
import {
    BookOpen,
    ChevronLeft,
    ChevronRight,
    LayoutGrid,
    List,
    MapPin,
    RotateCcw,
    Search,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { BookCard } from '@/components/simpus/book-card';
import { BookCover } from '@/components/simpus/book-cover';
import {
    DataTable,
    type DataTableColumn,
} from '@/components/simpus/data-table';
import { EmptyState } from '@/components/simpus/empty-state';
import { PageHeader } from '@/components/simpus/page-header';
import {
    getJenisKoleksiLabel,
    getKoleksiStatusInfo,
    StatusBadge,
} from '@/components/simpus/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { index as katalogIndex, show as katalogShow } from '@/routes/katalog';
import type {
    JenisOption,
    KatalogFilters,
    KatalogPagination,
    KoleksiItem,
} from '@/types/katalog';

type Props = {
    isSyntheticDemo: boolean;
    koleksi: KoleksiItem[];
    totalKeseluruhan: number;
    filters: KatalogFilters;
    pagination: KatalogPagination;
    jenisOptions: JenisOption[];
};

export default function KatalogIndex({
    isSyntheticDemo,
    koleksi,
    totalKeseluruhan,
    filters,
    pagination,
    jenisOptions,
}: Props) {
    const [searchText, setSearchText] = useState(filters.q);
    const [viewMode, setViewMode] = useState<'card' | 'table'>('card');

    const hasActiveFilters =
        filters.q !== '' || filters.jenis !== '' || filters.tersedia;

    const currentQueryParams = (overridePage?: number) => {
        const query: Record<string, string> = {};
        if (filters.q.trim() !== '') {
            query.q = filters.q.trim();
        }
        if (filters.jenis !== '') {
            query.jenis = filters.jenis;
        }
        if (filters.tersedia) {
            query.tersedia = '1';
        }
        const page = overridePage ?? pagination.current_page;
        if (page > 1) {
            query.page = String(page);
        }

        return query;
    };

    const visitWithFilters = (next: Partial<KatalogFilters>, nextPage = 1) => {
        const merged = {
            q: next.q ?? filters.q,
            jenis: next.jenis ?? filters.jenis,
            tersedia: next.tersedia ?? filters.tersedia,
        };

        const query: Record<string, string> = {};
        if (merged.q.trim() !== '') {
            query.q = merged.q.trim();
        }
        if (merged.jenis !== '') {
            query.jenis = merged.jenis;
        }
        if (merged.tersedia) {
            query.tersedia = '1';
        }
        if (nextPage > 1) {
            query.page = String(nextPage);
        }

        router.get(
            katalogIndex.url({ query }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const openDetail = (item: KoleksiItem) => {
        router.get(
            katalogShow.url(item.id_buku, { query: currentQueryParams() }),
        );
    };

    const handleSearchSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        visitWithFilters({ q: searchText }, 1);
    };

    const handleReset = () => {
        setSearchText('');
        router.get(
            katalogIndex.url(),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const columns: DataTableColumn<KoleksiItem>[] = [
        {
            key: 'judul',
            header: 'Koleksi',
            cell: (item) => (
                <div className="flex min-w-[220px] items-center gap-3">
                    <BookCover
                        judul={item.judul}
                        pengarang={item.pengarang}
                        jenis={item.jenis_koleksi}
                        lokasiRak={item.lokasi_rak}
                        coverImage={item.cover_image}
                        size="sm"
                    />
                    <div className="flex min-w-0 flex-col gap-0.5">
                        <Link
                            href={katalogShow.url(item.id_buku, {
                                query: currentQueryParams(),
                            })}
                            className="line-clamp-2 font-medium text-foreground underline-offset-4 hover:text-primary hover:underline"
                        >
                            {item.judul}
                        </Link>
                        <span className="line-clamp-1 text-xs text-muted-foreground">
                            {item.pengarang}
                            {item.tahun_terbit ? ` · ${item.tahun_terbit}` : ''}
                        </span>
                    </div>
                </div>
            ),
        },
        {
            key: 'jenis',
            header: 'Jenis',
            className: 'whitespace-nowrap text-muted-foreground',
            cell: (item) => getJenisKoleksiLabel(item.jenis_koleksi),
        },
        {
            key: 'rak',
            header: 'Lokasi rak',
            className: 'whitespace-nowrap',
            cell: (item) => (
                <span className="inline-flex items-center gap-1 text-sm font-medium text-foreground tabular-nums">
                    <MapPin
                        className="size-3.5 text-muted-foreground"
                        aria-hidden="true"
                    />
                    {item.lokasi_rak ?? 'Digital'}
                </span>
            ),
        },
        {
            key: 'status',
            header: 'Status & stok',
            className: 'whitespace-nowrap',
            cell: (item) => {
                const status = getKoleksiStatusInfo(item);
                return (
                    <div className="flex flex-col gap-1">
                        <StatusBadge
                            variant={status.variant}
                            label={status.label}
                        />
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {status.stockText}
                        </span>
                    </div>
                );
            },
        },
        {
            key: 'aksi',
            header: 'Aksi',
            className: 'text-right whitespace-nowrap',
            cell: (item) => (
                <Button variant="outline" size="sm" asChild>
                    <Link
                        href={katalogShow.url(item.id_buku, {
                            query: currentQueryParams(),
                        })}
                    >
                        Rincian
                    </Link>
                </Button>
            ),
        },
    ];

    return (
        <>
            <Head title="Katalog Koleksi" />

            <div className="flex flex-col gap-7">
                <PageHeader
                    title="Katalog koleksi"
                    description="Temukan buku, referensi, terbitan berkala, dan koleksi digital beserta lokasi rak dan ketersediaannya."
                    meta={
                        isSyntheticDemo
                            ? `${totalKeseluruhan} koleksi contoh pengembangan`
                            : `${totalKeseluruhan} judul terdaftar`
                    }
                />

                <section
                    aria-label="Pencarian dan filter katalog"
                    className="flex flex-col gap-3 border-b border-border pb-5"
                >
                    <form
                        onSubmit={handleSearchSubmit}
                        className="flex flex-col gap-3 md:flex-row md:items-center"
                    >
                        <div className="relative flex min-w-0 flex-1 items-center gap-2">
                            <div className="relative min-w-0 flex-1">
                                <Label
                                    htmlFor="katalog-search"
                                    className="sr-only"
                                >
                                    Cari koleksi
                                </Label>
                                <Search
                                    className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                                <Input
                                    id="katalog-search"
                                    type="search"
                                    value={searchText}
                                    onChange={(e) =>
                                        setSearchText(e.target.value)
                                    }
                                    placeholder="Cari judul, pengarang, ISBN, tahun, atau kode rak…"
                                    autoComplete="off"
                                    className="h-10 min-w-0 flex-1 bg-card pl-10"
                                />
                            </div>
                            <Button
                                type="submit"
                                className="h-10 shrink-0 px-4 font-semibold"
                            >
                                Cari
                            </Button>
                        </div>

                        <div className="md:w-52">
                            <Select
                                value={filters.jenis || 'all'}
                                onValueChange={(value) =>
                                    visitWithFilters({
                                        jenis: value === 'all' ? '' : value,
                                    })
                                }
                            >
                                <SelectTrigger
                                    id="katalog-jenis"
                                    aria-label="Jenis koleksi"
                                    className="h-10 w-full bg-card"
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
                    </form>

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    filters.tersedia ? 'default' : 'outline'
                                }
                                aria-pressed={filters.tersedia}
                                onClick={() =>
                                    visitWithFilters({
                                        tersedia: !filters.tersedia,
                                    })
                                }
                            >
                                Hanya siap pinjam / digital
                            </Button>

                            {hasActiveFilters && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={handleReset}
                                >
                                    <RotateCcw data-icon="inline-start" />
                                    Atur ulang
                                </Button>
                            )}
                        </div>

                        <div className="flex items-center gap-3">
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {pagination.total} judul cocok
                            </span>

                            <ToggleGroup
                                type="single"
                                value={viewMode}
                                onValueChange={(value) => {
                                    if (value === 'card' || value === 'table') {
                                        setViewMode(value);
                                    }
                                }}
                                aria-label="Pilih tampilan katalog"
                                variant="outline"
                                size="sm"
                            >
                                <ToggleGroupItem
                                    value="card"
                                    aria-label="Tampilan rak"
                                >
                                    <LayoutGrid
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </ToggleGroupItem>
                                <ToggleGroupItem
                                    value="table"
                                    aria-label="Tampilan daftar"
                                >
                                    <List
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </ToggleGroupItem>
                            </ToggleGroup>
                        </div>
                    </div>
                </section>

                {koleksi.length === 0 ? (
                    <EmptyState
                        icon={
                            <BookOpen className="size-5" aria-hidden="true" />
                        }
                        title="Tidak ada koleksi yang cocok"
                        description="Ubah kata kunci pencarian atau atur ulang filter untuk melihat seluruh koleksi yang tersedia."
                        action={
                            <Button
                                type="button"
                                variant="outline"
                                onClick={handleReset}
                            >
                                <RotateCcw data-icon="inline-start" />
                                Atur ulang filter
                            </Button>
                        }
                    />
                ) : viewMode === 'card' ? (
                    <div className="grid grid-cols-2 gap-x-5 gap-y-8 sm:grid-cols-3 lg:grid-cols-4">
                        {koleksi.map((item) => (
                            <BookCard
                                key={item.id_buku}
                                item={item}
                                onOpenDetail={openDetail}
                            />
                        ))}
                    </div>
                ) : (
                    <DataTable
                        columns={columns}
                        rows={koleksi}
                        rowKey={(row) => row.id_buku}
                    />
                )}

                {pagination.last_page > 1 && (
                    <nav
                        aria-label="Halaman katalog"
                        className="flex items-center justify-between gap-3 border-t border-border pt-4"
                    >
                        <span className="text-xs text-muted-foreground tabular-nums">
                            Halaman {pagination.current_page} dari{' '}
                            {pagination.last_page}
                        </span>
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={pagination.current_page <= 1}
                                onClick={() =>
                                    visitWithFilters(
                                        {},
                                        pagination.current_page - 1,
                                    )
                                }
                            >
                                <ChevronLeft data-icon="inline-start" />
                                Sebelumnya
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={
                                    pagination.current_page >=
                                    pagination.last_page
                                }
                                onClick={() =>
                                    visitWithFilters(
                                        {},
                                        pagination.current_page + 1,
                                    )
                                }
                            >
                                Berikutnya
                                <ChevronRight data-icon="inline-end" />
                            </Button>
                        </div>
                    </nav>
                )}
            </div>
        </>
    );
}

KatalogIndex.layout = {
    breadcrumbs: [
        {
            title: 'Katalog',
            href: katalogIndex(),
        },
    ],
};
