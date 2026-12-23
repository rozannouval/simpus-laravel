<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Services\Sirkulasi\LayananPeminjamanService;
use App\Services\Sirkulasi\PeminjamanDitolakException;
use App\Services\Sirkulasi\TokenKonfirmasiKedaluwarsaException;
use App\Services\Sirkulasi\TokenKonfirmasiTidakValidException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

/**
 * Spawn two real parallel PHP CLI processes against isolated MySQL simpus_test.
 *
 * @param  array<string, mixed>  $payloadA
 * @param  array<string, mixed>  $payloadB
 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
 */
function runParallelBorrowWorkers(array $payloadA, array $payloadB): array
{
    $startAt = microtime(true) + 0.45;
    $payloadA['start_at'] = $startAt;
    $payloadB['start_at'] = $startAt;

    $workerCode = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config(['database.default' => 'mysql_testing']);
Illuminate\Support\Facades\DB::purge('mysql_testing');
Illuminate\Support\Facades\DB::setDefaultConnection('mysql_testing');

$row = Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db');
if (! is_object($row) || ($row->db ?? '') !== 'simpus_test') {
    echo json_encode(['ok' => false, 'error_class' => 'UnsafeDb', 'message' => 'Not simpus_test']);
    exit(1);
}

$p = json_decode(base64_decode($argv[1]), true, 512, JSON_THROW_ON_ERROR);
while (microtime(true) < (float) $p['start_at']) {
    usleep(2000);
}

try {
    $anggota = App\Models\Anggota::query()->findOrFail($p['id_anggota']);
    $service = app(App\Services\Sirkulasi\LayananPeminjamanService::class);
    $now = Carbon\CarbonImmutable::parse($p['now'], 'Asia/Jakarta');
    $hasil = $service->konfirmasiPinjamQr(
        anggota: $anggota,
        token: $p['token'],
        bukuIds: $p['buku_ids'],
        sessionId: $p['session_id'],
        sekarang: $now,
        ipAddress: '127.0.0.1',
    );
    echo json_encode([
        'ok' => true,
        'sudah_ada' => $hasil->sudahAda,
        'id_transaksi' => $hasil->idTransaksi,
        'jumlah_buku' => $hasil->jumlahBuku,
    ]);
} catch (Throwable $e) {
    echo json_encode([
        'ok' => false,
        'error_class' => get_class($e),
        'message' => $e->getMessage(),
    ]);
}
PHP;

    $cmdA = [PHP_BINARY, '-r', $workerCode, base64_encode((string) json_encode($payloadA, JSON_THROW_ON_ERROR))];
    $cmdB = [PHP_BINARY, '-r', $workerCode, base64_encode((string) json_encode($payloadB, JSON_THROW_ON_ERROR))];

    $spec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $root = base_path();
    $procA = proc_open($cmdA, $spec, $pipesA, $root);
    $procB = proc_open($cmdB, $spec, $pipesB, $root);

    if (! is_resource($procA) || ! is_resource($procB)) {
        throw new RuntimeException('Failed to spawn parallel worker processes.');
    }

    fclose($pipesA[0]);
    fclose($pipesB[0]);

    $outA = (string) stream_get_contents($pipesA[1]);
    $errA = (string) stream_get_contents($pipesA[2]);
    $outB = (string) stream_get_contents($pipesB[1]);
    $errB = (string) stream_get_contents($pipesB[2]);

    fclose($pipesA[1]);
    fclose($pipesA[2]);
    fclose($pipesB[1]);
    fclose($pipesB[2]);

    proc_close($procA);
    proc_close($procB);

    $resA = json_decode(trim($outA), true);
    $resB = json_decode(trim($outB), true);

    if (! is_array($resA) || ! is_array($resB)) {
        throw new RuntimeException("Worker output invalid. A=[{$outA} | {$errA}] B=[{$outB} | {$errB}]");
    }

    return [$resA, $resB];
}

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->createdBukuIds = [];
    $this->cleanupSyntheticRows(
        anggotaIds: ['T18-MHS-01', 'T18-MHS-02', 'T18-DSN-01'],
        transaksiIds: ['T18-TX-DENDA', 'T18-TX-KUOTA-1', 'T18-TX-KUOTA-2'],
        penggunaIds: ['T18-PTG-01', 'T18-PMP-01', 'T18-PTG-OFF'],
    );
    DB::table('koleksi')->where('isbn', 'like', '978-T18-%')->delete();

    Anggota::query()->create([
        'id_anggota' => 'T18-MHS-01',
        'nim_nip' => '001801',
        'nama_lengkap' => 'Mahasiswa Satu T18',
        'email' => 't18-mhs1@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T18-MHS-02',
        'nim_nip' => '001802',
        'nama_lengkap' => 'Mahasiswa Dua T18',
        'email' => 't18-mhs2@example.invalid',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Teknik Informatika',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiMhs#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T18-DSN-01',
        'nim_nip' => '1985181',
        'nama_lengkap' => 'Dosen T18',
        'email' => 't18-dsn@example.invalid',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'status_aktif' => true,
        'password_hash' => Hash::make('SandiDsn#2026'),
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T18-PTG-01',
        'nim_nip' => '1990181',
        'nama_lengkap' => 'Petugas Aktif T18',
        'email' => 't18-ptg@example.invalid',
        'jenis_anggota' => 'pegawai',
        'role' => 'petugas',
        'password_hash' => Hash::make('SandiPtg#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T18-PMP-01',
        'nim_nip' => '1978181',
        'nama_lengkap' => 'Pimpinan T18',
        'email' => 't18-pmp@example.invalid',
        'jenis_anggota' => 'pegawai',
        'role' => 'pimpinan',
        'password_hash' => Hash::make('SandiPmp#2026'),
        'status_aktif' => true,
    ]);

    Anggota::query()->create([
        'id_anggota' => 'T18-PTG-OFF',
        'nim_nip' => '1990182',
        'nama_lengkap' => 'Petugas Nonaktif T18',
        'email' => 't18-off@example.invalid',
        'jenis_anggota' => 'pegawai',
        'role' => 'petugas',
        'password_hash' => Hash::make('SandiPtg#2026'),
        'status_aktif' => false,
    ]);

    $this->bukuA = Koleksi::query()->create([
        'isbn' => '978-T18-0001',
        'judul' => 'Arsitektur T18 A',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T18-A',
    ]);
    $this->bukuB = Koleksi::query()->create([
        'isbn' => '978-T18-0002',
        'judul' => 'Algoritma T18 B',
        'jenis_koleksi' => 'buku_umum',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-T18-B',
    ]);
    $this->bukuC = Koleksi::query()->create([
        'isbn' => '978-T18-0003',
        'judul' => 'Basis Data T18 C',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T18-C',
    ]);
    $this->bukuD = Koleksi::query()->create([
        'isbn' => '978-T18-0004',
        'judul' => 'Jaringan T18 D',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T18-D',
    ]);

    Eksemplar::query()->create(['id_buku' => $this->bukuA->id_buku, 'kode_inventaris' => 'INV-T18-A1', 'status' => 'tersedia']);
    Eksemplar::query()->create(['id_buku' => $this->bukuA->id_buku, 'kode_inventaris' => 'INV-T18-A2', 'status' => 'tersedia']);
    Eksemplar::query()->create(['id_buku' => $this->bukuB->id_buku, 'kode_inventaris' => 'INV-T18-B1', 'status' => 'tersedia']);
    Eksemplar::query()->create(['id_buku' => $this->bukuC->id_buku, 'kode_inventaris' => 'INV-T18-C1', 'status' => 'tersedia']);
    Eksemplar::query()->create(['id_buku' => $this->bukuC->id_buku, 'kode_inventaris' => 'INV-T18-C2', 'status' => 'tersedia']);
    Eksemplar::query()->create(['id_buku' => $this->bukuD->id_buku, 'kode_inventaris' => 'INV-T18-D1', 'status' => 'tersedia']);
    Eksemplar::query()->create(['id_buku' => $this->bukuD->id_buku, 'kode_inventaris' => 'INV-T18-D2', 'status' => 'tersedia']);

    $this->createdBukuIds = [
        $this->bukuA->id_buku,
        $this->bukuB->id_buku,
        $this->bukuC->id_buku,
        $this->bukuD->id_buku,
    ];
});

afterEach(function () {
    $allT18Books = DB::table('koleksi')
        ->where('isbn', 'like', '978-T18-%')
        ->pluck('id_buku')
        ->map(static fn (mixed $id): int => (int) $id)
        ->all();

    $this->cleanupSyntheticRows(
        anggotaIds: ['T18-MHS-01', 'T18-MHS-02', 'T18-DSN-01'],
        transaksiIds: ['T18-TX-DENDA', 'T18-TX-KUOTA-1', 'T18-TX-KUOTA-2'],
        penggunaIds: ['T18-PTG-01', 'T18-PMP-01', 'T18-PTG-OFF'],
        bukuIds: array_values(array_unique(array_merge($this->createdBukuIds ?? [], $allT18Books))),
    );
});

test('U06 QR borrow on March 1 sets due March 8 with two details and manual borrow audits staff actor', function () {
    $service = app(LayananPeminjamanService::class);
    $mhs = Anggota::query()->findOrFail('T18-MHS-01');
    $dsn = Anggota::query()->findOrFail('T18-DSN-01');
    $petugas = Anggota::query()->findOrFail('T18-PTG-01');
    $pimpinan = Anggota::query()->findOrFail('T18-PMP-01');
    $petugasOff = Anggota::query()->findOrFail('T18-PTG-OFF');

    $now = CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta');
    $ids = [$this->bukuA->id_buku, $this->bukuB->id_buku];
    $issued = $service->terbitkanTokenQr($mhs, $ids, 'sess-u06', $now);

    $hasil = $service->konfirmasiPinjamQr($mhs, $issued['token'], $ids, 'sess-u06', $now, '127.0.0.1');

    expect($hasil->sudahAda)->toBeFalse()
        ->and($hasil->tanggalPinjam)->toBe('2026-03-01')
        ->and($hasil->tanggalKembaliRencana)->toBe('2026-03-08')
        ->and($hasil->metodeDeteksi)->toBe('qr_code')
        ->and($hasil->petugasId)->toBeNull()
        ->and($hasil->jumlahBuku)->toBe(2);

    $tx = Peminjaman::query()->findOrFail($hasil->idTransaksi);
    expect($tx->status_denda)->toBe('tidak_ada_denda')
        ->and(DetailPeminjaman::query()->where('id_transaksi', $hasil->idTransaksi)->count())->toBe(2)
        ->and((int) $this->bukuA->fresh()->tersedia)->toBe(1)
        ->and((int) $this->bukuB->fresh()->tersedia)->toBe(0)
        ->and(Eksemplar::query()->where('id_buku', $this->bukuB->id_buku)->value('status'))->toBe('dipinjam')
        ->and(AuditLog::query()->where('id_anggota', 'T18-MHS-01')->where('aksi', 'pinjam_qr')->count())->toBe(1);

    // Regular anggota, pimpinan, and inactive petugas cannot create manual borrows
    expect(fn () => $service->terbitkanTokenManual($mhs, $dsn, [$this->bukuC->id_buku], 'sess-a', $now))
        ->toThrow(PeminjamanDitolakException::class);
    expect(fn () => $service->terbitkanTokenManual($pimpinan, $dsn, [$this->bukuC->id_buku], 'sess-p', $now))
        ->toThrow(PeminjamanDitolakException::class);
    expect(fn () => $service->terbitkanTokenManual($petugasOff, $dsn, [$this->bukuC->id_buku], 'sess-o', $now))
        ->toThrow(PeminjamanDitolakException::class);

    // Active petugas manual borrow for dosen uses semester-end due date (2026-06-30)
    $manualToken = $service->terbitkanTokenManual($petugas, $dsn, [$this->bukuC->id_buku], 'sess-m', $now);
    $manualHasil = $service->konfirmasiPinjamManual($petugas, $dsn, $manualToken['token'], [$this->bukuC->id_buku], 'sess-m', $now, '127.0.0.1');

    expect($manualHasil->metodeDeteksi)->toBe('manual')
        ->and($manualHasil->petugasId)->toBe('T18-PTG-01')
        ->and($manualHasil->tanggalKembaliRencana)->toBe('2026-06-30')
        ->and(AuditLog::query()->where('id_pengguna_internal', 'T18-PTG-01')->where('aksi', 'pinjam_manual')->count())->toBe(1);

    $manualTx = Peminjaman::query()->findOrFail($manualHasil->idTransaksi);
    expect($manualTx->peminjam?->id_anggota)->toBe('T18-DSN-01')
        ->and($manualTx->petugas?->id_anggota)->toBe('T18-PTG-01');
});

test('U07 confirmation re-validates live state and rejects tampered, expired, mismatched, or wrong-session tokens', function () {
    $service = app(LayananPeminjamanService::class);
    $mhs = Anggota::query()->findOrFail('T18-MHS-01');
    $other = Anggota::query()->findOrFail('T18-MHS-02');
    $now = CarbonImmutable::parse('2026-03-01 10:00:00', 'Asia/Jakarta');

    $issued = $service->terbitkanTokenQr($mhs, [$this->bukuA->id_buku], 'sess-u07', $now);

    // Tampered token, wrong member, wrong session, altered book IDs, expired token
    expect(fn () => $service->konfirmasiPinjamQr($mhs, $issued['token'].'x', [$this->bukuA->id_buku], 'sess-u07', $now))
        ->toThrow(TokenKonfirmasiTidakValidException::class);
    expect(fn () => $service->konfirmasiPinjamQr($other, $issued['token'], [$this->bukuA->id_buku], 'sess-u07', $now))
        ->toThrow(TokenKonfirmasiTidakValidException::class);
    expect(fn () => $service->konfirmasiPinjamQr($mhs, $issued['token'], [$this->bukuA->id_buku], 'sess-other', $now))
        ->toThrow(TokenKonfirmasiTidakValidException::class);
    expect(fn () => $service->konfirmasiPinjamQr($mhs, $issued['token'], [$this->bukuC->id_buku], 'sess-u07', $now))
        ->toThrow(TokenKonfirmasiTidakValidException::class);
    expect(fn () => $service->konfirmasiPinjamQr($mhs, $issued['token'], [$this->bukuA->id_buku], 'sess-u07', $now->addSeconds(901)))
        ->toThrow(TokenKonfirmasiKedaluwarsaException::class);

    // Mutate member to inactive after preview token issued
    $mhs->status_aktif = false;
    $mhs->save();
    expect(fn () => $service->konfirmasiPinjamQr($mhs, $issued['token'], [$this->bukuA->id_buku], 'sess-u07', $now))
        ->toThrow(PeminjamanDitolakException::class);
    $mhs->status_aktif = true;
    $mhs->save();

    // Add unpaid positive fine after preview token issued
    DB::table('peminjaman')->insert([
        'id_transaksi' => 'T18-TX-DENDA',
        'id_anggota' => 'T18-MHS-01',
        'tanggal_pinjam' => '2026-02-01',
        'tanggal_kembali_rencana' => '2026-02-08',
        'tanggal_kembali_aktual' => '2026-02-10',
        'status' => 'dikembalikan',
        'total_denda' => 2000,
        'status_denda' => 'belum_bayar',
        'metode_deteksi' => 'qr_code',
    ]);
    DB::table('denda')->insert([
        'id_transaksi' => 'T18-TX-DENDA',
        'jumlah_hari_terlambat' => 2,
        'nominal_denda' => 2000,
        'status_pembayaran' => 'belum_bayar',
    ]);
    expect(fn () => $service->konfirmasiPinjamQr($mhs, $issued['token'], [$this->bukuA->id_buku], 'sess-u07', $now))
        ->toThrow(PeminjamanDitolakException::class);
    DB::table('denda')->where('id_transaksi', 'T18-TX-DENDA')->delete();
    DB::table('peminjaman')->where('id_transaksi', 'T18-TX-DENDA')->delete();

    // Change book to referensi after preview token issued
    $this->bukuA->jenis_koleksi = 'referensi';
    $this->bukuA->save();
    expect(fn () => $service->konfirmasiPinjamQr($mhs, $issued['token'], [$this->bukuA->id_buku], 'sess-u07', $now))
        ->toThrow(PeminjamanDitolakException::class);
    $this->bukuA->jenis_koleksi = 'buku_komputer';
    $this->bukuA->save();

    // Reduce stock to 0 after preview token issued
    $this->bukuA->tersedia = 0;
    $this->bukuA->save();
    expect(fn () => $service->konfirmasiPinjamQr($mhs, $issued['token'], [$this->bukuA->id_buku], 'sess-u07', $now))
        ->toThrow(PeminjamanDitolakException::class);

    expect(Peminjaman::query()->where('id_anggota', 'T18-MHS-01')->count())->toBe(0);
});

test('U08 duplicate confirmation sequential and across two parallel MySQL connections stays idempotent', function () {
    $service = app(LayananPeminjamanService::class);
    $mhs = Anggota::query()->findOrFail('T18-MHS-01');
    $now = CarbonImmutable::parse('2026-03-01 11:00:00', 'Asia/Jakarta');
    $ids = [$this->bukuA->id_buku, $this->bukuB->id_buku];
    $issued = $service->terbitkanTokenQr($mhs, $ids, 'sess-u08', $now);

    $payload = [
        'id_anggota' => 'T18-MHS-01',
        'token' => $issued['token'],
        'buku_ids' => $ids,
        'session_id' => 'sess-u08',
        'now' => $now->toIso8601String(),
    ];

    [$resA, $resB] = runParallelBorrowWorkers($payload, $payload);

    expect($resA['ok'])->toBeTrue()
        ->and($resB['ok'])->toBeTrue()
        ->and($resA['id_transaksi'])->toBe($issued['id_transaksi'])
        ->and($resB['id_transaksi'])->toBe($issued['id_transaksi']);

    // Sequential third replay also returns identical transaction
    $third = $service->konfirmasiPinjamQr($mhs, $issued['token'], $ids, 'sess-u08', $now);
    expect($third->sudahAda)->toBeTrue()
        ->and($third->idTransaksi)->toBe($issued['id_transaksi']);

    expect(Peminjaman::query()->where('id_anggota', 'T18-MHS-01')->count())->toBe(1)
        ->and(DetailPeminjaman::query()->where('id_transaksi', $issued['id_transaksi'])->count())->toBe(2)
        ->and((int) $this->bukuA->fresh()->tersedia)->toBe(1)
        ->and((int) $this->bukuB->fresh()->tersedia)->toBe(0)
        ->and(AuditLog::query()->where('id_anggota', 'T18-MHS-01')->where('aksi', 'pinjam_qr')->count())->toBe(1);
});

test('U09 two parallel MySQL connections racing for last copy allow exactly one borrow', function () {
    $service = app(LayananPeminjamanService::class);
    $mhs1 = Anggota::query()->findOrFail('T18-MHS-01');
    $mhs2 = Anggota::query()->findOrFail('T18-MHS-02');
    $now = CarbonImmutable::parse('2026-03-01 12:00:00', 'Asia/Jakarta');

    $tok1 = $service->terbitkanTokenQr($mhs1, [$this->bukuB->id_buku], 'sess-race-1', $now);
    $tok2 = $service->terbitkanTokenQr($mhs2, [$this->bukuB->id_buku], 'sess-race-2', $now);

    [$resA, $resB] = runParallelBorrowWorkers(
        [
            'id_anggota' => 'T18-MHS-01',
            'token' => $tok1['token'],
            'buku_ids' => [$this->bukuB->id_buku],
            'session_id' => 'sess-race-1',
            'now' => $now->toIso8601String(),
        ],
        [
            'id_anggota' => 'T18-MHS-02',
            'token' => $tok2['token'],
            'buku_ids' => [$this->bukuB->id_buku],
            'session_id' => 'sess-race-2',
            'now' => $now->toIso8601String(),
        ],
    );

    $successes = count(array_filter([$resA, $resB], static fn (array $r): bool => $r['ok'] === true));
    $failures = count(array_filter([$resA, $resB], static fn (array $r): bool => $r['ok'] === false && $r['error_class'] === PeminjamanDitolakException::class));

    expect($successes)->toBe(1)
        ->and($failures)->toBe(1)
        ->and((int) $this->bukuB->fresh()->tersedia)->toBe(0)
        ->and(DetailPeminjaman::query()->where('id_buku', $this->bukuB->id_buku)->count())->toBe(1);
});

test('U09 single member with quota remaining 1 racing two parallel borrows succeeds exactly once', function () {
    $service = app(LayananPeminjamanService::class);
    $mhs = Anggota::query()->findOrFail('T18-MHS-01');
    $now = CarbonImmutable::parse('2026-03-01 13:00:00', 'Asia/Jakarta');

    // Seed 2 existing active books for T18-MHS-01 (quota = 3 -> remaining = 1)
    $eksA1 = Eksemplar::query()->where('kode_inventaris', 'INV-T18-A1')->firstOrFail();
    $eksA2 = Eksemplar::query()->where('kode_inventaris', 'INV-T18-A2')->firstOrFail();
    $eksA1->update(['status' => 'dipinjam']);
    $eksA2->update(['status' => 'dipinjam']);
    $this->bukuA->update(['tersedia' => 0]);

    DB::table('peminjaman')->insert([
        [
            'id_transaksi' => 'T18-TX-KUOTA-1',
            'id_anggota' => 'T18-MHS-01',
            'tanggal_pinjam' => '2026-03-01',
            'tanggal_kembali_rencana' => '2026-03-08',
            'status' => 'dipinjam',
            'metode_deteksi' => 'qr_code',
        ],
        [
            'id_transaksi' => 'T18-TX-KUOTA-2',
            'id_anggota' => 'T18-MHS-01',
            'tanggal_pinjam' => '2026-03-01',
            'tanggal_kembali_rencana' => '2026-03-08',
            'status' => 'dipinjam',
            'metode_deteksi' => 'qr_code',
        ],
    ]);
    DB::table('detail_peminjaman')->insert([
        ['id_transaksi' => 'T18-TX-KUOTA-1', 'id_buku' => $this->bukuA->id_buku, 'id_eksemplar' => $eksA1->id_eksemplar, 'status_detail' => 'dipinjam'],
        ['id_transaksi' => 'T18-TX-KUOTA-2', 'id_buku' => $this->bukuA->id_buku, 'id_eksemplar' => $eksA2->id_eksemplar, 'status_detail' => 'dipinjam'],
    ]);

    $tokC = $service->terbitkanTokenQr($mhs, [$this->bukuC->id_buku], 'sess-q1', $now);
    $tokD = $service->terbitkanTokenQr($mhs, [$this->bukuD->id_buku], 'sess-q2', $now);

    [$resA, $resB] = runParallelBorrowWorkers(
        [
            'id_anggota' => 'T18-MHS-01',
            'token' => $tokC['token'],
            'buku_ids' => [$this->bukuC->id_buku],
            'session_id' => 'sess-q1',
            'now' => $now->toIso8601String(),
        ],
        [
            'id_anggota' => 'T18-MHS-01',
            'token' => $tokD['token'],
            'buku_ids' => [$this->bukuD->id_buku],
            'session_id' => 'sess-q2',
            'now' => $now->toIso8601String(),
        ],
    );

    $successes = count(array_filter([$resA, $resB], static fn (array $r): bool => $r['ok'] === true));
    $failures = count(array_filter([$resA, $resB], static fn (array $r): bool => $r['ok'] === false && $r['error_class'] === PeminjamanDitolakException::class));

    $totalActive = DB::table('detail_peminjaman')
        ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
        ->where('peminjaman.id_anggota', 'T18-MHS-01')
        ->whereIn('peminjaman.status', ['dipinjam', 'terlambat'])
        ->where('detail_peminjaman.status_detail', 'dipinjam')
        ->count();

    expect($successes)->toBe(1)
        ->and($failures)->toBe(1)
        ->and($totalActive)->toBe(3)
        ->and(((int) $this->bukuC->fresh()->tersedia) + ((int) $this->bukuD->fresh()->tersedia))->toBe(3);
});

test('U10 mid-transaction failure rolls back parent, details, stock, eksemplar, and audit log completely', function () {
    $service = app(LayananPeminjamanService::class);
    $mhs = Anggota::query()->findOrFail('T18-MHS-01');
    $now = CarbonImmutable::parse('2026-03-01 14:00:00', 'Asia/Jakarta');
    $ids = [$this->bukuA->id_buku, $this->bukuB->id_buku];
    $issued = $service->terbitkanTokenQr($mhs, $ids, 'sess-u10', $now);

    expect(fn () => $service->konfirmasiPinjamQr(
        anggota: $mhs,
        token: $issued['token'],
        bukuIds: $ids,
        sessionId: 'sess-u10',
        sekarang: $now,
        sebelumAudit: static function (): void {
            throw new RuntimeException('Simulasi kegagalan tengah transaksi');
        },
    ))->toThrow(RuntimeException::class);

    expect(Peminjaman::query()->whereKey($issued['id_transaksi'])->exists())->toBeFalse()
        ->and(DetailPeminjaman::query()->where('id_transaksi', $issued['id_transaksi'])->count())->toBe(0)
        ->and((int) $this->bukuA->fresh()->tersedia)->toBe(2)
        ->and((int) $this->bukuB->fresh()->tersedia)->toBe(1)
        ->and(Eksemplar::query()->whereIn('id_buku', $ids)->where('status', 'dipinjam')->count())->toBe(0)
        ->and(AuditLog::query()->where('id_anggota', 'T18-MHS-01')->count())->toBe(0);
});
