export type PeriodeLaporan = 'bulan' | 'triwulan' | 'tahun';

export type LaporanRingkasan = {
    anggota_total: number;
    anggota_aktif: number;
    peminjam_aktif_periode: number;
    koleksi_total: number;
    eksemplar_total: number;
    peminjaman_aktif: number;
    terlambat_buku_berjalan: number;
    pinjaman_transaksi: number;
    pinjaman_buku: number;
    pengembalian_transaksi: number;
    pengembalian_buku: number;
    keterlambatan_transaksi: number;
    keterlambatan_buku: number;
    denda_lunas_nominal: number;
    denda_lunas_transaksi: number;
    denda_lunas_tunai: number;
    denda_lunas_transfer: number;
    denda_belum_bayar_nominal: number;
    denda_belum_bayar_transaksi: number;
};

export type LaporanAnggotaJenis = {
    jenis: string;
    label: string;
    aktif: number;
    total: number;
};

export type LaporanDistribusiKoleksi = {
    jenis: string;
    label: string;
    jumlah_judul: number;
    total_eksemplar: number;
    total_tersedia: number;
};

export type LaporanBukuPopuler = {
    id_buku: number;
    judul: string;
    jenis_label: string;
    lokasi_rak: string;
    jumlah_transaksi: number;
    jumlah_buku_dipinjam: number;
};

export type LaporanTrenDigitalPoint = {
    kunci: string;
    label: string;
    baca: number;
    unduh: number;
    total: number;
};

export type LaporanTrenDigital = {
    total_judul_digital: number;
    total_baca: number;
    total_unduh: number;
    total_akses: number;
    pengguna_unik: number;
    seri: LaporanTrenDigitalPoint[];
};

export type LaporanDefinisiMetrik = {
    metrik: string;
    definisi: string;
};

export type LaporanPayload = {
    periode: PeriodeLaporan;
    periode_label: string;
    periode_mulai: string;
    periode_selesai: string;
    periode_rentang: string;
    dibuat_pada: string;
    ringkasan: LaporanRingkasan;
    anggota_aktif_per_jenis: LaporanAnggotaJenis[];
    distribusi_koleksi: LaporanDistribusiKoleksi[];
    buku_populer: LaporanBukuPopuler[];
    tren_digital: LaporanTrenDigital;
    definisi_metrik: LaporanDefinisiMetrik[];
};
