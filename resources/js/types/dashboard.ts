import type { JenisKoleksi } from '@/types/katalog';

export type PinjamanAktifItem = {
    id_transaksi: string;
    id_buku: number;
    judul: string;
    pengarang: string;
    jenis_koleksi: JenisKoleksi;
    cover_image: string | null;
    tanggal_jatuh_tempo: string;
    kembali_label: string;
    sisa_hari: number;
    status: string;
    is_paling_mendesak: boolean;
};

export type KategoriRingkasanItem = {
    value: JenisKoleksi;
    label: string;
    jumlah: number;
};

export type DashboardRingkasan = {
    pinjaman_aktif_count: number;
    terlambat_count: number;
    denda_belum_bayar: number;
    antrean_aktif_count: number;
    perlu_tindakan_pesan: string | null;
    is_demo_env: boolean;
};
