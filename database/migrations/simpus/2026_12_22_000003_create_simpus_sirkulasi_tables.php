<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE peminjaman (
    id_transaksi VARCHAR(30) PRIMARY KEY,
    id_anggota VARCHAR(20) NOT NULL,
    tanggal_pinjam DATE NOT NULL,
    tanggal_kembali_rencana DATE NOT NULL,
    tanggal_kembali_aktual DATE,
    status ENUM('dipinjam','dikembalikan','terlambat') DEFAULT 'dipinjam',
    jumlah_extend INT DEFAULT 0,
    total_denda DECIMAL(10,2) DEFAULT 0.00,
    status_denda ENUM('belum_bayar','sudah_bayar','tidak_ada_denda') NOT NULL DEFAULT 'tidak_ada_denda',
    metode_deteksi ENUM('rfid','manual','qr_code') DEFAULT 'rfid',
    petugas_id VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_anggota) REFERENCES anggota(id_anggota),
    FOREIGN KEY (petugas_id) REFERENCES pengguna_internal(id_pengguna)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE detail_peminjaman (
    id_detail INT AUTO_INCREMENT PRIMARY KEY,
    id_transaksi VARCHAR(30) NOT NULL,
    id_buku INT NOT NULL,
    kondisi_buku ENUM('baik','rusak_ringan','rusak_berat') DEFAULT 'baik',
    id_eksemplar INT NOT NULL,
    tanggal_kembali_aktual DATE,
    status_detail ENUM('dipinjam','dikembalikan','hilang') NOT NULL DEFAULT 'dipinjam',
    petugas_kembali_id VARCHAR(20),
    FOREIGN KEY (id_transaksi) REFERENCES peminjaman(id_transaksi),
    FOREIGN KEY (id_buku) REFERENCES koleksi(id_buku),
    FOREIGN KEY (id_buku, id_eksemplar) REFERENCES eksemplar(id_buku, id_eksemplar),
    FOREIGN KEY (petugas_kembali_id) REFERENCES pengguna_internal(id_pengguna)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE denda (
    id_denda INT AUTO_INCREMENT PRIMARY KEY,
    id_transaksi VARCHAR(30) NOT NULL UNIQUE,
    jumlah_hari_terlambat INT NOT NULL,
    nominal_denda DECIMAL(10,2) NOT NULL,
    tanggal_bayar DATE,
    metode_pembayaran ENUM('tunai','transfer','e_wallet'),
    status_pembayaran ENUM('belum_bayar','lunas') DEFAULT 'belum_bayar',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_transaksi) REFERENCES peminjaman(id_transaksi),
    CONSTRAINT ck_hari CHECK (jumlah_hari_terlambat >= 0),
    CONSTRAINT ck_nominal CHECK (nominal_denda >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE waiting_list (
    id_waitlist INT AUTO_INCREMENT PRIMARY KEY,
    id_buku INT NOT NULL,
    id_anggota VARCHAR(20) NOT NULL,
    tanggal_request DATE DEFAULT (CURRENT_DATE),
    status ENUM('menunggu','tersedia','dibatalkan','selesai','kedaluwarsa') DEFAULT 'menunggu',
    waktu_notifikasi DATETIME NULL,
    batas_pengambilan DATETIME NULL,
    FOREIGN KEY (id_buku) REFERENCES koleksi(id_buku),
    FOREIGN KEY (id_anggota) REFERENCES anggota(id_anggota)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE audit_log (
    id_log INT AUTO_INCREMENT PRIMARY KEY,
    id_anggota VARCHAR(20),
    aksi VARCHAR(100),
    deskripsi TEXT,
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    id_pengguna_internal VARCHAR(20),
    FOREIGN KEY (id_anggota) REFERENCES anggota(id_anggota),
    FOREIGN KEY (id_pengguna_internal) REFERENCES pengguna_internal(id_pengguna)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS audit_log');
        DB::statement('DROP TABLE IF EXISTS waiting_list');
        DB::statement('DROP TABLE IF EXISTS denda');
        DB::statement('DROP TABLE IF EXISTS detail_peminjaman');
        DB::statement('DROP TABLE IF EXISTS peminjaman');
    }
};
