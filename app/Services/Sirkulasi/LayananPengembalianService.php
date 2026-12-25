<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

use App\Domain\Sirkulasi\KalkulatorDenda;
use App\Domain\Sirkulasi\KebijakanSirkulasi;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Services\Notifikasi\LayananNotifikasiSimulasiService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LayananPengembalianService
{
    /**
     * @var list<string>
     */
    public const KONDISI_VALID = ['baik', 'rusak_ringan', 'rusak_berat'];

    /**
     * @var list<string>
     */
    public const METODE_BAYAR_VALID = ['tunai', 'transfer'];

    private KebijakanSirkulasi $kebijakan;

    private KalkulatorDenda $kalkulatorDenda;

    private LayananNotifikasiSimulasiService $notifikasi;

    public function __construct(?LayananNotifikasiSimulasiService $notifikasi = null)
    {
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

        $this->kalkulatorDenda = new KalkulatorDenda($this->kebijakan);
        $this->notifikasi = $notifikasi ?? new LayananNotifikasiSimulasiService;
    }

    /**
     * Verifikasi fisik petugas dan pengembalian utuh (jalur A) secara atomik.
     *
     * @param  array<int, string>  $kondisiPerBuku  Map [id_buku => 'baik'|'rusak_ringan'|'rusak_berat']
     * @param  (callable(string): void)|null  $sebelumAudit
     */
    public function verifikasiDanKembalikan(
        Anggota $petugas,
        string $idTransaksi,
        array $kondisiPerBuku,
        CarbonImmutable $tanggalKembaliAktual,
        ?string $ipAddress = null,
        ?callable $sebelumAudit = null,
    ): HasilPengembalian {
        if (! $petugas->isAktif() || ! $petugas->isPetugas()) {
            throw new PengembalianDitolakException(['Hanya petugas aktif yang berwenang memverifikasi pengembalian buku.']);
        }

        $idTransaksi = trim($idTransaksi);
        if ($idTransaksi === '') {
            throw new PengembalianDitolakException(['Nomor transaksi pengembalian wajib diisi.']);
        }

        $snapshot = Peminjaman::query()
            ->select(['id_transaksi', 'id_anggota'])
            ->whereKey($idTransaksi)
            ->first();

        if (! $snapshot instanceof Peminjaman) {
            throw new PengembalianDitolakException(['Transaksi peminjaman tidak ditemukan.']);
        }

        $tanggalKembaliWib = $tanggalKembaliAktual->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();
        $borrowerId = $snapshot->id_anggota;

        return DB::transaction(function () use (
            $petugas,
            $idTransaksi,
            $borrowerId,
            $kondisiPerBuku,
            $tanggalKembaliWib,
            $tanggalKembaliAktual,
            $ipAddress,
            $sebelumAudit,
        ): HasilPengembalian {
            // Lock order konsisten dengan LayananPeminjamanService: anggota -> peminjaman -> detail -> koleksi -> eksemplar
            $lockedAnggotaRows = $this->kunciAkun($borrowerId, $petugas->id_anggota);

            $lockedBorrower = $lockedAnggotaRows[$borrowerId] ?? null;
            if (! $lockedBorrower instanceof Anggota) {
                throw new PengembalianDitolakException(['Akun peminjam tidak ditemukan.']);
            }

            $lockedPetugas = $lockedAnggotaRows[$petugas->id_anggota] ?? null;
            if (! $lockedPetugas instanceof Anggota || ! $lockedPetugas->isAktif() || ! $lockedPetugas->isPetugas()) {
                throw new PengembalianDitolakException(['Akses petugas sudah tidak aktif atau tidak berwenang.']);
            }

            $peminjaman = Peminjaman::query()
                ->whereKey($idTransaksi)
                ->lockForUpdate()
                ->first();

            if (! $peminjaman instanceof Peminjaman || $peminjaman->id_anggota !== $lockedBorrower->id_anggota) {
                throw new PengembalianDitolakException(['Transaksi peminjaman tidak ditemukan atau berubah.']);
            }

            $details = DetailPeminjaman::query()
                ->where('id_transaksi', $peminjaman->id_transaksi)
                ->orderBy('id_detail')
                ->lockForUpdate()
                ->get();

            if ($details->isEmpty()) {
                throw new PengembalianDitolakException(['Transaksi peminjaman tidak memiliki rincian buku.']);
            }

            // U12: idempotensi pengembalian — tidak menambah stok, denda, atau audit dua kali
            if ($peminjaman->status === 'dikembalikan') {
                return $this->bangunHasilSudahDikembalikan($peminjaman, $details, $lockedPetugas->id_anggota);
            }

            $detailOpen = $details->filter(static fn (DetailPeminjaman $d): bool => $d->status_detail === 'dipinjam');
            if ($detailOpen->count() !== $details->count()) {
                throw new PengembalianDitolakException(['Sebagian detail transaksi tidak lagi berstatus dipinjam. Pengembalian parsial menunggu keputusan R3/D05.']);
            }

            $tanggalPinjamWib = CarbonImmutable::parse($peminjaman->tanggal_pinjam->toDateString(), $this->kebijakan->zonaWaktu)->startOfDay();
            if ($tanggalKembaliWib->lessThan($tanggalPinjamWib)) {
                throw new PengembalianDitolakException(['Tanggal pengembalian tidak boleh lebih awal dari tanggal peminjaman.']);
            }

            // Validasi verifikasi fisik setiap buku dalam transaksi (ID buku saja tidak cukup; harus cocok tepat 1-1 dengan transaksi)
            $expectedBukuIds = $details
                ->map(static fn (DetailPeminjaman $d): int => (int) $d->id_buku)
                ->sort()
                ->values()
                ->all();

            $providedBukuIds = array_map(static fn (int|string $k): int => (int) $k, array_keys($kondisiPerBuku));
            sort($providedBukuIds, SORT_NUMERIC);

            if ($providedBukuIds !== $expectedBukuIds || count($kondisiPerBuku) !== $details->count()) {
                throw new PengembalianDitolakException(['Daftar verifikasi fisik tidak cocok dengan seluruh buku pada transaksi ini.']);
            }

            $alasanKondisi = [];
            /** @var array<int, string> $kondisiTernormalisasi */
            $kondisiTernormalisasi = [];
            foreach ($expectedBukuIds as $idBuku) {
                $nilaiRaw = $kondisiPerBuku[$idBuku] ?? null;
                if (! is_string($nilaiRaw) || ! in_array($nilaiRaw, self::KONDISI_VALID, true)) {
                    $alasanKondisi[] = "Kondisi fisik untuk buku ID {$idBuku} tidak valid.";

                    continue;
                }
                $kondisiTernormalisasi[$idBuku] = $nilaiRaw;
            }

            if ($alasanKondisi !== []) {
                throw new PengembalianDitolakException($alasanKondisi);
            }

            $sortedBukuIds = array_values(array_unique($expectedBukuIds));
            sort($sortedBukuIds, SORT_NUMERIC);

            $lockedBooks = Koleksi::query()
                ->whereIn('id_buku', $sortedBukuIds)
                ->orderBy('id_buku')
                ->lockForUpdate()
                ->get()
                ->keyBy('id_buku');

            $eksemplarIds = $details
                ->map(static fn (DetailPeminjaman $d): int => (int) $d->id_eksemplar)
                ->sort()
                ->values()
                ->all();

            $lockedCopies = Eksemplar::query()
                ->whereIn('id_eksemplar', $eksemplarIds)
                ->orderBy('id_eksemplar')
                ->lockForUpdate()
                ->get()
                ->keyBy('id_eksemplar');

            // Hitung denda U11 memakai KalkulatorDenda (satu entri tanggal kembali per buku untuk jalur A)
            $jatuhTempoWib = CarbonImmutable::parse($peminjaman->tanggal_kembali_rencana->toDateString(), $this->kebijakan->zonaWaktu)->startOfDay();
            $tanggalPerBuku = array_fill(0, $details->count(), $tanggalKembaliWib);
            $hasilDenda = $this->kalkulatorDenda->hitung(
                jenisAnggota: $lockedBorrower->jenis_anggota,
                jatuhTempo: $jatuhTempoWib,
                tanggalKembaliPerBuku: $tanggalPerBuku,
            );

            $totalHariTerlambat = $hasilDenda['total_hari'];
            $nominalDenda = $hasilDenda['nominal'];
            $statusDenda = $nominalDenda > 0 ? 'belum_bayar' : 'tidak_ada_denda';

            /** @var list<int> $bukuDipulihkanKeStok */
            $bukuDipulihkanKeStok = [];
            /** @var list<array{id_buku: int, id_eksemplar: int, kondisi: string}> $bukuPerluPerbaikan */
            $bukuPerluPerbaikan = [];

            foreach ($details as $detail) {
                $idBuku = (int) $detail->id_buku;
                $idEksemplar = (int) $detail->id_eksemplar;
                $kondisi = $kondisiTernormalisasi[$idBuku];

                $book = $lockedBooks->get($idBuku);
                $copy = $lockedCopies->get($idEksemplar);
                if (! $book instanceof Koleksi || ! $copy instanceof Eksemplar) {
                    throw new PengembalianDitolakException(["Data koleksi atau eksemplar untuk buku ID {$idBuku} tidak ditemukan."]);
                }

                $detail->kondisi_buku = $kondisi;
                $detail->tanggal_kembali_aktual = Carbon::parse($tanggalKembaliWib->toDateString(), $this->kebijakan->zonaWaktu);
                $detail->status_detail = 'dikembalikan';
                $detail->petugas_kembali_id = $lockedPetugas->id_anggota;
                $detail->save();

                if ($kondisi === 'baik') {
                    if ((int) $book->tersedia + 1 > (int) $book->jumlah_eksemplar) {
                        throw new PengembalianDitolakException([
                            "Pemulihan stok buku \"{$book->judul}\" akan melebihi jumlah eksemplar ({$book->jumlah_eksemplar}). Periksa inkonsistensi stok terlebih dahulu.",
                        ]);
                    }

                    $copy->kondisi = 'baik';
                    $copy->status = 'tersedia';
                    $copy->save();

                    $book->tersedia = (int) $book->tersedia + 1;
                    $book->save();

                    $bukuDipulihkanKeStok[] = $idBuku;
                } else {
                    // Buku rusak TIDAK dikembalikan otomatis ke stok siap pinjam (SPEC F07)
                    $copy->kondisi = $kondisi;
                    $copy->status = 'perbaikan';
                    $copy->save();

                    $bukuPerluPerbaikan[] = [
                        'id_buku' => $idBuku,
                        'id_eksemplar' => $idEksemplar,
                        'kondisi' => $kondisi,
                    ];
                }
            }

            $peminjaman->tanggal_kembali_aktual = Carbon::parse($tanggalKembaliWib->toDateString(), $this->kebijakan->zonaWaktu);
            $peminjaman->status = 'dikembalikan';
            $peminjaman->total_denda = number_format($nominalDenda, 2, '.', '');
            $peminjaman->status_denda = $statusDenda;
            $peminjaman->save();

            $idDenda = null;
            if ($nominalDenda > 0) {
                $existingDenda = Denda::query()
                    ->where('id_transaksi', $peminjaman->id_transaksi)
                    ->lockForUpdate()
                    ->first();

                if ($existingDenda instanceof Denda) {
                    throw new PengembalianDitolakException(['Catatan denda sudah ada untuk transaksi ini.']);
                }

                $denda = Denda::query()->create([
                    'id_transaksi' => $peminjaman->id_transaksi,
                    'jumlah_hari_terlambat' => $totalHariTerlambat,
                    'nominal_denda' => number_format($nominalDenda, 2, '.', ''),
                    'tanggal_bayar' => null,
                    'metode_pembayaran' => null,
                    'status_pembayaran' => 'belum_bayar',
                ]);
                $idDenda = (int) $denda->id_denda;
            }

            if ($sebelumAudit !== null) {
                $sebelumAudit($peminjaman->id_transaksi);
            }

            AuditLog::query()->create([
                'id_anggota' => $lockedBorrower->id_anggota,
                'id_pengguna_internal' => $lockedPetugas->id_anggota,
                'aksi' => 'pengembalian_buku',
                'deskripsi' => sprintf(
                    'Pengembalian %s (%d buku; %d pulih stok, %d perlu perbaikan; terlambat %d hari; denda Rp%s).',
                    $peminjaman->id_transaksi,
                    $details->count(),
                    count($bukuDipulihkanKeStok),
                    count($bukuPerluPerbaikan),
                    $totalHariTerlambat,
                    number_format($nominalDenda, 0, ',', '.'),
                ),
                'timestamp' => $tanggalKembaliAktual,
                'ip_address' => $ipAddress,
            ]);

            if ($idDenda !== null) {
                $targetDendaId = $idDenda;
                $this->notifikasi->jadwalkanSetelahKomit(function () use ($tanggalKembaliAktual, $targetDendaId): void {
                    $this->notifikasi->kirimNotifikasiDenda($tanggalKembaliAktual, $targetDendaId);
                });
            }

            return new HasilPengembalian(
                idTransaksi: $peminjaman->id_transaksi,
                sudahDikembalikan: false,
                idAnggota: $lockedBorrower->id_anggota,
                petugasKembaliId: $lockedPetugas->id_anggota,
                tanggalKembaliAktual: $tanggalKembaliWib->toDateString(),
                jumlahBuku: $details->count(),
                totalHariTerlambat: $totalHariTerlambat,
                nominalDenda: $nominalDenda,
                statusDenda: $statusDenda,
                idDenda: $idDenda,
                bukuDipulihkanKeStok: $bukuDipulihkanKeStok,
                bukuPerluPerbaikan: $bukuPerluPerbaikan,
            );
        });
    }

    /**
     * Konfirmasi pembayaran penuh denda (tunai/transfer) secara atomik dan idempoten (U13).
     *
     * @param  (callable(string): void)|null  $sebelumAudit
     */
    public function bayarDenda(
        Anggota $petugas,
        string $idTransaksi,
        string $metodePembayaran,
        CarbonImmutable $tanggalBayar,
        ?int $nominalBayar = null,
        ?string $ipAddress = null,
        ?callable $sebelumAudit = null,
    ): HasilPembayaranDenda {
        if (! $petugas->isAktif() || ! $petugas->isPetugas()) {
            throw new PengembalianDitolakException(['Hanya petugas aktif yang berwenang mengonfirmasi pembayaran denda.']);
        }

        $metodePembayaran = trim($metodePembayaran);
        if (! in_array($metodePembayaran, self::METODE_BAYAR_VALID, true)) {
            throw new PengembalianDitolakException(['Metode pembayaran hanya mendukung tunai atau transfer.']);
        }

        $idTransaksi = trim($idTransaksi);
        if ($idTransaksi === '') {
            throw new PengembalianDitolakException(['Nomor transaksi pembayaran wajib diisi.']);
        }

        $snapshot = Peminjaman::query()
            ->select(['id_transaksi', 'id_anggota'])
            ->whereKey($idTransaksi)
            ->first();

        if (! $snapshot instanceof Peminjaman) {
            throw new PengembalianDitolakException(['Transaksi peminjaman tidak ditemukan.']);
        }

        $tanggalBayarWib = $tanggalBayar->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();
        $borrowerId = $snapshot->id_anggota;

        return DB::transaction(function () use (
            $petugas,
            $idTransaksi,
            $borrowerId,
            $metodePembayaran,
            $tanggalBayarWib,
            $tanggalBayar,
            $nominalBayar,
            $ipAddress,
            $sebelumAudit,
        ): HasilPembayaranDenda {
            $lockedAnggotaRows = $this->kunciAkun($borrowerId, $petugas->id_anggota);

            $lockedBorrower = $lockedAnggotaRows[$borrowerId] ?? null;
            if (! $lockedBorrower instanceof Anggota) {
                throw new PengembalianDitolakException(['Akun peminjam tidak ditemukan.']);
            }

            $lockedPetugas = $lockedAnggotaRows[$petugas->id_anggota] ?? null;
            if (! $lockedPetugas instanceof Anggota || ! $lockedPetugas->isAktif() || ! $lockedPetugas->isPetugas()) {
                throw new PengembalianDitolakException(['Akses petugas sudah tidak aktif atau tidak berwenang.']);
            }

            $peminjaman = Peminjaman::query()
                ->whereKey($idTransaksi)
                ->lockForUpdate()
                ->first();

            if (! $peminjaman instanceof Peminjaman || $peminjaman->id_anggota !== $lockedBorrower->id_anggota) {
                throw new PengembalianDitolakException(['Transaksi peminjaman tidak ditemukan atau berubah.']);
            }

            if ($peminjaman->status !== 'dikembalikan') {
                throw new PengembalianDitolakException(['Pembayaran denda hanya dapat dikonfirmasi setelah transaksi selesai dikembalikan.']);
            }

            $denda = Denda::query()
                ->where('id_transaksi', $peminjaman->id_transaksi)
                ->lockForUpdate()
                ->first();

            if (! $denda instanceof Denda || (float) $denda->nominal_denda <= 0) {
                throw new PengembalianDitolakException(['Transaksi ini tidak memiliki tagihan denda yang harus dibayar.']);
            }

            $nominalTagihan = (int) round((float) $denda->nominal_denda);

            // U13: pembayaran ganda bersifat idempoten tanpa audit atau penerimaan palsu
            if ($denda->status_pembayaran === 'lunas') {
                return new HasilPembayaranDenda(
                    idTransaksi: $peminjaman->id_transaksi,
                    idDenda: (int) $denda->id_denda,
                    sudahLunas: true,
                    idAnggota: $lockedBorrower->id_anggota,
                    nominalDenda: $nominalTagihan,
                    metodePembayaran: (string) ($denda->metode_pembayaran ?? $metodePembayaran),
                    tanggalBayar: $denda->tanggal_bayar?->toDateString() ?? $tanggalBayarWib->toDateString(),
                    statusPembayaran: 'lunas',
                    statusDendaTransaksi: $peminjaman->status_denda,
                );
            }

            if ($nominalBayar !== null && $nominalBayar !== $nominalTagihan) {
                throw new PengembalianDitolakException([
                    'Nominal pembayaran harus melunasi seluruh tagihan sebesar Rp'.number_format($nominalTagihan, 0, ',', '.').'.',
                ]);
            }

            if ($peminjaman->tanggal_kembali_aktual !== null) {
                $tanggalKembaliWib = CarbonImmutable::parse($peminjaman->tanggal_kembali_aktual->toDateString(), $this->kebijakan->zonaWaktu)->startOfDay();
                if ($tanggalBayarWib->lessThan($tanggalKembaliWib)) {
                    throw new PengembalianDitolakException(['Tanggal pembayaran tidak boleh lebih awal dari tanggal pengembalian.']);
                }
            }

            $denda->status_pembayaran = 'lunas';
            $denda->metode_pembayaran = $metodePembayaran;
            $denda->tanggal_bayar = Carbon::parse($tanggalBayarWib->toDateString(), $this->kebijakan->zonaWaktu);
            $denda->save();

            $peminjaman->status_denda = 'sudah_bayar';
            $peminjaman->save();

            if ($sebelumAudit !== null) {
                $sebelumAudit($peminjaman->id_transaksi);
            }

            AuditLog::query()->create([
                'id_anggota' => $lockedBorrower->id_anggota,
                'id_pengguna_internal' => $lockedPetugas->id_anggota,
                'aksi' => 'pembayaran_denda',
                'deskripsi' => sprintf(
                    'Pelunasan denda %s sebesar Rp%s melalui %s (%s).',
                    $peminjaman->id_transaksi,
                    number_format($nominalTagihan, 0, ',', '.'),
                    $metodePembayaran,
                    $tanggalBayarWib->toDateString(),
                ),
                'timestamp' => $tanggalBayar,
                'ip_address' => $ipAddress,
            ]);

            return new HasilPembayaranDenda(
                idTransaksi: $peminjaman->id_transaksi,
                idDenda: (int) $denda->id_denda,
                sudahLunas: false,
                idAnggota: $lockedBorrower->id_anggota,
                nominalDenda: $nominalTagihan,
                metodePembayaran: $metodePembayaran,
                tanggalBayar: $tanggalBayarWib->toDateString(),
                statusPembayaran: 'lunas',
                statusDendaTransaksi: 'sudah_bayar',
            );
        });
    }

    /**
     * Kunci baris akun peminjam & petugas secara berurutan (ASC) untuk mencegah AB-BA deadlock.
     *
     * @return array<string, Anggota>
     */
    private function kunciAkun(string $borrowerId, string $petugasId): array
    {
        $ids = [$borrowerId];
        if ($petugasId !== $borrowerId) {
            $ids[] = $petugasId;
        }
        sort($ids, SORT_STRING);

        /** @var array<string, Anggota> $rows */
        $rows = Anggota::query()
            ->whereIn('id_anggota', $ids)
            ->orderBy('id_anggota')
            ->lockForUpdate()
            ->get()
            ->keyBy('id_anggota')
            ->all();

        return $rows;
    }

    /**
     * @param  Collection<int, DetailPeminjaman>  $details
     */
    private function bangunHasilSudahDikembalikan(
        Peminjaman $peminjaman,
        Collection $details,
        string $fallbackPetugasId,
    ): HasilPengembalian {
        $denda = Denda::query()
            ->where('id_transaksi', $peminjaman->id_transaksi)
            ->first();

        /** @var list<int> $bukuDipulihkan */
        $bukuDipulihkan = [];
        /** @var list<array{id_buku: int, id_eksemplar: int, kondisi: string}> $bukuPerbaikan */
        $bukuPerbaikan = [];
        $petugasId = $fallbackPetugasId;

        foreach ($details as $detail) {
            if (is_string($detail->petugas_kembali_id) && $detail->petugas_kembali_id !== '') {
                $petugasId = $detail->petugas_kembali_id;
            }

            if ($detail->kondisi_buku === 'baik') {
                $bukuDipulihkan[] = (int) $detail->id_buku;
            } else {
                $bukuPerbaikan[] = [
                    'id_buku' => (int) $detail->id_buku,
                    'id_eksemplar' => (int) $detail->id_eksemplar,
                    'kondisi' => $detail->kondisi_buku,
                ];
            }
        }

        return new HasilPengembalian(
            idTransaksi: $peminjaman->id_transaksi,
            sudahDikembalikan: true,
            idAnggota: $peminjaman->id_anggota,
            petugasKembaliId: $petugasId,
            tanggalKembaliAktual: $peminjaman->tanggal_kembali_aktual?->toDateString() ?? '',
            jumlahBuku: $details->count(),
            totalHariTerlambat: $denda instanceof Denda ? (int) $denda->jumlah_hari_terlambat : 0,
            nominalDenda: (int) round((float) $peminjaman->total_denda),
            statusDenda: $peminjaman->status_denda,
            idDenda: $denda instanceof Denda ? (int) $denda->id_denda : null,
            bukuDipulihkanKeStok: $bukuDipulihkan,
            bukuPerluPerbaikan: $bukuPerbaikan,
        );
    }
}
