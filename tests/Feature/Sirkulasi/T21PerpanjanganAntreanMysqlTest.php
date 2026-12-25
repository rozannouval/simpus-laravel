<?php

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\WaitingList;
use App\Services\Sirkulasi\LayananAntreanService;
use App\Services\Sirkulasi\LayananPeminjamanService;
use App\Services\Sirkulasi\LayananPerpanjanganService;
use App\Services\Sirkulasi\PerpanjanganAntreanDitolakException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

/**
 * @return list<int>
 */
function findT21BukuIds(): array
{
    /** @var list<int> $ids */
    $ids = DB::table('koleksi')
        ->where('isbn', 'like', '978-602-210-%')
        ->pluck('id_buku')
        ->map(static fn (mixed $id): int => (int) $id)
        ->all();

    return $ids;
}

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->cleanupSyntheticRows(
        anggotaIds: ['MHS-T21-01', 'MHS-T21-02', 'DSN-T21-01', 'PTG-T21-01', 'PMP-T21-01'],
        bukuIds: findT21BukuIds(),
    );
});

afterEach(function () {
    $this->cleanupSyntheticRows(
        anggotaIds: ['MHS-T21-01', 'MHS-T21-02', 'DSN-T21-01', 'PTG-T21-01', 'PMP-T21-01'],
        bukuIds: findT21BukuIds(),
    );
});

/**
 * Spawn two real parallel PHP CLI workers against isolated MySQL simpus_test.
 *
 * @param  array<string, mixed>  $payloadA
 * @param  array<string, mixed>  $payloadB
 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
 */
function runParallelT21Workers(string $mode, array $payloadA, array $payloadB): array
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
    $waktu = Carbon\CarbonImmutable::parse($p['waktu'], 'Asia/Jakarta');

    if ($p['mode'] === 'extend') {
        $pelaku = App\Models\Anggota::query()->findOrFail($p['id_anggota']);
        $service = app(App\Services\Sirkulasi\LayananPerpanjanganService::class);
        $hasil = $service->perpanjang(
            pelaku: $pelaku,
            idTransaksi: $p['id_transaksi'],
            sekarang: $waktu,
            ipAddress: '127.0.0.1',
        );
        echo json_encode([
            'ok' => true,
            'jumlah_extend' => $hasil->jumlahExtend,
            'tanggal_baru' => $hasil->tanggalKembaliBaru,
        ]);
    } elseif ($p['mode'] === 'join') {
        $anggota = App\Models\Anggota::query()->findOrFail($p['id_anggota']);
        $service = app(App\Services\Sirkulasi\LayananAntreanService::class);
        $hasil = $service->daftarAntrean(
            anggota: $anggota,
            idBuku: (int) $p['id_buku'],
            sekarang: $waktu,
            ipAddress: '127.0.0.1',
        );
        echo json_encode([
            'ok' => true,
            'id_waitlist' => $hasil->idWaitlist,
            'sudah_ada' => $hasil->sudahAda,
        ]);
    } else {
        $service = app(App\Services\Sirkulasi\LayananAntreanService::class);
        $allocated = $service->alokasikanUntukBuku(
            idBuku: (int) $p['id_buku'],
            sekarang: $waktu,
            ipAddress: '127.0.0.1',
        );
        echo json_encode([
            'ok' => true,
            'allocated_id' => $allocated?->id_waitlist,
            'allocated_anggota' => $allocated?->id_anggota,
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

function seedT21Fixtures(): array
{
    $hash = Hash::make('DemoT21#2026');

    $mhs1 = Anggota::query()->create([
        'id_anggota' => 'MHS-T21-01',
        'nim_nip' => '20262101',
        'nama_lengkap' => 'Ayu Mahasiswa Satu',
        'email' => 'ayu.t21@example.invalid',
        'no_telepon' => '081200002101',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $mhs2 = Anggota::query()->create([
        'id_anggota' => 'MHS-T21-02',
        'nim_nip' => '20262102',
        'nama_lengkap' => 'Bima Mahasiswa Dua',
        'email' => 'bima.t21@example.invalid',
        'no_telepon' => '081200002102',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $dosen = Anggota::query()->create([
        'id_anggota' => 'DSN-T21-01',
        'nim_nip' => '19852101',
        'nama_lengkap' => 'Dr. Citra Dosen',
        'email' => 'citra.t21@example.invalid',
        'no_telepon' => '081200002103',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $petugas = Anggota::query()->create([
        'id_anggota' => 'PTG-T21-01',
        'nim_nip' => '19902101',
        'nama_lengkap' => 'Dina Petugas',
        'email' => 'dina.t21@example.invalid',
        'no_telepon' => '081200002104',
        'jenis_anggota' => 'pegawai',
        'jurusan_prodi' => null,
        'role' => 'petugas',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $pimpinan = Anggota::query()->create([
        'id_anggota' => 'PMP-T21-01',
        'nim_nip' => '19782101',
        'nama_lengkap' => 'Eko Pimpinan',
        'email' => 'eko.t21@example.invalid',
        'no_telepon' => '081200002105',
        'jenis_anggota' => 'pegawai',
        'jurusan_prodi' => null,
        'role' => 'pimpinan',
        'status_aktif' => true,
        'password_hash' => $hash,
    ]);

    $book = Koleksi::query()->create([
        'isbn' => '978-602-210-001-1',
        'judul' => 'Algoritma Lanjutan',
        'pengarang' => 'Penulis T21',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'lokasi_rak' => 'RAK-T21-A',
    ]);

    $refBook = Koleksi::query()->create([
        'isbn' => '978-602-210-002-8',
        'judul' => 'Kamus Referensi',
        'pengarang' => 'Penulis Ref',
        'jenis_koleksi' => 'referensi',
        'jumlah_eksemplar' => 1,
        'tersedia' => 0,
        'lokasi_rak' => 'RAK-T21-R',
    ]);

    $copy = Eksemplar::query()->create([
        'id_buku' => $book->id_buku,
        'kode_inventaris' => 'INV-T21-1A',
        'kondisi' => 'baik',
        'status' => 'tersedia',
    ]);

    return compact('mhs1', 'mhs2', 'dosen', 'petugas', 'pimpinan', 'book', 'refBook', 'copy');
}

function pinjamT21(Anggota $anggota, int $idBuku, CarbonImmutable $tanggalPinjam): string
{
    $borrowService = app(LayananPeminjamanService::class);
    $issued = $borrowService->terbitkanTokenQr($anggota, [$idBuku], 'sess-t21-'.$anggota->id_anggota, $tanggalPinjam);
    $hasil = $borrowService->konfirmasiPinjamQr($anggota, $issued['token'], [$idBuku], 'sess-t21-'.$anggota->id_anggota, $tanggalPinjam, '127.0.0.1');

    return $hasil->idTransaksi;
}

test('U14 extends from March 8 to March 15 then March 22, blocks third extend, overdue, fine, waitlist, partial return, and parallel race', function () {
    $f = seedT21Fixtures();
    $extendService = app(LayananPerpanjanganService::class);
    $antreanService = app(LayananAntreanService::class);

    $txId = pinjamT21($f['mhs1'], $f['book']->id_buku, CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta'));
    $peminjaman = Peminjaman::query()->findOrFail($txId);
    expect($peminjaman->tanggal_kembali_rencana->toDateString())->toBe('2026-03-08')
        ->and($f['mhs1']->can('extend', $peminjaman))->toBeTrue()
        ->and($f['mhs2']->can('extend', $peminjaman))->toBeFalse()
        ->and($f['pimpinan']->can('extend', $peminjaman))->toBeFalse();

    // Perpanjangan 1: 8 Maret -> 15 Maret
    $ext1 = $extendService->perpanjang(
        pelaku: $f['mhs1'],
        idTransaksi: $txId,
        sekarang: CarbonImmutable::parse('2026-03-07 10:00:00', 'Asia/Jakarta'),
        ipAddress: '127.0.0.1',
    );
    expect($ext1->tanggalKembaliSebelumnya)->toBe('2026-03-08')
        ->and($ext1->tanggalKembaliBaru)->toBe('2026-03-15')
        ->and($ext1->jumlahExtend)->toBe(1);

    // Uji konkuren 2 koneksi pada sisa kuota extend 1 -> tepat 1 berhasil (22 Maret, extend=2), 1 ditolak
    $payload = [
        'id_anggota' => $f['mhs1']->id_anggota,
        'id_transaksi' => $txId,
        'waktu' => '2026-03-14 10:00:00',
    ];
    [$resA, $resB] = runParallelT21Workers('extend', $payload, $payload);
    $okCount = ((int) $resA['ok']) + ((int) $resB['ok']);
    expect($okCount)->toBe(1);

    $peminjaman->refresh();
    expect($peminjaman->tanggal_kembali_rencana->toDateString())->toBe('2026-03-22')
        ->and($peminjaman->jumlah_extend)->toBe(2);

    // Perpanjangan ke-3 ditolak tanpa mengubah tanggal
    expect(fn () => $extendService->perpanjang(
        pelaku: $f['mhs1'],
        idTransaksi: $txId,
        sekarang: CarbonImmutable::parse('2026-03-20 10:00:00', 'Asia/Jakarta'),
    ))->toThrow(PerpanjanganAntreanDitolakException::class);

    $peminjaman->refresh();
    expect($peminjaman->tanggal_kembali_rencana->toDateString())->toBe('2026-03-22')
        ->and($peminjaman->jumlah_extend)->toBe(2);

    // Reset ke extend 0 untuk menguji pemblokiran terlambat, denda, antrean orang lain, R3, dan rollback
    $peminjaman->update(['jumlah_extend' => 0, 'tanggal_kembali_rencana' => '2026-03-08']);

    // Terlambat (9 Maret > 8 Maret) ditolak
    expect(fn () => $extendService->perpanjang(
        pelaku: $f['mhs1'],
        idTransaksi: $txId,
        sekarang: CarbonImmutable::parse('2026-03-09 10:00:00', 'Asia/Jakarta'),
    ))->toThrow(PerpanjanganAntreanDitolakException::class);

    // Antrean anggota lain memblokir perpanjangan
    $wait = $antreanService->daftarAntrean($f['mhs2'], $f['book']->id_buku, CarbonImmutable::parse('2026-03-05 10:00:00', 'Asia/Jakarta'));
    expect(fn () => $extendService->perpanjang(
        pelaku: $f['mhs1'],
        idTransaksi: $txId,
        sekarang: CarbonImmutable::parse('2026-03-07 10:00:00', 'Asia/Jakarta'),
    ))->toThrow(PerpanjanganAntreanDitolakException::class);

    $antreanService->batalkanAntrean($f['mhs2'], $wait->idWaitlist, CarbonImmutable::parse('2026-03-06 10:00:00', 'Asia/Jakarta'));

    // Tunggakan denda positif memblokir perpanjangan
    $txDenda = Peminjaman::query()->create([
        'id_transaksi' => 'TX-T21-DENDA',
        'id_anggota' => $f['mhs1']->id_anggota,
        'tanggal_pinjam' => '2026-02-01',
        'tanggal_kembali_rencana' => '2026-02-08',
        'tanggal_kembali_aktual' => '2026-02-10',
        'status' => 'dikembalikan',
        'total_denda' => '2000.00',
        'status_denda' => 'belum_bayar',
        'metode_deteksi' => 'qr_code',
    ]);
    Denda::query()->create([
        'id_transaksi' => $txDenda->id_transaksi,
        'jumlah_hari_terlambat' => 2,
        'nominal_denda' => '2000.00',
        'status_pembayaran' => 'belum_bayar',
    ]);

    expect(fn () => $extendService->perpanjang(
        pelaku: $f['mhs1'],
        idTransaksi: $txId,
        sekarang: CarbonImmutable::parse('2026-03-07 10:00:00', 'Asia/Jakarta'),
    ))->toThrow(PerpanjanganAntreanDitolakException::class);

    Denda::query()->where('id_transaksi', $txDenda->id_transaksi)->update(['status_pembayaran' => 'lunas']);

    // Guard R3: jika detail sudah tidak dipinjam, perpanjangan induk ditolak
    DetailPeminjaman::query()->where('id_transaksi', $txId)->update(['status_detail' => 'dikembalikan']);
    expect(fn () => $extendService->perpanjang(
        pelaku: $f['mhs1'],
        idTransaksi: $txId,
        sekarang: CarbonImmutable::parse('2026-03-07 10:00:00', 'Asia/Jakarta'),
    ))->toThrow(PerpanjanganAntreanDitolakException::class);
    DetailPeminjaman::query()->where('id_transaksi', $txId)->update(['status_detail' => 'dipinjam']);

    // Rollback penuh saat gagal tengah transaksi
    $auditCountBefore = AuditLog::query()->where('aksi', 'perpanjangan_pinjam')->count();
    expect(fn () => $extendService->perpanjang(
        pelaku: $f['mhs1'],
        idTransaksi: $txId,
        sekarang: CarbonImmutable::parse('2026-03-07 10:00:00', 'Asia/Jakarta'),
        sebelumAudit: static function (): void {
            throw new RuntimeException('Simulasi gagal tengah perpanjangan');
        },
    ))->toThrow(RuntimeException::class);

    $peminjaman->refresh();
    expect($peminjaman->tanggal_kembali_rencana->toDateString())->toBe('2026-03-08')
        ->and($peminjaman->jumlah_extend)->toBe(0)
        ->and(AuditLog::query()->where('aksi', 'perpanjangan_pinjam')->count())->toBe($auditCountBefore);
});

test('U15 prioritizes dosen over earlier mahasiswa, allocates one copy atomically under concurrency, and reallocates on cancel without faking R5 statuses', function () {
    $f = seedT21Fixtures();
    $antreanService = app(LayananAntreanService::class);

    // Menolak antre saat stok masih tersedia, referensi, atau akun pegawai
    expect(fn () => $antreanService->daftarAntrean($f['mhs1'], $f['book']->id_buku, CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta')))
        ->toThrow(PerpanjanganAntreanDitolakException::class);
    expect(fn () => $antreanService->daftarAntrean($f['mhs1'], $f['refBook']->id_buku, CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta')))
        ->toThrow(PerpanjanganAntreanDitolakException::class);
    expect(fn () => $antreanService->daftarAntrean($f['petugas'], $f['book']->id_buku, CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta')))
        ->toThrow(PerpanjanganAntreanDitolakException::class);

    // Buat stok 0 (sedang dipinjam)
    $f['book']->update(['tersedia' => 0]);

    // Dua mahasiswa masuk lebih dulu, dosen masuk terakhir
    $qMhs1 = $antreanService->daftarAntrean($f['mhs1'], $f['book']->id_buku, CarbonImmutable::parse('2026-03-01 09:00:00', 'Asia/Jakarta'));
    $qMhs2 = $antreanService->daftarAntrean($f['mhs2'], $f['book']->id_buku, CarbonImmutable::parse('2026-03-02 09:00:00', 'Asia/Jakarta'));
    $qDosen = $antreanService->daftarAntrean($f['dosen'], $f['book']->id_buku, CarbonImmutable::parse('2026-03-03 09:00:00', 'Asia/Jakarta'));

    expect($qMhs1->status)->toBe('menunggu')
        ->and($qMhs2->status)->toBe('menunggu')
        ->and($qDosen->status)->toBe('menunggu');

    // Uji duplikat konkuren oleh anggota yang sama -> tepat 1 entri aktif
    $joinPayload = [
        'id_anggota' => $f['mhs1']->id_anggota,
        'id_buku' => $f['book']->id_buku,
        'waktu' => '2026-03-04 09:00:00',
    ];
    [$jA, $jB] = runParallelT21Workers('join', $joinPayload, $joinPayload);
    expect($jA['ok'])->toBeTrue()
        ->and($jB['ok'])->toBeTrue()
        ->and($jA['sudah_ada'])->toBeTrue()
        ->and($jB['sudah_ada'])->toBeTrue()
        ->and(WaitingList::query()->where('id_buku', $f['book']->id_buku)->where('id_anggota', $f['mhs1']->id_anggota)->count())->toBe(1);

    // Satu salinan kembali (tersedia = 1): dua worker paralel berebut mengalokasikan salinan itu
    $f['book']->update(['tersedia' => 1]);
    $allocPayload = [
        'id_buku' => $f['book']->id_buku,
        'waktu' => '2026-03-05 09:00:00',
    ];
    [$aA, $aB] = runParallelT21Workers('allocate', $allocPayload, $allocPayload);
    expect($aA['ok'])->toBeTrue()
        ->and($aB['ok'])->toBeTrue();

    // Tepat satu penerima dan harus DOSEN (prioritas atas 2 mahasiswa yang lebih dulu)
    $tersediaRows = WaitingList::query()->where('id_buku', $f['book']->id_buku)->where('status', 'tersedia')->get();
    expect($tersediaRows)->toHaveCount(1)
        ->and($tersediaRows->first()?->id_anggota)->toBe($f['dosen']->id_anggota)
        ->and($tersediaRows->first()?->waktu_notifikasi)->toBeNull()
        ->and($tersediaRows->first()?->batas_pengambilan)->toBeNull();

    // Urutan prioritas daftar: dosen (tersedia) -> mhs1 (1 Mar) -> mhs2 (2 Mar)
    $orderedIds = $antreanService->daftarAntreanTerurut($f['book']->id_buku)->pluck('id_anggota')->all();
    expect($orderedIds)->toBe([$f['dosen']->id_anggota, $f['mhs1']->id_anggota, $f['mhs2']->id_anggota]);

    // Policy & otorisasi pembatalan
    $dosenEntry = WaitingList::query()->findOrFail($qDosen->idWaitlist);
    expect($f['mhs1']->can('cancel', $dosenEntry))->toBeFalse()
        ->and($f['pimpinan']->can('cancel', $dosenEntry))->toBeFalse()
        ->and($f['dosen']->can('cancel', $dosenEntry))->toBeTrue()
        ->and($f['petugas']->can('cancel', $dosenEntry))->toBeTrue();

    expect(fn () => $antreanService->batalkanAntrean($f['pimpinan'], $qDosen->idWaitlist, CarbonImmutable::parse('2026-03-06 09:00:00', 'Asia/Jakarta')))
        ->toThrow(PerpanjanganAntreanDitolakException::class);

    // Pembatalan oleh dosen melepas slot tepat sekali ke MHS1 (pendaftar mahasiswa paling awal)
    $cancelDosen = $antreanService->batalkanAntrean($f['dosen'], $qDosen->idWaitlist, CarbonImmutable::parse('2026-03-06 09:00:00', 'Asia/Jakarta'));
    expect($cancelDosen->status)->toBe('dibatalkan')
        ->and($cancelDosen->sudahDibatalkan)->toBeFalse()
        ->and($cancelDosen->penerimaBerikutnyaIdAnggota)->toBe($f['mhs1']->id_anggota)
        ->and(WaitingList::query()->findOrFail($qMhs1->idWaitlist)->status)->toBe('tersedia')
        ->and(WaitingList::query()->findOrFail($qMhs2->idWaitlist)->status)->toBe('menunggu');

    // Pembatalan ulang idempoten tanpa realokasi atau audit tambahan
    $auditBeforeReplay = AuditLog::query()->where('aksi', 'batal_antrean')->count();
    $replayCancel = $antreanService->batalkanAntrean($f['dosen'], $qDosen->idWaitlist, CarbonImmutable::parse('2026-03-06 10:00:00', 'Asia/Jakarta'));
    expect($replayCancel->sudahDibatalkan)->toBeTrue()
        ->and(AuditLog::query()->where('aksi', 'batal_antrean')->count())->toBe($auditBeforeReplay);

    // Pastikan tidak pernah memalsukan status 'selesai' atau 'kedaluwarsa' sebelum R5
    $statuses = WaitingList::query()->where('id_buku', $f['book']->id_buku)->pluck('status')->unique()->all();
    expect($statuses)->not->toContain('selesai')
        ->and($statuses)->not->toContain('kedaluwarsa');
});
