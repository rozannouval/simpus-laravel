<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->t24AnggotaIds = ['T24-MHS-01', 'T24-MHS-OFF', 'T24-DSN-01', 'T24-PTG-01', 'T24-PMP-01'];
    $this->t24TxIds = ['T24-TX-JUN-1', 'T24-TX-JUN-2', 'T24-TX-APR-1', 'T24-TX-FEB-1'];
    $this->t24BukuIds = [];

    $this->cleanupSyntheticRows(
        anggotaIds: $this->t24AnggotaIds,
        transaksiIds: $this->t24TxIds,
    );

    DB::table('anggota')->whereIn('nim_nip', ['2024921', '2024922', '1985921', '1990921', '1978921'])->delete();

    Anggota::query()->create([
        'id_anggota' => 'T24-MHS-01',
        'nim_nip' => '2024921',
        'nama_lengkap' => 'Mahasiswa Uji T24',
        'email' => 't24-mhs@example.invalid',
        'no_telepon' => '081200240001',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'password_hash' => Hash::make('SandiMhs#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T24-MHS-OFF',
        'nim_nip' => '2024922',
        'nama_lengkap' => 'Mahasiswa Nonaktif T24',
        'email' => 't24-mhs-off@example.invalid',
        'no_telepon' => '081200240002',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'password_hash' => Hash::make('SandiMhs#2026'),
        'status_aktif' => false,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T24-DSN-01',
        'nim_nip' => '1985921',
        'nama_lengkap' => 'Dosen Uji T24',
        'email' => 't24-dsn@example.invalid',
        'no_telepon' => '081200240003',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'password_hash' => Hash::make('SandiDsn#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T24-PTG-01',
        'nim_nip' => '1990921',
        'nama_lengkap' => 'Petugas Uji T24',
        'email' => 't24-ptg@example.invalid',
        'no_telepon' => '081200240004',
        'jenis_anggota' => 'pegawai',
        'role' => 'petugas',
        'password_hash' => Hash::make('SandiPtg#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T24-PMP-01',
        'nim_nip' => '1978921',
        'nama_lengkap' => 'Pimpinan Uji T24',
        'email' => 't24-pmp@example.invalid',
        'no_telepon' => '081200240005',
        'jenis_anggota' => 'pegawai',
        'role' => 'pimpinan',
        'password_hash' => Hash::make('SandiPmp#2026'),
        'status_aktif' => true,
    ]);
});

afterEach(function () {
    $this->cleanupSyntheticRows(
        anggotaIds: $this->t24AnggotaIds,
        transaksiIds: $this->t24TxIds,
        bukuIds: $this->t24BukuIds,
    );
});

test('laporan and exports enforce RBAC, reject invalid parameters, and record ekspor_laporan audit logs', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00', 'Asia/Jakarta'));

    // Guest redirected to login
    $this->get('/internal/laporan')->assertRedirect('/login');
    $this->get('/internal/laporan/ekspor/pdf')->assertRedirect('/login');
    $this->get('/internal/laporan/ekspor/xlsx')->assertRedirect('/login');

    // Mahasiswa forbidden
    $mhs = Anggota::query()->findOrFail('T24-MHS-01');
    $this->actingAs($mhs, 'web');
    $this->get('/internal/laporan')->assertForbidden();
    $this->get('/internal/laporan/ekspor/pdf')->assertForbidden();
    $this->get('/internal/laporan/ekspor/xlsx')->assertForbidden();

    // Petugas allowed on laporan & exports; invalid format 404; invalid periode 302
    $petugas = Anggota::query()->findOrFail('T24-PTG-01');
    $this->actingAs($petugas, 'web');
    $this->get('/internal/laporan')->assertOk();
    $this->get('/internal/laporan/ekspor/csv')->assertNotFound();
    $this->from('/internal/laporan')
        ->get('/internal/laporan?periode=minggu')
        ->assertRedirect('/internal/laporan')
        ->assertSessionHasErrors('periode');

    $pdfResp = $this->get('/internal/laporan/ekspor/pdf?periode=bulan');
    $pdfResp->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect((string) $pdfResp->headers->get('Cache-Control'))->toContain('no-store');

    // Pimpinan allowed on laporan & XLSX export
    $pimpinan = Anggota::query()->findOrFail('T24-PMP-01');
    $this->actingAs($pimpinan, 'web');
    $this->get('/internal/laporan')->assertOk();

    $xlsxResp = $this->get('/internal/laporan/ekspor/xlsx?periode=triwulan');
    $xlsxResp->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect((string) $xlsxResp->headers->get('Cache-Control'))->toContain('no-store');

    $petugasAudit = AuditLog::query()
        ->where('id_anggota', 'T24-PTG-01')
        ->where('id_pengguna_internal', 'T24-PTG-01')
        ->where('aksi', 'ekspor_laporan')
        ->first();
    $pimpinanAudit = AuditLog::query()
        ->where('id_anggota', 'T24-PMP-01')
        ->where('id_pengguna_internal', 'T24-PMP-01')
        ->where('aksi', 'ekspor_laporan')
        ->first();

    expect($petugasAudit)->not->toBeNull()
        ->and((string) $petugasAudit?->deskripsi)->toContain('PDF')
        ->and((string) $petugasAudit?->deskripsi)->toContain('bulan')
        ->and($pimpinanAudit)->not->toBeNull()
        ->and((string) $pimpinanAudit?->deskripsi)->toContain('XLSX')
        ->and((string) $pimpinanAudit?->deskripsi)->toContain('triwulan');
});

test('U17 laporan, dashboard, XLSX, and PDF match manual calculations across periods and sanitize Excel formulas', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00', 'Asia/Jakarta'));

    $bookA = Koleksi::query()->create([
        'judul' => '=SUM(1+1) Algoritma Terapan',
        'pengarang' => 'Penulis A',
        'tahun_terbit' => 2025,
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 3,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-A1',
    ]);
    $bookB = Koleksi::query()->create([
        'judul' => 'Basis Data Relasional',
        'pengarang' => 'Penulis B',
        'tahun_terbit' => 2024,
        'jenis_koleksi' => 'buku_umum',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-B2',
    ]);
    $bookDigital = Koleksi::query()->create([
        'judul' => 'E-Book Keamanan Web',
        'pengarang' => 'Penulis C',
        'tahun_terbit' => 2026,
        'jenis_koleksi' => 'buku_digital',
        'jumlah_eksemplar' => 0,
        'tersedia' => 0,
        'lokasi_rak' => null,
    ]);

    $this->t24BukuIds = [(int) $bookA->id_buku, (int) $bookB->id_buku, (int) $bookDigital->id_buku];

    $copyA1 = Eksemplar::query()->create([
        'id_buku' => $bookA->id_buku,
        'kode_inventaris' => 'T24-INV-A1',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);
    $copyA2 = Eksemplar::query()->create([
        'id_buku' => $bookA->id_buku,
        'kode_inventaris' => 'T24-INV-A2',
        'kondisi' => 'baik',
        'status' => 'dipinjam',
    ]);
    $copyB1 = Eksemplar::query()->create([
        'id_buku' => $bookB->id_buku,
        'kode_inventaris' => 'T24-INV-B1',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);

    // TX 1 (Juni): 2 buku, dikembalikan terlambat, denda tunai Rp2.000 lunas Juni
    DB::table('peminjaman')->insert([
        'id_transaksi' => 'T24-TX-JUN-1',
        'id_anggota' => 'T24-MHS-01',
        'tanggal_pinjam' => '2026-06-01',
        'tanggal_kembali_rencana' => '2026-06-08',
        'tanggal_kembali_aktual' => '2026-06-10',
        'status' => 'dikembalikan',
        'jumlah_extend' => 0,
        'total_denda' => 2000.00,
        'status_denda' => 'sudah_bayar',
        'metode_deteksi' => 'manual',
        'petugas_id' => 'T24-PTG-01',
        'created_at' => '2026-06-01 09:00:00',
    ]);
    DB::table('detail_peminjaman')->insert([
        [
            'id_transaksi' => 'T24-TX-JUN-1',
            'id_buku' => $bookA->id_buku,
            'id_eksemplar' => $copyA1->id_eksemplar,
            'status_detail' => 'dikembalikan',
            'tanggal_kembali_aktual' => '2026-06-10',
            'petugas_kembali_id' => 'T24-PTG-01',
        ],
        [
            'id_transaksi' => 'T24-TX-JUN-1',
            'id_buku' => $bookB->id_buku,
            'id_eksemplar' => $copyB1->id_eksemplar,
            'status_detail' => 'dikembalikan',
            'tanggal_kembali_aktual' => '2026-06-10',
            'petugas_kembali_id' => 'T24-PTG-01',
        ],
    ]);
    DB::table('denda')->insert([
        'id_transaksi' => 'T24-TX-JUN-1',
        'jumlah_hari_terlambat' => 2,
        'nominal_denda' => 2000.00,
        'tanggal_bayar' => '2026-06-11',
        'metode_pembayaran' => 'tunai',
        'status_pembayaran' => 'lunas',
        'created_at' => '2026-06-10 10:00:00',
    ]);

    // TX 2 (Juni): 1 buku, masih berstatus 'dipinjam' tetapi lewat jatuh tempo (2026-06-12 < 2026-06-15)
    DB::table('peminjaman')->insert([
        'id_transaksi' => 'T24-TX-JUN-2',
        'id_anggota' => 'T24-DSN-01',
        'tanggal_pinjam' => '2026-06-05',
        'tanggal_kembali_rencana' => '2026-06-12',
        'tanggal_kembali_aktual' => null,
        'status' => 'dipinjam',
        'jumlah_extend' => 0,
        'total_denda' => 0.00,
        'status_denda' => 'tidak_ada_denda',
        'metode_deteksi' => 'qr_code',
        'petugas_id' => null,
        'created_at' => '2026-06-05 11:00:00',
    ]);
    DB::table('detail_peminjaman')->insert([
        'id_transaksi' => 'T24-TX-JUN-2',
        'id_buku' => $bookA->id_buku,
        'id_eksemplar' => $copyA2->id_eksemplar,
        'status_detail' => 'dipinjam',
        'tanggal_kembali_aktual' => null,
        'petugas_kembali_id' => null,
    ]);

    // TX 3 (April): 1 buku, terlambat di April, denda transfer Rp3.000 baru dibayar Juni
    DB::table('peminjaman')->insert([
        'id_transaksi' => 'T24-TX-APR-1',
        'id_anggota' => 'T24-MHS-01',
        'tanggal_pinjam' => '2026-04-02',
        'tanggal_kembali_rencana' => '2026-04-09',
        'tanggal_kembali_aktual' => '2026-04-12',
        'status' => 'dikembalikan',
        'jumlah_extend' => 0,
        'total_denda' => 3000.00,
        'status_denda' => 'sudah_bayar',
        'metode_deteksi' => 'manual',
        'petugas_id' => 'T24-PTG-01',
        'created_at' => '2026-04-02 09:00:00',
    ]);
    DB::table('detail_peminjaman')->insert([
        'id_transaksi' => 'T24-TX-APR-1',
        'id_buku' => $bookB->id_buku,
        'id_eksemplar' => $copyB1->id_eksemplar,
        'status_detail' => 'dikembalikan',
        'tanggal_kembali_aktual' => '2026-04-12',
        'petugas_kembali_id' => 'T24-PTG-01',
    ]);
    DB::table('denda')->insert([
        'id_transaksi' => 'T24-TX-APR-1',
        'jumlah_hari_terlambat' => 3,
        'nominal_denda' => 3000.00,
        'tanggal_bayar' => '2026-06-12',
        'metode_pembayaran' => 'transfer',
        'status_pembayaran' => 'lunas',
        'created_at' => '2026-04-12 10:00:00',
    ]);

    // TX 4 (Februari): 1 buku, tepat waktu (hanya masuk periode tahun)
    DB::table('peminjaman')->insert([
        'id_transaksi' => 'T24-TX-FEB-1',
        'id_anggota' => 'T24-MHS-01',
        'tanggal_pinjam' => '2026-02-10',
        'tanggal_kembali_rencana' => '2026-02-17',
        'tanggal_kembali_aktual' => '2026-02-16',
        'status' => 'dikembalikan',
        'jumlah_extend' => 0,
        'total_denda' => 0.00,
        'status_denda' => 'tidak_ada_denda',
        'metode_deteksi' => 'manual',
        'petugas_id' => 'T24-PTG-01',
        'created_at' => '2026-02-10 09:00:00',
    ]);
    DB::table('detail_peminjaman')->insert([
        'id_transaksi' => 'T24-TX-FEB-1',
        'id_buku' => $bookB->id_buku,
        'id_eksemplar' => $copyB1->id_eksemplar,
        'status_detail' => 'dikembalikan',
        'tanggal_kembali_aktual' => '2026-02-16',
        'petugas_kembali_id' => 'T24-PTG-01',
    ]);

    // Aktivitas koleksi digital (audit_log)
    AuditLog::query()->insert([
        [
            'id_anggota' => 'T24-MHS-01',
            'id_pengguna_internal' => null,
            'aksi' => 'baca_digital',
            'deskripsi' => 'Baca koleksi digital uji Juni.',
            'timestamp' => '2026-06-03 09:00:00',
            'ip_address' => '127.0.0.1',
        ],
        [
            'id_anggota' => 'T24-MHS-01',
            'id_pengguna_internal' => null,
            'aksi' => 'unduh_digital',
            'deskripsi' => 'Unduh koleksi digital uji Juni.',
            'timestamp' => '2026-06-03 11:00:00',
            'ip_address' => '127.0.0.1',
        ],
        [
            'id_anggota' => 'T24-DSN-01',
            'id_pengguna_internal' => null,
            'aksi' => 'baca_digital',
            'deskripsi' => 'Baca koleksi digital uji dosen Juni.',
            'timestamp' => '2026-06-10 14:00:00',
            'ip_address' => '127.0.0.1',
        ],
        [
            'id_anggota' => 'T24-MHS-01',
            'id_pengguna_internal' => null,
            'aksi' => 'baca_digital',
            'deskripsi' => 'Baca koleksi digital uji April.',
            'timestamp' => '2026-04-20 10:00:00',
            'ip_address' => '127.0.0.1',
        ],
    ]);

    $pimpinan = Anggota::query()->findOrFail('T24-PMP-01');
    $this->actingAs($pimpinan, 'web');

    // 1. Verify /internal/laporan?periode=bulan
    $this->get('/internal/laporan?periode=bulan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('internal/laporan/index')
            ->where('periode', 'bulan')
            ->where('laporan.ringkasan.anggota_total', 5)
            ->where('laporan.ringkasan.anggota_aktif', 4)
            ->where('laporan.ringkasan.peminjam_aktif_periode', 2)
            ->where('laporan.ringkasan.pinjaman_transaksi', 2)
            ->where('laporan.ringkasan.pinjaman_buku', 3)
            ->where('laporan.ringkasan.pengembalian_transaksi', 1)
            ->where('laporan.ringkasan.pengembalian_buku', 2)
            ->where('laporan.ringkasan.keterlambatan_transaksi', 2)
            ->where('laporan.ringkasan.keterlambatan_buku', 3)
            ->where('laporan.ringkasan.terlambat_buku_berjalan', 1)
            ->where('laporan.ringkasan.denda_lunas_nominal', 5000)
            ->where('laporan.ringkasan.denda_lunas_transaksi', 2)
            ->where('laporan.ringkasan.denda_lunas_tunai', 2000)
            ->where('laporan.ringkasan.denda_lunas_transfer', 3000)
            ->where('laporan.buku_populer.0.id_buku', $bookA->id_buku)
            ->where('laporan.buku_populer.0.jumlah_transaksi', 2)
            ->where('laporan.buku_populer.0.jumlah_buku_dipinjam', 2)
            ->where('laporan.buku_populer.1.id_buku', $bookB->id_buku)
            ->where('laporan.tren_digital.total_judul_digital', 1)
            ->where('laporan.tren_digital.total_baca', 2)
            ->where('laporan.tren_digital.total_unduh', 1)
            ->where('laporan.tren_digital.total_akses', 3)
            ->where('laporan.tren_digital.pengguna_unik', 2)
            ->has('laporan.tren_digital.seri', 2)
            ->has('laporan.definisi_metrik', 6));

    // 2. Verify /internal/dashboard?periode=bulan matches the exact same numbers
    $this->get('/internal/dashboard?periode=bulan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('internal/dashboard')
            ->where('periode', 'bulan')
            ->where('ringkasan.pinjaman_periode', 2)
            ->where('ringkasan.pinjaman_buku_periode', 3)
            ->where('ringkasan.keterlambatan_periode', 2)
            ->where('ringkasan.keterlambatan_buku_periode', 3)
            ->where('ringkasan.terlambat_count', 1)
            ->where('ringkasan.denda_lunas_periode', 5000)
            ->where('ringkasan.denda_lunas_transaksi', 2)
            ->where('ringkasan.peminjam_aktif_periode', 2)
            ->where('bukuPopuler.0.id_buku', $bookA->id_buku)
            ->where('trenDigital.total_baca', 2)
            ->where('trenDigital.total_unduh', 1));

    // 3. Verify triwulan (3 transaksi / 4 buku, 3 baca)
    $this->get('/internal/laporan?periode=triwulan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('laporan.ringkasan.pinjaman_transaksi', 3)
            ->where('laporan.ringkasan.pinjaman_buku', 4)
            ->where('laporan.tren_digital.total_baca', 3)
            ->where('laporan.tren_digital.total_unduh', 1));

    // 4. Verify tahun (4 transaksi / 5 buku)
    $this->get('/internal/laporan?periode=tahun')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('laporan.ringkasan.pinjaman_transaksi', 4)
            ->where('laporan.ringkasan.pinjaman_buku', 5));

    // 5. Verify XLSX structure (4 sheets) & formula-injection sanitization
    $xlsxBinary = $this->get('/internal/laporan/ekspor/xlsx?periode=bulan')
        ->assertOk()
        ->getContent();
    expect($xlsxBinary)->toBeString();

    $tmpXlsx = tempnam(sys_get_temp_dir(), 't24_xlsx_');
    expect($tmpXlsx)->not->toBeFalse();
    file_put_contents((string) $tmpXlsx, (string) $xlsxBinary);

    $zip = new ZipArchive;
    expect($zip->open((string) $tmpXlsx))->toBeTrue();

    $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
    $sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $sheet2 = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
    $sheet3 = (string) $zip->getFromName('xl/worksheets/sheet3.xml');
    $sheet4 = (string) $zip->getFromName('xl/worksheets/sheet4.xml');
    $zip->close();
    @unlink((string) $tmpXlsx);

    $sheet2Dom = new DOMDocument;
    expect($sheet2Dom->loadXML($sheet2))->toBeTrue();
    $sheet2DecodedValues = [];
    foreach ($sheet2Dom->getElementsByTagName('t') as $textNode) {
        $sheet2DecodedValues[] = $textNode->textContent;
    }

    expect($workbookXml)
        ->toContain('Ringkasan')
        ->toContain('Judul Populer')
        ->toContain('Tren Digital')
        ->toContain('Distribusi Koleksi')
        ->and($sheet1)->toContain('<v>5000</v>')->toContain('<v>2000</v>')->toContain('<v>3000</v>')
        ->and($sheet2)->toContain('&apos;=SUM(1+1) Algoritma Terapan')
        ->and($sheet2)->not->toContain('<t xml:space="preserve">=SUM(1+1)')
        ->and($sheet2DecodedValues)->toContain("'=SUM(1+1) Algoritma Terapan")
        ->and($sheet3)->toContain('2026-06-03')->toContain('2026-06-10')
        ->and($sheet4)->toContain('buku_digital');

    // 6. Verify PDF 1.4 structure & contents
    $pdfBinary = $this->get('/internal/laporan/ekspor/pdf?periode=bulan')
        ->assertOk()
        ->getContent();
    expect((string) $pdfBinary)
        ->toStartWith('%PDF-1.4')
        ->toContain('xref')
        ->toContain('startxref')
        ->toContain('%%EOF')
        ->toContain('Laporan Perpustakaan SiMPus')
        ->toContain('Rp5.000')
        ->toContain('2 transaksi | 3 unit buku')
        ->toContain('Algoritma Terapan')
        ->toContain('2 baca | 1 unduh | 2 pengguna unik')
        ->toContain('Definisi Metrik');
});
