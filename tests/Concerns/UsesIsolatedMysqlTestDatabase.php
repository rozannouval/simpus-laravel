<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

trait UsesIsolatedMysqlTestDatabase
{
    protected function activateIsolatedMysqlTestDatabase(): void
    {
        $conn = (array) config('database.connections.mysql_testing', []);
        $host = isset($conn['host']) ? (string) $conn['host'] : null;
        $database = isset($conn['database']) ? (string) $conn['database'] : null;

        TestCase::assertSafeTestingDatabaseConfig('mysql', $host, $database, false);

        config(['database.default' => 'mysql_testing']);
        DB::purge('mysql_testing');
        DB::setDefaultConnection('mysql_testing');

        $row = DB::selectOne('SELECT DATABASE() AS db');
        $activeDb = is_object($row) && isset($row->db) ? (string) $row->db : '';

        if ($activeDb !== 'simpus_test') {
            throw new RuntimeException("Expected active test database [simpus_test], got [{$activeDb}].");
        }
    }

    /**
     * @param  list<string>  $anggotaIds
     * @param  list<string>  $transaksiIds
     * @param  list<string>  $penggunaIds
     * @param  list<int>  $bukuIds
     */
    protected function cleanupSyntheticRows(
        array $anggotaIds = [],
        array $transaksiIds = [],
        array $penggunaIds = [],
        array $bukuIds = [],
    ): void {
        if ($anggotaIds !== []) {
            DB::table('audit_log')->whereIn('id_anggota', $anggotaIds)->delete();
            DB::table('waiting_list')->whereIn('id_anggota', $anggotaIds)->delete();
        }

        if ($penggunaIds !== []) {
            DB::table('audit_log')->whereIn('id_pengguna_internal', $penggunaIds)->delete();
        }

        if ($transaksiIds !== []) {
            DB::table('denda')->whereIn('id_transaksi', $transaksiIds)->delete();
            DB::table('detail_peminjaman')->whereIn('id_transaksi', $transaksiIds)->delete();
            DB::table('peminjaman')->whereIn('id_transaksi', $transaksiIds)->delete();
        }

        if ($anggotaIds !== []) {
            $memberTx = DB::table('peminjaman')->whereIn('id_anggota', $anggotaIds)->pluck('id_transaksi')->all();
            if ($memberTx !== []) {
                DB::table('denda')->whereIn('id_transaksi', $memberTx)->delete();
                DB::table('detail_peminjaman')->whereIn('id_transaksi', $memberTx)->delete();
                DB::table('peminjaman')->whereIn('id_transaksi', $memberTx)->delete();
            }
            DB::table('anggota')->whereIn('id_anggota', $anggotaIds)->delete();
        }

        if ($bukuIds !== []) {
            DB::table('waiting_list')->whereIn('id_buku', $bukuIds)->delete();
            DB::table('detail_peminjaman')->whereIn('id_buku', $bukuIds)->delete();
            DB::table('eksemplar')->whereIn('id_buku', $bukuIds)->delete();
            DB::table('koleksi')->whereIn('id_buku', $bukuIds)->delete();
        }

        if ($penggunaIds !== []) {
            DB::table('pengguna_internal')->whereIn('id_pengguna', $penggunaIds)->delete();
        }
    }
}
