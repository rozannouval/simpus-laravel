export type UserPermissions = {
    can_borrow: boolean;
    is_staff: boolean;
};

export type User = {
    id_anggota: string;
    nim_nip: string;
    nama_lengkap: string;
    jenis_anggota: 'mahasiswa' | 'dosen';
    status_aktif: boolean;
    permissions: UserPermissions;
};

export type InternalPermissions = {
    can_import_anggota: boolean;
    is_read_only: boolean;
};

export type InternalUser = {
    id_pengguna: string;
    nip: string;
    nama_lengkap: string;
    role: 'petugas' | 'pimpinan';
    status_aktif: boolean;
    permissions: InternalPermissions;
};

export type Auth = {
    user: User | null;
    internal: InternalUser | null;
};

export type ProfilAnggota = {
    id_anggota: string;
    nim_nip: string;
    nama_lengkap: string;
    email: string | null;
    no_telepon: string | null;
    jenis_anggota: 'mahasiswa' | 'dosen';
    jurusan_prodi: string | null;
    status_aktif: boolean;
    tanggal_daftar: string | null;
};
