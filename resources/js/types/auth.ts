export type JenisAnggota = 'mahasiswa' | 'dosen' | 'pegawai';

export type UserRole = 'anggota' | 'petugas' | 'pimpinan';

export type UserPermissions = {
    can_borrow: boolean;
    is_staff: boolean;
    is_petugas: boolean;
    is_pimpinan: boolean;
    is_internal: boolean;
    can_import_anggota: boolean;
    is_read_only: boolean;
};

export type User = {
    id_anggota: string;
    nim_nip: string;
    nama_lengkap: string;
    jenis_anggota: JenisAnggota;
    role: UserRole;
    status_aktif: boolean;
    permissions: UserPermissions;
};

export type Auth = {
    user: User | null;
};

export type ProfilAnggota = {
    id_anggota: string;
    nim_nip: string;
    nama_lengkap: string;
    email: string | null;
    no_telepon: string | null;
    jenis_anggota: JenisAnggota;
    role: UserRole;
    jurusan_prodi: string | null;
    status_aktif: boolean;
    tanggal_daftar: string | null;
};
