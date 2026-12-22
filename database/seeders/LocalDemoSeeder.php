<?php

namespace Database\Seeders;

use App\Models\Anggota;
use App\Models\Eksemplar;
use App\Models\Koleksi;
use App\Models\PenggunaInternal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class LocalDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('LocalDemoSeeder hanya boleh dijalankan pada environment local.');
        }

        $defaultConnection = (string) config('database.default');
        $connConfig = (array) config('database.connections.'.$defaultConnection, []);
        $driver = isset($connConfig['driver']) ? (string) $connConfig['driver'] : '';
        $host = isset($connConfig['host']) ? (string) $connConfig['host'] : '';

        if ($driver !== 'mysql' || ! in_array($host, ['127.0.0.1', 'localhost'], true)) {
            throw new RuntimeException("LocalDemoSeeder ditolak: driver={$driver}, host={$host} bukan MySQL lokal.");
        }

        $row = DB::selectOne('SELECT DATABASE() AS db');
        $activeDb = is_object($row) && isset($row->db) ? (string) $row->db : '';

        if ($activeDb !== 'simpus') {
            throw new RuntimeException("LocalDemoSeeder hanya boleh dijalankan pada DB lokal [simpus], bukan [{$activeDb}].");
        }

        $this->seedAnggota();
        $this->seedPenggunaInternal();
        $this->seedKoleksiDanEksemplar();
    }

    private function seedAnggota(): void
    {
        $rows = [
            [
                'id_anggota' => 'MHS-DEMO-01',
                'nim_nip' => '2024001',
                'nama_lengkap' => 'Ayu Laras (Demo)',
                'email' => 'mahasiswa.demo@example.invalid',
                'no_telepon' => '081200000101',
                'jenis_anggota' => 'mahasiswa',
                'jurusan_prodi' => 'Sistem Informasi',
                'status_aktif' => true,
                'password_hash' => Hash::make('DemoMhs#2026'),
            ],
            [
                'id_anggota' => 'MHS-DEMO-02',
                'nim_nip' => '2024002',
                'nama_lengkap' => 'Budi Nonaktif (Demo)',
                'email' => 'nonaktif.demo@example.invalid',
                'no_telepon' => '081200000102',
                'jenis_anggota' => 'mahasiswa',
                'jurusan_prodi' => 'Teknik Informatika',
                'status_aktif' => false,
                'password_hash' => Hash::make('DemoMhs#2026'),
            ],
            [
                'id_anggota' => 'DSN-DEMO-01',
                'nim_nip' => '1985001',
                'nama_lengkap' => 'Arif Raka, M.Kom. (Demo)',
                'email' => 'dosen.demo@example.invalid',
                'no_telepon' => '081200000103',
                'jenis_anggota' => 'dosen',
                'jurusan_prodi' => 'Teknik Informatika',
                'status_aktif' => true,
                'password_hash' => Hash::make('DemoDsn#2026'),
            ],
        ];

        foreach ($rows as $row) {
            Anggota::query()->updateOrCreate(
                ['id_anggota' => $row['id_anggota']],
                $row,
            );
        }
    }

    private function seedPenggunaInternal(): void
    {
        $rows = [
            [
                'id_pengguna' => 'PTG-DEMO-01',
                'nip' => '1990001',
                'nama_lengkap' => 'Sinta Petugas (Demo)',
                'email' => 'petugas.demo@example.invalid',
                'no_telepon' => '081200000201',
                'role' => 'petugas',
                'status_aktif' => true,
                'password_hash' => Hash::make('DemoPtg#2026'),
            ],
            [
                'id_pengguna' => 'PMP-DEMO-01',
                'nip' => '1978001',
                'nama_lengkap' => 'Dr. Hendra Pimpinan (Demo)',
                'email' => 'pimpinan.demo@example.invalid',
                'no_telepon' => '081200000202',
                'role' => 'pimpinan',
                'status_aktif' => true,
                'password_hash' => Hash::make('DemoPmp#2026'),
            ],
        ];

        foreach ($rows as $row) {
            PenggunaInternal::query()->updateOrCreate(
                ['id_pengguna' => $row['id_pengguna']],
                $row,
            );
        }
    }

    private function seedKoleksiDanEksemplar(): void
    {
        $catalog = [
            [
                'isbn' => '978-602-0001-01-1',
                'judul' => 'Arsitektur Sistem Informasi dan Rekayasa Perangkat Lunak',
                'pengarang' => 'Dr. Hendra Kusuma Wijaya',
                'penerbit' => 'Pustaka Informatika Nusantara',
                'tahun_terbit' => 2025,
                'jenis_koleksi' => 'buku_komputer',
                'kategori' => 'Rekayasa Perangkat Lunak',
                'jumlah_eksemplar' => 3,
                'tersedia' => 2,
                'lokasi_rak' => 'RAK-TI-02',
                'sinopsis' => 'Perancangan arsitektur modular, pengujian otomatis, serta tata kelola perubahan basis data.',
                'eksemplar' => [
                    ['kode_inventaris' => 'INV-0001', 'kondisi' => 'baik', 'status' => 'tersedia'],
                    ['kode_inventaris' => 'INV-0002', 'kondisi' => 'baik', 'status' => 'tersedia'],
                    ['kode_inventaris' => 'INV-0003', 'kondisi' => 'baik', 'status' => 'dipinjam'],
                ],
            ],
            [
                'isbn' => '978-602-0001-02-8',
                'judul' => 'Metode Penelitian Kuantitatif',
                'pengarang' => 'Siti Rahmawati',
                'penerbit' => 'Cakrawala Akademika',
                'tahun_terbit' => 2024,
                'jenis_koleksi' => 'buku_umum',
                'kategori' => 'Metodologi',
                'jumlah_eksemplar' => 2,
                'tersedia' => 1,
                'lokasi_rak' => 'RAK-UM-05',
                'sinopsis' => 'Panduan penyusunan instrumen, teknik sampling, dan pengujian hipotesis untuk tugas akhir.',
                'eksemplar' => [
                    ['kode_inventaris' => 'INV-0004', 'kondisi' => 'baik', 'status' => 'tersedia'],
                    ['kode_inventaris' => 'INV-0005', 'kondisi' => 'baik', 'status' => 'dipinjam'],
                ],
            ],
            [
                'isbn' => '978-602-0001-03-5',
                'judul' => 'Jaringan Komputer Modern',
                'pengarang' => 'Bagas Adi Saputra',
                'penerbit' => 'Tekno Press',
                'tahun_terbit' => 2023,
                'jenis_koleksi' => 'buku_komputer',
                'kategori' => 'Jaringan',
                'jumlah_eksemplar' => 1,
                'tersedia' => 0,
                'lokasi_rak' => 'RAK-TI-07',
                'sinopsis' => 'Konsep routing, VLAN, pengamanan jaringan lokal, dan pemantauan lalu lintas laboratorium.',
                'eksemplar' => [
                    ['kode_inventaris' => 'INV-0006', 'kondisi' => 'baik', 'status' => 'dipinjam'],
                ],
            ],
            [
                'isbn' => '978-602-0001-04-2',
                'judul' => 'Kamus Besar Istilah Ilmu Komputer',
                'pengarang' => 'Tim Redaksi STMIK-MI',
                'penerbit' => 'STMIK-MI Press',
                'tahun_terbit' => 2024,
                'jenis_koleksi' => 'referensi',
                'kategori' => 'Referensi',
                'jumlah_eksemplar' => 1,
                'tersedia' => 1,
                'lokasi_rak' => 'RAK-REF-01',
                'sinopsis' => 'Koleksi acuan istilah komputasi. Hanya dapat dibaca di ruang baca perpustakaan.',
                'eksemplar' => [
                    ['kode_inventaris' => 'INV-0007', 'kondisi' => 'baik', 'status' => 'tersedia'],
                ],
            ],
            [
                'isbn' => '978-602-0001-05-9',
                'judul' => 'Jurnal Sistem Informasi Vol. 12 No. 2',
                'pengarang' => 'Program Studi Sistem Informasi',
                'penerbit' => 'LPPM STMIK-MI',
                'tahun_terbit' => 2026,
                'jenis_koleksi' => 'jurnal',
                'kategori' => 'Terbitan Berkala',
                'jumlah_eksemplar' => 1,
                'tersedia' => 1,
                'lokasi_rak' => 'RAK-JRN-03',
                'sinopsis' => 'Kumpulan artikel penelitian terapan mengenai transformasi layanan digital dan audit keamanan web.',
                'eksemplar' => [
                    ['kode_inventaris' => 'INV-0008', 'kondisi' => 'baik', 'status' => 'tersedia'],
                ],
            ],
            [
                'isbn' => '978-602-0001-07-3',
                'judul' => 'Panduan Praktis Keamanan Aplikasi Web',
                'pengarang' => 'Raka Mahendra',
                'penerbit' => 'Pustaka Digital Nusantara',
                'tahun_terbit' => 2025,
                'jenis_koleksi' => 'buku_digital',
                'kategori' => 'Keamanan Siber',
                'jumlah_eksemplar' => 0,
                'tersedia' => 0,
                'lokasi_rak' => null,
                'sinopsis' => 'Buku elektronik mengenai autentikasi, otorisasi, CSRF, dan validasi input.',
                'eksemplar' => [],
            ],
        ];

        foreach ($catalog as $item) {
            $eksemplarRows = $item['eksemplar'];
            unset($item['eksemplar']);

            $koleksi = Koleksi::query()->updateOrCreate(
                ['isbn' => $item['isbn']],
                $item,
            );

            foreach ($eksemplarRows as $salinan) {
                Eksemplar::query()->updateOrCreate(
                    ['kode_inventaris' => $salinan['kode_inventaris']],
                    [
                        'id_buku' => $koleksi->id_buku,
                        'kondisi' => $salinan['kondisi'],
                        'status' => $salinan['status'],
                    ],
                );
            }
        }
    }
}
