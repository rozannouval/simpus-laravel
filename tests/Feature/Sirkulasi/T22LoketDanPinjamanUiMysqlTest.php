<?php

use App\Models\Anggota;
use App\Models\Denda;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\WaitingList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

/**
 * @return list<int>
 */
function findT22BukuIds(): array
{
    /** @var list<int> $ids */
    $ids = DB::table('koleksi')
        ->where('isbn', 'like', '978-602-220-%')
        ->pluck('id_buku')
        ->map(static fn (mixed $id): int => (int) $id)
        ->all();

    return $ids;
}

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->cleanupSyntheticRows(
        anggotaIds: ['MHS-T22-01', 'MHS-T22-02', 'DSN-T22-01', 'PTG-T22-01', 'PMP-T22-01'],
        bukuIds: findT22BukuIds(),
    );
});

afterEach(function () {
    $this->cleanupSyntheticRows(
        anggotaIds: ['MHS-T22-01', 'MHS-T22-02', 'DSN-T22-01', 'PTG-T22-01', 'PMP-T22-01'],
        bukuIds: findT22BukuIds(),
    );
});

function seedT22Fixtures(): array
{
    $hash = Hash::make('DemoT22#2026');

    $mhs1 = Anggota::query()->create([
        'id_anggota' => 'MHS-T22-01',
        'nim_nip' => '20262201',
        'nama_lengkap' => 'Nadia Mahasiswa T22',
        'email' => 'nadia.t22@example.invalid',
        'no_telepon' => '081200002201',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $mhs2 = Anggota::query()->create([
        'id_anggota' => 'MHS-T22-02',
        'nim_nip' => '20262202',
        'nama_lengkap' => 'Omar Mahasiswa T22',
        'email' => 'omar.t22@example.invalid',
        'no_telepon' => '081200002202',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $dosen = Anggota::query()->create([
        'id_anggota' => 'DSN-T22-01',
        'nim_nip' => '19852201',
        'nama_lengkap' => 'Dr. Ratna Dosen T22',
        'email' => 'ratna.t22@example.invalid',
        'no_telepon' => '081200002203',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $petugas = Anggota::query()->create([
        'id_anggota' => 'PTG-T22-01',
        'nim_nip' => '19902201',
        'nama_lengkap' => 'Wulan Petugas T22',
        'email' => 'wulan.t22@example.invalid',
        'no_telepon' => '081200002204',
        'jenis_anggota' => 'pegawai',
        'jurusan_prodi' => null,
        'role' => 'petugas',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $pimpinan = Anggota::query()->create([
        'id_anggota' => 'PMP-T22-01',
        'nim_nip' => '19782201',
        'nama_lengkap' => 'Hadi Pimpinan T22',
        'email' => 'hadi.t22@example.invalid',
        'no_telepon' => '081200002205',
        'jenis_anggota' => 'pegawai',
        'jurusan_prodi' => null,
        'role' => 'pimpinan',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $book = Koleksi::query()->create([
        'isbn' => '978-602-220-001-1',
        'judul' => 'Pemrograman Web Terpadu T22',
        'pengarang' => 'Penulis T22',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-T22-A',
    ]);

    Eksemplar::query()->create([
        'id_buku' => $book->id_buku,
        'kode_inventaris' => 'INV-T22-1A',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);

    return compact('mhs1', 'mhs2', 'dosen', 'petugas', 'pimpinan', 'book');
}

test('T22 authorization blocks guests, members, and pimpinan from loket sirkulasi and pegawai from member mutations', function () {
    $f = seedT22Fixtures();

    $this->get('/petugas/sirkulasi')->assertRedirect('/login');
    $this->post('/petugas/sirkulasi/pinjam-manual', [
        'nim_nip' => $f['mhs1']->nim_nip,
        'buku_ids' => [$f['book']->id_buku],
    ])->assertRedirect('/login');

    $this->actingAs($f['mhs1'], 'web')->get('/petugas/sirkulasi')->assertForbidden();
    $this->actingAs($f['pimpinan'], 'web')->get('/petugas/sirkulasi')->assertForbidden();
    $this->actingAs($f['pimpinan'], 'web')->post('/petugas/sirkulasi/pinjam-manual', [
        'nim_nip' => $f['mhs1']->nim_nip,
        'buku_ids' => [$f['book']->id_buku],
    ])->assertForbidden();

    // Pegawai tidak memiliki hak peminjaman / antrean otomatis
    $this->actingAs($f['petugas'], 'web')->post('/pinjaman/antrean', [
        'id_buku' => $f['book']->id_buku,
    ])->assertForbidden();
});

test('T22 full lifecycle from empty through manual loan, receipt, extend, waitlist priority, overdue, return, and fine payment', function () {
    $f = seedT22Fixtures();
    $sekarang = CarbonImmutable::now('Asia/Jakarta')->startOfDay();

    // 1. Kondisi kosong
    $this->actingAs($f['mhs1'], 'web')
        ->get('/pinjaman')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pinjaman/index')
            ->where('ringkasan.aktif_count', 0)
            ->where('ringkasan.riwayat_count', 0)
            ->where('ringkasan.antrean_count', 0)
            ->where('ringkasan.denda_belum_bayar_total', 0));

    $this->actingAs($f['petugas'], 'web')
        ->get('/petugas/sirkulasi')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('petugas/sirkulasi/index')
            ->where('ringkasan.aktif_count', 0)
            ->where('ringkasan.terlambat_count', 0));

    // 2. Petugas membuat peminjaman manual
    $this->actingAs($f['petugas'], 'web')
        ->post('/petugas/sirkulasi/pinjam-manual', [
            'nim_nip' => $f['mhs1']->nim_nip,
            'buku_ids' => [$f['book']->id_buku],
        ])
        ->assertRedirect(route('petugas.sirkulasi.index', ['tab' => 'aktif']));

    $loan = Peminjaman::query()->where('id_anggota', $f['mhs1']->id_anggota)->firstOrFail();
    expect($loan->metode_deteksi)->toBe('manual')
        ->and($loan->petugas_id)->toBe($f['petugas']->id_anggota)
        ->and($f['book']->fresh()?->tersedia)->toBe(0);

    // 3. Anggota membuka bukti transaksi (memverifikasi perbaikan petugas:id_anggota,nama_lengkap)
    $this->actingAs($f['mhs1'], 'web')
        ->get("/pinjaman/{$loan->id_transaksi}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pinjaman/show')
            ->where('bukti.petugas_nama', $f['petugas']->nama_lengkap)
            ->where('bukti.bisa_diperpanjang', true)
            ->where('bukti.jumlah_extend', 0));

    // 4. Anggota lain mendaftar antrean dari katalog -> memblokir perpanjangan mhs1
    $this->actingAs($f['mhs2'], 'web')
        ->get("/katalog/{$f['book']->id_buku}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('katalog/show')
            ->where('antreanSaya', null));

    $this->actingAs($f['mhs2'], 'web')
        ->post('/pinjaman/antrean', ['id_buku' => $f['book']->id_buku])
        ->assertRedirect(route('pinjaman.index', ['tab' => 'antrean']));

    $waitMhs2 = WaitingList::query()
        ->where('id_buku', $f['book']->id_buku)
        ->where('id_anggota', $f['mhs2']->id_anggota)
        ->firstOrFail();

    $this->actingAs($f['mhs2'], 'web')
        ->get("/katalog/{$f['book']->id_buku}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('antreanSaya.id_waitlist', $waitMhs2->id_waitlist)
            ->where('antreanSaya.status', 'menunggu'));

    // Perpanjangan mhs1 diblokir karena ada antrean orang lain
    $this->actingAs($f['mhs1'], 'web')
        ->get('/pinjaman')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pinjamanAktif.0.bisa_diperpanjang', false));

    $this->actingAs($f['mhs1'], 'web')
        ->post("/pinjaman/{$loan->id_transaksi}/perpanjang")
        ->assertSessionHasErrors('perpanjangan');

    // mhs2 membatalkan antrean -> perpanjangan mhs1 terbuka kembali
    $this->actingAs($f['mhs2'], 'web')
        ->post("/pinjaman/antrean/{$waitMhs2->id_waitlist}/batal")
        ->assertRedirect();
    expect($waitMhs2->fresh()?->status)->toBe('dibatalkan');

    // 5. Perpanjangan ke-1 dan ke-2 berhasil, ke-3 ditolak
    $expectedDue1 = $sekarang->addDays(14)->toDateString();
    $expectedDue2 = $sekarang->addDays(21)->toDateString();

    $this->actingAs($f['mhs1'], 'web')
        ->post("/pinjaman/{$loan->id_transaksi}/perpanjang")
        ->assertSessionHasNoErrors();
    expect($loan->fresh()?->tanggal_kembali_rencana->toDateString())->toBe($expectedDue1)
        ->and($loan->fresh()?->jumlah_extend)->toBe(1);

    $this->actingAs($f['mhs1'], 'web')
        ->post("/pinjaman/{$loan->id_transaksi}/perpanjang")
        ->assertSessionHasNoErrors();
    expect($loan->fresh()?->tanggal_kembali_rencana->toDateString())->toBe($expectedDue2)
        ->and($loan->fresh()?->jumlah_extend)->toBe(2);

    $this->actingAs($f['mhs1'], 'web')
        ->post("/pinjaman/{$loan->id_transaksi}/perpanjang")
        ->assertSessionHasErrors('perpanjangan');

    // 6. Simulasikan pinjaman terlambat 3 hari + dosen masuk antrean agar otomatis mendapat alokasi saat buku kembali
    $loan->update([
        'tanggal_pinjam' => $sekarang->subDays(10)->toDateString(),
        'tanggal_kembali_rencana' => $sekarang->subDays(3)->toDateString(),
        'jumlah_extend' => 0,
    ]);

    $this->actingAs($f['dosen'], 'web')
        ->post('/pinjaman/antrean', ['id_buku' => $f['book']->id_buku])
        ->assertRedirect(route('pinjaman.index', ['tab' => 'antrean']));

    $this->actingAs($f['mhs1'], 'web')
        ->get('/pinjaman')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pinjamanAktif.0.status_efektif', 'terlambat')
            ->where('pinjamanAktif.0.estimasi_denda_berjalan', 3000)
            ->where('pinjamanAktif.0.bisa_diperpanjang', false));

    // 7. Petugas verifikasi pengembalian fisik (kondisi baik) -> denda Rp3.000 belum_bayar & antrean dosen jadi 'tersedia'
    $this->actingAs($f['petugas'], 'web')
        ->post("/petugas/sirkulasi/{$loan->id_transaksi}/kembali", [
            'kondisi_per_buku' => [$f['book']->id_buku => 'baik'],
        ])
        ->assertSessionHasNoErrors();

    $denda = Denda::query()->where('id_transaksi', $loan->id_transaksi)->firstOrFail();
    $waitDosen = WaitingList::query()
        ->where('id_buku', $f['book']->id_buku)
        ->where('id_anggota', $f['dosen']->id_anggota)
        ->firstOrFail();

    expect($loan->fresh()?->status)->toBe('dikembalikan')
        ->and($loan->fresh()?->status_denda)->toBe('belum_bayar')
        ->and($denda->nominal_denda)->toBe('3000.00')
        ->and($denda->status_pembayaran)->toBe('belum_bayar')
        ->and($f['book']->fresh()?->tersedia)->toBe(1)
        ->and($waitDosen->status)->toBe('tersedia');

    // 8. Petugas mencatat pelunasan penuh via transfer
    $this->actingAs($f['petugas'], 'web')
        ->post("/petugas/sirkulasi/{$loan->id_transaksi}/bayar-denda", [
            'metode_pembayaran' => 'transfer',
            'nominal_bayar' => 3000,
        ])
        ->assertSessionHasNoErrors();

    expect($denda->fresh()?->status_pembayaran)->toBe('lunas')
        ->and($denda->fresh()?->metode_pembayaran)->toBe('transfer')
        ->and($loan->fresh()?->status_denda)->toBe('sudah_bayar');

    // 9. Anggota melihat tab Denda (lunas) dan tab Riwayat (dikembalikan)
    $this->actingAs($f['mhs1'], 'web')
        ->get('/pinjaman?tab=denda')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ringkasan.aktif_count', 0)
            ->where('ringkasan.riwayat_count', 1)
            ->where('ringkasan.denda_belum_bayar_total', 0)
            ->where('ringkasan.denda_lunas_total', 3000)
            ->where('denda.0.status_pembayaran', 'lunas')
            ->where('denda.0.metode_pembayaran', 'transfer'));
});
