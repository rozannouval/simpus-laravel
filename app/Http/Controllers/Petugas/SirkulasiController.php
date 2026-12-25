<?php

namespace App\Http\Controllers\Petugas;

use App\Domain\Sirkulasi\KalkulatorDenda;
use App\Domain\Sirkulasi\KebijakanSirkulasi;
use App\Http\Controllers\Controller;
use App\Models\Anggota;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\WaitingList;
use App\Services\Sirkulasi\LayananAntreanService;
use App\Services\Sirkulasi\LayananPeminjamanService;
use App\Services\Sirkulasi\LayananPengembalianService;
use App\Services\Sirkulasi\PeminjamanDitolakException;
use App\Services\Sirkulasi\PengembalianDitolakException;
use App\Services\Sirkulasi\PerpanjanganAntreanDitolakException;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SirkulasiController extends Controller
{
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

    private KebijakanSirkulasi $kebijakan;

    private KalkulatorDenda $kalkulator;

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

        $this->kalkulator = new KalkulatorDenda($this->kebijakan);
    }

    public function index(Request $request): Response
    {
        $operator = $request->user('web');
        abort_unless($operator instanceof Anggota && $operator->isAktif() && $operator->isPetugas(), 403);

        $validated = $request->validate([
            'tab' => ['nullable', 'string', 'in:aktif,denda,riwayat,antrean,manual'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $activeTab = (string) ($validated['tab'] ?? 'aktif');
        $search = trim((string) ($validated['q'] ?? ''));

        $hariIni = CarbonImmutable::now($this->kebijakan->zonaWaktu)->startOfDay();

        // Load loans with borrower & petugas
        $loansQuery = Peminjaman::query()
            ->with([
                'peminjam:id_anggota,nim_nip,nama_lengkap,jenis_anggota',
                'petugas:id_anggota,nama_lengkap',
                'denda',
            ])
            ->orderByDesc('tanggal_pinjam')
            ->orderByDesc('created_at')
            ->orderByDesc('id_transaksi');

        if ($search !== '') {
            $needle = '%'.$search.'%';
            $loansQuery->where(static function ($sub) use ($needle): void {
                $sub->where('id_transaksi', 'like', $needle)
                    ->orWhereHas('peminjam', static function ($aq) use ($needle): void {
                        $aq->where('nim_nip', 'like', $needle)
                            ->orWhere('nama_lengkap', 'like', $needle);
                    })
                    ->orWhereHas('detailPeminjaman.koleksi', static function ($kq) use ($needle): void {
                        $kq->where('judul', 'like', $needle);
                    });
            });
        }

        $allLoans = $loansQuery->limit(150)->get();
        $txIds = array_values($allLoans->pluck('id_transaksi')->map(static fn (mixed $id): string => (string) $id)->all());
        $itemsByTx = $this->loadItemsByTx($txIds);

        $pinjamanAktif = [];
        $riwayatPinjaman = [];
        $dendaList = [];
        $terlambatCount = 0;
        $dendaBelumBayarTotal = 0;

        foreach ($allLoans as $loan) {
            $borrower = $loan->peminjam;
            $jenisAnggota = $borrower !== null ? $borrower->jenis_anggota : 'mahasiswa';
            $items = $itemsByTx[$loan->id_transaksi] ?? [];
            $jatuhTempo = $this->parseDate($loan->tanggal_kembali_rencana->toDateString());
            $tanggalPinjam = $this->parseDate($loan->tanggal_pinjam->toDateString());
            $tanggalAktual = $loan->tanggal_kembali_aktual !== null
                ? $this->parseDate($loan->tanggal_kembali_aktual->toDateString())
                : null;

            $isOpen = in_array($loan->status, ['dipinjam', 'terlambat'], true);
            if ($isOpen) {
                $diffDays = (int) $hariIni->diffInDays($jatuhTempo, false);
                $statusEfektif = $diffDays < 0 ? 'terlambat' : $loan->status;
                if ($statusEfektif === 'terlambat') {
                    $terlambatCount++;
                }

                $openItems = array_values(array_filter($items, static fn (array $i): bool => $i['status_detail'] === 'dipinjam'));
                $estimasi = $this->kalkulator->hitung(
                    $jenisAnggota,
                    $jatuhTempo,
                    array_fill(0, max(1, count($openItems)), $hariIni),
                );

                $pinjamanAktif[] = [
                    'id_transaksi' => $loan->id_transaksi,
                    'id_anggota' => $loan->id_anggota,
                    'nim_nip' => $borrower !== null ? $borrower->nim_nip : '—',
                    'nama_peminjam' => $borrower !== null ? $borrower->nama_lengkap : '—',
                    'jenis_anggota' => $jenisAnggota,
                    'metode_deteksi' => $loan->metode_deteksi,
                    'petugas_nama' => $loan->petugas?->nama_lengkap,
                    'tanggal_pinjam_label' => $this->formatTanggalSingkat($tanggalPinjam),
                    'tanggal_kembali_label' => $this->formatTanggalSingkat($jatuhTempo),
                    'sisa_hari' => $diffDays,
                    'status_efektif' => $statusEfektif,
                    'jumlah_extend' => (int) $loan->jumlah_extend,
                    'estimasi_denda' => $estimasi['nominal'],
                    'hari_terlambat' => $this->kalkulator->hitungHariTerlambat($jatuhTempo, $hariIni),
                    'items' => $items,
                ];
            } else {
                $riwayatPinjaman[] = [
                    'id_transaksi' => $loan->id_transaksi,
                    'nim_nip' => $borrower !== null ? $borrower->nim_nip : '—',
                    'nama_peminjam' => $borrower !== null ? $borrower->nama_lengkap : '—',
                    'jenis_anggota' => $jenisAnggota,
                    'metode_deteksi' => $loan->metode_deteksi,
                    'tanggal_pinjam_label' => $this->formatTanggalSingkat($tanggalPinjam),
                    'tanggal_kembali_rencana_label' => $this->formatTanggalSingkat($jatuhTempo),
                    'tanggal_kembali_aktual_label' => $tanggalAktual !== null ? $this->formatTanggalSingkat($tanggalAktual) : null,
                    'total_denda' => (int) round((float) $loan->total_denda),
                    'status_denda' => $loan->status_denda,
                    'items' => $items,
                ];
            }

            if ($loan->denda !== null) {
                $denda = $loan->denda;
                $nominal = (int) round((float) $denda->nominal_denda);
                if ($denda->status_pembayaran === 'belum_bayar' && $nominal > 0) {
                    $dendaBelumBayarTotal += $nominal;
                }

                $dendaList[] = [
                    'id_denda' => (int) $denda->id_denda,
                    'id_transaksi' => $loan->id_transaksi,
                    'nim_nip' => $borrower !== null ? $borrower->nim_nip : '—',
                    'nama_peminjam' => $borrower !== null ? $borrower->nama_lengkap : '—',
                    'jumlah_hari_terlambat' => (int) $denda->jumlah_hari_terlambat,
                    'nominal_denda' => $nominal,
                    'status_pembayaran' => $denda->status_pembayaran,
                    'metode_pembayaran' => $denda->metode_pembayaran,
                    'tanggal_bayar_label' => $denda->tanggal_bayar !== null
                        ? $this->formatTanggalSingkat($this->parseDate($denda->tanggal_bayar->toDateString()))
                        : null,
                    'tanggal_kembali_aktual_label' => $tanggalAktual !== null ? $this->formatTanggalSingkat($tanggalAktual) : null,
                ];
            }
        }

        // Waitlist ordered by status (tersedia -> menunggu) then dosen priority -> tanggal_request -> id_waitlist
        $antreanRows = DB::table('waiting_list')
            ->join('anggota', 'waiting_list.id_anggota', '=', 'anggota.id_anggota')
            ->join('koleksi', 'waiting_list.id_buku', '=', 'koleksi.id_buku')
            ->whereIn('waiting_list.status', ['menunggu', 'tersedia'])
            ->when($search !== '', static function ($query) use ($search): void {
                $needle = '%'.$search.'%';
                $query->where(static function ($sub) use ($needle): void {
                    $sub->where('anggota.nim_nip', 'like', $needle)
                        ->orWhere('anggota.nama_lengkap', 'like', $needle)
                        ->orWhere('koleksi.judul', 'like', $needle);
                });
            })
            ->orderByRaw("CASE WHEN waiting_list.status = 'tersedia' THEN 0 ELSE 1 END ASC")
            ->orderByRaw("CASE WHEN anggota.jenis_anggota = 'dosen' THEN 0 ELSE 1 END ASC")
            ->orderBy('waiting_list.tanggal_request')
            ->orderBy('waiting_list.id_waitlist')
            ->select([
                'waiting_list.id_waitlist',
                'waiting_list.id_buku',
                'waiting_list.tanggal_request',
                'waiting_list.status',
                'anggota.nim_nip',
                'anggota.nama_lengkap',
                'anggota.jenis_anggota',
                'koleksi.judul',
                'koleksi.tersedia',
                'koleksi.jumlah_eksemplar',
            ])
            ->limit(150)
            ->get();

        $antrean = $antreanRows->map(fn (object $row): array => [
            'id_waitlist' => (int) $row->id_waitlist,
            'id_buku' => (int) $row->id_buku,
            'judul' => (string) $row->judul,
            'tersedia' => (int) $row->tersedia,
            'jumlah_eksemplar' => (int) $row->jumlah_eksemplar,
            'nim_nip' => (string) $row->nim_nip,
            'nama_lengkap' => (string) $row->nama_lengkap,
            'jenis_anggota' => (string) $row->jenis_anggota,
            'tanggal_request_label' => $row->tanggal_request !== null
                ? $this->formatTanggalSingkat($this->parseDate((string) $row->tanggal_request))
                : '—',
            'status' => (string) $row->status,
        ])->values()->all();

        // Compact options for manual borrowing form (eligible active borrowers & borrowable books)
        $peminjamOptions = Anggota::query()
            ->select(['id_anggota', 'nim_nip', 'nama_lengkap', 'jenis_anggota'])
            ->where('status_aktif', true)
            ->whereIn('jenis_anggota', ['mahasiswa', 'dosen'])
            ->orderBy('nama_lengkap')
            ->limit(100)
            ->get()
            ->map(static fn (Anggota $a): array => [
                'id_anggota' => $a->id_anggota,
                'nim_nip' => $a->nim_nip,
                'nama_lengkap' => $a->nama_lengkap,
                'jenis_anggota' => $a->jenis_anggota,
            ])
            ->values()
            ->all();

        $bukuOptions = Koleksi::query()
            ->select(['id_buku', 'judul', 'pengarang', 'jenis_koleksi', 'tersedia', 'jumlah_eksemplar', 'lokasi_rak'])
            ->whereIn('jenis_koleksi', ['buku_komputer', 'buku_umum'])
            ->where('tersedia', '>', 0)
            ->orderBy('judul')
            ->limit(100)
            ->get()
            ->map(static fn (Koleksi $k): array => [
                'id_buku' => (int) $k->id_buku,
                'judul' => $k->judul,
                'pengarang' => $k->pengarang ?? 'Anonim',
                'tersedia' => (int) $k->tersedia,
                'jumlah_eksemplar' => (int) $k->jumlah_eksemplar,
                'lokasi_rak' => $k->lokasi_rak,
            ])
            ->values()
            ->all();

        return Inertia::render('petugas/sirkulasi/index', [
            'activeTab' => $activeTab,
            'search' => $search,
            'pinjamanAktif' => $pinjamanAktif,
            'dendaList' => $dendaList,
            'riwayatPinjaman' => $riwayatPinjaman,
            'antrean' => $antrean,
            'peminjamOptions' => $peminjamOptions,
            'bukuOptions' => $bukuOptions,
            'ringkasan' => [
                'aktif_count' => count($pinjamanAktif),
                'terlambat_count' => $terlambatCount,
                'denda_belum_bayar_total' => $dendaBelumBayarTotal,
                'antrean_count' => count($antrean),
                'riwayat_count' => count($riwayatPinjaman),
            ],
            'hariIniIso' => $hariIni->toDateString(),
        ]);
    }

    public function pinjamManual(Request $request, LayananPeminjamanService $service): RedirectResponse
    {
        $petugas = $request->user('web');
        abort_unless($petugas instanceof Anggota && $petugas->isAktif() && $petugas->isPetugas(), 403);
        abort_unless(Gate::forUser($petugas)->allows('createManual', Peminjaman::class), 403);

        $validated = $request->validate([
            'nim_nip' => ['required', 'string', 'max:20'],
            'buku_ids' => ['required', 'array', 'min:1'],
            'buku_ids.*' => ['integer', 'min:1', 'distinct'],
        ], [
            'nim_nip.required' => 'NIM/NIP peminjam wajib dipilih.',
            'buku_ids.required' => 'Pilih minimal satu buku untuk dipinjam.',
            'buku_ids.min' => 'Pilih minimal satu buku untuk dipinjam.',
        ]);

        $nimNip = trim((string) $validated['nim_nip']);
        $anggota = Anggota::query()->where('nim_nip', $nimNip)->first();

        if (! $anggota instanceof Anggota || ! $anggota->bolehMeminjam()) {
            return back()->withErrors([
                'nim_nip' => 'Akun peminjam tidak ditemukan, nonaktif, atau tidak memiliki hak peminjaman.',
            ]);
        }

        /** @var list<int> $bukuIds */
        $bukuIds = array_values(array_map(static fn (mixed $id): int => (int) $id, $validated['buku_ids']));
        $sekarang = CarbonImmutable::now($this->kebijakan->zonaWaktu);
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;

        try {
            $tokenData = $service->terbitkanTokenManual($petugas, $anggota, $bukuIds, $sessionId, $sekarang);
            $hasil = $service->konfirmasiPinjamManual(
                petugas: $petugas,
                anggota: $anggota,
                token: $tokenData['token'],
                bukuIds: $bukuIds,
                sessionId: $sessionId,
                sekarang: $sekarang,
                ipAddress: $request->ip(),
            );
        } catch (PeminjamanDitolakException $exception) {
            return back()->withErrors(['pinjam_manual' => $exception->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Peminjaman manual {$hasil->idTransaksi} berhasil dicatat ({$hasil->jumlahBuku} buku).",
        ]);

        return to_route('petugas.sirkulasi.index', ['tab' => 'aktif']);
    }

    public function kembalikan(
        Request $request,
        string $idTransaksi,
        LayananPengembalianService $returnService,
        LayananAntreanService $antreanService,
    ): RedirectResponse {
        $petugas = $request->user('web');
        abort_unless($petugas instanceof Anggota && $petugas->isAktif() && $petugas->isPetugas(), 403);

        $peminjaman = Peminjaman::query()->findOrFail($idTransaksi);
        abort_unless(Gate::forUser($petugas)->allows('return', $peminjaman), 403);

        $validated = $request->validate([
            'kondisi_per_buku' => ['required', 'array', 'min:1'],
            'kondisi_per_buku.*' => ['required', 'string', 'in:baik,rusak_ringan,rusak_berat'],
        ], [
            'kondisi_per_buku.required' => 'Verifikasi kondisi fisik untuk seluruh buku wajib diisi.',
        ]);

        /** @var array<int, string> $kondisiMap */
        $kondisiMap = [];
        foreach ($validated['kondisi_per_buku'] as $idBuku => $kondisi) {
            $kondisiMap[(int) $idBuku] = (string) $kondisi;
        }

        $sekarang = CarbonImmutable::now($this->kebijakan->zonaWaktu);

        try {
            $hasil = $returnService->verifikasiDanKembalikan(
                petugas: $petugas,
                idTransaksi: $peminjaman->id_transaksi,
                kondisiPerBuku: $kondisiMap,
                tanggalKembaliAktual: $sekarang,
                ipAddress: $request->ip(),
            );
        } catch (PengembalianDitolakException $exception) {
            return back()->withErrors(['pengembalian' => $exception->getMessage()]);
        }

        if ($hasil->sudahDikembalikan) {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => "Transaksi {$hasil->idTransaksi} sudah pernah dikembalikan sebelumnya.",
            ]);

            return back();
        }

        // Alokasikan stok yang pulih ke antrean prioritas tertinggi (dosen -> tanggal_request -> id_waitlist)
        $dialokasikanCount = 0;
        foreach ($hasil->bukuDipulihkanKeStok as $idBukuPulih) {
            $next = $antreanService->alokasikanUntukBuku($idBukuPulih, $sekarang, $petugas, $request->ip());
            if ($next instanceof WaitingList) {
                $dialokasikanCount++;
            }
        }

        $ringkas = "Pengembalian {$hasil->idTransaksi} selesai (".count($hasil->bukuDipulihkanKeStok).' pulih stok';
        if ($hasil->bukuPerluPerbaikan !== []) {
            $ringkas .= ', '.count($hasil->bukuPerluPerbaikan).' ke perbaikan';
        }
        if ($hasil->nominalDenda > 0) {
            $ringkas .= ', denda Rp'.number_format($hasil->nominalDenda, 0, ',', '.');
        }
        if ($dialokasikanCount > 0) {
            $ringkas .= ", {$dialokasikanCount} antrean dialokasikan";
        }
        $ringkas .= ').';

        Inertia::flash('toast', ['type' => 'success', 'message' => $ringkas]);

        return back();
    }

    public function bayarDenda(
        Request $request,
        string $idTransaksi,
        LayananPengembalianService $returnService,
    ): RedirectResponse {
        $petugas = $request->user('web');
        abort_unless($petugas instanceof Anggota && $petugas->isAktif() && $petugas->isPetugas(), 403);

        $peminjaman = Peminjaman::query()->findOrFail($idTransaksi);
        abort_unless(Gate::forUser($petugas)->allows('payFine', $peminjaman), 403);

        $validated = $request->validate([
            'metode_pembayaran' => ['required', 'string', 'in:tunai,transfer'],
            'nominal_bayar' => ['nullable', 'integer', 'min:1'],
        ], [
            'metode_pembayaran.in' => 'Metode pembayaran hanya mendukung tunai atau transfer.',
        ]);

        $sekarang = CarbonImmutable::now($this->kebijakan->zonaWaktu);

        try {
            $hasil = $returnService->bayarDenda(
                petugas: $petugas,
                idTransaksi: $peminjaman->id_transaksi,
                metodePembayaran: (string) $validated['metode_pembayaran'],
                tanggalBayar: $sekarang,
                nominalBayar: isset($validated['nominal_bayar']) ? (int) $validated['nominal_bayar'] : null,
                ipAddress: $request->ip(),
            );
        } catch (PengembalianDitolakException $exception) {
            return back()->withErrors(['pembayaran' => $exception->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => $hasil->sudahLunas ? 'info' : 'success',
            'message' => $hasil->sudahLunas
                ? "Denda transaksi {$hasil->idTransaksi} sudah lunas sebelumnya."
                : 'Pelunasan denda Rp'.number_format($hasil->nominalDenda, 0, ',', '.')." ({$hasil->metodePembayaran}) berhasil dicatat.",
        ]);

        return back();
    }

    public function batalkanAntrean(
        Request $request,
        int $idWaitlist,
        LayananAntreanService $antreanService,
    ): RedirectResponse {
        $petugas = $request->user('web');
        abort_unless($petugas instanceof Anggota && $petugas->isAktif() && $petugas->isPetugas(), 403);

        $entry = WaitingList::query()->findOrFail($idWaitlist);
        abort_unless(Gate::forUser($petugas)->allows('cancel', $entry), 403);

        $sekarang = CarbonImmutable::now($this->kebijakan->zonaWaktu);

        try {
            $hasil = $antreanService->batalkanAntrean($petugas, $entry->id_waitlist, $sekarang, $request->ip());
        } catch (PerpanjanganAntreanDitolakException $exception) {
            return back()->withErrors(['antrean' => $exception->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'info',
            'message' => $hasil->penerimaBerikutnyaIdWaitlist !== null
                ? "Antrean #{$hasil->idWaitlist} dibatalkan dan slot dialokasikan ke antrean #{$hasil->penerimaBerikutnyaIdWaitlist}."
                : "Antrean #{$hasil->idWaitlist} dibatalkan.",
        ]);

        return back();
    }

    /**
     * @param  list<string>  $txIds
     * @return array<string, list<array{
     *     id_detail: int,
     *     id_buku: int,
     *     judul: string,
     *     kode_inventaris: string|null,
     *     kondisi_buku: string,
     *     status_detail: string
     * }>>
     */
    private function loadItemsByTx(array $txIds): array
    {
        if ($txIds === []) {
            return [];
        }

        $rows = DB::table('detail_peminjaman')
            ->join('koleksi', 'detail_peminjaman.id_buku', '=', 'koleksi.id_buku')
            ->leftJoin('eksemplar', 'detail_peminjaman.id_eksemplar', '=', 'eksemplar.id_eksemplar')
            ->whereIn('detail_peminjaman.id_transaksi', $txIds)
            ->orderBy('detail_peminjaman.id_detail')
            ->select([
                'detail_peminjaman.id_detail',
                'detail_peminjaman.id_transaksi',
                'detail_peminjaman.id_buku',
                'detail_peminjaman.kondisi_buku',
                'detail_peminjaman.status_detail',
                'koleksi.judul',
                'eksemplar.kode_inventaris',
            ])
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $txId = (string) $row->id_transaksi;
            $grouped[$txId][] = [
                'id_detail' => (int) $row->id_detail,
                'id_buku' => (int) $row->id_buku,
                'judul' => (string) $row->judul,
                'kode_inventaris' => $row->kode_inventaris !== null ? (string) $row->kode_inventaris : null,
                'kondisi_buku' => (string) ($row->kondisi_buku ?? 'baik'),
                'status_detail' => (string) ($row->status_detail ?? 'dipinjam'),
            ];
        }

        return $grouped;
    }

    private function parseDate(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, $this->kebijakan->zonaWaktu)->startOfDay();
    }

    private function formatTanggalSingkat(CarbonImmutable $date): string
    {
        $bulan = self::BULAN_SINGKAT[$date->month] ?? $date->format('M');

        return $date->day.' '.$bulan.' '.$date->year;
    }
}
