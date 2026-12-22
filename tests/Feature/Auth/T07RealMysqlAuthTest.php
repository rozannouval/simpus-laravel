<?php

use App\Models\Anggota;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->cleanupSyntheticRows(anggotaIds: ['T07-MHS-01', 'T07-MHS-02']);

    Anggota::query()->create([
        'id_anggota' => 'T07-MHS-01',
        'nim_nip' => '009001',
        'nama_lengkap' => 'Ayu Uji Nyata',
        'email' => 't07-aktif@example.invalid',
        'no_telepon' => '081299990001',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => true,
        'rfid_tag_id' => 'RFID-T07-01',
        'password_hash' => Hash::make('SandiAwal#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T07-MHS-02',
        'nim_nip' => '009002',
        'nama_lengkap' => 'Budi Nonaktif Uji',
        'email' => 't07-nonaktif@example.invalid',
        'no_telepon' => '081299990002',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Teknik Informatika',
        'status_aktif' => false,
        'password_hash' => Hash::make('SandiAwal#2026'),
    ]);
});

afterEach(function () {
    $this->cleanupSyntheticRows(anggotaIds: ['T07-MHS-01', 'T07-MHS-02']);
});

test('U01 real MySQL login, refresh session, wrong password, inactive block, mid-session disable, and logout', function () {
    // Sandi salah ditolak
    $this->from('/login')
        ->post('/login', [
            'nim_nip' => '009001',
            'password' => 'SandiSalah!',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');
    $this->assertGuest();

    // Akun nonaktif ditolak
    $this->from('/login')
        ->post('/login', [
            'nim_nip' => '009002',
            'password' => 'SandiAwal#2026',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');
    $this->assertGuest();

    // Login valid berhasil dan sesi bertahan saat refresh
    $this->post('/login', [
        'nim_nip' => '009001',
        'password' => 'SandiAwal#2026',
    ])->assertRedirect('/dashboard');
    $this->assertAuthenticated();

    $this->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('auth.user.nim_nip', '009001')
            ->missing('auth.user.password_hash')
            ->missing('auth.user.rfid_tag_id'));

    // Logout membatalkan sesi
    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
    $this->get('/dashboard')->assertRedirect('/login');

    // Login ulang lalu nonaktifkan akun di DB di tengah sesi -> request berikutnya ditolak
    $this->post('/login', [
        'nim_nip' => '009001',
        'password' => 'SandiAwal#2026',
    ])->assertRedirect('/dashboard');

    Anggota::query()->where('id_anggota', 'T07-MHS-01')->update(['status_aktif' => false]);
    Auth::forgetGuards();

    $this->get('/dashboard')
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');
    $this->assertGuest();
});

test('U20 password change persists to anggota.password_hash without updated_at error and rejects old password', function () {
    $this->post('/login', [
        'nim_nip' => '009001',
        'password' => 'SandiAwal#2026',
    ])->assertRedirect('/dashboard');

    $this->from('/settings/security')
        ->put('/settings/password', [
            'current_password' => 'SandiAwal#2026',
            'password' => 'SandiBaruKuat#2026',
            'password_confirmation' => 'SandiBaruKuat#2026',
        ])
        ->assertRedirect('/settings/security')
        ->assertSessionHasNoErrors();

    $fresh = Anggota::query()->where('id_anggota', 'T07-MHS-01')->firstOrFail();
    expect(Hash::check('SandiBaruKuat#2026', (string) $fresh->password_hash))->toBeTrue();

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();

    // Sandi lama gagal
    $this->from('/login')
        ->post('/login', [
            'nim_nip' => '009001',
            'password' => 'SandiAwal#2026',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');

    // Sandi baru berhasil
    $this->post('/login', [
        'nim_nip' => '009001',
        'password' => 'SandiBaruKuat#2026',
    ])->assertRedirect('/dashboard');
    $this->assertAuthenticated();
});

test('U02 member is forbidden from internal routes and profile exposes no secrets', function () {
    $this->post('/login', [
        'nim_nip' => '009001',
        'password' => 'SandiAwal#2026',
    ])->assertRedirect('/dashboard');

    $this->get('/petugas/impor-anggota')->assertForbidden();
    $this->get('/register')->assertNotFound();

    $this->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/profile')
            ->where('profil.nim_nip', '009001')
            ->missing('profil.password_hash')
            ->missing('profil.rfid_tag_id'));
});
