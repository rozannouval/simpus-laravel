<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
CREATE TABLE koleksi (
    id_buku INT AUTO_INCREMENT PRIMARY KEY,
    isbn VARCHAR(20),
    judul VARCHAR(200) NOT NULL,
    pengarang VARCHAR(100),
    penerbit VARCHAR(100),
    tahun_terbit YEAR,
    jenis_koleksi ENUM('buku_komputer','buku_umum','majalah','jurnal','referensi','buku_digital') NOT NULL,
    kategori VARCHAR(50),
    jumlah_eksemplar INT NOT NULL DEFAULT 1,
    tersedia INT NOT NULL DEFAULT 1,
    lokasi_rak VARCHAR(20),
    sinopsis TEXT,
    cover_image VARCHAR(255),
    rfid_tag_id VARCHAR(50) UNIQUE,
    digital_file_path VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ck_stok CHECK (jumlah_eksemplar >= 0 AND tersedia BETWEEN 0 AND jumlah_eksemplar)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        DB::statement(<<<'SQL'
CREATE TABLE eksemplar (
    id_eksemplar INT AUTO_INCREMENT PRIMARY KEY,
    id_buku INT NOT NULL,
    kode_inventaris VARCHAR(50) UNIQUE NOT NULL,
    kondisi ENUM('baik','rusak_ringan','rusak_berat') NOT NULL DEFAULT 'baik',
    status ENUM('tersedia','dipinjam','perbaikan','hilang') NOT NULL DEFAULT 'tersedia',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_judul_salinan (id_buku, id_eksemplar),
    FOREIGN KEY (id_buku) REFERENCES koleksi(id_buku)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS eksemplar');
        DB::statement('DROP TABLE IF EXISTS koleksi');
    }
};
