import type { JenisAnggota, UserRole } from './auth';

export type AnggotaListItem = {
    id_anggota: string;
    nim_nip: string;
    nama_lengkap: string;
    email: string | null;
    no_telepon: string | null;
    jenis_anggota: JenisAnggota;
    jurusan_prodi: string | null;
    role: UserRole;
    status_aktif: boolean;
    tanggal_daftar: string | null;
    pinjaman_aktif_count: number;
};

export type AnggotaDetail = {
    id_anggota: string;
    nim_nip: string;
    nama_lengkap: string;
    email: string | null;
    no_telepon: string | null;
    jenis_anggota: JenisAnggota;
    jurusan_prodi: string | null;
    role: UserRole;
    status_aktif: boolean;
    tanggal_daftar: string | null;
    pinjaman_terbuka_count: number;
    denda_belum_bayar: number;
};

export type RiwayatPinjamanRingkas = {
    id_transaksi: string;
    tanggal_pinjam: string;
    tanggal_kembali_rencana: string;
    tanggal_kembali_aktual: string | null;
    status: 'dipinjam' | 'dikembalikan' | 'terlambat';
    jumlah_buku: number;
    total_denda: number;
    status_denda: 'belum_bayar' | 'sudah_bayar' | 'tidak_ada_denda';
};

export type AuditAnggotaItem = {
    id_log: number;
    aksi: string;
    deskripsi: string;
    timestamp: string | null;
    pelaku_nama: string | null;
};

export type AnggotaFilters = {
    q: string;
    prodi: string;
    jenis: string;
    role: string;
    status: string;
};

export type AnggotaPagination = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type AnggotaRingkasan = {
    total: number;
    aktif: number;
    nonaktif: number;
};
