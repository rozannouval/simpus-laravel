<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
});

test('simpus_test has exact eight InnoDB unified tables and zero starter or legacy tables', function () {
    $rows = DB::select(
        'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME',
        ['simpus_test'],
    );

    $tables = array_map(static fn (object $r): string => (string) $r->TABLE_NAME, $rows);
    $engines = array_unique(array_map(static fn (object $r): string => (string) $r->ENGINE, $rows));

    $expected = [
        'anggota',
        'audit_log',
        'denda',
        'detail_peminjaman',
        'eksemplar',
        'koleksi',
        'migrations',
        'peminjaman',
        'waiting_list',
    ];

    expect($tables)->toBe($expected)
        ->and($engines)->toBe(['InnoDB']);

    foreach (['pengguna_internal', 'users', 'passkeys', 'cache', 'jobs', 'sessions', 'password_reset_tokens'] as $disallowed) {
        expect($tables)->not->toContain($disallowed);
    }
});

test('schema defaults, CHECK constraints, composite FK, and rollback work on MySQL 8', function () {
    $anggotaId = 'T03-ANG-01';
    $stafId = 'T03-STF-01';
    $txId = 'T03-TX-01';
    $bukuIds = [];

    try {
        // Default values on unified anggota
        DB::table('anggota')->insert([
            'id_anggota' => $anggotaId,
            'nim_nip' => 'T030001',
            'nama_lengkap' => 'Anggota T03',
            'email' => 't03@example.invalid',
            'jenis_anggota' => 'mahasiswa',
        ]);
        $anggota = DB::table('anggota')->where('id_anggota', $anggotaId)->first();
        expect($anggota)->not->toBeNull()
            ->and((int) $anggota->status_aktif)->toBe(1)
            ->and($anggota->role)->toBe('anggota')
            ->and($anggota->tanggal_daftar)->toBe(date('Y-m-d'));

        // Pegawai + petugas stored in unified anggota table
        DB::table('anggota')->insert([
            'id_anggota' => $stafId,
            'nim_nip' => 'T03STF1',
            'nama_lengkap' => 'Staf T03',
            'email' => 'staf-t03@example.invalid',
            'jenis_anggota' => 'pegawai',
            'role' => 'petugas',
            'status_aktif' => false,
            'password_hash' => 'hash-uji-t03',
        ]);
        $staf = DB::table('anggota')->where('id_anggota', $stafId)->first();
        expect($staf->jenis_anggota)->toBe('pegawai')
            ->and($staf->role)->toBe('petugas')
            ->and((int) $staf->status_aktif)->toBe(0);

        // Verify re-pointed FKs reference anggota(id_anggota)
        $repointedFks = DB::select(
            "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = 'simpus_test'
               AND (
                   (TABLE_NAME = 'peminjaman' AND COLUMN_NAME = 'petugas_id')
                   OR (TABLE_NAME = 'detail_peminjaman' AND COLUMN_NAME = 'petugas_kembali_id')
                   OR (TABLE_NAME = 'audit_log' AND COLUMN_NAME = 'id_pengguna_internal')
               )
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        );
        expect($repointedFks)->toHaveCount(3);
        foreach ($repointedFks as $fk) {
            expect($fk->REFERENCED_TABLE_NAME)->toBe('anggota')
                ->and($fk->REFERENCED_COLUMN_NAME)->toBe('id_anggota');
        }

        DB::table('peminjaman')->insert([
            'id_transaksi' => $txId,
            'id_anggota' => $anggotaId,
            'petugas_id' => $stafId,
            'tanggal_pinjam' => '2026-03-01',
            'tanggal_kembali_rencana' => '2026-03-08',
            'metode_deteksi' => 'manual',
        ]);
        $tx = DB::table('peminjaman')->where('id_transaksi', $txId)->first();
        expect($tx->status_denda)->toBe('tidak_ada_denda');

        // CHECK constraint ck_stok
        expect(fn () => DB::table('koleksi')->insert([
            'judul' => 'Stok Tidak Valid',
            'jenis_koleksi' => 'buku_komputer',
            'jumlah_eksemplar' => 1,
            'tersedia' => 2,
        ]))->toThrow(QueryException::class);

        expect(fn () => DB::table('koleksi')->insert([
            'judul' => 'Stok Negatif',
            'jenis_koleksi' => 'buku_komputer',
            'jumlah_eksemplar' => 1,
            'tersedia' => -1,
        ]))->toThrow(QueryException::class);

        // CHECK constraint ck_nominal
        expect(fn () => DB::table('denda')->insert([
            'id_transaksi' => $txId,
            'jumlah_hari_terlambat' => 1,
            'nominal_denda' => -1000,
        ]))->toThrow(QueryException::class);

        // Composite FK (id_buku, id_eksemplar)
        $bukuA = (int) DB::table('koleksi')->insertGetId([
            'judul' => 'Buku A T03',
            'jenis_koleksi' => 'buku_komputer',
            'jumlah_eksemplar' => 1,
            'tersedia' => 1,
        ]);
        $bukuB = (int) DB::table('koleksi')->insertGetId([
            'judul' => 'Buku B T03',
            'jenis_koleksi' => 'buku_umum',
            'jumlah_eksemplar' => 1,
            'tersedia' => 1,
        ]);
        $bukuIds = [$bukuA, $bukuB];

        $eksemplarB = (int) DB::table('eksemplar')->insertGetId([
            'id_buku' => $bukuB,
            'kode_inventaris' => 'INV-T03-B1',
        ]);

        expect(fn () => DB::table('detail_peminjaman')->insert([
            'id_transaksi' => $txId,
            'id_buku' => $bukuA,
            'id_eksemplar' => $eksemplarB,
        ]))->toThrow(QueryException::class);

        // Rollback verification
        $rollbackId = 'T03-ANG-RB';
        DB::beginTransaction();
        DB::table('anggota')->insert([
            'id_anggota' => $rollbackId,
            'nim_nip' => 'T03RB01',
            'nama_lengkap' => 'Rollback Test',
            'email' => 'rb-t03@example.invalid',
            'jenis_anggota' => 'mahasiswa',
        ]);
        DB::rollBack();

        expect(DB::table('anggota')->where('id_anggota', $rollbackId)->exists())->toBeFalse();
    } finally {
        $this->cleanupSyntheticRows(
            anggotaIds: [$anggotaId],
            transaksiIds: [$txId],
            penggunaIds: [$stafId],
            bukuIds: $bukuIds,
        );
    }
});
