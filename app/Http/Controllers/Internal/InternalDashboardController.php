<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Anggota;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class InternalDashboardController extends Controller
{
    /**
     * @var array<string, string>
     */
    private const JENIS_LABELS = [
        'buku_komputer' => 'Buku Komputer',
        'buku_umum' => 'Buku Umum',
        'referensi' => 'Referensi',
        'jurnal' => 'Jurnal',
        'majalah' => 'Majalah',
        'buku_digital' => 'Buku Digital',
    ];

    /**
     * @var array<int, string>
     */
    private const BULAN_ID = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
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

    public function index(Request $request): Response
    {
        $internal = $request->user('web');
        abort_unless($internal instanceof Anggota && $internal->isAktif() && $internal->isInternal(), 403);

        $validated = $request->validate([
            'periode' => ['nullable', 'string', 'in:bulan,triwulan,tahun'],
            'hari' => ['nullable', 'integer', 'in:7,30'],
        ]);

        $periode = (string) ($validated['periode'] ?? 'bulan');
        $hari = isset($validated['hari']) ? (int) $validated['hari'] : 7;
        $hari = $hari === 30 ? 30 : 7;

        $now = Carbon::now('Asia/Jakarta');
        $today = $now->toDateString();
        $startDate = $this->periodStartDate($periode, $now);

        $hasAnggota = Schema::hasTable('anggota');
        $hasKoleksi = Schema::hasTable('koleksi');
        $hasEksemplar = Schema::hasTable('eksemplar');
        $hasPeminjaman = Schema::hasTable('peminjaman');
        $hasDetail = Schema::hasTable('detail_peminjaman');
        $hasDenda = Schema::hasTable('denda');

        $anggotaTotal = $hasAnggota ? DB::table('anggota')->count() : 0;
        $anggotaAktif = $hasAnggota ? DB::table('anggota')->where('status_aktif', true)->count() : 0;
        $koleksiTotal = $hasKoleksi ? DB::table('koleksi')->count() : 0;
        $eksemplarTotal = $hasEksemplar ? DB::table('eksemplar')->count() : 0;
        $peminjamanAktifCount = $hasPeminjaman
            ? DB::table('peminjaman')->whereIn('status', ['dipinjam', 'terlambat'])->count()
            : 0;
        $terlambatCount = $this->countTerlambatBooks($hasPeminjaman, $hasDetail);

        $ketersediaanBuku = $this->buildKetersediaanBuku($hasEksemplar, $hasKoleksi, $eksemplarTotal);

        $sirkulasiHariIni = [
            'total' => 0,
            'pinjam' => 0,
            'kembali' => 0,
        ];
        $kembaliTepatWaktu = [];
        $aktivitasSirkulasi = [
            'hari' => $hari,
            'satuan' => 'unit buku',
            'total_unit' => 0,
            'total_pinjam' => 0,
            'total_kembali' => 0,
            'points' => [],
        ];
        $transaksiTerkini = [];
        $distribusiKoleksi = [];
        $koleksiRingkas = [];
        $pinjamanPeriode = 0;
        $keterlambatanPeriode = 0;
        $dendaLunasPeriode = 0;

        if ($internal->isPetugas()) {
            if ($hasPeminjaman) {
                $pinjamHariIni = DB::table('peminjaman')
                    ->whereDate('tanggal_pinjam', $today)
                    ->count();
                $kembaliHariIni = DB::table('peminjaman')
                    ->whereDate('tanggal_kembali_aktual', $today)
                    ->count();

                $sirkulasiHariIni = [
                    'total' => $pinjamHariIni + $kembaliHariIni,
                    'pinjam' => $pinjamHariIni,
                    'kembali' => $kembaliHariIni,
                ];
            }

            $kembaliTepatWaktu = $this->buildKembaliTepatWaktu($hasPeminjaman, $now);
            $aktivitasSirkulasi = $this->buildAktivitasSirkulasi($hasPeminjaman, $hasDetail, $hari, $now);
            $transaksiTerkini = $this->buildTransaksiTerkini($hasPeminjaman, $hasDetail, $hasAnggota, $hasKoleksi);
        } else {
            if ($hasPeminjaman) {
                $pinjamanPeriode = DB::table('peminjaman')
                    ->where('tanggal_pinjam', '>=', $startDate->toDateString())
                    ->count();
                $keterlambatanPeriode = DB::table('peminjaman')
                    ->where('tanggal_pinjam', '>=', $startDate->toDateString())
                    ->where('status', 'terlambat')
                    ->count();
            }

            if ($hasDenda) {
                $dendaLunasPeriode = (int) DB::table('denda')
                    ->where('status_pembayaran', 'lunas')
                    ->where('tanggal_bayar', '>=', $startDate->toDateString())
                    ->sum('nominal_denda');
            }

            if ($hasKoleksi) {
                $distRows = DB::table('koleksi')
                    ->groupBy('jenis_koleksi')
                    ->select([
                        'jenis_koleksi',
                        DB::raw('COUNT(*) AS jumlah_judul'),
                        DB::raw('SUM(jumlah_eksemplar) AS total_eksemplar'),
                        DB::raw('SUM(tersedia) AS total_tersedia'),
                    ])
                    ->get();

                $distribusiKoleksi = array_values($distRows->map(static fn (object $row): array => [
                    'jenis' => (string) $row->jenis_koleksi,
                    'label' => self::JENIS_LABELS[(string) $row->jenis_koleksi] ?? (string) $row->jenis_koleksi,
                    'jumlah_judul' => (int) $row->jumlah_judul,
                    'total_eksemplar' => (int) ($row->total_eksemplar ?? 0),
                    'total_tersedia' => (int) ($row->total_tersedia ?? 0),
                ])->all());

                $koleksiQuery = DB::table('koleksi')
                    ->orderByDesc('jumlah_eksemplar')
                    ->limit(8)
                    ->select(['id_buku', 'judul', 'jenis_koleksi', 'lokasi_rak', 'jumlah_eksemplar', 'tersedia']);

                $borrowCounts = [];
                if ($hasDetail) {
                    $counts = DB::table('detail_peminjaman')
                        ->groupBy('id_buku')
                        ->select(['id_buku', DB::raw('COUNT(*) AS total_pinjam')])
                        ->get();
                    foreach ($counts as $c) {
                        $borrowCounts[(int) $c->id_buku] = (int) $c->total_pinjam;
                    }
                }

                $koleksiRingkas = array_values($koleksiQuery->get()->map(static fn (object $row): array => [
                    'id_buku' => (int) $row->id_buku,
                    'judul' => (string) $row->judul,
                    'jenis_label' => self::JENIS_LABELS[(string) $row->jenis_koleksi] ?? (string) $row->jenis_koleksi,
                    'lokasi_rak' => $row->lokasi_rak !== null ? (string) $row->lokasi_rak : 'Digital',
                    'jumlah_eksemplar' => (int) $row->jumlah_eksemplar,
                    'tersedia' => (int) $row->tersedia,
                    'total_pinjam' => $borrowCounts[(int) $row->id_buku] ?? 0,
                ])->all());
            }
        }

        return Inertia::render('internal/dashboard', [
            'periode' => $periode,
            'hari' => $hari,
            'ringkasan' => [
                'anggota_total' => $anggotaTotal,
                'anggota_aktif' => $anggotaAktif,
                'koleksi_total' => $koleksiTotal,
                'eksemplar_total' => $eksemplarTotal,
                'peminjaman_aktif' => $peminjamanAktifCount,
                'terlambat_count' => $terlambatCount,
                'pinjaman_periode' => $pinjamanPeriode,
                'keterlambatan_periode' => $keterlambatanPeriode,
                'denda_lunas_periode' => $dendaLunasPeriode,
            ],
            'sirkulasiHariIni' => $sirkulasiHariIni,
            'ketersediaanBuku' => $ketersediaanBuku,
            'kembaliTepatWaktu' => $kembaliTepatWaktu,
            'aktivitasSirkulasi' => $aktivitasSirkulasi,
            'transaksiTerkini' => $transaksiTerkini,
            'distribusiKoleksi' => $distribusiKoleksi,
            'koleksiRingkas' => $koleksiRingkas,
        ]);
    }

    private function periodStartDate(string $periode, Carbon $now): Carbon
    {
        return match ($periode) {
            'triwulan' => $now->copy()->subMonths(3)->startOfDay(),
            'tahun' => $now->copy()->startOfYear(),
            default => $now->copy()->startOfMonth(),
        };
    }

    private function countTerlambatBooks(bool $hasPeminjaman, bool $hasDetail): int
    {
        if (! $hasPeminjaman) {
            return 0;
        }

        if ($hasDetail) {
            return DB::table('detail_peminjaman')
                ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->where('peminjaman.status', 'terlambat')
                ->where('detail_peminjaman.status_detail', 'dipinjam')
                ->count();
        }

        return DB::table('peminjaman')->where('status', 'terlambat')->count();
    }

    /**
     * @return array{mode: string, total: int, segments: list<array{key: string, label: string, count: int, color: string}>}
     */
    private function buildKetersediaanBuku(bool $hasEksemplar, bool $hasKoleksi, int $eksemplarTotal): array
    {
        if ($hasEksemplar && $eksemplarTotal > 0) {
            $counts = DB::table('eksemplar')
                ->groupBy('status')
                ->select(['status', DB::raw('COUNT(*) AS total')])
                ->get();

            $tersedia = 0;
            $dipinjam = 0;
            $perbaikan = 0;

            foreach ($counts as $row) {
                $status = (string) $row->status;
                $total = (int) $row->total;
                if ($status === 'tersedia') {
                    $tersedia += $total;
                } elseif ($status === 'dipinjam') {
                    $dipinjam += $total;
                } else {
                    $perbaikan += $total;
                }
            }

            return [
                'mode' => 'eksemplar',
                'total' => $tersedia + $dipinjam + $perbaikan,
                'segments' => [
                    [
                        'key' => 'tersedia',
                        'label' => 'Tersedia',
                        'count' => $tersedia,
                        'color' => '#005B56',
                    ],
                    [
                        'key' => 'dipinjam',
                        'label' => 'Dipinjam',
                        'count' => $dipinjam,
                        'color' => '#FAC955',
                    ],
                    [
                        'key' => 'perbaikan',
                        'label' => 'Perbaikan',
                        'count' => $perbaikan,
                        'color' => '#FC896F',
                    ],
                ],
            ];
        }

        if ($hasKoleksi) {
            $agg = DB::table('koleksi')
                ->selectRaw('COALESCE(SUM(jumlah_eksemplar), 0) AS total_eksemplar, COALESCE(SUM(tersedia), 0) AS total_tersedia')
                ->first();

            $totalEksemplar = (int) ($agg->total_eksemplar ?? 0);
            $tersedia = (int) ($agg->total_tersedia ?? 0);
            $tidakTersedia = max(0, $totalEksemplar - $tersedia);

            return [
                'mode' => 'koleksi',
                'total' => $tersedia + $tidakTersedia,
                'segments' => [
                    [
                        'key' => 'tersedia',
                        'label' => 'Tersedia',
                        'count' => $tersedia,
                        'color' => '#005B56',
                    ],
                    [
                        'key' => 'tidak_tersedia',
                        'label' => 'Tidak tersedia',
                        'count' => $tidakTersedia,
                        'color' => '#FAC955',
                    ],
                ],
            ];
        }

        return [
            'mode' => 'koleksi',
            'total' => 0,
            'segments' => [
                [
                    'key' => 'tersedia',
                    'label' => 'Tersedia',
                    'count' => 0,
                    'color' => '#005B56',
                ],
                [
                    'key' => 'tidak_tersedia',
                    'label' => 'Tidak tersedia',
                    'count' => 0,
                    'color' => '#FAC955',
                ],
            ],
        ];
    }

    /**
     * @return list<array{bulan: string, persen: int|null, tepat_waktu: int, total_kembali: int}>
     */
    private function buildKembaliTepatWaktu(bool $hasPeminjaman, Carbon $now): array
    {
        $items = [];

        for ($offset = 2; $offset >= 0; $offset--) {
            $month = $now->copy()->startOfMonth()->subMonths($offset);
            $monthLabel = self::BULAN_ID[(int) $month->month] ?? $month->format('M');
            $monthStart = $month->copy()->startOfMonth()->toDateString();
            $monthEnd = $month->copy()->endOfMonth()->toDateString();

            $totalKembali = 0;
            $tepatWaktu = 0;

            if ($hasPeminjaman) {
                $totalKembali = DB::table('peminjaman')
                    ->whereNotNull('tanggal_kembali_aktual')
                    ->whereBetween('tanggal_kembali_aktual', [$monthStart, $monthEnd])
                    ->count();

                if ($totalKembali > 0) {
                    $tepatWaktu = DB::table('peminjaman')
                        ->whereNotNull('tanggal_kembali_aktual')
                        ->whereBetween('tanggal_kembali_aktual', [$monthStart, $monthEnd])
                        ->whereColumn('tanggal_kembali_aktual', '<=', 'tanggal_kembali_rencana')
                        ->count();
                }
            }

            $items[] = [
                'bulan' => $monthLabel,
                'persen' => $totalKembali > 0 ? (int) round(($tepatWaktu / $totalKembali) * 100) : null,
                'tepat_waktu' => $tepatWaktu,
                'total_kembali' => $totalKembali,
            ];
        }

        return $items;
    }

    /**
     * @return array{hari: int, satuan: string, total_unit: int, total_pinjam: int, total_kembali: int, points: list<array{tanggal: string, label: string, pinjam: int, kembali: int}>}
     */
    private function buildAktivitasSirkulasi(
        bool $hasPeminjaman,
        bool $hasDetail,
        int $hari,
        Carbon $now,
    ): array {
        $start = $now->copy()->startOfDay()->subDays($hari - 1);
        $end = $now->copy()->endOfDay();

        /** @var array<string, int> $pinjamByDate */
        $pinjamByDate = [];
        /** @var array<string, int> $kembaliByDate */
        $kembaliByDate = [];

        if ($hasPeminjaman && $hasDetail) {
            $pinjamRows = DB::table('detail_peminjaman')
                ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->whereBetween('peminjaman.tanggal_pinjam', [$start->toDateString(), $end->toDateString()])
                ->groupBy('peminjaman.tanggal_pinjam')
                ->select([
                    'peminjaman.tanggal_pinjam as tanggal',
                    DB::raw('COUNT(detail_peminjaman.id_detail) as total'),
                ])
                ->get();

            foreach ($pinjamRows as $row) {
                $key = substr((string) $row->tanggal, 0, 10);
                $pinjamByDate[$key] = ($pinjamByDate[$key] ?? 0) + (int) $row->total;
            }

            $kembaliRows = DB::table('detail_peminjaman')
                ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->selectRaw('COALESCE(detail_peminjaman.tanggal_kembali_aktual, peminjaman.tanggal_kembali_aktual) as tanggal, COUNT(detail_peminjaman.id_detail) as total')
                ->whereRaw('COALESCE(detail_peminjaman.tanggal_kembali_aktual, peminjaman.tanggal_kembali_aktual) BETWEEN ? AND ?', [
                    $start->toDateString(),
                    $end->toDateString(),
                ])
                ->groupBy(DB::raw('COALESCE(detail_peminjaman.tanggal_kembali_aktual, peminjaman.tanggal_kembali_aktual)'))
                ->get();

            foreach ($kembaliRows as $row) {
                $key = substr((string) $row->tanggal, 0, 10);
                $kembaliByDate[$key] = ($kembaliByDate[$key] ?? 0) + (int) $row->total;
            }
        } elseif ($hasPeminjaman) {
            $pinjamRows = DB::table('peminjaman')
                ->whereBetween('tanggal_pinjam', [$start->toDateString(), $end->toDateString()])
                ->groupBy('tanggal_pinjam')
                ->select(['tanggal_pinjam as tanggal', DB::raw('COUNT(*) as total')])
                ->get();

            foreach ($pinjamRows as $row) {
                $key = substr((string) $row->tanggal, 0, 10);
                $pinjamByDate[$key] = ($pinjamByDate[$key] ?? 0) + (int) $row->total;
            }

            $kembaliRows = DB::table('peminjaman')
                ->whereNotNull('tanggal_kembali_aktual')
                ->whereBetween('tanggal_kembali_aktual', [$start->toDateString(), $end->toDateString()])
                ->groupBy('tanggal_kembali_aktual')
                ->select(['tanggal_kembali_aktual as tanggal', DB::raw('COUNT(*) as total')])
                ->get();

            foreach ($kembaliRows as $row) {
                $key = substr((string) $row->tanggal, 0, 10);
                $kembaliByDate[$key] = ($kembaliByDate[$key] ?? 0) + (int) $row->total;
            }
        }

        $points = [];
        $totalPinjam = 0;
        $totalKembali = 0;

        for ($i = 0; $i < $hari; $i++) {
            $day = $start->copy()->addDays($i);
            $dateKey = $day->toDateString();
            $pinjam = $pinjamByDate[$dateKey] ?? 0;
            $kembali = $kembaliByDate[$dateKey] ?? 0;
            $totalPinjam += $pinjam;
            $totalKembali += $kembali;

            $shortMonth = self::BULAN_SINGKAT[(int) $day->month] ?? $day->format('M');

            $points[] = [
                'tanggal' => $dateKey,
                'label' => $day->day.' '.$shortMonth,
                'pinjam' => $pinjam,
                'kembali' => $kembali,
            ];
        }

        return [
            'hari' => $hari,
            'satuan' => 'unit buku',
            'total_unit' => $totalPinjam + $totalKembali,
            'total_pinjam' => $totalPinjam,
            'total_kembali' => $totalKembali,
            'points' => $points,
        ];
    }

    /**
     * @return list<array{id_detail: int, id_transaksi: string, id_anggota: string, nama_lengkap: string, judul_buku: string, aktivitas: string, waktu: string}>
     */
    private function buildTransaksiTerkini(
        bool $hasPeminjaman,
        bool $hasDetail,
        bool $hasAnggota,
        bool $hasKoleksi,
    ): array {
        if (! $hasPeminjaman || ! $hasDetail || ! $hasAnggota || ! $hasKoleksi) {
            return [];
        }

        $rows = DB::table('detail_peminjaman')
            ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
            ->join('anggota', 'peminjaman.id_anggota', '=', 'anggota.id_anggota')
            ->join('koleksi', 'detail_peminjaman.id_buku', '=', 'koleksi.id_buku')
            ->orderByDesc('peminjaman.created_at')
            ->orderByDesc('detail_peminjaman.id_detail')
            ->limit(5)
            ->select([
                'detail_peminjaman.id_detail',
                'detail_peminjaman.id_transaksi',
                'detail_peminjaman.status_detail',
                'detail_peminjaman.tanggal_kembali_aktual as detail_kembali',
                'peminjaman.id_anggota',
                'peminjaman.status as status_transaksi',
                'peminjaman.tanggal_pinjam',
                'peminjaman.tanggal_kembali_aktual as induk_kembali',
                'peminjaman.created_at',
                'anggota.nama_lengkap',
                'koleksi.judul',
            ])
            ->get();

        return array_values($rows->map(static function (object $row): array {
            $isReturned = $row->status_detail === 'dikembalikan'
                || $row->detail_kembali !== null
                || $row->status_transaksi === 'dikembalikan';

            $waktu = '—';
            if ($row->created_at !== null) {
                $waktu = Carbon::parse((string) $row->created_at)
                    ->setTimezone('Asia/Jakarta')
                    ->format('H.i');
            } elseif ($row->tanggal_pinjam !== null) {
                $waktu = substr((string) $row->tanggal_pinjam, 0, 10);
            }

            return [
                'id_detail' => (int) $row->id_detail,
                'id_transaksi' => (string) $row->id_transaksi,
                'id_anggota' => (string) $row->id_anggota,
                'nama_lengkap' => (string) $row->nama_lengkap,
                'judul_buku' => (string) $row->judul,
                'aktivitas' => $isReturned ? 'pengembalian' : 'peminjaman',
                'waktu' => $waktu,
            ];
        })->all());
    }
}
