<?php

declare(strict_types=1);

namespace App\Domain\Laporan;

use App\Services\Laporan\LayananLaporanPerpustakaanService;
use RuntimeException;
use ZipArchive;

/**
 * @phpstan-import-type LaporanPayload from LayananLaporanPerpustakaanService
 */
final class GeneratorLaporanXlsx
{
    /**
     * @param  LaporanPayload  $laporan
     */
    public function buat(array $laporan): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'simpus_lap_');
        if ($tmpPath === false) {
            throw new RuntimeException('Gagal membuat berkas sementara XLSX laporan.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpPath);

            throw new RuntimeException('Gagal menginisialisasi arsip XLSX laporan.');
        }

        $sheets = [
            ['name' => 'Ringkasan', 'rows' => $this->rowsRingkasan($laporan)],
            ['name' => 'Judul Populer', 'rows' => $this->rowsJudulPopuler($laporan)],
            ['name' => 'Tren Digital', 'rows' => $this->rowsTrenDigital($laporan)],
            ['name' => 'Distribusi Koleksi', 'rows' => $this->rowsDistribusiKoleksi($laporan)],
        ];

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml(count($sheets)));
        $zip->addFromString('_rels/.rels', $this->relsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($sheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml(count($sheets)));
        $zip->addFromString('xl/styles.xml', $this->stylesXml());

        foreach ($sheets as $idx => $sheet) {
            $sheetNumber = $idx + 1;
            $zip->addFromString(
                "xl/worksheets/sheet{$sheetNumber}.xml",
                $this->sheetXml($sheet['rows']),
            );
        }

        $zip->close();

        $binary = file_get_contents($tmpPath);
        @unlink($tmpPath);

        if (! is_string($binary)) {
            throw new RuntimeException('Gagal membaca hasil berkas XLSX laporan.');
        }

        return $binary;
    }

    /**
     * @param  LaporanPayload  $laporan
     * @return list<list<int|string>>
     */
    private function rowsRingkasan(array $laporan): array
    {
        $r = $laporan['ringkasan'];

        $rows = [
            ['Laporan Perpustakaan SiMPus', ''],
            ['Periode', $laporan['periode_label'].' ('.$laporan['periode_rentang'].')'],
            ['Rentang tanggal', $laporan['periode_mulai'].' s.d. '.$laporan['periode_selesai']],
            ['Dibuat pada', $laporan['dibuat_pada']],
            ['', ''],
            ['Metrik', 'Nilai'],
            ['Total anggota terdaftar', $r['anggota_total']],
            ['Anggota berstatus aktif', $r['anggota_aktif']],
            ['Peminjam aktif pada periode (unik)', $r['peminjam_aktif_periode']],
            ['Total judul koleksi', $r['koleksi_total']],
            ['Total eksemplar tercatat', $r['eksemplar_total']],
            ['Peminjaman aktif berjalan (transaksi)', $r['peminjaman_aktif']],
            ['Buku terlambat berjalan (unit buku)', $r['terlambat_buku_berjalan']],
            ['Peminjaman periode (transaksi)', $r['pinjaman_transaksi']],
            ['Peminjaman periode (unit buku)', $r['pinjaman_buku']],
            ['Pengembalian periode (transaksi)', $r['pengembalian_transaksi']],
            ['Pengembalian periode (unit buku)', $r['pengembalian_buku']],
            ['Keterlambatan periode (transaksi)', $r['keterlambatan_transaksi']],
            ['Keterlambatan periode (unit buku)', $r['keterlambatan_buku']],
            ['Denda lunas periode - nominal (Rp, tanggal bayar)', $r['denda_lunas_nominal']],
            ['Denda lunas periode (transaksi)', $r['denda_lunas_transaksi']],
            ['Denda lunas tunai (Rp)', $r['denda_lunas_tunai']],
            ['Denda lunas transfer (Rp)', $r['denda_lunas_transfer']],
            ['Tunggakan denda berjalan (Rp)', $r['denda_belum_bayar_nominal']],
            ['Tunggakan denda berjalan (transaksi)', $r['denda_belum_bayar_transaksi']],
            ['Total judul digital', $laporan['tren_digital']['total_judul_digital']],
            ['Akses baca digital periode', $laporan['tren_digital']['total_baca']],
            ['Akses unduh digital periode', $laporan['tren_digital']['total_unduh']],
            ['Pengguna unik koleksi digital', $laporan['tren_digital']['pengguna_unik']],
            ['', ''],
            ['Anggota per Jenis Civitas', 'Aktif', 'Total'],
        ];

        foreach ($laporan['anggota_aktif_per_jenis'] as $item) {
            $rows[] = [$item['label'], $item['aktif'], $item['total']];
        }

        $rows[] = ['', ''];
        $rows[] = ['Definisi Metrik', 'Penjelasan'];
        foreach ($laporan['definisi_metrik'] as $def) {
            $rows[] = [$def['metrik'], $def['definisi']];
        }

        return $rows;
    }

    /**
     * @param  LaporanPayload  $laporan
     * @return list<list<int|string>>
     */
    private function rowsJudulPopuler(array $laporan): array
    {
        $rows = [
            ['ID Buku', 'Judul Koleksi', 'Jenis Koleksi', 'Lokasi Rak', 'Jumlah Transaksi', 'Jumlah Buku Dipinjam'],
        ];

        foreach ($laporan['buku_populer'] as $item) {
            $rows[] = [
                $item['id_buku'],
                $item['judul'],
                $item['jenis_label'],
                $item['lokasi_rak'],
                $item['jumlah_transaksi'],
                $item['jumlah_buku_dipinjam'],
            ];
        }

        if ($laporan['buku_populer'] === []) {
            $rows[] = ['-', 'Belum ada peminjaman tercatat pada periode ini.', '-', '-', 0, 0];
        }

        return $rows;
    }

    /**
     * @param  LaporanPayload  $laporan
     * @return list<list<int|string>>
     */
    private function rowsTrenDigital(array $laporan): array
    {
        $rows = [
            ['Kunci Periode', 'Label', 'Baca Daring', 'Unduh', 'Total Akses'],
        ];

        foreach ($laporan['tren_digital']['seri'] as $point) {
            $rows[] = [
                $point['kunci'],
                $point['label'],
                $point['baca'],
                $point['unduh'],
                $point['total'],
            ];
        }

        if ($laporan['tren_digital']['seri'] === []) {
            $rows[] = ['-', 'Belum ada aktivitas koleksi digital pada periode ini.', 0, 0, 0];
        }

        $rows[] = ['', '', '', '', ''];
        $rows[] = [
            'TOTAL',
            'Ringkasan periode',
            $laporan['tren_digital']['total_baca'],
            $laporan['tren_digital']['total_unduh'],
            $laporan['tren_digital']['total_akses'],
        ];

        return $rows;
    }

    /**
     * @param  LaporanPayload  $laporan
     * @return list<list<int|string>>
     */
    private function rowsDistribusiKoleksi(array $laporan): array
    {
        $rows = [
            ['Kode Jenis', 'Jenis Koleksi', 'Jumlah Judul', 'Total Eksemplar', 'Total Tersedia'],
        ];

        foreach ($laporan['distribusi_koleksi'] as $item) {
            $rows[] = [
                $item['jenis'],
                $item['label'],
                $item['jumlah_judul'],
                $item['total_eksemplar'],
                $item['total_tersedia'],
            ];
        }

        if ($laporan['distribusi_koleksi'] === []) {
            $rows[] = ['-', 'Belum ada data koleksi tercatat.', 0, 0, 0];
        }

        return $rows;
    }

    /**
     * @param  list<list<int|string>>  $rows
     */
    private function sheetXml(array $rows): string
    {
        $rowsXml = '';

        foreach ($rows as $rowIdx => $row) {
            $r = $rowIdx + 1;
            $cellsXml = '';

            foreach ($row as $colIdx => $value) {
                $ref = $this->columnLetter($colIdx).$r;
                if (is_int($value)) {
                    $cellsXml .= "<c r=\"{$ref}\" t=\"n\" s=\"2\"><v>{$value}</v></c>";
                } else {
                    $sanitized = $this->amankanTeks($value);
                    $escaped = htmlspecialchars($sanitized, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $style = $rowIdx === 0 ? '1' : '0';
                    $cellsXml .= "<c r=\"{$ref}\" t=\"inlineStr\" s=\"{$style}\"><is><t xml:space=\"preserve\">{$escaped}</t></is></c>";
                }
            }

            $rowsXml .= "<row r=\"{$r}\">{$cellsXml}</row>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            ."<sheetData>{$rowsXml}</sheetData>"
            .'</worksheet>';
    }

    private function amankanTeks(string $value): string
    {
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';
        if ($cleaned === '') {
            return '';
        }

        $firstChar = $cleaned[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$cleaned;
        }

        return $cleaned;
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        $num = $index;
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

        while ($num >= 0) {
            $letter = $alphabet[$num % 26].$letter;
            $num = intdiv($num, 26) - 1;
        }

        return $letter;
    }

    private function contentTypesXml(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= "<Override PartName=\"/xl/worksheets/sheet{$i}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .$overrides
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function relsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  list<array{name: string, rows: list<list<int|string>>}>  $sheets
     */
    private function workbookXml(array $sheets): string
    {
        $sheetTags = '';
        foreach ($sheets as $idx => $sheet) {
            $sheetId = $idx + 1;
            $name = htmlspecialchars($sheet['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sheetTags .= "<sheet name=\"{$name}\" sheetId=\"{$sheetId}\" r:id=\"rId{$sheetId}\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            ."<sheets>{$sheetTags}</sheets>"
            .'</workbook>';
    }

    private function workbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= "<Relationship Id=\"rId{$i}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$i}.xml\"/>";
        }
        $stylesId = $sheetCount + 1;
        $rels .= "<Relationship Id=\"rId{$stylesId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>";

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="2">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE1F7F2"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="49" fontId="1" fillId="1" borderId="0" xfId="0" applyFont="1" applyFill="1" applyNumberFormat="1"/>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
