<?php

use App\Mail\NotifikasiSimpusMail;
use App\Mail\UndanganAktivasiAnggota;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Denda;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\WaitingList;
use App\Services\Auth\AktivasiAksesPertamaService;
use App\Services\Notifikasi\LayananNotifikasiSimulasiService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

/**
 * @return list<int>
 */
function findT31BukuIds(): array
{
    /** @var list<int> $ids */
    $ids = DB::table('koleksi')
        ->where('isbn', 'like', '978-T31-%')
        ->pluck('id_buku')
        ->map(static fn (mixed $id): int => (int) $id)
        ->all();

    return $ids;
}

/**
 * @return list<string>
 */
function findT31AnggotaIds(): array
{
    /** @var list<string> $imported */
    $imported = DB::table('anggota')
        ->where('nim_nip', '003101')
        ->pluck('id_anggota')
        ->map(static fn (mixed $id): string => (string) $id)
        ->all();

    return array_values(array_unique(array_merge([
        'T31-PTG-01',
        'T31-PMP-01',
        'T31-DSN-01',
        'T31-MHS-01',
        'T31-DSN-PMP',
        'T31-DSN-PTG',
    ], $imported)));
}

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    Cache::flush();
    Storage::disk('digital')->deleteDirectory('t31');
    $this->cleanupSyntheticRows(
        anggotaIds: findT31AnggotaIds(),
        bukuIds: findT31BukuIds(),
    );
});

afterEach(function () {
    Storage::disk('digital')->deleteDirectory('t31');
    $this->cleanupSyntheticRows(
        anggotaIds: findT31AnggotaIds(),
        bukuIds: findT31BukuIds(),
    );
});

/**
 * @return array{petugas: Anggota, pimpinan: Anggota, dosen: Anggota, mhs: Anggota}
 */
function seedT31CoreActors(): array
{
    $hash = Hash::make('SandiT31#2026');

    $petugas = Anggota::query()->create([
        'id_anggota' => 'T31-PTG-01',
        'nim_nip' => '19903101',
        'nama_lengkap' => 'Petugas Integrasi T31',
        'email' => 'ptg-t31@example.invalid',
        'no_telepon' => '081200310001',
        'jenis_anggota' => 'pegawai',
        'jurusan_prodi' => null,
        'role' => 'petugas',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    $pimpinan = Anggota::query()->create([
        'id_anggota' => 'T31-PMP-01',
        'nim_nip' => '19783101',
        'nama_lengkap' => 'Pimpinan Integrasi T31',
        'email' => 'pmp-t31@example.invalid',
        'no_telepon' => '081200310002',
        'jenis_anggota' => 'pegawai',
        'jurusan_prodi' => null,
        'role' => 'pimpinan',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    $dosen = Anggota::query()->create([
        'id_anggota' => 'T31-DSN-01',
        'nim_nip' => '19853101',
        'nama_lengkap' => 'Dosen Integrasi T31',
        'email' => 'dsn-t31@example.invalid',
        'no_telepon' => '081200310003',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    $mhs = Anggota::query()->create([
        'id_anggota' => 'T31-MHS-01',
        'nim_nip' => '20243101',
        'nama_lengkap' => 'Mahasiswa Integrasi T31',
        'email' => 'mhs-t31@example.invalid',
        'no_telepon' => '081200310004',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    return compact('petugas', 'pimpinan', 'dosen', 'mhs');
}

function createT31DigitalBook(): Koleksi
{
    Storage::disk('digital')->put('t31/panduan-t31.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF\n");

    return Koleksi::query()->create([
        'isbn' => '978-T31-DIG1',
        'judul' => 'E-Book Integrasi T31',
        'pengarang' => 'Penulis Digital T31',
        'tahun_terbit' => 2026,
        'jenis_koleksi' => 'buku_digital',
        'jumlah_eksemplar' => 0,
        'tersedia' => 0,
        'lokasi_rak' => null,
        'digital_file_path' => 't31/panduan-t31.pdf',
    ]);
}

test('public routes stay closed and cross-actor authorization matrix enforces strict boundaries', function () {
    $actors = seedT31CoreActors();
    $digital = createT31DigitalBook();

    // Guest: starter registration/reset closed, login redirects
    $this->get('/register')->assertNotFound();
    $this->get('/forgot-password')->assertNotFound();
    $this->get('/reset-password')->assertNotFound();
    $this->get('/')->assertRedirect('/login');
    $this->get('/internal/login')->assertRedirect('/login');

    $protectedUrls = [
        '/dashboard',
        '/katalog',
        '/pindai',
        '/pinjaman',
        '/settings/profile',
        '/settings/security',
        '/internal/dashboard',
        '/internal/laporan',
        '/internal/laporan/ekspor/pdf',
        '/petugas/sirkulasi',
        '/petugas/koleksi',
        '/petugas/anggota',
        '/petugas/impor-anggota',
        "/katalog/{$digital->id_buku}/baca",
        "/katalog/{$digital->id_buku}/unduh",
    ];
    foreach ($protectedUrls as $url) {
        $this->get($url)->assertRedirect('/login');
    }

    // Mahasiswa: allowed in member & digital space, forbidden in internal/petugas
    $this->actingAs($actors['mhs'], 'web');
    $this->get('/dashboard')->assertOk();
    $this->get('/katalog')->assertOk();
    $this->get('/pindai')->assertOk();
    $this->get('/pinjaman')->assertOk();
    $this->get('/settings/profile')->assertOk();
    $this->get('/settings/security')->assertOk();
    $this->get("/katalog/{$digital->id_buku}/baca")->assertOk();
    $this->get('/internal/dashboard')->assertForbidden();
    $this->get('/internal/laporan')->assertForbidden();
    $this->get('/internal/laporan/ekspor/pdf')->assertForbidden();
    $this->get('/petugas/sirkulasi')->assertForbidden();
    $this->get('/petugas/koleksi')->assertForbidden();
    $this->get('/petugas/anggota')->assertForbidden();
    $this->get('/petugas/impor-anggota')->assertForbidden();

    // Pegawai + petugas: allowed in internal, petugas, settings, katalog, digital read; blocked from borrowing & digital download
    $this->actingAs($actors['petugas'], 'web');
    $this->get('/internal/dashboard')->assertOk();
    $this->get('/internal/laporan')->assertOk();
    $this->get('/petugas/sirkulasi')->assertOk();
    $this->get('/petugas/koleksi')->assertOk();
    $this->get('/petugas/anggota')->assertOk();
    $this->get('/petugas/impor-anggota')->assertOk();
    $this->get('/settings/profile')->assertOk();
    $this->get('/settings/security')->assertOk();
    $this->get('/katalog')->assertOk();
    $this->get("/katalog/{$digital->id_buku}/baca")->assertOk();
    $this->get('/dashboard')->assertRedirect('/internal/dashboard');
    $this->get('/pindai')->assertForbidden();
    $this->get('/pinjaman')->assertForbidden();
    $this->get("/katalog/{$digital->id_buku}/unduh")->assertForbidden();

    // Pegawai + pimpinan: read-only internal, settings, katalog; blocked from petugas, borrowing, and digital read/download
    $this->actingAs($actors['pimpinan'], 'web');
    $this->get('/internal/dashboard')->assertOk();
    $this->get('/internal/laporan')->assertOk();
    $this->get('/internal/laporan/ekspor/pdf')->assertOk();
    $this->get('/internal/laporan/ekspor/xlsx')->assertOk();
    $this->get('/settings/profile')->assertOk();
    $this->get('/settings/security')->assertOk();
    $this->get('/katalog')->assertOk();
    $this->get('/dashboard')->assertRedirect('/internal/dashboard');
    $this->get('/petugas/sirkulasi')->assertForbidden();
    $this->get('/petugas/koleksi')->assertForbidden();
    $this->get('/petugas/anggota')->assertForbidden();
    $this->get('/petugas/impor-anggota')->assertForbidden();
    $this->get('/pindai')->assertForbidden();
    $this->get('/pinjaman')->assertForbidden();
    $this->get("/katalog/{$digital->id_buku}/baca")->assertForbidden();
    $this->get("/katalog/{$digital->id_buku}/unduh")->assertForbidden();
});

test('integrated end-to-end journey across petugas, new imported mahasiswa, dosen, scheduler simulation, and pimpinan', function () {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00:00', 'Asia/Jakarta'));
    $actors = seedT31CoreActors();
    $digital = createT31DigitalBook();

    // 1. Petugas (nyata): login, impor anggota baru bernol awal 003101
    $this->post('/login', [
        'nim_nip' => '19903101',
        'password' => 'SandiT31#2026',
    ])->assertRedirect('/internal/dashboard');

    $csv = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,jenis_anggota,jurusan_prodi,role,status_aktif',
        '003101,Ayu Baru T31,ayu-t31@example.invalid,081200310099,mahasiswa,Sistem Informasi,,aktif',
    ]);
    $file = UploadedFile::fake()->createWithContent('t31-baak.csv', $csv);
    $this->post('/petugas/impor-anggota/pratinjau', ['file' => $file])
        ->assertRedirect('/petugas/impor-anggota');
    $importToken = (string) session('impor_anggota_pratinjau.token');
    expect($importToken)->not->toBe('');

    $this->post('/petugas/impor-anggota/konfirmasi', ['token' => $importToken])
        ->assertRedirect('/petugas/impor-anggota');

    $newMhs = Anggota::query()->where('nim_nip', '003101')->firstOrFail();
    expect($newMhs->role)->toBe('anggota')
        ->and($newMhs->password_hash)->toBeNull();

    // Tambah buku fisik stok=1 (memicu notifikasi simulasi koleksi_baru ke dosen & mhs aktif pasca-komit)
    $this->post('/petugas/koleksi', [
        'isbn' => '978-T31-FIS1',
        'judul' => 'Arsitektur Web Terpadu T31',
        'pengarang' => 'Penulis T31',
        'tahun_terbit' => 2026,
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-T31-A',
    ])->assertRedirect();

    $book = Koleksi::query()->where('isbn', '978-T31-FIS1')->firstOrFail();
    Eksemplar::query()->create([
        'id_buku' => $book->id_buku,
        'kode_inventaris' => 'T31-INV-01',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);

    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $m) => $m->jenis === LayananNotifikasiSimulasiService::JENIS_KOLEKSI_BARU && $m->hasTo('dsn-t31@example.invalid'));

    $this->get("/petugas/koleksi/{$book->id_buku}/label-qr")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('labelQr.kode_qr', "SIMPUS:BOOK:{$book->id_buku}"));

    // Ubah nomor telepon anggota hasil impor
    $this->patch("/petugas/anggota/{$newMhs->id_anggota}", [
        'nama_lengkap' => $newMhs->nama_lengkap,
        'email' => 'ayu-t31@example.invalid',
        'no_telepon' => '081200310100',
        'jurusan_prodi' => 'Sistem Informasi',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($newMhs->fresh()->no_telepon)->toBe('081200310100');

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest('web');

    // Akun baru belum aktivasi ditolak saat login
    $this->from('/login')
        ->post('/login', ['nim_nip' => '003101', 'password' => 'SandiAwal#2026'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('nim_nip');

    // Aktivasi akses pertama (simulasi D07)
    $aktivasi = app(AktivasiAksesPertamaService::class);
    $undangan = $aktivasi->terbitkanUndangan($newMhs, ttlMenit: 60);
    expect($undangan['terkirim'])->toBeTrue();
    Mail::assertSent(UndanganAktivasiAnggota::class, fn (UndanganAktivasiAnggota $m) => $m->hasTo('ayu-t31@example.invalid'));
    expect($aktivasi->aktivasiDanSetelSandi((string) $undangan['token'], 'SandiAwal#2026', '127.0.0.1')['berhasil'])->toBeTrue();

    // 2. Mahasiswa baru (nyata): login, digital read/download quota, QR borrow, password update
    $this->post('/login', [
        'nim_nip' => '003101',
        'password' => 'SandiAwal#2026',
    ])->assertRedirect('/dashboard');

    $this->get('/dashboard')->assertOk();
    $this->get('/katalog')->assertOk();
    $this->get("/katalog/{$digital->id_buku}/baca")->assertOk();
    $this->get("/katalog/{$digital->id_buku}/unduh")->assertOk();
    $this->get("/katalog/{$digital->id_buku}/unduh")->assertOk();
    $this->get("/katalog/{$digital->id_buku}/unduh")->assertStatus(429);

    $this->postJson('/pindai/cari', ['kode' => "SIMPUS:BOOK:{$book->id_buku}"])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('kelayakan.layak', true);

    $previewResp = $this->withCredentials()
        ->postJson('/pindai/pratinjau', ['buku_ids' => [$book->id_buku]])
        ->assertOk()
        ->assertJsonPath('ok', true);

    $cookieName = (string) config('session.cookie');
    $cookieVal = (string) $previewResp->getCookie($cookieName, false)?->getValue();
    $confirmToken = (string) $previewResp->json('konfirmasi_token');
    $txId = (string) $previewResp->json('id_transaksi_pratinjau');

    $this->withCredentials()
        ->withUnencryptedCookie($cookieName, $cookieVal)
        ->postJson('/pindai/konfirmasi', [
            'konfirmasi_token' => $confirmToken,
            'buku_ids' => [$book->id_buku],
        ])
        ->assertOk()
        ->assertJsonPath('id_transaksi', $txId);

    $this->get("/pinjaman/{$txId}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bukti.id_transaksi', $txId)
            ->where('bukti.metode_deteksi', 'qr_code'));

    expect(Peminjaman::query()->findOrFail($txId)->petugas_id)->toBeNull()
        ->and((int) $book->fresh()->tersedia)->toBe(0);

    // Ganti sandi lokal dan verifikasi sandi lama gagal / baru berhasil
    $this->put('/settings/password', [
        'current_password' => 'SandiAwal#2026',
        'password' => 'SandiBaruT31#2026',
        'password_confirmation' => 'SandiBaruT31#2026',
    ])->assertRedirect();

    $this->post('/logout')->assertRedirect('/');
    $this->from('/login')
        ->post('/login', ['nim_nip' => '003101', 'password' => 'SandiAwal#2026'])
        ->assertSessionHasErrors('nim_nip');
    $this->post('/login', ['nim_nip' => '003101', 'password' => 'SandiBaruT31#2026'])
        ->assertRedirect('/dashboard');
    $this->post('/logout')->assertRedirect('/');

    // 3. Dosen (nyata): antre buku stok habis & unduh digital 3x berturut-turut tanpa batas mahasiswa
    $this->post('/login', [
        'nim_nip' => '19853101',
        'password' => 'SandiT31#2026',
    ])->assertRedirect('/dashboard');

    $this->post('/pinjaman/antrean', ['id_buku' => $book->id_buku])
        ->assertRedirect();
    $waitlist = WaitingList::query()
        ->where('id_buku', $book->id_buku)
        ->where('id_anggota', $actors['dosen']->id_anggota)
        ->firstOrFail();
    expect($waitlist->status)->toBe('menunggu');

    for ($i = 0; $i < 3; $i++) {
        $this->get("/katalog/{$digital->id_buku}/unduh")
            ->assertOk()
            ->assertHeader('X-Simpus-Lisensi-Cetak', 'sesuai-lisensi-dosen');
    }

    $this->post('/logout')->assertRedirect('/');

    // 4. Scheduler notifikasi (simulasi D07): H-3 (2x -> tepat 1 pesan) lalu terlambat
    $this->travelTo(CarbonImmutable::parse('2026-06-05 07:00:00', 'Asia/Jakarta'));
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'pengingat_h3', '--tanggal' => '2026-06-05'])
        ->assertSuccessful();
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'pengingat_h3', '--tanggal' => '2026-06-05'])
        ->assertSuccessful();

    expect(AuditLog::query()->where('aksi', 'notifikasi_pengingat_h3')->where('id_anggota', $newMhs->id_anggota)->count())->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2026-06-10 07:00:00', 'Asia/Jakarta'));
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'terlambat', '--tanggal' => '2026-06-10'])
        ->assertSuccessful();

    expect(Peminjaman::query()->findOrFail($txId)->status)->toBe('terlambat')
        ->and(AuditLog::query()->where('aksi', 'notifikasi_terlambat')->where('id_anggota', $newMhs->id_anggota)->count())->toBe(1);

    // 5. Petugas loket sirkulasi (nyata): kembali fisik baik + denda Rp2.000 + alokasi antrean dosen + bayar transfer
    $this->travelTo(CarbonImmutable::parse('2026-06-10 10:00:00', 'Asia/Jakarta'));
    $this->post('/login', [
        'nim_nip' => '19903101',
        'password' => 'SandiT31#2026',
    ])->assertRedirect('/internal/dashboard');

    $this->get('/petugas/sirkulasi?q=003101')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('petugas/sirkulasi/index')
            ->has('pinjamanAktif', 1));

    $this->post("/petugas/sirkulasi/{$txId}/kembali", [
        'kondisi_per_buku' => [(int) $book->id_buku => 'baik'],
    ])->assertRedirect();

    expect((int) $book->fresh()->tersedia)->toBe(1)
        ->and($waitlist->fresh()->status)->toBe('tersedia')
        ->and((int) round((float) Denda::query()->where('id_transaksi', $txId)->value('nominal_denda')))->toBe(2000)
        ->and(AuditLog::query()->where('aksi', 'notifikasi_denda')->where('id_anggota', $newMhs->id_anggota)->count())->toBe(1)
        ->and(AuditLog::query()->where('aksi', 'notifikasi_buku_tersedia')->where('id_anggota', $actors['dosen']->id_anggota)->count())->toBe(1);

    $this->post("/petugas/sirkulasi/{$txId}/bayar-denda", [
        'metode_pembayaran' => 'transfer',
    ])->assertRedirect();

    expect(Denda::query()->where('id_transaksi', $txId)->value('status_pembayaran'))->toBe('lunas');
    $this->post('/logout')->assertRedirect('/');

    // 6. Pimpinan (nyata baca-saja): verifikasi angka dashboard, laporan, ekspor PDF/XLSX, & blok mutasi
    $this->post('/login', [
        'nim_nip' => '19783101',
        'password' => 'SandiT31#2026',
    ])->assertRedirect('/internal/dashboard');

    $this->get('/internal/dashboard?periode=bulan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('internal/dashboard')
            ->where('ringkasan.pinjaman_periode', 1)
            ->where('ringkasan.pinjaman_buku_periode', 1)
            ->where('ringkasan.keterlambatan_periode', 1)
            ->where('ringkasan.denda_lunas_periode', 2000)
            ->where('trenDigital.total_unduh', 5)
            ->where('bukuPopuler.0.id_buku', (int) $book->id_buku));

    $this->get('/internal/laporan?periode=bulan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('internal/laporan/index')
            ->where('laporan.ringkasan.pinjaman_transaksi', 1)
            ->where('laporan.ringkasan.pinjaman_buku', 1)
            ->where('laporan.ringkasan.keterlambatan_transaksi', 1)
            ->where('laporan.ringkasan.denda_lunas_nominal', 2000)
            ->where('laporan.ringkasan.denda_lunas_transfer', 2000)
            ->where('laporan.tren_digital.total_unduh', 5)
            ->where('laporan.buku_populer.0.id_buku', (int) $book->id_buku));

    $pdf = (string) $this->get('/internal/laporan/ekspor/pdf?periode=bulan')
        ->assertOk()
        ->getContent();
    expect($pdf)->toStartWith('%PDF-1.4')->toContain('Rp2.000');

    $xlsx = (string) $this->get('/internal/laporan/ekspor/xlsx?periode=bulan')
        ->assertOk()
        ->getContent();
    $tmp = tempnam(sys_get_temp_dir(), 't31_xlsx_');
    file_put_contents((string) $tmp, $xlsx);
    $zip = new ZipArchive;
    expect($zip->open((string) $tmp))->toBeTrue();
    $workbook = (string) $zip->getFromName('xl/workbook.xml');
    $sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    @unlink((string) $tmp);

    expect($workbook)
        ->toContain('Ringkasan')
        ->toContain('Judul Populer')
        ->toContain('Tren Digital')
        ->toContain('Distribusi Koleksi')
        ->and($sheet1)->toContain('<v>2000</v>');

    expect(AuditLog::query()->where('id_anggota', $actors['pimpinan']->id_anggota)->where('aksi', 'ekspor_laporan')->count())->toBe(2);

    // Pimpinan remains blocked from mutating petugas endpoints
    $this->post('/petugas/koleksi', ['judul' => 'Blok'])->assertForbidden();
    $this->post('/petugas/sirkulasi/pinjam-manual', ['nim_nip' => '003101', 'buku_ids' => [$book->id_buku]])->assertForbidden();
});

test('dual-role dosen+pimpinan and dosen+petugas switch workspaces without re-login and preserve strict boundaries', function () {
    $hash = Hash::make('SandiDsn#2026');

    $dosenPmp = Anggota::query()->create([
        'id_anggota' => 'T31-DSN-PMP',
        'nim_nip' => '19853111',
        'nama_lengkap' => 'Dosen Pimpinan T31',
        'email' => 'dsn-pmp-t31@example.invalid',
        'no_telepon' => '081200310011',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'pimpinan',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T31-DSN-PTG',
        'nim_nip' => '19853112',
        'nama_lengkap' => 'Dosen Petugas T31',
        'email' => 'dsn-ptg-t31@example.invalid',
        'no_telepon' => '081200310012',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'petugas',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    $book = Koleksi::query()->create([
        'isbn' => '978-T31-DUAL',
        'judul' => 'Buku Rangkap Peran T31',
        'jenis_koleksi' => 'buku_umum',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-DUAL',
    ]);
    Eksemplar::query()->create([
        'id_buku' => $book->id_buku,
        'kode_inventaris' => 'T31-INV-DUAL',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);

    // 1. dosen+pimpinan: internal read-only -> member workspace borrow QR without re-login -> still blocked from petugas
    $this->post('/login', [
        'nim_nip' => '19853111',
        'password' => 'SandiDsn#2026',
    ])->assertRedirect('/internal/dashboard');

    $this->get('/internal/dashboard')->assertOk();
    $this->get('/internal/laporan')->assertOk();
    $this->get('/dashboard')->assertOk();
    $this->get('/pindai')->assertOk();

    $previewResp = $this->withCredentials()
        ->postJson('/pindai/pratinjau', ['buku_ids' => [$book->id_buku]])
        ->assertOk()
        ->assertJsonPath('ok', true);

    $cookieName = (string) config('session.cookie');
    $cookieVal = (string) $previewResp->getCookie($cookieName, false)?->getValue();
    $txId = (string) $previewResp->json('id_transaksi_pratinjau');

    $this->withCredentials()
        ->withUnencryptedCookie($cookieName, $cookieVal)
        ->postJson('/pindai/konfirmasi', [
            'konfirmasi_token' => (string) $previewResp->json('konfirmasi_token'),
            'buku_ids' => [$book->id_buku],
        ])
        ->assertOk()
        ->assertJsonPath('id_transaksi', $txId);

    $this->get("/pinjaman/{$txId}")->assertOk();
    expect(Peminjaman::query()->findOrFail($txId)->id_anggota)->toBe($dosenPmp->id_anggota);

    $this->get('/petugas/sirkulasi')->assertForbidden();
    $this->get('/petugas/anggota')->assertForbidden();
    $this->get('/petugas/koleksi')->assertForbidden();
    $this->get('/petugas/impor-anggota')->assertForbidden();
    $this->post('/logout')->assertRedirect('/');

    // 2. dosen+petugas: internal management + member workspace without re-login
    $this->post('/login', [
        'nim_nip' => '19853112',
        'password' => 'SandiDsn#2026',
    ])->assertRedirect('/internal/dashboard');

    $this->get('/petugas/sirkulasi')->assertOk();
    $this->get('/dashboard')->assertOk();
    $this->get('/pindai')->assertOk();
});
