export type JenisKoleksi =
    | 'buku_komputer'
    | 'buku_umum'
    | 'majalah'
    | 'jurnal'
    | 'referensi'
    | 'buku_digital';

export type KoleksiItem = {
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
    lokasi_rak: string | null;
    sinopsis: string | null;
    cover_image: string | null;
};

export type KatalogFilters = {
    q: string;
    jenis: string;
    tersedia: boolean;
};

export type KatalogPagination = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type JenisOption = {
    value: JenisKoleksi;
    label: string;
};
