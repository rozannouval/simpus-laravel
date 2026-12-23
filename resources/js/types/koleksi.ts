import type { JenisKoleksi } from '@/types/katalog';

export type KoleksiAdminListItem = {
    id_buku: number;
    isbn: string | null;
    judul: string;
    pengarang: string;
    penerbit: string | null;
    tahun_terbit: number | null;
    jenis_koleksi: JenisKoleksi;
    kategori: string | null;
    jumlah_eksemplar: number;
    tersedia: number;
    dipinjam_count: number;
    lokasi_rak: string | null;
    cover_image: string | null;
    kode_qr: string;
};

export type KoleksiAdminDetail = {
    id_buku: number;
    isbn: string | null;
    judul: string;
    pengarang: string | null;
    penerbit: string | null;
    tahun_terbit: number | null;
    jenis_koleksi: JenisKoleksi;
    kategori: string | null;
    jumlah_eksemplar: number;
    tersedia: number;
    lokasi_rak: string | null;
    sinopsis: string | null;
    rfid_tag_id: string | null;
    cover_image: string | null;
    has_cover: boolean;
    kode_qr: string;
    sedang_dipinjam_count: number;
    riwayat_count: number;
    antrean_count: number;
    eksemplar_non_tersedia_count: number;
    bisa_dihapus: boolean;
    alasan_tidak_bisa_dihapus: string | null;
};

export type KoleksiLabelQr = {
    id_buku: number;
    kode_qr: string;
    judul: string;
    pengarang: string;
    isbn: string | null;
    lokasi_rak: string | null;
    jenis_koleksi: JenisKoleksi;
    jenis_label: string;
};

export type KoleksiAdminFilters = {
    q: string;
    jenis: string;
    ketersediaan: string;
};

export type KoleksiAdminPagination = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type KoleksiAdminRingkasan = {
    total: number;
    siap_pinjam: number;
    stok_habis: number;
    total_eksemplar: number;
};
