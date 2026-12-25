<?php

namespace App\Http\Controllers;

use App\Domain\Sirkulasi\AturanJenisKoleksi;
use App\Domain\Sirkulasi\EvaluasiKelayakanPinjam;
use App\Domain\Sirkulasi\KalkulatorDenda;
use App\Domain\Sirkulasi\KebijakanSirkulasi;
use App\Models\Anggota;
use App\Models\Koleksi;
use App\Models\Peminjaman;
use App\Models\WaitingList;
use App\Services\Sirkulasi\LayananAntreanService;
use App\Services\Sirkulasi\LayananPerpanjanganService;
use App\Services\Sirkulasi\PerpanjanganAntreanDitolakException;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PinjamanSayaController extends Controller
{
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

    private KebijakanSirkulasi $kebijakan;

    private KalkulatorDenda $kalkulator;

    private EvaluasiKelayakanPinjam $evaluator;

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
        $this->evaluator = new EvaluasiKelayakanPinjam($this->kebijakan, new AturanJenisKoleksi);
    }

    public function index(Request $request): Response
    {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $validated = $request->validate([
            'tab' => ['nullable', 'string', 'in:aktif,riwayat,antrean,denda'],
        ]);
        $activeTab = (string) ($validated['tab'] ?? 'aktif');

        $sekarang = CarbonImmutable::now($this->kebijakan->zonaWaktu);
        $hariIni = $sekarang->startOfDay();

        $allLoans = Peminjaman::query()
            ->where('id_anggota', $anggota->id_anggota)
            ->orderByDesc('tanggal_pinjam')
            ->orderByDesc('created_at')
            ->orderByDesc('id_transaksi')
            ->get();

        $allTxIds = array_values($allLoans
            ->pluck('id_transaksi')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all());

        $itemsByTx = $this->loadItemsByTransactionIds($allTxIds);

        // Collect active borrowed book IDs to check waitlist entries by OTHER members in one query
        $activeLoansRaw = $allLoans->filter(
            static fn (Peminjaman $loan): bool => in_array($loan->status, ['dipinjam', 'terlambat'], true),
        );
        /** @var list<int> $activeBookIds */
        $activeBookIds = [];
        foreach ($activeLoansRaw as $loan) {
            foreach ($itemsByTx[$loan->id_transaksi] ?? [] as $item) {
                $activeBookIds[] = $item['id_buku'];
            }
        }
        $activeBookIds = array_values(array_unique($activeBookIds));

        /** @var array<int, bool> $hasOtherWaitlist */
        $hasOtherWaitlist = [];
        if ($activeBookIds !== []) {
            $waitRows = DB::table('waiting_list')
                ->whereIn('id_buku', $activeBookIds)
                ->whereIn('status', ['menunggu', 'tersedia'])
                ->where('id_anggota', '!=', $anggota->id_anggota)
                ->distinct()
                ->pluck('id_buku');
            foreach ($waitRows as $bukuId) {
                $hasOtherWaitlist[(int) $bukuId] = true;
            }
        }

        // Unpaid fines total
        $dendaRows = DB::table('denda')
            ->join('peminjaman', 'denda.id_transaksi', '=', 'peminjaman.id_transaksi')
            ->where('peminjaman.id_anggota', $anggota->id_anggota)
            ->orderByDesc('denda.created_at')
            ->orderByDesc('denda.id_denda')
            ->select([
                'denda.id_denda',
                'denda.id_transaksi',
                'denda.jumlah_hari_terlambat',
                'denda.nominal_denda',
                'denda.tanggal_bayar',
                'denda.metode_pembayaran',
                'denda.status_pembayaran',
                'peminjaman.tanggal_pinjam',
                'peminjaman.tanggal_kembali_rencana',
                'peminjaman.tanggal_kembali_aktual',
            ])
            ->get();

        $dendaBelumBayarTotal = 0;
        $dendaLunasTotal = 0;
        $dendaList = [];

        foreach ($dendaRows as $row) {
            $nominal = (int) round((float) $row->nominal_denda);
            $statusPembayaran = (string) $row->status_pembayaran;
            if ($statusPembayaran === 'belum_bayar' && $nominal > 0) {
                $dendaBelumBayarTotal += $nominal;
            } elseif ($statusPembayaran === 'lunas' && $nominal > 0) {
                $dendaLunasTotal += $nominal;
            }

            $dendaList[] = [
                'id_denda' => (int) $row->id_denda,
                'id_transaksi' => (string) $row->id_transaksi,
                'tanggal_pinjam_label' => $this->formatTanggalSingkat($this->parseDate((string) $row->tanggal_pinjam)),
                'tanggal_kembali_rencana_label' => $this->formatTanggalSingkat($this->parseDate((string) $row->tanggal_kembali_rencana)),
                'tanggal_kembali_aktual_label' => $row->tanggal_kembali_aktual !== null
                    ? $this->formatTanggalSingkat($this->parseDate((string) $row->tanggal_kembali_aktual))
                    : null,
                'jumlah_hari_terlambat' => (int) $row->jumlah_hari_terlambat,
                'nominal_denda' => $nominal,
                'tarif_per_hari' => $anggota->jenis_anggota === 'dosen' ? 0 : $this->kebijakan->tarifDendaPerHariPerBuku,
                'status_pembayaran' => $statusPembayaran,
                'tanggal_bayar_label' => $row->tanggal_bayar !== null
                    ? $this->formatTanggalId($this->parseDate((string) $row->tanggal_bayar))
                    : null,
                'metode_pembayaran' => $row->metode_pembayaran !== null ? (string) $row->metode_pembayaran : null,
                'items' => $itemsByTx[(string) $row->id_transaksi] ?? [],
            ];
        }

        $pinjamanAktif = [];
        $riwayatPinjaman = [];
        $activeBookCount = 0;
        $terlambatCount = 0;

        foreach ($allLoans as $loan) {
            $items = $itemsByTx[$loan->id_transaksi] ?? [];
            $tanggalPinjam = $this->parseDate($loan->tanggal_pinjam->toDateString());
            $jatuhTempo = $this->parseDate($loan->tanggal_kembali_rencana->toDateString());
            $tanggalAktual = $loan->tanggal_kembali_aktual !== null
                ? $this->parseDate($loan->tanggal_kembali_aktual->toDateString())
                : null;

            if (in_array($loan->status, ['dipinjam', 'terlambat'], true)) {
                $openItems = array_values(array_filter(
                    $items,
                    static fn (array $item): bool => $item['status_detail'] === 'dipinjam',
                ));
                $activeBookCount += count($openItems);

                $diffDays = (int) $hariIni->diffInDays($jatuhTempo, false);
                $statusEfektif = $diffDays < 0 ? 'terlambat' : $loan->status;
                if ($statusEfektif === 'terlambat') {
                    $terlambatCount++;
                }

                $kembaliDates = array_fill(0, max(1, count($openItems)), $hariIni);
                $kalkulasi = $this->kalkulator->hitung($anggota->jenis_anggota, $jatuhTempo, $kembaliDates);

                $adaAntreanOrangLain = false;
                foreach ($openItems as $item) {
                    if ($hasOtherWaitlist[$item['id_buku']] ?? false) {
                        $adaAntreanOrangLain = true;
                        break;
                    }
                }

                $evaluasiExtend = $this->evaluator->evaluasiPerpanjangan(
                    jenisAnggota: $anggota->jenis_anggota,
                    statusAktif: $anggota->isAktif(),
                    statusTransaksi: $statusEfektif,
                    jumlahExtendSaatIni: (int) $loan->jumlah_extend,
                    nominalTunggakanBelumBayar: $dendaBelumBayarTotal,
                    adaAntreanAnggotaLain: $adaAntreanOrangLain,
                    jatuhTempoSaatIni: $jatuhTempo,
                    tanggalSekarang: $hariIni,
                );

                $alasanExtend = $evaluasiExtend->alasan;
                if ($anggota->jenis_anggota === 'dosen') {
                    $alasanExtend[] = 'Perpanjangan dosen memerlukan penetapan akhir semester oleh petugas (keputusan D04).';
                }
                if (count($openItems) !== count($items)) {
                    $alasanExtend[] = 'Sebagian buku dalam transaksi ini sudah dikembalikan.';
                }
                $bisaDiperpanjang = $alasanExtend === [];

                $pinjamanAktif[] = [
                    'id_transaksi' => $loan->id_transaksi,
                    'tanggal_pinjam' => $tanggalPinjam->toDateString(),
                    'tanggal_pinjam_label' => $this->formatTanggalId($tanggalPinjam),
                    'tanggal_kembali_rencana' => $jatuhTempo->toDateString(),
                    'tanggal_kembali_label' => $this->formatTanggalId($jatuhTempo),
                    'kembali_ringkas' => $this->formatDueLabel($jatuhTempo, $diffDays),
                    'sisa_hari' => $diffDays,
                    'status' => $loan->status,
                    'status_efektif' => $statusEfektif,
                    'jumlah_extend' => (int) $loan->jumlah_extend,
                    'maks_extend' => $anggota->jenis_anggota === 'dosen' ? 0 : $this->kebijakan->maksPerpanjanganMahasiswa,
                    'metode_deteksi' => $loan->metode_deteksi,
                    'estimasi_denda_berjalan' => $kalkulasi['nominal'],
                    'hari_terlambat_berjalan' => $this->kalkulator->hitungHariTerlambat($jatuhTempo, $hariIni),
                    'bisa_diperpanjang' => $bisaDiperpanjang,
                    'alasan_perpanjangan_diblokir' => $alasanExtend,
                    'items' => $items,
                ];
            } else {
                $riwayatPinjaman[] = [
                    'id_transaksi' => $loan->id_transaksi,
                    'tanggal_pinjam_label' => $this->formatTanggalId($tanggalPinjam),
                    'tanggal_kembali_rencana_label' => $this->formatTanggalId($jatuhTempo),
                    'tanggal_kembali_aktual_label' => $tanggalAktual !== null
                        ? $this->formatTanggalId($tanggalAktual)
                        : null,
                    'status' => $loan->status,
                    'metode_deteksi' => $loan->metode_deteksi,
                    'total_denda' => (int) round((float) $loan->total_denda),
                    'status_denda' => $loan->status_denda,
                    'items' => $items,
                ];
            }
        }

        // Member waitlist rows
        $antreanRows = DB::table('waiting_list')
            ->join('koleksi', 'waiting_list.id_buku', '=', 'koleksi.id_buku')
            ->where('waiting_list.id_anggota', $anggota->id_anggota)
            ->orderByDesc('waiting_list.tanggal_request')
            ->orderByDesc('waiting_list.id_waitlist')
            ->select([
                'waiting_list.id_waitlist',
                'waiting_list.id_buku',
                'waiting_list.tanggal_request',
                'waiting_list.status',
                'waiting_list.batas_pengambilan',
                'koleksi.judul',
                'koleksi.pengarang',
                'koleksi.jenis_koleksi',
                'koleksi.lokasi_rak',
                'koleksi.tersedia',
                'koleksi.jumlah_eksemplar',
                'koleksi.cover_image',
            ])
            ->get();

        $antrean = $antreanRows->map(function (object $row): array {
            $tanggalRequest = $row->tanggal_request !== null
                ? $this->formatTanggalId($this->parseDate((string) $row->tanggal_request))
                : '—';

            return [
                'id_waitlist' => (int) $row->id_waitlist,
                'id_buku' => (int) $row->id_buku,
                'judul' => (string) $row->judul,
                'pengarang' => (string) ($row->pengarang ?? 'Anonim'),
                'jenis_koleksi' => (string) $row->jenis_koleksi,
                'lokasi_rak' => $row->lokasi_rak !== null ? (string) $row->lokasi_rak : null,
                'tersedia' => (int) $row->tersedia,
                'jumlah_eksemplar' => (int) $row->jumlah_eksemplar,
                'cover_image' => Koleksi::resolveCoverUrl($row->cover_image !== null ? (string) $row->cover_image : null),
                'tanggal_request_label' => $tanggalRequest,
                'status' => (string) $row->status,
                'batas_pengambilan' => $row->batas_pengambilan !== null ? (string) $row->batas_pengambilan : null,
            ];
        })->values()->all();

        $kuotaMaks = $this->kebijakan->kuotaUntuk($anggota->jenis_anggota);

        return Inertia::render('pinjaman/index', [
            'activeTab' => $activeTab,
            'pinjamanAktif' => $pinjamanAktif,
            'riwayatPinjaman' => $riwayatPinjaman,
            'antrean' => $antrean,
            'denda' => $dendaList,
            'ringkasan' => [
                'aktif_count' => count($pinjamanAktif),
                'buku_aktif_count' => $activeBookCount,
                'terlambat_count' => $terlambatCount,
                'riwayat_count' => count($riwayatPinjaman),
                'antrean_count' => count($antrean),
                'denda_belum_bayar_total' => $dendaBelumBayarTotal,
                'denda_lunas_total' => $dendaLunasTotal,
                'kuota_maks' => $kuotaMaks,
                'sisa_kuota' => max(0, $kuotaMaks - $activeBookCount),
            ],
        ]);
    }

    public function show(Request $request, string $idTransaksi): Response
    {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $peminjaman = Peminjaman::query()
            ->with(['petugas:id_anggota,nama_lengkap', 'denda'])
            ->findOrFail($idTransaksi);

        abort_unless(Gate::forUser($anggota)->allows('view', $peminjaman), 403);

        $itemsByTx = $this->loadItemsByTransactionIds([$peminjaman->id_transaksi]);
        $items = $itemsByTx[$peminjaman->id_transaksi] ?? [];

        $hariIni = CarbonImmutable::now($this->kebijakan->zonaWaktu)->startOfDay();
        $tanggalPinjam = $this->parseDate($peminjaman->tanggal_pinjam->toDateString());
        $jatuhTempo = $this->parseDate($peminjaman->tanggal_kembali_rencana->toDateString());
        $tanggalAktual = $peminjaman->tanggal_kembali_aktual !== null
            ? $this->parseDate($peminjaman->tanggal_kembali_aktual->toDateString())
            : null;

        $isOpen = in_array($peminjaman->status, ['dipinjam', 'terlambat'], true);
        $diffDays = (int) $hariIni->diffInDays($jatuhTempo, false);
        $statusEfektif = $isOpen && $diffDays < 0 ? 'terlambat' : $peminjaman->status;

        $openItems = array_values(array_filter(
            $items,
            static fn (array $item): bool => $item['status_detail'] === 'dipinjam',
        ));
        $openCount = count($openItems);
        $estimasiDenda = 0;
        $hariTerlambatBerjalan = 0;
        $bisaDiperpanjang = false;
        $alasanExtend = [];
        if ($isOpen) {
            $hariTerlambatBerjalan = $this->kalkulator->hitungHariTerlambat($jatuhTempo, $hariIni);
            $estimasi = $this->kalkulator->hitung(
                $anggota->jenis_anggota,
                $jatuhTempo,
                array_fill(0, max(1, $openCount), $hariIni),
            );
            $estimasiDenda = $estimasi['nominal'];

            $bookIds = array_values(array_unique(array_map(static fn (array $item): int => $item['id_buku'], $openItems)));
            $adaAntreanLain = $bookIds !== [] && DB::table('waiting_list')
                ->whereIn('id_buku', $bookIds)
                ->whereIn('status', ['menunggu', 'tersedia'])
                ->where('id_anggota', '!=', $peminjaman->id_anggota)
                ->exists();

            $tunggakan = (int) DB::table('denda')
                ->join('peminjaman', 'denda.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->where('peminjaman.id_anggota', $peminjaman->id_anggota)
                ->where('denda.status_pembayaran', 'belum_bayar')
                ->where('denda.nominal_denda', '>', 0)
                ->sum('denda.nominal_denda');

            $evaluasiExtend = $this->evaluator->evaluasiPerpanjangan(
                jenisAnggota: $anggota->jenis_anggota,
                statusAktif: $anggota->isAktif(),
                statusTransaksi: $statusEfektif,
                jumlahExtendSaatIni: (int) $peminjaman->jumlah_extend,
                nominalTunggakanBelumBayar: $tunggakan,
                adaAntreanAnggotaLain: $adaAntreanLain,
                jatuhTempoSaatIni: $jatuhTempo,
                tanggalSekarang: $hariIni,
            );
            $alasanExtend = $evaluasiExtend->alasan;
            if ($peminjaman->id_anggota !== $anggota->id_anggota) {
                $alasanExtend[] = 'Hanya peminjam pemilik transaksi yang dapat memperpanjang.';
            }
            if ($anggota->jenis_anggota === 'dosen') {
                $alasanExtend[] = 'Perpanjangan dosen memerlukan penetapan akhir semester oleh petugas (keputusan D04).';
            }
            if ($openCount !== count($items)) {
                $alasanExtend[] = 'Sebagian buku dalam transaksi ini sudah dikembalikan.';
            }
            $bisaDiperpanjang = $alasanExtend === [];
        }

        $dendaModel = $peminjaman->denda;
        $dendaPayload = $dendaModel !== null ? [
            'id_denda' => (int) $dendaModel->id_denda,
            'jumlah_hari_terlambat' => (int) $dendaModel->jumlah_hari_terlambat,
            'nominal_denda' => (int) round((float) $dendaModel->nominal_denda),
            'status_pembayaran' => (string) $dendaModel->status_pembayaran,
            'tanggal_bayar_label' => $dendaModel->tanggal_bayar !== null
                ? $this->formatTanggalId($this->parseDate($dendaModel->tanggal_bayar->toDateString()))
                : null,
            'metode_pembayaran' => $dendaModel->metode_pembayaran !== null ? (string) $dendaModel->metode_pembayaran : null,
        ] : null;

        return Inertia::render('pinjaman/show', [
            'bukti' => [
                'id_transaksi' => $peminjaman->id_transaksi,
                'status' => $peminjaman->status,
                'status_efektif' => $statusEfektif,
                'metode_deteksi' => $peminjaman->metode_deteksi,
                'petugas_nama' => $peminjaman->petugas?->nama_lengkap,
                'tanggal_pinjam' => $tanggalPinjam->toDateString(),
                'tanggal_pinjam_label' => $this->formatTanggalId($tanggalPinjam),
                'tanggal_kembali_rencana' => $jatuhTempo->toDateString(),
                'tanggal_kembali_label' => $this->formatTanggalId($jatuhTempo),
                'tanggal_kembali_aktual_label' => $tanggalAktual !== null
                    ? $this->formatTanggalId($tanggalAktual)
                    : null,
                'kembali_ringkas' => $isOpen ? $this->formatDueLabel($jatuhTempo, $diffDays) : null,
                'jumlah_extend' => (int) $peminjaman->jumlah_extend,
                'maks_extend' => $anggota->jenis_anggota === 'dosen' ? 0 : $this->kebijakan->maksPerpanjanganMahasiswa,
                'bisa_diperpanjang' => $bisaDiperpanjang,
                'alasan_perpanjangan_diblokir' => $alasanExtend,
                'total_denda' => (int) round((float) $peminjaman->total_denda),
                'status_denda' => $peminjaman->status_denda,
                'estimasi_denda_berjalan' => $estimasiDenda,
                'hari_terlambat_berjalan' => $hariTerlambatBerjalan,
                'tarif_denda_per_hari' => $anggota->jenis_anggota === 'dosen' ? 0 : $this->kebijakan->tarifDendaPerHariPerBuku,
                'anggota' => [
                    'nama_lengkap' => $anggota->nama_lengkap,
                    'nim_nip' => $anggota->nim_nip,
                    'jenis_anggota' => $anggota->jenis_anggota,
                    'jurusan_prodi' => $anggota->jurusan_prodi,
                ],
                'items' => $items,
                'denda' => $dendaPayload,
            ],
        ]);
    }

    public function perpanjang(
        Request $request,
        string $idTransaksi,
        LayananPerpanjanganService $service,
    ): RedirectResponse {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $peminjaman = Peminjaman::query()->findOrFail($idTransaksi);
        abort_unless(Gate::forUser($anggota)->allows('extend', $peminjaman), 403);

        $sekarang = CarbonImmutable::now($this->kebijakan->zonaWaktu);

        try {
            $hasil = $service->perpanjang($anggota, $peminjaman->id_transaksi, $sekarang, null, $request->ip());
        } catch (PerpanjanganAntreanDitolakException $exception) {
            return back()->withErrors(['perpanjangan' => $exception->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Pinjaman {$hasil->idTransaksi} diperpanjang hingga ".$this->formatTanggalId($this->parseDate($hasil->tanggalKembaliBaru)).'.',
        ]);

        return back();
    }

    public function daftarAntrean(
        Request $request,
        LayananAntreanService $service,
    ): RedirectResponse {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);
        abort_unless(Gate::forUser($anggota)->allows('create', WaitingList::class), 403);

        $validated = $request->validate([
            'id_buku' => ['required', 'integer', 'min:1'],
        ]);

        $sekarang = CarbonImmutable::now($this->kebijakan->zonaWaktu);

        try {
            $hasil = $service->daftarAntrean($anggota, (int) $validated['id_buku'], $sekarang, $request->ip());
        } catch (PerpanjanganAntreanDitolakException $exception) {
            return back()->withErrors(['antrean' => $exception->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => $hasil->sudahAda ? 'info' : 'success',
            'message' => $hasil->sudahAda
                ? 'Anda sudah terdaftar pada antrean buku ini.'
                : 'Berhasil masuk daftar antrean buku.',
        ]);

        return to_route('pinjaman.index', ['tab' => 'antrean']);
    }

    public function batalkanAntrean(
        Request $request,
        int $idWaitlist,
        LayananAntreanService $service,
    ): RedirectResponse {
        $anggota = $request->user('web');
        abort_unless($anggota instanceof Anggota, 403);

        $entry = WaitingList::query()->findOrFail($idWaitlist);
        abort_unless(Gate::forUser($anggota)->allows('cancel', $entry), 403);

        $sekarang = CarbonImmutable::now($this->kebijakan->zonaWaktu);

        try {
            $hasil = $service->batalkanAntrean($anggota, $entry->id_waitlist, $sekarang, $request->ip());
        } catch (PerpanjanganAntreanDitolakException $exception) {
            return back()->withErrors(['antrean' => $exception->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'info',
            'message' => $hasil->sudahDibatalkan
                ? 'Antrean ini sudah dibatalkan sebelumnya.'
                : 'Antrean berhasil dibatalkan.',
        ]);

        return back();
    }

    /**
     * @param  list<string>  $txIds
     * @return array<string, list<array{
     *     id_detail: int,
     *     id_buku: int,
     *     judul: string,
     *     pengarang: string,
     *     jenis_koleksi: string,
     *     lokasi_rak: string|null,
     *     cover_image: string|null,
     *     kondisi_buku: string,
     *     status_detail: string,
     *     tanggal_kembali_aktual_label: string|null
     * }>>
     */
    private function loadItemsByTransactionIds(array $txIds): array
    {
        if ($txIds === []) {
            return [];
        }

        $rows = DB::table('detail_peminjaman')
            ->join('koleksi', 'detail_peminjaman.id_buku', '=', 'koleksi.id_buku')
            ->whereIn('detail_peminjaman.id_transaksi', $txIds)
            ->orderBy('detail_peminjaman.id_detail')
            ->select([
                'detail_peminjaman.id_detail',
                'detail_peminjaman.id_transaksi',
                'detail_peminjaman.id_buku',
                'detail_peminjaman.kondisi_buku',
                'detail_peminjaman.status_detail',
                'detail_peminjaman.tanggal_kembali_aktual',
                'koleksi.judul',
                'koleksi.pengarang',
                'koleksi.jenis_koleksi',
                'koleksi.lokasi_rak',
                'koleksi.cover_image',
            ])
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $txId = (string) $row->id_transaksi;
            $grouped[$txId][] = [
                'id_detail' => (int) $row->id_detail,
                'id_buku' => (int) $row->id_buku,
                'judul' => (string) $row->judul,
                'pengarang' => (string) ($row->pengarang ?? 'Anonim'),
                'jenis_koleksi' => (string) $row->jenis_koleksi,
                'lokasi_rak' => $row->lokasi_rak !== null ? (string) $row->lokasi_rak : null,
                'cover_image' => Koleksi::resolveCoverUrl($row->cover_image !== null ? (string) $row->cover_image : null),
                'kondisi_buku' => (string) ($row->kondisi_buku ?? 'baik'),
                'status_detail' => (string) ($row->status_detail ?? 'dipinjam'),
                'tanggal_kembali_aktual_label' => $row->tanggal_kembali_aktual !== null
                    ? $this->formatTanggalId($this->parseDate((string) $row->tanggal_kembali_aktual))
                    : null,
            ];
        }

        return $grouped;
    }

    private function parseDate(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, $this->kebijakan->zonaWaktu)->startOfDay();
    }

    private function formatTanggalId(CarbonImmutable $date): string
    {
        $bulan = self::BULAN_ID[$date->month] ?? $date->format('F');

        return $date->day.' '.$bulan.' '.$date->year;
    }

    private function formatTanggalSingkat(CarbonImmutable $date): string
    {
        $bulan = self::BULAN_SINGKAT[$date->month] ?? $date->format('M');

        return $date->day.' '.$bulan.' '.$date->year;
    }

    private function formatDueLabel(CarbonImmutable $dueDate, int $diffDays): string
    {
        $shortDate = $dueDate->day.' '.(self::BULAN_SINGKAT[$dueDate->month] ?? $dueDate->format('M'));

        if ($diffDays < 0) {
            return 'Terlambat '.abs($diffDays).' hari · '.$shortDate;
        }

        if ($diffDays === 0) {
            return 'Jatuh tempo hari ini · '.$shortDate;
        }

        return 'Kembali '.$shortDate.' · '.$diffDays.' hari lagi';
    }
}
