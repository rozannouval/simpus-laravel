<?php

use App\Domain\Impor\GeneratorTemplateAnggota;
use App\Domain\Impor\ImporAnggotaParser;
use App\Domain\Impor\KlasifikasiPratinjauAnggota;
use App\Domain\Impor\KontrakImporAnggota;

function makeTempFile(string $content, string $extension): string
{
    $path = tempnam(sys_get_temp_dir(), 'simpus_imp_');
    $target = $path.'.'.$extension;
    @unlink($path);
    file_put_contents($target, $content);

    return $target;
}

test('template CSV dan XLSX menghasilkan data ternormalisasi setara dan menjaga nol awal serta nomor baris', function () {
    $generator = new GeneratorTemplateAnggota;
    $parser = new ImporAnggotaParser;

    $csvPath = makeTempFile($generator->buatTemplateCsv(), 'csv');
    $xlsxPath = makeTempFile($generator->buatTemplateXlsx(), 'xlsx');

    try {
        $csvResult = $parser->parse($csvPath, 'csv');
        $xlsxResult = $parser->parse($xlsxPath, 'xlsx');

        expect($csvResult->adalahValid())->toBeTrue()
            ->and($xlsxResult->adalahValid())->toBeTrue()
            ->and($csvResult->barisValid)->toBe($xlsxResult->barisValid)
            ->and($csvResult->barisValid[0]['row_number'])->toBe(2)
            ->and($csvResult->barisValid[0]['nim_nip'])->toBe('001234')
            ->and($csvResult->barisValid[0]['no_telepon'])->toBe('081200000001')
            ->and($csvResult->barisValid[0]['jenis_anggota'])->toBe('mahasiswa')
            ->and($csvResult->barisValid[1]['row_number'])->toBe(3)
            ->and($csvResult->barisValid[1]['nim_nip'])->toBe('008765')
            ->and($csvResult->barisValid[1]['jenis_anggota'])->toBe('dosen');
    } finally {
        @unlink($csvPath);
        @unlink($xlsxPath);
    }
});

test('mendeteksi duplikat nim_nip dan email lintas baris dalam satu berkas', function () {
    $parser = new ImporAnggotaParser;
    $csv = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '001234,Ayu Laras,ayu@example.invalid,081200000001,Mahasiswa,Sistem Informasi',
        '001234,Ayu Duplikat,budi@example.invalid,081200000002,Mahasiswa,Sistem Informasi',
        '005555,Siti Email Sama,ayu@example.invalid,081200000003,Mahasiswa,Teknik Informatika',
    ]);
    $path = makeTempFile($csv, 'csv');

    try {
        $result = $parser->parse($path, 'csv');

        expect($result->adalahValid())->toBeFalse()
            ->and($result->totalBarisSumber)->toBe(3)
            ->and($result->barisValid)->toHaveCount(0)
            ->and($result->barisBermasalah)->toHaveCount(3);
    } finally {
        @unlink($path);
    }
});

test('menolak formula berbahaya CSV, formula XML XLSX, dan arsip bermacro', function () {
    $parser = new ImporAnggotaParser;

    $csvFormula = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '001234,=SUM(1+2),ayu@example.invalid,081200000001,Mahasiswa,Sistem Informasi',
        '008765,@CMD,arif@example.invalid,081200000002,Dosen,Teknik Informatika',
    ]);
    $csvPath = makeTempFile($csvFormula, 'csv');

    // Bangun XLSX minimal yang memuat node <f> formula
    $xlsxFormulaPath = makeTempFile('', 'xlsx');
    $zip = new ZipArchive;
    $zip->open($xlsxFormulaPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        .'<row r="1">'
        .'<c r="A1" t="inlineStr"><is><t>nim_nip</t></is></c>'
        .'<c r="B1" t="inlineStr"><is><t>nama_lengkap</t></is></c>'
        .'<c r="C1" t="inlineStr"><is><t>email</t></is></c>'
        .'<c r="D1" t="inlineStr"><is><t>no_telepon</t></is></c>'
        .'<c r="E1" t="inlineStr"><is><t>status</t></is></c>'
        .'<c r="F1" t="inlineStr"><is><t>jurusan_prodi</t></is></c>'
        .'</row>'
        .'<row r="2">'
        .'<c r="A2" t="inlineStr"><is><t>001234</t></is></c>'
        .'<c r="B2"><f>1+1</f><v>2</v></c>'
        .'<c r="C2" t="inlineStr"><is><t>ayu@example.invalid</t></is></c>'
        .'<c r="D2" t="inlineStr"><is><t>081200000001</t></is></c>'
        .'<c r="E2" t="inlineStr"><is><t>Mahasiswa</t></is></c>'
        .'<c r="F2" t="inlineStr"><is><t>Sistem Informasi</t></is></c>'
        .'</row>'
        .'</sheetData></worksheet>');
    $zip->close();

    // Bangun XLSX bermacro
    $xlsxMacroPath = makeTempFile('', 'xlsx');
    $zipMacro = new ZipArchive;
    $zipMacro->open($xlsxMacroPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zipMacro->addFromString('xl/vbaProject.bin', 'macro-dummy');
    $zipMacro->close();

    try {
        $resCsv = $parser->parse($csvPath, 'csv');
        expect($resCsv->adalahValid())->toBeFalse()
            ->and($resCsv->barisBermasalah)->toHaveCount(2);

        $resXlsxFormula = $parser->parse($xlsxFormulaPath, 'xlsx');
        expect($resXlsxFormula->adalahValid())->toBeFalse()
            ->and($resXlsxFormula->barisBermasalah)->toHaveCount(1);

        $resMacro = $parser->parse($xlsxMacroPath, 'xlsx');
        expect($resMacro->kesalahanFile)->not->toBeEmpty();
    } finally {
        @unlink($csvPath);
        @unlink($xlsxFormulaPath);
        @unlink($xlsxMacroPath);
    }
});

test('menolak header salah, ganda, eskalasi role ilegal, notasi ilmiah, dan menetralkan CSV kesalahan', function () {
    $parser = new ImporAnggotaParser;
    $generator = new GeneratorTemplateAnggota;

    expect(KontrakImporAnggota::validasiHeaders(['nim_nip', 'nama_lengkap', 'email', 'no_telepon', 'jenis_anggota', 'jurusan_prodi', 'role']))
        ->toBeEmpty();
    expect(KontrakImporAnggota::validasiHeaders(['nim_nip', 'nama_lengkap', 'email', 'no_telepon', 'jenis_anggota', 'jurusan_prodi', 'is_admin']))
        ->not->toBeEmpty();
    expect(KontrakImporAnggota::validasiHeaders(['nim_nip', 'nama_lengkap', 'email', 'no_telepon', 'status', 'jenis_anggota', 'jurusan_prodi']))
        ->not->toBeEmpty();
    expect(KontrakImporAnggota::validasiHeaders(['nim_nip', 'nim_nip', 'nama_lengkap', 'email', 'no_telepon', 'status', 'jurusan_prodi']))
        ->not->toBeEmpty();
    expect(KontrakImporAnggota::validasiHeaders(['nim_nip', 'nama_lengkap']))
        ->not->toBeEmpty();

    $csvRoleEscalation = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,jenis_anggota,jurusan_prodi,role',
        '001234,Ayu Naik Role,ayu-role@example.invalid,081200000001,pegawai,,petugas',
        '001235,Budi Naik Pmp,budi-role@example.invalid,081200000002,dosen,Sistem Informasi,pimpinan',
        '001236,Pegawai Valid,pgw@example.invalid,081200000003,pegawai,,',
    ]);
    $rolePath = makeTempFile($csvRoleEscalation, 'csv');
    try {
        $roleRes = $parser->parse($rolePath, 'csv');
        expect($roleRes->adalahValid())->toBeFalse()
            ->and($roleRes->barisValid)->toHaveCount(1)
            ->and($roleRes->barisValid[0]['jenis_anggota'])->toBe('pegawai')
            ->and($roleRes->barisValid[0]['jurusan_prodi'])->toBe('')
            ->and($roleRes->barisBermasalah)->toHaveCount(2);
    } finally {
        @unlink($rolePath);
    }

    $csvScientific = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '1.23E+05,Nama Valid,sci@example.invalid,081200000001,Petugas,Sistem Informasi',
    ]);
    $path = makeTempFile($csvScientific, 'csv');

    try {
        $res = $parser->parse($path, 'csv');
        expect($res->adalahValid())->toBeFalse()
            ->and($res->barisBermasalah)->toHaveCount(1);
    } finally {
        @unlink($path);
    }

    $safeCsv = $generator->buatCsvKesalahan([
        [
            'row_number' => 2,
            'nim_nip_mentah' => '=1+1',
            'email_mentah' => '@evil',
            'alasan' => ['+SUM(A1)'],
        ],
    ]);

    expect($safeCsv)->toContain("'=1+1")
        ->and($safeCsv)->toContain("'@evil")
        ->and($safeCsv)->toContain("'+SUM(A1)");
});

test('klasifikasi pratinjau membagi tepat seluruh baris dan mendeteksi konflik email terhadap snapshot lama', function () {
    $generator = new GeneratorTemplateAnggota;
    $parser = new ImporAnggotaParser;
    $klasifikator = new KlasifikasiPratinjauAnggota;

    $csv = implode("\n", [
        'nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi',
        '001234,Ayu Laras,ayu@example.invalid,081200000001,Mahasiswa,Sistem Informasi',
        '008765,Arif Raka,arif@example.invalid,081200000002,Dosen,Sistem Informasi',
        '009999,Baru Satu,baru@example.invalid,081200000003,Mahasiswa,Teknik Informatika',
        '007777,Konflik Email,lama@example.invalid,081200000004,Mahasiswa,Teknik Informatika',
    ]);
    $path = makeTempFile($csv, 'csv');

    try {
        $parsed = $parser->parse($path, 'csv');
        $hasil = $klasifikator->klasifikasikan($parsed, [
            [
                'nim_nip' => '001234',
                'nama_lengkap' => 'Ayu Laras',
                'email' => 'ayu@example.invalid',
                'no_telepon' => '081200000001',
                'jenis_anggota' => 'mahasiswa',
                'jurusan_prodi' => 'Sistem Informasi',
                'status_aktif' => true,
            ],
            [
                'nim_nip' => '008765',
                'nama_lengkap' => 'Arif Raka',
                'email' => 'arif@example.invalid',
                'no_telepon' => '081200000002',
                'jenis_anggota' => 'dosen',
                'jurusan_prodi' => 'Teknik Informatika',
                'status_aktif' => true,
            ],
            [
                'nim_nip' => '006666',
                'nama_lengkap' => 'Pemilik Email Lama',
                'email' => 'lama@example.invalid',
                'no_telepon' => '081200000009',
                'jenis_anggota' => 'mahasiswa',
                'jurusan_prodi' => 'Teknik Informatika',
                'status_aktif' => true,
            ],
        ]);

        expect($hasil['ringkasan'])->toBe([
            'baru' => 1,
            'berubah' => 1,
            'tetap' => 1,
            'bermasalah' => 1,
            'total' => 4,
        ]);
        expect($hasil['berubah'][0]['perubahan'][0]['bidang'])->toBe('jurusan_prodi');
    } finally {
        @unlink($path);
    }

    expect($generator->buatTemplateCsv())->toContain('001234');
});
