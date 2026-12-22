<?php

declare(strict_types=1);

namespace App\Domain\Impor;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

final class ParserXlsxAnggota
{
    /**
     * @return array{
     *     kesalahan_file: list<string>,
     *     rows: list<array{row_number: int, values: array<string, string>, has_formula: bool}>
     * }
     */
    public function parse(string $filePath): array
    {
        $size = @filesize($filePath);
        if ($size === false) {
            return ['kesalahan_file' => ['Berkas XLSX tidak dapat dibaca.'], 'rows' => []];
        }

        if ($size > KontrakImporAnggota::MAX_BYTES) {
            return ['kesalahan_file' => ['Ukuran berkas melebihi batas 5 MiB.'], 'rows' => []];
        }

        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            return ['kesalahan_file' => ['Berkas XLSX tidak valid atau rusak.'], 'rows' => []];
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === false) {
                continue;
            }

            $lower = strtolower($name);
            if (str_contains($lower, 'vbaproject.bin') || (str_starts_with($lower, 'xl/') && str_ends_with($lower, '.bin'))) {
                $zip->close();

                return ['kesalahan_file' => ['Berkas XLSX mengandung macro atau objek biner yang tidak diizinkan.'], 'rows' => []];
            }
        }

        $sharedStrings = $this->readSharedStrings($zip);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if (! is_string($sheetXml) || $sheetXml === '') {
            return ['kesalahan_file' => ['Lembar kerja pertama (sheet1.xml) tidak ditemukan pada berkas XLSX.'], 'rows' => []];
        }

        $dom = $this->loadSafeXml($sheetXml);
        if ($dom === null) {
            return ['kesalahan_file' => ['Struktur XML lembar kerja XLSX tidak valid.'], 'rows' => []];
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $rowNodes = $xpath->query('//s:sheetData/s:row');
        if ($rowNodes === false || $rowNodes->length === 0) {
            return ['kesalahan_file' => ['Lembar kerja XLSX kosong.'], 'rows' => []];
        }

        $headers = [];
        $rows = [];
        $kesalahanFile = [];

        foreach ($rowNodes as $rowNode) {
            if (! $rowNode instanceof DOMElement) {
                continue;
            }

            $rowNumber = (int) $rowNode->getAttribute('r');
            if ($rowNumber <= 0) {
                $rowNumber = 1;
            }

            $cells = $this->extractRowCells($xpath, $rowNode, $sharedStrings);
            if ($rowNumber === 1) {
                $maxCol = $cells['max_col'];
                for ($c = 0; $c <= $maxCol; $c++) {
                    $headers[] = strtolower(trim($cells['values'][$c] ?? ''));
                }

                $headerErrors = KontrakImporAnggota::validasiHeaders($headers);
                if ($headerErrors !== []) {
                    return ['kesalahan_file' => $headerErrors, 'rows' => []];
                }

                continue;
            }

            if ($headers === []) {
                return ['kesalahan_file' => ['Baris header (baris 1) tidak ditemukan pada berkas XLSX.'], 'rows' => []];
            }

            $nonEmpty = array_filter($cells['values'], static fn (string $v): bool => trim($v) !== '');
            if ($nonEmpty === [] && ! $cells['has_formula']) {
                continue;
            }

            if (count($rows) >= KontrakImporAnggota::MAX_ROWS) {
                $kesalahanFile[] = 'Jumlah baris data melebihi batas maksimal '.KontrakImporAnggota::MAX_ROWS.' baris.';

                break;
            }

            $mapped = [];
            foreach ($headers as $colIndex => $headerName) {
                $mapped[$headerName] = $cells['values'][$colIndex] ?? '';
            }

            $rows[] = [
                'row_number' => $rowNumber,
                'values' => $mapped,
                'has_formula' => $cells['has_formula'],
            ];
        }

        if ($headers === []) {
            return ['kesalahan_file' => ['Baris header (baris 1) tidak ditemukan pada berkas XLSX.'], 'rows' => []];
        }

        return ['kesalahan_file' => $kesalahanFile, 'rows' => $rows];
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if (! is_string($xml) || $xml === '') {
            return [];
        }

        $dom = $this->loadSafeXml($xml);
        if ($dom === null) {
            return [];
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $items = $xpath->query('//s:sst/s:si');

        if ($items === false) {
            return [];
        }

        $strings = [];
        foreach ($items as $si) {
            if (! $si instanceof DOMNode) {
                continue;
            }

            $textNodes = $xpath->query('.//s:t', $si);
            $combined = '';
            if ($textNodes !== false) {
                foreach ($textNodes as $t) {
                    if ($t instanceof DOMNode) {
                        $combined .= $t->textContent;
                    }
                }
            }
            $strings[] = $combined;
        }

        return $strings;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return array{values: array<int, string>, max_col: int, has_formula: bool}
     */
    private function extractRowCells(DOMXPath $xpath, DOMElement $rowNode, array $sharedStrings): array
    {
        $cellNodes = $xpath->query('./s:c', $rowNode);
        $values = [];
        $maxCol = -1;
        $hasFormula = false;

        if ($cellNodes === false) {
            return ['values' => [], 'max_col' => -1, 'has_formula' => false];
        }

        $fallbackIndex = 0;
        foreach ($cellNodes as $cell) {
            if (! $cell instanceof DOMElement) {
                continue;
            }

            $ref = $cell->getAttribute('r');
            $colIndex = $ref !== '' ? $this->columnIndexFromRef($ref) : $fallbackIndex;
            $fallbackIndex = $colIndex + 1;
            $maxCol = max($maxCol, $colIndex);

            $formulaNodes = $xpath->query('./s:f', $cell);
            if ($formulaNodes !== false && $formulaNodes->length > 0) {
                $hasFormula = true;
            }

            $type = $cell->getAttribute('t');
            $value = '';

            if ($type === 's') {
                $vList = $xpath->query('./s:v', $cell);
                $vNode = $vList !== false ? $vList->item(0) : null;
                $idx = $vNode instanceof DOMNode ? (int) trim($vNode->textContent) : -1;
                $value = $sharedStrings[$idx] ?? '';
            } elseif ($type === 'inlineStr') {
                $tNodes = $xpath->query('./s:is//s:t', $cell);
                if ($tNodes !== false) {
                    foreach ($tNodes as $t) {
                        if ($t instanceof DOMNode) {
                            $value .= $t->textContent;
                        }
                    }
                }
            } else {
                $vList = $xpath->query('./s:v', $cell);
                $vNode = $vList !== false ? $vList->item(0) : null;
                $value = $vNode instanceof DOMNode ? $vNode->textContent : '';
            }

            $values[$colIndex] = $value;
        }

        return [
            'values' => $values,
            'max_col' => $maxCol,
            'has_formula' => $hasFormula,
        ];
    }

    private function columnIndexFromRef(string $cellRef): int
    {
        if (preg_match('/^([A-Za-z]+)/', $cellRef, $matches) !== 1) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        $len = strlen($letters);

        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function loadSafeXml(string $xml): ?DOMDocument
    {
        $dom = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $loaded ? $dom : null;
    }
}
