<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

use App\Domain\Sirkulasi\AturanJenisKoleksi;
use App\Domain\Sirkulasi\EvaluasiKelayakanPinjam;
use App\Domain\Sirkulasi\KalenderKampus;
use App\Domain\Sirkulasi\KebijakanSirkulasi;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Services\Pindai\LayananPindaiQrService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LayananPeminjamanService
{
    private KebijakanSirkulasi $kebijakan;

    private AturanJenisKoleksi $aturanJenis;

    private KalenderKampus $kalender;

    private EvaluasiKelayakanPinjam $evaluator;

    public function __construct(
        private readonly LayananTokenKonfirmasiPinjam $tokenService,
        private readonly LayananPindaiQrService $layananPindai,
    ) {
        $cfg = (array) config('simpus.sirkulasi', []);

        $this->kebijakan = new KebijakanSirkulasi(
            kuotaMahasiswa: (int) ($cfg['kuota_mahasiswa'] ?? 3),
            kuotaDosen: (int) ($cfg['kuota_dosen'] ?? 10),
            durasiPinjamMahasiswaHari: (int) ($cfg['durasi_pinjam_mahasiswa_hari'] ?? 7),
            durasiPerpanjanganMahasiswaHari: (int) ($cfg['durasi_perpanjangan_mahasiswa_hari'] ?? 7),
            maksPerpanjanganMahasiswa: (int) ($cfg['maks_perpanjangan_mahasiswa'] ?? 2),
            tarifDendaPerHariPerBuku: (int) ($cfg['tarif_denda_per_hari'] ?? 1000),
            izinkanPerpanjanganSaatTerlambat: (bool) ($cfg['izinkan_perpanjangan_saat_terlambat'] ?? false),
            zonaWaktu: (string) ($cfg['zona_waktu'] ?? 'Asia/Jakarta'),
        );

        $this->aturanJenis = new AturanJenisKoleksi;
        $this->kalender = new KalenderKampus($this->kebijakan);
        $this->evaluator = new EvaluasiKelayakanPinjam($this->kebijakan, $this->aturanJenis);
    }

    /**
     * @param  list<int>  $bukuIds
     * @return array{token: string, id_transaksi: string, kedaluwarsa_pada: int}
     */
    public function terbitkanTokenQr(
        Anggota $anggota,
        array $bukuIds,
        ?string $sessionId,
        CarbonImmutable $sekarang,
    ): array {
        return $this->tokenService->terbitkan(
            idAnggota: $anggota->id_anggota,
            bukuIds: $bukuIds,
            metodeDeteksi: 'qr_code',
            petugasId: null,
            sessionId: $sessionId,
            sekarang: $sekarang,
        );
    }

    /**
     * @param  list<int>  $bukuIds
     * @return array{token: string, id_transaksi: string, kedaluwarsa_pada: int}
     */
    public function terbitkanTokenManual(
        Anggota $petugas,
        Anggota $anggota,
        array $bukuIds,
        ?string $sessionId,
        CarbonImmutable $sekarang,
    ): array {
        if (! $petugas->isAktif() || ! $petugas->isPetugas()) {
            throw new PeminjamanDitolakException(['Hanya petugas aktif yang berwenang membuat transaksi peminjaman manual.']);
        }

        return $this->tokenService->terbitkan(
            idAnggota: $anggota->id_anggota,
            bukuIds: $bukuIds,
            metodeDeteksi: 'manual',
            petugasId: $petugas->id_anggota,
            sessionId: $sessionId,
            sekarang: $sekarang,
        );
    }

    /**
     * @param  list<int>  $bukuIds
     * @param  (callable(string): void)|null  $sebelumAudit
     */
    public function konfirmasiPinjamQr(
        Anggota $anggota,
        string $token,
        array $bukuIds,
        ?string $sessionId,
        CarbonImmutable $sekarang,
        ?string $ipAddress = null,
        ?callable $sebelumAudit = null,
    ): HasilPeminjaman {
        return $this->eksekusiKonfirmasi(
            anggota: $anggota,
            token: $token,
            bukuIds: $bukuIds,
            metodeDeteksi: 'qr_code',
            petugas: null,
            sessionId: $sessionId,
            sekarang: $sekarang,
            ipAddress: $ipAddress,
            sebelumAudit: $sebelumAudit,
        );
    }

    /**
     * @param  list<int>  $bukuIds
     * @param  (callable(string): void)|null  $sebelumAudit
     */
    public function konfirmasiPinjamManual(
        Anggota $petugas,
        Anggota $anggota,
        string $token,
        array $bukuIds,
        ?string $sessionId,
        CarbonImmutable $sekarang,
        ?string $ipAddress = null,
        ?callable $sebelumAudit = null,
    ): HasilPeminjaman {
        if (! $petugas->isAktif() || ! $petugas->isPetugas()) {
            throw new PeminjamanDitolakException(['Hanya petugas aktif yang berwenang mengonfirmasi peminjaman manual.']);
        }

        return $this->eksekusiKonfirmasi(
            anggota: $anggota,
            token: $token,
            bukuIds: $bukuIds,
            metodeDeteksi: 'manual',
            petugas: $petugas,
            sessionId: $sessionId,
            sekarang: $sekarang,
            ipAddress: $ipAddress,
            sebelumAudit: $sebelumAudit,
        );
    }

    /**
     * @param  list<int>  $bukuIds
     * @param  (callable(string): void)|null  $sebelumAudit
     */
    private function eksekusiKonfirmasi(
        Anggota $anggota,
        string $token,
        array $bukuIds,
        string $metodeDeteksi,
        ?Anggota $petugas,
        ?string $sessionId,
        CarbonImmutable $sekarang,
        ?string $ipAddress,
        ?callable $sebelumAudit,
    ): HasilPeminjaman {
        $petugasId = $petugas?->id_anggota;

        $verified = $this->tokenService->verifikasi(
            token: $token,
            expectedAnggotaId: $anggota->id_anggota,
            requestedBukuIds: $bukuIds,
            expectedMetode: $metodeDeteksi,
            expectedPetugasId: $petugasId,
            expectedSessionId: $sessionId,
            sekarang: $sekarang,
        );

        $idTransaksi = $verified['id_transaksi'];
        $sortedBukuIds = $verified['buku_ids'];

        try {
            return DB::transaction(function () use (
                $anggota,
                $idTransaksi,
                $sortedBukuIds,
                $metodeDeteksi,
                $petugasId,
                $sekarang,
                $ipAddress,
                $sebelumAudit,
            ): HasilPeminjaman {
                // Lock 1: anggota rows (borrower + optional petugas) in ascending ID order to avoid AB-BA deadlocks
                $anggotaIdsToLock = [$anggota->id_anggota];
                if ($petugasId !== null && $petugasId !== $anggota->id_anggota) {
                    $anggotaIdsToLock[] = $petugasId;
                }
                sort($anggotaIdsToLock, SORT_STRING);

                $lockedAnggotaRows = Anggota::query()
                    ->whereIn('id_anggota', $anggotaIdsToLock)
                    ->orderBy('id_anggota')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id_anggota');

                $lockedAnggota = $lockedAnggotaRows->get($anggota->id_anggota);
                if (! $lockedAnggota instanceof Anggota) {
                    throw new PeminjamanDitolakException(['Akun anggota tidak ditemukan.']);
                }

                if ($petugasId !== null) {
                    $lockedPetugas = $lockedAnggotaRows->get($petugasId);
                    if (! $lockedPetugas instanceof Anggota || ! $lockedPetugas->isAktif() || ! $lockedPetugas->isPetugas()) {
                        throw new PeminjamanDitolakException(['Akses petugas sudah tidak aktif atau tidak berwenang.']);
                    }
                }

                // Idempotency check after anggota lock (no lockForUpdate here: a missing PK lookup
                // takes an InnoDB supremum gap lock that deadlocks concurrent borrows by different members.
                // Same-member replays are serialized by the anggota lock, and PK collision falls into 23000/1062.)
                $existing = Peminjaman::query()
                    ->whereKey($idTransaksi)
                    ->first();

                if ($existing instanceof Peminjaman) {
                    return $this->validateIdempotentMatch(
                        $existing,
                        $lockedAnggota->id_anggota,
                        $metodeDeteksi,
                        $petugasId,
                        $sortedBukuIds,
                    );
                }

                // Lock 2: koleksi ordered by ascending id_buku to prevent deadlocks
                $lockedBooks = Koleksi::query()
                    ->whereIn('id_buku', $sortedBukuIds)
                    ->orderBy('id_buku')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id_buku');

                if ($lockedBooks->count() !== count($sortedBukuIds)) {
                    throw new PeminjamanDitolakException(['Sebagian koleksi tidak lagi ditemukan di katalog.']);
                }

                // Re-read live constraints inside transaction
                $pinjamanAktifCount = DB::table('detail_peminjaman')
                    ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                    ->where('peminjaman.id_anggota', $lockedAnggota->id_anggota)
                    ->whereIn('peminjaman.status', ['dipinjam', 'terlambat'])
                    ->where('detail_peminjaman.status_detail', 'dipinjam')
                    ->count();

                $tunggakanBelumBayar = (int) DB::table('denda')
                    ->join('peminjaman', 'denda.id_transaksi', '=', 'peminjaman.id_transaksi')
                    ->where('peminjaman.id_anggota', $lockedAnggota->id_anggota)
                    ->where('denda.status_pembayaran', 'belum_bayar')
                    ->where('denda.nominal_denda', '>', 0)
                    ->sum('denda.nominal_denda');

                $reservedRows = DB::table('waiting_list')
                    ->whereIn('id_buku', $sortedBukuIds)
                    ->where('status', 'tersedia')
                    ->where('id_anggota', '!=', $lockedAnggota->id_anggota)
                    ->groupBy('id_buku')
                    ->select([
                        'id_buku',
                        DB::raw('COUNT(*) AS total_reservasi'),
                    ])
                    ->get();

                /** @var array<int, int> $reservedOthers */
                $reservedOthers = [];
                foreach ($reservedRows as $row) {
                    $reservedOthers[(int) $row->id_buku] = (int) $row->total_reservasi;
                }

                $daftarItem = [];
                foreach ($sortedBukuIds as $idBuku) {
                    $book = $lockedBooks->get($idBuku);
                    if (! $book instanceof Koleksi) {
                        throw new PeminjamanDitolakException(['Koleksi tidak ditemukan.']);
                    }
                    $tersediaBebas = max(0, (int) $book->tersedia - ($reservedOthers[$idBuku] ?? 0));
                    $daftarItem[] = [
                        'jenis_koleksi' => $book->jenis_koleksi,
                        'jumlah_eksemplar' => (int) $book->jumlah_eksemplar,
                        'tersedia' => $tersediaBebas,
                    ];
                }

                $hasilKelayakan = $this->evaluator->evaluasiPinjam(
                    jenisAnggota: $lockedAnggota->jenis_anggota,
                    statusAktif: $lockedAnggota->isAktif(),
                    jumlahPinjamanAktif: $pinjamanAktifCount,
                    jumlahItemKeranjang: count($sortedBukuIds),
                    nominalTunggakanBelumBayar: $tunggakanBelumBayar,
                    daftarItem: $daftarItem,
                );

                if (! $hasilKelayakan->diizinkan) {
                    throw new PeminjamanDitolakException($hasilKelayakan->alasan);
                }

                // Lock / allocate one physical eksemplar per book (ordered id_buku ASC, id_eksemplar ASC)
                /** @var array<int, Eksemplar> $allocatedCopies */
                $allocatedCopies = [];
                foreach ($sortedBukuIds as $idBuku) {
                    $book = $lockedBooks->get($idBuku);
                    if (! $book instanceof Koleksi) {
                        throw new PeminjamanDitolakException(['Koleksi tidak ditemukan.']);
                    }

                    $copy = Eksemplar::query()
                        ->where('id_buku', $idBuku)
                        ->where('status', 'tersedia')
                        ->orderBy('id_eksemplar')
                        ->lockForUpdate()
                        ->first();

                    if ($copy instanceof Eksemplar) {
                        $copy->status = 'dipinjam';
                        $copy->save();
                        $allocatedCopies[$idBuku] = $copy;
                    } else {
                        $totalCopies = Eksemplar::query()->where('id_buku', $idBuku)->count();
                        if ($totalCopies < (int) $book->jumlah_eksemplar) {
                            $allocatedCopies[$idBuku] = Eksemplar::query()->create([
                                'id_buku' => $idBuku,
                                'kode_inventaris' => 'AUTO-B'.$idBuku.'-'.strtoupper(Str::random(6)),
                                'kondisi' => 'baik',
                                'status' => 'dipinjam',
                            ]);
                        } else {
                            throw new PeminjamanDitolakException([
                                'Tidak ada eksemplar fisik yang tersedia untuk "'.$book->judul.'".',
                            ]);
                        }
                    }
                }

                $hariIni = $sekarang->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();
                $akhirSemester = $lockedAnggota->jenis_anggota === 'dosen'
                    ? $this->layananPindai->resolveAkhirSemesterUji($hariIni)
                    : null;
                $jatuhTempo = $this->kalender->hitungJatuhTempo(
                    $lockedAnggota->jenis_anggota,
                    $hariIni,
                    $akhirSemester,
                );

                Peminjaman::query()->create([
                    'id_transaksi' => $idTransaksi,
                    'id_anggota' => $lockedAnggota->id_anggota,
                    'tanggal_pinjam' => $hariIni->toDateString(),
                    'tanggal_kembali_rencana' => $jatuhTempo->toDateString(),
                    'status' => 'dipinjam',
                    'jumlah_extend' => 0,
                    'total_denda' => '0.00',
                    'status_denda' => 'tidak_ada_denda',
                    'metode_deteksi' => $metodeDeteksi,
                    'petugas_id' => $petugasId,
                ]);

                foreach ($sortedBukuIds as $idBuku) {
                    $book = $lockedBooks->get($idBuku);
                    $copy = $allocatedCopies[$idBuku];
                    if (! $book instanceof Koleksi) {
                        throw new PeminjamanDitolakException(['Koleksi tidak ditemukan.']);
                    }

                    DetailPeminjaman::query()->create([
                        'id_transaksi' => $idTransaksi,
                        'id_buku' => $idBuku,
                        'id_eksemplar' => $copy->id_eksemplar,
                        'kondisi_buku' => $copy->kondisi,
                        'status_detail' => 'dipinjam',
                    ]);

                    $book->tersedia = (int) $book->tersedia - 1;
                    $book->save();
                }

                if ($sebelumAudit !== null) {
                    $sebelumAudit($idTransaksi);
                }

                AuditLog::query()->create([
                    'id_anggota' => $lockedAnggota->id_anggota,
                    'id_pengguna_internal' => $petugasId,
                    'aksi' => $metodeDeteksi === 'manual' ? 'pinjam_manual' : 'pinjam_qr',
                    'deskripsi' => sprintf(
                        'Transaksi %s (%s) untuk %d buku [ID: %s].',
                        $idTransaksi,
                        $metodeDeteksi,
                        count($sortedBukuIds),
                        implode(', ', $sortedBukuIds),
                    ),
                    'timestamp' => $sekarang,
                    'ip_address' => $ipAddress,
                ]);

                return new HasilPeminjaman(
                    idTransaksi: $idTransaksi,
                    sudahAda: false,
                    idAnggota: $lockedAnggota->id_anggota,
                    tanggalPinjam: $hariIni->toDateString(),
                    tanggalKembaliRencana: $jatuhTempo->toDateString(),
                    metodeDeteksi: $metodeDeteksi,
                    petugasId: $petugasId,
                    jumlahBuku: count($sortedBukuIds),
                );
            });
        } catch (QueryException $exception) {
            $sqlState = (string) $exception->getCode();
            $driverCode = isset($exception->errorInfo[1]) ? (int) $exception->errorInfo[1] : 0;

            if ($sqlState === '23000' || $driverCode === 1062) {
                $existing = Peminjaman::query()->find($idTransaksi);
                if ($existing instanceof Peminjaman) {
                    return $this->validateIdempotentMatch(
                        $existing,
                        $anggota->id_anggota,
                        $metodeDeteksi,
                        $petugasId,
                        $sortedBukuIds,
                    );
                }
            }

            throw $exception;
        }
    }

    /**
     * @param  list<int>  $sortedBukuIds
     */
    private function validateIdempotentMatch(
        Peminjaman $existing,
        string $expectedAnggotaId,
        string $expectedMetode,
        ?string $expectedPetugasId,
        array $sortedBukuIds,
    ): HasilPeminjaman {
        $existingBookIds = DetailPeminjaman::query()
            ->where('id_transaksi', $existing->id_transaksi)
            ->orderBy('id_buku')
            ->pluck('id_buku')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        sort($existingBookIds, SORT_NUMERIC);

        if (
            $existing->id_anggota !== $expectedAnggotaId
            || $existing->metode_deteksi !== $expectedMetode
            || $existing->petugas_id !== $expectedPetugasId
            || $existingBookIds !== $sortedBukuIds
        ) {
            throw new TokenKonfirmasiTidakValidException('ID konfirmasi sudah terpakai untuk transaksi berbeda.');
        }

        return new HasilPeminjaman(
            idTransaksi: $existing->id_transaksi,
            sudahAda: true,
            idAnggota: $existing->id_anggota,
            tanggalPinjam: $existing->tanggal_pinjam->toDateString(),
            tanggalKembaliRencana: $existing->tanggal_kembali_rencana->toDateString(),
            metodeDeteksi: $existing->metode_deteksi,
            petugasId: $existing->petugas_id,
            jumlahBuku: count($existingBookIds),
        );
    }
}
