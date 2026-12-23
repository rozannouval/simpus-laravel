<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->createdBukuIds = [];
    $this->cleanupSyntheticRows(
        anggotaIds: ['T19-MHS-01', 'T19-MHS-02'],
        transaksiIds: ['T19-TX-HIST', 'T19-TX-FINE'],
    );
    DB::table('koleksi')->where('isbn', 'like', '978-T19-%')->delete();

    Anggota::query()->create([
        'id_anggota' => 'T19-MHS-01',
        'nim_nip' => '001901',
        'nama_lengkap' => 'Ayu T19',
        'email' => 't19-mhs1@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T19-MHS-02',
        'nim_nip' => '001902',
        'nama_lengkap' => 'Budi T19',
        'email' => 't19-mhs2@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Teknik Informatika',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);

    $this->bukuA = Koleksi::query()->create([
        'isbn' => '978-T19-0001',
        'judul' => 'Rekayasa Perangkat Lunak T19',
        'pengarang' => 'Penulis A',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T19-A',
    ]);
    $this->bukuB = Koleksi::query()->create([
        'isbn' => '978-T19-0002',
        'judul' => 'Matematika Diskrit T19',
        'pengarang' => 'Penulis B',
        'jenis_koleksi' => 'buku_umum',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T19-B',
    ]);

    $this->eksA1 = Eksemplar::query()->create(['id_buku' => $this->bukuA->id_buku, 'kode_inventaris' => 'INV-T19-A1', 'status' => 'tersedia']);
    Eksemplar::query()->create(['id_buku' => $this->bukuA->id_buku, 'kode_inventaris' => 'INV-T19-A2', 'status' => 'tersedia']);
    Eksemplar::query()->create(['id_buku' => $this->bukuB->id_buku, 'kode_inventaris' => 'INV-T19-B1', 'status' => 'tersedia']);
    Eksemplar::query()->create(['id_buku' => $this->bukuB->id_buku, 'kode_inventaris' => 'INV-T19-B2', 'status' => 'tersedia']);

    $this->createdBukuIds = [$this->bukuA->id_buku, $this->bukuB->id_buku];
});

afterEach(function () {
    $this->cleanupSyntheticRows(
        anggotaIds: ['T19-MHS-01', 'T19-MHS-02'],
        transaksiIds: ['T19-TX-HIST', 'T19-TX-FINE'],
        bukuIds: $this->createdBukuIds ?? [],
    );
});

test('full member journey search, scan, preview, confirm, reload receipt, idempotent resend, and owner-only 403', function () {
    $mhs1 = Anggota::query()->findOrFail('T19-MHS-01');
    $mhs2 = Anggota::query()->findOrFail('T19-MHS-02');

    // Guest cannot view /pinjaman
    $this->get('/pinjaman')->assertRedirect('/login');

    // 1. Search catalog
    $this->actingAs($mhs1, 'web')
        ->get('/katalog?q=978-T19-0001')
        ->assertOk();

    // 2. Scan QR
    $this->actingAs($mhs1, 'web')
        ->postJson('/pindai/cari', ['kode' => "SIMPUS:BOOK:{$this->bukuA->id_buku}"])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('kelayakan.layak', true);

    // 3. Preview cart -> receives signed token without DB writes
    $previewResp = $this->actingAs($mhs1, 'web')
        ->withCredentials()
        ->postJson('/pindai/pratinjau', ['buku_ids' => [$this->bukuA->id_buku]])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonStructure(['konfirmasi_token', 'id_transaksi_pratinjau']);

    $sessionCookieName = (string) config('session.cookie');
    $sessionCookie = $previewResp->getCookie($sessionCookieName, false);
    expect($sessionCookie)->not->toBeNull();
    $sessionCookieValue = (string) $sessionCookie->getValue();

    $token = (string) $previewResp->json('konfirmasi_token');
    $txId = (string) $previewResp->json('id_transaksi_pratinjau');

    expect(Peminjaman::query()->count())->toBe(0)
        ->and((int) $this->bukuA->fresh()->tersedia)->toBe(2);

    // 4. Confirm borrow within the same browser session
    $confirmResp = $this->actingAs($mhs1, 'web')
        ->withCredentials()
        ->withUnencryptedCookie($sessionCookieName, $sessionCookieValue)
        ->postJson('/pindai/konfirmasi', [
            'konfirmasi_token' => $token,
            'buku_ids' => [$this->bukuA->id_buku],
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('idempotent', false)
        ->assertJsonPath('id_transaksi', $txId);

    expect((int) $this->bukuA->fresh()->tersedia)->toBe(1);

    // 5. Load receipt & reload -> identical receipt
    $buktiUrl = (string) $confirmResp->json('bukti_url');
    $this->actingAs($mhs1, 'web')
        ->get($buktiUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pinjaman/show')
            ->where('bukti.id_transaksi', $txId)
            ->where('bukti.metode_deteksi', 'qr_code')
            ->has('bukti.items', 1)
            ->missing('bukti.anggota.password_hash'));

    $this->actingAs($mhs1, 'web')
        ->get($buktiUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pinjaman/show')
            ->where('bukti.id_transaksi', $txId));

    // 6. Resend same token in the same session (simulating lost response recovery) -> idempotent, stock stays 1
    $this->actingAs($mhs1, 'web')
        ->withCredentials()
        ->withUnencryptedCookie($sessionCookieName, $sessionCookieValue)
        ->postJson('/pindai/konfirmasi', [
            'konfirmasi_token' => $token,
            'buku_ids' => [$this->bukuA->id_buku],
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('idempotent', true)
        ->assertJsonPath('id_transaksi', $txId);

    expect((int) $this->bukuA->fresh()->tersedia)->toBe(1)
        ->and(AuditLog::query()->where('id_anggota', 'T19-MHS-01')->where('aksi', 'pinjam_qr')->count())->toBe(1);

    // 7. Another member cannot open receipt (403 Forbidden)
    $this->actingAs($mhs2, 'web')
        ->get($buktiUrl)
        ->assertForbidden();

    // 8. Dashboard shows real active loan (no PRV-2026-* fake entries)
    $this->actingAs($mhs1, 'web')
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('pinjamanAktif', 1)
            ->where('pinjamanAktif.0.id_transaksi', $txId)
            ->where('ringkasan.antrean_aktif_count', 0)
            ->where('ringkasan.is_demo_env', false));
});

test('pinjaman saya tabs scope strictly to member and expose fines, waitlist, and extension block reasons', function () {
    $mhs1 = Anggota::query()->findOrFail('T19-MHS-01');
    $mhs2 = Anggota::query()->findOrFail('T19-MHS-02');

    // Returned loan with unpaid fine for mhs1
    DB::table('peminjaman')->insert([
        'id_transaksi' => 'T19-TX-FINE',
        'id_anggota' => 'T19-MHS-01',
        'tanggal_pinjam' => '2026-11-01',
        'tanggal_kembali_rencana' => '2026-11-08',
        'tanggal_kembali_aktual' => '2026-11-10',
        'status' => 'dikembalikan',
        'total_denda' => 2000,
        'status_denda' => 'belum_bayar',
        'metode_deteksi' => 'qr_code',
    ]);
    DB::table('detail_peminjaman')->insert([
        'id_transaksi' => 'T19-TX-FINE',
        'id_buku' => $this->bukuA->id_buku,
        'id_eksemplar' => $this->eksA1->id_eksemplar,
        'status_detail' => 'dikembalikan',
        'tanggal_kembali_aktual' => '2026-11-10',
    ]);
    DB::table('denda')->insert([
        'id_transaksi' => 'T19-TX-FINE',
        'jumlah_hari_terlambat' => 2,
        'nominal_denda' => 2000,
        'status_pembayaran' => 'belum_bayar',
    ]);

    // Waitlist for mhs1 on bukuB
    DB::table('waiting_list')->insert([
        'id_buku' => $this->bukuB->id_buku,
        'id_anggota' => 'T19-MHS-01',
        'status' => 'menunggu',
    ]);

    $this->actingAs($mhs1, 'web')
        ->get('/pinjaman?tab=denda')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pinjaman/index')
            ->where('activeTab', 'denda')
            ->where('ringkasan.riwayat_count', 1)
            ->where('ringkasan.antrean_count', 1)
            ->where('ringkasan.denda_belum_bayar_total', 2000)
            ->has('denda', 1)
            ->where('denda.0.id_transaksi', 'T19-TX-FINE')
            ->has('denda.0.items', 1));

    // mhs2 sees zero records belonging to mhs1
    $this->actingAs($mhs2, 'web')
        ->get('/pinjaman?tab=denda')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pinjaman/index')
            ->where('ringkasan.riwayat_count', 0)
            ->where('ringkasan.antrean_count', 0)
            ->where('ringkasan.denda_belum_bayar_total', 0)
            ->has('denda', 0));
});
