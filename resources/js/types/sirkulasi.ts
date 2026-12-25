export type SirkulasiTab = 'aktif' | 'denda' | 'antrean' | 'riwayat' | 'manual';

export type SirkulasiItem = {
    id_detail: number;
    id_buku: number;
    judul: string;
    kode_inventaris: string | null;
    kondisi_buku: string;
    status_detail: string;
};

export type SirkulasiAktifRow = {
    id_transaksi: string;
    id_anggota: string;
    nim_nip: string;
    nama_peminjam: string;
    jenis_anggota: string;
    metode_deteksi: string;
    petugas_nama: string | null;
    tanggal_pinjam_label: string;
    tanggal_kembali_label: string;
    sisa_hari: number;
    status_efektif: 'dipinjam' | 'terlambat';
    jumlah_extend: number;
    estimasi_denda: number;
    hari_terlambat: number;
    items: SirkulasiItem[];
};

export type SirkulasiDendaRow = {
    id_denda: number;
    id_transaksi: string;
    nim_nip: string;
    nama_peminjam: string;
    jumlah_hari_terlambat: number;
    nominal_denda: number;
    status_pembayaran: 'belum_bayar' | 'lunas';
    metode_pembayaran: string | null;
    tanggal_bayar_label: string | null;
    tanggal_kembali_aktual_label: string | null;
};

export type SirkulasiRiwayatRow = {
    id_transaksi: string;
    nim_nip: string;
    nama_peminjam: string;
    jenis_anggota: string;
    metode_deteksi: string;
    tanggal_pinjam_label: string;
    tanggal_kembali_rencana_label: string;
    tanggal_kembali_aktual_label: string | null;
    total_denda: number;
    status_denda: string;
    items: SirkulasiItem[];
};

export type SirkulasiAntreanRow = {
    id_waitlist: number;
    id_buku: number;
    judul: string;
    tersedia: number;
    jumlah_eksemplar: number;
    nim_nip: string;
    nama_lengkap: string;
    jenis_anggota: string;
    tanggal_request_label: string;
    status: 'menunggu' | 'tersedia';
};

export type SirkulasiPeminjamOption = {
    id_anggota: string;
    nim_nip: string;
    nama_lengkap: string;
    jenis_anggota: string;
};

export type SirkulasiBukuOption = {
    id_buku: number;
    judul: string;
    pengarang: string;
    tersedia: number;
    jumlah_eksemplar: number;
    lokasi_rak: string | null;
};

export type SirkulasiRingkasan = {
    aktif_count: number;
    terlambat_count: number;
    denda_belum_bayar_total: number;
    antrean_count: number;
    riwayat_count: number;
};
