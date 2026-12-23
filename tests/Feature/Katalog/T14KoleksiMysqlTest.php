<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\PenggunaInternal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->createdBukuIds = [];
    $this->cleanupSyntheticRows(
        anggotaIds: ['T14-MHS-01'],
        transaksiIds: ['T14-TX-01', 'T14-TX-02'],
        penggunaIds: ['T14-PTG-01', 'T14-PMP-01'],
    );
    DB::table('koleksi')->where('isbn', 'like', '978-T14-%')->delete();
    DB::table('audit_log')->where('id_pengguna_internal', 'T14-PTG-01')->delete();

    PenggunaInternal::query()->create([
        'id_pengguna' => 'T14-PTG-01',
        'nip' => '1990141',
        'nama_lengkap' => 'Petugas T14',
        'email' => 't14-ptg@example.invalid',
        'role' => 'petugas',
        'password_hash' => Hash::make('SandiPtg#2026'),
        'status_aktif' => true,
    ]);

    PenggunaInternal::query()->create([
        'id_pengguna' => 'T14-PMP-01',
        'nip' => '1978141',
        'nama_lengkap' => 'Pimpinan T14',
        'email' => 't14-pmp@example.invalid',
        'role' => 'pimpinan',
        'password_hash' => Hash::make('SandiPmp#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T14-MHS-01',
        'nim_nip' => '001401',
        'nama_lengkap' => 'Mahasiswa T14',
        'email' => 't14-mhs@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Teknik Informatika',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);
});

afterEach(function () {
    $allT14BookIds = DB::table('koleksi')
        ->where('isbn', 'like', '978-T14-%')
        ->pluck('id_buku')
        ->map(static fn (mixed $id): int => (int) $id)
        ->all();

    $bukuIds = array_values(array_unique(array_merge($this->createdBukuIds ?? [], $allT14BookIds)));

    $this->cleanupSyntheticRows(
        anggotaIds: ['T14-MHS-01'],
        transaksiIds: ['T14-TX-01', 'T14-TX-02'],
        penggunaIds: ['T14-PTG-01', 'T14-PMP-01'],
        bukuIds: $bukuIds,
    );
});

test('U03 member catalog reads real MySQL rows, combines filters, hides private columns, and blocks reference borrowing', function () {
    $mhs = Anggota::query()->findOrFail('T14-MHS-01');

    $komputer = Koleksi::query()->create([
        'isbn' => '978-T14-0001',
        'judul' => 'Algoritma Lanjutan T14',
        'pengarang' => 'Penulis T14',
        'jenis_koleksi' => 'buku_komputer',
        'kategori' => 'Algoritma',
        'jumlah_eksemplar' => 3,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T14-01',
        'rfid_tag_id' => 'RFID-SECRET-T14',
        'digital_file_path' => 'private/secret.pdf',
    ]);
    $referensi = Koleksi::query()->create([
        'isbn' => '978-T14-0002',
        'judul' => 'Ensiklopedia Referensi T14',
        'pengarang' => 'Tim Referensi',
        'jenis_koleksi' => 'referensi',
        'kategori' => 'Referensi',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-T14-REF',
    ]);
    $this->createdBukuIds = [$komputer->id_buku, $referensi->id_buku];

    $this->actingAs($mhs, 'web')
        ->get('/katalog?q=978-T14-0001&jenis=buku_komputer&tersedia=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/index')
            ->where('isSyntheticDemo', false)
            ->has('koleksi', 1)
            ->where('koleksi.0.id_buku', $komputer->id_buku)
            ->missing('koleksi.0.rfid_tag_id')
            ->missing('koleksi.0.digital_file_path'));

    $this->actingAs($mhs, 'web')
        ->get("/katalog/{$referensi->id_buku}?jenis=referensi")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/show')
            ->where('isSyntheticDemo', false)
            ->where('item.jenis_koleksi', 'referensi')
            ->missing('item.rfid_tag_id')
            ->missing('item.digital_file_path'));

    // Direct request to preview/borrow a reference collection must be rejected server-side
    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/pratinjau', ['buku_ids' => [$referensi->id_buku]])
        ->assertStatus(422)
        ->assertJsonPath('ok', false);

    expect(DB::table('peminjaman')->count())->toBe(0);
    expect((int) Koleksi::query()->findOrFail($referensi->id_buku)->tersedia)->toBe(1);
});

test('U30 catalog query count stays constant between 10 and 40 books without N+1 queries', function () {
    $mhs = Anggota::query()->findOrFail('T14-MHS-01');

    for ($i = 1; $i <= 10; $i++) {
        $row = Koleksi::query()->create([
            'isbn' => sprintf('978-T14-B%02d', $i),
            'judul' => "Buku Benchmark {$i}",
            'pengarang' => 'Penulis Uji',
            'jenis_koleksi' => $i % 2 === 0 ? 'buku_komputer' : 'buku_umum',
            'jumlah_eksemplar' => 2,
            'tersedia' => 1,
            'lokasi_rak' => "RAK-BM-{$i}",
        ]);
        $this->createdBukuIds[] = $row->id_buku;
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($mhs, 'web')->get('/katalog?per_page=12')->assertOk();
    $queries10 = count(DB::getQueryLog());
    DB::disableQueryLog();

    for ($i = 11; $i <= 40; $i++) {
        $row = Koleksi::query()->create([
            'isbn' => sprintf('978-T14-B%02d', $i),
            'judul' => "Buku Benchmark {$i}",
            'pengarang' => 'Penulis Uji',
            'jenis_koleksi' => $i % 2 === 0 ? 'buku_komputer' : 'buku_umum',
            'jumlah_eksemplar' => 2,
            'tersedia' => 1,
            'lokasi_rak' => "RAK-BM-{$i}",
        ]);
        $this->createdBukuIds[] = $row->id_buku;
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($mhs, 'web')->get('/katalog?per_page=12')->assertOk();
    $queries40 = count(DB::getQueryLog());
    DB::disableQueryLog();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($mhs, 'web')->get('/katalog?jenis=buku_komputer&tersedia=1&per_page=12')->assertOk();
    $queries40Filtered = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries10)->toBeLessThanOrEqual(4)
        ->and($queries40)->toBe($queries10)
        ->and($queries40Filtered)->toBeLessThanOrEqual(5);
});

test('guests, members, and pimpinan are denied access to all petugas koleksi routes', function () {
    $buku = Koleksi::query()->create([
        'isbn' => '978-T14-RBAC',
        'judul' => 'Buku RBAC T14',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
    ]);
    $this->createdBukuIds[] = $buku->id_buku;

    $mhs = Anggota::query()->findOrFail('T14-MHS-01');
    $pimpinan = PenggunaInternal::query()->findOrFail('T14-PMP-01');

    $this->get('/petugas/koleksi')->assertRedirect('/login');
    $this->get('/petugas/koleksi/buat')->assertRedirect('/login');

    $this->actingAs($mhs, 'web')->get('/petugas/koleksi')->assertForbidden();
    $this->actingAs($mhs, 'web')->post('/petugas/koleksi', ['judul' => 'Coba'])->assertForbidden();

    $this->actingAs($pimpinan, 'internal')->get('/petugas/koleksi')->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->get('/petugas/koleksi/buat')->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->post('/petugas/koleksi', ['judul' => 'Coba'])->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->get("/petugas/koleksi/{$buku->id_buku}")->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->patch("/petugas/koleksi/{$buku->id_buku}", ['judul' => 'Coba'])->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->delete("/petugas/koleksi/{$buku->id_buku}")->assertForbidden();
    $this->actingAs($pimpinan, 'internal')->get("/petugas/koleksi/{$buku->id_buku}/label-qr")->assertForbidden();
});

test('petugas can create, validate stock and covers, update with old cover cleanup, and normalize digital stock', function () {
    Storage::fake('public');
    $petugas = PenggunaInternal::query()->findOrFail('T14-PTG-01');

    // Invalid stock, year, digital_file_path, and SVG cover rejected
    $this->actingAs($petugas, 'internal')
        ->post('/petugas/koleksi', [
            'judul' => 'Invalid T14',
            'jenis_koleksi' => 'buku_komputer',
            'tahun_terbit' => 1800,
            'jumlah_eksemplar' => 2,
            'tersedia' => 5,
            'digital_file_path' => 'hack/path.pdf',
            'cover' => UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml'),
        ])
        ->assertSessionHasErrors(['tahun_terbit', 'tersedia', 'digital_file_path', 'cover']);

    // Create physical book with valid PNG cover
    $firstCover = UploadedFile::fake()->image('cover1.png', 200, 300);
    $this->actingAs($petugas, 'internal')
        ->post('/petugas/koleksi', [
            'isbn' => '978-T14-CRUD1',
            'judul' => 'Pemrograman Web T14',
            'pengarang' => 'Budi T14',
            'jenis_koleksi' => 'buku_komputer',
            'tahun_terbit' => 2026,
            'jumlah_eksemplar' => 3,
            'tersedia' => 3,
            'lokasi_rak' => 'RAK-T14-WEB',
            'cover' => $firstCover,
        ])
        ->assertRedirect();

    $buku = Koleksi::query()->where('isbn', '978-T14-CRUD1')->firstOrFail();
    $this->createdBukuIds[] = $buku->id_buku;
    $oldCoverPath = $buku->cover_image;
    expect($oldCoverPath)->not->toBeNull();
    Storage::disk('public')->assertExists($oldCoverPath);

    // Replace cover via POST + _method=patch
    $secondCover = UploadedFile::fake()->image('cover2.png', 200, 300);
    $this->actingAs($petugas, 'internal')
        ->post("/petugas/koleksi/{$buku->id_buku}", [
            '_method' => 'patch',
            'isbn' => '978-T14-CRUD1',
            'judul' => 'Pemrograman Web Edisi 2',
            'jenis_koleksi' => 'buku_komputer',
            'jumlah_eksemplar' => 4,
            'tersedia' => 4,
            'lokasi_rak' => 'RAK-T14-WEB',
            'cover' => $secondCover,
        ])
        ->assertRedirect("/petugas/koleksi/{$buku->id_buku}");

    $buku->refresh();
    expect($buku->judul)->toBe('Pemrograman Web Edisi 2')
        ->and($buku->cover_image)->not->toBe($oldCoverPath);
    Storage::disk('public')->assertMissing($oldCoverPath);
    Storage::disk('public')->assertExists($buku->cover_image);

    // Remove cover with hapus_sampul
    $storedSecond = $buku->cover_image;
    $this->actingAs($petugas, 'internal')
        ->patch("/petugas/koleksi/{$buku->id_buku}", [
            'isbn' => '978-T14-CRUD1',
            'judul' => 'Pemrograman Web Edisi 2',
            'jenis_koleksi' => 'buku_komputer',
            'jumlah_eksemplar' => 4,
            'tersedia' => 4,
            'hapus_sampul' => true,
        ])
        ->assertRedirect("/petugas/koleksi/{$buku->id_buku}");
    $buku->refresh();
    expect($buku->cover_image)->toBeNull();
    Storage::disk('public')->assertMissing($storedSecond);

    // Digital book normalizes stock to 0/0 and clears rak
    $this->actingAs($petugas, 'internal')
        ->post('/petugas/koleksi', [
            'isbn' => '978-T14-DIG1',
            'judul' => 'E-Book T14',
            'jenis_koleksi' => 'buku_digital',
            'jumlah_eksemplar' => 5,
            'tersedia' => 5,
            'lokasi_rak' => 'RAK-SALAH',
        ])
        ->assertRedirect();

    $digital = Koleksi::query()->where('isbn', '978-T14-DIG1')->firstOrFail();
    $this->createdBukuIds[] = $digital->id_buku;
    expect($digital->jumlah_eksemplar)->toBe(0)
        ->and($digital->tersedia)->toBe(0)
        ->and($digital->lokasi_rak)->toBeNull();

    expect(AuditLog::query()->where('id_pengguna_internal', 'T14-PTG-01')->where('aksi', 'tambah_koleksi')->count())->toBe(2);
});

test('petugas cannot reduce total below borrowed count, exceed available limit, change borrowed type, or delete books with history or queue', function () {
    Storage::fake('public');
    $petugas = PenggunaInternal::query()->findOrFail('T14-PTG-01');

    // Create book with 3 copies, 2 actively borrowed
    $buku = Koleksi::query()->create([
        'isbn' => '978-T14-LOCK',
        'judul' => 'Buku Dilindungi T14',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 3,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-T14-LCK',
    ]);
    $this->createdBukuIds[] = $buku->id_buku;

    $eks1 = Eksemplar::query()->create(['id_buku' => $buku->id_buku, 'kode_inventaris' => 'INV-T14-001', 'status' => 'dipinjam']);
    $eks2 = Eksemplar::query()->create(['id_buku' => $buku->id_buku, 'kode_inventaris' => 'INV-T14-002', 'status' => 'dipinjam']);
    Eksemplar::query()->create(['id_buku' => $buku->id_buku, 'kode_inventaris' => 'INV-T14-003', 'status' => 'tersedia']);

    DB::table('peminjaman')->insert([
        'id_transaksi' => 'T14-TX-01',
        'id_anggota' => 'T14-MHS-01',
        'tanggal_pinjam' => '2026-12-20',
        'tanggal_kembali_rencana' => '2026-12-27',
        'status' => 'dipinjam',
        'metode_deteksi' => 'qr_code',
    ]);
    DB::table('detail_peminjaman')->insert([
        ['id_transaksi' => 'T14-TX-01', 'id_buku' => $buku->id_buku, 'id_eksemplar' => $eks1->id_eksemplar, 'status_detail' => 'dipinjam'],
        ['id_transaksi' => 'T14-TX-01', 'id_buku' => $buku->id_buku, 'id_eksemplar' => $eks2->id_eksemplar, 'status_detail' => 'dipinjam'],
    ]);

    // Reducing total to 1 (< 2 borrowed) rejected
    $this->actingAs($petugas, 'internal')
        ->patch("/petugas/koleksi/{$buku->id_buku}", [
            'judul' => $buku->judul,
            'jenis_koleksi' => 'buku_komputer',
            'jumlah_eksemplar' => 1,
            'tersedia' => 1,
        ])
        ->assertSessionHasErrors('jumlah_eksemplar');

    // Setting tersedia to 2 (> 3 - 2 = 1) rejected
    $this->actingAs($petugas, 'internal')
        ->patch("/petugas/koleksi/{$buku->id_buku}", [
            'judul' => $buku->judul,
            'jenis_koleksi' => 'buku_komputer',
            'jumlah_eksemplar' => 3,
            'tersedia' => 2,
        ])
        ->assertSessionHasErrors('tersedia');

    // Changing type to referensi while borrowed rejected
    $this->actingAs($petugas, 'internal')
        ->patch("/petugas/koleksi/{$buku->id_buku}", [
            'judul' => $buku->judul,
            'jenis_koleksi' => 'referensi',
            'jumlah_eksemplar' => 3,
            'tersedia' => 1,
        ])
        ->assertSessionHasErrors('jenis_koleksi');

    // Increasing total to 4 and tersedia to 2 succeeds
    $this->actingAs($petugas, 'internal')
        ->patch("/petugas/koleksi/{$buku->id_buku}", [
            'judul' => $buku->judul,
            'jenis_koleksi' => 'buku_komputer',
            'jumlah_eksemplar' => 4,
            'tersedia' => 2,
        ])
        ->assertRedirect("/petugas/koleksi/{$buku->id_buku}");
    expect($buku->fresh()->jumlah_eksemplar)->toBe(4)->and($buku->fresh()->tersedia)->toBe(2);

    // Delete blocked by loan history
    $this->actingAs($petugas, 'internal')
        ->delete("/petugas/koleksi/{$buku->id_buku}")
        ->assertSessionHasErrors('hapus');
    expect(Koleksi::query()->find($buku->id_buku))->not->toBeNull();

    // Delete blocked by waiting_list
    $queued = Koleksi::query()->create([
        'isbn' => '978-T14-WAIT',
        'judul' => 'Buku Antrean T14',
        'jenis_koleksi' => 'buku_umum',
        'jumlah_eksemplar' => 1,
        'tersedia' => 0,
    ]);
    $this->createdBukuIds[] = $queued->id_buku;
    DB::table('waiting_list')->insert([
        'id_buku' => $queued->id_buku,
        'id_anggota' => 'T14-MHS-01',
        'status' => 'menunggu',
    ]);
    $this->actingAs($petugas, 'internal')
        ->delete("/petugas/koleksi/{$queued->id_buku}")
        ->assertSessionHasErrors('hapus');
    expect(Koleksi::query()->find($queued->id_buku))->not->toBeNull();

    // Clean book without history/queue/non-available copies can be deleted along with its cover
    $coverPath = UploadedFile::fake()->image('clean.png', 100, 150)->store('covers', 'public');
    $clean = Koleksi::query()->create([
        'isbn' => '978-T14-CLEAN',
        'judul' => 'Buku Bersih T14',
        'jenis_koleksi' => 'buku_umum',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'cover_image' => $coverPath,
    ]);
    $this->createdBukuIds[] = $clean->id_buku;

    $this->actingAs($petugas, 'internal')
        ->delete("/petugas/koleksi/{$clean->id_buku}")
        ->assertRedirect('/petugas/koleksi');

    expect(Koleksi::query()->find($clean->id_buku))->toBeNull();
    Storage::disk('public')->assertMissing($coverPath);
    expect(AuditLog::query()->where('id_pengguna_internal', 'T14-PTG-01')->where('aksi', 'hapus_koleksi')->exists())->toBeTrue();
});
