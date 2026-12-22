import { Head, router } from '@inertiajs/react';
import {
    BookOpen,
    Info,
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
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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

    const selectedStatus = selectedItem
        ? getKoleksiStatusInfo(selectedItem)
        : null;

    return (
        <>
            <Head title="Katalog Koleksi" />

            <div className="flex flex-col gap-6">
                <PageHeader
                    title="Katalog koleksi"
                    description="Temukan buku, referensi, terbitan berkala, dan koleksi digital beserta lokasi rak dan status stok."
                />

                {isSyntheticDemo && (
                    <Alert>
                        <Info aria-hidden="true" />
                        <AlertTitle>Data contoh sintetis</AlertTitle>
                        <AlertDescription>
                            Layar acuan ini menggunakan {totalKeseluruhan}{' '}
                            contoh koleksi sintetis untuk memverifikasi komponen
                            desain F09 sebelum basis data uji tersedia (T03).
                        </AlertDescription>
                    </Alert>
                )}

                <section
                    aria-label="Pencarian dan filter katalog"
                    className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4"
                >
                    <form
                        onSubmit={handleSearchSubmit}
                        className="flex flex-col gap-3 md:flex-row md:items-end"
                    >
                        <div className="flex flex-1 flex-col gap-1.5">
                            <Label htmlFor="katalog-search">Cari koleksi</Label>
                            <div className="flex gap-2">
                                <Input
                                    id="katalog-search"
                                    type="search"
                                    value={searchText}
                                    onChange={(e) =>
                                        setSearchText(e.target.value)
                                    }
                                    placeholder="Judul, pengarang, ISBN, atau kode rak"
                                    className="min-w-0 flex-1"
                                />
                                <Button type="submit">
                                    <Search data-icon="inline-start" />
                                    Cari
                                </Button>
                            </div>
                        </div>

                        <div className="flex flex-col gap-1.5 md:w-52">
                            <Label htmlFor="katalog-jenis">Jenis koleksi</Label>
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
                                    className="w-full"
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

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3">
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
                                {koleksi.length} dari {totalKeseluruhan} koleksi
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
                                    aria-label="Tampilan kartu"
                                >
                                    <LayoutGrid
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </ToggleGroupItem>
                                <ToggleGroupItem
                                    value="table"
                                    aria-label="Tampilan tabel"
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
                        description="Ubah kata kunci pencarian atau atur ulang filter untuk melihat seluruh contoh koleksi."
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
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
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

            <Dialog
                open={selectedItem !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setSelectedItem(null);
                    }
                }}
            >
                <DialogContent className="max-w-lg">
                    {selectedItem && selectedStatus && (
                        <>
                            <DialogHeader>
                                <DialogTitle className="leading-snug">
                                    {selectedItem.judul}
                                </DialogTitle>
                                <DialogDescription>
                                    {selectedItem.pengarang}
                                    {selectedItem.tahun_terbit
                                        ? ` · ${selectedItem.tahun_terbit}`
                                        : ''}
                                </DialogDescription>
                            </DialogHeader>

                            <div className="flex flex-col gap-4 sm:flex-row">
                                <BookCover
                                    judul={selectedItem.judul}
                                    pengarang={selectedItem.pengarang}
                                    jenis={selectedItem.jenis_koleksi}
                                    lokasiRak={selectedItem.lokasi_rak}
                                    coverImage={selectedItem.cover_image}
                                    size="lg"
                                    className="mx-auto sm:mx-0"
                                />

                                <div className="flex min-w-0 flex-1 flex-col gap-3 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <StatusBadge
                                            variant={selectedStatus.variant}
                                            label={selectedStatus.label}
                                        />
                                        <span className="text-xs text-muted-foreground tabular-nums">
                                            {selectedStatus.stockText}
                                        </span>
                                    </div>

                                    <dl className="grid grid-cols-1 gap-2 border-t border-border pt-3 text-xs">
                                        <div className="flex justify-between gap-2">
                                            <dt className="text-muted-foreground">
                                                Jenis
                                            </dt>
                                            <dd className="font-medium text-foreground">
                                                {getJenisKoleksiLabel(
                                                    selectedItem.jenis_koleksi,
                                                )}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between gap-2">
                                            <dt className="text-muted-foreground">
                                                Lokasi rak
                                            </dt>
                                            <dd className="font-medium text-foreground tabular-nums">
                                                {selectedItem.lokasi_rak ??
                                                    'Akses digital'}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between gap-2">
                                            <dt className="text-muted-foreground">
                                                ISBN
                                            </dt>
                                            <dd className="font-medium text-foreground tabular-nums">
                                                {selectedItem.isbn ?? '—'}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between gap-2">
                                            <dt className="text-muted-foreground">
                                                Penerbit
                                            </dt>
                                            <dd className="text-right font-medium text-foreground">
                                                {selectedItem.penerbit ?? '—'}
                                            </dd>
                                        </div>
                                    </dl>

                                    {selectedItem.sinopsis && (
                                        <p className="border-t border-border pt-3 leading-relaxed text-muted-foreground">
                                            {selectedItem.sinopsis}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground">
                                    {selectedItem.jenis_koleksi ===
                                    'buku_digital'
                                        ? 'Akses berkas digital diaktifkan pada T23.'
                                        : selectedStatus.canBorrow
                                          ? 'Peminjaman QR dan konfirmasi tersedia pada T15–T19.'
                                          : selectedItem.tersedia <= 0
                                            ? 'Antrean buku tersedia pada T21.'
                                            : 'Koleksi ini hanya untuk baca di tempat.'}
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setSelectedItem(null)}
                                >
                                    Tutup
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </DialogContent>
            </Dialog>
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
