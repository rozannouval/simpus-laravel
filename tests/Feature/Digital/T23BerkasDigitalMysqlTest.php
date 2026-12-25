<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Koleksi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

/**
 * @return list<int>
 */
function findT23BukuIds(): array
{
    /** @var list<int> $ids */
    $ids = DB::table('koleksi')
        ->where('isbn', 'like', '978-602-230-%')
        ->pluck('id_buku')
        ->map(static fn (mixed $id): int => (int) $id)
        ->all();

    return $ids;
}

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    Storage::fake('digital');
    $this->cleanupSyntheticRows(
        anggotaIds: ['MHS-T23-01', 'MHS-T23-OFF', 'DSN-T23-01', 'PTG-T23-01', 'PMP-T23-01', 'DSN-PMP-T23'],
        bukuIds: findT23BukuIds(),
    );
});

afterEach(function () {
    $this->cleanupSyntheticRows(
        anggotaIds: ['MHS-T23-01', 'MHS-T23-OFF', 'DSN-T23-01', 'PTG-T23-01', 'PMP-T23-01', 'DSN-PMP-T23'],
        bukuIds: findT23BukuIds(),
    );
});

function seedT23Fixtures(): array
{
    $hash = Hash::make('DemoT23#2026');

    $mhs = Anggota::query()->create([
        'id_anggota' => 'MHS-T23-01',
        'nim_nip' => '20262301',
        'nama_lengkap' => 'Rafi Mahasiswa T23',
        'email' => 'rafi.t23@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $inactive = Anggota::query()->create([
        'id_anggota' => 'MHS-T23-OFF',
        'nim_nip' => '20262302',
        'nama_lengkap' => 'Nonaktif T23',
        'email' => 'off.t23@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'status_aktif' => false,
        'password_hash' => $hash,
    ]);

    $dosen = Anggota::query()->create([
        'id_anggota' => 'DSN-T23-01',
        'nim_nip' => '19852301',
        'nama_lengkap' => 'Dr. Maya Dosen T23',
        'email' => 'maya.t23@example.invalid',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $dosenPimpinan = Anggota::query()->create([
        'id_anggota' => 'DSN-PMP-T23',
        'nim_nip' => '19802301',
        'nama_lengkap' => 'Prof. Tono Dosen Pimpinan',
        'email' => 'tono.t23@example.invalid',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'pimpinan',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $petugas = Anggota::query()->create([
        'id_anggota' => 'PTG-T23-01',
        'nim_nip' => '19902301',
        'nama_lengkap' => 'Lia Petugas T23',
        'email' => 'lia.t23@example.invalid',
        'jenis_anggota' => 'pegawai',
        'role' => 'petugas',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $pimpinan = Anggota::query()->create([
        'id_anggota' => 'PMP-T23-01',
        'nim_nip' => '19782301',
        'nama_lengkap' => 'Danu Pimpinan T23',
        'email' => 'danu.t23@example.invalid',
        'jenis_anggota' => 'pegawai',
        'role' => 'pimpinan',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $pdfContent = "%PDF-1.4\n%SiMPus Synthetic PDF\n%%EOF\n";
    Storage::disk('digital')->put('ebooks/keamanan-web-t23.pdf', $pdfContent);

    $digitalBook = Koleksi::query()->create([
        'isbn' => '978-602-230-001-1',
        'judul' => 'Keamanan Aplikasi Web Modern',
        'pengarang' => 'Penulis Digital T23',
        'jenis_koleksi' => 'buku_digital',
        'jumlah_eksemplar' => 0,
        'tersedia' => 0,
        'digital_file_path' => 'ebooks/keamanan-web-t23.pdf',
    ]);

    $physicalBook = Koleksi::query()->create([
        'isbn' => '978-602-230-002-8',
        'judul' => 'Buku Fisik Biasa',
        'pengarang' => 'Penulis Fisik T23',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-T23',
    ]);

    return compact('mhs', 'inactive', 'dosen', 'dosenPimpinan', 'petugas', 'pimpinan', 'digitalBook', 'physicalBook', 'pdfContent');
}

test('U17 digital files enforce authentication, role authorization, mahasiswa daily limit, and dosen full download', function () {
    $f = seedT23Fixtures();
    $id = $f['digitalBook']->id_buku;

    // Guest & inactive rejected
    $this->get("/katalog/{$id}/baca")->assertRedirect('/login');
    $this->get("/katalog/{$id}/unduh")->assertRedirect('/login');
    $this->actingAs($f['inactive'], 'web')->get("/katalog/{$id}/baca")->assertRedirect('/login');

    // Direct storage URL must never expose private files (403 Forbidden or 404 Not Found)
    expect($this->get('/storage/digital/ebooks/keamanan-web-t23.pdf')->status())->toBeIn([403, 404]);
    expect($this->get('/storage/ebooks/keamanan-web-t23.pdf')->status())->toBeIn([403, 404]);

    // Non-digital book denied
    $this->actingAs($f['mhs'], 'web')->get("/katalog/{$f['physicalBook']->id_buku}/baca")->assertForbidden();
    $this->actingAs($f['mhs'], 'web')->get("/katalog/{$f['physicalBook']->id_buku}/unduh")->assertForbidden();

    // Pegawai pimpinan cannot read/download; pegawai petugas can read online but cannot download
    $this->actingAs($f['pimpinan'], 'web')->get("/katalog/{$id}/baca")->assertForbidden();
    $this->actingAs($f['pimpinan'], 'web')->get("/katalog/{$id}/unduh")->assertForbidden();
    $this->actingAs($f['petugas'], 'web')->get("/katalog/{$id}/baca")->assertOk();
    $this->actingAs($f['petugas'], 'web')->get("/katalog/{$id}/unduh")->assertForbidden();

    // Katalog detail exposes safe aksesDigital metadata and NEVER leaks digital_file_path
    $this->actingAs($f['mhs'], 'web')
        ->get("/katalog/{$id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/show')
            ->missing('item.digital_file_path')
            ->where('aksesDigital.tersedia_berkas', true)
            ->where('aksesDigital.boleh_baca', true)
            ->where('aksesDigital.boleh_unduh', true)
            ->where('aksesDigital.batas_unduh_harian', 2)
            ->where('aksesDigital.sisa_unduh_harian', 2));

    // Mahasiswa: inline online read + 2 daily downloads allowed, 3rd returns 429
    $readRes = $this->actingAs($f['mhs'], 'web')->get("/katalog/{$id}/baca");
    $readRes->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    expect($readRes->headers->get('Content-Disposition'))->toContain('inline;');
    expect($readRes->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

    $dl1 = $this->actingAs($f['mhs'], 'web')->get("/katalog/{$id}/unduh");
    $dl1->assertOk();
    expect($dl1->headers->get('Content-Disposition'))->toContain('attachment;')
        ->and($dl1->streamedContent())->toBe($f['pdfContent']);

    $this->actingAs($f['mhs'], 'web')->get("/katalog/{$id}/unduh")->assertOk();
    $this->actingAs($f['mhs'], 'web')->get("/katalog/{$id}/unduh")->assertStatus(429);

    expect(AuditLog::query()->where('id_anggota', $f['mhs']->id_anggota)->where('aksi', 'baca_digital')->count())->toBe(1)
        ->and(AuditLog::query()->where('id_anggota', $f['mhs']->id_anggota)->where('aksi', 'unduh_digital')->count())->toBe(2);

    // Ensure audit description never leaks raw filesystem path
    $auditDesc = (string) AuditLog::query()->where('id_anggota', $f['mhs']->id_anggota)->where('aksi', 'unduh_digital')->value('deskripsi');
    expect($auditDesc)->not->toContain('ebooks/keamanan-web-t23.pdf');

    // Dosen & dosen+pimpinan: full downloads allowed past mahasiswa limit with license header
    for ($i = 0; $i < 3; $i++) {
        $this->actingAs($f['dosen'], 'web')
            ->get("/katalog/{$id}/unduh")
            ->assertOk()
            ->assertHeader('X-Simpus-Lisensi-Cetak', 'sesuai-lisensi-dosen');
    }
    $this->actingAs($f['dosenPimpinan'], 'web')
        ->get("/katalog/{$id}/unduh")
        ->assertOk()
        ->assertHeader('X-Simpus-Lisensi-Cetak', 'sesuai-lisensi-dosen');
});

test('U17 rejects traversal, absolute, URL, wrong-extension, and missing digital paths safely', function () {
    $f = seedT23Fixtures();
    $maliciousPaths = [
        '../secret.pdf',
        'ebooks/../../.env',
        '/etc/passwd',
        'http://evil.invalid/book.pdf',
        'C:\\Windows\\secret.pdf',
        "ebooks/test\0.pdf",
        'ebooks/shell.php',
        'ebooks/tidak-ada.pdf',
        '',
    ];

    foreach ($maliciousPaths as $path) {
        $f['digitalBook']->update(['digital_file_path' => $path]);

        $this->actingAs($f['mhs'], 'web')->get("/katalog/{$f['digitalBook']->id_buku}/baca")->assertNotFound();
        $this->actingAs($f['mhs'], 'web')->get("/katalog/{$f['digitalBook']->id_buku}/unduh")->assertNotFound();
    }

    // Confirm catalog detail shows tersedia_berkas=false without throwing or leaking path
    $this->actingAs($f['mhs'], 'web')
        ->get("/katalog/{$f['digitalBook']->id_buku}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('item.digital_file_path')
            ->where('aksesDigital.tersedia_berkas', false));
});
