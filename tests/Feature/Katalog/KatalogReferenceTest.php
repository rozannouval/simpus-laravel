<?php

use App\Models\Anggota;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class);

function makeKatalogAnggotaFixture(): Anggota
{
    $anggota = new Anggota;
    $anggota->forceFill([
        'id_anggota' => 'ANG-KAT-01',
        'nim_nip' => '001234',
        'nama_lengkap' => 'Ayu Laras',
        'email' => 'ayu@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'status_aktif' => true,
        'password_hash' => '$2y$04$examplehashnotrealnotrealnotrealnotrealnotrealnotre',
    ]);
    $anggota->exists = true;

    return $anggota;
}

test('guests are redirected to login when visiting katalog', function () {
    $this->get('/katalog')->assertRedirect('/login');
});

test('active anggota sees synthetic catalog with all six jenis_koleksi and missing covers', function () {
    $anggota = makeKatalogAnggotaFixture();

    $this->actingAs($anggota)
        ->get('/katalog')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/index')
            ->where('isSyntheticDemo', true)
            ->where('totalKeseluruhan', 7)
            ->has('koleksi', 7)
            ->has('jenisOptions', 6)
            ->where('koleksi.0.cover_image', null)
            ->where('koleksi.0.lokasi_rak', 'RAK-TI-02')
            ->where('koleksi.0.tersedia', 3));
});

test('katalog server filters by query, jenis, and availability', function () {
    $anggota = makeKatalogAnggotaFixture();

    $this->actingAs($anggota)
        ->get('/katalog?jenis=referensi')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/index')
            ->has('koleksi', 1)
            ->where('koleksi.0.jenis_koleksi', 'referensi'));

    $this->actingAs($anggota)
        ->get('/katalog?tersedia=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/index')
            ->has('koleksi', 3));

    $this->actingAs($anggota)
        ->get('/katalog?q=RAK-TI-07')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/index')
            ->has('koleksi', 1)
            ->where('koleksi.0.tersedia', 0));
});

test('katalog returns empty array when query matches nothing', function () {
    $anggota = makeKatalogAnggotaFixture();

    $this->actingAs($anggota)
        ->get('/katalog?q=judul-tidak-pernah-ada-xyz')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/index')
            ->has('koleksi', 0));
});
