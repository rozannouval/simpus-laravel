<?php

use App\Models\Anggota;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class);

function makeLongNameAnggotaFixture(): Anggota
{
    $longName = 'Prof. Dr. Raden Muhammad Arya Wijaya Kusumawardhana Santoso Putra Pratama Nugroho, S.Kom., M.T.I.!!!';

    $anggota = new Anggota;
    $anggota->forceFill([
        'id_anggota' => 'ANG-T06-01',
        'nim_nip' => '00123456789012345678',
        'nama_lengkap' => $longName,
        'email' => 'panjang@example.invalid',
        'no_telepon' => '081200000099',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'status_aktif' => true,
        'tanggal_daftar' => '2026-02-01',
        'rfid_tag_id' => 'RFID-RAHASIA-T06',
        'password_hash' => '$2y$04$examplehashnotrealnotrealnotrealnotrealnotrealnotre',
    ]);
    $anggota->exists = true;

    return $anggota;
}

test('empty login form returns validation errors on nim_nip and password without DB access', function () {
    $this->from('/login')
        ->post('/login', [
            'nim_nip' => '',
            'password' => '',
        ])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['nim_nip', 'password']);
});

test('long member name (100 chars) is passed intact with no secrets on dashboard and profile', function () {
    $anggota = makeLongNameAnggotaFixture();

    expect(strlen($anggota->nama_lengkap))->toBe(100);

    $this->actingAs($anggota)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('auth.user.nama_lengkap', $anggota->nama_lengkap)
            ->where('auth.user.nim_nip', '00123456789012345678')
            ->missing('auth.user.password_hash')
            ->missing('auth.user.rfid_tag_id'));

    $this->actingAs($anggota)
        ->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/profile')
            ->where('profil.nama_lengkap', $anggota->nama_lengkap)
            ->missing('profil.password_hash')
            ->missing('profil.rfid_tag_id'));
});

test('password update form rejects empty or mismatched fields before updating', function () {
    $anggota = makeLongNameAnggotaFixture();

    $this->actingAs($anggota)
        ->from('/settings/security')
        ->put('/settings/password', [
            'current_password' => '',
            'password' => 'baru-kuat-123',
            'password_confirmation' => 'tidak-cocok-456',
        ])
        ->assertRedirect('/settings/security')
        ->assertSessionHasErrors(['current_password', 'password']);
});

test('login view shares light appearance by default without cookie', function () {
    $this->get('/login')
        ->assertOk()
        ->assertViewHas('appearance', 'light');
});

test('no starter repository or documentation links remain in resources/js', function () {
    $root = base_path('resources/js');
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
    $forbidden = [
        'github.com/laravel/react-starter-kit',
        'laravel.com/docs/starter-kits',
    ];
    $hits = [];

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $ext = strtolower($file->getExtension());
        if (! in_array($ext, ['ts', 'tsx', 'js', 'jsx'], true)) {
            continue;
        }

        $contents = file_get_contents($file->getPathname());
        if ($contents === false) {
            continue;
        }

        foreach ($forbidden as $pattern) {
            if (str_contains($contents, $pattern)) {
                $hits[] = $file->getPathname().' => '.$pattern;
            }
        }
    }

    expect($hits)->toBe([]);
});
