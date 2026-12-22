<?php

use App\Models\Anggota;
use App\Models\PenggunaInternal;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class);

function makeImporTestMember(string $jenis = 'mahasiswa'): Anggota
{
    $anggota = new Anggota;
    $anggota->forceFill([
        'id_anggota' => $jenis === 'dosen' ? 'DSN-UJI-01' : 'MHS-UJI-01',
        'nim_nip' => $jenis === 'dosen' ? '008765' : '001234',
        'nama_lengkap' => $jenis === 'dosen' ? 'Arif Raka' : 'Ayu Laras',
        'email' => $jenis === 'dosen' ? 'arif@example.invalid' : 'ayu@example.invalid',
        'jenis_anggota' => $jenis,
        'status_aktif' => true,
        'password_hash' => '$2y$04$examplehashnotrealnotrealnotrealnotrealnotrealnotre',
    ]);
    $anggota->exists = true;

    return $anggota;
}

function makeImporTestInternal(string $role = 'petugas', bool $aktif = true): PenggunaInternal
{
    $pengguna = new PenggunaInternal;
    $pengguna->forceFill([
        'id_pengguna' => $role === 'pimpinan' ? 'PMP-UJI-01' : 'PTG-UJI-01',
        'nip' => $role === 'pimpinan' ? '1978999' : '1990999',
        'nama_lengkap' => $role === 'pimpinan' ? 'Pimpinan Uji' : 'Petugas Uji',
        'email' => $role === 'pimpinan' ? 'pimpinan.uji@example.invalid' : 'petugas.uji@example.invalid',
        'role' => $role,
        'status_aktif' => $aktif,
        'password_hash' => '$2y$04$examplehashnotrealnotrealnotrealnotrealnotrealnotre',
    ]);
    $pengguna->exists = true;

    return $pengguna;
}

test('guests are redirected to internal login and members or pimpinan are forbidden on all import routes', function () {
    $this->get('/petugas/impor-anggota')->assertRedirect('/internal/login');

    $mhs = makeImporTestMember('mahasiswa');
    $dsn = makeImporTestMember('dosen');

    foreach ([$mhs, $dsn] as $actor) {
        $this->actingAs($actor, 'web')->get('/petugas/impor-anggota')->assertForbidden();
        $this->actingAs($actor, 'web')->get('/petugas/impor-anggota/template/csv')->assertForbidden();
        $this->actingAs($actor, 'web')->post('/petugas/impor-anggota/pratinjau')->assertForbidden();
        $this->actingAs($actor, 'web')->post('/petugas/impor-anggota/konfirmasi')->assertForbidden();
        $this->actingAs($actor, 'web')->post('/petugas/impor-anggota/batal')->assertForbidden();
    }

    $pimpinan = makeImporTestInternal('pimpinan', true);
    $this->actingAs($pimpinan, 'internal')->get('/petugas/impor-anggota')->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->get('/petugas/impor-anggota/template/csv')->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->post('/petugas/impor-anggota/pratinjau')->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->post('/petugas/impor-anggota/konfirmasi')->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->post('/petugas/impor-anggota/batal')->assertForbidden();
});

test('active petugas can download CSV and XLSX templates', function () {
    $petugas = makeImporTestInternal('petugas', true);

    $csvRes = $this->actingAs($petugas, 'internal')->get('/petugas/impor-anggota/template/csv');
    $csvRes->assertOk();
    expect($csvRes->headers->get('content-type'))->toContain('text/csv');
    expect($csvRes->getContent())->toContain('001234');

    $xlsxRes = $this->actingAs($petugas, 'internal')->get('/petugas/impor-anggota/template/xlsx');
    $xlsxRes->assertOk();
    expect($xlsxRes->headers->get('content-type'))->toContain('spreadsheetml.sheet');
    expect(strlen((string) $xlsxRes->getContent()))->toBeGreaterThan(100);
});

test('U21 mixed CSV preview counts all rows, blocks confirm, downloads safe errors, and cancels cleanly', function () {
    $petugas = makeImporTestInternal('petugas', true);

    // Lompat langsung ke konfirmasi tanpa pratinjau wajib ditolak
    $this->actingAs($petugas, 'internal')
        ->post('/petugas/impor-anggota/konfirmasi', ['token' => 'palsu'])
        ->assertStatus(422);

    $csv = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '001234,Ayu Laras,ayu@example.invalid,081200000001,Mahasiswa,Sistem Informasi',
        '008765,=SUM(1+2),arif@example.invalid,081200000002,Dosen,Teknik Informatika',
    ]);
    $file = UploadedFile::fake()->createWithContent('campuran.csv', $csv);

    $this->actingAs($petugas, 'internal')
        ->post('/petugas/impor-anggota/pratinjau', ['file' => $file])
        ->assertRedirect('/petugas/impor-anggota');

    $this->actingAs($petugas, 'internal')
        ->get('/petugas/impor-anggota')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('petugas/impor-anggota')
            ->where('step', 2)
            ->where('pratinjau.ringkasan.baru', 1)
            ->where('pratinjau.ringkasan.bermasalah', 1)
            ->where('pratinjau.ringkasan.total', 2)
            ->where('pratinjau.bisa_konfirmasi', false));

    $token = session('impor_anggota_pratinjau.token');
    expect($token)->toBeString();

    $this->actingAs($petugas, 'internal')
        ->post('/petugas/impor-anggota/konfirmasi', ['token' => $token])
        ->assertStatus(422);

    $errCsvRes = $this->actingAs($petugas, 'internal')
        ->post('/petugas/impor-anggota/unduh-kesalahan');
    $errCsvRes->assertOk();
    expect($errCsvRes->getContent())->toContain('baris_sumber');

    $this->actingAs($petugas, 'internal')
        ->post('/petugas/impor-anggota/batal')
        ->assertRedirect('/petugas/impor-anggota');

    $this->actingAs($petugas, 'internal')
        ->get('/petugas/impor-anggota')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('step', 1)
            ->where('pratinjau', null));
});
