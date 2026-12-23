<?php

use App\Models\Anggota;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class);

function makeImporTestMember(string $jenis = 'mahasiswa', string $role = 'anggota', bool $aktif = true): Anggota
{
    $anggota = new Anggota;
    $anggota->forceFill([
        'id_anggota' => match ($role) {
            'pimpinan' => 'PMP-UJI-01',
            'petugas' => 'PTG-UJI-01',
            default => $jenis === 'dosen' ? 'DSN-UJI-01' : 'MHS-UJI-01',
        },
        'nim_nip' => match ($role) {
            'pimpinan' => '1978999',
            'petugas' => '1990999',
            default => $jenis === 'dosen' ? '008765' : '001234',
        },
        'nama_lengkap' => match ($role) {
            'pimpinan' => 'Pimpinan Uji',
            'petugas' => 'Petugas Uji',
            default => $jenis === 'dosen' ? 'Arif Raka' : 'Ayu Laras',
        },
        'email' => match ($role) {
            'pimpinan' => 'pimpinan.uji@example.invalid',
            'petugas' => 'petugas.uji@example.invalid',
            default => $jenis === 'dosen' ? 'arif@example.invalid' : 'ayu@example.invalid',
        },
        'jenis_anggota' => $jenis,
        'role' => $role,
        'status_aktif' => $aktif,
        'password_hash' => '$2y$04$examplehashnotrealnotrealnotrealnotrealnotrealnotre',
    ]);
    $anggota->exists = true;

    return $anggota;
}

test('guests are redirected to unified login and members or pimpinan are forbidden on all import routes', function () {
    $this->get('/petugas/impor-anggota')->assertRedirect('/login');

    $mhs = makeImporTestMember('mahasiswa', 'anggota');
    $dsn = makeImporTestMember('dosen', 'anggota');
    $pimpinan = makeImporTestMember('pegawai', 'pimpinan');

    foreach ([$mhs, $dsn, $pimpinan] as $actor) {
        $this->actingAs($actor, 'web')->get('/petugas/impor-anggota')->assertForbidden();
        $this->actingAs($actor, 'web')->get('/petugas/impor-anggota/template/csv')->assertForbidden();
        $this->actingAs($actor, 'web')->post('/petugas/impor-anggota/pratinjau')->assertForbidden();
        $this->actingAs($actor, 'web')->post('/petugas/impor-anggota/konfirmasi')->assertForbidden();
        $this->actingAs($actor, 'web')->post('/petugas/impor-anggota/batal')->assertForbidden();
    }
});

test('active petugas can download CSV and XLSX templates', function () {
    $petugas = makeImporTestMember('pegawai', 'petugas', true);

    $csvRes = $this->actingAs($petugas, 'web')->get('/petugas/impor-anggota/template/csv');
    $csvRes->assertOk();
    expect($csvRes->headers->get('content-type'))->toContain('text/csv');
    expect($csvRes->getContent())->toContain('001234');
    expect($csvRes->getContent())->toContain('jenis_anggota');
    expect($csvRes->getContent())->toContain('role');

    $xlsxRes = $this->actingAs($petugas, 'web')->get('/petugas/impor-anggota/template/xlsx');
    $xlsxRes->assertOk();
    expect($xlsxRes->headers->get('content-type'))->toContain('spreadsheetml.sheet');
    expect(strlen((string) $xlsxRes->getContent()))->toBeGreaterThan(100);
});

test('U21 mixed CSV preview counts all rows, blocks confirm, downloads safe errors, and cancels cleanly', function () {
    $petugas = makeImporTestMember('pegawai', 'petugas', true);

    // Lompat langsung ke konfirmasi tanpa pratinjau wajib ditolak
    $this->actingAs($petugas, 'web')
        ->post('/petugas/impor-anggota/konfirmasi', ['token' => 'palsu'])
        ->assertStatus(422);

    $csv = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,jenis_anggota,jurusan_prodi,role,status_aktif',
        '001234,Ayu Laras,ayu@example.invalid,081200000001,mahasiswa,Sistem Informasi,,aktif',
        '008765,=SUM(1+2),arif@example.invalid,081200000002,dosen,Teknik Informatika,,aktif',
    ]);
    $file = UploadedFile::fake()->createWithContent('campuran.csv', $csv);

    $this->actingAs($petugas, 'web')
        ->post('/petugas/impor-anggota/pratinjau', ['file' => $file])
        ->assertRedirect('/petugas/impor-anggota');

    $this->actingAs($petugas, 'web')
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

    $this->actingAs($petugas, 'web')
        ->post('/petugas/impor-anggota/konfirmasi', ['token' => $token])
        ->assertStatus(422);

    $errCsvRes = $this->actingAs($petugas, 'web')
        ->post('/petugas/impor-anggota/unduh-kesalahan');
    $errCsvRes->assertOk();
    expect($errCsvRes->headers->get('content-type'))->toContain('text/csv');
    expect($errCsvRes->getContent())->toContain('formula berbahaya');

    $this->actingAs($petugas, 'web')
        ->post('/petugas/impor-anggota/batal')
        ->assertRedirect('/petugas/impor-anggota');

    $this->actingAs($petugas, 'web')
        ->get('/petugas/impor-anggota')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('petugas/impor-anggota')
            ->where('step', 1)
            ->where('pratinjau', null));
});
