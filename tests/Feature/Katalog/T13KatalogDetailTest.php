<?php

use App\Models\Anggota;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class);

function makeT13MemberFixture(): Anggota
{
    $anggota = new Anggota;
    $anggota->forceFill([
        'id_anggota' => 'ANG-T13-01',
        'nim_nip' => '001301',
        'nama_lengkap' => 'Ayu T13',
        'email' => 't13@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'status_aktif' => true,
        'password_hash' => '$2y$04$examplehashnotrealnotrealnotrealnotrealnotrealnotre',
    ]);
    $anggota->exists = true;

    return $anggota;
}

test('katalog pagination slices items by per_page and page query params', function () {
    $member = makeT13MemberFixture();

    $this->actingAs($member)
        ->get('/katalog?per_page=3&page=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/index')
            ->has('koleksi', 3)
            ->where('pagination.current_page', 1)
            ->where('pagination.last_page', 3)
            ->where('pagination.total', 7));

    $this->actingAs($member)
        ->get('/katalog?per_page=3&page=3')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/index')
            ->has('koleksi', 1)
            ->where('pagination.current_page', 3));
});

test('katalog detail renders all six collection types, preserves back filters, and returns 404 for unknown ID', function (int $idBuku, string $jenis) {
    $member = makeT13MemberFixture();

    $this->actingAs($member)
        ->get("/katalog/{$idBuku}?q=RAK&jenis={$jenis}&page=1")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/show')
            ->where('item.id_buku', $idBuku)
            ->where('item.jenis_koleksi', $jenis)
            ->where('backQuery.q', 'RAK')
            ->where('backQuery.jenis', $jenis));
})->with([
    [101, 'buku_komputer'],
    [102, 'buku_umum'],
    [103, 'buku_komputer'],
    [104, 'referensi'],
    [105, 'jurnal'],
    [106, 'majalah'],
    [107, 'buku_digital'],
]);

test('katalog detail returns 404 for missing book and requires authentication', function () {
    $this->get('/katalog/101')->assertRedirect('/login');

    $member = makeT13MemberFixture();
    $this->actingAs($member)->get('/katalog/99999')->assertNotFound();
});
