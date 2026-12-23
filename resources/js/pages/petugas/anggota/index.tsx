import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Clock,
    RotateCcw,
    Search,
    SlidersHorizontal,
    Upload,
    UserCheck,
    Users,
    X,
} from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import {
    InternalStatusPill,
    PastelAvatar,
} from '@/components/simpus/internal-ui';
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
import { dashboard as internalDashboard } from '@/routes/internal';
import {
    index as anggotaIndex,
    show as anggotaShow,
} from '@/routes/petugas/anggota';
import { index as imporIndex } from '@/routes/petugas/impor-anggota';
import type {
    AnggotaFilters,
    AnggotaListItem,
    AnggotaPagination,
    AnggotaRingkasan,
} from '@/types/anggota';

type Props = {
    anggota: AnggotaListItem[];
    pagination: AnggotaPagination;
    ringkasan: AnggotaRingkasan;
    filters: AnggotaFilters;
    prodiOptions: string[];
};

const numberFmt = new Intl.NumberFormat('id-ID');

function buildQueryParams(
    filters: AnggotaFilters,
    page?: number,
): Record<string, string | number> {
    const query: Record<string, string | number> = {};
    if (filters.q.trim() !== '') {
        query.q = filters.q.trim();
    }
    if (filters.prodi !== '') {
        query.prodi = filters.prodi;
    }
    if (filters.jenis !== '') {
        query.jenis = filters.jenis;
    }
    if (filters.role !== '') {
        query.role = filters.role;
    }
    if (filters.status !== '') {
        query.status = filters.status;
    }
    if (page && page > 1) {
        query.page = page;
    }
    return query;
}

export default function AnggotaIndex({
    anggota,
    pagination,
    ringkasan,
    filters,
    prodiOptions,
}: Props) {
    const [searchText, setSearchText] = useState(filters.q);
    const [filterOpen, setFilterOpen] = useState(false);
    const [draftProdi, setDraftProdi] = useState(filters.prodi);
    const [draftJenis, setDraftJenis] = useState(filters.jenis);
    const [draftRole, setDraftRole] = useState(filters.role);
    const [draftStatus, setDraftStatus] = useState(filters.status);
    const debounceRef = useRef<number | null>(null);

    const [isSmallScreen, setIsSmallScreen] = useState(false);

    useEffect(() => {
        const mq = window.matchMedia('(max-width: 639px)');
        const update = () => setIsSmallScreen(mq.matches);
        update();
        mq.addEventListener('change', update);
        return () => mq.removeEventListener('change', update);
    }, []);

    useEffect(() => {
        setSearchText(filters.q);
    }, [filters.q]);

    useEffect(() => {
        if (filterOpen) {
            setDraftProdi(filters.prodi);
            setDraftJenis(filters.jenis);
            setDraftRole(filters.role);
            setDraftStatus(filters.status);
        }
    }, [
        filterOpen,
        filters.jenis,
        filters.prodi,
        filters.role,
        filters.status,
    ]);

    const activeFilterCount =
        (filters.prodi !== '' ? 1 : 0) +
        (filters.jenis !== '' ? 1 : 0) +
        (filters.role !== '' ? 1 : 0) +
        (filters.status !== '' ? 1 : 0);

    const hasAnyFilter = activeFilterCount > 0 || filters.q !== '';

    const visitWithFilters = (next: Partial<AnggotaFilters>) => {
        const merged: AnggotaFilters = {
            q: next.q ?? filters.q,
            prodi: next.prodi ?? filters.prodi,
            jenis: next.jenis ?? filters.jenis,
            role: next.role ?? filters.role,
            status: next.status ?? filters.status,
        };

        router.get(
            anggotaIndex.url({ query: buildQueryParams(merged) }),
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

    useEffect(() => {
        return () => {
            if (debounceRef.current !== null) {
                window.clearTimeout(debounceRef.current);
            }
        };
    }, []);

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
            prodi: draftProdi,
            jenis: draftJenis,
            role: draftRole,
            status: draftStatus,
        });
    };

    const handleReset = () => {
        if (debounceRef.current !== null) {
            window.clearTimeout(debounceRef.current);
        }
        setSearchText('');
        setDraftProdi('');
        setDraftJenis('');
        setDraftRole('');
        setDraftStatus('');
        setFilterOpen(false);
        router.get(
            anggotaIndex.url(),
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
            : Math.min(pagination.total, startRow + anggota.length - 1);

    const kpiCards = [
        {
            key: '',
            label: 'Total anggota',
            shortLabel: 'Semua',
            value: ringkasan.total,
            icon: Users,
            iconWrap:
                'bg-[#EAF1F1] text-[#005B56] dark:bg-[#16302E] dark:text-[#7CE8D5]',
        },
        {
            key: 'aktif',
            label: 'Aktif',
            shortLabel: 'Aktif',
            value: ringkasan.aktif,
            icon: UserCheck,
            iconWrap:
                'bg-[#DBF6F0] text-[#009C90] dark:bg-[#12332C] dark:text-[#44D7C3]',
        },
        {
            key: 'nonaktif',
            label: 'Nonaktif',
            shortLabel: 'Nonaktif',
            value: ringkasan.nonaktif,
            icon: Clock,
            iconWrap:
                'bg-[#FFF1DC] text-[#93600A] dark:bg-[#3B2D12] dark:text-[#FAC955]',
        },
    ];

    return (
        <>
            <Head title="Daftar Anggota" />

            <div className="flex flex-col gap-[18px]">
                {/* Header Row */}
                <div className="flex items-center justify-between gap-3">
                    <h1 className="text-[22px] leading-tight font-bold tracking-[-0.025em] text-foreground sm:text-[26px]">
                        Daftar anggota
                    </h1>

                    <Button
                        asChild
                        className="h-[42px] shrink-0 rounded-full bg-primary px-4 text-[13px] font-bold text-primary-foreground hover:bg-primary/90 sm:px-5 sm:text-[14px]"
                    >
                        <Link href={imporIndex()}>
                            <Upload className="size-4" aria-hidden="true" />
                            <span className="sm:hidden">Impor BAAK</span>
                            <span className="hidden sm:inline">
                                Impor data BAAK
                            </span>
                        </Link>
                    </Button>
                </div>

                {/* 3 Clickable KPI Filter Cards */}
                <section
                    aria-label="Filter cepat status anggota"
                    className="grid grid-cols-3 gap-2.5 sm:gap-[18px]"
                >
                    {kpiCards.map((card) => {
                        const isActive = filters.status === card.key;
                        const Icon = card.icon;

                        return (
                            <button
                                key={card.label}
                                type="button"
                                aria-pressed={isActive}
                                onClick={() =>
                                    visitWithFilters({ status: card.key })
                                }
                                className={cn(
                                    'internal-card relative flex min-h-[92px] flex-col items-start justify-center overflow-hidden px-3.5 py-3.5 text-left transition-transform hover:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:min-h-[113px] sm:flex-row sm:items-center sm:justify-start sm:gap-4 sm:px-5 sm:py-5',
                                )}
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

                {/* Unified White Table Panel */}
                <section
                    aria-label="Tabel daftar anggota"
                    className="internal-card flex flex-col gap-4 p-4 sm:p-5"
                >
                    {/* Search & Filter Bar */}
                    <div className="flex flex-col gap-3">
                        <div className="flex items-center justify-between gap-2.5">
                            <form
                                onSubmit={handleSearchSubmit}
                                className="relative min-w-0 flex-1 sm:max-w-[420px]"
                                role="search"
                            >
                                <Label
                                    htmlFor="anggota-search"
                                    className="sr-only"
                                >
                                    Cari nama, NIM, NIP, atau program studi
                                </Label>
                                <Search
                                    className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <input
                                    id="anggota-search"
                                    type="search"
                                    value={searchText}
                                    onChange={(e) =>
                                        handleSearchChange(e.target.value)
                                    }
                                    placeholder={
                                        isSmallScreen
                                            ? 'Cari anggota'
                                            : 'Cari nama, NIM, NIP atau prodi'
                                    }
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
                                            {filters.jenis === 'dosen'
                                                ? 'Dosen'
                                                : filters.jenis === 'pegawai'
                                                  ? 'Pegawai'
                                                  : 'Mahasiswa'}
                                        </span>
                                        <X
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                    </button>
                                )}
                                {filters.role !== '' && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            visitWithFilters({ role: '' })
                                        }
                                        className="inline-flex h-7 items-center gap-1 rounded-full bg-secondary px-3 font-medium text-secondary-foreground hover:bg-accent"
                                    >
                                        <span>
                                            Role:{' '}
                                            {filters.role === 'pimpinan'
                                                ? 'Pimpinan'
                                                : filters.role === 'petugas'
                                                  ? 'Petugas'
                                                  : 'Anggota'}
                                        </span>
                                        <X
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                    </button>
                                )}
                                {filters.prodi !== '' && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            visitWithFilters({ prodi: '' })
                                        }
                                        className="inline-flex h-7 items-center gap-1 rounded-full bg-secondary px-3 font-medium text-secondary-foreground hover:bg-accent"
                                    >
                                        <span>Prodi: {filters.prodi}</span>
                                        <X
                                            className="size-3"
                                            aria-hidden="true"
                                        />
                                    </button>
                                )}
                                {filters.status !== '' && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            visitWithFilters({ status: '' })
                                        }
                                        className="inline-flex h-7 items-center gap-1 rounded-full bg-secondary px-3 font-medium text-secondary-foreground hover:bg-accent"
                                    >
                                        <span>
                                            Status:{' '}
                                            {filters.status === 'aktif'
                                                ? 'Aktif'
                                                : 'Nonaktif'}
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
                                    className="inline-flex h-7 items-center gap-1 rounded-full px-2.5 font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                                >
                                    <RotateCcw
                                        className="size-3"
                                        aria-hidden="true"
                                    />
                                    <span>Atur ulang</span>
                                </button>
                            </div>
                        )}
                    </div>

                    {anggota.length === 0 ? (
                        <div className="flex flex-col items-center justify-center gap-3 py-12 text-center">
                            <span className="flex size-12 items-center justify-center rounded-full bg-background text-muted-foreground">
                                <Users className="size-5" aria-hidden="true" />
                            </span>
                            <div className="flex flex-col gap-1">
                                <p className="text-[15px] font-bold text-foreground">
                                    Tidak ada anggota yang sesuai.
                                </p>
                                <p className="text-[13px] text-muted-foreground">
                                    {hasAnyFilter
                                        ? 'Ubah kata kunci pencarian atau atur ulang filter yang aktif.'
                                        : 'Impor berkas BAAK untuk menambahkan data anggota.'}
                                </p>
                            </div>
                            {hasAnyFilter ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={handleReset}
                                    className="rounded-full"
                                >
                                    <RotateCcw
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Atur ulang filter
                                </Button>
                            ) : (
                                <Button asChild className="rounded-full">
                                    <Link href={imporIndex()}>
                                        <Upload
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Impor data BAAK
                                    </Link>
                                </Button>
                            )}
                        </div>
                    ) : (
                        <>
                            {/* Desktop Semantic Table */}
                            <div className="hidden overflow-x-auto md:block">
                                <table className="w-full border-collapse text-left">
                                    <thead>
                                        <tr className="bg-background text-[13px] font-bold text-muted-foreground">
                                            <th
                                                scope="col"
                                                className="rounded-l-full py-2.5 pr-4 pl-5"
                                            >
                                                Nama anggota
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-4"
                                            >
                                                NIM / NIP
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-4"
                                            >
                                                Program studi
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-4"
                                            >
                                                Role
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-4"
                                            >
                                                Status
                                            </th>
                                            <th
                                                scope="col"
                                                className="py-2.5 pr-4 text-center"
                                            >
                                                Pinjaman
                                            </th>
                                            <th
                                                scope="col"
                                                className="rounded-r-full py-2.5 pr-5 text-right"
                                            >
                                                <span className="sr-only">
                                                    Aksi
                                                </span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border text-[14px]">
                                        {anggota.map((row) => {
                                            const detailUrl = anggotaShow.url(
                                                row.id_anggota,
                                                { query: detailQuery },
                                            );
                                            const historyUrl = `${detailUrl}#riwayat-pinjaman`;
                                            const jenisLabel =
                                                row.jenis_anggota === 'dosen'
                                                    ? 'Dosen'
                                                    : row.jenis_anggota ===
                                                        'pegawai'
                                                      ? 'Pegawai'
                                                      : 'Mahasiswa';
                                            const roleLabel =
                                                row.role === 'pimpinan'
                                                    ? 'Pimpinan'
                                                    : row.role === 'petugas'
                                                      ? 'Petugas'
                                                      : 'Anggota';

                                            return (
                                                <tr
                                                    key={row.id_anggota}
                                                    className="group transition-colors hover:bg-background/60"
                                                >
                                                    <td className="py-3.5 pr-4 pl-5">
                                                        <Link
                                                            href={detailUrl}
                                                            className="flex items-center gap-3 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                        >
                                                            <PastelAvatar
                                                                name={
                                                                    row.nama_lengkap
                                                                }
                                                                seed={
                                                                    row.id_anggota
                                                                }
                                                                size="md"
                                                            />
                                                            <div className="flex min-w-0 flex-col leading-tight">
                                                                <span className="truncate font-bold text-foreground group-hover:text-primary">
                                                                    {
                                                                        row.nama_lengkap
                                                                    }
                                                                </span>
                                                                <span className="mt-0.5 text-[12px] text-muted-foreground">
                                                                    {jenisLabel}
                                                                </span>
                                                            </div>
                                                        </Link>
                                                    </td>
                                                    <td className="py-3.5 pr-4 whitespace-nowrap text-foreground tabular-nums">
                                                        {row.nim_nip}
                                                    </td>
                                                    <td className="py-3.5 pr-4 text-foreground">
                                                        {row.jurusan_prodi ??
                                                            '—'}
                                                    </td>
                                                    <td className="py-3.5 pr-4 whitespace-nowrap">
                                                        <InternalStatusPill
                                                            tone={
                                                                row.role ===
                                                                'pimpinan'
                                                                    ? 'yellow'
                                                                    : row.role ===
                                                                        'petugas'
                                                                      ? 'neutral'
                                                                      : 'mint'
                                                            }
                                                            label={roleLabel}
                                                        />
                                                    </td>
                                                    <td className="py-3.5 pr-4 whitespace-nowrap">
                                                        <InternalStatusPill
                                                            tone={
                                                                row.status_aktif
                                                                    ? 'mint'
                                                                    : 'coral'
                                                            }
                                                            label={
                                                                row.status_aktif
                                                                    ? 'Aktif'
                                                                    : 'Nonaktif'
                                                            }
                                                        />
                                                    </td>
                                                    <td className="py-3.5 pr-4 text-center text-[15px] font-bold text-foreground tabular-nums">
                                                        {
                                                            row.pinjaman_aktif_count
                                                        }
                                                    </td>
                                                    <td className="py-3.5 pr-4 text-right whitespace-nowrap">
                                                        <div className="inline-flex items-center gap-1">
                                                            <Link
                                                                href={
                                                                    historyUrl
                                                                }
                                                                className="inline-flex h-8 items-center rounded-full px-3 text-[12px] font-bold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                            >
                                                                Riwayat
                                                            </Link>
                                                            <Link
                                                                href={detailUrl}
                                                                aria-label={`Detail ${row.nama_lengkap}`}
                                                                className="inline-flex size-8 items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                            >
                                                                <ChevronRight
                                                                    className="size-4"
                                                                    aria-hidden="true"
                                                                />
                                                            </Link>
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Mobile Compact List */}
                            <ul className="flex flex-col divide-y divide-border md:hidden">
                                {anggota.map((row) => {
                                    const detailUrl = anggotaShow.url(
                                        row.id_anggota,
                                        { query: detailQuery },
                                    );
                                    const historyUrl = `${detailUrl}#riwayat-pinjaman`;
                                    const jenisLabel =
                                        row.jenis_anggota === 'dosen'
                                            ? 'Dosen'
                                            : row.jenis_anggota === 'pegawai'
                                              ? 'Pegawai'
                                              : 'Mahasiswa';
                                    const roleLabel =
                                        row.role === 'pimpinan'
                                            ? 'Pimpinan'
                                            : row.role === 'petugas'
                                              ? 'Petugas'
                                              : 'Anggota';

                                    return (
                                        <li
                                            key={row.id_anggota}
                                            className="flex flex-col gap-2 py-3"
                                        >
                                            <Link
                                                href={detailUrl}
                                                className="flex min-h-[48px] items-center gap-3 rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                            >
                                                <PastelAvatar
                                                    name={row.nama_lengkap}
                                                    seed={row.id_anggota}
                                                    size="sm"
                                                />
                                                <div className="flex min-w-0 flex-1 flex-col leading-tight">
                                                    <span className="truncate text-[14px] font-bold text-foreground">
                                                        {row.nama_lengkap}
                                                    </span>
                                                    <span className="mt-0.5 truncate text-[12px] text-muted-foreground tabular-nums">
                                                        {jenisLabel} ·{' '}
                                                        {roleLabel} ·{' '}
                                                        {row.nim_nip}
                                                    </span>
                                                </div>
                                                <InternalStatusPill
                                                    tone={
                                                        row.status_aktif
                                                            ? 'mint'
                                                            : 'coral'
                                                    }
                                                    label={
                                                        row.status_aktif
                                                            ? 'Aktif'
                                                            : 'Nonaktif'
                                                    }
                                                />
                                            </Link>
                                            <div className="flex items-center justify-between pl-11 text-[12px] text-muted-foreground">
                                                <span className="truncate pr-2 tabular-nums">
                                                    {row.jurusan_prodi ?? '—'} ·{' '}
                                                    {row.pinjaman_aktif_count}{' '}
                                                    pinjaman
                                                </span>
                                                <Link
                                                    href={historyUrl}
                                                    className="inline-flex min-h-[36px] shrink-0 items-center px-2 font-bold text-primary hover:underline"
                                                >
                                                    Riwayat
                                                </Link>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        </>
                    )}

                    {/* Footer Pagination */}
                    <div className="flex items-center justify-between gap-3 border-t border-border pt-4">
                        <span className="text-[13px] text-muted-foreground tabular-nums">
                            {pagination.total === 0
                                ? '0 hasil'
                                : `${numberFmt.format(startRow)}–${numberFmt.format(endRow)} dari ${numberFmt.format(pagination.total)} anggota`}
                        </span>

                        <div className="flex items-center gap-2">
                            {pagination.prev_page_url ? (
                                <Link
                                    href={pagination.prev_page_url}
                                    aria-label="Halaman sebelumnya"
                                    className="inline-flex size-10 items-center justify-center rounded-full bg-background text-primary transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    <ChevronLeft
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Link>
                            ) : (
                                <span
                                    aria-disabled="true"
                                    className="inline-flex size-10 items-center justify-center rounded-full bg-background text-muted-foreground/40"
                                >
                                    <ChevronLeft
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </span>
                            )}
                            {pagination.next_page_url ? (
                                <Link
                                    href={pagination.next_page_url}
                                    aria-label="Halaman berikutnya"
                                    className="inline-flex size-10 items-center justify-center rounded-full bg-background text-primary transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                >
                                    <ChevronRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Link>
                            ) : (
                                <span
                                    aria-disabled="true"
                                    className="inline-flex size-10 items-center justify-center rounded-full bg-background text-muted-foreground/40"
                                >
                                    <ChevronRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </span>
                            )}
                        </div>
                    </div>
                </section>
            </div>

            {/* Filter Sheet */}
            <Sheet open={filterOpen} onOpenChange={setFilterOpen}>
                <SheetContent
                    side="right"
                    className="internal-shell flex w-full flex-col gap-5 border-l border-border bg-card p-6 sm:max-w-sm"
                >
                    <SheetHeader className="p-0">
                        <SheetTitle className="text-[20px] font-bold tracking-[-0.02em]">
                            Filter anggota
                        </SheetTitle>
                        <SheetDescription className="text-[13px] text-muted-foreground">
                            Saring daftar anggota berdasarkan jenis, status, dan
                            program studi.
                        </SheetDescription>
                    </SheetHeader>

                    <div className="flex flex-1 flex-col gap-4">
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="filter-jenis">Jenis anggota</Label>
                            <Select
                                value={draftJenis || 'all'}
                                onValueChange={(value) =>
                                    setDraftJenis(value === 'all' ? '' : value)
                                }
                            >
                                <SelectTrigger
                                    id="filter-jenis"
                                    className="h-11 rounded-[14px] bg-background"
                                >
                                    <SelectValue placeholder="Semua jenis" />
                                </SelectTrigger>
                                <SelectContent className="internal-shell rounded-[14px]">
                                    <SelectGroup>
                                        <SelectItem value="all">
                                            Semua jenis
                                        </SelectItem>
                                        <SelectItem value="mahasiswa">
                                            Mahasiswa
                                        </SelectItem>
                                        <SelectItem value="dosen">
                                            Dosen
                                        </SelectItem>
                                        <SelectItem value="pegawai">
                                            Pegawai
                                        </SelectItem>
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="filter-role">
                                Hak akses (role)
                            </Label>
                            <Select
                                value={draftRole || 'all'}
                                onValueChange={(value) =>
                                    setDraftRole(value === 'all' ? '' : value)
                                }
                            >
                                <SelectTrigger
                                    id="filter-role"
                                    className="h-11 rounded-[14px] bg-background"
                                >
                                    <SelectValue placeholder="Semua role" />
                                </SelectTrigger>
                                <SelectContent className="internal-shell rounded-[14px]">
                                    <SelectGroup>
                                        <SelectItem value="all">
                                            Semua role
                                        </SelectItem>
                                        <SelectItem value="anggota">
                                            Anggota
                                        </SelectItem>
                                        <SelectItem value="petugas">
                                            Petugas
                                        </SelectItem>
                                        <SelectItem value="pimpinan">
                                            Pimpinan
                                        </SelectItem>
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="filter-status">Status</Label>
                            <Select
                                value={draftStatus || 'all'}
                                onValueChange={(value) =>
                                    setDraftStatus(value === 'all' ? '' : value)
                                }
                            >
                                <SelectTrigger
                                    id="filter-status"
                                    className="h-11 rounded-[14px] bg-background"
                                >
                                    <SelectValue placeholder="Semua status" />
                                </SelectTrigger>
                                <SelectContent className="internal-shell rounded-[14px]">
                                    <SelectGroup>
                                        <SelectItem value="all">
                                            Semua status
                                        </SelectItem>
                                        <SelectItem value="aktif">
                                            Aktif
                                        </SelectItem>
                                        <SelectItem value="nonaktif">
                                            Nonaktif
                                        </SelectItem>
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="filter-prodi">Program studi</Label>
                            <Select
                                value={draftProdi || 'all'}
                                onValueChange={(value) =>
                                    setDraftProdi(value === 'all' ? '' : value)
                                }
                            >
                                <SelectTrigger
                                    id="filter-prodi"
                                    className="h-11 rounded-[14px] bg-background"
                                >
                                    <SelectValue placeholder="Semua program studi" />
                                </SelectTrigger>
                                <SelectContent className="internal-shell rounded-[14px]">
                                    <SelectGroup>
                                        <SelectItem value="all">
                                            Semua program studi
                                        </SelectItem>
                                        {prodiOptions.map((option) => (
                                            <SelectItem
                                                key={option}
                                                value={option}
                                            >
                                                {option}
                                            </SelectItem>
                                        ))}
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <SheetFooter className="flex-row gap-2 p-0 pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={handleReset}
                            className="h-11 flex-1 rounded-full"
                        >
                            Atur ulang
                        </Button>
                        <Button
                            type="button"
                            onClick={handleApplySheetFilters}
                            className="h-11 flex-1 rounded-full font-bold"
                        >
                            Terapkan
                        </Button>
                    </SheetFooter>
                </SheetContent>
            </Sheet>
        </>
    );
}

AnggotaIndex.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: internalDashboard(),
        },
        {
            title: 'Daftar Anggota',
            href: anggotaIndex(),
        },
    ],
};
