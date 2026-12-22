<?php

use App\Mail\UndanganAktivasiAnggota;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Services\Auth\AktivasiAksesPertamaService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    Cache::flush();
    DB::table('audit_log')->where('id_anggota', 'T12-ANG-01')->delete();
    DB::table('anggota')->where('id_anggota', 'T12-ANG-01')->delete();

    Anggota::query()->create([
        'id_anggota' => 'T12-ANG-01',
        'nim_nip' => '001212',
        'nama_lengkap' => 'Ayu Aktivasi',
        'email' => 'ayu-t12@example.invalid',
        'no_telepon' => '081200001212',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => true,
        'password_hash' => null,
    ]);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    DB::table('audit_log')->where('id_anggota', 'T12-ANG-01')->delete();
    DB::table('anggota')->where('id_anggota', 'T12-ANG-01')->delete();
});

test('unactivated account cannot login, simulated invite activates password, records audit, and blocks replay', function () {
    Mail::fake();
    $service = new AktivasiAksesPertamaService;
    $anggota = Anggota::query()->findOrFail('T12-ANG-01');

    // Belum aktivasi -> gagal login
    $this->from('/login')
        ->post('/login', ['nim_nip' => '001212', 'password' => 'SandiBaru#2026'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');
    $this->assertGuest();

    // Terbitkan undangan lewat Mail::fake()
    $issued = $service->terbitkanUndangan($anggota, ttlMenit: 60);
    expect($issued['diterbitkan'])->toBeTrue()
        ->and($issued['terkirim'])->toBeTrue()
        ->and($issued['token'])->toBeString();

    Mail::assertSent(UndanganAktivasiAnggota::class, fn (UndanganAktivasiAnggota $m) => $m->hasTo('ayu-t12@example.invalid'));

    // Aktivasi berhasil
    $activated = $service->aktivasiDanSetelSandi((string) $issued['token'], 'SandiBaru#2026', '127.0.0.1');
    expect($activated['berhasil'])->toBeTrue();

    $fresh = Anggota::query()->findOrFail('T12-ANG-01');
    expect($fresh->password_hash)->not->toBe('SandiBaru#2026')
        ->and(Hash::check('SandiBaru#2026', (string) $fresh->password_hash))->toBeTrue();

    // Login sekarang berhasil
    $this->post('/login', ['nim_nip' => '001212', 'password' => 'SandiBaru#2026'])
        ->assertRedirect('/dashboard');
    $this->assertAuthenticated();

    // Audit tercatat tanpa menyimpan token/sandi
    $log = AuditLog::query()
        ->where('id_anggota', 'T12-ANG-01')
        ->where('aksi', 'aktivasi_akses_pertama')
        ->first();
    expect($log)->not->toBeNull()
        ->and((string) $log->deskripsi)->not->toContain((string) $issued['token'])
        ->and((string) $log->deskripsi)->not->toContain('SandiBaru#2026');

    // Replay token ditolak
    $replay = $service->aktivasiDanSetelSandi((string) $issued['token'], 'SandiLain#2026');
    expect($replay['berhasil'])->toBeFalse();

    // Terbitkan ulang pada akun yang sudah ber-sandi ditolak (tidak reset sandi otomatis)
    $reissue = $service->terbitkanUndangan($fresh);
    expect($reissue['diterbitkan'])->toBeFalse()
        ->and($reissue['terkirim'])->toBeFalse();
});

test('expired token is rejected and resend invalidates old token after simulated delivery failure', function () {
    $service = new AktivasiAksesPertamaService;
    $anggota = Anggota::query()->findOrFail('T12-ANG-01');

    // 1. Token kedaluwarsa ditolak
    CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 3, 1, 10, 0, 0, 'Asia/Jakarta'));
    $first = $service->terbitkanUndangan($anggota, ttlMenit: 15, pengirim: static function (): void {
        throw new RuntimeException('SMTP lokal simulasi gagal');
    });
    expect($first['diterbitkan'])->toBeTrue()
        ->and($first['terkirim'])->toBeFalse()
        ->and($first['alasan'])->toContain('SMTP lokal simulasi gagal');

    // 2. Kirim ulang membatalkan token lama dan menerbitkan token baru yang valid
    $second = $service->kirimUlangUndangan($anggota, ttlMenit: 30, pengirim: static fn () => null);
    expect($second['diterbitkan'])->toBeTrue()
        ->and($second['terkirim'])->toBeTrue();

    expect($service->aktivasiDanSetelSandi((string) $first['token'], 'SandiGagal#2026')['berhasil'])->toBeFalse();

    // Majukan waktu melewati TTL 30 menit -> token kedua juga ditolak
    CarbonImmutable::setTestNow(CarbonImmutable::create(2026, 3, 1, 10, 45, 0, 'Asia/Jakarta'));
    expect($service->aktivasiDanSetelSandi((string) $second['token'], 'SandiTelat#2026')['berhasil'])->toBeFalse();
});
