<?php

use App\Models\Anggota;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->cleanupSyntheticRows(
        anggotaIds: ['T16-MHS-01', 'T16-MHS-DENDA', 'T16-MHS-OFF', 'T16-DSN-01'],
        transaksiIds: ['T16-TX-DENDA'],
    );
    DB::table('koleksi')->where('isbn', 'like', '978-T16-%')->delete();

    Anggota::query()->create([
        'id_anggota' => 'T16-MHS-01',
        'nim_nip' => '001601',
        'nama_lengkap' => 'Mahasiswa Aktif T16',
        'email' => 't16-mhs@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T16-MHS-DENDA',
        'nim_nip' => '001602',
        'nama_lengkap' => 'Mahasiswa Denda T16',
        'email' => 't16-denda@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T16-MHS-OFF',
        'nim_nip' => '001603',
        'nama_lengkap' => 'Mahasiswa Nonaktif T16',
        'email' => 't16-off@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => false,
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T16-DSN-01',
        'nim_nip' => '1985161',
        'nama_lengkap' => 'Dosen Aktif T16',
        'email' => 't16-dsn@example.invalid',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiDsn#2026'),
    ]);

    $this->bukuA = Koleksi::query()->create([
        'isbn' => '978-T16-0001',
        'judul' => 'Struktur Data T16',
        'pengarang' => 'Penulis A',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T16-A',
        'rfid_tag_id' => 'RFID-T16-SECRET',
    ]);
    $this->bukuB = Koleksi::query()->create([
        'isbn' => '978-T16-0002',
        'judul' => 'Kalkulus T16',
        'pengarang' => 'Penulis B',
        'jenis_koleksi' => 'buku_umum',
        'jumlah_eksemplar' => 3,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-T16-B',
    ]);
    $this->bukuC = Koleksi::query()->create([
        'isbn' => '978-T16-0003',
        'judul' => 'Basis Data T16',
        'pengarang' => 'Penulis C',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T16-C',
    ]);
    $this->bukuD = Koleksi::query()->create([
        'isbn' => '978-T16-0004',
        'judul' => 'Sistem Operasi T16',
        'pengarang' => 'Penulis D',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T16-D',
    ]);
    $this->bukuHabis = Koleksi::query()->create([
        'isbn' => '978-T16-0005',
        'judul' => 'Buku Habis T16',
        'pengarang' => 'Penulis E',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 1,
        'tersedia' => 0,
        'lokasi_rak' => 'RAK-T16-H',
    ]);
    $this->referensi = Koleksi::query()->create([
        'isbn' => '978-T16-0006',
        'judul' => 'Referensi T16',
        'jenis_koleksi' => 'referensi',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-T16-R',
    ]);
    $this->digital = Koleksi::query()->create([
        'isbn' => '978-T16-0007',
        'judul' => 'E-Book T16',
        'jenis_koleksi' => 'buku_digital',
        'jumlah_eksemplar' => 0,
        'tersedia' => 0,
        'digital_file_path' => 'private/t16.pdf',
    ]);
    $this->bukuIds = [
        $this->bukuA->id_buku,
        $this->bukuB->id_buku,
        $this->bukuC->id_buku,
        $this->bukuD->id_buku,
        $this->bukuHabis->id_buku,
        $this->referensi->id_buku,
        $this->digital->id_buku,
    ];
});

afterEach(function () {
    $this->cleanupSyntheticRows(
        anggotaIds: ['T16-MHS-01', 'T16-MHS-DENDA', 'T16-MHS-OFF', 'T16-DSN-01'],
        transaksiIds: ['T16-TX-DENDA'],
        bukuIds: $this->bukuIds ?? [],
    );
});

test('guests and inactive members cannot access /pindai while active mahasiswa and dosen see accurate rules', function () {
    $this->get('/pindai')->assertRedirect('/login');

    $off = Anggota::query()->findOrFail('T16-MHS-OFF');
    $this->actingAs($off, 'web')->get('/pindai')->assertRedirect('/login');

    $mhs = Anggota::query()->findOrFail('T16-MHS-01');
    $this->actingAs($mhs, 'web')
        ->get('/pindai')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pindai/index')
            ->where('ringkasanAturan.jenis_anggota', 'mahasiswa')
            ->where('ringkasanAturan.kuota_maks', 3)
            ->where('ringkasanAturan.tarif_denda_per_hari', 1000)
            ->where('ringkasanAturan.adalah_simulasi_semester', false));

    $dsn = Anggota::query()->findOrFail('T16-DSN-01');
    $this->actingAs($dsn, 'web')
        ->get('/pindai')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pindai/index')
            ->where('ringkasanAturan.jenis_anggota', 'dosen')
            ->where('ringkasanAturan.kuota_maks', 10)
            ->where('ringkasanAturan.tarif_denda_per_hari', 0)
            ->where('ringkasanAturan.adalah_simulasi_semester', true));
});

test('U04 QR lookup rejects invalid URLs, bad formats, unknown IDs, duplicates, and hides private columns', function () {
    $mhs = Anggota::query()->findOrFail('T16-MHS-01');

    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/cari', ['kode' => 'https://attacker.example/SIMPUS:BOOK:1'])
        ->assertStatus(422)
        ->assertJsonPath('kode_kesalahan', 'URL_DITOLAK');

    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/cari', ['kode' => 'SIMPUS:BOOK:042'])
        ->assertStatus(422)
        ->assertJsonPath('kode_kesalahan', 'FORMAT_NOL_AWAL');

    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/cari', ['kode' => 'SIMPUS:BOOK:9999999'])
        ->assertStatus(404)
        ->assertJsonPath('kode_kesalahan', 'TIDAK_DITEMUKAN');

    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/cari', [
            'kode' => "SIMPUS:BOOK:{$this->bukuA->id_buku}",
            'keranjang_ids' => [$this->bukuA->id_buku],
        ])
        ->assertOk()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('duplikat', true)
        ->assertJsonPath('kode_kesalahan', 'DUPLIKAT_KERANJANG');

    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/cari', [
            'kode' => "SIMPUS:BOOK:{$this->bukuA->id_buku}",
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('buku.id_buku', $this->bukuA->id_buku)
        ->assertJsonPath('kelayakan.layak', true)
        ->assertJsonPath('kelayakan.status', 'layak')
        ->assertJsonMissingPath('buku.rfid_tag_id')
        ->assertJsonMissingPath('buku.digital_file_path');
});

test('lookup and preview enforce stock, collection type, quota, and unpaid fine rules with zero database writes', function () {
    $mhs = Anggota::query()->findOrFail('T16-MHS-01');
    $mhsDenda = Anggota::query()->findOrFail('T16-MHS-DENDA');

    // Create unpaid positive fine for T16-MHS-DENDA
    DB::table('peminjaman')->insert([
        'id_transaksi' => 'T16-TX-DENDA',
        'id_anggota' => 'T16-MHS-DENDA',
        'tanggal_pinjam' => '2026-11-01',
        'tanggal_kembali_rencana' => '2026-11-08',
        'tanggal_kembali_aktual' => '2026-11-10',
        'status' => 'dikembalikan',
        'total_denda' => 2000,
        'status_denda' => 'belum_bayar',
        'metode_deteksi' => 'qr_code',
    ]);
    DB::table('denda')->insert([
        'id_transaksi' => 'T16-TX-DENDA',
        'jumlah_hari_terlambat' => 2,
        'nominal_denda' => 2000,
        'status_pembayaran' => 'belum_bayar',
    ]);

    $snapshotBefore = [
        'peminjaman' => DB::table('peminjaman')->count(),
        'detail' => DB::table('detail_peminjaman')->count(),
        'audit' => DB::table('audit_log')->count(),
        'stok_a' => (int) Koleksi::query()->findOrFail($this->bukuA->id_buku)->tersedia,
        'stok_b' => (int) Koleksi::query()->findOrFail($this->bukuB->id_buku)->tersedia,
        'eksemplar' => Eksemplar::query()->count(),
    ];

    // Out of stock book
    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/cari', ['kode' => "SIMPUS:BOOK:{$this->bukuHabis->id_buku}"])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('kelayakan.layak', false)
        ->assertJsonPath('kelayakan.status', 'stok_habis');

    // Reference and digital rejected on lookup & preview
    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/cari', ['kode' => "SIMPUS:BOOK:{$this->referensi->id_buku}"])
        ->assertOk()
        ->assertJsonPath('kelayakan.layak', false)
        ->assertJsonPath('kelayakan.status', 'baca_di_tempat');

    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/cari', ['kode' => "SIMPUS:BOOK:{$this->digital->id_buku}"])
        ->assertOk()
        ->assertJsonPath('kelayakan.layak', false)
        ->assertJsonPath('kelayakan.status', 'digital');

    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/pratinjau', ['buku_ids' => [$this->digital->id_buku]])
        ->assertStatus(422)
        ->assertJsonPath('ok', false);

    // Valid 2-book cart preview succeeds without mutating stock
    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/pratinjau', ['buku_ids' => [$this->bukuA->id_buku, $this->bukuB->id_buku]])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('jumlah_buku', 2)
        ->assertJsonPath('siap_konfirmasi', true);

    // Exceeding mahasiswa quota (3) with 4 books rejected
    $this->actingAs($mhs, 'web')
        ->postJson('/pindai/pratinjau', [
            'buku_ids' => [
                $this->bukuA->id_buku,
                $this->bukuB->id_buku,
                $this->bukuC->id_buku,
                $this->bukuD->id_buku,
            ],
        ])
        ->assertStatus(422)
        ->assertJsonPath('ok', false);

    // Member with unpaid positive fine blocked
    $this->actingAs($mhsDenda, 'web')
        ->postJson('/pindai/pratinjau', ['buku_ids' => [$this->bukuA->id_buku]])
        ->assertStatus(422)
        ->assertJsonPath('ok', false);

    // Assert zero database writes throughout scan/preview/cancel cycle
    $snapshotAfter = [
        'peminjaman' => DB::table('peminjaman')->count(),
        'detail' => DB::table('detail_peminjaman')->count(),
        'audit' => DB::table('audit_log')->count(),
        'stok_a' => (int) Koleksi::query()->findOrFail($this->bukuA->id_buku)->tersedia,
        'stok_b' => (int) Koleksi::query()->findOrFail($this->bukuB->id_buku)->tersedia,
        'eksemplar' => Eksemplar::query()->count(),
    ];

    expect($snapshotAfter)->toBe($snapshotBefore);
});
