<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('anggota')) {
            return;
        }

        // 1. EXPAND: update jenis_anggota enum and add role column on anggota
        DB::statement(
            "ALTER TABLE anggota MODIFY COLUMN jenis_anggota ENUM('mahasiswa','dosen','pegawai') NOT NULL"
        );

        if (! Schema::hasColumn('anggota', 'role')) {
            DB::statement(
                "ALTER TABLE anggota ADD COLUMN role ENUM('anggota','petugas','pimpinan') NOT NULL DEFAULT 'anggota' AFTER jurusan_prodi"
            );
        }

        // 2. MIGRATE: copy non-conflicting pengguna_internal records into anggota
        //    (pengguna_internal table is preserved for rollback until formal dosen approval)
        if (Schema::hasTable('pengguna_internal')) {
            $internalRows = DB::table('pengguna_internal')->orderBy('id_pengguna')->get();

            $conflicts = [];
            foreach ($internalRows as $row) {
                $sameId = DB::table('anggota')->where('id_anggota', $row->id_pengguna)->first();
                if ($sameId !== null) {
                    if ($sameId->nim_nip !== $row->nip) {
                        $conflicts[] = "Konflik ID '{$row->id_pengguna}': nim_nip anggota ({$sameId->nim_nip}) != nip internal ({$row->nip}).";
                    }

                    continue;
                }

                $sameNip = DB::table('anggota')->where('nim_nip', $row->nip)->first();
                if ($sameNip !== null) {
                    $conflicts[] = "Konflik NIM/NIP '{$row->nip}': sudah dipakai anggota '{$sameNip->id_anggota}' (internal '{$row->id_pengguna}').";
                }

                if ($row->email !== null && $row->email !== '') {
                    $sameEmail = DB::table('anggota')->where('email', $row->email)->first();
                    if ($sameEmail !== null) {
                        $conflicts[] = "Konflik email '{$row->email}': sudah dipakai anggota '{$sameEmail->id_anggota}' (internal '{$row->id_pengguna}').";
                    }
                }
            }

            if ($conflicts !== []) {
                throw new RuntimeException(
                    "Migrasi penyatuan anggota dihentikan karena konflik identitas ambigu:\n- ".implode("\n- ", $conflicts)
                );
            }

            foreach ($internalRows as $row) {
                $exists = DB::table('anggota')->where('id_anggota', $row->id_pengguna)->exists();
                if ($exists) {
                    continue;
                }

                DB::table('anggota')->insert([
                    'id_anggota' => $row->id_pengguna,
                    'nim_nip' => $row->nip,
                    'nama_lengkap' => $row->nama_lengkap,
                    'email' => $row->email,
                    'no_telepon' => $row->no_telepon,
                    'jenis_anggota' => 'pegawai',
                    'jurusan_prodi' => null,
                    'role' => $row->role,
                    'status_aktif' => (bool) $row->status_aktif,
                    'password_hash' => $row->password_hash,
                    'created_at' => $row->created_at,
                ]);
            }

            if (Schema::hasTable('audit_log') && Schema::hasColumn('audit_log', 'id_pengguna_internal')) {
                DB::statement(
                    'UPDATE audit_log SET id_anggota = id_pengguna_internal WHERE id_anggota IS NULL AND id_pengguna_internal IS NOT NULL'
                );
            }
        }

        // 3. RE-POINT FOREIGN KEYS from pengguna_internal(id_pengguna) to anggota(id_anggota)
        $this->repointForeignKey('peminjaman', 'petugas_id', 'pengguna_internal', 'anggota', 'id_anggota', 'fk_peminjaman_petugas_anggota');
        $this->repointForeignKey('detail_peminjaman', 'petugas_kembali_id', 'pengguna_internal', 'anggota', 'id_anggota', 'fk_detail_petugas_kembali_anggota');
        $this->repointForeignKey('audit_log', 'id_pengguna_internal', 'pengguna_internal', 'anggota', 'id_anggota', 'fk_audit_aktor_anggota');
    }

    public function down(): void
    {
        if (! Schema::hasTable('anggota')) {
            return;
        }

        // Safety guard: refuse destructive rollback if pegawai rows or unmapped staff actors exist
        $pegawaiCount = DB::table('anggota')->where('jenis_anggota', 'pegawai')->count();
        if (Schema::hasTable('pengguna_internal')) {
            $internalIds = DB::table('pengguna_internal')->pluck('id_pengguna')->all();
            $extraPegawai = DB::table('anggota')
                ->where('jenis_anggota', 'pegawai')
                ->when($internalIds !== [], static fn ($q) => $q->whereNotIn('id_anggota', $internalIds))
                ->count();

            if ($extraPegawai > 0) {
                throw new RuntimeException('Rollback dibatalkan: terdapat akun pegawai baru di tabel anggota yang tidak ada di pengguna_internal.');
            }

            $this->repointForeignKey('peminjaman', 'petugas_id', 'anggota', 'pengguna_internal', 'id_pengguna', 'peminjaman_ibfk_2');
            $this->repointForeignKey('detail_peminjaman', 'petugas_kembali_id', 'anggota', 'pengguna_internal', 'id_pengguna', 'detail_peminjaman_ibfk_4');
            $this->repointForeignKey('audit_log', 'id_pengguna_internal', 'anggota', 'pengguna_internal', 'id_pengguna', 'audit_log_ibfk_2');

            if (Schema::hasTable('audit_log') && Schema::hasColumn('audit_log', 'id_pengguna_internal')) {
                DB::statement(
                    'UPDATE audit_log SET id_anggota = NULL WHERE id_anggota = id_pengguna_internal AND id_pengguna_internal IS NOT NULL'
                );
            }

            if ($internalIds !== []) {
                $referencedLoans = Schema::hasTable('peminjaman')
                    ? DB::table('peminjaman')->whereIn('id_anggota', $internalIds)->count()
                    : 0;
                $referencedWaitlist = Schema::hasTable('waiting_list')
                    ? DB::table('waiting_list')->whereIn('id_anggota', $internalIds)->count()
                    : 0;

                if ($referencedLoans === 0 && $referencedWaitlist === 0) {
                    DB::table('anggota')->whereIn('id_anggota', $internalIds)->delete();
                } else {
                    throw new RuntimeException('Rollback dibatalkan: akun pegawai sudah memiliki histori peminjaman atau waiting_list.');
                }
            }
        } elseif ($pegawaiCount > 0) {
            throw new RuntimeException('Rollback dibatalkan: tabel pengguna_internal tidak ditemukan sementara masih ada data pegawai.');
        }

        if (Schema::hasColumn('anggota', 'role')) {
            DB::statement('ALTER TABLE anggota DROP COLUMN role');
        }

        DB::statement(
            "ALTER TABLE anggota MODIFY COLUMN jenis_anggota ENUM('mahasiswa','dosen') NOT NULL"
        );
    }

    private function repointForeignKey(
        string $table,
        string $column,
        string $oldReferencedTable,
        string $newReferencedTable,
        string $newReferencedColumn,
        string $newConstraintName,
    ): void {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column) || ! Schema::hasTable($newReferencedTable)) {
            return;
        }

        $existingFks = DB::select(
            'SELECT CONSTRAINT_NAME, REFERENCED_TABLE_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $column],
        );

        $alreadyPointing = false;
        foreach ($existingFks as $fk) {
            $constraintName = (string) $fk->CONSTRAINT_NAME;
            $refTable = (string) $fk->REFERENCED_TABLE_NAME;

            if ($refTable === $newReferencedTable) {
                $alreadyPointing = true;

                continue;
            }

            if ($refTable === $oldReferencedTable) {
                DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraintName}`");
            }
        }

        if (! $alreadyPointing) {
            DB::statement(
                "ALTER TABLE `{$table}` ADD CONSTRAINT `{$newConstraintName}` FOREIGN KEY (`{$column}`) REFERENCES `{$newReferencedTable}`(`{$newReferencedColumn}`)"
            );
        }
    }
};
