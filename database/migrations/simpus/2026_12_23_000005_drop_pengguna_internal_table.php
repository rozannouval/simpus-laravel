<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pengguna_internal')) {
            return;
        }

        // Safety guard: refuse to drop if any foreign key still references pengguna_internal.
        $database = DB::getDatabaseName();
        $referencingFks = DB::select(
            'SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ?
               AND REFERENCED_TABLE_NAME = ?',
            [$database, 'pengguna_internal'],
        );

        if ($referencingFks !== []) {
            throw new RuntimeException(
                'Gagal menghapus tabel pengguna_internal: masih terdapat foreign key yang merujuk ke tabel tersebut.',
            );
        }

        Schema::dropIfExists('pengguna_internal');
    }

    public function down(): void
    {
        if (Schema::hasTable('pengguna_internal')) {
            return;
        }

        DB::statement(<<<'SQL'
CREATE TABLE pengguna_internal (
    id_pengguna VARCHAR(20) PRIMARY KEY,
    nip VARCHAR(20) UNIQUE NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    no_telepon VARCHAR(15),
    role ENUM('petugas','pimpinan') NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    status_aktif BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB
SQL);
    }
};
