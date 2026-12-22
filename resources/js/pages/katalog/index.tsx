import { Head, router } from '@inertiajs/react';
import {
    BookOpen,
    LayoutGrid,
    List,
    MapPin,
    RotateCcw,
    Search,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { BookCard } from '@/components/simpus/book-card';
import { BookCover } from '@/components/simpus/book-cover';
import { BookDetailDialog } from '@/components/simpus/book-detail-dialog';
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
import { index as katalogIndex } from '@/routes/katalog';
import type { JenisOption, KatalogFilters, KoleksiItem } from '@/types/katalog';

type Props = {
    isSyntheticDemo: boolean;
    koleksi: KoleksiItem[];
    totalKeseluruhan: number;
    filters: KatalogFilters;
    jenisOptions: JenisOption[];
};

export default function KatalogIndex({
    isSyntheticDemo,
    koleksi,
    totalKeseluruhan,
    filters,
    jenisOptions,
}: Props) {
    const [searchText, setSearchText] = useState(filters.q);
    const [viewMode, setViewMode] = useState<'card' | 'table'>('card');
    const [selectedItem, setSelectedItem] = useState<KoleksiItem | null>(null);

    const hasActiveFilters =
        filters.q !== '' || filters.jenis !== '' || filters.tersedia;

    const visitWithFilters = (next: Partial<KatalogFilters>) => {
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

    const handleSearchSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        visitWithFilters({ q: searchText });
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
                        <span className="line-clamp-2 font-medium text-foreground">
                            {item.judul}
                        </span>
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
                <span className="inline-flex items-center gap-1 font-mono text-xs font-medium text-foreground tabular-nums">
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
                        <span className="font-mono text-xs text-muted-foreground tabular-nums">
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
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setSelectedItem(item)}
                >
                    Rincian
                </Button>
            ),
        },
    ];

    return (
        <>
            <Head title="Katalog Koleksi" />

            <div className="flex flex-col gap-8">
                <PageHeader
                    title="Katalog koleksi"
                    description="Temukan buku, referensi, terbitan berkala, dan koleksi digital beserta lokasi rak dan ketersediaannya."
                    meta={
                        isSyntheticDemo
                            ? `Menampilkan ${totalKeseluruhan} koleksi contoh pengembangan`
                            : `${totalKeseluruhan} judul terdaftar`
                    }
                />

                <section
                    aria-label="Pencarian dan filter katalog"
                    className="flex flex-col gap-4 border-b border-border pb-5"
                >
                    <form
                        onSubmit={handleSearchSubmit}
                        className="flex flex-col gap-3 md:flex-row md:items-end"
                    >
                        <div className="flex flex-1 flex-col gap-1.5">
                            <Label htmlFor="katalog-search" className="sr-only">
                                Cari koleksi
                            </Label>
                            <div className="relative flex items-center">
                                <Search
                                    className="pointer-events-none absolute left-3 size-4 text-muted-foreground"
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
                                    placeholder="Cari judul, pengarang, ISBN, atau kode rak…"
                                    autoComplete="off"
                                    className="h-10 min-w-0 flex-1 bg-card pr-20 pl-9"
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="secondary"
                                    className="absolute right-1.5 h-7 px-3 text-xs"
                                >
                                    Cari
                                </Button>
                            </div>
                        </div>

                        <div className="flex flex-col gap-1.5 md:w-52">
                            <Label htmlFor="katalog-jenis" className="sr-only">
                                Jenis koleksi
                            </Label>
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
                            <span className="font-mono text-xs text-muted-foreground tabular-nums">
                                {koleksi.length} dari {totalKeseluruhan} judul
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
                                onOpenDetail={setSelectedItem}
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
            </div>

            <BookDetailDialog
                item={selectedItem}
                onClose={() => setSelectedItem(null)}
            />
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
