<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Services\Sirkulasi\LayananPeminjamanService;
use App\Services\Sirkulasi\LayananPengembalianService;
use App\Services\Sirkulasi\PengembalianDitolakException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

/**
 * @return list<int>
 */
function findT20BukuIds(): array
{
    /** @var list<int> $ids */
    $ids = DB::table('koleksi')
        ->where('isbn', 'like', '978-602-200-%')
        ->pluck('id_buku')
        ->map(static fn (mixed $id): int => (int) $id)
        ->all();

    return $ids;
}

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->cleanupSyntheticRows(
        anggotaIds: ['MHS-T20-01', 'DSN-T20-01', 'PTG-T20-01', 'PMP-T20-01'],
        bukuIds: findT20BukuIds(),
    );
});

afterEach(function () {
    $this->cleanupSyntheticRows(
        anggotaIds: ['MHS-T20-01', 'DSN-T20-01', 'PTG-T20-01', 'PMP-T20-01'],
        bukuIds: findT20BukuIds(),
    );
});

/**
 * Spawn two real parallel PHP CLI workers against isolated MySQL simpus_test.
 *
 * @param  array<string, mixed>  $payloadA
 * @param  array<string, mixed>  $payloadB
 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
 */
function runParallelT20Workers(string $mode, array $payloadA, array $payloadB): array
{
    $startAt = microtime(true) + 0.45;
    $payloadA['mode'] = $mode;
    $payloadB['mode'] = $mode;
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
    $petugas = App\Models\Anggota::query()->findOrFail($p['petugas_id']);
    $service = app(App\Services\Sirkulasi\LayananPengembalianService::class);
    $waktu = Carbon\CarbonImmutable::parse($p['waktu'], 'Asia/Jakarta');

    if ($p['mode'] === 'return') {
        $kondisi = [];
        foreach ($p['kondisi_per_buku'] as $idBuku => $val) {
            $kondisi[(int) $idBuku] = (string) $val;
        }
        $hasil = $service->verifikasiDanKembalikan(
            petugas: $petugas,
            idTransaksi: $p['id_transaksi'],
            kondisiPerBuku: $kondisi,
            tanggalKembaliAktual: $waktu,
            ipAddress: '127.0.0.1',
        );
        echo json_encode([
            'ok' => true,
            'sudah_dikembalikan' => $hasil->sudahDikembalikan,
            'nominal_denda' => $hasil->nominalDenda,
            'id_denda' => $hasil->idDenda,
        ]);
    } else {
        $hasil = $service->bayarDenda(
            petugas: $petugas,
            idTransaksi: $p['id_transaksi'],
            metodePembayaran: $p['metode'],
            tanggalBayar: $waktu,
            nominalBayar: isset($p['nominal_bayar']) ? (int) $p['nominal_bayar'] : null,
            ipAddress: '127.0.0.1',
        );
        echo json_encode([
            'ok' => true,
            'sudah_lunas' => $hasil->sudahLunas,
            'metode' => $hasil->metodePembayaran,
            'nominal_denda' => $hasil->nominalDenda,
        ]);
    }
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

function seedT20ActorsAndBooks(): array
{
    $hash = Hash::make('DemoT20#2026');

    $mhs = Anggota::query()->create([
        'id_anggota' => 'MHS-T20-01',
        'nim_nip' => '20262001',
        'nama_lengkap' => 'Rina Mahasiswa T20',
        'email' => 'rina.t20@example.invalid',
        'no_telepon' => '081200002001',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $dosen = Anggota::query()->create([
        'id_anggota' => 'DSN-T20-01',
        'nim_nip' => '19852001',
        'nama_lengkap' => 'Dr. Andi Dosen T20',
        'email' => 'andi.t20@example.invalid',
        'no_telepon' => '081200002002',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $petugas = Anggota::query()->create([
        'id_anggota' => 'PTG-T20-01',
        'nim_nip' => '19902001',
        'nama_lengkap' => 'Siti Petugas T20',
        'email' => 'siti.t20@example.invalid',
        'no_telepon' => '081200002003',
        'jenis_anggota' => 'pegawai',
        'jurusan_prodi' => null,
        'role' => 'petugas',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $pimpinan = Anggota::query()->create([
        'id_anggota' => 'PMP-T20-01',
        'nim_nip' => '19782001',
        'nama_lengkap' => 'Budi Pimpinan T20',
        'email' => 'budi.t20@example.invalid',
        'no_telepon' => '081200002004',
        'jenis_anggota' => 'pegawai',
        'jurusan_prodi' => null,
        'role' => 'pimpinan',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $book1 = Koleksi::query()->create([
        'isbn' => '978-602-200-001-1',
        'judul' => 'Struktur Data Modern',
        'pengarang' => 'Penulis A',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T20-A',
    ]);
    $book2 = Koleksi::query()->create([
        'isbn' => '978-602-200-002-8',
        'judul' => 'Basis Data Relasional',
        'pengarang' => 'Penulis B',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 2,
        'lokasi_rak' => 'RAK-T20-B',
    ]);

    $copy1a = Eksemplar::query()->create([
        'id_buku' => $book1->id_buku,
        'kode_inventaris' => 'INV-T20-1A',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);
    $copy1b = Eksemplar::query()->create([
        'id_buku' => $book1->id_buku,
        'kode_inventaris' => 'INV-T20-1B',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);
    $copy2a = Eksemplar::query()->create([
        'id_buku' => $book2->id_buku,
        'kode_inventaris' => 'INV-T20-2A',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);
    $copy2b = Eksemplar::query()->create([
        'id_buku' => $book2->id_buku,
        'kode_inventaris' => 'INV-T20-2B',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);

    return compact('mhs', 'dosen', 'petugas', 'pimpinan', 'book1', 'book2', 'copy1a', 'copy1b', 'copy2a', 'copy2b');
}

function pinjamUntukT20(Anggota $anggota, array $bukuIds, CarbonImmutable $tanggalPinjam): string
{
    $borrowService = app(LayananPeminjamanService::class);
    $issued = $borrowService->terbitkanTokenQr($anggota, $bukuIds, 'sess-t20-'.$anggota->id_anggota, $tanggalPinjam);
    $hasil = $borrowService->konfirmasiPinjamQr($anggota, $issued['token'], $bukuIds, 'sess-t20-'.$anggota->id_anggota, $tanggalPinjam, '127.0.0.1');

    return $hasil->idTransaksi;
}

test('U11 calculates Rp0 on time, Rp4000 for 2 books 2 days late, Rp2000 when split, and Rp0 for dosen', function () {
    config(['simpus.sirkulasi.akhir_semester_uji' => '2026-06-30']);
    $f = seedT20ActorsAndBooks();
    $service = app(LayananPengembalianService::class);
    $pinjamPada = CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta');

    // 1. Dua buku jatuh tempo 8 Maret, kembali tepat 8 Maret -> Rp0 tanpa baris denda
    $txOnTime = pinjamUntukT20($f['mhs'], [$f['book1']->id_buku, $f['book2']->id_buku], $pinjamPada);
    $resOnTime = $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txOnTime,
        kondisiPerBuku: [
            $f['book1']->id_buku => 'baik',
            $f['book2']->id_buku => 'baik',
        ],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-08 15:00:00', 'Asia/Jakarta'),
        ipAddress: '127.0.0.1',
    );

    expect($resOnTime->sudahDikembalikan)->toBeFalse()
        ->and($resOnTime->totalHariTerlambat)->toBe(0)
        ->and($resOnTime->nominalDenda)->toBe(0)
        ->and($resOnTime->statusDenda)->toBe('tidak_ada_denda')
        ->and($resOnTime->idDenda)->toBeNull()
        ->and(Denda::query()->where('id_transaksi', $txOnTime)->exists())->toBeFalse()
        ->and($f['book1']->fresh()?->tersedia)->toBe(2)
        ->and($f['book2']->fresh()?->tersedia)->toBe(2);

    // 2. Dua buku jatuh tempo 8 Maret, kembali 10 Maret -> 2 x 2 x 1000 = Rp4.000
    $txLate = pinjamUntukT20($f['mhs'], [$f['book1']->id_buku, $f['book2']->id_buku], $pinjamPada);
    $resLate = $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txLate,
        kondisiPerBuku: [
            $f['book1']->id_buku => 'baik',
            $f['book2']->id_buku => 'baik',
        ],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-10 10:00:00', 'Asia/Jakarta'),
        ipAddress: '127.0.0.1',
    );

    $dendaLate = Denda::query()->where('id_transaksi', $txLate)->firstOrFail();
    expect($resLate->totalHariTerlambat)->toBe(4)
        ->and($resLate->nominalDenda)->toBe(4000)
        ->and($resLate->statusDenda)->toBe('belum_bayar')
        ->and($dendaLate->jumlah_hari_terlambat)->toBe(4)
        ->and($dendaLate->nominal_denda)->toBe('4000.00')
        ->and($dendaLate->status_pembayaran)->toBe('belum_bayar')
        ->and(Peminjaman::query()->findOrFail($txLate)->total_denda)->toBe('4000.00')
        ->and(Peminjaman::query()->findOrFail($txLate)->status_denda)->toBe('belum_bayar')
        ->and(DetailPeminjaman::query()->where('id_transaksi', $txLate)->where('petugas_kembali_id', $f['petugas']->id_anggota)->count())->toBe(2);

    // Lunasi denda txLate agar anggota dapat meminjam lagi pada skenario split
    $service->bayarDenda(
        petugas: $f['petugas'],
        idTransaksi: $txLate,
        metodePembayaran: 'tunai',
        tanggalBayar: CarbonImmutable::parse('2026-03-10 11:00:00', 'Asia/Jakarta'),
        nominalBayar: 4000,
    );

    // 3. Dua transaksi terpisah jatuh tempo 8 Maret: buku 1 kembali 8 Maret (Rp0), buku 2 kembali 10 Maret (Rp2.000)
    $txSplit1 = pinjamUntukT20($f['mhs'], [$f['book1']->id_buku], $pinjamPada);
    $txSplit2 = pinjamUntukT20($f['mhs'], [$f['book2']->id_buku], $pinjamPada);

    $resSplit1 = $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txSplit1,
        kondisiPerBuku: [$f['book1']->id_buku => 'baik'],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-08 11:00:00', 'Asia/Jakarta'),
    );
    $resSplit2 = $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txSplit2,
        kondisiPerBuku: [$f['book2']->id_buku => 'baik'],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-10 11:00:00', 'Asia/Jakarta'),
    );

    expect($resSplit1->nominalDenda + $resSplit2->nominalDenda)->toBe(2000);

    // 4. Dosen terlambat melewati akhir semester -> tetap Rp0
    $txDosen = pinjamUntukT20($f['dosen'], [$f['book1']->id_buku, $f['book2']->id_buku], $pinjamPada);
    $resDosen = $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txDosen,
        kondisiPerBuku: [
            $f['book1']->id_buku => 'baik',
            $f['book2']->id_buku => 'baik',
        ],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-07-05 11:00:00', 'Asia/Jakarta'),
    );

    expect($resDosen->totalHariTerlambat)->toBe(10)
        ->and($resDosen->nominalDenda)->toBe(0)
        ->and($resDosen->statusDenda)->toBe('tidak_ada_denda')
        ->and(Denda::query()->where('id_transaksi', $txDosen)->exists())->toBeFalse();
});

test('damaged books move to perbaikan without restoring borrowable stock and mismatched verification fails safely', function () {
    $f = seedT20ActorsAndBooks();
    $service = app(LayananPengembalianService::class);
    $pinjamPada = CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta');

    $txId = pinjamUntukT20($f['mhs'], [$f['book1']->id_buku, $f['book2']->id_buku], $pinjamPada);
    expect($f['book1']->fresh()?->tersedia)->toBe(1)
        ->and($f['book2']->fresh()?->tersedia)->toBe(1);

    // Verifikasi hanya 1 dari 2 buku -> ditolak
    expect(fn () => $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        kondisiPerBuku: [$f['book1']->id_buku => 'baik'],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-05 09:00:00', 'Asia/Jakarta'),
    ))->toThrow(PengembalianDitolakException::class);

    // Kondisi tidak valid -> ditolak
    expect(fn () => $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        kondisiPerBuku: [
            $f['book1']->id_buku => 'baik',
            $f['book2']->id_buku => 'hilang',
        ],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-05 09:00:00', 'Asia/Jakarta'),
    ))->toThrow(PengembalianDitolakException::class);

    // Tanggal kembali sebelum tanggal pinjam -> ditolak
    expect(fn () => $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        kondisiPerBuku: [
            $f['book1']->id_buku => 'baik',
            $f['book2']->id_buku => 'baik',
        ],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-02-28 09:00:00', 'Asia/Jakarta'),
    ))->toThrow(PengembalianDitolakException::class);

    // Pengembalian sah: buku 1 baik (pulih stok), buku 2 rusak_berat (perbaikan, tidak pulih stok)
    $hasil = $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        kondisiPerBuku: [
            $f['book1']->id_buku => 'baik',
            $f['book2']->id_buku => 'rusak_berat',
        ],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-06 09:00:00', 'Asia/Jakarta'),
    );

    $detailRusak = DetailPeminjaman::query()
        ->where('id_transaksi', $txId)
        ->where('id_buku', $f['book2']->id_buku)
        ->firstOrFail();
    $copyRusak = Eksemplar::query()->findOrFail($detailRusak->id_eksemplar);

    expect($hasil->bukuDipulihkanKeStok)->toBe([$f['book1']->id_buku])
        ->and($hasil->bukuPerluPerbaikan)->toHaveCount(1)
        ->and($hasil->bukuPerluPerbaikan[0]['kondisi'])->toBe('rusak_berat')
        ->and($f['book1']->fresh()?->tersedia)->toBe(2)
        ->and($f['book2']->fresh()?->tersedia)->toBe(1)
        ->and($copyRusak->status)->toBe('perbaikan')
        ->and($copyRusak->kondisi)->toBe('rusak_berat');
});

test('U12 repeating return sequentially and across two parallel MySQL connections restores stock and fine exactly once', function () {
    $f = seedT20ActorsAndBooks();
    $service = app(LayananPengembalianService::class);
    $pinjamPada = CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta');

    $txId = pinjamUntukT20($f['mhs'], [$f['book1']->id_buku, $f['book2']->id_buku], $pinjamPada);

    $payload = [
        'petugas_id' => $f['petugas']->id_anggota,
        'id_transaksi' => $txId,
        'kondisi_per_buku' => [
            (string) $f['book1']->id_buku => 'baik',
            (string) $f['book2']->id_buku => 'baik',
        ],
        'waktu' => '2026-03-10 10:00:00',
    ];

    [$resA, $resB] = runParallelT20Workers('return', $payload, $payload);
    expect($resA['ok'])->toBeTrue()
        ->and($resB['ok'])->toBeTrue();

    $flags = [(bool) $resA['sudah_dikembalikan'], (bool) $resB['sudah_dikembalikan']];
    sort($flags);
    expect($flags)->toBe([false, true]);

    // Panggilan ketiga sekuensial
    $resReplay = $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        kondisiPerBuku: [
            $f['book1']->id_buku => 'baik',
            $f['book2']->id_buku => 'baik',
        ],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-12 10:00:00', 'Asia/Jakarta'),
    );

    expect($resReplay->sudahDikembalikan)->toBeTrue()
        ->and($resReplay->nominalDenda)->toBe(4000)
        ->and($f['book1']->fresh()?->tersedia)->toBe(2)
        ->and($f['book2']->fresh()?->tersedia)->toBe(2)
        ->and(Denda::query()->where('id_transaksi', $txId)->count())->toBe(1)
        ->and(AuditLog::query()->where('aksi', 'pengembalian_buku')->count())->toBe(1);
});

test('U13 paying Rp4000 twice sequentially and concurrently creates single settlement, syncs statuses, and rejects invalid payments', function () {
    $f = seedT20ActorsAndBooks();
    $service = app(LayananPengembalianService::class);
    $pinjamPada = CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta');

    $txId = pinjamUntukT20($f['mhs'], [$f['book1']->id_buku, $f['book2']->id_buku], $pinjamPada);

    // Bayar sebelum buku dikembalikan -> ditolak
    expect(fn () => $service->bayarDenda(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        metodePembayaran: 'tunai',
        tanggalBayar: CarbonImmutable::parse('2026-03-10 10:00:00', 'Asia/Jakarta'),
    ))->toThrow(PengembalianDitolakException::class);

    $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        kondisiPerBuku: [
            $f['book1']->id_buku => 'baik',
            $f['book2']->id_buku => 'baik',
        ],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-10 10:00:00', 'Asia/Jakarta'),
    );

    // e_wallet tidak aktif otomatis (F07)
    expect(fn () => $service->bayarDenda(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        metodePembayaran: 'e_wallet',
        tanggalBayar: CarbonImmutable::parse('2026-03-10 11:00:00', 'Asia/Jakarta'),
    ))->toThrow(PengembalianDitolakException::class);

    // Pembayaran sebagian ditolak
    expect(fn () => $service->bayarDenda(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        metodePembayaran: 'tunai',
        tanggalBayar: CarbonImmutable::parse('2026-03-10 11:00:00', 'Asia/Jakarta'),
        nominalBayar: 2000,
    ))->toThrow(PengembalianDitolakException::class);

    // Tanggal bayar sebelum tanggal kembali ditolak
    expect(fn () => $service->bayarDenda(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        metodePembayaran: 'tunai',
        tanggalBayar: CarbonImmutable::parse('2026-03-09 11:00:00', 'Asia/Jakarta'),
    ))->toThrow(PengembalianDitolakException::class);

    // Dua koneksi paralel membayar bersamaan
    $payloadA = [
        'petugas_id' => $f['petugas']->id_anggota,
        'id_transaksi' => $txId,
        'metode' => 'tunai',
        'nominal_bayar' => 4000,
        'waktu' => '2026-03-10 12:00:00',
    ];
    $payloadB = [
        'petugas_id' => $f['petugas']->id_anggota,
        'id_transaksi' => $txId,
        'metode' => 'transfer',
        'nominal_bayar' => 4000,
        'waktu' => '2026-03-10 12:00:00',
    ];

    [$resA, $resB] = runParallelT20Workers('pay', $payloadA, $payloadB);
    expect($resA['ok'])->toBeTrue()
        ->and($resB['ok'])->toBeTrue();

    $lunasFlags = [(bool) $resA['sudah_lunas'], (bool) $resB['sudah_lunas']];
    sort($lunasFlags);
    expect($lunasFlags)->toBe([false, true]);

    $peminjaman = Peminjaman::query()->findOrFail($txId);
    $denda = Denda::query()->where('id_transaksi', $txId)->firstOrFail();

    expect($peminjaman->status_denda)->toBe('sudah_bayar')
        ->and($denda->status_pembayaran)->toBe('lunas')
        ->and($denda->nominal_denda)->toBe('4000.00')
        ->and($denda->tanggal_bayar?->toDateString())->toBe('2026-03-10')
        ->and(AuditLog::query()->where('aksi', 'pembayaran_denda')->count())->toBe(1);

    // Replay sekuensial dengan metode berbeda mempertahankan metode asli yang tercatat
    $replay = $service->bayarDenda(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        metodePembayaran: 'transfer',
        tanggalBayar: CarbonImmutable::parse('2026-03-15 12:00:00', 'Asia/Jakarta'),
        nominalBayar: 4000,
    );

    expect($replay->sudahLunas)->toBeTrue()
        ->and($replay->metodePembayaran)->toBe($denda->metode_pembayaran)
        ->and($replay->tanggalBayar)->toBe('2026-03-10')
        ->and(AuditLog::query()->where('aksi', 'pembayaran_denda')->count())->toBe(1);
});

test('authorization blocks non-petugas and mid-transaction failures roll back all return and payment mutations', function () {
    $f = seedT20ActorsAndBooks();
    $service = app(LayananPengembalianService::class);
    $pinjamPada = CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta');

    $txId = pinjamUntukT20($f['mhs'], [$f['book1']->id_buku], $pinjamPada);
    $peminjaman = Peminjaman::query()->findOrFail($txId);

    // Policy & service menolak anggota, pimpinan, dan petugas nonaktif
    expect($f['mhs']->can('return', $peminjaman))->toBeFalse()
        ->and($f['pimpinan']->can('return', $peminjaman))->toBeFalse()
        ->and($f['petugas']->can('return', $peminjaman))->toBeTrue()
        ->and($f['mhs']->can('payFine', $peminjaman))->toBeFalse()
        ->and($f['pimpinan']->can('payFine', $peminjaman))->toBeFalse()
        ->and($f['petugas']->can('payFine', $peminjaman))->toBeTrue();

    expect(fn () => $service->verifikasiDanKembalikan(
        petugas: $f['pimpinan'],
        idTransaksi: $txId,
        kondisiPerBuku: [$f['book1']->id_buku => 'baik'],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-10 09:00:00', 'Asia/Jakarta'),
    ))->toThrow(PengembalianDitolakException::class);

    // Rollback penuh saat gagal di tengah pengembalian
    expect(fn () => $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        kondisiPerBuku: [$f['book1']->id_buku => 'baik'],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-10 09:00:00', 'Asia/Jakarta'),
        sebelumAudit: static function (): void {
            throw new RuntimeException('Simulasi gagal tengah pengembalian');
        },
    ))->toThrow(RuntimeException::class);

    expect(Peminjaman::query()->findOrFail($txId)->status)->toBe('dipinjam')
        ->and(DetailPeminjaman::query()->where('id_transaksi', $txId)->value('status_detail'))->toBe('dipinjam')
        ->and($f['book1']->fresh()?->tersedia)->toBe(1)
        ->and(Denda::query()->where('id_transaksi', $txId)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('aksi', 'pengembalian_buku')->count())->toBe(0);

    // Kembalikan normal agar bisa uji rollback pembayaran
    $service->verifikasiDanKembalikan(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        kondisiPerBuku: [$f['book1']->id_buku => 'baik'],
        tanggalKembaliAktual: CarbonImmutable::parse('2026-03-10 09:00:00', 'Asia/Jakarta'),
    );

    expect(fn () => $service->bayarDenda(
        petugas: $f['petugas'],
        idTransaksi: $txId,
        metodePembayaran: 'transfer',
        tanggalBayar: CarbonImmutable::parse('2026-03-10 12:00:00', 'Asia/Jakarta'),
        sebelumAudit: static function (): void {
            throw new RuntimeException('Simulasi gagal tengah pembayaran');
        },
    ))->toThrow(RuntimeException::class);

    expect(Peminjaman::query()->findOrFail($txId)->status_denda)->toBe('belum_bayar')
        ->and(Denda::query()->where('id_transaksi', $txId)->value('status_pembayaran'))->toBe('belum_bayar')
        ->and(AuditLog::query()->where('aksi', 'pembayaran_denda')->count())->toBe(0);

    // Petugas nonaktif ditolak
    $f['petugas']->update(['status_aktif' => false]);
    expect(fn () => $service->bayarDenda(
        petugas: $f['petugas']->fresh() ?? $f['petugas'],
        idTransaksi: $txId,
        metodePembayaran: 'tunai',
        tanggalBayar: CarbonImmutable::parse('2026-03-10 12:00:00', 'Asia/Jakarta'),
    ))->toThrow(PengembalianDitolakException::class);
});
