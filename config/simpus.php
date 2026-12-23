<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Parameter Sirkulasi Lokal / Pengujian (D03, D04, D06)
    |--------------------------------------------------------------------------
    |
    | Nilai di bawah merupakan parameter lokal/simulasi sebelum kebijakan final
    | kampus disahkan. Jangan memperlakukan nilai ini sebagai kebijakan produksi.
    |
    */
    'sirkulasi' => [
        'kuota_mahasiswa' => 3,
        'kuota_dosen' => 10,
        'durasi_pinjam_mahasiswa_hari' => 7,
        'durasi_perpanjangan_mahasiswa_hari' => 7,
        'maks_perpanjangan_mahasiswa' => 2,
        'tarif_denda_per_hari' => 1000,
        'izinkan_perpanjangan_saat_terlambat' => false,
        'zona_waktu' => 'Asia/Jakarta',
        'akhir_semester_uji' => env('SIMPUS_AKHIR_SEMESTER_UJI'),
    ],
];
