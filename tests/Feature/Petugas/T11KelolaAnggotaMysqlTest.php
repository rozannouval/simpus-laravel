<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Policies\AnggotaPolicy;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->cleanupSyntheticRows(
        anggotaIds: ['T11-MHS-01', 'T11-MHS-02', 'T11-DSN-01', 'T11-PTG-01', 'T11-PMP-01'],
    );

    Anggota::query()->create([
        'id_anggota' => 'T11-PTG-01',
        'nim_nip' => '1990111',
        'nama_lengkap' => 'Petugas T11',
        'email' => 't11-ptg@example.invalid',
        'jenis_anggota' => 'pegawai',
        'role' => 'petugas',
        'password_hash' => Hash::make('SandiPtg#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T11-PMP-01',
        'nim_nip' => '1978111',
        'nama_lengkap' => 'Pimpinan T11',
        'email' => 't11-pmp@example.invalid',
        'jenis_anggota' => 'pegawai',
        'role' => 'pimpinan',
        'password_hash' => Hash::make('SandiPmp#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T11-MHS-01',
        'nim_nip' => '001101',
        'nama_lengkap' => 'Ayu Uji Kelola',
        'email' => 't11-ayu@example.invalid',
        'no_telepon' => '081211000001',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'status_aktif' => true,
        'rfid_tag_id' => 'RFID-T11-SECRET',
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T11-MHS-02',
        'nim_nip' => '001102',
        'nama_lengkap' => 'Budi Uji Nonaktif',
        'email' => 't11-budi@example.invalid',
        'no_telepon' => '081211000002',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'status_aktif' => false,
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T11-DSN-01',
        'nim_nip' => '1985111',
        'nama_lengkap' => 'Arif Uji Dosen',
        'email' => 't11-arif@example.invalid',
        'no_telepon' => '081211000003',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiDsn#2026'),
    ]);
});

afterEach(function () {
    $this->cleanupSyntheticRows(
        anggotaIds: ['T11-MHS-01', 'T11-MHS-02', 'T11-DSN-01', 'T11-PTG-01', 'T11-PMP-01'],
    );
});

test('guests, members, and pimpinan cannot manage anggota and deletion is always denied', function () {
    $this->get('/petugas/anggota')->assertRedirect('/login');

    $mhs = Anggota::query()->findOrFail('T11-MHS-01');
    $pimpinan = Anggota::query()->findOrFail('T11-PMP-01');
    $petugas = Anggota::query()->findOrFail('T11-PTG-01');

    $this->actingAs($mhs, 'web')->get('/petugas/anggota')->assertForbidden();
    $this->actingAs($mhs, 'web')->get('/petugas/anggota/T11-MHS-01')->assertForbidden();

    $this->actingAs($pimpinan, 'web')->get('/petugas/anggota')->assertForbidden();
    $this->actingAs($pimpinan, 'web')->patch('/petugas/anggota/T11-MHS-01', ['nama_lengkap' => 'Coba'])->assertForbidden();
    $this->actingAs($pimpinan, 'web')->post('/petugas/anggota/T11-MHS-01/nonaktifkan', ['alasan' => 'Percobaan pimpinan'])->assertForbidden();

    $deleteResponse = $this->actingAs($petugas, 'web')->delete('/petugas/anggota/T11-MHS-01');
    expect($deleteResponse->getStatusCode())->toBeIn([404, 405]);

    $policy = new AnggotaPolicy;
    expect($policy->delete($petugas, $mhs))->toBeFalse();
    expect($policy->forceDelete($petugas, $mhs))->toBeFalse();
});

test('active petugas can list, search, filter by jenis and role, and view anggota detail without secrets', function () {
    $petugas = Anggota::query()->findOrFail('T11-PTG-01');

    $this->actingAs($petugas, 'web')
        ->get('/petugas/anggota?prodi=Teknik+Informatika&status=aktif')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('petugas/anggota/index')
            ->has('anggota', 1)
            ->where('anggota.0.id_anggota', 'T11-DSN-01')
            ->where('anggota.0.role', 'anggota')
            ->missing('anggota.0.password_hash')
            ->missing('anggota.0.rfid_tag_id'));

    $this->actingAs($petugas, 'web')
        ->get('/petugas/anggota?jenis=pegawai&role=pimpinan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('petugas/anggota/index')
            ->has('anggota', 1)
            ->where('anggota.0.id_anggota', 'T11-PMP-01')
            ->where('anggota.0.jenis_anggota', 'pegawai')
            ->where('anggota.0.role', 'pimpinan'));

    $this->actingAs($petugas, 'web')
        ->get('/petugas/anggota?q=001101')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('petugas/anggota/index')
            ->has('anggota', 1)
            ->where('anggota.0.nim_nip', '001101'));

    $this->actingAs($petugas, 'web')
        ->get('/petugas/anggota/T11-MHS-01?status=aktif&q=Ayu&prodi=Sistem+Informasi')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('petugas/anggota/show')
            ->where('anggota.id_anggota', 'T11-MHS-01')
            ->where('anggota.role', 'anggota')
            ->where('backUrl', static fn (string $url): bool => str_contains($url, 'status=aktif') && str_contains($url, 'q=Ayu'))
            ->missing('anggota.password_hash')
            ->missing('anggota.rfid_tag_id'));
});

test('petugas can update allowed fields, sensitive fields are rejected, and deactivation/reactivation require reason with audit log', function () {
    $petugas = Anggota::query()->findOrFail('T11-PTG-01');

    // Tampering sensitive fields must be rejected with 422 without changing DB
    $this->actingAs($petugas, 'web')
        ->patch('/petugas/anggota/T11-MHS-01', [
            'nama_lengkap' => 'Ayu Manipulasi',
            'nim_nip' => '999999',
            'jenis_anggota' => 'dosen',
            'status_aktif' => false,
            'role' => 'petugas',
        ])
        ->assertSessionHasErrors(['nim_nip', 'jenis_anggota', 'status_aktif', 'role']);

    $unchanged = Anggota::query()->findOrFail('T11-MHS-01');
    expect($unchanged->nim_nip)->toBe('001101');
    expect($unchanged->jenis_anggota)->toBe('mahasiswa');
    expect($unchanged->role)->toBe('anggota');

    // Allowed edit succeeds and records audit_log
    $this->actingAs($petugas, 'web')
        ->patch('/petugas/anggota/T11-MHS-01', [
            'nama_lengkap' => 'Ayu Uji Diperbarui',
            'email' => 't11-ayu-baru@example.invalid',
            'no_telepon' => '081211009999',
            'jurusan_prodi' => 'Manajemen Informatika',
        ])
        ->assertRedirect('/petugas/anggota/T11-MHS-01')
        ->assertSessionHasNoErrors();

    $updated = Anggota::query()->findOrFail('T11-MHS-01');
    expect($updated->nama_lengkap)->toBe('Ayu Uji Diperbarui');
    expect($updated->email)->toBe('t11-ayu-baru@example.invalid');
    expect($updated->jurusan_prodi)->toBe('Manajemen Informatika');

    expect(AuditLog::query()
        ->where('id_anggota', 'T11-MHS-01')
        ->where('id_pengguna_internal', 'T11-PTG-01')
        ->where('aksi', 'perbarui_anggota')
        ->exists())->toBeTrue();

    // Short/missing deactivation reason is rejected
    $this->actingAs($petugas, 'web')
        ->post('/petugas/anggota/T11-MHS-01/nonaktifkan', ['alasan' => 'pendek'])
        ->assertSessionHasErrors('alasan');
    expect(Anggota::query()->findOrFail('T11-MHS-01')->isAktif())->toBeTrue();

    // Valid deactivation updates status and records reason in audit_log
    $this->actingAs($petugas, 'web')
        ->post('/petugas/anggota/T11-MHS-01/nonaktifkan', [
            'alasan' => 'Cuti akademik semester genap sesuai surat BAAK',
        ])
        ->assertRedirect('/petugas/anggota/T11-MHS-01')
        ->assertSessionHasNoErrors();
    expect(Anggota::query()->findOrFail('T11-MHS-01')->isAktif())->toBeFalse();

    $deactLog = AuditLog::query()
        ->where('id_anggota', 'T11-MHS-01')
        ->where('id_pengguna_internal', 'T11-PTG-01')
        ->where('aksi', 'nonaktifkan_anggota')
        ->first();
    expect($deactLog)->not->toBeNull();
    expect((string) $deactLog?->deskripsi)->toContain('Cuti akademik semester genap');

    // Reactivation with reason restores active status
    $this->actingAs($petugas, 'web')
        ->post('/petugas/anggota/T11-MHS-01/aktifkan', [
            'alasan' => 'Aktif kembali semester baru sesuai konfirmasi BAAK',
        ])
        ->assertRedirect('/petugas/anggota/T11-MHS-01')
        ->assertSessionHasNoErrors();
    expect(Anggota::query()->findOrFail('T11-MHS-01')->isAktif())->toBeTrue();

    expect(AuditLog::query()
        ->where('id_anggota', 'T11-MHS-01')
        ->where('id_pengguna_internal', 'T11-PTG-01')
        ->where('aksi', 'aktifkan_anggota')
        ->exists())->toBeTrue();
});
