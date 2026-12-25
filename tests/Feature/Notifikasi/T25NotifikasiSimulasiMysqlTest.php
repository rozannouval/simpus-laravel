<?php

use App\Mail\NotifikasiSimpusMail;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Denda;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\WaitingList;
use App\Services\Notifikasi\LayananNotifikasiSimulasiService;
use App\Services\Sirkulasi\LayananAntreanService;
use App\Services\Sirkulasi\LayananPengembalianService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesIsolatedMysqlTestDatabase;
use Tests\TestCase;

uses(TestCase::class, UsesIsolatedMysqlTestDatabase::class);

/**
 * @return list<int>
 */
function findT25BukuIds(): array
{
    /** @var list<int> $ids */
    $ids = DB::table('koleksi')
        ->where('isbn', 'like', '978-T25-%')
        ->pluck('id_buku')
        ->map(static fn (mixed $id): int => (int) $id)
        ->all();

    return $ids;
}

/**
 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
 */
function runParallelT25H3Workers(string $tanggalIso): array
{
    $startAt = microtime(true) + 0.45;
    $payload = base64_encode((string) json_encode([
        'tanggal' => $tanggalIso,
        'start_at' => $startAt,
    ], JSON_THROW_ON_ERROR));

    $workerCode = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config(['database.default' => 'mysql_testing', 'mail.default' => 'array']);
Illuminate\Support\Facades\DB::purge('mysql_testing');
Illuminate\Support\Facades\DB::setDefaultConnection('mysql_testing');

$row = Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db');
if (! is_object($row) || ($row->db ?? '') !== 'simpus_test') {
    echo json_encode(['ok' => false, 'message' => 'Unsafe DB']);
    exit(1);
}

$p = json_decode(base64_decode($argv[1]), true, 512, JSON_THROW_ON_ERROR);
while (microtime(true) < (float) $p['start_at']) {
    usleep(2000);
}

$service = app(App\Services\Notifikasi\LayananNotifikasiSimulasiService::class);
$hasil = $service->kirimPengingatH3(Carbon\CarbonImmutable::parse($p['tanggal'], 'Asia/Jakarta'));

echo json_encode([
    'ok' => true,
    'terkirim' => $hasil->terkirim,
    'duplikat' => $hasil->dilewatiDuplikat,
    'gagal' => $hasil->gagal,
]);
PHP;

    $cmd = [PHP_BINARY, '-r', $workerCode, $payload];
    $spec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $root = base_path();
    $procA = proc_open($cmd, $spec, $pipesA, $root);
    $procB = proc_open($cmd, $spec, $pipesB, $root);

    if (! is_resource($procA) || ! is_resource($procB)) {
        throw new RuntimeException('Gagal menjalankan proses paralel T25.');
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

/**
 * @return array{mhs1: Anggota, mhsNoMail: Anggota, mhsOff: Anggota, dosen: Anggota, petugas: Anggota}
 */
function seedT25Members(): array
{
    $hash = Hash::make('SandiT25#2026');

    $mhs1 = Anggota::query()->create([
        'id_anggota' => 'T25-MHS-01',
        'nim_nip' => '20252501',
        'nama_lengkap' => 'Mahasiswa Aktif T25',
        'email' => 'mhs1-t25@example.invalid',
        'no_telepon' => '081200250001',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    $mhsNoMail = Anggota::query()->create([
        'id_anggota' => 'T25-MHS-NM',
        'nim_nip' => '20252502',
        'nama_lengkap' => 'Mahasiswa Tanpa Email T25',
        'email' => null,
        'no_telepon' => '081200250002',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    $mhsOff = Anggota::query()->create([
        'id_anggota' => 'T25-MHS-OFF',
        'nim_nip' => '20252503',
        'nama_lengkap' => 'Mahasiswa Nonaktif T25',
        'email' => 'off-t25@example.invalid',
        'no_telepon' => '081200250003',
        'jenis_anggota' => 'mahasiswa',
        'jurusan_prodi' => 'Sistem Informasi',
        'role' => 'anggota',
        'password_hash' => $hash,
        'status_aktif' => false,
    ]);

    $dosen = Anggota::query()->create([
        'id_anggota' => 'T25-DSN-01',
        'nim_nip' => '19852501',
        'nama_lengkap' => 'Dosen Aktif T25',
        'email' => 'dosen-t25@example.invalid',
        'no_telepon' => '081200250004',
        'jenis_anggota' => 'dosen',
        'jurusan_prodi' => 'Teknik Informatika',
        'role' => 'anggota',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    $petugas = Anggota::query()->create([
        'id_anggota' => 'T25-PTG-01',
        'nim_nip' => '19902501',
        'nama_lengkap' => 'Petugas T25',
        'email' => 'petugas-t25@example.invalid',
        'no_telepon' => '081200250005',
        'jenis_anggota' => 'pegawai',
        'jurusan_prodi' => null,
        'role' => 'petugas',
        'password_hash' => $hash,
        'status_aktif' => true,
    ]);

    return compact('mhs1', 'mhsNoMail', 'mhsOff', 'dosen', 'petugas');
}

function createT25Loan(
    string $txId,
    string $idAnggota,
    int $idBuku,
    int $idEksemplar,
    string $tglPinjam,
    string $tglTempo,
    string $status = 'dipinjam',
    ?string $tglKembali = null,
    string $statusDetail = 'dipinjam',
): void {
    DB::table('peminjaman')->insert([
        'id_transaksi' => $txId,
        'id_anggota' => $idAnggota,
        'tanggal_pinjam' => $tglPinjam,
        'tanggal_kembali_rencana' => $tglTempo,
        'tanggal_kembali_aktual' => $tglKembali,
        'status' => $status,
        'jumlah_extend' => 0,
        'total_denda' => 0.00,
        'status_denda' => 'tidak_ada_denda',
        'metode_deteksi' => 'qr_code',
        'petugas_id' => null,
        'created_at' => $tglPinjam.' 08:00:00',
    ]);

    DB::table('detail_peminjaman')->insert([
        'id_transaksi' => $txId,
        'id_buku' => $idBuku,
        'id_eksemplar' => $idEksemplar,
        'status_detail' => $statusDetail,
        'tanggal_kembali_aktual' => $tglKembali,
        'petugas_kembali_id' => null,
    ]);
}

beforeEach(function () {
    $this->activateIsolatedMysqlTestDatabase();
    $this->t25AnggotaIds = ['T25-MHS-01', 'T25-MHS-NM', 'T25-MHS-OFF', 'T25-DSN-01', 'T25-PTG-01'];
    $this->t25TxIds = ['T25-TX-H3-MHS', 'T25-TX-H3-DSN', 'T25-TX-H4', 'T25-TX-H2', 'T25-TX-RET', 'T25-TX-OFF', 'T25-TX-NM', 'T25-TX-LATE-MHS', 'T25-TX-LATE-DSN', 'T25-TX-PAR'];

    $this->cleanupSyntheticRows(
        anggotaIds: $this->t25AnggotaIds,
        transaksiIds: $this->t25TxIds,
        bukuIds: findT25BukuIds(),
    );
});

afterEach(function () {
    $this->cleanupSyntheticRows(
        anggotaIds: $this->t25AnggotaIds,
        transaksiIds: $this->t25TxIds,
        bukuIds: findT25BukuIds(),
    );
});

test('U18 H-3 reminders target exact recipients, deduplicate repeated and parallel runs, and fire again after extension', function () {
    Mail::fake();
    seedT25Members();

    $book = Koleksi::query()->create([
        'isbn' => '978-T25-0001',
        'judul' => 'Arsitektur Sistem Uji T25',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 10,
        'tersedia' => 3,
        'lokasi_rak' => 'RAK-T25',
    ]);

    $copies = [];
    for ($i = 1; $i <= 7; $i++) {
        $copies[$i] = Eksemplar::query()->create([
            'id_buku' => $book->id_buku,
            'kode_inventaris' => "T25-INV-{$i}",
            'kondisi' => 'baik',
            'status' => 'dipinjam',
        ]);
    }

    // Eligible H-3 (tanggal acuan 2026-06-05 -> jatuh tempo 2026-06-08)
    createT25Loan('T25-TX-H3-MHS', 'T25-MHS-01', (int) $book->id_buku, (int) $copies[1]->id_eksemplar, '2026-06-01', '2026-06-08');
    createT25Loan('T25-TX-H3-DSN', 'T25-DSN-01', (int) $book->id_buku, (int) $copies[2]->id_eksemplar, '2026-06-01', '2026-06-08');

    // Excluded cases
    createT25Loan('T25-TX-H4', 'T25-MHS-01', (int) $book->id_buku, (int) $copies[3]->id_eksemplar, '2026-06-02', '2026-06-09');
    createT25Loan('T25-TX-H2', 'T25-MHS-01', (int) $book->id_buku, (int) $copies[4]->id_eksemplar, '2026-05-31', '2026-06-07');
    createT25Loan('T25-TX-RET', 'T25-MHS-01', (int) $book->id_buku, (int) $copies[5]->id_eksemplar, '2026-06-01', '2026-06-08', 'dikembalikan', '2026-06-04', 'dikembalikan');
    createT25Loan('T25-TX-OFF', 'T25-MHS-OFF', (int) $book->id_buku, (int) $copies[6]->id_eksemplar, '2026-06-01', '2026-06-08');
    createT25Loan('T25-TX-NM', 'T25-MHS-NM', (int) $book->id_buku, (int) $copies[7]->id_eksemplar, '2026-06-01', '2026-06-08');

    // Run command twice on same day -> exactly 2 sent total (1 mhs + 1 dosen)
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'pengingat_h3', '--tanggal' => '2026-06-05'])
        ->assertSuccessful();
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'pengingat_h3', '--tanggal' => '2026-06-05'])
        ->assertSuccessful();

    Mail::assertSent(NotifikasiSimpusMail::class, 2);
    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $m) => $m->hasTo('mhs1-t25@example.invalid') && $m->referensi === 'T25-TX-H3-MHS');
    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $m) => $m->hasTo('dosen-t25@example.invalid') && $m->referensi === 'T25-TX-H3-DSN');
    expect(AuditLog::query()->where('aksi', 'notifikasi_pengingat_h3')->count())->toBe(2);

    // Extend mahasiswa loan to 2026-06-15 -> running on 2026-06-12 sends 1 new reminder
    DB::table('peminjaman')->where('id_transaksi', 'T25-TX-H3-MHS')->update([
        'tanggal_kembali_rencana' => '2026-06-15',
        'jumlah_extend' => 1,
    ]);
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'pengingat_h3', '--tanggal' => '2026-06-12'])
        ->assertSuccessful();

    Mail::assertSent(NotifikasiSimpusMail::class, 3);
    expect(AuditLog::query()->where('aksi', 'notifikasi_pengingat_h3')->count())->toBe(3);

    // Parallel race test: two real MySQL connections racing on 1 new H-3 loan
    $parCopy = Eksemplar::query()->create([
        'id_buku' => $book->id_buku,
        'kode_inventaris' => 'T25-INV-PAR',
        'kondisi' => 'baik',
        'status' => 'dipinjam',
    ]);
    createT25Loan('T25-TX-PAR', 'T25-MHS-01', (int) $book->id_buku, (int) $parCopy->id_eksemplar, '2026-06-10', '2026-06-20');

    [$resA, $resB] = runParallelT25H3Workers('2026-06-17 07:00:00');
    expect($resA['ok'])->toBeTrue()
        ->and($resB['ok'])->toBeTrue()
        ->and((int) $resA['terkirim'] + (int) $resB['terkirim'])->toBe(1)
        ->and((int) $resA['duplikat'] + (int) $resB['duplikat'])->toBe(1)
        ->and(AuditLog::query()->where('aksi', 'notifikasi_pengingat_h3')->where('deskripsi', 'like', '[kunci:h3:T25-TX-PAR:2026-06-20]%')->count())->toBe(1);
});

test('overdue and fine notifications respect rollback, deduplicate afterCommit, calculate dosen Rp0, and stop after payment', function () {
    Mail::fake();
    $m = seedT25Members();

    $book = Koleksi::query()->create([
        'isbn' => '978-T25-0002',
        'judul' => 'Pemrograman Aman T25',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 2,
        'tersedia' => 0,
        'lokasi_rak' => 'RAK-T25-B',
    ]);
    $copyMhs = Eksemplar::query()->create([
        'id_buku' => $book->id_buku,
        'kode_inventaris' => 'T25-INV-LM',
        'kondisi' => 'baik',
        'status' => 'dipinjam',
    ]);
    $copyDsn = Eksemplar::query()->create([
        'id_buku' => $book->id_buku,
        'kode_inventaris' => 'T25-INV-LD',
        'kondisi' => 'baik',
        'status' => 'dipinjam',
    ]);

    createT25Loan('T25-TX-LATE-MHS', 'T25-MHS-01', (int) $book->id_buku, (int) $copyMhs->id_eksemplar, '2026-05-27', '2026-06-03');
    createT25Loan('T25-TX-LATE-DSN', 'T25-DSN-01', (int) $book->id_buku, (int) $copyDsn->id_eksemplar, '2026-05-27', '2026-06-03');

    // Run overdue reminder twice on 2026-06-05
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'terlambat', '--tanggal' => '2026-06-05'])
        ->assertSuccessful();
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'terlambat', '--tanggal' => '2026-06-05'])
        ->assertSuccessful();

    expect(Peminjaman::query()->findOrFail('T25-TX-LATE-MHS')->status)->toBe('terlambat')
        ->and(Peminjaman::query()->findOrFail('T25-TX-LATE-DSN')->status)->toBe('terlambat');

    Mail::assertSent(NotifikasiSimpusMail::class, 2);
    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->hasTo('mhs1-t25@example.invalid') && str_contains(implode(' ', $mail->rincian), 'Rp2.000'));
    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->hasTo('dosen-t25@example.invalid') && str_contains(implode(' ', $mail->rincian), 'bebas denda'));

    // Rolled-back late return sends 0 fine notifications
    $returnService = app(LayananPengembalianService::class);
    $tglKembali = CarbonImmutable::parse('2026-06-05 10:00:00', 'Asia/Jakarta');

    expect(fn () => $returnService->verifikasiDanKembalikan(
        petugas: $m['petugas'],
        idTransaksi: 'T25-TX-LATE-MHS',
        kondisiPerBuku: [(int) $book->id_buku => 'baik'],
        tanggalKembaliAktual: $tglKembali,
        sebelumAudit: static function (): void {
            throw new RuntimeException('Simulasi gagal tengah transaksi pengembalian');
        },
    ))->toThrow(RuntimeException::class);

    Mail::assertNotSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->jenis === LayananNotifikasiSimulasiService::JENIS_DENDA);

    // Committed late return triggers 1 fine notification via afterCommit
    $hasilKembali = $returnService->verifikasiDanKembalikan(
        petugas: $m['petugas'],
        idTransaksi: 'T25-TX-LATE-MHS',
        kondisiPerBuku: [(int) $book->id_buku => 'baik'],
        tanggalKembaliAktual: $tglKembali,
    );
    expect($hasilKembali->idDenda)->not->toBeNull();

    // Same-day CLI run skips duplicate fine notification
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'denda', '--tanggal' => '2026-06-05'])
        ->assertSuccessful();

    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->jenis === LayananNotifikasiSimulasiService::JENIS_DENDA);
    expect(AuditLog::query()->where('aksi', 'notifikasi_denda')->count())->toBe(1);

    // Paying fine stops reminders on subsequent day
    $returnService->bayarDenda(
        petugas: $m['petugas'],
        idTransaksi: 'T25-TX-LATE-MHS',
        metodePembayaran: 'tunai',
        tanggalBayar: CarbonImmutable::parse('2026-06-05 11:00:00', 'Asia/Jakarta'),
    );
    expect(Denda::query()->where('id_transaksi', 'T25-TX-LATE-MHS')->value('status_pembayaran'))->toBe('lunas');

    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'denda', '--tanggal' => '2026-06-06'])
        ->assertSuccessful();

    expect(AuditLog::query()->where('aksi', 'notifikasi_denda')->count())->toBe(1);
});

test('buku_tersedia notifications ignore waiting or canceled rows, skip rolled-back allocations, notify priority dosen, and reallocate on cancel', function () {
    Mail::fake();
    $m = seedT25Members();

    $book = Koleksi::query()->create([
        'isbn' => '978-T25-0003',
        'judul' => 'Basis Data Terdistribusi T25',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 1,
        'tersedia' => 0,
        'lokasi_rak' => 'RAK-T25-C',
    ]);

    $wlMhs = WaitingList::query()->create([
        'id_buku' => $book->id_buku,
        'id_anggota' => 'T25-MHS-01',
        'tanggal_request' => '2026-06-01',
        'status' => 'menunggu',
    ]);
    $wlDsn = WaitingList::query()->create([
        'id_buku' => $book->id_buku,
        'id_anggota' => 'T25-DSN-01',
        'tanggal_request' => '2026-06-02',
        'status' => 'menunggu',
    ]);
    WaitingList::query()->create([
        'id_buku' => $book->id_buku,
        'id_anggota' => 'T25-MHS-OFF',
        'tanggal_request' => '2026-05-20',
        'status' => 'dibatalkan',
    ]);

    // No emails for menunggu / dibatalkan
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'buku_tersedia', '--tanggal' => '2026-06-05'])
        ->assertSuccessful();
    Mail::assertNothingSent();

    // Make 1 copy available and test rollback on allocation
    $book->tersedia = 1;
    $book->save();

    $antreanService = app(LayananAntreanService::class);
    $waktu = CarbonImmutable::parse('2026-06-05 09:00:00', 'Asia/Jakarta');

    expect(fn () => $antreanService->alokasikanUntukBuku(
        idBuku: (int) $book->id_buku,
        sekarang: $waktu,
        petugas: $m['petugas'],
        sebelumAudit: static function (): void {
            throw new RuntimeException('Simulasi rollback alokasi');
        },
    ))->toThrow(RuntimeException::class);

    Mail::assertNothingSent();

    // Successful allocation notifies priority dosen exactly once
    $allocated = $antreanService->alokasikanUntukBuku((int) $book->id_buku, $waktu, $m['petugas']);
    expect($allocated?->id_waitlist)->toBe($wlDsn->id_waitlist);

    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'buku_tersedia', '--tanggal' => '2026-06-05'])
        ->assertSuccessful();

    Mail::assertSent(NotifikasiSimpusMail::class, 1);
    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->hasTo('dosen-t25@example.invalid') && $mail->referensi === 'WL-'.$wlDsn->id_waitlist);

    // Rollback on cancel sends 0 emails to next waiting mahasiswa
    expect(fn () => $antreanService->batalkanAntrean(
        pelaku: $m['dosen'],
        idWaitlist: (int) $wlDsn->id_waitlist,
        sekarang: $waktu->addMinutes(5),
        sebelumAudit: static function (): void {
            throw new RuntimeException('Simulasi rollback pembatalan');
        },
    ))->toThrow(RuntimeException::class);

    Mail::assertSent(NotifikasiSimpusMail::class, 1);

    // Successful cancel reallocates to mahasiswa and sends 1 email to mahasiswa
    $hasilBatal = $antreanService->batalkanAntrean($m['dosen'], (int) $wlDsn->id_waitlist, $waktu->addMinutes(10));
    expect($hasilBatal->penerimaBerikutnyaIdWaitlist)->toBe($wlMhs->id_waitlist);

    Mail::assertSent(NotifikasiSimpusMail::class, 2);
    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->hasTo('mhs1-t25@example.invalid') && $mail->referensi === 'WL-'.$wlMhs->id_waitlist);
});

test('koleksi_baru skips rolled-back transactions, notifies eligible members once after store, and ignores older titles', function () {
    Mail::fake();
    $m = seedT25Members();
    $service = app(LayananNotifikasiSimulasiService::class);

    // Rolled-back DB::transaction calling jadwalkanSetelahKomit must send 0 emails
    $ran = false;
    try {
        DB::transaction(static function () use ($service, &$ran): void {
            $service->jadwalkanSetelahKomit(static function () use (&$ran): void {
                $ran = true;
            });
            throw new RuntimeException('Rollback koleksi');
        });
    } catch (RuntimeException) {
    }
    expect($ran)->toBeFalse();

    // POST /petugas/koleksi triggers afterCommit to active mahasiswa & dosen only (not inactive, no email, pegawai)
    $this->actingAs($m['petugas'], 'web')
        ->post('/petugas/koleksi', [
            'isbn' => '978-T25-0004',
            'judul' => 'Rekayasa Perangkat Lunak Modern T25',
            'pengarang' => 'Tim Penulis T25',
            'tahun_terbit' => 2026,
            'jenis_koleksi' => 'buku_komputer',
            'jumlah_eksemplar' => 2,
            'tersedia' => 2,
            'lokasi_rak' => 'RAK-T25-D',
        ])
        ->assertRedirect();

    Mail::assertSent(NotifikasiSimpusMail::class, 2);
    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->hasTo('mhs1-t25@example.invalid'));
    Mail::assertSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->hasTo('dosen-t25@example.invalid'));
    Mail::assertNotSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->hasTo('petugas-t25@example.invalid'));
    Mail::assertNotSent(NotifikasiSimpusMail::class, fn (NotifikasiSimpusMail $mail) => $mail->hasTo('off-t25@example.invalid'));

    // Re-running command within 24h skips duplicates
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'koleksi_baru'])
        ->assertSuccessful();
    Mail::assertSent(NotifikasiSimpusMail::class, 2);

    // Book older than 24h is ignored
    DB::table('koleksi')->insert([
        'isbn' => '978-T25-0005',
        'judul' => 'Koleksi Lama T25',
        'jenis_koleksi' => 'buku_umum',
        'jumlah_eksemplar' => 1,
        'tersedia' => 1,
        'created_at' => CarbonImmutable::now('Asia/Jakarta')->subHours(30)->format('Y-m-d H:i:s'),
    ]);

    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'koleksi_baru'])
        ->assertSuccessful();
    Mail::assertSent(NotifikasiSimpusMail::class, 2);
});

test('scheduler registration, CLI validation, D07 safe mailer guard, transaction guard, and failed-send retry work cleanly', function () {
    // 1. Scheduler event
    $schedule = app(Schedule::class);
    $event = collect($schedule->events())->first(
        static fn (Event $ev): bool => str_contains((string) $ev->command, 'simpus:kirim-notifikasi --jenis=semua'),
    );

    expect($event)->not->toBeNull()
        ->and($event?->expression)->toBe('0 7 * * *')
        ->and($event?->timezone)->toBe('Asia/Jakarta')
        ->and($event?->withoutOverlapping)->toBeTrue()
        ->and($event?->expiresAt)->toBe(30);

    // 2. CLI validation
    $this->artisan('simpus:kirim-notifikasi', ['--jenis' => 'tidak_ada'])->assertFailed();
    $this->artisan('simpus:kirim-notifikasi', ['--tanggal' => '2026-02-30'])->assertFailed();

    // 3. D07 safe simulation mailer guard forces 'log' even when smtp is configured
    config([
        'mail.default' => 'smtp',
        'simpus.notifikasi.mode_simulasi' => true,
        'simpus.notifikasi.mailer_simulasi' => 'smtp',
    ]);
    $service = app(LayananNotifikasiSimulasiService::class);
    expect($service->resolveSafeSimulationMailer())->toBe('log');

    // 4. Calling notification sender inside active DB transaction throws LogicException
    seedT25Members();
    $book = Koleksi::query()->create([
        'isbn' => '978-T25-0006',
        'judul' => 'Uji Guard Transaksi T25',
        'jenis_koleksi' => 'buku_komputer',
        'jumlah_eksemplar' => 1,
        'tersedia' => 0,
    ]);
    $copy = Eksemplar::query()->create([
        'id_buku' => $book->id_buku,
        'kode_inventaris' => 'T25-INV-TXG',
        'kondisi' => 'baik',
        'status' => 'dipinjam',
    ]);
    createT25Loan('T25-TX-H3-MHS', 'T25-MHS-01', (int) $book->id_buku, (int) $copy->id_eksemplar, '2026-06-01', '2026-06-08');

    expect(static function () use ($service): void {
        DB::transaction(static function () use ($service): void {
            $service->kirimPengingatH3(CarbonImmutable::parse('2026-06-05 07:00:00', 'Asia/Jakarta'));
        });
    })->toThrow(LogicException::class);

    // 5. Failed send records 0 audit marker so retry succeeds cleanly
    $hasilGagal = $service->kirimPengingatH3(
        CarbonImmutable::parse('2026-06-05 07:00:00', 'Asia/Jakarta'),
        static function (): void {
            throw new RuntimeException('Simulasi kanal lokal gagal');
        },
    );
    expect($hasilGagal->gagal)->toBe(1)
        ->and($hasilGagal->terkirim)->toBe(0)
        ->and(AuditLog::query()->where('aksi', 'notifikasi_pengingat_h3')->count())->toBe(0);

    $hasilRetry = $service->kirimPengingatH3(
        CarbonImmutable::parse('2026-06-05 07:00:00', 'Asia/Jakarta'),
        static function (): void {},
    );
    expect($hasilRetry->gagal)->toBe(0)
        ->and($hasilRetry->terkirim)->toBe(1)
        ->and(AuditLog::query()->where('aksi', 'notifikasi_pengingat_h3')->count())->toBe(1);
});
