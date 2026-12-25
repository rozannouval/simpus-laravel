import type { JenisKoleksi } from '@/types/katalog';

export type PinjamanTab = 'aktif' | 'riwayat' | 'antrean' | 'denda';

export type PinjamanBookItem = {
    id_detail: number;
    id_buku: number;
    judul: string;
    pengarang: string;
    jenis_koleksi: JenisKoleksi;
    lokasi_rak: string | null;
    cover_image: string | null;
    kondisi_buku: string;
    status_detail: string;
    tanggal_kembali_aktual_label: string | null;
};

export type PinjamanAktifCard = {
    id_transaksi: string;
    tanggal_pinjam: string;
    tanggal_pinjam_label: string;
    tanggal_kembali_rencana: string;
    tanggal_kembali_label: string;
    kembali_ringkas: string;
    sisa_hari: number;
    status: string;
    status_efektif: 'dipinjam' | 'terlambat';
    jumlah_extend: number;
    maks_extend: number;
    metode_deteksi: string;
    estimasi_denda_berjalan: number;
    hari_terlambat_berjalan: number;
    bisa_diperpanjang: boolean;
    alasan_perpanjangan_diblokir: string[];
    items: PinjamanBookItem[];
};

export type RiwayatPinjamanCard = {
    id_transaksi: string;
    tanggal_pinjam_label: string;
    tanggal_kembali_rencana_label: string;
    tanggal_kembali_aktual_label: string | null;
    status: string;
    metode_deteksi: string;
    total_denda: number;
    status_denda: string;
    items: PinjamanBookItem[];
};

export type AntreanSayaItem = {
    id_waitlist: number;
    id_buku: number;
    judul: string;
    pengarang: string;
    jenis_koleksi: JenisKoleksi;
    lokasi_rak: string | null;
    tersedia: number;
    jumlah_eksemplar: number;
    cover_image: string | null;
    tanggal_request_label: string;
    status: string;
    batas_pengambilan: string | null;
};

export type DendaSayaItem = {
    id_denda: number;
    id_transaksi: string;
    tanggal_pinjam_label: string;
    tanggal_kembali_rencana_label: string;
    tanggal_kembali_aktual_label: string | null;
    jumlah_hari_terlambat: number;
    nominal_denda: number;
    tarif_per_hari: number;
    status_pembayaran: string;
    tanggal_bayar_label: string | null;
    metode_pembayaran: string | null;
    items: PinjamanBookItem[];
};

export type PinjamanSayaRingkasan = {
    aktif_count: number;
    buku_aktif_count: number;
    terlambat_count: number;
    riwayat_count: number;
    antrean_count: number;
    denda_belum_bayar_total: number;
    denda_lunas_total: number;
    kuota_maks: number;
    sisa_kuota: number;
};

export type BuktiPeminjaman = {
    id_transaksi: string;
    status: string;
    status_efektif: string;
    metode_deteksi: string;
    petugas_nama: string | null;
    tanggal_pinjam: string;
    tanggal_pinjam_label: string;
    tanggal_kembali_rencana: string;
    tanggal_kembali_label: string;
    tanggal_kembali_aktual_label: string | null;
    kembali_ringkas: string | null;
    jumlah_extend: number;
    maks_extend: number;
    bisa_diperpanjang: boolean;
    alasan_perpanjangan_diblokir: string[];
    total_denda: number;
    status_denda: string;
    estimasi_denda_berjalan: number;
    hari_terlambat_berjalan: number;
    tarif_denda_per_hari: number;
    anggota: {
        nama_lengkap: string;
        nim_nip: string;
        jenis_anggota: string;
        jurusan_prodi: string | null;
    };
    items: PinjamanBookItem[];
    denda: {
        id_denda: number;
        jumlah_hari_terlambat: number;
        nominal_denda: number;
        status_pembayaran: string;
        tanggal_bayar_label: string | null;
        metode_pembayaran: string | null;
    } | null;
};
