<?php

use App\Domain\Impor\ImporAnggotaParser;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Services\Impor\KonfirmasiDuplikatException;
use App\Services\Impor\PratinjauUsangException;
use App\Services\Impor\SinkronisasiAnggotaService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

function makeTempCsvFile(string $content): string
{
    $base = tempnam(sys_get_temp_dir(), 'simpus_t10_');
    $path = $base.'.csv';
    @unlink($base);
    file_put_contents($path, $content);

    return $path;
}

function cleanupT10Rows(): void
{
    DB::table('audit_log')->whereIn('aksi', ['impor_anggota'])->delete();
    DB::table('anggota')->whereIn('nim_nip', ['001234', '008765', '009911', '007722'])->delete();
}

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    cleanupT10Rows();
    Cache::flush();
});

afterEach(function () {
    cleanupT10Rows();
});

test('U16 imports leading-zero NIM/NIP, blocks duplicate email, and new accounts cannot login without activation', function () {
    $parser = new ImporAnggotaParser;
    $service = new SinkronisasiAnggotaService;

    // 1. Duplikat email dalam berkas
    $dupPath = makeTempCsvFile(implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '001234,Ayu Laras,sama@example.invalid,081200000001,Mahasiswa,Sistem Informasi',
        '008765,Arif Raka,sama@example.invalid,081200000002,Dosen,Teknik Informatika',
    ]));
    try {
        $parsedDup = $parser->parse($dupPath, 'csv');
        expect($parsedDup->barisBermasalah)->toHaveCount(2);
    } finally {
        @unlink($dupPath);
    }

    // 2. Impor valid dua akun
    $validPath = makeTempCsvFile(implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '001234,Ayu Laras,ayu-t10@example.invalid,081200000001,Mahasiswa,Sistem Informasi',
        '008765,Arif Raka,arif-t10@example.invalid,081200000002,Dosen,Teknik Informatika',
    ]));
    try {
        $parsed = $parser->parse($validPath, 'csv');
        $preview = $service->buatPratinjauDariDb($parsed);
        $state = [
            'token' => 't10-token-u16',
            'kesalahan_file' => $parsed->kesalahanFile,
            ...$preview,
        ];

        $hasil = $service->konfirmasi($state, null, '127.0.0.1');
        expect($hasil['ringkasan']['baru'])->toBe(2)
            ->and($hasil['ringkasan']['total'])->toBe(2);

        $ayu = Anggota::query()->where('nim_nip', '001234')->firstOrFail();
        $arif = Anggota::query()->where('nim_nip', '008765')->firstOrFail();

        expect($ayu->nim_nip)->toBe('001234')
            ->and($ayu->no_telepon)->toBe('081200000001')
            ->and($ayu->password_hash)->toBeNull()
            ->and($arif->nim_nip)->toBe('008765')
            ->and($arif->jenis_anggota)->toBe('dosen');

        // Akun tanpa kata sandi wajib ditolak saat login
        $this->from('/login')
            ->post('/login', ['nim_nip' => '001234', 'password' => 'apapun'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('nim_nip');
        $this->assertGuest();

        expect(AuditLog::query()->where('aksi', 'impor_anggota')->count())->toBe(1);
    } finally {
        @unlink($validPath);
    }
});

test('U22 re-import gives tetap, prodi update preserves id_anggota, password_hash, and tanggal_daftar', function () {
    $parser = new ImporAnggotaParser;
    $service = new SinkronisasiAnggotaService;

    // Seed awal 2 akun dengan hash dan tanggal daftar tertentu
    $initialHash = Hash::make('SandiLama#2026');
    Anggota::query()->create([
        'id_anggota' => 'ANG-T10-KEEP1',
        'nim_nip' => '001234',
        'nama_lengkap' => 'Ayu Laras',
        'email' => 'ayu-t10@example.invalid',
        'no_telepon' => '081200000001',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => true,
        'tanggal_daftar' => '2025-08-01',
        'password_hash' => $initialHash,
    ]);
    Anggota::query()->create([
        'id_anggota' => 'ANG-T10-KEEP2',
        'nim_nip' => '008765',
        'nama_lengkap' => 'Arif Raka',
        'email' => 'arif-t10@example.invalid',
        'no_telepon' => '081200000002',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'status_aktif' => true,
        'tanggal_daftar' => '2024-09-10',
        'password_hash' => $initialHash,
    ]);

    // Ulangi file identik -> 2 tetap
    $samePath = makeTempCsvFile(implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '001234,Ayu Laras,ayu-t10@example.invalid,081200000001,Mahasiswa,Sistem Informasi',
        '008765,Arif Raka,arif-t10@example.invalid,081200000002,Dosen,Teknik Informatika',
    ]));
    try {
        $parsedSame = $parser->parse($samePath, 'csv');
        $previewSame = $service->buatPratinjauDariDb($parsedSame);
        expect($previewSame['ringkasan']['tetap'])->toBe(2)
            ->and($previewSame['ringkasan']['berubah'])->toBe(0);
    } finally {
        @unlink($samePath);
    }

    // Ubah satu prodi -> 1 berubah, 1 tetap
    $updatePath = makeTempCsvFile(implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '001234,Ayu Laras,ayu-t10@example.invalid,081200000001,Mahasiswa,Teknik Informatika',
        '008765,Arif Raka,arif-t10@example.invalid,081200000002,Dosen,Teknik Informatika',
    ]));
    try {
        $parsedUpd = $parser->parse($updatePath, 'csv');
        $previewUpd = $service->buatPratinjauDariDb($parsedUpd);
        expect($previewUpd['ringkasan']['berubah'])->toBe(1)
            ->and($previewUpd['ringkasan']['tetap'])->toBe(1);

        $service->konfirmasi([
            'token' => 't10-token-u22',
            'kesalahan_file' => [],
            ...$previewUpd,
        ]);

        $ayu = Anggota::query()->where('nim_nip', '001234')->firstOrFail();
        expect($ayu->id_anggota)->toBe('ANG-T10-KEEP1')
            ->and($ayu->jurusan_prodi)->toBe('Teknik Informatika')
            ->and($ayu->tanggal_daftar?->toDateString())->toBe('2025-08-01')
            ->and(Hash::check('SandiLama#2026', (string) $ayu->password_hash))->toBeTrue();
    } finally {
        @unlink($updatePath);
    }
});

test('U23 rejects duplicate confirm token, stale snapshot, and rolls back failed batch completely', function () {
    $parser = new ImporAnggotaParser;
    $service = new SinkronisasiAnggotaService;

    // 1. Rollback bila gagal di tengah transaksi
    $rbPath = makeTempCsvFile(implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '009911,Rollback Satu,rb1-t10@example.invalid,081200000011,Mahasiswa,Sistem Informasi',
    ]));
    try {
        $parsedRb = $parser->parse($rbPath, 'csv');
        $previewRb = $service->buatPratinjauDariDb($parsedRb);

        expect(fn () => $service->konfirmasi(
            ['token' => 't10-token-rb', 'kesalahan_file' => [], ...$previewRb],
            null,
            '127.0.0.1',
            static function (): void {
                throw new RuntimeException('Simulasi gagal tengah transaksi');
            },
        ))->toThrow(RuntimeException::class, 'Simulasi gagal tengah transaksi');

        expect(Anggota::query()->where('nim_nip', '009911')->exists())->toBeFalse()
            ->and(AuditLog::query()->where('aksi', 'impor_anggota')->count())->toBe(0);

        // 2. Token berhasil sekali, replay kedua ditolak KonfirmasiDuplikatException
        $stateOk = ['token' => 't10-token-replay', 'kesalahan_file' => [], ...$previewRb];
        $service->konfirmasi($stateOk);

        expect(fn () => $service->konfirmasi($stateOk))
            ->toThrow(KonfirmasiDuplikatException::class);

        expect(Anggota::query()->where('nim_nip', '009911')->count())->toBe(1);
    } finally {
        @unlink($rbPath);
    }

    // 3. Snapshot usang ditolak PratinjauUsangException
    $stalePath = makeTempCsvFile(implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '009911,Ubah Nama,rb1-t10@example.invalid,081200000011,Mahasiswa,Teknik Informatika',
    ]));
    try {
        $parsedStale = $parser->parse($stalePath, 'csv');
        $previewStale = $service->buatPratinjauDariDb($parsedStale);

        // Modifikasi DB setelah pratinjau dibuat
        Anggota::query()->where('nim_nip', '009911')->update(['nama_lengkap' => 'Berubah Di Tengah']);

        expect(fn () => $service->konfirmasi([
            'token' => 't10-token-stale',
            'kesalahan_file' => [],
            ...$previewStale,
        ]))->toThrow(PratinjauUsangException::class);
    } finally {
        @unlink($stalePath);
    }
});

test('U24 omitting existing member keeps it active, role escalation and unknown header are rejected', function () {
    $parser = new ImporAnggotaParser;
    $service = new SinkronisasiAnggotaService;

    Anggota::query()->create([
        'id_anggota' => 'ANG-T10-OLD',
        'nim_nip' => '007722',
        'nama_lengkap' => 'Anggota Lama',
        'email' => 'lama-t10@example.invalid',
        'no_telepon' => '081200000077',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'status_aktif' => true,
    ]);

    $otherPath = makeTempCsvFile(implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '001234,Ayu Baru,ayu-u24@example.invalid,081200000001,Mahasiswa,Sistem Informasi',
    ]));
    $rolePath = makeTempCsvFile(implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,jenis_anggota,jurusan_prodi,role',
        '001235,Budi Eskalasi,budi-u24@example.invalid,081200000002,mahasiswa,Sistem Informasi,petugas',
    ]));
    $unknownHeaderPath = makeTempCsvFile(implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,jenis_anggota,jurusan_prodi,hak_akses',
        '001236,Citra Header,citra-u24@example.invalid,081200000003,mahasiswa,Sistem Informasi,admin',
    ]));

    try {
        $parsedOther = $parser->parse($otherPath, 'csv');
        $previewOther = $service->buatPratinjauDariDb($parsedOther);
        $service->konfirmasi(['token' => 't10-token-u24', 'kesalahan_file' => [], ...$previewOther]);

        expect(Anggota::query()->where('nim_nip', '007722')->value('status_aktif'))->toBeTrue();

        $parsedRole = $parser->parse($rolePath, 'csv');
        expect($parsedRole->kesalahanFile)->toBeEmpty()
            ->and($parsedRole->barisValid)->toBeEmpty()
            ->and($parsedRole->barisBermasalah)->toHaveCount(1)
            ->and($parsedRole->barisBermasalah[0]['alasan'])->not->toBeEmpty();

        $parsedUnknown = $parser->parse($unknownHeaderPath, 'csv');
        expect($parsedUnknown->kesalahanFile)->not->toBeEmpty();
    } finally {
        @unlink($otherPath);
        @unlink($rolePath);
        @unlink($unknownHeaderPath);
    }
});
