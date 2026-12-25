<?php

declare(strict_types=1);

namespace App\Services\Notifikasi;

use App\Domain\Sirkulasi\KalkulatorDenda;
use App\Domain\Sirkulasi\KebijakanSirkulasi;
use App\Mail\NotifikasiSimpusMail;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Denda;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\WaitingList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use LogicException;
use Throwable;

final class LayananNotifikasiSimulasiService
{
    public const JENIS_PENGINGAT_H3 = 'pengingat_h3';

    public const JENIS_TERLAMBAT = 'terlambat';

    public const JENIS_DENDA = 'denda';

    public const JENIS_BUKU_TERSEDIA = 'buku_tersedia';

    public const JENIS_KOLEKSI_BARU = 'koleksi_baru';

    public const AKSI_PENGINGAT_H3 = 'notifikasi_pengingat_h3';

    public const AKSI_TERLAMBAT = 'notifikasi_terlambat';

    public const AKSI_DENDA = 'notifikasi_denda';

    public const AKSI_BUKU_TERSEDIA = 'notifikasi_buku_tersedia';

    public const AKSI_KOLEKSI_BARU = 'notifikasi_koleksi_baru';

    /**
     * @var list<string>
     */
    public const SEMUA_JENIS = [
        self::JENIS_PENGINGAT_H3,
        self::JENIS_TERLAMBAT,
        self::JENIS_DENDA,
        self::JENIS_BUKU_TERSEDIA,
        self::JENIS_KOLEKSI_BARU,
    ];

    private KebijakanSirkulasi $kebijakan;

    private KalkulatorDenda $kalkulatorDenda;

    private int $hariPengingatSebelum;

    private int $jendelaKoleksiBaruJam;

    public function __construct()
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

        $notifCfg = (array) config('simpus.notifikasi', []);
        $this->hariPengingatSebelum = max(1, (int) ($notifCfg['hari_pengingat_sebelum_jatuh_tempo'] ?? 3));
        $this->jendelaKoleksiBaruJam = max(1, (int) ($notifCfg['jendela_koleksi_baru_jam'] ?? 24));
    }

    /**
     * Selama keputusan kanal produksi (D07) belum ditetapkan, batasi mailer hanya ke kanal simulasi lokal.
     */
    public function resolveSafeSimulationMailer(): string
    {
        $defaultMailer = (string) config('mail.default', 'log');
        $modeSimulasi = (bool) config('simpus.notifikasi.mode_simulasi', true);

        if (! $modeSimulasi) {
            return $defaultMailer;
        }

        if (in_array($defaultMailer, ['array', 'log'], true)) {
            return $defaultMailer;
        }

        $configuredSimMailer = (string) config('simpus.notifikasi.mailer_simulasi', 'log');

        return in_array($configuredSimMailer, ['array', 'log'], true)
            ? $configuredSimMailer
            : 'log';
    }

    /**
     * Daftarkan pengiriman pasca-komit agar transaksi yang dibatalkan/rollback tidak pernah mengirim pesan.
     */
    public function jadwalkanSetelahKomit(callable $callback): void
    {
        DB::afterCommit(static function () use ($callback): void {
            try {
                $callback();
            } catch (Throwable $exception) {
                Log::warning('Pengiriman notifikasi simulasi pasca-komit gagal.', [
                    'pesan' => $exception->getMessage(),
                ]);
            }
        });
    }

    /**
     * @param  (callable(Anggota, NotifikasiSimpusMail): void)|null  $pengirim
     * @return array<string, HasilPengirimanNotifikasi>
     */
    public function jalankanSemuaTerjadwal(
        ?CarbonImmutable $sekarang = null,
        ?callable $pengirim = null,
    ): array {
        $waktu = $this->waktuEfektif($sekarang);

        return [
            self::JENIS_PENGINGAT_H3 => $this->kirimPengingatH3($waktu, $pengirim),
            self::JENIS_TERLAMBAT => $this->kirimNotifikasiTerlambat($waktu, $pengirim),
            self::JENIS_DENDA => $this->kirimNotifikasiDenda($waktu, null, $pengirim),
            self::JENIS_BUKU_TERSEDIA => $this->kirimNotifikasiBukuTersedia($waktu, null, $pengirim),
            self::JENIS_KOLEKSI_BARU => $this->kirimNotifikasiKoleksiBaru($waktu, null, $pengirim),
        ];
    }

    /**
     * Pengingat jatuh tempo H-3 (default 3 hari kalender sebelum tanggal_kembali_rencana).
     *
     * @param  (callable(Anggota, NotifikasiSimpusMail): void)|null  $pengirim
     */
    public function kirimPengingatH3(
        ?CarbonImmutable $sekarang = null,
        ?callable $pengirim = null,
    ): HasilPengirimanNotifikasi {
        $nowWib = $this->waktuEfektif($sekarang);
        $hariIni = $nowWib->startOfDay();
        $targetJatuhTempo = $hariIni->addDays($this->hariPengingatSebelum)->toDateString();

        $loans = Peminjaman::query()
            ->with([
                'peminjam',
                'detailPeminjaman' => static function ($query): void {
                    $query->where('status_detail', 'dipinjam')->with('koleksi');
                },
            ])
            ->whereIn('status', ['dipinjam', 'terlambat'])
            ->whereNull('tanggal_kembali_aktual')
            ->where('tanggal_kembali_rencana', $targetJatuhTempo)
            ->whereHas('detailPeminjaman', static function ($query): void {
                $query->where('status_detail', 'dipinjam');
            })
            ->orderBy('id_transaksi')
            ->get();

        $kandidat = $loans->count();
        $terkirim = 0;
        $duplikat = 0;
        $tidakLayak = 0;
        $gagal = 0;

        foreach ($loans as $peminjaman) {
            $peminjam = $peminjaman->peminjam;
            if (! $peminjam instanceof Anggota) {
                $tidakLayak++;

                continue;
            }

            $judulBuku = $this->daftarJudulDetail($peminjaman);
            $kunciDedup = "h3:{$peminjaman->id_transaksi}:{$targetJatuhTempo}";
            $mailable = new NotifikasiSimpusMail(
                jenis: self::JENIS_PENGINGAT_H3,
                kunciDedup: $kunciDedup,
                referensi: $peminjaman->id_transaksi,
                subjek: "Pengingat Jatuh Tempo {$peminjaman->id_transaksi}",
                namaPenerima: $peminjam->nama_lengkap,
                pesanUtama: sprintf(
                    'Peminjaman %s akan jatuh tempo dalam %d hari (%s). Mohon kembalikan buku tepat waktu atau ajukan perpanjangan bila memenuhi syarat.',
                    $peminjaman->id_transaksi,
                    $this->hariPengingatSebelum,
                    $targetJatuhTempo,
                ),
                rincian: [
                    "Nomor transaksi: {$peminjaman->id_transaksi}",
                    "Tanggal jatuh tempo: {$targetJatuhTempo}",
                    'Buku dipinjam: '.($judulBuku !== [] ? implode(', ', $judulBuku) : '-'),
                ],
                modeSimulasi: (bool) config('simpus.notifikasi.mode_simulasi', true),
            );

            $status = $this->kirimTunggalIdempoten(
                penerima: $peminjam,
                aksi: self::AKSI_PENGINGAT_H3,
                kunciDedup: $kunciDedup,
                ringkasanAudit: "Pengingat H-{$this->hariPengingatSebelum} untuk transaksi {$peminjaman->id_transaksi} (jatuh tempo {$targetJatuhTempo}).",
                mailable: $mailable,
                waktuKirim: $nowWib,
                pengirim: $pengirim,
            );

            match ($status) {
                'terkirim' => $terkirim++,
                'duplikat' => $duplikat++,
                'tidak_layak' => $tidakLayak++,
                default => $gagal++,
            };
        }

        return new HasilPengirimanNotifikasi(
            jenis: self::JENIS_PENGINGAT_H3,
            kandidat: $kandidat,
            terkirim: $terkirim,
            dilewatiDuplikat: $duplikat,
            dilewatiTidakLayak: $tidakLayak,
            gagal: $gagal,
            tanggalAcuan: $hariIni->toDateString(),
        );
    }

    /**
     * Pengingat keterlambatan harian; menandai transaksi terbuka yang lewat jatuh tempo menjadi 'terlambat'.
     *
     * @param  (callable(Anggota, NotifikasiSimpusMail): void)|null  $pengirim
     */
    public function kirimNotifikasiTerlambat(
        ?CarbonImmutable $sekarang = null,
        ?callable $pengirim = null,
    ): HasilPengirimanNotifikasi {
        $nowWib = $this->waktuEfektif($sekarang);
        $hariIni = $nowWib->startOfDay();
        $todayStr = $hariIni->toDateString();

        $loans = Peminjaman::query()
            ->with([
                'peminjam',
                'detailPeminjaman' => static function ($query): void {
                    $query->where('status_detail', 'dipinjam')->with('koleksi');
                },
            ])
            ->whereIn('status', ['dipinjam', 'terlambat'])
            ->whereNull('tanggal_kembali_aktual')
            ->where('tanggal_kembali_rencana', '<', $todayStr)
            ->whereHas('detailPeminjaman', static function ($query): void {
                $query->where('status_detail', 'dipinjam');
            })
            ->orderBy('id_transaksi')
            ->get();

        $kandidat = $loans->count();
        $terkirim = 0;
        $duplikat = 0;
        $tidakLayak = 0;
        $gagal = 0;

        foreach ($loans as $peminjaman) {
            if ($peminjaman->status === 'dipinjam') {
                Peminjaman::query()
                    ->whereKey($peminjaman->id_transaksi)
                    ->where('status', 'dipinjam')
                    ->update(['status' => 'terlambat']);
                $peminjaman->status = 'terlambat';
            }

            $peminjam = $peminjaman->peminjam;
            if (! $peminjam instanceof Anggota) {
                $tidakLayak++;

                continue;
            }

            $jatuhTempo = CarbonImmutable::parse($peminjaman->tanggal_kembali_rencana->toDateString(), $this->kebijakan->zonaWaktu)->startOfDay();
            $jumlahBukuAktif = max(1, $peminjaman->detailPeminjaman->count());
            $hasilDenda = $this->kalkulatorDenda->hitung(
                jenisAnggota: $peminjam->jenis_anggota,
                jatuhTempo: $jatuhTempo,
                tanggalKembaliPerBuku: array_fill(0, $jumlahBukuAktif, $hariIni),
            );
            $hariTerlambat = $this->kalkulatorDenda->hitungHariTerlambat($jatuhTempo, $hariIni);
            $estimasiDenda = $hasilDenda['nominal'];
            $judulBuku = $this->daftarJudulDetail($peminjaman);
            $kunciDedup = "terlambat:{$peminjaman->id_transaksi}:{$todayStr}";

            $mailable = new NotifikasiSimpusMail(
                jenis: self::JENIS_TERLAMBAT,
                kunciDedup: $kunciDedup,
                referensi: $peminjaman->id_transaksi,
                subjek: "Peringatan Keterlambatan {$peminjaman->id_transaksi}",
                namaPenerima: $peminjam->nama_lengkap,
                pesanUtama: sprintf(
                    'Peminjaman %s telah melewati jatuh tempo (%s) selama %d hari. Mohon segera kembalikan buku ke loket perpustakaan.',
                    $peminjaman->id_transaksi,
                    $jatuhTempo->toDateString(),
                    $hariTerlambat,
                ),
                rincian: [
                    "Nomor transaksi: {$peminjaman->id_transaksi}",
                    "Jatuh tempo: {$jatuhTempo->toDateString()} ({$hariTerlambat} hari terlambat)",
                    'Estimasi denda berjalan: Rp'.number_format($estimasiDenda, 0, ',', '.').($peminjam->isDosen() ? ' (bebas denda untuk dosen)' : ''),
                    'Buku belum kembali: '.($judulBuku !== [] ? implode(', ', $judulBuku) : '-'),
                ],
                modeSimulasi: (bool) config('simpus.notifikasi.mode_simulasi', true),
            );

            $status = $this->kirimTunggalIdempoten(
                penerima: $peminjam,
                aksi: self::AKSI_TERLAMBAT,
                kunciDedup: $kunciDedup,
                ringkasanAudit: sprintf(
                    'Peringatan keterlambatan transaksi %s (%d hari, estimasi Rp%s).',
                    $peminjaman->id_transaksi,
                    $hariTerlambat,
                    number_format($estimasiDenda, 0, ',', '.'),
                ),
                mailable: $mailable,
                waktuKirim: $nowWib,
                pengirim: $pengirim,
            );

            match ($status) {
                'terkirim' => $terkirim++,
                'duplikat' => $duplikat++,
                'tidak_layak' => $tidakLayak++,
                default => $gagal++,
            };
        }

        return new HasilPengirimanNotifikasi(
            jenis: self::JENIS_TERLAMBAT,
            kandidat: $kandidat,
            terkirim: $terkirim,
            dilewatiDuplikat: $duplikat,
            dilewatiTidakLayak: $tidakLayak,
            gagal: $gagal,
            tanggalAcuan: $todayStr,
        );
    }

    /**
     * Pengingat tagihan denda belum lunas (harian atau segera pasca-komit pengembalian).
     *
     * @param  (callable(Anggota, NotifikasiSimpusMail): void)|null  $pengirim
     */
    public function kirimNotifikasiDenda(
        ?CarbonImmutable $sekarang = null,
        ?int $idDenda = null,
        ?callable $pengirim = null,
    ): HasilPengirimanNotifikasi {
        $nowWib = $this->waktuEfektif($sekarang);
        $todayStr = $nowWib->toDateString();

        $dendaRows = Denda::query()
            ->with(['peminjaman.peminjam'])
            ->where('status_pembayaran', 'belum_bayar')
            ->where('nominal_denda', '>', 0)
            ->when($idDenda !== null, static function ($query) use ($idDenda): void {
                $query->where('id_denda', $idDenda);
            })
            ->orderBy('id_denda')
            ->get();

        $kandidat = $dendaRows->count();
        $terkirim = 0;
        $duplikat = 0;
        $tidakLayak = 0;
        $gagal = 0;

        foreach ($dendaRows as $denda) {
            $peminjaman = $denda->peminjaman;
            $peminjam = $peminjaman?->peminjam;
            if (! $peminjaman instanceof Peminjaman || ! $peminjam instanceof Anggota) {
                $tidakLayak++;

                continue;
            }

            $nominal = (int) round((float) $denda->nominal_denda);
            $kunciDedup = "denda:{$denda->id_denda}:{$todayStr}";
            $mailable = new NotifikasiSimpusMail(
                jenis: self::JENIS_DENDA,
                kunciDedup: $kunciDedup,
                referensi: $peminjaman->id_transaksi,
                subjek: "Tagihan Denda {$peminjaman->id_transaksi}",
                namaPenerima: $peminjam->nama_lengkap,
                pesanUtama: sprintf(
                    'Terdapat tagihan denda belum lunas sebesar Rp%s untuk transaksi %s. Silakan selesaikan pembayaran melalui loket perpustakaan (tunai/transfer).',
                    number_format($nominal, 0, ',', '.'),
                    $peminjaman->id_transaksi,
                ),
                rincian: [
                    "Nomor transaksi: {$peminjaman->id_transaksi}",
                    "ID tagihan denda: #{$denda->id_denda}",
                    "Total hari terlambat: {$denda->jumlah_hari_terlambat} hari",
                    'Nominal tagihan: Rp'.number_format($nominal, 0, ',', '.'),
                ],
                modeSimulasi: (bool) config('simpus.notifikasi.mode_simulasi', true),
            );

            $status = $this->kirimTunggalIdempoten(
                penerima: $peminjam,
                aksi: self::AKSI_DENDA,
                kunciDedup: $kunciDedup,
                ringkasanAudit: sprintf(
                    'Pengingat tagihan denda #%d transaksi %s sebesar Rp%s.',
                    (int) $denda->id_denda,
                    $peminjaman->id_transaksi,
                    number_format($nominal, 0, ',', '.'),
                ),
                mailable: $mailable,
                waktuKirim: $nowWib,
                pengirim: $pengirim,
            );

            match ($status) {
                'terkirim' => $terkirim++,
                'duplikat' => $duplikat++,
                'tidak_layak' => $tidakLayak++,
                default => $gagal++,
            };
        }

        return new HasilPengirimanNotifikasi(
            jenis: self::JENIS_DENDA,
            kandidat: $kandidat,
            terkirim: $terkirim,
            dilewatiDuplikat: $duplikat,
            dilewatiTidakLayak: $tidakLayak,
            gagal: $gagal,
            tanggalAcuan: $todayStr,
        );
    }

    /**
     * Notifikasi buku tersedia bagi pemegang slot waiting_list berstatus 'tersedia'.
     * Tidak mengubah status waiting_list ke status R5 yang belum disahkan.
     *
     * @param  (callable(Anggota, NotifikasiSimpusMail): void)|null  $pengirim
     */
    public function kirimNotifikasiBukuTersedia(
        ?CarbonImmutable $sekarang = null,
        ?int $idWaitlist = null,
        ?callable $pengirim = null,
    ): HasilPengirimanNotifikasi {
        $nowWib = $this->waktuEfektif($sekarang);
        $todayStr = $nowWib->toDateString();

        $entries = WaitingList::query()
            ->with(['anggota', 'koleksi'])
            ->where('status', 'tersedia')
            ->when($idWaitlist !== null, static function ($query) use ($idWaitlist): void {
                $query->where('id_waitlist', $idWaitlist);
            })
            ->orderBy('id_waitlist')
            ->get();

        $kandidat = $entries->count();
        $terkirim = 0;
        $duplikat = 0;
        $tidakLayak = 0;
        $gagal = 0;

        foreach ($entries as $entry) {
            $anggota = $entry->anggota;
            $koleksi = $entry->koleksi;
            if (! $anggota instanceof Anggota || ! $koleksi instanceof Koleksi || ! $anggota->bolehMeminjam()) {
                $tidakLayak++;

                continue;
            }

            $kunciDedup = "buku_tersedia:{$entry->id_waitlist}";
            $mailable = new NotifikasiSimpusMail(
                jenis: self::JENIS_BUKU_TERSEDIA,
                kunciDedup: $kunciDedup,
                referensi: 'WL-'.$entry->id_waitlist,
                subjek: "Buku Antrean Tersedia: {$koleksi->judul}",
                namaPenerima: $anggota->nama_lengkap,
                pesanUtama: sprintf(
                    'Buku "%s" yang Anda antrekan kini sudah tersedia untuk Anda. Silakan datang ke loket perpustakaan atau pindai QR buku untuk meminjam.',
                    $koleksi->judul,
                ),
                rincian: [
                    "Nomor antrean: #{$entry->id_waitlist}",
                    "Judul: {$koleksi->judul}",
                    'Lokasi rak: '.($koleksi->lokasi_rak ?? '-'),
                ],
                modeSimulasi: (bool) config('simpus.notifikasi.mode_simulasi', true),
            );

            $status = $this->kirimTunggalIdempoten(
                penerima: $anggota,
                aksi: self::AKSI_BUKU_TERSEDIA,
                kunciDedup: $kunciDedup,
                ringkasanAudit: sprintf(
                    'Pemberitahuan buku tersedia untuk antrean #%d (buku ID %d).',
                    (int) $entry->id_waitlist,
                    (int) $koleksi->id_buku,
                ),
                mailable: $mailable,
                waktuKirim: $nowWib,
                pengirim: $pengirim,
            );

            match ($status) {
                'terkirim' => $terkirim++,
                'duplikat' => $duplikat++,
                'tidak_layak' => $tidakLayak++,
                default => $gagal++,
            };
        }

        return new HasilPengirimanNotifikasi(
            jenis: self::JENIS_BUKU_TERSEDIA,
            kandidat: $kandidat,
            terkirim: $terkirim,
            dilewatiDuplikat: $duplikat,
            dilewatiTidakLayak: $tidakLayak,
            gagal: $gagal,
            tanggalAcuan: $todayStr,
        );
    }

    /**
     * Pemberitahuan koleksi baru bagi mahasiswa dan dosen aktif dalam jendela jam terbaru.
     *
     * @param  (callable(Anggota, NotifikasiSimpusMail): void)|null  $pengirim
     */
    public function kirimNotifikasiKoleksiBaru(
        ?CarbonImmutable $sekarang = null,
        ?int $idBuku = null,
        ?callable $pengirim = null,
    ): HasilPengirimanNotifikasi {
        $nowWib = $this->waktuEfektif($sekarang);
        $todayStr = $nowWib->toDateString();
        $batasAwal = $nowWib->subHours($this->jendelaKoleksiBaruJam);

        $koleksiList = Koleksi::query()
            ->when(
                $idBuku !== null,
                static function ($query) use ($idBuku): void {
                    $query->where('id_buku', $idBuku);
                },
                static function ($query) use ($batasAwal, $nowWib): void {
                    $query->whereBetween('created_at', [
                        $batasAwal->format('Y-m-d H:i:s'),
                        $nowWib->format('Y-m-d H:i:s'),
                    ]);
                },
            )
            ->orderBy('id_buku')
            ->get();

        if ($koleksiList->isEmpty()) {
            return new HasilPengirimanNotifikasi(
                jenis: self::JENIS_KOLEKSI_BARU,
                kandidat: 0,
                terkirim: 0,
                dilewatiDuplikat: 0,
                dilewatiTidakLayak: 0,
                gagal: 0,
                tanggalAcuan: $todayStr,
            );
        }

        $penerimaList = Anggota::query()
            ->where('status_aktif', true)
            ->whereIn('jenis_anggota', ['mahasiswa', 'dosen'])
            ->orderBy('id_anggota')
            ->get();

        $kandidat = 0;
        $terkirim = 0;
        $duplikat = 0;
        $tidakLayak = 0;
        $gagal = 0;

        foreach ($koleksiList as $koleksi) {
            $jenisLabel = Koleksi::JENIS_LABELS[$koleksi->jenis_koleksi] ?? $koleksi->jenis_koleksi;

            foreach ($penerimaList as $anggota) {
                $kandidat++;
                $kunciDedup = "koleksi_baru:{$koleksi->id_buku}:{$anggota->id_anggota}";
                $mailable = new NotifikasiSimpusMail(
                    jenis: self::JENIS_KOLEKSI_BARU,
                    kunciDedup: $kunciDedup,
                    referensi: 'BUKU-'.$koleksi->id_buku,
                    subjek: "Koleksi Baru: {$koleksi->judul}",
                    namaPenerima: $anggota->nama_lengkap,
                    pesanUtama: sprintf(
                        'Perpustakaan STMIK-MI baru menambahkan koleksi "%s" ke katalog.',
                        $koleksi->judul,
                    ),
                    rincian: [
                        "Judul: {$koleksi->judul}",
                        'Pengarang: '.($koleksi->pengarang ?? 'Tidak tercantum'),
                        "Jenis koleksi: {$jenisLabel}",
                        'Lokasi: '.($koleksi->lokasi_rak ?? 'Koleksi Digital'),
                    ],
                    modeSimulasi: (bool) config('simpus.notifikasi.mode_simulasi', true),
                );

                $status = $this->kirimTunggalIdempoten(
                    penerima: $anggota,
                    aksi: self::AKSI_KOLEKSI_BARU,
                    kunciDedup: $kunciDedup,
                    ringkasanAudit: sprintf(
                        'Pemberitahuan koleksi baru ID %d ("%s").',
                        (int) $koleksi->id_buku,
                        $koleksi->judul,
                    ),
                    mailable: $mailable,
                    waktuKirim: $nowWib,
                    pengirim: $pengirim,
                );

                match ($status) {
                    'terkirim' => $terkirim++,
                    'duplikat' => $duplikat++,
                    'tidak_layak' => $tidakLayak++,
                    default => $gagal++,
                };
            }
        }

        return new HasilPengirimanNotifikasi(
            jenis: self::JENIS_KOLEKSI_BARU,
            kandidat: $kandidat,
            terkirim: $terkirim,
            dilewatiDuplikat: $duplikat,
            dilewatiTidakLayak: $tidakLayak,
            gagal: $gagal,
            tanggalAcuan: $todayStr,
        );
    }

    /**
     * Kirim satu notifikasi secara idempoten (aman terhadap panggilan berulang dan eksekusi paralel).
     *
     * @param  (callable(Anggota, NotifikasiSimpusMail): void)|null  $pengirim
     * @return 'terkirim'|'duplikat'|'tidak_layak'|'gagal'
     */
    private function kirimTunggalIdempoten(
        Anggota $penerima,
        string $aksi,
        string $kunciDedup,
        string $ringkasanAudit,
        NotifikasiSimpusMail $mailable,
        CarbonImmutable $waktuKirim,
        ?callable $pengirim = null,
    ): string {
        if (DB::transactionLevel() > 0) {
            throw new LogicException('Notifikasi tidak boleh dikirim sebelum transaksi database selesai di-commit.');
        }

        if (! $penerima->isAktif() || ! $this->emailValid($penerima->email)) {
            return 'tidak_layak';
        }

        return DB::transaction(function () use (
            $penerima,
            $aksi,
            $kunciDedup,
            $ringkasanAudit,
            $mailable,
            $waktuKirim,
            $pengirim,
        ): string {
            $locked = Anggota::query()
                ->whereKey($penerima->id_anggota)
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof Anggota || ! $locked->isAktif() || ! $this->emailValid($locked->email)) {
                return 'tidak_layak';
            }

            $escapedPrefix = '[kunci:'.addcslashes($kunciDedup, '\\%_').']%';
            $sudahAda = AuditLog::query()
                ->where('id_anggota', $locked->id_anggota)
                ->where('aksi', $aksi)
                ->where('deskripsi', 'like', $escapedPrefix)
                ->exists();

            if ($sudahAda) {
                return 'duplikat';
            }

            $email = trim((string) $locked->email);

            try {
                if ($pengirim !== null) {
                    $pengirim($locked, $mailable);
                } elseif (Mail::getFacadeRoot() instanceof MailFake) {
                    Mail::to($email)->send($mailable);
                } else {
                    Mail::mailer($this->resolveSafeSimulationMailer())->to($email)->send($mailable);
                }
            } catch (Throwable $exception) {
                Log::warning('Gagal mengirim notifikasi simulasi SiMPus.', [
                    'aksi' => $aksi,
                    'id_anggota' => $locked->id_anggota,
                    'kunci_dedup' => $kunciDedup,
                    'pesan' => $exception->getMessage(),
                ]);

                return 'gagal';
            }

            AuditLog::query()->create([
                'id_anggota' => $locked->id_anggota,
                'id_pengguna_internal' => null,
                'aksi' => $aksi,
                'deskripsi' => "[kunci:{$kunciDedup}] {$ringkasanAudit}",
                'timestamp' => $waktuKirim,
                'ip_address' => null,
            ]);

            return 'terkirim';
        });
    }

    private function waktuEfektif(?CarbonImmutable $sekarang): CarbonImmutable
    {
        return ($sekarang ?? CarbonImmutable::now($this->kebijakan->zonaWaktu))
            ->setTimezone($this->kebijakan->zonaWaktu);
    }

    private function emailValid(?string $email): bool
    {
        if (! is_string($email)) {
            return false;
        }

        $trimmed = trim($email);

        return $trimmed !== '' && filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * @return list<string>
     */
    private function daftarJudulDetail(Peminjaman $peminjaman): array
    {
        $titles = [];
        foreach ($peminjaman->detailPeminjaman as $detail) {
            $koleksi = $detail->koleksi;
            if ($koleksi instanceof Koleksi) {
                $titles[] = $koleksi->judul;
            }
        }

        return $titles;
    }
}
