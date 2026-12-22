<?php

declare(strict_types=1);

namespace App\Domain\Impor;

final readonly class ImporAnggotaParser
{
    public function __construct(
        private ParserCsvAnggota $csvParser = new ParserCsvAnggota,
        private ParserXlsxAnggota $xlsxParser = new ParserXlsxAnggota,
        private NormalisasiAnggota $normalisasi = new NormalisasiAnggota,
    ) {}

    public function parse(string $filePath, string $extension): HasilParseImpor
    {
        $ext = strtolower(trim($extension));

        $rawResult = match ($ext) {
            'csv' => $this->csvParser->parse($filePath),
            'xlsx' => $this->xlsxParser->parse($filePath),
            default => [
                'kesalahan_file' => ['Format berkas tidak didukung. Gunakan CSV atau XLSX.'],
                'rows' => [],
            ],
        };

        if ($rawResult['kesalahan_file'] !== []) {
            return new HasilParseImpor([], [], $rawResult['kesalahan_file'], 0);
        }

        $barisValidSementara = [];
        $barisBermasalah = [];

        foreach ($rawResult['rows'] as $row) {
            $hasil = $this->normalisasi->proses(
                $row['row_number'],
                $row['values'],
                $row['has_formula'],
            );

            if ($hasil['valid']) {
                $barisValidSementara[] = $hasil['data'];
            } else {
                $barisBermasalah[] = $hasil['error'];
            }
        }

        // Deteksi duplikat nim_nip dan email lintas baris dalam berkas.
        $nimRows = [];
        $emailRows = [];

        foreach ($barisValidSementara as $row) {
            $nimRows[$row['nim_nip']][] = $row['row_number'];
            $emailRows[$row['email']][] = $row['row_number'];
        }

        $barisValidFinal = [];

        foreach ($barisValidSementara as $row) {
            $duplikatAlasan = [];

            if (count($nimRows[$row['nim_nip']]) > 1) {
                $listBaris = implode(', ', $nimRows[$row['nim_nip']]);
                $duplikatAlasan[] = "Duplikat nim_nip '{$row['nim_nip']}' dalam berkas (baris {$listBaris}).";
            }

            if (count($emailRows[$row['email']]) > 1) {
                $listBaris = implode(', ', $emailRows[$row['email']]);
                $duplikatAlasan[] = "Duplikat email '{$row['email']}' dalam berkas (baris {$listBaris}).";
            }

            if ($duplikatAlasan !== []) {
                $barisBermasalah[] = [
                    'row_number' => $row['row_number'],
                    'nim_nip_mentah' => $row['nim_nip'],
                    'email_mentah' => $row['email'],
                    'alasan' => $duplikatAlasan,
                ];
            } else {
                $barisValidFinal[] = $row;
            }
        }

        usort($barisBermasalah, static fn (array $a, array $b): int => $a['row_number'] <=> $b['row_number']);

        return new HasilParseImpor(
            barisValid: $barisValidFinal,
            barisBermasalah: $barisBermasalah,
            kesalahanFile: [],
            totalBarisSumber: count($rawResult['rows']),
        );
    }
}
