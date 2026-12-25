<?php

declare(strict_types=1);

namespace App\Services\Digital;

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Koleksi;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class LayananBerkasDigitalService
{
    private string $diskName;

    private int $maxUnduhMahasiswaPerHari;

    /**
     * @var list<string>
     */
    private array $ekstensiDiizinkan;

    private string $zonaWaktu;

    public function __construct()
    {
        $cfg = (array) config('simpus.digital', []);
        $this->diskName = (string) ($cfg['disk'] ?? 'digital');
        $this->maxUnduhMahasiswaPerHari = max(0, (int) ($cfg['max_unduh_mahasiswa_per_hari'] ?? 2));
        $extList = $cfg['ekstensi_diizinkan'] ?? ['pdf'];
        $this->ekstensiDiizinkan = is_array($extList)
            ? array_values(array_map(static fn (mixed $e): string => strtolower(trim((string) $e)), $extList))
            : ['pdf'];
        $this->zonaWaktu = (string) config('simpus.sirkulasi.zona_waktu', 'Asia/Jakarta');
    }

    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName);
    }

    /**
     * Normalisasi dan validasi ketat path relatif di dalam disk privat digital.
     * Menolak URL, path absolut, traversal "..", backslash, null byte, dan ekstensi tak diizinkan.
     */
    public function resolveSafeRelativePath(?string $storedPath): ?string
    {
        if (! is_string($storedPath)) {
            return null;
        }

        $trimmed = trim($storedPath);
        if ($trimmed === '' || str_contains($trimmed, "\0")) {
            return null;
        }

        // Tolak URL scheme, backslash, path absolut Unix/Windows
        if (
            str_contains($trimmed, '://')
            || str_contains($trimmed, '\\')
            || str_starts_with($trimmed, '/')
            || preg_match('/^[A-Za-z]:/', $trimmed) === 1
        ) {
            return null;
        }

        $segments = explode('/', $trimmed);
        $cleanSegments = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
            if (preg_match('/^[A-Za-z0-9._-]+$/', $segment) !== 1) {
                return null;
            }
            $cleanSegments[] = $segment;
        }

        $relative = implode('/', $cleanSegments);
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        if ($extension === '' || ! in_array($extension, $this->ekstensiDiizinkan, true)) {
            return null;
        }

        return $relative;
    }

    /**
     * Verifikasi keberadaan file aman dan cegah symlink escape dari root disk digital.
     */
    public function resolveExistingSafePath(Koleksi $koleksi): ?string
    {
        $relative = $this->resolveSafeRelativePath($koleksi->digital_file_path);
        if ($relative === null) {
            return null;
        }

        $disk = $this->disk();
        if (! $disk->exists($relative)) {
            return null;
        }

        $rootReal = realpath($disk->path(''));
        $fileReal = realpath($disk->path($relative));

        if ($rootReal === false || $fileReal === false) {
            return null;
        }

        $prefix = rtrim($rootReal, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if (! str_starts_with($fileReal, $prefix)) {
            return null;
        }

        return $relative;
    }

    /**
     * @return array{batas: int|null, terpakai: int, sisa: int|null, boleh: bool}
     */
    public function cekKuotaUnduhHarian(Anggota $anggota, CarbonImmutable $sekarang): array
    {
        if ($anggota->isDosen()) {
            return [
                'batas' => null,
                'terpakai' => 0,
                'sisa' => null,
                'boleh' => true,
            ];
        }

        if (! $anggota->isMahasiswa()) {
            return [
                'batas' => 0,
                'terpakai' => 0,
                'sisa' => 0,
                'boleh' => false,
            ];
        }

        $hariIniWib = $sekarang->setTimezone($this->zonaWaktu);
        $mulai = $hariIniWib->startOfDay();
        $akhir = $hariIniWib->endOfDay();

        $terpakai = AuditLog::query()
            ->where('id_anggota', $anggota->id_anggota)
            ->where('aksi', 'unduh_digital')
            ->whereBetween('timestamp', [$mulai, $akhir])
            ->count();

        $sisa = max(0, $this->maxUnduhMahasiswaPerHari - $terpakai);

        return [
            'batas' => $this->maxUnduhMahasiswaPerHari,
            'terpakai' => $terpakai,
            'sisa' => $sisa,
            'boleh' => $sisa > 0,
        ];
    }

    public function buildDownloadFilename(Koleksi $koleksi, string $safePath): string
    {
        $ext = strtolower(pathinfo($safePath, PATHINFO_EXTENSION)) ?: 'pdf';
        $slug = Str::slug($koleksi->judul);

        return ($slug !== '' ? Str::limit($slug, 80, '') : 'koleksi-'.$koleksi->id_buku).'.'.$ext;
    }

    public function catatAksesAudit(
        Anggota $anggota,
        Koleksi $koleksi,
        string $aksi,
        ?string $ipAddress,
        CarbonImmutable $sekarang,
    ): void {
        $label = $aksi === 'unduh_digital' ? 'Unduh' : 'Baca daring';

        // Jangan pernah menulis digital_file_path mentah ke audit log
        AuditLog::query()->create([
            'id_anggota' => $anggota->id_anggota,
            'id_pengguna_internal' => null,
            'aksi' => $aksi,
            'deskripsi' => sprintf('%s koleksi digital ID %d ("%s").', $label, (int) $koleksi->id_buku, $koleksi->judul),
            'timestamp' => $sekarang,
            'ip_address' => $ipAddress,
        ]);
    }

    /**
     * Metadata aman untuk UI katalog/show (tanpa membocorkan digital_file_path).
     *
     * @return array{
     *     tersedia_berkas: bool,
     *     boleh_baca: bool,
     *     boleh_unduh: bool,
     *     batas_unduh_harian: int|null,
     *     sisa_unduh_harian: int|null,
     *     catatan_lisensi: string
     * }
     */
    public function bangunInfoAkses(?Anggota $anggota, Koleksi $koleksi, CarbonImmutable $sekarang): array
    {
        $tersedia = $this->resolveExistingSafePath($koleksi) !== null;
        if (! $anggota instanceof Anggota || ! $anggota->isAktif()) {
            return [
                'tersedia_berkas' => $tersedia,
                'boleh_baca' => false,
                'boleh_unduh' => false,
                'batas_unduh_harian' => null,
                'sisa_unduh_harian' => null,
                'catatan_lisensi' => 'Masuk dengan akun kampus aktif untuk mengakses koleksi digital.',
            ];
        }

        $bolehBaca = $anggota->isMahasiswa() || $anggota->isDosen() || $anggota->isPetugas();
        $kuota = $this->cekKuotaUnduhHarian($anggota, $sekarang);

        $catatan = $anggota->isDosen()
            ? 'Dosen dapat mengunduh penuh dengan batas cetak sesuai lisensi koleksi.'
            : ($anggota->isMahasiswa()
                ? "Mahasiswa dapat membaca daring tanpa batas; unduhan dibatasi {$this->maxUnduhMahasiswaPerHari} kali/hari (parameter uji D08)."
                : 'Akses unduhan penuh khusus mahasiswa dan dosen.');

        return [
            'tersedia_berkas' => $tersedia,
            'boleh_baca' => $bolehBaca,
            'boleh_unduh' => $kuota['boleh'],
            'batas_unduh_harian' => $kuota['batas'],
            'sisa_unduh_harian' => $kuota['sisa'],
            'catatan_lisensi' => $catatan,
        ];
    }
}
