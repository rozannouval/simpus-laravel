<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\PenggunaInternal;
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

test('all nine Jalur B models map table, primary key, incrementing, key type, and timestamps accurately', function () {
    $expected = [
        [Anggota::class, 'anggota', 'id_anggota', false, 'string', true, null],
        [PenggunaInternal::class, 'pengguna_internal', 'id_pengguna', false, 'string', true, 'updated_at'],
        [Koleksi::class, 'koleksi', 'id_buku', true, 'int', true, null],
        [Eksemplar::class, 'eksemplar', 'id_eksemplar', true, 'int', true, 'updated_at'],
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

test('anggota auth contract hides password_hash, supports pegawai and role helpers, and disables remember token column', function () {
    $anggota = new Anggota([
        'id_anggota' => 'ANG001',
        'nim_nip' => '001234',
        'nama_lengkap' => 'Ayu Laras',
        'jenis_anggota' => 'mahasiswa',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => 'rahasia-uji',
    ]);

    expect($anggota->getAuthPasswordName())->toBe('password_hash')
        ->and($anggota->getRememberTokenName())->toBe('')
        ->and($anggota->getHidden())->toContain('password_hash')
        ->and($anggota->toArray())->not->toHaveKey('password_hash')
        ->and($anggota->isAktif())->toBeTrue()
        ->and($anggota->isMahasiswa())->toBeTrue()
        ->and($anggota->isDosen())->toBeFalse()
        ->and($anggota->isPegawai())->toBeFalse()
        ->and($anggota->isAnggotaBiasa())->toBeTrue()
        ->and($anggota->isInternal())->toBeFalse()
        ->and($anggota->bolehMeminjam())->toBeTrue();

    $dosenPimpinan = new Anggota([
        'id_anggota' => 'DSN001',
        'nim_nip' => '19880102',
        'nama_lengkap' => 'Dr. Dosen Pimpinan',
        'email' => 'dosen-pmp@example.invalid',
        'jenis_anggota' => 'dosen',
        'role' => 'pimpinan',
        'status_aktif' => true,
        'password_hash' => 'rahasia-dsn',
    ]);

    expect($dosenPimpinan->isDosen())->toBeTrue()
        ->and($dosenPimpinan->isPimpinan())->toBeTrue()
        ->and($dosenPimpinan->isInternal())->toBeTrue()
        ->and($dosenPimpinan->bolehMeminjam())->toBeTrue();

    $pegawaiPetugas = new Anggota([
        'id_anggota' => 'STF001',
        'nim_nip' => '19880101',
        'nama_lengkap' => 'Petugas Uji',
        'email' => 'petugas@example.invalid',
        'jenis_anggota' => 'pegawai',
        'role' => 'petugas',
        'status_aktif' => true,
        'password_hash' => 'rahasia-staf',
    ]);

    expect($pegawaiPetugas->isPegawai())->toBeTrue()
        ->and($pegawaiPetugas->isPetugas())->toBeTrue()
        ->and($pegawaiPetugas->isPimpinan())->toBeFalse()
        ->and($pegawaiPetugas->isInternal())->toBeTrue()
        ->and($pegawaiPetugas->bolehMeminjam())->toBeFalse();
});

test('model relationships match unified anggota foreign and owner keys', function () {
    $anggota = new Anggota;
    $koleksi = new Koleksi;
    $eksemplar = new Eksemplar;
    $peminjaman = new Peminjaman;
    $detail = new DetailPeminjaman;
    $denda = new Denda;
    $waitlist = new WaitingList;
    $audit = new AuditLog;

    expect($anggota->peminjaman())->toBeInstanceOf(HasMany::class)
        ->and($anggota->peminjaman()->getForeignKeyName())->toBe('id_anggota')
        ->and($anggota->transaksiDilayani())->toBeInstanceOf(HasMany::class)
        ->and($anggota->transaksiDilayani()->getForeignKeyName())->toBe('petugas_id')
        ->and($anggota->detailDiperiksa())->toBeInstanceOf(HasMany::class)
        ->and($anggota->detailDiperiksa()->getForeignKeyName())->toBe('petugas_kembali_id')
        ->and($anggota->waitingList()->getForeignKeyName())->toBe('id_anggota')
        ->and($anggota->auditLogs()->getForeignKeyName())->toBe('id_anggota');

    expect($peminjaman->peminjam())->toBeInstanceOf(BelongsTo::class)
        ->and($peminjaman->peminjam()->getRelated())->toBeInstanceOf(Anggota::class)
        ->and($peminjaman->petugas())->toBeInstanceOf(BelongsTo::class)
        ->and($peminjaman->petugas()->getRelated())->toBeInstanceOf(Anggota::class)
        ->and($detail->petugasPengembalian())->toBeInstanceOf(BelongsTo::class)
        ->and($detail->petugasPengembalian()->getRelated())->toBeInstanceOf(Anggota::class)
        ->and($audit->aktor())->toBeInstanceOf(BelongsTo::class)
        ->and($audit->aktor()->getRelated())->toBeInstanceOf(Anggota::class);

    expect($koleksi->eksemplar())->toBeInstanceOf(HasMany::class)
        ->and($koleksi->eksemplar()->getForeignKeyName())->toBe('id_buku')
        ->and($koleksi->detailPeminjaman()->getForeignKeyName())->toBe('id_buku')
        ->and($koleksi->waitingList()->getForeignKeyName())->toBe('id_buku');

    expect($eksemplar->koleksi())->toBeInstanceOf(BelongsTo::class)
        ->and($eksemplar->koleksi()->getForeignKeyName())->toBe('id_buku')
        ->and($eksemplar->detailPeminjaman()->getForeignKeyName())->toBe('id_eksemplar');

    expect($peminjaman->anggota())->toBeInstanceOf(BelongsTo::class)
        ->and($peminjaman->anggota()->getForeignKeyName())->toBe('id_anggota')
        ->and($peminjaman->petugas())->toBeInstanceOf(BelongsTo::class)
        ->and($peminjaman->petugas()->getForeignKeyName())->toBe('petugas_id')
        ->and($peminjaman->detailPeminjaman()->getForeignKeyName())->toBe('id_transaksi')
        ->and($peminjaman->denda())->toBeInstanceOf(HasOne::class);

    expect($detail->peminjaman())->toBeInstanceOf(BelongsTo::class)
        ->and($detail->koleksi()->getForeignKeyName())->toBe('id_buku')
        ->and($detail->eksemplar()->getForeignKeyName())->toBe('id_eksemplar')
        ->and($detail->petugasKembali()->getForeignKeyName())->toBe('petugas_kembali_id');

    expect($denda->peminjaman())->toBeInstanceOf(BelongsTo::class)
        ->and($waitlist->koleksi()->getForeignKeyName())->toBe('id_buku')
        ->and($waitlist->anggota()->getForeignKeyName())->toBe('id_anggota')
        ->and($audit->anggota()->getForeignKeyName())->toBe('id_anggota')
        ->and($audit->penggunaInternal()->getForeignKeyName())->toBe('id_pengguna_internal');
});
