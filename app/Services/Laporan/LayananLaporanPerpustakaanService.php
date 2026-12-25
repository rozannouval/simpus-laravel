<?php

declare(strict_types=1);

namespace App\Services\Laporan;

use App\Models\Koleksi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @phpstan-type PeriodeLaporan 'bulan'|'triwulan'|'tahun'
 * @phpstan-type LaporanRingkasan array{
 *     anggota_total: int,
 *     anggota_aktif: int,
 *     peminjam_aktif_periode: int,
 *     koleksi_total: int,
 *     eksemplar_total: int,
 *     peminjaman_aktif: int,
 *     terlambat_buku_berjalan: int,
 *     pinjaman_transaksi: int,
 *     pinjaman_buku: int,
 *     pengembalian_transaksi: int,
 *     pengembalian_buku: int,
 *     keterlambatan_transaksi: int,
 *     keterlambatan_buku: int,
 *     denda_lunas_nominal: int,
 *     denda_lunas_transaksi: int,
 *     denda_lunas_tunai: int,
 *     denda_lunas_transfer: int,
 *     denda_belum_bayar_nominal: int,
 *     denda_belum_bayar_transaksi: int
 * }
 * @phpstan-type LaporanAnggotaJenis array{
 *     jenis: string,
 *     label: string,
 *     aktif: int,
 *     total: int
 * }
 * @phpstan-type LaporanDistribusiKoleksi array{
 *     jenis: string,
 *     label: string,
 *     jumlah_judul: int,
 *     total_eksemplar: int,
 *     total_tersedia: int
 * }
 * @phpstan-type LaporanBukuPopuler array{
 *     id_buku: int,
 *     judul: string,
 *     jenis_label: string,
 *     lokasi_rak: string,
 *     jumlah_transaksi: int,
 *     jumlah_buku_dipinjam: int
 * }
 * @phpstan-type LaporanTrenDigitalPoint array{
 *     kunci: string,
 *     label: string,
 *     baca: int,
 *     unduh: int,
 *     total: int
 * }
 * @phpstan-type LaporanTrenDigital array{
 *     total_judul_digital: int,
 *     total_baca: int,
 *     total_unduh: int,
 *     total_akses: int,
 *     pengguna_unik: int,
 *     seri: list<LaporanTrenDigitalPoint>
 * }
 * @phpstan-type LaporanDefinisiMetrik array{
 *     metrik: string,
 *     definisi: string
 * }
 * @phpstan-type LaporanPayload array{
 *     periode: PeriodeLaporan,
 *     periode_label: string,
 *     periode_mulai: string,
 *     periode_selesai: string,
 *     periode_rentang: string,
 *     dibuat_pada: string,
 *     ringkasan: LaporanRingkasan,
 *     anggota_aktif_per_jenis: list<LaporanAnggotaJenis>,
 *     distribusi_koleksi: list<LaporanDistribusiKoleksi>,
 *     buku_populer: list<LaporanBukuPopuler>,
 *     tren_digital: LaporanTrenDigital,
 *     definisi_metrik: list<LaporanDefinisiMetrik>
 * }
 */
final class LayananLaporanPerpustakaanService
{
    /**
     * @var array<string, string>
     */
    private const JENIS_ANGGOTA_LABELS = [
        'mahasiswa' => 'Mahasiswa',
        'dosen' => 'Dosen',
        'pegawai' => 'Pegawai',
    ];

    /**
     * @var array<int, string>
     */
    private const BULAN_SINGKAT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /**
     * @return PeriodeLaporan
     */
    public function normalisasiPeriode(?string $periode): string
    {
        return match ($periode) {
            'triwulan' => 'triwulan',
            'tahun' => 'tahun',
            default => 'bulan',
        };
    }

    /**
     * Satu sumber kebenaran metrik untuk dashboard, halaman laporan, PDF, dan XLSX.
     *
     * @return LaporanPayload
     */
    public function bangunLaporan(string $periode, ?CarbonImmutable $sekarang = null): array
    {
        $zonaWaktu = (string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta');
        $now = ($sekarang ?? CarbonImmutable::now($zonaWaktu))->setTimezone($zonaWaktu);
        $normalizedPeriode = $this->normalisasiPeriode($periode);

        $start = match ($normalizedPeriode) {
            'triwulan' => $now->subMonthsNoOverflow(3)->startOfDay(),
            'tahun' => $now->startOfYear(),
            default => $now->startOfMonth(),
        };
        $end = $now->endOfDay();

        $startDate = $start->toDateString();
        $endDate = $end->toDateString();

        $hasAnggota = Schema::hasTable('anggota');
        $hasKoleksi = Schema::hasTable('koleksi');
        $hasEksemplar = Schema::hasTable('eksemplar');
        $hasPeminjaman = Schema::hasTable('peminjaman');
        $hasDetail = Schema::hasTable('detail_peminjaman');
        $hasDenda = Schema::hasTable('denda');
        $hasAudit = Schema::hasTable('audit_log');

        $anggotaTotal = $hasAnggota ? DB::table('anggota')->count() : 0;
        $anggotaAktif = $hasAnggota ? DB::table('anggota')->where('status_aktif', true)->count() : 0;
        $koleksiTotal = $hasKoleksi ? DB::table('koleksi')->count() : 0;
        $eksemplarTotal = $hasEksemplar ? DB::table('eksemplar')->count() : 0;

        $peminjamanAktif = $hasPeminjaman
            ? DB::table('peminjaman')->whereIn('status', ['dipinjam', 'terlambat'])->count()
            : 0;
        $terlambatBukuBerjalan = $this->hitungBukuTerlambatBerjalan($now);

        $peminjamAktifPeriode = $hasPeminjaman
            ? DB::table('peminjaman')
                ->whereBetween('tanggal_pinjam', [$startDate, $endDate])
                ->distinct()
                ->count('id_anggota')
            : 0;

        $pinjamanTransaksi = 0;
        $pinjamanBuku = 0;
        $pengembalianTransaksi = 0;
        $pengembalianBuku = 0;
        $keterlambatanTransaksi = 0;
        $keterlambatanBuku = 0;

        if ($hasPeminjaman) {
            $pinjamanTransaksi = DB::table('peminjaman')
                ->whereBetween('tanggal_pinjam', [$startDate, $endDate])
                ->count();

            $pinjamanBuku = $hasDetail
                ? DB::table('detail_peminjaman')
                    ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                    ->whereBetween('peminjaman.tanggal_pinjam', [$startDate, $endDate])
                    ->count('detail_peminjaman.id_detail')
                : $pinjamanTransaksi;

            $pengembalianTransaksi = DB::table('peminjaman')
                ->whereNotNull('tanggal_kembali_aktual')
                ->whereBetween('tanggal_kembali_aktual', [$startDate, $endDate])
                ->count();

            $pengembalianBuku = $hasDetail
                ? DB::table('detail_peminjaman')
                    ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                    ->whereRaw(
                        'COALESCE(detail_peminjaman.tanggal_kembali_aktual, peminjaman.tanggal_kembali_aktual) BETWEEN ? AND ?',
                        [$startDate, $endDate],
                    )
                    ->count('detail_peminjaman.id_detail')
                : $pengembalianTransaksi;

            $keterlambatanTransaksi = DB::table('peminjaman')
                ->whereBetween('tanggal_pinjam', [$startDate, $endDate])
                ->where(fn (Builder $query) => $this->terapkanKriteriaTerlambatPeriode($query, $endDate))
                ->count();

            $keterlambatanBuku = $hasDetail
                ? DB::table('detail_peminjaman')
                    ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                    ->whereBetween('peminjaman.tanggal_pinjam', [$startDate, $endDate])
                    ->where(fn (Builder $query) => $this->terapkanKriteriaTerlambatPeriode($query, $endDate))
                    ->count('detail_peminjaman.id_detail')
                : $keterlambatanTransaksi;
        }

        $denda = $this->hitungRingkasanDenda($hasDenda, $startDate, $endDate);
        $anggotaPerJenis = $this->hitungAnggotaPerJenis($hasAnggota);
        $distribusiKoleksi = $this->hitungDistribusiKoleksi($hasKoleksi);
        $bukuPopuler = $this->hitungBukuPopuler($hasPeminjaman, $hasDetail, $hasKoleksi, $startDate, $endDate);
        $trenDigital = $this->hitungTrenDigital($hasKoleksi, $hasAudit, $normalizedPeriode, $start, $end);

        return [
            'periode' => $normalizedPeriode,
            'periode_label' => match ($normalizedPeriode) {
                'triwulan' => '3 bulan terakhir',
                'tahun' => 'Tahun ini',
                default => 'Bulan ini',
            },
            'periode_mulai' => $startDate,
            'periode_selesai' => $endDate,
            'periode_rentang' => $this->formatTanggalSingkat($start).' - '.$this->formatTanggalSingkat($end),
            'dibuat_pada' => $this->formatTanggalSingkat($now).', '.$now->format('H.i').' WIB',
            'ringkasan' => [
                'anggota_total' => $anggotaTotal,
                'anggota_aktif' => $anggotaAktif,
                'peminjam_aktif_periode' => $peminjamAktifPeriode,
                'koleksi_total' => $koleksiTotal,
                'eksemplar_total' => $eksemplarTotal,
                'peminjaman_aktif' => $peminjamanAktif,
                'terlambat_buku_berjalan' => $terlambatBukuBerjalan,
                'pinjaman_transaksi' => $pinjamanTransaksi,
                'pinjaman_buku' => $pinjamanBuku,
                'pengembalian_transaksi' => $pengembalianTransaksi,
                'pengembalian_buku' => $pengembalianBuku,
                'keterlambatan_transaksi' => $keterlambatanTransaksi,
                'keterlambatan_buku' => $keterlambatanBuku,
                'denda_lunas_nominal' => $denda['lunas_nominal'],
                'denda_lunas_transaksi' => $denda['lunas_transaksi'],
                'denda_lunas_tunai' => $denda['lunas_tunai'],
                'denda_lunas_transfer' => $denda['lunas_transfer'],
                'denda_belum_bayar_nominal' => $denda['belum_bayar_nominal'],
                'denda_belum_bayar_transaksi' => $denda['belum_bayar_transaksi'],
            ],
            'anggota_aktif_per_jenis' => $anggotaPerJenis,
            'distribusi_koleksi' => $distribusiKoleksi,
            'buku_populer' => $bukuPopuler,
            'tren_digital' => $trenDigital,
            'definisi_metrik' => $this->daftarDefinisiMetrik(),
        ];
    }

    /**
     * Jumlah buku (unit detail) yang masih dipinjam dan sudah melewati jatuh tempo per hari ini.
     */
    public function hitungBukuTerlambatBerjalan(?CarbonImmutable $sekarang = null): int
    {
        if (! Schema::hasTable('peminjaman')) {
            return 0;
        }

        $zonaWaktu = (string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta');
        $today = ($sekarang ?? CarbonImmutable::now($zonaWaktu))->setTimezone($zonaWaktu)->toDateString();

        if (Schema::hasTable('detail_peminjaman')) {
            return DB::table('detail_peminjaman')
                ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->whereIn('peminjaman.status', ['dipinjam', 'terlambat'])
                ->where('detail_peminjaman.status_detail', 'dipinjam')
                ->where(static function (Builder $query) use ($today): void {
                    $query->where('peminjaman.status', 'terlambat')
                        ->orWhere('peminjaman.tanggal_kembali_rencana', '<', $today);
                })
                ->count('detail_peminjaman.id_detail');
        }

        return DB::table('peminjaman')
            ->whereIn('status', ['dipinjam', 'terlambat'])
            ->where(static function (Builder $query) use ($today): void {
                $query->where('status', 'terlambat')
                    ->orWhere('tanggal_kembali_rencana', '<', $today);
            })
            ->count();
    }

    private function terapkanKriteriaTerlambatPeriode(Builder $query, string $today): void
    {
        $query->where(static function (Builder $sub) use ($today): void {
            $sub->whereIn('peminjaman.status', ['dipinjam', 'terlambat'])
                ->where(static function (Builder $active) use ($today): void {
                    $active->where('peminjaman.status', 'terlambat')
                        ->orWhere('peminjaman.tanggal_kembali_rencana', '<', $today);
                });
        })->orWhere(static function (Builder $returned): void {
            $returned->whereNotNull('peminjaman.tanggal_kembali_aktual')
                ->whereColumn('peminjaman.tanggal_kembali_aktual', '>', 'peminjaman.tanggal_kembali_rencana');
        });
    }

    /**
     * @return array{
     *     lunas_nominal: int,
     *     lunas_transaksi: int,
     *     lunas_tunai: int,
     *     lunas_transfer: int,
     *     belum_bayar_nominal: int,
     *     belum_bayar_transaksi: int
     * }
     */
    private function hitungRingkasanDenda(bool $hasDenda, string $startDate, string $endDate): array
    {
        if (! $hasDenda) {
            return [
                'lunas_nominal' => 0,
                'lunas_transaksi' => 0,
                'lunas_tunai' => 0,
                'lunas_transfer' => 0,
                'belum_bayar_nominal' => 0,
                'belum_bayar_transaksi' => 0,
            ];
        }

        $lunasRows = DB::table('denda')
            ->where('status_pembayaran', 'lunas')
            ->whereNotNull('tanggal_bayar')
            ->whereBetween('tanggal_bayar', [$startDate, $endDate])
            ->groupBy('metode_pembayaran')
            ->select([
                'metode_pembayaran',
                DB::raw('COUNT(*) AS total_transaksi'),
                DB::raw('COALESCE(SUM(nominal_denda), 0) AS total_nominal'),
            ])
            ->get();

        $lunasNominal = 0;
        $lunasTransaksi = 0;
        $lunasTunai = 0;
        $lunasTransfer = 0;

        foreach ($lunasRows as $row) {
            $nominal = (int) round((float) $row->total_nominal);
            $jumlah = (int) $row->total_transaksi;
            $metode = $row->metode_pembayaran !== null ? (string) $row->metode_pembayaran : '';

            $lunasNominal += $nominal;
            $lunasTransaksi += $jumlah;

            if ($metode === 'tunai') {
                $lunasTunai += $nominal;
            } elseif ($metode === 'transfer') {
                $lunasTransfer += $nominal;
            }
        }

        $tunggakan = DB::table('denda')
            ->where('status_pembayaran', 'belum_bayar')
            ->selectRaw('COUNT(*) AS total_transaksi, COALESCE(SUM(nominal_denda), 0) AS total_nominal')
            ->first();

        return [
            'lunas_nominal' => $lunasNominal,
            'lunas_transaksi' => $lunasTransaksi,
            'lunas_tunai' => $lunasTunai,
            'lunas_transfer' => $lunasTransfer,
            'belum_bayar_nominal' => (int) round((float) ($tunggakan->total_nominal ?? 0)),
            'belum_bayar_transaksi' => (int) ($tunggakan->total_transaksi ?? 0),
        ];
    }

    /**
     * @return list<LaporanAnggotaJenis>
     */
    private function hitungAnggotaPerJenis(bool $hasAnggota): array
    {
        if (! $hasAnggota) {
            return [];
        }

        $rows = DB::table('anggota')
            ->groupBy('jenis_anggota')
            ->select([
                'jenis_anggota',
                DB::raw('COUNT(*) AS total'),
                DB::raw('SUM(CASE WHEN status_aktif = 1 THEN 1 ELSE 0 END) AS aktif'),
            ])
            ->get();

        /** @var array<string, array{aktif: int, total: int}> $map */
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->jenis_anggota] = [
                'aktif' => (int) ($row->aktif ?? 0),
                'total' => (int) ($row->total ?? 0),
            ];
        }

        $result = [];
        foreach (self::JENIS_ANGGOTA_LABELS as $jenis => $label) {
            $result[] = [
                'jenis' => $jenis,
                'label' => $label,
                'aktif' => $map[$jenis]['aktif'] ?? 0,
                'total' => $map[$jenis]['total'] ?? 0,
            ];
        }

        return $result;
    }

    /**
     * @return list<LaporanDistribusiKoleksi>
     */
    private function hitungDistribusiKoleksi(bool $hasKoleksi): array
    {
        if (! $hasKoleksi) {
            return [];
        }

        $distRows = DB::table('koleksi')
            ->groupBy('jenis_koleksi')
            ->orderBy('jenis_koleksi')
            ->select([
                'jenis_koleksi',
                DB::raw('COUNT(*) AS jumlah_judul'),
                DB::raw('COALESCE(SUM(jumlah_eksemplar), 0) AS total_eksemplar'),
                DB::raw('COALESCE(SUM(tersedia), 0) AS total_tersedia'),
            ])
            ->get();

        return array_values($distRows->map(static fn (object $row): array => [
            'jenis' => (string) $row->jenis_koleksi,
            'label' => Koleksi::JENIS_LABELS[(string) $row->jenis_koleksi] ?? (string) $row->jenis_koleksi,
            'jumlah_judul' => (int) $row->jumlah_judul,
            'total_eksemplar' => (int) ($row->total_eksemplar ?? 0),
            'total_tersedia' => (int) ($row->total_tersedia ?? 0),
        ])->all());
    }

    /**
     * @return list<LaporanBukuPopuler>
     */
    private function hitungBukuPopuler(
        bool $hasPeminjaman,
        bool $hasDetail,
        bool $hasKoleksi,
        string $startDate,
        string $endDate,
    ): array {
        if (! $hasPeminjaman || ! $hasDetail || ! $hasKoleksi) {
            return [];
        }

        $rows = DB::table('detail_peminjaman')
            ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
            ->join('koleksi', 'detail_peminjaman.id_buku', '=', 'koleksi.id_buku')
            ->whereBetween('peminjaman.tanggal_pinjam', [$startDate, $endDate])
            ->groupBy('koleksi.id_buku', 'koleksi.judul', 'koleksi.jenis_koleksi', 'koleksi.lokasi_rak')
            ->select([
                'koleksi.id_buku',
                'koleksi.judul',
                'koleksi.jenis_koleksi',
                'koleksi.lokasi_rak',
                DB::raw('COUNT(DISTINCT peminjaman.id_transaksi) AS jumlah_transaksi'),
                DB::raw('COUNT(detail_peminjaman.id_detail) AS jumlah_buku_dipinjam'),
            ])
            ->orderByDesc('jumlah_buku_dipinjam')
            ->orderByDesc('jumlah_transaksi')
            ->orderBy('koleksi.id_buku')
            ->limit(10)
            ->get();

        return array_values($rows->map(static fn (object $row): array => [
            'id_buku' => (int) $row->id_buku,
            'judul' => (string) $row->judul,
            'jenis_label' => Koleksi::JENIS_LABELS[(string) $row->jenis_koleksi] ?? (string) $row->jenis_koleksi,
            'lokasi_rak' => $row->lokasi_rak !== null ? (string) $row->lokasi_rak : 'Digital',
            'jumlah_transaksi' => (int) $row->jumlah_transaksi,
            'jumlah_buku_dipinjam' => (int) $row->jumlah_buku_dipinjam,
        ])->all());
    }

    /**
     * @param  PeriodeLaporan  $periode
     * @return LaporanTrenDigital
     */
    private function hitungTrenDigital(
        bool $hasKoleksi,
        bool $hasAudit,
        string $periode,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): array {
        $totalJudulDigital = $hasKoleksi
            ? DB::table('koleksi')->where('jenis_koleksi', 'buku_digital')->count()
            : 0;

        if (! $hasAudit) {
            return [
                'total_judul_digital' => $totalJudulDigital,
                'total_baca' => 0,
                'total_unduh' => 0,
                'total_akses' => 0,
                'pengguna_unik' => 0,
                'seri' => [],
            ];
        }

        $startDateTime = $start->startOfDay();
        $endDateTime = $end->endOfDay();

        $summaryRows = DB::table('audit_log')
            ->whereIn('aksi', ['baca_digital', 'unduh_digital'])
            ->whereBetween('timestamp', [$startDateTime, $endDateTime])
            ->groupBy('aksi')
            ->select(['aksi', DB::raw('COUNT(*) AS total')])
            ->get();

        $totalBaca = 0;
        $totalUnduh = 0;
        foreach ($summaryRows as $row) {
            if ((string) $row->aksi === 'baca_digital') {
                $totalBaca += (int) $row->total;
            } elseif ((string) $row->aksi === 'unduh_digital') {
                $totalUnduh += (int) $row->total;
            }
        }

        $penggunaUnik = DB::table('audit_log')
            ->whereIn('aksi', ['baca_digital', 'unduh_digital'])
            ->whereBetween('timestamp', [$startDateTime, $endDateTime])
            ->whereNotNull('id_anggota')
            ->distinct()
            ->count('id_anggota');

        $bucketExpr = $periode === 'bulan'
            ? 'DATE(timestamp)'
            : "DATE_FORMAT(timestamp, '%Y-%m')";

        $seriesRows = DB::table('audit_log')
            ->whereIn('aksi', ['baca_digital', 'unduh_digital'])
            ->whereBetween('timestamp', [$startDateTime, $endDateTime])
            ->selectRaw("{$bucketExpr} AS bucket, aksi, COUNT(*) AS total")
            ->groupBy(DB::raw($bucketExpr), 'aksi')
            ->orderBy('bucket')
            ->get();

        /** @var array<string, array{baca: int, unduh: int}> $buckets */
        $buckets = [];
        foreach ($seriesRows as $row) {
            $key = (string) $row->bucket;
            if (! isset($buckets[$key])) {
                $buckets[$key] = ['baca' => 0, 'unduh' => 0];
            }
            if ((string) $row->aksi === 'baca_digital') {
                $buckets[$key]['baca'] += (int) $row->total;
            } elseif ((string) $row->aksi === 'unduh_digital') {
                $buckets[$key]['unduh'] += (int) $row->total;
            }
        }

        $seri = [];
        foreach ($buckets as $key => $counts) {
            $seri[] = [
                'kunci' => $key,
                'label' => $this->formatLabelBucketDigital($key, $periode),
                'baca' => $counts['baca'],
                'unduh' => $counts['unduh'],
                'total' => $counts['baca'] + $counts['unduh'],
            ];
        }

        return [
            'total_judul_digital' => $totalJudulDigital,
            'total_baca' => $totalBaca,
            'total_unduh' => $totalUnduh,
            'total_akses' => $totalBaca + $totalUnduh,
            'pengguna_unik' => $penggunaUnik,
            'seri' => $seri,
        ];
    }

    private function formatLabelBucketDigital(string $bucket, string $periode): string
    {
        if ($periode === 'bulan') {
            $dt = CarbonImmutable::createFromFormat('Y-m-d', $bucket);
            if ($dt instanceof CarbonImmutable) {
                $bulan = self::BULAN_SINGKAT[(int) $dt->month] ?? $dt->format('M');

                return $dt->day.' '.$bulan;
            }

            return $bucket;
        }

        $dt = CarbonImmutable::createFromFormat('Y-m-d', $bucket.'-01');
        if ($dt instanceof CarbonImmutable) {
            $bulan = self::BULAN_SINGKAT[(int) $dt->month] ?? $dt->format('M');

            return $bulan.' '.$dt->year;
        }

        return $bucket;
    }

    private function formatTanggalSingkat(CarbonImmutable $date): string
    {
        $bulan = self::BULAN_SINGKAT[(int) $date->month] ?? $date->format('M');

        return $date->day.' '.$bulan.' '.$date->year;
    }

    /**
     * @return list<LaporanDefinisiMetrik>
     */
    private function daftarDefinisiMetrik(): array
    {
        return [
            [
                'metrik' => 'Transaksi vs Buku',
                'definisi' => 'Satu transaksi peminjaman dapat memuat lebih dari satu judul/buku pada tabel detail_peminjaman. Keduanya ditampilkan terpisah agar tidak terjadi pencampuran satuan.',
            ],
            [
                'metrik' => 'Peminjam aktif periode',
                'definisi' => 'Jumlah anggota unik (DISTINCT id_anggota) yang memiliki minimal satu transaksi dengan tanggal_pinjam berada pada rentang periode aktif.',
            ],
            [
                'metrik' => 'Keterlambatan periode',
                'definisi' => 'Transaksi yang dimulai pada periode aktif dan saat ini masih berstatus dipinjam/terlambat melewati jatuh tempo, atau dikembalikan melewati tanggal_kembali_rencana.',
            ],
            [
                'metrik' => 'Denda diterima (lunas)',
                'definisi' => 'Total nominal denda berstatus lunas yang difilter berdasarkan denda.tanggal_bayar pada periode aktif (termasuk pelunasan atas pinjaman dari periode sebelumnya).',
            ],
            [
                'metrik' => 'Tunggakan denda berjalan',
                'definisi' => 'Total seluruh tagihan denda berstatus belum_bayar saat laporan dibuat, tidak terbatas pada tanggal pinjam periode terpilih.',
            ],
            [
                'metrik' => 'Tren koleksi digital',
                'definisi' => 'Dihitung dari catatan audit_log untuk aksi baca_digital dan unduh_digital dalam periode aktif tanpa menampilkan jalur berkas fisik server.',
            ],
        ];
    }
}
