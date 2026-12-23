<?php

declare(strict_types=1);

namespace App\Domain\Impor;

use RuntimeException;
use ZipArchive;

final class GeneratorTemplateAnggota
{
    /**
     * @var list<list<string>>
     */
    private const CONTOH_BARIS = [
        ['001234', 'Ayu Laras', 'ayu@example.invalid', '081200000001', 'mahasiswa', 'Sistem Informasi', 'anggota', 'aktif'],
        ['008765', 'Arif Raka', 'arif@example.invalid', '081200000002', 'dosen', 'Teknik Informatika', '', 'aktif'],
        ['009100', 'Bima Staf', 'bima@example.invalid', '081200000003', 'pegawai', '', '', 'aktif'],
    ];

    /**
     * @param  list<list<string>>|null  $rows
     */
    public function buatTemplateCsv(?array $rows = null): string
    {
        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Gagal membuat stream template CSV.');
        }

        fputcsv($stream, KontrakImporAnggota::HEADER_TEMPLATE, ',', '"', '');

        foreach ($rows ?? self::CONTOH_BARIS as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return is_string($csv) ? $csv : '';
    }

    /**
     * @param  list<list<string>>|null  $rows
     * @param  list<string>|null  $headers
     */
    public function buatTemplateXlsx(?array $rows = null, ?array $headers = null): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'simpus_tpl_');
        if ($tmpPath === false) {
            throw new RuntimeException('Gagal membuat berkas sementara XLSX.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpPath);

            throw new RuntimeException('Gagal menginisialisasi arsip XLSX.');
        }

        $allRows = [$headers ?? KontrakImporAnggota::HEADER_TEMPLATE, ...($rows ?? self::CONTOH_BARIS)];

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->relsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheetXml($allRows));
        $zip->close();

        $binary = file_get_contents($tmpPath);
        @unlink($tmpPath);

        if (! is_string($binary)) {
            throw new RuntimeException('Gagal membaca hasil berkas XLSX.');
        }

        return $binary;
    }

    /**
     * @param  list<array{row_number: int, nim_nip_mentah: string, email_mentah: string, alasan: list<string>}>  $barisBermasalah
     */
    public function buatCsvKesalahan(array $barisBermasalah): string
    {
        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Gagal membuat stream laporan kesalahan CSV.');
        }

        fputcsv($stream, ['baris_sumber', 'nim_nip', 'email', 'alasan'], ',', '"', '');

        foreach ($barisBermasalah as $item) {
            fputcsv($stream, [
                (string) $item['row_number'],
                KontrakImporAnggota::amankanSelCsv($item['nim_nip_mentah']),
                KontrakImporAnggota::amankanSelCsv($item['email_mentah']),
                KontrakImporAnggota::amankanSelCsv(implode('; ', $item['alasan'])),
            ], ',', '"', '');
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return is_string($csv) ? $csv : '';
    }

    /**
     * @param  list<list<string>>  $allRows
     */
    private function sheetXml(array $allRows): string
    {
        $rowsXml = '';

        foreach ($allRows as $rowIdx => $row) {
            $r = $rowIdx + 1;
            $cellsXml = '';

            foreach ($row as $colIdx => $value) {
                $ref = $this->columnLetter($colIdx).$r;
                $escaped = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cellsXml .= "<c r=\"{$ref}\" t=\"inlineStr\" s=\"1\"><is><t xml:space=\"preserve\">{$escaped}</t></is></c>";
            }

            $rowsXml .= "<row r=\"{$r}\">{$cellsXml}</row>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            ."<sheetData>{$rowsXml}</sheetData>"
            .'</worksheet>';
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

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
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

    private function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Anggota" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
