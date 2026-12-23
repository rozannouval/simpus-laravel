<?php

use App\Domain\Qr\GeneratorLabelQr;
use App\Domain\Qr\ParserQrKoleksi;
use App\Models\Koleksi;

test('parser accepts canonical positive integer SIMPUS:BOOK QR codes within MySQL INT range', function (string $input, int $expectedId) {
    $result = ParserQrKoleksi::parse($input);

    expect($result->valid)->toBeTrue()
        ->and($result->idBuku)->toBe($expectedId)
        ->and($result->kodeResmi)->toBe('SIMPUS:BOOK:'.$expectedId)
        ->and($result->kodeKesalahan)->toBeNull();
})->with([
    ['SIMPUS:BOOK:1', 1],
    ['SIMPUS:BOOK:42', 42],
    ['SIMPUS:BOOK:2147483647', 2147483647],
]);

test('parser rejects empty, URLs, leading zeros, non-positive IDs, overflow, trailing text, lowercase, and INV codes', function (string $input, string $expectedCode) {
    $result = ParserQrKoleksi::parse($input);

    expect($result->valid)->toBeFalse()
        ->and($result->idBuku)->toBeNull()
        ->and($result->kodeKesalahan)->toBe($expectedCode)
        ->and($result->pesanKesalahan)->not->toBeEmpty();
})->with([
    ['', 'KOSONG'],
    ['https://example.com/SIMPUS:BOOK:42', 'URL_DITOLAK'],
    ['http://localhost:8000/katalog/42', 'URL_DITOLAK'],
    ['www.example.com', 'URL_DITOLAK'],
    ['SIMPUS:BOOK:042', 'FORMAT_NOL_AWAL'],
    ['SIMPUS:BOOK:0', 'FORMAT_NOL_AWAL'],
    ['SIMPUS:BOOK:-5', 'FORMAT_TIDAK_VALID'],
    ['SIMPUS:BOOK:2147483648', 'ID_DI_LUAR_RENTANG'],
    ['SIMPUS:BOOK:99999999999', 'ID_DI_LUAR_RENTANG'],
    ['simpus:book:42', 'FORMAT_TIDAK_VALID'],
    ['SIMPUS:BOOK:42 extra', 'FORMAT_TIDAK_VALID'],
    [' SIMPUS:BOOK:42', 'FORMAT_TIDAK_VALID'],
    ['SIMPUS:BOOK:42 ', 'FORMAT_TIDAK_VALID'],
    ['SIMPUS:BOOK:INV-0001', 'INVENTARIS_BELUM_AKTIF'],
    ['RANDOM-TEXT', 'FORMAT_TIDAK_VALID'],
]);

test('generator creates canonical label payload per title without storing images', function () {
    $koleksi = new Koleksi;
    $koleksi->forceFill([
        'id_buku' => 42,
        'judul' => 'Basis Data Terdistribusi',
        'pengarang' => 'Dr. Andi Wijaya',
        'isbn' => '978-602-9999-42-0',
        'lokasi_rak' => 'RAK-TI-04',
        'jenis_koleksi' => 'buku_komputer',
    ]);

    $label = GeneratorLabelQr::untukKoleksi($koleksi);

    expect($label)->toBe([
        'id_buku' => 42,
        'kode_qr' => 'SIMPUS:BOOK:42',
        'judul' => 'Basis Data Terdistribusi',
        'pengarang' => 'Dr. Andi Wijaya',
        'isbn' => '978-602-9999-42-0',
        'lokasi_rak' => 'RAK-TI-04',
        'jenis_koleksi' => 'buku_komputer',
        'jenis_label' => 'Buku Komputer',
    ]);
});
