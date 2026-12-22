<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\PenggunaInternal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->cleanupSyntheticRows(
        anggotaIds: ['T26-DSN-01', 'T26-IMP-NEW'],
        penggunaIds: ['T26-PTG-01', 'T26-PMP-01', 'T26-PTG-OFF'],
    );
    DB::table('anggota')->whereIn('nim_nip', ['009951'])->delete();
    DB::table('pengguna_internal')->whereIn('nip', ['1990991', '1978991', '1990992', '1985999', '1995001'])->delete();

    PenggunaInternal::query()->create([
        'id_pengguna' => 'T26-PTG-01',
        'nip' => '1990991',
        'nama_lengkap' => 'Petugas Uji T26',
        'email' => 't26-petugas@example.invalid',
        'no_telepon' => '081288880001',
        'role' => 'petugas',
        'password_hash' => Hash::make('SandiPtg#2026'),
        'status_aktif' => true,
    ]);

    PenggunaInternal::query()->create([
        'id_pengguna' => 'T26-PMP-01',
        'nip' => '1978991',
        'nama_lengkap' => 'Pimpinan Uji T26',
        'email' => 't26-pimpinan@example.invalid',
        'no_telepon' => '081288880002',
        'role' => 'pimpinan',
        'password_hash' => Hash::make('SandiPmp#2026'),
        'status_aktif' => true,
    ]);

    PenggunaInternal::query()->create([
        'id_pengguna' => 'T26-PTG-OFF',
        'nip' => '1990992',
        'nama_lengkap' => 'Petugas Nonaktif T26',
        'email' => 't26-off@example.invalid',
        'no_telepon' => '081288880003',
        'role' => 'petugas',
        'password_hash' => Hash::make('SandiPtg#2026'),
        'status_aktif' => false,
    ]);
});

afterEach(function () {
    $importedIds = DB::table('anggota')
        ->whereIn('nim_nip', ['009951'])
        ->pluck('id_anggota')
        ->map(static fn (mixed $id): string => (string) $id)
        ->all();
    $cliIds = DB::table('pengguna_internal')
        ->whereIn('nip', ['1995001'])
        ->pluck('id_pengguna')
        ->map(static fn (mixed $id): string => (string) $id)
        ->all();

    $this->cleanupSyntheticRows(
        anggotaIds: array_values(array_unique(array_merge(['T26-DSN-01'], $importedIds))),
        penggunaIds: array_values(array_unique(array_merge(['T26-PTG-01', 'T26-PMP-01', 'T26-PTG-OFF'], $cliIds))),
    );
});

test('U25 petugas and pimpinan internal login, audit actor, role enforcement, revocation, and logout', function () {
    // Sandi salah dan akun nonaktif ditolak dengan respons seragam
    $this->from('/internal/login')
        ->post('/internal/login', [
            'nip' => '1990991',
            'password' => 'Salah!',
        ])
        ->assertRedirect('/internal/login')
        ->assertSessionHasErrors('nip');
    $this->assertGuest('internal');

    $this->from('/internal/login')
        ->post('/internal/login', [
            'nip' => '1990992',
            'password' => 'SandiPtg#2026',
        ])
        ->assertRedirect('/internal/login')
        ->assertSessionHasErrors('nip');
    $this->assertGuest('internal');

    // Login petugas berhasil dan tercatat di audit_log
    $this->post('/internal/login', [
        'nip' => '1990991',
        'password' => 'SandiPtg#2026',
    ])->assertRedirect('/internal/dashboard');
    $this->assertAuthenticated('internal');

    $this->get('/internal/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('internal/dashboard')
            ->where('auth.internal.id_pengguna', 'T26-PTG-01')
            ->where('auth.internal.nip', '1990991')
            ->where('auth.internal.role', 'petugas')
            ->where('auth.internal.permissions.can_import_anggota', true)
            ->where('auth.internal.permissions.is_read_only', false)
            ->missing('auth.internal.password_hash')
            ->missing('auth.internal.email'));

    $loginAudit = AuditLog::query()
        ->where('id_pengguna_internal', 'T26-PTG-01')
        ->where('aksi', 'login_internal')
        ->first();
    expect($loginAudit)->not->toBeNull();

    // Logout petugas mencatat audit dan menutup akses
    $this->post('/internal/logout')->assertRedirect('/internal/login');
    $this->assertGuest('internal');
    $this->get('/internal/dashboard')->assertRedirect('/internal/login');

    $logoutAudit = AuditLog::query()
        ->where('id_pengguna_internal', 'T26-PTG-01')
        ->where('aksi', 'logout_internal')
        ->first();
    expect($logoutAudit)->not->toBeNull();

    // Login pimpinan bersifat baca saja dan ditolak pada rute petugas
    $this->post('/internal/login', [
        'nip' => '1978991',
        'password' => 'SandiPmp#2026',
        'role' => 'petugas', // manipulasi payload diabaikan server
    ])->assertRedirect('/internal/dashboard');

    $this->get('/internal/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('internal/dashboard')
            ->where('auth.internal.role', 'pimpinan')
            ->where('auth.internal.permissions.can_import_anggota', false)
            ->where('auth.internal.permissions.is_read_only', true));

    $this->get('/petugas/impor-anggota')->assertForbidden();
    $this->post('/petugas/impor-anggota/konfirmasi')->assertForbidden();

    // Pencabutan status_aktif di tengah sesi memaksa logout pada request berikutnya
    PenggunaInternal::query()->where('id_pengguna', 'T26-PMP-01')->update(['status_aktif' => false]);
    Auth::forgetGuards();

    $this->get('/internal/dashboard')
        ->assertRedirect('/internal/login')
        ->assertSessionHasErrors('nip');
    $this->assertGuest('internal');
});

test('U02 dual-role NIP keeps member and internal sessions strictly isolated', function () {
    Anggota::query()->create([
        'id_anggota' => 'T26-DSN-01',
        'nim_nip' => '1985999',
        'nama_lengkap' => 'Dosen Rangkap Uji',
        'email' => 't26-dosen@example.invalid',
        'no_telepon' => '081288880099',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiDsn#2026'),
    ]);

    PenggunaInternal::query()->where('id_pengguna', 'T26-PMP-01')->update(['nip' => '1985999']);

    // Login sebagai dosen lewat /login hanya membuka sesi anggota, tidak memberi hak internal
    $this->post('/login', [
        'nim_nip' => '1985999',
        'password' => 'SandiDsn#2026',
    ])->assertRedirect('/dashboard');
    $this->assertAuthenticated('web');
    $this->assertGuest('internal');

    $this->get('/internal/dashboard')->assertForbidden();
    $this->get('/petugas/impor-anggota')->assertForbidden();

    // Login eksplisit ke portal internal mengeluarkan sesi anggota (web)
    $this->post('/internal/login', [
        'nip' => '1985999',
        'password' => 'SandiPmp#2026',
    ])->assertRedirect('/internal/dashboard');
    $this->assertAuthenticated('internal');
    $this->assertGuest('web');
});

test('petugas import confirmation records id_pengguna_internal in audit_log', function () {
    $this->post('/internal/login', [
        'nip' => '1990991',
        'password' => 'SandiPtg#2026',
    ])->assertRedirect('/internal/dashboard');

    $csv = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '009951,Calon Impor T26,t26-impor@example.invalid,081288881111,Mahasiswa,Sistem Informasi',
    ]);
    $file = UploadedFile::fake()->createWithContent('t26-valid.csv', $csv);

    $this->post('/petugas/impor-anggota/pratinjau', ['file' => $file])
        ->assertRedirect('/petugas/impor-anggota');

    $token = (string) session('impor_anggota_pratinjau.token');
    expect($token)->not->toBe('');

    $this->post('/petugas/impor-anggota/konfirmasi', ['token' => $token])
        ->assertRedirect('/petugas/impor-anggota');

    $audit = AuditLog::query()
        ->where('id_pengguna_internal', 'T26-PTG-01')
        ->where('aksi', 'impor_anggota')
        ->first();
    expect($audit)->not->toBeNull();
});

test('simpus:buat-pengguna-internal command provisions audited internal accounts and rejects duplicate NIP', function () {
    $this->artisan('simpus:buat-pengguna-internal', [
        '--nip' => '1995001',
        '--nama' => 'Operator CLI Uji',
        '--email' => 'cli-uji@example.invalid',
        '--role' => 'petugas',
        '--password' => 'SandiCli#2026',
        '--aktif' => true,
    ])->assertSuccessful();

    $created = PenggunaInternal::query()->where('nip', '1995001')->firstOrFail();
    expect($created->isAktif())->toBeTrue();
    expect($created->isPetugas())->toBeTrue();
    expect(Hash::check('SandiCli#2026', $created->password_hash))->toBeTrue();

    $audit = AuditLog::query()
        ->where('id_pengguna_internal', $created->id_pengguna)
        ->where('aksi', 'provisi_pengguna_internal')
        ->first();
    expect($audit)->not->toBeNull();

    // Duplikasi NIP wajib gagal
    $this->artisan('simpus:buat-pengguna-internal', [
        '--nip' => '1995001',
        '--nama' => 'Operator Duplikat',
        '--email' => 'cli-duplikat@example.invalid',
        '--role' => 'pimpinan',
        '--password' => 'SandiCli#2026',
    ])->assertFailed();
});
