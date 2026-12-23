<?php

use App\Models\Anggota;
use App\Models\AuditLog;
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
        anggotaIds: ['T26-PTG-01', 'T26-PMP-01', 'T26-PTG-OFF', 'T26-DSN-PMP', 'T26-DSN-PTG', 'T26-IMP-NEW'],
    );
    DB::table('anggota')->whereIn('nim_nip', ['009951', '009952', '1985999', '1985998', '1995001', '1990991', '1978991', '1990992'])->delete();

    Anggota::query()->create([
        'id_anggota' => 'T26-PTG-01',
        'nim_nip' => '1990991',
        'nama_lengkap' => 'Petugas Uji T26',
        'email' => 't26-petugas@example.invalid',
        'no_telepon' => '081288880001',
        'jenis_anggota' => 'pegawai',
        'role' => 'petugas',
        'password_hash' => Hash::make('SandiPtg#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T26-PMP-01',
        'nim_nip' => '1978991',
        'nama_lengkap' => 'Pimpinan Uji T26',
        'email' => 't26-pimpinan@example.invalid',
        'no_telepon' => '081288880002',
        'jenis_anggota' => 'pegawai',
        'role' => 'pimpinan',
        'password_hash' => Hash::make('SandiPmp#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T26-PTG-OFF',
        'nim_nip' => '1990992',
        'nama_lengkap' => 'Petugas Nonaktif T26',
        'email' => 't26-off@example.invalid',
        'no_telepon' => '081288880003',
        'jenis_anggota' => 'pegawai',
        'role' => 'petugas',
        'password_hash' => Hash::make('SandiPtg#2026'),
        'status_aktif' => false,
    ]);
});

afterEach(function () {
    $extraIds = DB::table('anggota')
        ->whereIn('nim_nip', ['009951', '009952', '1995001'])
        ->pluck('id_anggota')
        ->map(static fn (mixed $id): string => (string) $id)
        ->all();

    $this->cleanupSyntheticRows(
        anggotaIds: array_values(array_unique(array_merge(
            ['T26-PTG-01', 'T26-PMP-01', 'T26-PTG-OFF', 'T26-DSN-PMP', 'T26-DSN-PTG', 'T26-IMP-NEW'],
            $extraIds,
        ))),
    );
});

test('U25 unified login routes petugas and pimpinan safely, ignores client role, audits actor, blocks pegawai auto-borrow, and handles revocation', function () {
    // Legacy internal login URL redirects cleanly to unified /login
    $this->get('/internal/login')->assertRedirect('/login');

    // Sandi salah dan akun nonaktif ditolak dengan respons seragam
    $this->from('/login')
        ->post('/login', [
            'nim_nip' => '1990991',
            'password' => 'Salah!',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');
    $this->assertGuest('web');

    $this->from('/login')
        ->post('/login', [
            'nim_nip' => '1990992',
            'password' => 'SandiPtg#2026',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');
    $this->assertGuest('web');

    // Login petugas via /login tunggal berhasil dan tercatat di audit_log
    $this->post('/login', [
        'nim_nip' => '1990991',
        'password' => 'SandiPtg#2026',
    ])->assertRedirect('/internal/dashboard');
    $this->assertAuthenticated('web');

    $this->get('/internal/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('internal/dashboard')
            ->where('auth.user.id_anggota', 'T26-PTG-01')
            ->where('auth.user.nim_nip', '1990991')
            ->where('auth.user.jenis_anggota', 'pegawai')
            ->where('auth.user.role', 'petugas')
            ->where('auth.user.permissions.can_import_anggota', true)
            ->where('auth.user.permissions.is_read_only', false)
            ->where('auth.user.permissions.can_borrow', false)
            ->where('hari', 7)
            ->has('aktivitasSirkulasi.points', 7)
            ->has('kembaliTepatWaktu', 3)
            ->has('ketersediaanBuku.segments')
            ->has('sirkulasiHariIni')
            ->missing('auth.user.password_hash')
            ->missing('auth.user.email'));

    // Pegawai tidak otomatis mendapat hak peminjaman
    $this->get('/dashboard')->assertRedirect('/internal/dashboard');
    $this->get('/pindai')->assertForbidden();
    $this->get('/pinjaman')->assertForbidden();

    $this->get('/internal/dashboard?hari=30')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('internal/dashboard')
            ->where('hari', 30)
            ->where('aktivitasSirkulasi.hari', 30)
            ->where('aktivitasSirkulasi.satuan', 'unit buku')
            ->has('aktivitasSirkulasi.points', 30));

    $loginAudit = AuditLog::query()
        ->where('id_anggota', 'T26-PTG-01')
        ->where('aksi', 'login_internal')
        ->first();
    expect($loginAudit)->not->toBeNull();

    // Logout mencatat audit dan menutup akses
    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest('web');
    $this->get('/internal/dashboard')->assertRedirect('/login');

    $logoutAudit = AuditLog::query()
        ->where('id_anggota', 'T26-PTG-01')
        ->where('aksi', 'logout_internal')
        ->first();
    expect($logoutAudit)->not->toBeNull();

    // Login pimpinan via /login tunggal bersifat baca saja dan mengabaikan manipulasi role
    $this->post('/login', [
        'nim_nip' => '1978991',
        'password' => 'SandiPmp#2026',
        'role' => 'petugas',
    ])->assertRedirect('/internal/dashboard');

    $this->get('/internal/dashboard?periode=triwulan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('internal/dashboard')
            ->where('periode', 'triwulan')
            ->where('auth.user.role', 'pimpinan')
            ->where('auth.user.permissions.can_import_anggota', false)
            ->where('auth.user.permissions.is_read_only', true)
            ->has('ketersediaanBuku.segments'));

    $this->get('/petugas/impor-anggota')->assertForbidden();
    $this->post('/petugas/impor-anggota/konfirmasi')->assertForbidden();

    // Pencabutan status_aktif di tengah sesi memaksa logout pada request berikutnya
    Anggota::query()->where('id_anggota', 'T26-PMP-01')->update(['status_aktif' => false]);
    Auth::forgetGuards();

    $this->get('/internal/dashboard')
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');
    $this->assertGuest('web');
});

test('dosen with pimpinan or petugas role can switch workspaces without re-login and retains borrowing eligibility', function () {
    Anggota::query()->create([
        'id_anggota' => 'T26-DSN-PMP',
        'nim_nip' => '1985999',
        'nama_lengkap' => 'Dosen Pimpinan T26',
        'email' => 't26-dsn-pmp@example.invalid',
        'no_telepon' => '081288880099',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'pimpinan',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiDsn#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T26-DSN-PTG',
        'nim_nip' => '1985998',
        'nama_lengkap' => 'Dosen Petugas T26',
        'email' => 't26-dsn-ptg@example.invalid',
        'no_telepon' => '081288880098',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'petugas',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiDsn#2026'),
    ]);

    // Dosen + pimpinan lands on internal dashboard, can access member workspace without re-login, cannot manage anggota
    $this->post('/login', [
        'nim_nip' => '1985999',
        'password' => 'SandiDsn#2026',
    ])->assertRedirect('/internal/dashboard');

    $this->get('/internal/dashboard')->assertOk();
    $this->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('auth.user.jenis_anggota', 'dosen')
            ->where('auth.user.role', 'pimpinan')
            ->where('auth.user.permissions.can_borrow', true)
            ->where('auth.user.permissions.is_internal', true));
    $this->get('/pindai')->assertOk();
    $this->get('/pinjaman')->assertOk();
    $this->get('/petugas/anggota')->assertForbidden();
    $this->post('/logout')->assertRedirect('/');

    // Dosen + petugas can access both internal management and member borrowing workspace
    $this->post('/login', [
        'nim_nip' => '1985998',
        'password' => 'SandiDsn#2026',
    ])->assertRedirect('/internal/dashboard');

    $this->get('/petugas/anggota')->assertOk();
    $this->get('/dashboard')->assertOk();
    $this->get('/pindai')->assertOk();
});

test('petugas import confirmation preserves existing role, blocks escalation, and records operator in audit_log', function () {
    $this->post('/login', [
        'nim_nip' => '1990991',
        'password' => 'SandiPtg#2026',
    ])->assertRedirect('/internal/dashboard');

    // Valid import: new mahasiswa + existing petugas (role empty -> preserved!)
    $csv = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,jenis_anggota,jurusan_prodi,role,status_aktif',
        '009951,Calon Impor T26,t26-impor@example.invalid,081288881111,mahasiswa,Sistem Informasi,,aktif',
        '1990991,Petugas Uji T26 Updated,t26-petugas@example.invalid,081288880001,pegawai,, ,aktif',
    ]);
    $file = UploadedFile::fake()->createWithContent('t26-valid.csv', $csv);

    $this->post('/petugas/impor-anggota/pratinjau', ['file' => $file])
        ->assertRedirect('/petugas/impor-anggota');

    $token = (string) session('impor_anggota_pratinjau.token');
    expect($token)->not->toBe('');

    $this->post('/petugas/impor-anggota/konfirmasi', ['token' => $token])
        ->assertRedirect('/petugas/impor-anggota');

    $imported = Anggota::query()->where('nim_nip', '009951')->firstOrFail();
    $petugas = Anggota::query()->where('nim_nip', '1990991')->firstOrFail();

    expect($imported->role)->toBe('anggota')
        ->and($petugas->role)->toBe('petugas')
        ->and($petugas->nama_lengkap)->toBe('Petugas Uji T26 Updated')
        ->and(Hash::check('SandiPtg#2026', (string) $petugas->password_hash))->toBeTrue();

    $audit = AuditLog::query()
        ->where('id_anggota', 'T26-PTG-01')
        ->where('aksi', 'impor_anggota')
        ->first();
    expect($audit)->not->toBeNull();

    // Attempted role escalation via Excel must be rejected in preview and block confirmation
    $evilCsv = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,jenis_anggota,jurusan_prodi,role,status_aktif',
        '009952,Calon Eskalasi,t26-evil@example.invalid,081288882222,pegawai,,petugas,aktif',
    ]);
    $evilFile = UploadedFile::fake()->createWithContent('t26-evil.csv', $evilCsv);

    $this->post('/petugas/impor-anggota/pratinjau', ['file' => $evilFile])
        ->assertRedirect('/petugas/impor-anggota');

    $this->get('/petugas/impor-anggota')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pratinjau.ringkasan.bermasalah', 1)
            ->where('pratinjau.bisa_konfirmasi', false));

    expect(Anggota::query()->where('nim_nip', '009952')->exists())->toBeFalse();
});

test('simpus:buat-pengguna-internal command provisions audited accounts in unified anggota table and rejects duplicate NIP', function () {
    $this->artisan('simpus:buat-pengguna-internal', [
        '--nip' => '1995001',
        '--nama' => 'Operator CLI Uji',
        '--email' => 'cli-uji@example.invalid',
        '--jenis' => 'pegawai',
        '--role' => 'petugas',
        '--password' => 'SandiCli#2026',
        '--aktif' => true,
    ])->assertSuccessful();

    $created = Anggota::query()->where('nim_nip', '1995001')->firstOrFail();
    expect($created->isAktif())->toBeTrue()
        ->and($created->isPegawai())->toBeTrue()
        ->and($created->isPetugas())->toBeTrue()
        ->and($created->bolehMeminjam())->toBeFalse()
        ->and(Hash::check('SandiCli#2026', (string) $created->password_hash))->toBeTrue();

    $audit = AuditLog::query()
        ->where('id_anggota', $created->id_anggota)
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
