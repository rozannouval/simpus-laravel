<?php

use App\Domain\Sirkulasi\AturanJenisKoleksi;
use App\Domain\Sirkulasi\EvaluasiKelayakanPinjam;
use App\Domain\Sirkulasi\KalenderKampus;
use App\Domain\Sirkulasi\KalkulatorDenda;
use App\Domain\Sirkulasi\KebijakanSirkulasi;
use Carbon\CarbonImmutable;

function kebijakanUji(): KebijakanSirkulasi
{
    return new KebijakanSirkulasi(
        kuotaMahasiswa: 3,
        kuotaDosen: 10,
        durasiPinjamMahasiswaHari: 7,
        durasiPerpanjanganMahasiswaHari: 7,
        maksPerpanjanganMahasiswa: 2,
        tarifDendaPerHariPerBuku: 1000,
        izinkanPerpanjanganSaatTerlambat: false,
        zonaWaktu: 'Asia/Jakarta',
    );
}

test('kalender kampus menghitung jatuh tempo mahasiswa termasuk lintas bulan dan tahun kabisat', function () {
    $kalender = new KalenderKampus(kebijakanUji());

    $pinjamMaret = CarbonImmutable::create(2026, 3, 1, 9, 0, 0, 'Asia/Jakarta');
    $jatuhTempo = $kalender->hitungJatuhTempo('mahasiswa', $pinjamMaret);
    expect($jatuhTempo->toDateString())->toBe('2026-03-08');

    $pinjamFeb = CarbonImmutable::create(2026, 2, 27, 9, 0, 0, 'Asia/Jakarta');
    expect($kalender->hitungJatuhTempo('mahasiswa', $pinjamFeb)->toDateString())->toBe('2026-03-06');

    $pinjamKabisat = CarbonImmutable::create(2024, 2, 28, 9, 0, 0, 'Asia/Jakarta');
    expect($kalender->hitungJatuhTempo('mahasiswa', $pinjamKabisat)->toDateString())->toBe('2024-03-06');

    $pinjamDes = CarbonImmutable::create(2026, 12, 28, 9, 0, 0, 'Asia/Jakarta');
    expect($kalender->hitungJatuhTempo('mahasiswa', $pinjamDes)->toDateString())->toBe('2027-01-04');
});

test('kalender kampus menghitung perpanjangan mahasiswa dua kali', function () {
    $kalender = new KalenderKampus(kebijakanUji());

    $jatuhTempoAwal = CarbonImmutable::create(2026, 3, 8, 0, 0, 0, 'Asia/Jakarta');
    $extend1 = $kalender->hitungJatuhTempoPerpanjangan('mahasiswa', $jatuhTempoAwal);
    $extend2 = $kalender->hitungJatuhTempoPerpanjangan('mahasiswa', $extend1);

    expect($extend1->toDateString())->toBe('2026-03-15')
        ->and($extend2->toDateString())->toBe('2026-03-22');
});

test('kalender kampus untuk dosen mewajibkan tanggal akhir semester eksplisit', function () {
    $kalender = new KalenderKampus(kebijakanUji());
    $pinjam = CarbonImmutable::create(2026, 3, 1, 9, 0, 0, 'Asia/Jakarta');
    $akhirSemester = CarbonImmutable::create(2026, 7, 31, 0, 0, 0, 'Asia/Jakarta');

    expect($kalender->hitungJatuhTempo('dosen', $pinjam, $akhirSemester)->toDateString())->toBe('2026-07-31');

    expect(fn () => $kalender->hitungJatuhTempo('dosen', $pinjam, null))
        ->toThrow(InvalidArgumentException::class);

    $akhirLampau = CarbonImmutable::create(2026, 2, 15, 0, 0, 0, 'Asia/Jakarta');
    expect(fn () => $kalender->hitungJatuhTempo('dosen', $pinjam, $akhirLampau))
        ->toThrow(InvalidArgumentException::class);
});

test('aturan jenis koleksi hanya mengizinkan buku_komputer dan buku_umum untuk dipinjam keluar', function () {
    $aturan = new AturanJenisKoleksi;

    expect($aturan->bolehDipinjamKeluar('buku_komputer'))->toBeTrue()
        ->and($aturan->bolehDipinjamKeluar('buku_umum'))->toBeTrue()
        ->and($aturan->bolehDipinjamKeluar('majalah'))->toBeFalse()
        ->and($aturan->bolehDipinjamKeluar('jurnal'))->toBeFalse()
        ->and($aturan->bolehDipinjamKeluar('referensi'))->toBeFalse()
        ->and($aturan->bolehDipinjamKeluar('buku_digital'))->toBeFalse()
        ->and($aturan->adalahDigital('buku_digital'))->toBeTrue()
        ->and($aturan->hanyaBacaDiTempat('referensi'))->toBeTrue()
        ->and($aturan->hanyaBacaDiTempat('jurnal'))->toBeTrue()
        ->and($aturan->hanyaBacaDiTempat('majalah'))->toBeTrue();
});

test('validasi stok fisik menegakkan batas 0 <= tersedia <= jumlah_eksemplar', function () {
    $aturan = new AturanJenisKoleksi;

    expect($aturan->stokFisikValid(4, 3))->toBeTrue()
        ->and($aturan->stokFisikValid(2, 0))->toBeTrue()
        ->and($aturan->stokFisikValid(0, 0))->toBeTrue()
        ->and($aturan->stokFisikValid(2, -1))->toBeFalse()
        ->and($aturan->stokFisikValid(-1, 0))->toBeFalse()
        ->and($aturan->stokFisikValid(2, 3))->toBeFalse();
});

test('evaluasi kelayakan pinjam memeriksa status aktif, tunggakan positif, kuota, jenis, dan stok', function () {
    $evaluator = new EvaluasiKelayakanPinjam(kebijakanUji(), new AturanJenisKoleksi);

    $layak = $evaluator->evaluasiPinjam(
        jenisAnggota: 'mahasiswa',
        statusAktif: true,
        jumlahPinjamanAktif: 1,
        jumlahItemKeranjang: 2,
        nominalTunggakanBelumBayar: 0,
        daftarItem: [
            ['jenis_koleksi' => 'buku_komputer', 'jumlah_eksemplar' => 4, 'tersedia' => 2],
            ['jenis_koleksi' => 'buku_umum', 'jumlah_eksemplar' => 2, 'tersedia' => 1],
        ],
    );
    expect($layak->diizinkan)->toBeTrue()
        ->and($layak->alasan)->toBe([]);

    $nonaktif = $evaluator->evaluasiPinjam('mahasiswa', false, 0, 1, 0, [
        ['jenis_koleksi' => 'buku_komputer', 'jumlah_eksemplar' => 2, 'tersedia' => 1],
    ]);
    expect($nonaktif->diizinkan)->toBeFalse();

    $tunggakan = $evaluator->evaluasiPinjam('mahasiswa', true, 0, 1, 2000, [
        ['jenis_koleksi' => 'buku_komputer', 'jumlah_eksemplar' => 2, 'tersedia' => 1],
    ]);
    expect($tunggakan->diizinkan)->toBeFalse();

    $lebihKuota = $evaluator->evaluasiPinjam('mahasiswa', true, 2, 2, 0, [
        ['jenis_koleksi' => 'buku_komputer', 'jumlah_eksemplar' => 2, 'tersedia' => 2],
        ['jenis_koleksi' => 'buku_umum', 'jumlah_eksemplar' => 2, 'tersedia' => 2],
    ]);
    expect($lebihKuota->diizinkan)->toBeFalse();

    $dosenBolehLebih = $evaluator->evaluasiPinjam('dosen', true, 8, 2, 0, [
        ['jenis_koleksi' => 'buku_komputer', 'jumlah_eksemplar' => 2, 'tersedia' => 2],
        ['jenis_koleksi' => 'buku_umum', 'jumlah_eksemplar' => 2, 'tersedia' => 2],
    ]);
    expect($dosenBolehLebih->diizinkan)->toBeTrue();

    $referensi = $evaluator->evaluasiPinjam('mahasiswa', true, 0, 1, 0, [
        ['jenis_koleksi' => 'referensi', 'jumlah_eksemplar' => 2, 'tersedia' => 2],
    ]);
    expect($referensi->diizinkan)->toBeFalse();

    $stokHabis = $evaluator->evaluasiPinjam('mahasiswa', true, 0, 1, 0, [
        ['jenis_koleksi' => 'buku_komputer', 'jumlah_eksemplar' => 2, 'tersedia' => 0],
    ]);
    expect($stokHabis->diizinkan)->toBeFalse();

    $stokRusak = $evaluator->evaluasiPinjam('mahasiswa', true, 0, 1, 0, [
        ['jenis_koleksi' => 'buku_komputer', 'jumlah_eksemplar' => 2, 'tersedia' => 5],
    ]);
    expect($stokRusak->diizinkan)->toBeFalse();
});

test('evaluasi kelayakan perpanjangan menolak extend ke-3, transaksi selesai, tunggakan positif, antrean, dan terlambat', function () {
    $evaluator = new EvaluasiKelayakanPinjam(kebijakanUji(), new AturanJenisKoleksi);
    $jatuhTempo = CarbonImmutable::create(2026, 3, 8, 0, 0, 0, 'Asia/Jakarta');
    $hariIniTepat = CarbonImmutable::create(2026, 3, 7, 10, 0, 0, 'Asia/Jakarta');
    $hariIniTelat = CarbonImmutable::create(2026, 3, 9, 10, 0, 0, 'Asia/Jakarta');

    expect($evaluator->evaluasiPerpanjangan('mahasiswa', true, 'dipinjam', 0, 0, false, $jatuhTempo, $hariIniTepat)->diizinkan)->toBeTrue();
    expect($evaluator->evaluasiPerpanjangan('mahasiswa', true, 'dipinjam', 1, 0, false, $jatuhTempo, $hariIniTepat)->diizinkan)->toBeTrue();
    expect($evaluator->evaluasiPerpanjangan('mahasiswa', true, 'dipinjam', 2, 0, false, $jatuhTempo, $hariIniTepat)->diizinkan)->toBeFalse();
    expect($evaluator->evaluasiPerpanjangan('mahasiswa', true, 'dikembalikan', 0, 0, false, $jatuhTempo, $hariIniTepat)->diizinkan)->toBeFalse();
    expect($evaluator->evaluasiPerpanjangan('mahasiswa', true, 'dipinjam', 0, 1000, false, $jatuhTempo, $hariIniTepat)->diizinkan)->toBeFalse();
    expect($evaluator->evaluasiPerpanjangan('mahasiswa', true, 'dipinjam', 0, 0, true, $jatuhTempo, $hariIniTepat)->diizinkan)->toBeFalse();
    expect($evaluator->evaluasiPerpanjangan('mahasiswa', true, 'terlambat', 0, 0, false, $jatuhTempo, $hariIniTelat)->diizinkan)->toBeFalse();
    expect($evaluator->evaluasiPerpanjangan('mahasiswa', true, 'dipinjam', 0, 0, false, $jatuhTempo, $hariIniTelat)->diizinkan)->toBeFalse();
});

test('kalkulator denda U11 menghitung hari per buku, pengembalian berbeda hari, lintas bulan, dan dosen gratis', function () {
    $kalkulator = new KalkulatorDenda(kebijakanUji());
    $jatuhTempo = CarbonImmutable::create(2026, 3, 8, 23, 0, 0, 'Asia/Jakarta');

    $tepatWaktu = $kalkulator->hitung('mahasiswa', $jatuhTempo, [
        CarbonImmutable::create(2026, 3, 8, 8, 0, 0, 'Asia/Jakarta'),
        CarbonImmutable::create(2026, 3, 8, 17, 0, 0, 'Asia/Jakarta'),
    ]);
    expect($tepatWaktu['total_hari'])->toBe(0)
        ->and($tepatWaktu['nominal'])->toBe(0);

    $lebihAwal = $kalkulator->hitung('mahasiswa', $jatuhTempo, [
        CarbonImmutable::create(2026, 3, 5, 10, 0, 0, 'Asia/Jakarta'),
    ]);
    expect($lebihAwal['total_hari'])->toBe(0)
        ->and($lebihAwal['nominal'])->toBe(0);

    $duaBukuTerlambat = $kalkulator->hitung('mahasiswa', $jatuhTempo, [
        CarbonImmutable::create(2026, 3, 10, 9, 0, 0, 'Asia/Jakarta'),
        CarbonImmutable::create(2026, 3, 10, 15, 0, 0, 'Asia/Jakarta'),
    ]);
    expect($duaBukuTerlambat['total_hari'])->toBe(4)
        ->and($duaBukuTerlambat['nominal'])->toBe(4000);

    $bedaHari = $kalkulator->hitung('mahasiswa', $jatuhTempo, [
        CarbonImmutable::create(2026, 3, 8, 10, 0, 0, 'Asia/Jakarta'),
        CarbonImmutable::create(2026, 3, 10, 10, 0, 0, 'Asia/Jakarta'),
    ]);
    expect($bedaHari['total_hari'])->toBe(2)
        ->and($bedaHari['nominal'])->toBe(2000);

    $lintasBulan = $kalkulator->hitung(
        'mahasiswa',
        CarbonImmutable::create(2026, 3, 30, 0, 0, 0, 'Asia/Jakarta'),
        [CarbonImmutable::create(2026, 4, 2, 0, 0, 0, 'Asia/Jakarta')],
    );
    expect($lintasBulan['total_hari'])->toBe(3)
        ->and($lintasBulan['nominal'])->toBe(3000);

    $lintasFebruari = $kalkulator->hitung(
        'mahasiswa',
        CarbonImmutable::create(2026, 2, 27, 0, 0, 0, 'Asia/Jakarta'),
        [CarbonImmutable::create(2026, 3, 2, 0, 0, 0, 'Asia/Jakarta')],
    );
    expect($lintasFebruari['total_hari'])->toBe(3)
        ->and($lintasFebruari['nominal'])->toBe(3000);

    $dosen = $kalkulator->hitung('dosen', $jatuhTempo, [
        CarbonImmutable::create(2026, 3, 13, 10, 0, 0, 'Asia/Jakarta'),
    ]);
    expect($dosen['total_hari'])->toBe(5)
        ->and($dosen['nominal'])->toBe(0);
});
