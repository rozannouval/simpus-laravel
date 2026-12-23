<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\Koleksi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * @var list<array{value: string, label: string}>
     */
    private const KATEGORI_FILTER = [
        ['value' => 'buku_komputer', 'label' => 'Komputer'],
        ['value' => 'buku_umum', 'label' => 'Umum'],
        ['value' => 'referensi', 'label' => 'Referensi'],
        ['value' => 'jurnal', 'label' => 'Jurnal'],
        ['value' => 'majalah', 'label' => 'Majalah'],
        ['value' => 'buku_digital', 'label' => 'Digital'],
    ];

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user('web');
        if ($user instanceof Anggota && ! $user->bolehMeminjam()) {
            return $user->isInternal()
                ? redirect()->route('internal.dashboard')
                : abort(403, 'Akun pegawai belum memiliki hak peminjaman.');
        }

        $idAnggota = $user instanceof Anggota ? $user->id_anggota : null;

        $isDemoCatalog = false;
        $allKoleksi = $this->loadCatalog($isDemoCatalog);

        $isPreviewLoans = false;
        $pinjamanAktif = $this->loadActiveLoans($idAnggota, $allKoleksi, $isPreviewLoans);

        $terlambatCount = 0;
        $jatuhTempoDekatCount = 0;
        foreach ($pinjamanAktif as $loan) {
            if ($loan['sisa_hari'] < 0) {
                $terlambatCount++;
            } elseif ($loan['sisa_hari'] <= 2) {
                $jatuhTempoDekatCount++;
            }
        }

        $dendaBelumBayar = 0;
        if ($idAnggota !== null && Schema::hasTable('peminjaman') && Schema::hasTable('denda')) {
            $dendaBelumBayar = (int) DB::table('denda')
                ->join('peminjaman', 'denda.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->where('peminjaman.id_anggota', $idAnggota)
                ->where('denda.status_pembayaran', 'belum_bayar')
                ->where('denda.nominal_denda', '>', 0)
                ->sum('denda.nominal_denda');
        }

        $antreanAktifCount = 0;
        if ($idAnggota !== null && Schema::hasTable('waiting_list')) {
            $antreanAktifCount = DB::table('waiting_list')
                ->where('id_anggota', $idAnggota)
                ->whereIn('status', ['menunggu', 'tersedia'])
                ->count();
        }

        $perluTindakanPesan = null;
        if ($terlambatCount > 0) {
            $perluTindakanPesan = $terlambatCount.' buku melewati tanggal kembali. Segera kembalikan ke meja layanan.';
        } elseif ($dendaBelumBayar > 0) {
            $formatted = number_format($dendaBelumBayar, 0, ',', '.');
            $perluTindakanPesan = 'Terdapat tunggakan denda Rp'.$formatted.' yang perlu diselesaikan di meja layanan.';
        } elseif ($jatuhTempoDekatCount > 0) {
            $perluTindakanPesan = $pinjamanAktif[0]['judul'].' jatuh tempo dalam waktu dekat ('.$pinjamanAktif[0]['kembali_label'].').';
        }

        $countsByJenis = [];
        foreach ($allKoleksi as $item) {
            $jenis = $item['jenis_koleksi'];
            $countsByJenis[$jenis] = ($countsByJenis[$jenis] ?? 0) + 1;
        }

        $kategoriRingkasan = array_values(array_filter(
            array_map(
                static fn (array $meta): array => [
                    'value' => $meta['value'],
                    'label' => $meta['label'],
                    'jumlah' => $countsByJenis[$meta['value']] ?? 0,
                ],
                self::KATEGORI_FILTER,
            ),
            static fn (array $item): bool => $item['jumlah'] > 0,
        ));

        return Inertia::render('dashboard', [
            'pinjamanAktif' => $pinjamanAktif,
            'koleksiTerbaru' => array_slice($allKoleksi, 0, 5),
            'kategoriRingkasan' => $kategoriRingkasan,
            'ringkasan' => [
                'pinjaman_aktif_count' => count($pinjamanAktif),
                'terlambat_count' => $terlambatCount,
                'denda_belum_bayar' => $dendaBelumBayar,
                'antrean_aktif_count' => $antreanAktifCount,
                'perlu_tindakan_pesan' => $perluTindakanPesan,
                'is_demo_env' => $isPreviewLoans || $isDemoCatalog,
            ],
        ]);
    }

    /**
     * @var array<int, string>
     */
    private const BULAN_ID = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    private function formatDueLabel(Carbon $dueDate, int $diffDays): string
    {
        $shortDate = $dueDate->day.' '.(self::BULAN_ID[$dueDate->month] ?? $dueDate->format('M'));

        if ($diffDays < 0) {
            return 'Kembali '.$shortDate.' · Terlambat '.abs($diffDays).' hari';
        }

        if ($diffDays === 0) {
            return 'Kembali '.$shortDate.' · Hari ini';
        }

        return 'Kembali '.$shortDate.' · '.$diffDays.' hari lagi';
    }

    /**
     * @return list<array{
     *     id_buku: int,
     *     isbn: string|null,
     *     judul: string,
     *     pengarang: string,
     *     penerbit: string|null,
     *     tahun_terbit: int|null,
     *     jenis_koleksi: string,
     *     kategori: string|null,
     *     jumlah_eksemplar: int,
     *     tersedia: int,
     *     lokasi_rak: string|null,
     *     sinopsis: string|null,
     *     cover_image: string|null
     * }>
     */
    private function loadCatalog(bool &$isDemoCatalog): array
    {
        if (Schema::hasTable('koleksi')) {
            $rows = DB::table('koleksi')
                ->orderByDesc('id_buku')
                ->limit(24)
                ->get();

            if ($rows->isNotEmpty()) {
                return array_values($rows->map(static fn (object $row): array => [
                    'id_buku' => (int) $row->id_buku,
                    'isbn' => $row->isbn !== null ? (string) $row->isbn : null,
                    'judul' => (string) $row->judul,
                    'pengarang' => (string) ($row->pengarang ?? 'Anonim'),
                    'penerbit' => $row->penerbit !== null ? (string) $row->penerbit : null,
                    'tahun_terbit' => $row->tahun_terbit !== null ? (int) $row->tahun_terbit : null,
                    'jenis_koleksi' => (string) $row->jenis_koleksi,
                    'kategori' => $row->kategori !== null ? (string) $row->kategori : null,
                    'jumlah_eksemplar' => (int) $row->jumlah_eksemplar,
                    'tersedia' => (int) $row->tersedia,
                    'lokasi_rak' => $row->lokasi_rak !== null ? (string) $row->lokasi_rak : null,
                    'sinopsis' => $row->sinopsis !== null ? (string) $row->sinopsis : null,
                    'cover_image' => Koleksi::resolveCoverUrl($row->cover_image !== null ? (string) $row->cover_image : null),
                ])->all());
            }
        }

        $isDemoCatalog = true;

        return [
            [
                'id_buku' => 101,
                'isbn' => '978-602-0001-01-1',
                'judul' => 'Arsitektur Sistem Informasi dan Rekayasa Perangkat Lunak',
                'pengarang' => 'Dr. Hendra Kusuma Wijaya',
                'penerbit' => 'Pustaka Informatika Nusantara',
                'tahun_terbit' => 2025,
                'jenis_koleksi' => 'buku_komputer',
                'kategori' => 'Rekayasa Perangkat Lunak',
                'jumlah_eksemplar' => 4,
                'tersedia' => 3,
                'lokasi_rak' => 'RAK-TI-02',
                'sinopsis' => 'Perancangan arsitektur modular, pengujian otomatis, serta tata kelola perubahan basis data.',
                'cover_image' => null,
            ],
            [
                'id_buku' => 102,
                'isbn' => '978-602-0001-02-8',
                'judul' => 'Metode Penelitian Kuantitatif',
                'pengarang' => 'Siti Rahmawati',
                'penerbit' => 'Cakrawala Akademika',
                'tahun_terbit' => 2024,
                'jenis_koleksi' => 'buku_umum',
                'kategori' => 'Metodologi',
                'jumlah_eksemplar' => 2,
                'tersedia' => 1,
                'lokasi_rak' => 'RAK-UM-05',
                'sinopsis' => 'Panduan penyusunan instrumen, teknik sampling, dan pengujian hipotesis untuk tugas akhir.',
                'cover_image' => null,
            ],
            [
                'id_buku' => 103,
                'isbn' => '978-602-0001-03-5',
                'judul' => 'Jaringan Komputer Modern',
                'pengarang' => 'Bagas Adi Saputra',
                'penerbit' => 'Tekno Press',
                'tahun_terbit' => 2023,
                'jenis_koleksi' => 'buku_komputer',
                'kategori' => 'Jaringan',
                'jumlah_eksemplar' => 2,
                'tersedia' => 0,
                'lokasi_rak' => 'RAK-TI-07',
                'sinopsis' => 'Konsep routing, VLAN, pengamanan jaringan lokal, dan pemantauan lalu lintas laboratorium.',
                'cover_image' => null,
            ],
            [
                'id_buku' => 104,
                'isbn' => '978-602-0001-04-2',
                'judul' => 'Kamus Besar Istilah Ilmu Komputer',
                'pengarang' => 'Tim Redaksi STMIK-MI',
                'penerbit' => 'STMIK-MI Press',
                'tahun_terbit' => 2024,
                'jenis_koleksi' => 'referensi',
                'kategori' => 'Referensi',
                'jumlah_eksemplar' => 2,
                'tersedia' => 2,
                'lokasi_rak' => 'RAK-REF-01',
                'sinopsis' => 'Koleksi acuan istilah komputasi untuk ruang baca perpustakaan.',
                'cover_image' => null,
            ],
            [
                'id_buku' => 107,
                'isbn' => '978-602-0001-07-3',
                'judul' => 'Panduan Praktis Keamanan Aplikasi Web',
                'pengarang' => 'Raka Mahendra',
                'penerbit' => 'Pustaka Digital Nusantara',
                'tahun_terbit' => 2025,
                'jenis_koleksi' => 'buku_digital',
                'kategori' => 'Keamanan Siber',
                'jumlah_eksemplar' => 0,
                'tersedia' => 0,
                'lokasi_rak' => null,
                'sinopsis' => 'Buku elektronik mengenai autentikasi, otorisasi, CSRF, dan validasi input.',
                'cover_image' => null,
            ],
        ];
    }

    /**
     * @param  list<array{
     *     id_buku: int,
     *     isbn: string|null,
     *     judul: string,
     *     pengarang: string,
     *     penerbit: string|null,
     *     tahun_terbit: int|null,
     *     jenis_koleksi: string,
     *     kategori: string|null,
     *     jumlah_eksemplar: int,
     *     tersedia: int,
     *     lokasi_rak: string|null,
     *     sinopsis: string|null,
     *     cover_image: string|null
     * }>  $catalog
     * @return list<array{
     *     id_transaksi: string,
     *     id_buku: int,
     *     judul: string,
     *     pengarang: string,
     *     jenis_koleksi: string,
     *     cover_image: string|null,
     *     tanggal_jatuh_tempo: string,
     *     kembali_label: string,
     *     sisa_hari: int,
     *     status: string,
     *     is_paling_mendesak: bool
     * }>
     */
    private function loadActiveLoans(?string $idAnggota, array $catalog, bool &$isPreviewLoans): array
    {
        $today = Carbon::today('Asia/Jakarta');

        if (
            $idAnggota !== null
            && Schema::hasTable('peminjaman')
            && Schema::hasTable('detail_peminjaman')
            && Schema::hasTable('koleksi')
        ) {
            $rows = DB::table('detail_peminjaman')
                ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->join('koleksi', 'detail_peminjaman.id_buku', '=', 'koleksi.id_buku')
                ->where('peminjaman.id_anggota', $idAnggota)
                ->whereIn('peminjaman.status', ['dipinjam', 'terlambat'])
                ->where('detail_peminjaman.status_detail', 'dipinjam')
                ->orderBy('peminjaman.tanggal_kembali_rencana')
                ->limit(3)
                ->select([
                    'peminjaman.id_transaksi',
                    'peminjaman.tanggal_kembali_rencana',
                    'peminjaman.status',
                    'koleksi.id_buku',
                    'koleksi.judul',
                    'koleksi.pengarang',
                    'koleksi.jenis_koleksi',
                    'koleksi.cover_image',
                ])
                ->get();

            if ($rows->isNotEmpty()) {
                return array_values($rows->map(function (object $row, int $idx) use ($today): array {
                    $dueDate = Carbon::parse((string) $row->tanggal_kembali_rencana, 'Asia/Jakarta')->startOfDay();
                    $diffDays = (int) $today->diffInDays($dueDate, false);

                    return [
                        'id_transaksi' => (string) $row->id_transaksi,
                        'id_buku' => (int) $row->id_buku,
                        'judul' => (string) $row->judul,
                        'pengarang' => (string) ($row->pengarang ?? 'Anonim'),
                        'jenis_koleksi' => (string) $row->jenis_koleksi,
                        'cover_image' => Koleksi::resolveCoverUrl($row->cover_image !== null ? (string) $row->cover_image : null),
                        'tanggal_jatuh_tempo' => $dueDate->toDateString(),
                        'kembali_label' => $this->formatDueLabel($dueDate, $diffDays),
                        'sisa_hari' => $diffDays,
                        'status' => $diffDays < 0 ? 'terlambat' : (string) $row->status,
                        'is_paling_mendesak' => $idx === 0 && $diffDays <= 3,
                    ];
                })->all());
            }

            // When real peminjaman table exists, return honest empty state instead of fake PRV-* loans
            return [];
        }

        // Only populate preview loans in local environment when peminjaman table is absent
        if (app()->environment('local') && count($catalog) >= 2) {
            $isPreviewLoans = true;
            $borrowable = array_values(array_filter(
                $catalog,
                static fn (array $item): bool => in_array($item['jenis_koleksi'], ['buku_komputer', 'buku_umum'], true),
            ));
            $firstBook = $borrowable[0] ?? $catalog[0];
            $secondBook = $borrowable[1] ?? $catalog[1];

            $due1 = $today->copy()->addDays(2);
            $due2 = $today->copy()->addDays(6);

            return [
                [
                    'id_transaksi' => 'PRV-2026-001',
                    'id_buku' => $firstBook['id_buku'],
                    'judul' => $firstBook['judul'],
                    'pengarang' => $firstBook['pengarang'],
                    'jenis_koleksi' => $firstBook['jenis_koleksi'],
                    'cover_image' => $firstBook['cover_image'],
                    'tanggal_jatuh_tempo' => $due1->toDateString(),
                    'kembali_label' => $this->formatDueLabel($due1, 2),
                    'sisa_hari' => 2,
                    'status' => 'dipinjam',
                    'is_paling_mendesak' => true,
                ],
                [
                    'id_transaksi' => 'PRV-2026-002',
                    'id_buku' => $secondBook['id_buku'],
                    'judul' => $secondBook['judul'],
                    'pengarang' => $secondBook['pengarang'],
                    'jenis_koleksi' => $secondBook['jenis_koleksi'],
                    'cover_image' => $secondBook['cover_image'],
                    'tanggal_jatuh_tempo' => $due2->toDateString(),
                    'kembali_label' => $this->formatDueLabel($due2, 6),
                    'sisa_hari' => 6,
                    'status' => 'dipinjam',
                    'is_paling_mendesak' => false,
                ],
            ];
        }

        return [];
    }
}
