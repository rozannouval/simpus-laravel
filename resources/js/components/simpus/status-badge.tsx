import {
    AlertTriangle,
    BookOpen,
    CheckCircle2,
    Download,
    XCircle,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { JenisKoleksi, KoleksiItem } from '@/types/katalog';

export type StatusVariant =
    | 'available'
    | 'warning'
    | 'danger'
    | 'info'
    | 'neutral';

const variantStyles: Record<StatusVariant, string> = {
    available:
        'border-status-available-border bg-status-available-bg text-status-available-fg',
    warning:
        'border-status-warning-border bg-status-warning-bg text-status-warning-fg',
    danger: 'border-status-danger-border bg-status-danger-bg text-status-danger-fg',
    info: 'border-status-info-border bg-status-info-bg text-status-info-fg',
    neutral: 'border-border bg-muted text-muted-foreground',
};

const variantIcons = {
    available: CheckCircle2,
    warning: AlertTriangle,
    danger: XCircle,
    info: Download,
    neutral: BookOpen,
};

export function StatusBadge({
    variant,
    label,
    className,
}: {
    variant: StatusVariant;
    label: string;
    className?: string;
}) {
    const Icon = variantIcons[variant];

    return (
        <Badge
            variant="outline"
            className={cn(
                'gap-1 rounded-md px-2 py-0.5 text-xs font-medium',
                variantStyles[variant],
                className,
            )}
        >
            <Icon className="size-3 shrink-0" aria-hidden="true" />
            <span>{label}</span>
        </Badge>
    );
}

const jenisLabels: Record<JenisKoleksi, string> = {
    buku_komputer: 'Buku Komputer',
    buku_umum: 'Buku Umum',
    majalah: 'Majalah',
    jurnal: 'Jurnal',
    referensi: 'Referensi',
    buku_digital: 'Buku Digital',
};

export function getJenisKoleksiLabel(jenis: JenisKoleksi): string {
    return jenisLabels[jenis];
}

export function getKoleksiStatusInfo(item: KoleksiItem): {
    variant: StatusVariant;
    label: string;
    stockText: string;
    canBorrow: boolean;
} {
    if (item.jenis_koleksi === 'buku_digital') {
        return {
            variant: 'info',
            label: 'Akses digital',
            stockText: 'Tanpa stok fisik',
            canBorrow: false,
        };
    }

    if (
        item.jenis_koleksi === 'referensi' ||
        item.jenis_koleksi === 'jurnal' ||
        item.jenis_koleksi === 'majalah'
    ) {
        return {
            variant: 'neutral',
            label: 'Baca di tempat',
            stockText: `${item.jumlah_eksemplar} eks di rak`,
            canBorrow: false,
        };
    }

    if (item.tersedia <= 0) {
        return {
            variant: 'danger',
            label: 'Stok habis',
            stockText: `0/${item.jumlah_eksemplar} eks`,
            canBorrow: false,
        };
    }

    if (item.tersedia === 1) {
        return {
            variant: 'warning',
            label: 'Tersisa 1',
            stockText: `${item.tersedia}/${item.jumlah_eksemplar} eks`,
            canBorrow: true,
        };
    }

    return {
        variant: 'available',
        label: 'Tersedia',
        stockText: `${item.tersedia}/${item.jumlah_eksemplar} eks`,
        canBorrow: true,
    };
}
