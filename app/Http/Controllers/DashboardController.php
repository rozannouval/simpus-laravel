<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * @var list<array{value: string, label: string, description: string}>
     */
    private const KATEGORI_META = [
        [
            'value' => 'buku_komputer',
            'label' => 'Buku Komputer',
            'description' => 'Rekayasa perangkat lunak, jaringan, dan sistem basis data',
        ],
        [
            'value' => 'buku_umum',
            'label' => 'Buku Umum',
            'description' => 'Metodologi penelitian, manajemen, dan literasi akademik',
        ],
        [
            'value' => 'referensi',
            'label' => 'Referensi',
            'description' => 'Kamus istilah dan panduan baca di tempat',
        ],
        [
            'value' => 'jurnal',
            'label' => 'Jurnal',
            'description' => 'Terbitan riset program studi dan LPPM',
        ],
        [
            'value' => 'majalah',
            'label' => 'Majalah',
            'description' => 'Buletin teknologi dan publikasi kampus',
        ],
        [
            'value' => 'buku_digital',
            'label' => 'Buku Digital',
            'description' => 'E-book akademik tanpa batas stok fisik',
        ],
    ];

    public function index(Request $request): Response
    {
        $user = $request->user('web');
        $idAnggota = $user instanceof Anggota ? $user->id_anggota : null;

        $isDemoCatalog = false;
        $allKoleksi = $this->loadCatalog($isDemoCatalog);

        $isPreviewLoans = false;
        $pinjamanAktif = $this->loadActiveLoans($idAnggota, $allKoleksi, $isPreviewLoans);

        $terlambatCount = 0;
        $tenggatTerdekat = null;
        foreach ($pinjamanAktif as $loan) {
            if ($loan['sisa_hari'] < 0) {
                $terlambatCount++;
            }
            if ($tenggatTerdekat === null || $loan['tanggal_jatuh_tempo'] < $tenggatTerdekat) {
                $tenggatTerdekat = $loan['tanggal_jatuh_tempo'];
            }
        }

        $dendaBelumBayar = 0;
        if ($idAnggota !== null && Schema::hasTable('peminjaman') && Schema::hasTable('denda')) {
            $dendaBelumBayar = (int) DB::table('denda')
                ->join('peminjaman', 'denda.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->where('peminjaman.id_anggota', $idAnggota)
                ->where('denda.status_pembayaran', 'belum_bayar')
                ->sum('denda.nominal_denda');
        }

        $countsByJenis = [];
        foreach ($allKoleksi as $item) {
            $jenis = $item['jenis_koleksi'];
            $countsByJenis[$jenis] = ($countsByJenis[$jenis] ?? 0) + 1;
        }

        $kategoriRingkasan = array_map(
            static fn (array $meta): array => [
                'value' => $meta['value'],
                'label' => $meta['label'],
                'description' => $meta['description'],
                'jumlah' => $countsByJenis[$meta['value']] ?? 0,
            ],
            self::KATEGORI_META,
        );

        $koleksiTerbaru = array_slice($allKoleksi, 0, 4);
        $bukuPopuler = array_slice(
            count($allKoleksi) > 2
                ? array_merge(array_slice($allKoleksi, 1, 3), array_slice($allKoleksi, 0, 1))
                : $allKoleksi,
            0,
            4,
        );

        return Inertia::render('dashboard', [
            'pinjamanAktif' => $pinjamanAktif,
            'koleksiTerbaru' => $koleksiTerbaru,
            'bukuPopuler' => $bukuPopuler,
            'kategoriRingkasan' => $kategoriRingkasan,
            'ringkasan' => [
                'pinjaman_aktif_count' => count($pinjamanAktif),
                'terlambat_count' => $terlambatCount,
                'tenggat_terdekat' => $tenggatTerdekat,
                'denda_belum_bayar' => $dendaBelumBayar,
                'total_koleksi' => count($allKoleksi),
                'is_local_preview' => $isPreviewLoans || $isDemoCatalog,
            ],
        ]);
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
                    'cover_image' => $row->cover_image !== null ? (string) $row->cover_image : null,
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
     *     lokasi_rak: string|null,
     *     cover_image: string|null,
     *     tanggal_pinjam: string,
     *     tanggal_jatuh_tempo: string,
     *     sisa_hari: int,
     *     status: string,
     *     is_preview: bool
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
                ->limit(4)
                ->select([
                    'peminjaman.id_transaksi',
                    'peminjaman.tanggal_pinjam',
                    'peminjaman.tanggal_kembali_rencana',
                    'peminjaman.status',
                    'koleksi.id_buku',
                    'koleksi.judul',
                    'koleksi.pengarang',
                    'koleksi.jenis_koleksi',
                    'koleksi.lokasi_rak',
                    'koleksi.cover_image',
                ])
                ->get();

            if ($rows->isNotEmpty()) {
                return array_values($rows->map(static function (object $row) use ($today): array {
                    $dueDate = Carbon::parse((string) $row->tanggal_kembali_rencana, 'Asia/Jakarta')->startOfDay();
                    $diffDays = (int) $today->diffInDays($dueDate, false);

                    return [
                        'id_transaksi' => (string) $row->id_transaksi,
                        'id_buku' => (int) $row->id_buku,
                        'judul' => (string) $row->judul,
                        'pengarang' => (string) ($row->pengarang ?? 'Anonim'),
                        'jenis_koleksi' => (string) $row->jenis_koleksi,
                        'lokasi_rak' => $row->lokasi_rak !== null ? (string) $row->lokasi_rak : null,
                        'cover_image' => $row->cover_image !== null ? (string) $row->cover_image : null,
                        'tanggal_pinjam' => (string) $row->tanggal_pinjam,
                        'tanggal_jatuh_tempo' => $dueDate->toDateString(),
                        'sisa_hari' => $diffDays,
                        'status' => $diffDays < 0 ? 'terlambat' : (string) $row->status,
                        'is_preview' => false,
                    ];
                })->all());
            }
        }

        // Only provide clearly labeled local UI preview loans during local development.
        if (app()->environment('local') && count($catalog) >= 2) {
            $isPreviewLoans = true;
            $firstBook = $catalog[0];
            $secondBook = $catalog[1];

            foreach ($catalog as $candidate) {
                if (in_array($candidate['jenis_koleksi'], ['buku_komputer', 'buku_umum'], true)) {
                    $firstBook = $candidate;
                    break;
                }
            }
            foreach ($catalog as $candidate) {
                if (
                    $candidate['id_buku'] !== $firstBook['id_buku']
                    && in_array($candidate['jenis_koleksi'], ['buku_komputer', 'buku_umum'], true)
                ) {
                    $secondBook = $candidate;
                    break;
                }
            }

            return [
                [
                    'id_transaksi' => 'PRV-2026-001',
                    'id_buku' => $firstBook['id_buku'],
                    'judul' => $firstBook['judul'],
                    'pengarang' => $firstBook['pengarang'],
                    'jenis_koleksi' => $firstBook['jenis_koleksi'],
                    'lokasi_rak' => $firstBook['lokasi_rak'],
                    'cover_image' => $firstBook['cover_image'],
                    'tanggal_pinjam' => $today->copy()->subDays(5)->toDateString(),
                    'tanggal_jatuh_tempo' => $today->copy()->addDays(2)->toDateString(),
                    'sisa_hari' => 2,
                    'status' => 'dipinjam',
                    'is_preview' => true,
                ],
                [
                    'id_transaksi' => 'PRV-2026-002',
                    'id_buku' => $secondBook['id_buku'],
                    'judul' => $secondBook['judul'],
                    'pengarang' => $secondBook['pengarang'],
                    'jenis_koleksi' => $secondBook['jenis_koleksi'],
                    'lokasi_rak' => $secondBook['lokasi_rak'],
                    'cover_image' => $secondBook['cover_image'],
                    'tanggal_pinjam' => $today->copy()->subDay()->toDateString(),
                    'tanggal_jatuh_tempo' => $today->copy()->addDays(6)->toDateString(),
                    'sisa_hari' => 6,
                    'status' => 'dipinjam',
                    'is_preview' => true,
                ],
            ];
        }

        return [];
    }
}
