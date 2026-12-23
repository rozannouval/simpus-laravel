import type { JenisAnggota, UserRole } from './auth';

export type PerubahanBidang = {
    bidang: string;
    lama: string;
    baru: string;
};

export type BarisPratinjauValid = {
    row_number: number;
    kategori: 'baru' | 'berubah' | 'tetap';
    nim_nip: string;
    nama_lengkap: string;
    email: string;
    no_telepon: string;
    jenis_anggota: JenisAnggota;
    jurusan_prodi: string;
    role: UserRole;
    status_aktif: boolean;
    perubahan: PerubahanBidang[];
};

export type BarisBermasalah = {
    row_number: number;
    nim_nip_mentah: string;
    email_mentah: string;
    alasan: string[];
};

export type RingkasanImpor = {
    baru: number;
    berubah: number;
    tetap: number;
    bermasalah: number;
    total: number;
};

export type PratinjauImpor = {
    token: string;
    nama_file: string;
    format: string;
    dibuat_pada: string;
    kedaluwarsa_pada: string;
    kesalahan_file: string[];
    ringkasan: RingkasanImpor;
    baru: BarisPratinjauValid[];
    berubah: BarisPratinjauValid[];
    tetap: BarisPratinjauValid[];
    bermasalah: BarisBermasalah[];
    bisa_konfirmasi: boolean;
};

export type HasilImpor = {
    referensi: string;
    waktu: string;
    status_simpan: string;
    pesan: string;
    ringkasan: RingkasanImpor;
};
