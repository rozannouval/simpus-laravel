<?php

declare(strict_types=1);

namespace App\Domain\Laporan;

use App\Services\Laporan\LayananLaporanPerpustakaanService;

/**
 * Generator PDF 1.4 murni PHP (Helvetica / Helvetica-Bold, ukuran A4) tanpa dependensi eksternal.
 *
 * @phpstan-import-type LaporanPayload from LayananLaporanPerpustakaanService
 */
final class GeneratorLaporanPdf
{
    private const PAGE_WIDTH = 595;

    private const PAGE_HEIGHT = 842;

    private const MARGIN_LEFT = 42;

    private const MARGIN_RIGHT = 42;

    private const TOP_Y = 796;

    private const BOTTOM_Y = 58;

    /**
     * @var list<string>
     */
    private array $pages = [];

    private string $currentStream = '';

    private float $cursorY = self::TOP_Y;

    /**
     * @param  LaporanPayload  $laporan
     */
    public function buat(array $laporan): string
    {
        $this->pages = [];
        $this->currentStream = '';
        $this->cursorY = self::TOP_Y;

        // Judul utama
        $this->tulisTeks('Laporan Perpustakaan SiMPus', 16, true, 0.0, 0.357, 0.337);
        $this->cursorY -= 4;
        $this->tulisTeks(
            'Periode: '.$laporan['periode_label'].' ('.$laporan['periode_rentang'].')',
            10,
            false,
            0.25,
            0.28,
            0.29,
        );
        $this->tulisTeks(
            'Rentang tanggal: '.$laporan['periode_mulai'].' s.d. '.$laporan['periode_selesai'].' | Dibuat: '.$laporan['dibuat_pada'],
            9,
            false,
            0.40,
            0.42,
            0.44,
        );
        $this->garisPemisah();

        // Bagian 1: Ringkasan KPI
        $r = $laporan['ringkasan'];
        $this->tulisJudulBagian('1. Ringkasan Metrik Periode');
        $barisRingkasan = [
            ['Anggota terdaftar / aktif', $this->angka($r['anggota_total']).' terdaftar | '.$this->angka($r['anggota_aktif']).' aktif'],
            ['Peminjam aktif periode (unik)', $this->angka($r['peminjam_aktif_periode']).' anggota'],
            ['Koleksi / eksemplar tercatat', $this->angka($r['koleksi_total']).' judul | '.$this->angka($r['eksemplar_total']).' eksemplar'],
            ['Peminjaman aktif berjalan', $this->angka($r['peminjaman_aktif']).' transaksi | '.$this->angka($r['terlambat_buku_berjalan']).' unit buku terlambat'],
            ['Peminjaman periode', $this->angka($r['pinjaman_transaksi']).' transaksi | '.$this->angka($r['pinjaman_buku']).' unit buku'],
            ['Pengembalian periode', $this->angka($r['pengembalian_transaksi']).' transaksi | '.$this->angka($r['pengembalian_buku']).' unit buku'],
            ['Keterlambatan periode', $this->angka($r['keterlambatan_transaksi']).' transaksi | '.$this->angka($r['keterlambatan_buku']).' unit buku'],
            ['Denda lunas (tanggal bayar)', $this->rupiah($r['denda_lunas_nominal']).' ('.$this->angka($r['denda_lunas_transaksi']).' transaksi)'],
            ['Rincian metode denda lunas', 'Tunai: '.$this->rupiah($r['denda_lunas_tunai']).' | Transfer: '.$this->rupiah($r['denda_lunas_transfer'])],
            ['Tunggakan denda berjalan', $this->rupiah($r['denda_belum_bayar_nominal']).' ('.$this->angka($r['denda_belum_bayar_transaksi']).' transaksi)'],
        ];
        foreach ($barisRingkasan as [$label, $nilai]) {
            $this->tulisPasangan($label, $nilai);
        }

        // Bagian 2: Anggota Aktif per Jenis Civitas
        $this->tulisJudulBagian('2. Anggota Aktif per Jenis Civitas');
        if ($laporan['anggota_aktif_per_jenis'] === []) {
            $this->tulisParagraf('Belum ada data anggota tercatat.');
        } else {
            foreach ($laporan['anggota_aktif_per_jenis'] as $item) {
                $this->tulisPasangan(
                    $item['label'],
                    $this->angka($item['aktif']).' aktif dari '.$this->angka($item['total']).' terdaftar',
                );
            }
        }

        // Bagian 3: Distribusi Koleksi
        $this->tulisJudulBagian('3. Distribusi Koleksi');
        if ($laporan['distribusi_koleksi'] === []) {
            $this->tulisParagraf('Belum ada data koleksi tercatat.');
        } else {
            foreach ($laporan['distribusi_koleksi'] as $item) {
                $this->tulisPasangan(
                    $item['label'],
                    $this->angka($item['jumlah_judul']).' judul | '.$this->angka($item['total_tersedia']).'/'.$this->angka($item['total_eksemplar']).' siap',
                );
            }
        }

        // Bagian 4: Judul Populer Periode Ini
        $this->tulisJudulBagian('4. Judul Populer Periode Ini');
        if ($laporan['buku_populer'] === []) {
            $this->tulisParagraf('Belum ada peminjaman buku tercatat pada periode ini.');
        } else {
            $this->tulisTeks('No. Judul | Jenis | Transaksi | Unit Buku', 9, true, 0.25, 0.28, 0.29);
            foreach ($laporan['buku_populer'] as $idx => $buku) {
                $nomor = $idx + 1;
                $baris = sprintf(
                    '%d. %s [%s | %s] - %s tx | %s buku',
                    $nomor,
                    $buku['judul'],
                    $buku['jenis_label'],
                    $buku['lokasi_rak'],
                    $this->angka($buku['jumlah_transaksi']),
                    $this->angka($buku['jumlah_buku_dipinjam']),
                );
                $this->tulisParagraf($baris);
            }
        }

        // Bagian 5: Tren Koleksi Digital
        $digital = $laporan['tren_digital'];
        $this->tulisJudulBagian('5. Tren Koleksi Digital');
        $this->tulisPasangan('Total judul digital', $this->angka($digital['total_judul_digital']).' judul');
        $this->tulisPasangan(
            'Akses periode',
            $this->angka($digital['total_baca']).' baca | '.$this->angka($digital['total_unduh']).' unduh | '.$this->angka($digital['pengguna_unik']).' pengguna unik',
        );
        if ($digital['seri'] === []) {
            $this->tulisParagraf('Belum ada aktivitas baca/unduh koleksi digital pada periode ini.');
        } else {
            foreach ($digital['seri'] as $point) {
                $this->tulisPasangan(
                    $point['label'],
                    $this->angka($point['baca']).' baca | '.$this->angka($point['unduh']).' unduh | '.$this->angka($point['total']).' total',
                );
            }
        }

        // Bagian 6: Definisi Metrik
        $this->tulisJudulBagian('6. Definisi Metrik');
        foreach ($laporan['definisi_metrik'] as $def) {
            $this->tulisParagraf($def['metrik'].': '.$def['definisi']);
        }

        $this->pages[] = $this->currentStream;

        return $this->rakitDokumenPdf();
    }

    private function tulisJudulBagian(string $judul): void
    {
        $this->cursorY -= 8;
        $this->pastikanRuang(36);
        $this->garisPemisah();
        $this->tulisTeks($judul, 11, true, 0.0, 0.357, 0.337);
        $this->cursorY -= 2;
    }

    private function tulisPasangan(string $label, string $nilai): void
    {
        $this->pastikanRuang(16);
        $leftText = $this->potong($this->bersihkanAscii($label), 42);
        $rightText = $this->bersihkanAscii($nilai);

        $this->currentStream .= $this->perintahTeks($leftText, self::MARGIN_LEFT, $this->cursorY, 9.5, true, 0.16, 0.18, 0.20);
        $this->currentStream .= $this->perintahTeks($rightText, 232, $this->cursorY, 9.5, false, 0.22, 0.25, 0.27);
        $this->cursorY -= 14.5;
    }

    private function tulisParagraf(string $teks): void
    {
        $wrapped = $this->bungkusBaris($this->bersihkanAscii($teks), 92);
        foreach ($wrapped as $line) {
            $this->pastikanRuang(14);
            $this->currentStream .= $this->perintahTeks($line, self::MARGIN_LEFT, $this->cursorY, 9.0, false, 0.22, 0.25, 0.27);
            $this->cursorY -= 12.5;
        }
    }

    private function tulisTeks(string $teks, float $ukuran, bool $bold, float $r, float $g, float $b): void
    {
        $wrapped = $this->bungkusBaris($this->bersihkanAscii($teks), max(40, (int) floor((self::PAGE_WIDTH - self::MARGIN_LEFT - self::MARGIN_RIGHT) / ($ukuran * 0.54))));
        foreach ($wrapped as $line) {
            $this->pastikanRuang($ukuran + 5);
            $this->currentStream .= $this->perintahTeks($line, self::MARGIN_LEFT, $this->cursorY, $ukuran, $bold, $r, $g, $b);
            $this->cursorY -= ($ukuran + 4.5);
        }
    }

    private function garisPemisah(): void
    {
        $this->pastikanRuang(10);
        $x1 = self::MARGIN_LEFT;
        $x2 = self::PAGE_WIDTH - self::MARGIN_RIGHT;
        $y = $this->cursorY;
        $this->currentStream .= sprintf("0.84 0.88 0.87 RG 0.6 w %.2f %.2f m %.2f %.2f l S\n", $x1, $y, $x2, $y);
        $this->cursorY -= 12;
    }

    private function pastikanRuang(float $dibutuhkan): void
    {
        if ($this->cursorY - $dibutuhkan >= self::BOTTOM_Y) {
            return;
        }

        $this->pages[] = $this->currentStream;
        $this->currentStream = '';
        $this->cursorY = self::TOP_Y;
    }

    private function perintahTeks(
        string $asciiText,
        float $x,
        float $y,
        float $size,
        bool $bold,
        float $r,
        float $g,
        float $b,
    ): string {
        $font = $bold ? '/F2' : '/F1';
        $escaped = str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            $asciiText,
        );

        return sprintf(
            "BT %.3f %.3f %.3f rg %s %.1f Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n",
            $r,
            $g,
            $b,
            $font,
            $size,
            $x,
            $y,
            $escaped,
        );
    }

    private function bersihkanAscii(string $text): string
    {
        $normalized = str_replace(
            ['–', '—', '‘', '’', '“', '”', '·', '•', "\r", "\n", "\t"],
            ['-', '-', "'", "'", '"', '"', '|', '-', ' ', ' ', ' '],
            $text,
        );
        $ascii = preg_replace('/[^\x20-\x7E]/', ' ', $normalized) ?? '';
        $collapsed = preg_replace('/\s+/', ' ', $ascii) ?? '';

        return trim($collapsed);
    }

    /**
     * @return list<string>
     */
    private function bungkusBaris(string $text, int $maxChars): array
    {
        if ($text === '') {
            return [''];
        }

        $wrapped = wordwrap($text, max(12, $maxChars), "\n", true);

        return explode("\n", $wrapped);
    }

    private function potong(string $text, int $maxChars): string
    {
        if (strlen($text) <= $maxChars) {
            return $text;
        }

        return substr($text, 0, max(1, $maxChars - 3)).'...';
    }

    private function angka(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    private function rupiah(int $value): string
    {
        return 'Rp'.$this->angka($value);
    }

    private function rakitDokumenPdf(): string
    {
        $totalPages = count($this->pages);

        // Object numbering:
        // 1 = Catalog
        // 2 = Pages
        // 3 = Helvetica
        // 4 = Helvetica-Bold
        // Then pairs per page: contentStreamObj, pageObj
        /** @var array<int, string> $objects */
        $objects = [];
        $pageObjectIds = [];

        $nextId = 5;
        foreach ($this->pages as $idx => $stream) {
            $footerText = sprintf('SiMPus STMIK Mardira Indonesia | Halaman %d / %d', $idx + 1, $totalPages);
            $fullStream = $stream.$this->perintahTeks($footerText, self::MARGIN_LEFT, 32, 8.0, false, 0.45, 0.48, 0.50);

            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageObjectIds[] = $pageId;

            $objects[$contentId] = sprintf(
                "<< /Length %d >>\nstream\n%sendstream",
                strlen($fullStream),
                $fullStream,
            );
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::PAGE_WIDTH,
                self::PAGE_HEIGHT,
                $contentId,
            );
        }

        $kids = implode(' ', array_map(static fn (int $id): string => $id.' 0 R', $pageObjectIds));

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', $kids, $totalPages);
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        /** @var array<int, int> $offsets */
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 {$size}\n";
        $pdf .= "0000000000 65535 f \n";

        for ($id = 1; $id <= count($objects); $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        $pdf .= "trailer\n<< /Size {$size} /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
