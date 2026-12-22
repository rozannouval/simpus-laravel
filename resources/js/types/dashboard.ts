import type { JenisKoleksi } from '@/types/katalog';

export type PinjamanAktifItem = {
    id_transaksi: string;
    id_buku: number;
    judul: string;
    pengarang: string;
    jenis_koleksi: JenisKoleksi;
    lokasi_rak: string | null;
    cover_image: string | null;
    tanggal_pinjam: string;
    tanggal_jatuh_tempo: string;
    sisa_hari: number;
    status: string;
    is_preview: boolean;
};

export type KategoriRingkasanItem = {
    value: JenisKoleksi;
    label: string;
    description: string;
    jumlah: number;
};

export type DashboardRingkasan = {
    pinjaman_aktif_count: number;
    terlambat_count: number;
    tenggat_terdekat: string | null;
    denda_belum_bayar: number;
    total_koleksi: number;
    is_local_preview: boolean;
};
