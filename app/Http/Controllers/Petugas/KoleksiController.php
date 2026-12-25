<?php

namespace App\Http\Controllers\Petugas;

use App\Domain\Qr\GeneratorLabelQr;
use App\Domain\Sirkulasi\AturanJenisKoleksi;
use App\Http\Controllers\Controller;
use App\Http\Requests\Petugas\StoreKoleksiRequest;
use App\Http\Requests\Petugas\UpdateKoleksiRequest;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Koleksi;
use App\Services\Notifikasi\LayananNotifikasiSimulasiService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class KoleksiController extends Controller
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

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'jenis' => ['nullable', 'string', 'in:buku_komputer,buku_umum,majalah,jurnal,referensi,buku_digital'],
            'ketersediaan' => ['nullable', 'string', 'in:tersedia,habis,baca_di_tempat,digital'],
        ]);

        $queryText = trim((string) ($validated['q'] ?? ''));
        $jenis = (string) ($validated['jenis'] ?? '');
        $ketersediaan = (string) ($validated['ketersediaan'] ?? '');

        /** @var Builder<Koleksi> $query */
        $query = Koleksi::query()->select([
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
            'cover_image',
        ]);

        if ($queryText !== '') {
            $needle = '%'.$queryText.'%';
            $query->where(static function (Builder $builder) use ($needle): void {
                $builder->where('judul', 'like', $needle)
                    ->orWhere('pengarang', 'like', $needle)
                    ->orWhere('isbn', 'like', $needle)
                    ->orWhere('kategori', 'like', $needle)
                    ->orWhere('lokasi_rak', 'like', $needle);
            });
        }

        if ($jenis !== '') {
            $query->where('jenis_koleksi', $jenis);
        }

        if ($ketersediaan === 'tersedia') {
            $query->whereIn('jenis_koleksi', ['buku_komputer', 'buku_umum'])
                ->where('tersedia', '>', 0);
        } elseif ($ketersediaan === 'habis') {
            $query->whereIn('jenis_koleksi', ['buku_komputer', 'buku_umum'])
                ->where('tersedia', '<=', 0);
        } elseif ($ketersediaan === 'baca_di_tempat') {
            $query->whereIn('jenis_koleksi', ['referensi', 'jurnal', 'majalah']);
        } elseif ($ketersediaan === 'digital') {
            $query->where('jenis_koleksi', 'buku_digital');
        }

        $paginator = $query->orderByDesc('id_buku')
            ->paginate(10)
            ->withQueryString();

        /** @var list<int> $pageBookIds */
        $pageBookIds = array_values(array_map(
            static fn (Koleksi $row): int => (int) $row->id_buku,
            $paginator->items(),
        ));

        $borrowedCounts = $this->countActiveBorrowedByBookIds($pageBookIds);

        $items = array_values(array_map(static fn (Koleksi $row): array => [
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
            'dipinjam_count' => $borrowedCounts[(int) $row->id_buku] ?? 0,
            'lokasi_rak' => $row->lokasi_rak,
            'cover_image' => $row->coverUrl(),
            'kode_qr' => $row->kodeQr(),
        ], $paginator->items()));

        $stats = DB::table('koleksi')
            ->selectRaw("
                COUNT(*) AS total,
                SUM(CASE WHEN jenis_koleksi IN ('buku_komputer','buku_umum') AND tersedia > 0 THEN 1 ELSE 0 END) AS siap_pinjam,
                SUM(CASE WHEN jenis_koleksi IN ('buku_komputer','buku_umum') AND tersedia <= 0 THEN 1 ELSE 0 END) AS stok_habis,
                COALESCE(SUM(jumlah_eksemplar), 0) AS total_eksemplar
            ")
            ->first();

        return Inertia::render('petugas/koleksi/index', [
            'koleksi' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'prev_page_url' => $paginator->previousPageUrl(),
                'next_page_url' => $paginator->nextPageUrl(),
            ],
            'ringkasan' => [
                'total' => (int) ($stats->total ?? 0),
                'siap_pinjam' => (int) ($stats->siap_pinjam ?? 0),
                'stok_habis' => (int) ($stats->stok_habis ?? 0),
                'total_eksemplar' => (int) ($stats->total_eksemplar ?? 0),
            ],
            'filters' => [
                'q' => $queryText,
                'jenis' => $jenis,
                'ketersediaan' => $ketersediaan,
            ],
            'jenisOptions' => self::JENIS_OPTIONS,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('petugas/koleksi/create', [
            'jenisOptions' => self::JENIS_OPTIONS,
        ]);
    }

    public function store(StoreKoleksiRequest $request): RedirectResponse
    {
        $operator = $request->user('web');
        abort_unless($operator instanceof Anggota && $operator->isAktif() && $operator->isPetugas(), 403);

        $validated = $request->validated();
        $coverPath = null;
        $coverFile = $request->file('cover');
        if ($coverFile instanceof UploadedFile) {
            $stored = Storage::disk('public')->putFile('covers', $coverFile);
            if ($stored !== false) {
                $coverPath = $stored;
            }
        }

        $isDigital = $validated['jenis_koleksi'] === 'buku_digital';

        try {
            $koleksi = DB::transaction(function () use ($validated, $isDigital, $coverPath, $operator, $request): Koleksi {
                $created = Koleksi::query()->create([
                    'judul' => trim((string) $validated['judul']),
                    'pengarang' => $validated['pengarang'] ?? null,
                    'penerbit' => $validated['penerbit'] ?? null,
                    'isbn' => $validated['isbn'] ?? null,
                    'tahun_terbit' => isset($validated['tahun_terbit']) ? (int) $validated['tahun_terbit'] : null,
                    'jenis_koleksi' => (string) $validated['jenis_koleksi'],
                    'kategori' => $validated['kategori'] ?? null,
                    'jumlah_eksemplar' => $isDigital ? 0 : (int) $validated['jumlah_eksemplar'],
                    'tersedia' => $isDigital ? 0 : (int) $validated['tersedia'],
                    'lokasi_rak' => $isDigital ? null : ($validated['lokasi_rak'] ?? null),
                    'sinopsis' => $validated['sinopsis'] ?? null,
                    'rfid_tag_id' => $validated['rfid_tag_id'] ?? null,
                    'cover_image' => $coverPath,
                ]);

                AuditLog::query()->create([
                    'id_anggota' => $operator->id_anggota,
                    'id_pengguna_internal' => $operator->id_anggota,
                    'aksi' => 'tambah_koleksi',
                    'deskripsi' => 'Menambahkan koleksi #'.$created->id_buku.': '.$created->judul,
                    'timestamp' => Carbon::now('Asia/Jakarta'),
                    'ip_address' => $request->ip(),
                ]);

                $createdId = (int) $created->id_buku;
                $waktuNotif = CarbonImmutable::now((string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta'));
                $notifikasi = app(LayananNotifikasiSimulasiService::class);
                $notifikasi->jadwalkanSetelahKomit(static function () use ($notifikasi, $waktuNotif, $createdId): void {
                    $notifikasi->kirimNotifikasiKoleksiBaru($waktuNotif, $createdId);
                });

                return $created;
            });
        } catch (Throwable $exception) {
            if ($coverPath !== null) {
                Storage::disk('public')->delete($coverPath);
            }

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Koleksi baru berhasil ditambahkan.']);

        return to_route('petugas.koleksi.show', $koleksi);
    }

    public function show(Request $request, Koleksi $koleksi): Response
    {
        $backParams = $this->extractBackQueryParams($request);
        $backUrl = route('petugas.koleksi.index', $backParams);

        $sedangDipinjam = $this->countActiveBorrowedForBook($koleksi->id_buku);
        $riwayatCount = DB::table('detail_peminjaman')
            ->where('id_buku', $koleksi->id_buku)
            ->count();
        $antreanCount = DB::table('waiting_list')
            ->where('id_buku', $koleksi->id_buku)
            ->count();
        $eksemplarNonTersediaCount = DB::table('eksemplar')
            ->where('id_buku', $koleksi->id_buku)
            ->where('status', '!=', 'tersedia')
            ->count();

        $deleteBlockReason = $this->resolveDeleteBlockReason($riwayatCount, $antreanCount, $eksemplarNonTersediaCount);

        return Inertia::render('petugas/koleksi/show', [
            'koleksi' => [
                'id_buku' => (int) $koleksi->id_buku,
                'isbn' => $koleksi->isbn,
                'judul' => $koleksi->judul,
                'pengarang' => $koleksi->pengarang,
                'penerbit' => $koleksi->penerbit,
                'tahun_terbit' => $koleksi->tahun_terbit,
                'jenis_koleksi' => $koleksi->jenis_koleksi,
                'kategori' => $koleksi->kategori,
                'jumlah_eksemplar' => (int) $koleksi->jumlah_eksemplar,
                'tersedia' => (int) $koleksi->tersedia,
                'lokasi_rak' => $koleksi->lokasi_rak,
                'sinopsis' => $koleksi->sinopsis,
                'rfid_tag_id' => $koleksi->rfid_tag_id,
                'cover_image' => $koleksi->coverUrl(),
                'has_cover' => $koleksi->coverUrl() !== null,
                'kode_qr' => $koleksi->kodeQr(),
                'sedang_dipinjam_count' => $sedangDipinjam,
                'riwayat_count' => $riwayatCount,
                'antrean_count' => $antreanCount,
                'eksemplar_non_tersedia_count' => $eksemplarNonTersediaCount,
                'bisa_dihapus' => $deleteBlockReason === null,
                'alasan_tidak_bisa_dihapus' => $deleteBlockReason,
            ],
            'labelQr' => GeneratorLabelQr::untukKoleksi($koleksi),
            'jenisOptions' => self::JENIS_OPTIONS,
            'backUrl' => $backUrl,
        ]);
    }

    public function update(UpdateKoleksiRequest $request, Koleksi $koleksi): RedirectResponse
    {
        $operator = $request->user('web');
        abort_unless($operator instanceof Anggota && $operator->isAktif() && $operator->isPetugas(), 403);

        $validated = $request->validated();
        $hapusSampul = (bool) ($validated['hapus_sampul'] ?? false);
        $newCoverPath = null;
        $coverFile = $request->file('cover');
        if ($coverFile instanceof UploadedFile) {
            $stored = Storage::disk('public')->putFile('covers', $coverFile);
            if ($stored !== false) {
                $newCoverPath = $stored;
            }
        }

        $oldCoverToDelete = null;
        $changedFields = [];

        try {
            DB::transaction(function () use (
                $koleksi,
                $validated,
                $hapusSampul,
                $newCoverPath,
                $operator,
                $request,
                &$oldCoverToDelete,
                &$changedFields,
            ): void {
                $locked = Koleksi::query()
                    ->whereKey($koleksi->id_buku)
                    ->lockForUpdate()
                    ->firstOrFail();

                $nextJenis = (string) $validated['jenis_koleksi'];
                $isDigital = $nextJenis === 'buku_digital';
                $nextTotal = $isDigital ? 0 : (int) $validated['jumlah_eksemplar'];
                $nextTersedia = $isDigital ? 0 : (int) $validated['tersedia'];

                $sedangDipinjam = $this->countActiveBorrowedForBook($locked->id_buku);
                $aturanJenis = new AturanJenisKoleksi;

                if ($sedangDipinjam > 0 && ! $aturanJenis->bolehDipinjamKeluar($nextJenis)) {
                    throw ValidationException::withMessages([
                        'jenis_koleksi' => "Jenis koleksi tidak dapat diubah karena masih ada {$sedangDipinjam} eksemplar yang sedang dipinjam.",
                    ]);
                }

                if ($nextTotal < $sedangDipinjam) {
                    throw ValidationException::withMessages([
                        'jumlah_eksemplar' => "Jumlah eksemplar tidak boleh kurang dari jumlah yang sedang dipinjam ({$sedangDipinjam} eksemplar).",
                    ]);
                }

                $maxTersedia = $nextTotal - $sedangDipinjam;
                if ($nextTersedia > $maxTersedia) {
                    throw ValidationException::withMessages([
                        'tersedia' => "Stok tersedia maksimal {$maxTersedia} karena {$sedangDipinjam} eksemplar sedang dipinjam.",
                    ]);
                }

                $nextValues = [
                    'judul' => trim((string) $validated['judul']),
                    'pengarang' => $validated['pengarang'] ?? null,
                    'penerbit' => $validated['penerbit'] ?? null,
                    'isbn' => $validated['isbn'] ?? null,
                    'tahun_terbit' => isset($validated['tahun_terbit']) ? (int) $validated['tahun_terbit'] : null,
                    'jenis_koleksi' => $nextJenis,
                    'kategori' => $validated['kategori'] ?? null,
                    'jumlah_eksemplar' => $nextTotal,
                    'tersedia' => $nextTersedia,
                    'lokasi_rak' => $isDigital ? null : ($validated['lokasi_rak'] ?? null),
                    'sinopsis' => $validated['sinopsis'] ?? null,
                    'rfid_tag_id' => $validated['rfid_tag_id'] ?? null,
                ];

                $previousCover = $locked->cover_image;
                if ($newCoverPath !== null) {
                    $nextValues['cover_image'] = $newCoverPath;
                    $oldCoverToDelete = $previousCover;
                } elseif ($hapusSampul && $previousCover !== null) {
                    $nextValues['cover_image'] = null;
                    $oldCoverToDelete = $previousCover;
                }

                foreach ($nextValues as $field => $newValue) {
                    $oldValue = $locked->getAttribute($field);
                    if ((string) ($oldValue ?? '') !== (string) ($newValue ?? '')) {
                        $changedFields[] = $field;
                    }
                }

                if ($changedFields === []) {
                    return;
                }

                $locked->fill($nextValues);
                $locked->save();

                AuditLog::query()->create([
                    'id_anggota' => $operator->id_anggota,
                    'id_pengguna_internal' => $operator->id_anggota,
                    'aksi' => 'perbarui_koleksi',
                    'deskripsi' => 'Memperbarui koleksi #'.$locked->id_buku.' ('.implode(', ', $changedFields).')',
                    'timestamp' => Carbon::now('Asia/Jakarta'),
                    'ip_address' => $request->ip(),
                ]);
            });
        } catch (Throwable $exception) {
            if ($newCoverPath !== null) {
                Storage::disk('public')->delete($newCoverPath);
            }

            throw $exception;
        }

        if ($oldCoverToDelete !== null && $oldCoverToDelete !== $newCoverPath) {
            $this->deleteStoredCover($oldCoverToDelete);
        }

        if ($changedFields === []) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Tidak ada perubahan koleksi untuk disimpan.']);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Data koleksi berhasil diperbarui.']);
        }

        return to_route('petugas.koleksi.show', $koleksi);
    }

    public function destroy(Request $request, Koleksi $koleksi): RedirectResponse
    {
        $operator = $request->user('web');
        abort_unless($operator instanceof Anggota && $operator->isAktif() && $operator->isPetugas(), 403);

        $coverToDelete = null;

        DB::transaction(function () use ($koleksi, $operator, $request, &$coverToDelete): void {
            $locked = Koleksi::query()
                ->whereKey($koleksi->id_buku)
                ->lockForUpdate()
                ->firstOrFail();

            $riwayatCount = DB::table('detail_peminjaman')
                ->where('id_buku', $locked->id_buku)
                ->count();
            $antreanCount = DB::table('waiting_list')
                ->where('id_buku', $locked->id_buku)
                ->count();
            $eksemplarNonTersediaCount = DB::table('eksemplar')
                ->where('id_buku', $locked->id_buku)
                ->where('status', '!=', 'tersedia')
                ->count();

            $blockReason = $this->resolveDeleteBlockReason($riwayatCount, $antreanCount, $eksemplarNonTersediaCount);
            if ($blockReason !== null) {
                throw ValidationException::withMessages([
                    'hapus' => $blockReason,
                ]);
            }

            $coverToDelete = $locked->cover_image;
            $judul = $locked->judul;
            $idBuku = $locked->id_buku;

            DB::table('eksemplar')->where('id_buku', $idBuku)->delete();
            $locked->delete();

            AuditLog::query()->create([
                'id_anggota' => $operator->id_anggota,
                'id_pengguna_internal' => $operator->id_anggota,
                'aksi' => 'hapus_koleksi',
                'deskripsi' => 'Menghapus koleksi #'.$idBuku.': '.$judul,
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => $request->ip(),
            ]);
        });

        if ($coverToDelete !== null) {
            $this->deleteStoredCover($coverToDelete);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Koleksi berhasil dihapus.']);

        return to_route('petugas.koleksi.index');
    }

    public function labelQr(Request $request, Koleksi $koleksi): Response
    {
        $backParams = $this->extractBackQueryParams($request);

        return Inertia::render('petugas/koleksi/label-qr', [
            'labelQr' => GeneratorLabelQr::untukKoleksi($koleksi),
            'backUrl' => route('petugas.koleksi.show', array_merge(['koleksi' => $koleksi->id_buku], $backParams)),
        ]);
    }

    /**
     * @param  list<int>  $bookIds
     * @return array<int, int>
     */
    private function countActiveBorrowedByBookIds(array $bookIds): array
    {
        if ($bookIds === []) {
            return [];
        }

        $counts = [];

        $detailRows = DB::table('detail_peminjaman')
            ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
            ->whereIn('detail_peminjaman.id_buku', $bookIds)
            ->whereIn('peminjaman.status', ['dipinjam', 'terlambat'])
            ->where('detail_peminjaman.status_detail', 'dipinjam')
            ->groupBy('detail_peminjaman.id_buku')
            ->select([
                'detail_peminjaman.id_buku',
                DB::raw('COUNT(detail_peminjaman.id_detail) AS total_dipinjam'),
            ])
            ->get();

        foreach ($detailRows as $row) {
            $id = (int) $row->id_buku;
            $counts[$id] = (int) $row->total_dipinjam;
        }

        $copyRows = DB::table('eksemplar')
            ->whereIn('id_buku', $bookIds)
            ->where('status', 'dipinjam')
            ->groupBy('id_buku')
            ->select([
                'id_buku',
                DB::raw('COUNT(id_eksemplar) AS total_dipinjam'),
            ])
            ->get();

        foreach ($copyRows as $row) {
            $id = (int) $row->id_buku;
            $copyTotal = (int) $row->total_dipinjam;
            $counts[$id] = max($counts[$id] ?? 0, $copyTotal);
        }

        return $counts;
    }

    private function countActiveBorrowedForBook(int $idBuku): int
    {
        $counts = $this->countActiveBorrowedByBookIds([$idBuku]);

        return $counts[$idBuku] ?? 0;
    }

    private function resolveDeleteBlockReason(
        int $riwayatCount,
        int $antreanCount,
        int $eksemplarNonTersediaCount,
    ): ?string {
        if ($riwayatCount > 0) {
            return 'Koleksi tidak dapat dihapus karena memiliki riwayat peminjaman.';
        }

        if ($antreanCount > 0) {
            return 'Koleksi tidak dapat dihapus karena memiliki data antrean.';
        }

        if ($eksemplarNonTersediaCount > 0) {
            return 'Koleksi tidak dapat dihapus karena masih memiliki salinan yang dipinjam, diperbaiki, atau hilang.';
        }

        return null;
    }

    private function deleteStoredCover(string $path): void
    {
        $normalized = ltrim($path, '/');
        if ($normalized === '' || str_contains($normalized, '..')) {
            return;
        }
        if (str_starts_with($normalized, 'storage/')) {
            $normalized = substr($normalized, strlen('storage/'));
        }
        Storage::disk('public')->delete($normalized);
    }

    /**
     * @return array<string, string|int>
     */
    private function extractBackQueryParams(Request $request): array
    {
        $params = [];

        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $params['q'] = mb_substr($q, 0, 100);
        }

        $jenis = (string) $request->query('jenis', '');
        if (in_array($jenis, Koleksi::JENIS_KOLEKSI, true)) {
            $params['jenis'] = $jenis;
        }

        $ketersediaan = (string) $request->query('ketersediaan', '');
        if (in_array($ketersediaan, ['tersedia', 'habis', 'baca_di_tempat', 'digital'], true)) {
            $params['ketersediaan'] = $ketersediaan;
        }

        $page = $request->query('page');
        if (is_numeric($page) && (int) $page > 1) {
            $params['page'] = (int) $page;
        }

        return $params;
    }
}
