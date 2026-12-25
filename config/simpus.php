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

    /*
    |--------------------------------------------------------------------------
    | Parameter Koleksi Digital Lokal / Pengujian (D08)
    |--------------------------------------------------------------------------
    |
    | Mahasiswa dapat membaca daring tanpa batas dengan unduhan harian terbatas.
    | Dosen dapat mengunduh penuh dengan batas cetak sesuai lisensi.
    |
    */
    'digital' => [
        'disk' => 'digital',
        'max_unduh_mahasiswa_per_hari' => 2,
        'ekstensi_diizinkan' => ['pdf'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Parameter Notifikasi Simulasi / Pengujian (D07)
    |--------------------------------------------------------------------------
    |
    | Selama keputusan kanal produksi (D07) belum ditetapkan, mode_simulasi
    | membatasi pengiriman hanya ke mailer lokal aman ('array' atau 'log').
    |
    */
    'notifikasi' => [
        'mode_simulasi' => true,
        'mailer_simulasi' => env('SIMPUS_NOTIFIKASI_MAILER', 'log'),
        'hari_pengingat_sebelum_jatuh_tempo' => 3,
        'jendela_koleksi_baru_jam' => 24,
        'jam_jadwal_harian' => '07:00',
    ],
];
