<?php

use App\Models\Anggota;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class);

function makeAnggotaFixture(bool $aktif = true): Anggota
{
    $anggota = new Anggota;
    $anggota->forceFill([
        'id_anggota' => $aktif ? 'ANG-UJI-01' : 'ANG-UJI-02',
        'nim_nip' => $aktif ? '001234' : '009999',
        'nama_lengkap' => $aktif ? 'Ayu Laras' : 'Akun Nonaktif',
        'email' => $aktif ? 'ayu@example.invalid' : 'nonaktif@example.invalid',
        'no_telepon' => '081200000001',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => $aktif,
        'tanggal_daftar' => '2026-01-15',
        'rfid_tag_id' => 'RFID-RAHASIA-UJI',
        'password_hash' => '$2y$04$examplehashnotrealnotrealnotrealnotrealnotrealnotre',
    ]);
    $anggota->exists = true;

    return $anggota;
}

test('unsupported starter auth and settings routes are closed', function (string $method, string $uri) {
    $response = $this->call($method, $uri);

    expect($response->getStatusCode())->toBeIn([404, 405]);
})->with([
    ['GET', '/register'],
    ['POST', '/register'],
    ['GET', '/forgot-password'],
    ['POST', '/forgot-password'],
    ['GET', '/reset-password/abc'],
    ['GET', '/email/verify'],
    ['GET', '/two-factor-challenge'],
    ['GET', '/passkeys/login/options'],
    ['GET', '/.well-known/passkey-endpoints'],
    ['PATCH', '/settings/profile'],
    ['DELETE', '/settings/profile'],
    ['GET', '/settings/appearance'],
]);

test('guest root redirects to login and login page renders without database access', function () {
    $this->get('/')->assertRedirect('/login');

    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->missing('canResetPassword'));
});

test('guests are redirected to login for protected routes', function (string $uri) {
    $this->get($uri)->assertRedirect('/login');
})->with([
    '/dashboard',
    '/settings/profile',
    '/settings/security',
]);

test('active anggota can view dashboard, profile, and security with minimal props and no secrets', function () {
    $anggota = makeAnggotaFixture(true);

    $this->actingAs($anggota)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('auth.user.id_anggota', 'ANG-UJI-01')
            ->where('auth.user.nim_nip', '001234')
            ->where('auth.user.nama_lengkap', 'Ayu Laras')
            ->where('auth.user.jenis_anggota', 'mahasiswa')
            ->where('auth.user.status_aktif', true)
            ->where('auth.user.permissions.can_borrow', true)
            ->where('auth.user.permissions.is_staff', false)
            ->missing('auth.user.password_hash')
            ->missing('auth.user.rfid_tag_id'));

    $this->actingAs($anggota)
        ->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/profile')
            ->where('profil.id_anggota', 'ANG-UJI-01')
            ->where('profil.nim_nip', '001234')
            ->where('profil.tanggal_daftar', '2026-01-15')
            ->missing('profil.password_hash')
            ->missing('profil.rfid_tag_id'));

    $this->actingAs($anggota)
        ->get('/settings/security')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/security')
            ->has('passwordRules')
            ->missing('twoFactorEnabled')
            ->missing('passkeys'));
});

test('inactive anggota session is rejected and logged out', function () {
    $anggota = makeAnggotaFixture(false);

    $this->actingAs($anggota)
        ->get('/dashboard')
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');

    $this->assertGuest();
});

test('post logout invalidates session and redirects to home', function () {
    $anggota = makeAnggotaFixture(true);

    $this->actingAs($anggota)
        ->post('/logout')
        ->assertRedirect('/');

    $this->assertGuest();
});
