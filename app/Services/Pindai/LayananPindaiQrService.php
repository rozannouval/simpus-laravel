<?php

declare(strict_types=1);

namespace App\Services\Pindai;

use App\Domain\Qr\ParserQrKoleksi;
use App\Domain\Sirkulasi\AturanJenisKoleksi;
use App\Domain\Sirkulasi\EvaluasiKelayakanPinjam;
use App\Domain\Sirkulasi\KalenderKampus;
use App\Domain\Sirkulasi\KebijakanSirkulasi;
use App\Models\Anggota;
use App\Models\Koleksi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class LayananPindaiQrService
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
        'cover_image',
    ];

    private KebijakanSirkulasi $kebijakan;

    private AturanJenisKoleksi $aturanJenis;

    private KalenderKampus $kalender;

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

        $this->aturanJenis = new AturanJenisKoleksi;
        $this->kalender = new KalenderKampus($this->kebijakan);
        $this->evaluator = new EvaluasiKelayakanPinjam($this->kebijakan, $this->aturanJenis);
    }

    /**
     * Strictly read-only summary of borrowing rules for the authenticated member.
     *
     * @return array{
     *     jenis_anggota: string,
     *     tanggal_pinjam: string,
     *     tanggal_pinjam_label: string,
     *     tanggal_kembali_rencana: string,
     *     tanggal_kembali_label: string,
     *     durasi_label: string,
     *     kuota_maks: int,
     *     pinjaman_aktif: int,
     *     sisa_kuota: int,
     *     tunggakan_denda: int,
     *     tarif_denda_per_hari: int,
     *     maks_perpanjangan: int,
     *     adalah_simulasi_semester: bool,
     *     zona_waktu: string
     * }
     */
    public function ringkasanAturan(Anggota $anggota, CarbonImmutable $sekarang): array
    {
        $hariIni = $sekarang->setTimezone($this->kebijakan->zonaWaktu)->startOfDay();
        $adalahDosen = $anggota->jenis_anggota === 'dosen';
        $bolehPinjam = $anggota->bolehMeminjam();
        $akhirSemester = $adalahDosen ? $this->resolveAkhirSemesterUji($hariIni) : null;

        $jatuhTempo = $bolehPinjam
            ? $this->kalender->hitungJatuhTempo(
                $anggota->jenis_anggota,
                $hariIni,
                $akhirSemester,
            )
            : $hariIni;

        $pinjamanAktif = $this->countPinjamanAktif($anggota->id_anggota);
        $tunggakan = $this->sumTunggakanPositif($anggota->id_anggota);
        $kuotaMaks = $this->kebijakan->kuotaUntuk($anggota->jenis_anggota);

        return [
            'jenis_anggota' => $anggota->jenis_anggota,
            'tanggal_pinjam' => $hariIni->toDateString(),
            'tanggal_pinjam_label' => $this->formatTanggalId($hariIni),
            'tanggal_kembali_rencana' => $jatuhTempo->toDateString(),
            'tanggal_kembali_label' => $bolehPinjam ? $this->formatTanggalId($jatuhTempo) : '—',
            'durasi_label' => ! $bolehPinjam
                ? 'Pegawai belum memiliki kebijakan peminjaman otomatis'
                : ($adalahDosen
                    ? 'Hingga akhir semester (simulasi D04)'
                    : $this->kebijakan->durasiPinjamMahasiswaHari.' hari kalender'),
            'kuota_maks' => $kuotaMaks,
            'pinjaman_aktif' => $pinjamanAktif,
            'sisa_kuota' => max(0, $kuotaMaks - $pinjamanAktif),
            'tunggakan_denda' => $tunggakan,
            'tarif_denda_per_hari' => $adalahDosen ? 0 : $this->kebijakan->tarifDendaPerHariPerBuku,
            'maks_perpanjangan' => $adalahDosen ? 0 : $this->kebijakan->maksPerpanjanganMahasiswa,
            'adalah_simulasi_semester' => $adalahDosen,
            'zona_waktu' => $this->kebijakan->zonaWaktu,
        ];
    }

    /**
     * Strictly read-only QR lookup against real koleksi rows.
     *
     * @param  list<int>  $keranjangIds
     * @return array<string, mixed>
     */
    public function cariKode(
        Anggota $anggota,
        string $kodeRaw,
        array $keranjangIds,
        CarbonImmutable $sekarang,
    ): array {
        $parsed = ParserQrKoleksi::parse($kodeRaw);
        if (! $parsed->valid || $parsed->idBuku === null) {
            return [
                'http_status' => 422,
                'ok' => false,
                'kode_kesalahan' => $parsed->kodeKesalahan ?? 'FORMAT_TIDAK_VALID',
                'pesan' => $parsed->pesanKesalahan ?? 'Format kode QR tidak valid.',
            ];
        }

        $idBuku = $parsed->idBuku;
        $uniqueKeranjang = array_values(array_unique(array_map('intval', $keranjangIds)));

        if (in_array($idBuku, $uniqueKeranjang, true)) {
            return [
                'http_status' => 200,
                'ok' => false,
                'duplikat' => true,
                'kode_kesalahan' => 'DUPLIKAT_KERANJANG',
                'pesan' => 'Buku ini sudah ada di keranjang pinjam.',
            ];
        }

        $koleksi = Koleksi::query()
            ->select(self::PUBLIC_COLUMNS)
            ->find($idBuku);

        if (! $koleksi instanceof Koleksi) {
            return [
                'http_status' => 404,
                'ok' => false,
                'kode_kesalahan' => 'TIDAK_DITEMUKAN',
                'pesan' => 'Koleksi dengan kode tersebut tidak ditemukan di katalog perpustakaan.',
            ];
        }

        $ringkasan = $this->ringkasanAturan($anggota, $sekarang);
        $hasil = $this->evaluator->evaluasiPinjam(
            jenisAnggota: $anggota->jenis_anggota,
            statusAktif: $anggota->isAktif(),
            jumlahPinjamanAktif: $ringkasan['pinjaman_aktif'] + count($uniqueKeranjang),
            jumlahItemKeranjang: 1,
            nominalTunggakanBelumBayar: $ringkasan['tunggakan_denda'],
            daftarItem: [[
                'jenis_koleksi' => $koleksi->jenis_koleksi,
                'jumlah_eksemplar' => (int) $koleksi->jumlah_eksemplar,
                'tersedia' => (int) $koleksi->tersedia,
            ]],
        );

        $statusKelayakan = $this->klasifikasiStatusKelayakan(
            $anggota,
            $koleksi,
            $ringkasan['tunggakan_denda'],
            $ringkasan['pinjaman_aktif'] + count($uniqueKeranjang),
            $ringkasan['kuota_maks'],
        );

        return [
            'http_status' => 200,
            'ok' => true,
            'buku' => $this->mapBuku($koleksi),
            'kelayakan' => [
                'layak' => $hasil->diizinkan,
                'status' => $statusKelayakan,
                'alasan' => $hasil->alasan,
            ],
            'ringkasan_aturan' => $ringkasan,
        ];
    }

    /**
     * Strictly read-only cart preview validation across all selected book IDs.
     *
     * @param  list<int>  $bukuIds
     * @return array<string, mixed>
     */
    public function pratinjauKeranjang(
        Anggota $anggota,
        array $bukuIds,
        CarbonImmutable $sekarang,
    ): array {
        if ($bukuIds === []) {
            return [
                'http_status' => 422,
                'ok' => false,
                'alasan' => ['Keranjang peminjaman kosong.'],
            ];
        }

        $normalizedIds = array_map('intval', $bukuIds);
        if (count($normalizedIds) !== count(array_unique($normalizedIds))) {
            return [
                'http_status' => 422,
                'ok' => false,
                'alasan' => ['Terdapat judul buku duplikat di dalam keranjang.'],
            ];
        }

        $rows = Koleksi::query()
            ->select(self::PUBLIC_COLUMNS)
            ->whereIn('id_buku', $normalizedIds)
            ->get()
            ->keyBy('id_buku');

        $orderedBooks = [];
        $missingIds = [];
        foreach ($normalizedIds as $idBuku) {
            $found = $rows->get($idBuku);
            if (! $found instanceof Koleksi) {
                $missingIds[] = $idBuku;
            } else {
                $orderedBooks[] = $found;
            }
        }

        if ($missingIds !== []) {
            return [
                'http_status' => 422,
                'ok' => false,
                'alasan' => ['Sebagian koleksi tidak ditemukan di katalog: '.implode(', ', $missingIds).'.'],
            ];
        }

        $ringkasan = $this->ringkasanAturan($anggota, $sekarang);
        $daftarEvaluasi = array_map(static fn (Koleksi $row): array => [
            'jenis_koleksi' => $row->jenis_koleksi,
            'jumlah_eksemplar' => (int) $row->jumlah_eksemplar,
            'tersedia' => (int) $row->tersedia,
        ], $orderedBooks);

        $hasil = $this->evaluator->evaluasiPinjam(
            jenisAnggota: $anggota->jenis_anggota,
            statusAktif: $anggota->isAktif(),
            jumlahPinjamanAktif: $ringkasan['pinjaman_aktif'],
            jumlahItemKeranjang: count($orderedBooks),
            nominalTunggakanBelumBayar: $ringkasan['tunggakan_denda'],
            daftarItem: $daftarEvaluasi,
        );

        if (! $hasil->diizinkan) {
            return [
                'http_status' => 422,
                'ok' => false,
                'alasan' => $hasil->alasan,
                'ringkasan_aturan' => $ringkasan,
            ];
        }

        return [
            'http_status' => 200,
            'ok' => true,
            'jumlah_buku' => count($orderedBooks),
            'items' => array_map(fn (Koleksi $row): array => $this->mapBuku($row), $orderedBooks),
            'ringkasan_aturan' => $ringkasan,
            'siap_konfirmasi' => true,
            'catatan_tahap' => 'Pratinjau terverifikasi server tanpa mengubah stok atau transaksi. Tekan Konfirmasi pinjam untuk menyimpan transaksi secara atomik.',
        ];
    }

    public function resolveAkhirSemesterUji(CarbonImmutable $sekarang): CarbonImmutable
    {
        $configured = config('simpus.sirkulasi.akhir_semester_uji');
        if (is_string($configured) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $configured) === 1) {
            $parsed = CarbonImmutable::createFromFormat('Y-m-d', $configured, $this->kebijakan->zonaWaktu);
            if ($parsed instanceof CarbonImmutable && $parsed->startOfDay()->greaterThanOrEqualTo($sekarang->startOfDay())) {
                return $parsed->startOfDay();
            }
        }

        $year = $sekarang->year;
        $endDate = $sekarang->month <= 6
            ? CarbonImmutable::create($year, 6, 30, 0, 0, 0, $this->kebijakan->zonaWaktu)
            : CarbonImmutable::create($year, 12, 31, 0, 0, 0, $this->kebijakan->zonaWaktu);

        return $endDate->startOfDay();
    }

    private function countPinjamanAktif(string $idAnggota): int
    {
        return DB::table('detail_peminjaman')
            ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
            ->where('peminjaman.id_anggota', $idAnggota)
            ->whereIn('peminjaman.status', ['dipinjam', 'terlambat'])
            ->where('detail_peminjaman.status_detail', 'dipinjam')
            ->count();
    }

    private function sumTunggakanPositif(string $idAnggota): int
    {
        return (int) DB::table('denda')
            ->join('peminjaman', 'denda.id_transaksi', '=', 'peminjaman.id_transaksi')
            ->where('peminjaman.id_anggota', $idAnggota)
            ->where('denda.status_pembayaran', 'belum_bayar')
            ->where('denda.nominal_denda', '>', 0)
            ->sum('denda.nominal_denda');
    }

    private function klasifikasiStatusKelayakan(
        Anggota $anggota,
        Koleksi $koleksi,
        int $tunggakan,
        int $aktifPlusKeranjang,
        int $kuotaMaks,
    ): string {
        if (! $anggota->isAktif()) {
            return 'nonaktif';
        }

        if ($tunggakan > 0) {
            return 'tunggakan';
        }

        if ($this->aturanJenis->adalahDigital($koleksi->jenis_koleksi)) {
            return 'digital';
        }

        if ($this->aturanJenis->hanyaBacaDiTempat($koleksi->jenis_koleksi)) {
            return 'baca_di_tempat';
        }

        if (! $this->aturanJenis->stokFisikValid((int) $koleksi->jumlah_eksemplar, (int) $koleksi->tersedia)) {
            return 'stok_tidak_valid';
        }

        if ((int) $koleksi->tersedia <= 0) {
            return 'stok_habis';
        }

        if ($aktifPlusKeranjang + 1 > $kuotaMaks) {
            return 'kuota_penuh';
        }

        return 'layak';
    }

    /**
     * @return array{
     *     id_buku: int,
     *     kode_qr: string,
     *     judul: string,
     *     pengarang: string,
     *     isbn: string|null,
     *     jenis_koleksi: string,
     *     jenis_label: string,
     *     lokasi_rak: string|null,
     *     jumlah_eksemplar: int,
     *     tersedia: int,
     *     cover_image: string|null
     * }
     */
    private function mapBuku(Koleksi $koleksi): array
    {
        return [
            'id_buku' => (int) $koleksi->id_buku,
            'kode_qr' => $koleksi->kodeQr(),
            'judul' => $koleksi->judul,
            'pengarang' => $koleksi->pengarang ?? 'Anonim',
            'isbn' => $koleksi->isbn,
            'jenis_koleksi' => $koleksi->jenis_koleksi,
            'jenis_label' => Koleksi::JENIS_LABELS[$koleksi->jenis_koleksi] ?? $koleksi->jenis_koleksi,
            'lokasi_rak' => $koleksi->lokasi_rak,
            'jumlah_eksemplar' => (int) $koleksi->jumlah_eksemplar,
            'tersedia' => (int) $koleksi->tersedia,
            'cover_image' => $koleksi->coverUrl(),
        ];
    }

    private function formatTanggalId(CarbonImmutable $date): string
    {
        $bulan = self::BULAN_ID[$date->month] ?? $date->format('F');

        return $date->day.' '.$bulan.' '.$date->year;
    }
}
