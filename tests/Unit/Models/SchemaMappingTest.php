<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\WaitingList;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Tests\TestCase;

uses(TestCase::class);

test('auth guard uses eloquent anggota provider and model', function () {
    expect(config('auth.defaults.guard'))->toBe('web')
        ->and(config('auth.guards.web.provider'))->toBe('anggota')
        ->and(config('auth.providers.anggota.driver'))->toBe('eloquent')
        ->and(config('auth.providers.anggota.model'))->toBe(Anggota::class)
        ->and(config('fortify.username'))->toBe('nim_nip')
        ->and(config('fortify.lowercase_usernames'))->toBeFalse()
        ->and(config('fortify.features'))->toBe([]);
});

test('all seven models map table, primary key, incrementing, key type, and timestamps accurately', function () {
    $expected = [
        [Anggota::class, 'anggota', 'id_anggota', false, 'string', true, null],
        [Koleksi::class, 'koleksi', 'id_buku', true, 'int', true, null],
        [Peminjaman::class, 'peminjaman', 'id_transaksi', false, 'string', true, null],
        [DetailPeminjaman::class, 'detail_peminjaman', 'id_detail', true, 'int', false, null],
        [Denda::class, 'denda', 'id_denda', true, 'int', true, null],
        [WaitingList::class, 'waiting_list', 'id_waitlist', true, 'int', false, null],
        [AuditLog::class, 'audit_log', 'id_log', true, 'int', false, null],
    ];

    foreach ($expected as [$class, $table, $pk, $incrementing, $keyType, $usesTimestamps, $updatedAt]) {
        $model = new $class;

        expect($model->getTable())->toBe($table)
            ->and($model->getKeyName())->toBe($pk)
            ->and($model->getIncrementing())->toBe($incrementing)
            ->and($model->getKeyType())->toBe($keyType)
            ->and($model->usesTimestamps())->toBe($usesTimestamps);

        if ($usesTimestamps) {
            expect($model->getUpdatedAtColumn())->toBe($updatedAt);
        }
    }
});

test('anggota auth contract hides password_hash and disables remember token column', function () {
    $anggota = new Anggota([
        'id_anggota' => 'ANG001',
        'nim_nip' => '001234',
        'nama_lengkap' => 'Ayu Laras',
        'jenis_anggota' => 'mahasiswa',
        'status_aktif' => true,
        'password_hash' => 'rahasia-uji',
    ]);

    expect($anggota->getAuthPasswordName())->toBe('password_hash')
        ->and($anggota->getRememberTokenName())->toBe('')
        ->and($anggota->getHidden())->toContain('password_hash')
        ->and($anggota->toArray())->not->toHaveKey('password_hash')
        ->and($anggota->isAktif())->toBeTrue()
        ->and($anggota->isMahasiswa())->toBeTrue()
        ->and($anggota->isDosen())->toBeFalse();
});

test('model relationships match BAB IV foreign and owner keys', function () {
    $anggota = new Anggota;
    $koleksi = new Koleksi;
    $peminjaman = new Peminjaman;
    $detail = new DetailPeminjaman;
    $denda = new Denda;
    $waitlist = new WaitingList;
    $audit = new AuditLog;

    $anggotaPinjam = $anggota->peminjaman();
    expect($anggotaPinjam)->toBeInstanceOf(HasMany::class)
        ->and($anggotaPinjam->getForeignKeyName())->toBe('id_anggota')
        ->and($anggotaPinjam->getLocalKeyName())->toBe('id_anggota');

    $anggotaWait = $anggota->waitingList();
    expect($anggotaWait)->toBeInstanceOf(HasMany::class)
        ->and($anggotaWait->getForeignKeyName())->toBe('id_anggota')
        ->and($anggotaWait->getLocalKeyName())->toBe('id_anggota');

    $anggotaAudit = $anggota->auditLogs();
    expect($anggotaAudit)->toBeInstanceOf(HasMany::class)
        ->and($anggotaAudit->getForeignKeyName())->toBe('id_anggota')
        ->and($anggotaAudit->getLocalKeyName())->toBe('id_anggota');

    $koleksiDetail = $koleksi->detailPeminjaman();
    expect($koleksiDetail)->toBeInstanceOf(HasMany::class)
        ->and($koleksiDetail->getForeignKeyName())->toBe('id_buku')
        ->and($koleksiDetail->getLocalKeyName())->toBe('id_buku');

    $koleksiWait = $koleksi->waitingList();
    expect($koleksiWait)->toBeInstanceOf(HasMany::class)
        ->and($koleksiWait->getForeignKeyName())->toBe('id_buku')
        ->and($koleksiWait->getLocalKeyName())->toBe('id_buku');

    $pinjamAnggota = $peminjaman->anggota();
    expect($pinjamAnggota)->toBeInstanceOf(BelongsTo::class)
        ->and($pinjamAnggota->getForeignKeyName())->toBe('id_anggota')
        ->and($pinjamAnggota->getOwnerKeyName())->toBe('id_anggota');

    $pinjamDetail = $peminjaman->detailPeminjaman();
    expect($pinjamDetail)->toBeInstanceOf(HasMany::class)
        ->and($pinjamDetail->getForeignKeyName())->toBe('id_transaksi')
        ->and($pinjamDetail->getLocalKeyName())->toBe('id_transaksi');

    $pinjamDenda = $peminjaman->denda();
    expect($pinjamDenda)->toBeInstanceOf(HasOne::class)
        ->and($pinjamDenda->getForeignKeyName())->toBe('id_transaksi')
        ->and($pinjamDenda->getLocalKeyName())->toBe('id_transaksi');

    $detailPinjam = $detail->peminjaman();
    expect($detailPinjam)->toBeInstanceOf(BelongsTo::class)
        ->and($detailPinjam->getForeignKeyName())->toBe('id_transaksi')
        ->and($detailPinjam->getOwnerKeyName())->toBe('id_transaksi');

    $detailKoleksi = $detail->koleksi();
    expect($detailKoleksi)->toBeInstanceOf(BelongsTo::class)
        ->and($detailKoleksi->getForeignKeyName())->toBe('id_buku')
        ->and($detailKoleksi->getOwnerKeyName())->toBe('id_buku');

    $dendaPinjam = $denda->peminjaman();
    expect($dendaPinjam)->toBeInstanceOf(BelongsTo::class)
        ->and($dendaPinjam->getForeignKeyName())->toBe('id_transaksi')
        ->and($dendaPinjam->getOwnerKeyName())->toBe('id_transaksi');

    $waitKoleksi = $waitlist->koleksi();
    expect($waitKoleksi)->toBeInstanceOf(BelongsTo::class)
        ->and($waitKoleksi->getForeignKeyName())->toBe('id_buku')
        ->and($waitKoleksi->getOwnerKeyName())->toBe('id_buku');

    $waitAnggota = $waitlist->anggota();
    expect($waitAnggota)->toBeInstanceOf(BelongsTo::class)
        ->and($waitAnggota->getForeignKeyName())->toBe('id_anggota')
        ->and($waitAnggota->getOwnerKeyName())->toBe('id_anggota');

    $auditAnggota = $audit->anggota();
    expect($auditAnggota)->toBeInstanceOf(BelongsTo::class)
        ->and($auditAnggota->getForeignKeyName())->toBe('id_anggota')
        ->and($auditAnggota->getOwnerKeyName())->toBe('id_anggota');
});
