<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

use App\Domain\Sirkulasi\AturanJenisKoleksi;
use App\Domain\Sirkulasi\KebijakanSirkulasi;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Koleksi;
use App\Models\WaitingList;
use App\Services\Notifikasi\LayananNotifikasiSimulasiService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LayananAntreanService
{
    /**
     * Status jalur dasar resmi (tanpa memalsukan status 'selesai'/'kedaluwarsa' sebelum R5 disahkan).
     *
     * @var list<string>
     */
    public const STATUS_AKTIF = ['menunggu', 'tersedia'];

    private KebijakanSirkulasi $kebijakan;

    private AturanJenisKoleksi $aturanJenis;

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

        $this->aturanJenis = new AturanJenisKoleksi;
        $this->notifikasi = $notifikasi ?? new LayananNotifikasiSimulasiService;
    }

    /**
     * Mendaftarkan anggota ke waiting list saat stok bebas habis (idempoten untuk duplikat aktif).
     *
     * @param  (callable(int): void)|null  $sebelumAudit
     */
    public function daftarAntrean(
        Anggota $anggota,
        int $idBuku,
        CarbonImmutable $sekarang,
        ?string $ipAddress = null,
        ?callable $sebelumAudit = null,
    ): HasilAntrean {
        if (! $anggota->isAktif() || ! $anggota->bolehMeminjam()) {
            throw new PerpanjanganAntreanDitolakException(['Hanya peminjam aktif (mahasiswa/dosen) yang dapat mendaftar antrean.']);
        }

        if ($idBuku <= 0) {
            throw new PerpanjanganAntreanDitolakException(['Koleksi yang dipilih tidak valid.']);
        }

        $hariIniWib = $sekarang->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();

        return DB::transaction(function () use (
            $anggota,
            $idBuku,
            $hariIniWib,
            $sekarang,
            $ipAddress,
            $sebelumAudit,
        ): HasilAntrean {
            $lockedAnggota = Anggota::query()
                ->whereKey($anggota->id_anggota)
                ->lockForUpdate()
                ->first();

            if (! $lockedAnggota instanceof Anggota || ! $lockedAnggota->isAktif() || ! $lockedAnggota->bolehMeminjam()) {
                throw new PerpanjanganAntreanDitolakException(['Akun anggota tidak aktif atau tidak berhak meminjam.']);
            }

            $book = Koleksi::query()
                ->whereKey($idBuku)
                ->lockForUpdate()
                ->first();

            if (! $book instanceof Koleksi) {
                throw new PerpanjanganAntreanDitolakException(['Koleksi tidak ditemukan.']);
            }

            if ($this->aturanJenis->adalahDigital($book->jenis_koleksi)) {
                throw new PerpanjanganAntreanDitolakException(['Koleksi digital tidak memerlukan daftar antrean.']);
            }

            if (! $this->aturanJenis->bolehDipinjamKeluar($book->jenis_koleksi)) {
                throw new PerpanjanganAntreanDitolakException(['Koleksi hanya baca di tempat dan tidak dapat diantre untuk peminjaman.']);
            }

            if (! $this->aturanJenis->stokFisikValid((int) $book->jumlah_eksemplar, (int) $book->tersedia)) {
                throw new PerpanjanganAntreanDitolakException(['Data stok koleksi tidak valid dan memerlukan koreksi petugas.']);
            }

            // Kunci baris antrean aktif buku ini untuk serialisasi pendaftar ganda
            $activeRows = WaitingList::query()
                ->where('id_buku', $idBuku)
                ->whereIn('status', self::STATUS_AKTIF)
                ->orderBy('id_waitlist')
                ->lockForUpdate()
                ->get();

            $existing = $activeRows->first(static fn (WaitingList $w): bool => $w->id_anggota === $lockedAnggota->id_anggota);
            if ($existing instanceof WaitingList) {
                return new HasilAntrean(
                    idWaitlist: (int) $existing->id_waitlist,
                    idBuku: $idBuku,
                    idAnggota: $lockedAnggota->id_anggota,
                    status: $existing->status,
                    tanggalRequest: $existing->tanggal_request?->toDateString() ?? $hariIniWib->toDateString(),
                    sudahAda: true,
                );
            }

            $reservedCount = $activeRows->where('status', 'tersedia')->count();
            $tersediaBebas = max(0, (int) $book->tersedia - $reservedCount);
            if ($tersediaBebas > 0) {
                throw new PerpanjanganAntreanDitolakException(['Stok buku masih tersedia sehingga Anda dapat meminjam langsung tanpa mendaftar antrean.']);
            }

            $entry = WaitingList::query()->create([
                'id_buku' => $idBuku,
                'id_anggota' => $lockedAnggota->id_anggota,
                'tanggal_request' => Carbon::parse($hariIniWib->toDateString(), $this->kebijakan->zonaWaktu),
                'status' => 'menunggu',
                'waktu_notifikasi' => null,
                'batas_pengambilan' => null,
            ]);

            if ($sebelumAudit !== null) {
                $sebelumAudit((int) $entry->id_waitlist);
            }

            AuditLog::query()->create([
                'id_anggota' => $lockedAnggota->id_anggota,
                'id_pengguna_internal' => null,
                'aksi' => 'daftar_antrean',
                'deskripsi' => sprintf(
                    'Daftar antrean #%d untuk buku ID %d ("%s").',
                    (int) $entry->id_waitlist,
                    $idBuku,
                    $book->judul,
                ),
                'timestamp' => $sekarang,
                'ip_address' => $ipAddress,
            ]);

            return new HasilAntrean(
                idWaitlist: (int) $entry->id_waitlist,
                idBuku: $idBuku,
                idAnggota: $lockedAnggota->id_anggota,
                status: 'menunggu',
                tanggalRequest: $hariIniWib->toDateString(),
                sudahAda: false,
            );
        });
    }

    /**
     * Alokasikan tepat satu salinan tersedia ke antrean prioritas tertinggi (U15: dosen dahulu -> tanggal_request -> id_waitlist).
     *
     * Tidak memalsukan status 'selesai' atau 'kedaluwarsa' selama R5 belum disahkan.
     *
     * @param  (callable(int): void)|null  $sebelumAudit
     */
    public function alokasikanUntukBuku(
        int $idBuku,
        CarbonImmutable $sekarang,
        ?Anggota $petugas = null,
        ?string $ipAddress = null,
        ?callable $sebelumAudit = null,
    ): ?WaitingList {
        if ($petugas !== null && (! $petugas->isAktif() || ! $petugas->isPetugas())) {
            throw new PerpanjanganAntreanDitolakException(['Hanya petugas aktif yang berwenang mengalokasikan antrean secara manual.']);
        }

        return DB::transaction(function () use ($idBuku, $sekarang, $petugas, $ipAddress, $sebelumAudit): ?WaitingList {
            $book = Koleksi::query()
                ->whereKey($idBuku)
                ->lockForUpdate()
                ->first();

            if (! $book instanceof Koleksi) {
                return null;
            }

            $allocated = $this->alokasikanSatuSlotDalamTransaksi($book, $sekarang, $petugas?->id_anggota, $ipAddress, $sebelumAudit);

            if ($allocated instanceof WaitingList) {
                $waitlistId = (int) $allocated->id_waitlist;
                $this->notifikasi->jadwalkanSetelahKomit(function () use ($sekarang, $waitlistId): void {
                    $this->notifikasi->kirimNotifikasiBukuTersedia($sekarang, $waitlistId);
                });
            }

            return $allocated;
        });
    }

    /**
     * Batalkan entri antrean milik sendiri (atau oleh petugas aktif).
     * Jika status sebelumnya 'tersedia', alokasi dilepas tepat sekali ke antrean prioritas berikutnya.
     *
     * @param  (callable(int): void)|null  $sebelumAudit
     */
    public function batalkanAntrean(
        Anggota $pelaku,
        int $idWaitlist,
        CarbonImmutable $sekarang,
        ?string $ipAddress = null,
        ?callable $sebelumAudit = null,
    ): HasilAntrean {
        if (! $pelaku->isAktif()) {
            throw new PerpanjanganAntreanDitolakException(['Akun tidak aktif tidak dapat membatalkan antrean.']);
        }

        $snapshot = WaitingList::query()
            ->select(['id_waitlist', 'id_buku', 'id_anggota'])
            ->whereKey($idWaitlist)
            ->first();

        if (! $snapshot instanceof WaitingList) {
            throw new PerpanjanganAntreanDitolakException(['Entri antrean tidak ditemukan.']);
        }

        $isOwner = $snapshot->id_anggota === $pelaku->id_anggota;
        $isPetugas = $pelaku->isPetugas();

        if (! $isOwner && ! $isPetugas) {
            throw new PerpanjanganAntreanDitolakException(['Anda tidak berwenang membatalkan antrean anggota lain.']);
        }

        $ownerId = $snapshot->id_anggota;
        $idBuku = (int) $snapshot->id_buku;

        return DB::transaction(function () use (
            $pelaku,
            $ownerId,
            $idBuku,
            $idWaitlist,
            $sekarang,
            $ipAddress,
            $sebelumAudit,
        ): HasilAntrean {
            $idsToLock = [$ownerId];
            if ($pelaku->id_anggota !== $ownerId) {
                $idsToLock[] = $pelaku->id_anggota;
            }
            sort($idsToLock, SORT_STRING);

            $lockedActors = Anggota::query()
                ->whereIn('id_anggota', $idsToLock)
                ->orderBy('id_anggota')
                ->lockForUpdate()
                ->get()
                ->keyBy('id_anggota');

            $lockedPelaku = $lockedActors->get($pelaku->id_anggota);
            if (! $lockedPelaku instanceof Anggota || ! $lockedPelaku->isAktif()) {
                throw new PerpanjanganAntreanDitolakException(['Akun pelaku tidak aktif.']);
            }
            if ($lockedPelaku->id_anggota !== $ownerId && ! $lockedPelaku->isPetugas()) {
                throw new PerpanjanganAntreanDitolakException(['Akses petugas sudah dicabut atau tidak berwenang.']);
            }

            $book = Koleksi::query()
                ->whereKey($idBuku)
                ->lockForUpdate()
                ->first();

            $entry = WaitingList::query()
                ->whereKey($idWaitlist)
                ->lockForUpdate()
                ->first();

            if (! $entry instanceof WaitingList || $entry->id_anggota !== $ownerId) {
                throw new PerpanjanganAntreanDitolakException(['Entri antrean tidak ditemukan atau berubah.']);
            }

            // Idempoten jika sudah dibatalkan
            if ($entry->status === 'dibatalkan') {
                return new HasilAntrean(
                    idWaitlist: (int) $entry->id_waitlist,
                    idBuku: (int) $entry->id_buku,
                    idAnggota: $entry->id_anggota,
                    status: 'dibatalkan',
                    tanggalRequest: $entry->tanggal_request?->toDateString() ?? '',
                    sudahDibatalkan: true,
                );
            }

            if (! in_array($entry->status, self::STATUS_AKTIF, true)) {
                throw new PerpanjanganAntreanDitolakException(['Entri antrean tidak dalam status yang dapat dibatalkan.']);
            }

            $wasTersedia = $entry->status === 'tersedia';
            $entry->status = 'dibatalkan';
            $entry->save();

            $operatorInternalId = $lockedPelaku->isPetugas() && $lockedPelaku->id_anggota !== $ownerId
                ? $lockedPelaku->id_anggota
                : null;

            $nextRecipient = null;
            if ($wasTersedia && $book instanceof Koleksi) {
                $nextRecipient = $this->alokasikanSatuSlotDalamTransaksi($book, $sekarang, $operatorInternalId, $ipAddress);
            }

            if ($sebelumAudit !== null) {
                $sebelumAudit((int) $entry->id_waitlist);
            }

            if ($nextRecipient instanceof WaitingList) {
                $nextWaitlistId = (int) $nextRecipient->id_waitlist;
                $this->notifikasi->jadwalkanSetelahKomit(function () use ($sekarang, $nextWaitlistId): void {
                    $this->notifikasi->kirimNotifikasiBukuTersedia($sekarang, $nextWaitlistId);
                });
            }

            AuditLog::query()->create([
                'id_anggota' => $ownerId,
                'id_pengguna_internal' => $operatorInternalId,
                'aksi' => 'batal_antrean',
                'deskripsi' => sprintf(
                    'Pembatalan antrean #%d buku ID %d (status sebelumnya: %s%s).',
                    (int) $entry->id_waitlist,
                    $idBuku,
                    $wasTersedia ? 'tersedia' : 'menunggu',
                    $nextRecipient instanceof WaitingList ? '; dialokasikan ke #'.$nextRecipient->id_waitlist : '',
                ),
                'timestamp' => $sekarang,
                'ip_address' => $ipAddress,
            ]);

            return new HasilAntrean(
                idWaitlist: (int) $entry->id_waitlist,
                idBuku: $idBuku,
                idAnggota: $ownerId,
                status: 'dibatalkan',
                tanggalRequest: $entry->tanggal_request?->toDateString() ?? '',
                sudahDibatalkan: false,
                penerimaBerikutnyaIdWaitlist: $nextRecipient instanceof WaitingList ? (int) $nextRecipient->id_waitlist : null,
                penerimaBerikutnyaIdAnggota: $nextRecipient instanceof WaitingList ? $nextRecipient->id_anggota : null,
            );
        });
    }

    /**
     * Daftar antrean aktif terurut sesuai prioritas (tersedia dahulu, lalu dosen -> tanggal_request ASC -> id_waitlist ASC).
     *
     * @return Collection<int, WaitingList>
     */
    public function daftarAntreanTerurut(int $idBuku): Collection
    {
        return WaitingList::query()
            ->select('waiting_list.*')
            ->join('anggota', 'waiting_list.id_anggota', '=', 'anggota.id_anggota')
            ->where('waiting_list.id_buku', $idBuku)
            ->whereIn('waiting_list.status', self::STATUS_AKTIF)
            ->orderByRaw("CASE WHEN waiting_list.status = 'tersedia' THEN 0 ELSE 1 END ASC")
            ->orderByRaw("CASE WHEN anggota.jenis_anggota = 'dosen' THEN 0 ELSE 1 END ASC")
            ->orderBy('waiting_list.tanggal_request')
            ->orderBy('waiting_list.id_waitlist')
            ->get();
    }

    /**
     * @param  (callable(int): void)|null  $sebelumAudit
     */
    private function alokasikanSatuSlotDalamTransaksi(
        Koleksi $book,
        CarbonImmutable $sekarang,
        ?string $operatorInternalId,
        ?string $ipAddress,
        ?callable $sebelumAudit = null,
    ): ?WaitingList {
        $idBuku = (int) $book->id_buku;

        $jumlahTersediaAktif = WaitingList::query()
            ->where('id_buku', $idBuku)
            ->where('status', 'tersedia')
            ->lockForUpdate()
            ->count();

        $slotKosong = (int) $book->tersedia - $jumlahTersediaAktif;
        if ($slotKosong <= 0) {
            return null;
        }

        // Ambil satu kandidat tertinggi yang aktif dan berhak meminjam (dosen dahulu -> tanggal_request -> id_waitlist)
        $kandidat = WaitingList::query()
            ->select('waiting_list.*')
            ->join('anggota', 'waiting_list.id_anggota', '=', 'anggota.id_anggota')
            ->where('waiting_list.id_buku', $idBuku)
            ->where('waiting_list.status', 'menunggu')
            ->where('anggota.status_aktif', true)
            ->whereIn('anggota.jenis_anggota', ['mahasiswa', 'dosen'])
            ->orderByRaw("CASE WHEN anggota.jenis_anggota = 'dosen' THEN 0 ELSE 1 END ASC")
            ->orderBy('waiting_list.tanggal_request')
            ->orderBy('waiting_list.id_waitlist')
            ->lockForUpdate()
            ->first();

        if (! $kandidat instanceof WaitingList) {
            return null;
        }

        // Jalur dasar: ubah ke 'tersedia' tanpa mengisi kolom notifikasi/expiry R5 yang belum disahkan
        $kandidat->status = 'tersedia';
        $kandidat->save();

        if ($sebelumAudit !== null) {
            $sebelumAudit((int) $kandidat->id_waitlist);
        }

        AuditLog::query()->create([
            'id_anggota' => $kandidat->id_anggota,
            'id_pengguna_internal' => $operatorInternalId,
            'aksi' => 'alokasi_antrean',
            'deskripsi' => sprintf(
                'Alokasi satu salinan buku ID %d ("%s") ke antrean #%d.',
                $idBuku,
                $book->judul,
                (int) $kandidat->id_waitlist,
            ),
            'timestamp' => $sekarang,
            'ip_address' => $ipAddress,
        ]);

        return $kandidat;
    }
}
