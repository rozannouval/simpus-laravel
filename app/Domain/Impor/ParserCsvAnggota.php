<?php

declare(strict_types=1);

namespace App\Domain\Impor;

final class ParserCsvAnggota
{
    /**
     * @return array{
     *     kesalahan_file: list<string>,
     *     rows: list<array{row_number: int, values: array<string, string>, has_formula: bool}>
     * }
     */
    public function parse(string $filePath): array
    {
        $contents = @file_get_contents($filePath);
        if ($contents === false) {
            return ['kesalahan_file' => ['Berkas CSV tidak dapat dibaca.'], 'rows' => []];
        }

        if (strlen($contents) > KontrakImporAnggota::MAX_BYTES) {
            return ['kesalahan_file' => ['Ukuran berkas melebihi batas 5 MiB.'], 'rows' => []];
        }

        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        if (! mb_check_encoding($contents, 'UTF-8')) {
            return ['kesalahan_file' => ['Encoding berkas CSV harus UTF-8 yang valid.'], 'rows' => []];
        }

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            return ['kesalahan_file' => ['Gagal membuka buffer sementara CSV.'], 'rows' => []];
        }

        fwrite($stream, $contents);
        rewind($stream);

        $headerRow = fgetcsv($stream, 0, ',', '"', '');
        if (! is_array($headerRow)) {
            fclose($stream);

            return ['kesalahan_file' => ['Baris header CSV kosong atau tidak valid.'], 'rows' => []];
        }

        $headers = array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $headerRow);
        $headerErrors = KontrakImporAnggota::validasiHeaders($headers);

        if ($headerErrors !== []) {
            fclose($stream);

            return ['kesalahan_file' => $headerErrors, 'rows' => []];
        }

        $rows = [];
        $kesalahanFile = [];
        $lineNumber = 1;

        while (($data = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $lineNumber++;

            if ($data === [null] || count(array_filter($data, static fn (mixed $v): bool => trim((string) $v) !== '')) === 0) {
                continue;
            }

            if (count($rows) >= KontrakImporAnggota::MAX_ROWS) {
                $kesalahanFile[] = 'Jumlah baris data melebihi batas maksimal '.KontrakImporAnggota::MAX_ROWS.' baris.';

                break;
            }

            $mapped = [];
            foreach ($headers as $colIndex => $headerName) {
                $mapped[$headerName] = (string) ($data[$colIndex] ?? '');
            }

            $rows[] = [
                'row_number' => $lineNumber,
                'values' => $mapped,
                'has_formula' => false,
            ];
        }

        fclose($stream);

        return ['kesalahan_file' => $kesalahanFile, 'rows' => $rows];
    }
}
