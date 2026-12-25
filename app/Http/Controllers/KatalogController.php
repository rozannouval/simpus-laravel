<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\Koleksi;
use App\Services\Digital\LayananBerkasDigitalService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class KatalogController extends Controller
{
    /**
     * @var list<array{value: string, label: string}>
     */
    private const JENIS_OPTIONS = [
        ['value' => 'buku_komputer', 'label' => 'Buku Komputer'],
        ['value' => 'buku_umum', 'label' => 'Buku Umum'],
        ['value' => 'majalah', 'label' => 'Majalah'],
        ['value' => 'jurnal', 'label' => 'Jurnal'],
        ['value' => 'referensi', 'label' => 'Referensi'],
        ['value' => 'buku_digital', 'label' => 'Buku Digital'],
    ];

    /**
     * Public columns exposed to members; never includes rfid_tag_id or digital_file_path.
     *
     * @var list<string>
     */
    private const PUBLIC_COLUMNS = [
        'id_buku',
        'isbn',
        'judul',
        'pengarang',
        'penerbit',
        'tahun_terbit',
        'jenis_koleksi',
        'kategori',
        'jumlah_eksemplar',
        'tersedia',
        'lokasi_rak',
        'sinopsis',
        'cover_image',
    ];

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'jenis' => ['nullable', 'string', 'in:buku_komputer,buku_umum,majalah,jurnal,referensi,buku_digital'],
            'tersedia' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        $jenis = (string) ($validated['jenis'] ?? '');
        $onlyAvailable = (bool) ($validated['tersedia'] ?? false);
        $perPage = (int) ($validated['per_page'] ?? 12);
        $requestedPage = (int) ($validated['page'] ?? 1);

        if ($this->shouldUseSyntheticFallback()) {
            return $this->renderSyntheticIndex($query, $jenis, $onlyAvailable, $perPage, $requestedPage);
        }

        /** @var Builder<Koleksi> $builder */
        $builder = Koleksi::query()->select(self::PUBLIC_COLUMNS);
        $hasFilters = false;

        if ($jenis !== '') {
            $hasFilters = true;
            $builder->where('jenis_koleksi', $jenis);
        }

        if ($onlyAvailable) {
            $hasFilters = true;
            $builder->where(static function (Builder $sub): void {
                $sub->where('jenis_koleksi', 'buku_digital')
                    ->orWhere(static function (Builder $physical): void {
                        $physical->whereIn('jenis_koleksi', ['buku_komputer', 'buku_umum'])
                            ->where('tersedia', '>', 0);
                    });
            });
        }

        if ($query !== '') {
            $hasFilters = true;
            $needle = '%'.$query.'%';
            $builder->where(static function (Builder $sub) use ($needle): void {
                $sub->where('judul', 'like', $needle)
                    ->orWhere('pengarang', 'like', $needle)
                    ->orWhere('isbn', 'like', $needle)
                    ->orWhere('kategori', 'like', $needle)
                    ->orWhere('lokasi_rak', 'like', $needle)
                    ->orWhereRaw('CAST(tahun_terbit AS CHAR) LIKE ?', [$needle]);
            });
        }

        $builder->orderByDesc('id_buku');

        $paginator = $builder->paginate($perPage, self::PUBLIC_COLUMNS, 'page', $requestedPage);
        $lastPage = max(1, $paginator->lastPage());
        if ($requestedPage > $lastPage && $paginator->total() > 0) {
            $paginator = $builder->paginate($perPage, self::PUBLIC_COLUMNS, 'page', $lastPage);
        }

        $totalFiltered = $paginator->total();
        $totalKeseluruhan = $hasFilters ? Koleksi::query()->count() : $totalFiltered;

        $pagedItems = array_values(array_map(
            fn (Koleksi $row): array => $this->mapKoleksiRow($row),
            $paginator->items(),
        ));

        return Inertia::render('katalog/index', [
            'isSyntheticDemo' => false,
            'koleksi' => $pagedItems,
            'totalKeseluruhan' => $totalKeseluruhan,
            'filters' => [
                'q' => $query,
                'jenis' => $jenis,
                'tersedia' => $onlyAvailable,
            ],
            'pagination' => [
                'current_page' => min(max(1, $paginator->currentPage()), $lastPage),
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $totalFiltered,
            ],
            'jenisOptions' => self::JENIS_OPTIONS,
        ]);
    }

    public function show(Request $request, int $idBuku): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'jenis' => ['nullable', 'string', 'in:buku_komputer,buku_umum,majalah,jurnal,referensi,buku_digital'],
            'tersedia' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $backParams = [];
        if (isset($validated['q']) && trim((string) $validated['q']) !== '') {
            $backParams['q'] = trim((string) $validated['q']);
        }
        if (isset($validated['jenis']) && (string) $validated['jenis'] !== '') {
            $backParams['jenis'] = (string) $validated['jenis'];
        }
        if (! empty($validated['tersedia'])) {
            $backParams['tersedia'] = '1';
        }
        if (isset($validated['page']) && (int) $validated['page'] > 1) {
            $backParams['page'] = (string) (int) $validated['page'];
        }

        if ($this->shouldUseSyntheticFallback()) {
            $allItems = $this->syntheticCatalog();
            $found = null;

            foreach ($allItems as $item) {
                if ($item['id_buku'] === $idBuku) {
                    $found = $item;
                    break;
                }
            }

            abort_if($found === null, 404);

            return Inertia::render('katalog/show', [
                'isSyntheticDemo' => true,
                'item' => $found,
                'backUrl' => route('katalog.index', $backParams),
                'backQuery' => $backParams,
            ]);
        }

        $koleksi = Koleksi::query()
            ->select(self::PUBLIC_COLUMNS)
            ->findOrFail($idBuku);

        $antreanSaya = null;
        $user = $request->user('web');
        if ($user !== null && Schema::hasTable('waiting_list')) {
            $waitRow = DB::table('waiting_list')
                ->where('id_buku', $koleksi->id_buku)
                ->where('id_anggota', $user->id_anggota)
                ->whereIn('status', ['menunggu', 'tersedia'])
                ->orderByDesc('id_waitlist')
                ->first(['id_waitlist', 'status', 'tanggal_request']);

            if ($waitRow !== null) {
                $antreanSaya = [
                    'id_waitlist' => (int) $waitRow->id_waitlist,
                    'status' => (string) $waitRow->status,
                    'tanggal_request' => $waitRow->tanggal_request !== null ? (string) $waitRow->tanggal_request : null,
                ];
            }
        }

        $aksesDigital = null;
        if ($koleksi->jenis_koleksi === 'buku_digital') {
            $digitalModel = Koleksi::query()
                ->select(['id_buku', 'judul', 'jenis_koleksi', 'digital_file_path'])
                ->find($koleksi->id_buku);
            if ($digitalModel instanceof Koleksi) {
                $sekarang = CarbonImmutable::now((string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta'));
                $anggota = $user instanceof Anggota ? $user : null;
                $aksesDigital = app(LayananBerkasDigitalService::class)
                    ->bangunInfoAkses($anggota, $digitalModel, $sekarang);
            }
        }

        return Inertia::render('katalog/show', [
            'isSyntheticDemo' => false,
            'item' => $this->mapKoleksiRow($koleksi),
            'antreanSaya' => $antreanSaya,
            'aksesDigital' => $aksesDigital,
            'backUrl' => route('katalog.index', $backParams),
            'backQuery' => $backParams,
        ]);
    }

    private function shouldUseSyntheticFallback(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite'
            && ! Schema::hasTable('koleksi');
    }

    /**
     * @return array{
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
     * }
     */
    private function mapKoleksiRow(Koleksi $row): array
    {
        return [
            'id_buku' => (int) $row->id_buku,
            'isbn' => $row->isbn,
            'judul' => $row->judul,
            'pengarang' => $row->pengarang ?? 'Anonim',
            'penerbit' => $row->penerbit,
            'tahun_terbit' => $row->tahun_terbit,
            'jenis_koleksi' => $row->jenis_koleksi,
            'kategori' => $row->kategori,
            'jumlah_eksemplar' => (int) $row->jumlah_eksemplar,
            'tersedia' => (int) $row->tersedia,
            'lokasi_rak' => $row->lokasi_rak,
            'sinopsis' => $row->sinopsis,
            'cover_image' => $row->coverUrl(),
        ];
    }

    private function renderSyntheticIndex(
        string $query,
        string $jenis,
        bool $onlyAvailable,
        int $perPage,
        int $requestedPage,
    ): Response {
        $allItems = $this->syntheticCatalog();

        $filtered = array_values(array_filter(
            $allItems,
            function (array $item) use ($query, $jenis, $onlyAvailable): bool {
                if ($jenis !== '' && $item['jenis_koleksi'] !== $jenis) {
                    return false;
                }

                if ($onlyAvailable) {
                    $isDigital = $item['jenis_koleksi'] === 'buku_digital';
                    $isBorrowable = in_array($item['jenis_koleksi'], ['buku_komputer', 'buku_umum'], true);

                    if (! $isDigital && (! $isBorrowable || $item['tersedia'] <= 0)) {
                        return false;
                    }
                }

                if ($query !== '') {
                    $needle = mb_strtolower($query);
                    $haystack = mb_strtolower(implode(' ', [
                        $item['judul'],
                        $item['pengarang'],
                        $item['isbn'] ?? '',
                        $item['kategori'] ?? '',
                        $item['lokasi_rak'] ?? '',
                        (string) ($item['tahun_terbit'] ?? ''),
                    ]));

                    if (! str_contains($haystack, $needle)) {
                        return false;
                    }
                }

                return true;
            },
        ));

        $totalFiltered = count($filtered);
        $lastPage = max(1, (int) ceil($totalFiltered / $perPage));
        $currentPage = min($requestedPage, $lastPage);
        $pagedItems = array_slice($filtered, ($currentPage - 1) * $perPage, $perPage);

        return Inertia::render('katalog/index', [
            'isSyntheticDemo' => true,
            'koleksi' => $pagedItems,
            'totalKeseluruhan' => count($allItems),
            'filters' => [
                'q' => $query,
                'jenis' => $jenis,
                'tersedia' => $onlyAvailable,
            ],
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $totalFiltered,
            ],
            'jenisOptions' => self::JENIS_OPTIONS,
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
    private function syntheticCatalog(): array
    {
        return [
            [
                'id_buku' => 101,
                'isbn' => '978-602-0001-01-1',
                'judul' => 'Arsitektur Sistem Informasi dan Rekayasa Perangkat Lunak Berkelanjutan untuk Layanan Akademik',
                'pengarang' => 'Dr. Hendra Kusuma Wijaya & Nadia Pratama, M.Kom.',
                'penerbit' => 'Pustaka Informatika Nusantara',
                'tahun_terbit' => 2025,
                'jenis_koleksi' => 'buku_komputer',
                'kategori' => 'Rekayasa Perangkat Lunak',
                'jumlah_eksemplar' => 4,
                'tersedia' => 3,
                'lokasi_rak' => 'RAK-TI-02',
                'sinopsis' => 'Membahas perancangan arsitektur modular, pengujian otomatis, serta tata kelola perubahan basis data pada sistem informasi kampus.',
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
                'sinopsis' => 'Panduan penyusunan instrumen, teknik sampling, dan pengujian hipotesis untuk tugas akhir mahasiswa.',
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
                'sinopsis' => 'Konsep routing, VLAN, pengamanan jaringan lokal, dan pemantauan lalu lintas pada lingkungan laboratorium.',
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
                'sinopsis' => 'Koleksi acuan istilah komputasi, basis data, dan kecerdasan buatan. Hanya dapat dibaca di ruang baca perpustakaan.',
                'cover_image' => null,
            ],
            [
                'id_buku' => 105,
                'isbn' => null,
                'judul' => 'Jurnal Sistem Informasi Vol. 12 No. 2',
                'pengarang' => 'Program Studi Sistem Informasi',
                'penerbit' => 'LPPM STMIK-MI',
                'tahun_terbit' => 2026,
                'jenis_koleksi' => 'jurnal',
                'kategori' => 'Terbitan Berkala',
                'jumlah_eksemplar' => 1,
                'tersedia' => 1,
                'lokasi_rak' => 'RAK-JRN-03',
                'sinopsis' => 'Kumpulan artikel penelitian terapan mengenai transformasi layanan digital dan audit keamanan aplikasi web.',
                'cover_image' => null,
            ],
            [
                'id_buku' => 106,
                'isbn' => '978-602-0001-06-6',
                'judul' => 'Majalah Teknologi Kampus Edisi Semester Ganjil',
                'pengarang' => 'Redaksi Komunitas IT',
                'penerbit' => 'STMIK-MI Media',
                'tahun_terbit' => 2026,
                'jenis_koleksi' => 'majalah',
                'kategori' => 'Majalah',
                'jumlah_eksemplar' => 3,
                'tersedia' => 3,
                'lokasi_rak' => 'RAK-MJL-01',
                'sinopsis' => 'Liputan kegiatan laboratorium, resensi buku teknologi, serta catatan pengembangan proyek mahasiswa.',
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
                'sinopsis' => 'Buku elektronik mengenai autentikasi, otorisasi, CSRF, dan validasi input. Tidak mengurangi stok fisik.',
                'cover_image' => null,
            ],
        ];
    }
}
