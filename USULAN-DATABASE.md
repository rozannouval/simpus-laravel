# SiMPus STMIK-MI | Usulan revisi database untuk diskusi dosen

**22 Desember 2026 · Belum disetujui · Bahan diskusi, tanpa perintah migrasi**

## Keputusan yang dimohon

Kami ingin mempertahankan tujuh tabel BAB IV dan memohon izin menambah **dua tabel** bila login dikelola lokal dan setiap salinan buku wajib dilacak. Setiap bagian dapat diputuskan terpisah. Jika kelas harus tetap identik, kami akan mengikuti pilihan di kolom terakhir.

| ID  | Kasus yang belum terwakili                                                                                                           | Usulan                                                                                        | Jika tetap tujuh tabel                                                                                                |
| --- | ------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| R1  | Excel berisi pegawai dan pimpinan, tetapi `jenis_anggota` hanya menerima mahasiswa dan dosen. Asal `petugas_id` tidak didefinisikan. | Tambah `pengguna_internal`, relasikan `peminjaman.petugas_id` dan pelaku internal pada audit. | Gunakan sumber identitas resmi kampus bila tersedia. Tanpa sumber itu, batasi pengujian peran internal pada simulasi. |
| R2  | Lima salinan satu judul punya stok bersama. QR judul tidak menunjukkan salinan mana yang hilang.                                     | Tambah `eksemplar` dan relasi detail ke salinan fisik yang benar.                             | QR per judul untuk prototipe. Tidak menjanjikan pelacakan per salinan.                                                |
| R3  | Tiga buku satu transaksi kembali pada hari berbeda. Tanggal aktual hanya ada pada induk.                                             | Simpan tanggal aktual, status dan pemeriksa per detail.                                       | Usulan satu transaksi per buku dalam satu konfirmasi. Jika ditolak, transaksi multibuku hanya dikembalikan utuh.      |
| R4  | Stok dapat negatif dan pinjaman tanpa denda berstatus belum bayar.                                                                   | Batasi stok, bedakan nominal nol dan tetapkan aturan tagihan.                                 | Validasi di Laravel, kunci baris, tagih hanya nominal positif yang belum lunas.                                       |
| R5  | Antrean hanya mengenal menunggu, tersedia dan dibatalkan.                                                                            | Tambah status selesai dan kedaluwarsa, waktu pemberitahuan serta batas pengambilan.           | Tampilkan antrean dan ketersediaan. Minta aturan penutupan sebelum mengotomatisasi reservasi.                         |

**Contoh untuk diskusi.** Dua buku jatuh tempo 8 Maret. Buku pertama kembali tanggal 8 dan buku kedua tanggal 10. Denda mahasiswa seharusnya Rp2.000. Mengalikan keterlambatan buku terakhir dengan kedua buku akan menghasilkan Rp4.000. R3 mempertahankan satu nomor transaksi tanpa menagih buku pertama.

**Mohon konfirmasi juga** apakah pemindaian QR melalui browser HP memenuhi opsi mobile, unit mana yang mengesahkan akses staf, dan apakah pengembalian parsial atau pembayaran per buku wajib. Tarif, kuota, kalender semester, hak antrean dan akses pertama perlu keputusan operasional tersendiri.

| Keputusan                       | R1      | R2      | R3      | R4      | R5      |
| ------------------------------- | ------- | ------- | ------- | ------- | ------- |
| Status                          | Terbuka | Terbuka | Terbuka | Terbuka | Terbuka |
| Tanggal dan pemberi persetujuan | —       | —       | —       | —       | —       |
| Catatan atau alternatif         | —       | —       | —       | —       | —       |

## Hubungan data yang diusulkan

Diagram hanya menunjukkan bagian yang berubah. Satu akun internal dapat melayani banyak peminjaman. Peminjaman mandiri tetap boleh tanpa petugas.

```mermaid
erDiagram
    anggota ||--o{ peminjaman : meminjam
    pengguna_internal o|--o{ peminjaman : melayani
    pengguna_internal o|--o{ audit_log : bertindak
    pengguna_internal o|--o{ detail_peminjaman : memeriksa
    peminjaman ||--|{ detail_peminjaman : berisi
    koleksi ||--o{ eksemplar : memiliki
    koleksi ||--o{ detail_peminjaman : tercatat
    eksemplar ||--o{ detail_peminjaman : dipinjam
    peminjaman ||--o| denda : ditagih
```

## Perbedaan terhadap BAB IV halaman 5–7

| Objek               | Kondisi dosen                                        | Draf revisi lengkap                                                                                                                                                                                                |
| ------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `anggota`           | NIM/NIP unik, password_hash, dua jenis anggota       | Struktur tetap. Sumber identitas peminjam dari BAAK.                                                                                                                                                               |
| `pengguna_internal` | Tidak ada                                            | R1. NIP unik, akun aktif, sandi tersimpan sebagai hash, satu peran internal. Jika seorang dosen merangkap pimpinan, akses anggota dan internal terpisah.                                                           |
| `koleksi`           | Stok per judul                                       | R4. Tolak NULL, nilai negatif dan stok melebihi total. R2 menjadikan stok ringkasan data eksemplar.                                                                                                                |
| `eksemplar`         | Tidak ada                                            | R2. Kode inventaris unik, kondisi fisik dan status sirkulasi. Cetak QR dari kode tanpa menyimpan gambar.                                                                                                           |
| `peminjaman`        | Petugas opsional tanpa FK, default denda belum bayar | R1. FK ke akun internal. R4. Tambah status nol. Tetap tulis metode QR secara eksplisit.                                                                                                                            |
| `detail_peminjaman` | ID transaksi, buku, kondisi                          | R2. ID eksemplar dan FK berpasangan. R3. Tanggal aktual, status per buku, pemeriksa bila R1 disetujui.                                                                                                             |
| `denda`             | Bisa banyak baris per transaksi                      | R4. Satu tagihan final per transaksi **hanya jika** pembayaran dilakukan sekaligus saat seluruh buku selesai. Jika pembayaran per pengembalian dibutuhkan, tunda UNIQUE dan rancang rincian tagihan bersama dosen. |
| `waiting_list`      | Tiga status, tanggal tanpa jam                       | R5. Dua status akhir dan dua waktu baru. Prioritas dosen, urut tanggal dan ID sebagai pembeda.                                                                                                                     |
| `audit_log`         | ID anggota tanpa FK                                  | R1. Referensi kedua sumber pelaku. Aktivitas sistem boleh tanpa pelaku manusia. Simpan satu pelaku per kejadian.                                                                                                   |

### Mengapa perubahan ini terbatas

- **Login.** Excel menyediakan data personel. File tidak mengautentikasi pemegang akun. Jika SSO kampus sudah memberi identitas dan peran terverifikasi, evaluasi ulang R1. FK hanya memeriksa keberadaan akun. Laravel tetap memverifikasi status aktif dan kewenangan petugas.
- **Hak internal.** Operator awal ditunjuk kampus dan diprovisikan di luar impor umum. Kolom jabatan dari berkas tidak otomatis memberi hak. Pengguna tidak dapat memberi akses internal kepada diri sendiri.
- **Eksemplar.** FK gabungan mencegah detail untuk judul A menunjuk salinan judul B. Saat meminjam, kunci salinan dan periksa statusnya. Jangan membuat `id_eksemplar` unik sepanjang riwayat peminjaman karena buku yang sama boleh dipinjam lagi setelah kembali.
- **Stok.** Total fisik menghitung salinan tercatat, termasuk perbaikan dan hilang hingga ada kebijakan penghapusan. Stok siap pinjam hanya menghitung `tersedia`. Kurangi jatah antrean aktif saat menghitung jumlah yang boleh diambil umum. Pisahkan koleksi digital dari hitungan stok fisik.
- **Tanggal.** R3 memakai satu jatuh tempo per induk. Perpanjangan berlaku bersama sebelum pengembalian pertama. Jika tenggat tiap buku harus berbeda, perlu keputusan tambahan. Hilang tidak sama dengan dikembalikan. Tunda penutupan kehilangan sampai aturan penyelesaian disepakati.
- **Denda.** Untuk satu tagihan akhir, jumlah hari adalah total hari keterlambatan per buku. Denda berjalan ditampilkan sebagai estimasi, dan tagihan dicatat ketika semua detail selesai. Jangan mengalikan total hari itu dengan jumlah buku lagi.
- **Kompatibilitas.** Kedua default `DATE DEFAULT CURRENT_DATE` pada PDF ditulis `DATE DEFAULT (CURRENT_DATE)` dalam contoh MySQL 8.4 sesuai [aturan ekspresi default MySQL](https://dev.mysql.com/doc/refman/8.4/en/data-type-defaults.html). Konfirmasikan jika SQL kelas berbeda. Pertahankan nama `rfid_tag_id` dan kegunaan aslinya.

## Lampiran | Draf lengkap sembilan tabel untuk MySQL 8.4

**Asumsi hanya untuk menilai desain** — R1–R5 diterima, tagihan tunggal, seluruh peminjaman fisik baru memiliki kode inventaris. Gunakan skema resmi kelas sebagai acuan sebelum ada persetujuan. Contoh ini mendeskripsikan database kosong. Tidak ada instruksi untuk menerapkannya ke database aktif. Belum diuji pada server MySQL.

```sql
-- 1. Anggota sesuai BAB IV
CREATE TABLE anggota (
    id_anggota VARCHAR(20) PRIMARY KEY,
    nim_nip VARCHAR(20) UNIQUE NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE,
    no_telepon VARCHAR(15),
    jenis_anggota ENUM('mahasiswa','dosen') NOT NULL,
    jurusan_prodi VARCHAR(50),
    status_aktif BOOLEAN DEFAULT TRUE,
    tanggal_daftar DATE DEFAULT (CURRENT_DATE),
    rfid_tag_id VARCHAR(50) UNIQUE,
    password_hash VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. R1
CREATE TABLE pengguna_internal (
    id_pengguna VARCHAR(20) PRIMARY KEY,
    nip VARCHAR(20) UNIQUE NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    no_telepon VARCHAR(15),
    role ENUM('petugas','pimpinan') NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    status_aktif BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. R4
CREATE TABLE koleksi (
    id_buku INT AUTO_INCREMENT PRIMARY KEY,
    isbn VARCHAR(20),
    judul VARCHAR(200) NOT NULL,
    pengarang VARCHAR(100),
    penerbit VARCHAR(100),
    tahun_terbit YEAR,
    jenis_koleksi ENUM('buku_komputer','buku_umum','majalah',
                       'jurnal','referensi','buku_digital') NOT NULL,
    kategori VARCHAR(50),
    jumlah_eksemplar INT NOT NULL DEFAULT 1,
    tersedia INT NOT NULL DEFAULT 1,
    lokasi_rak VARCHAR(20),
    sinopsis TEXT,
    cover_image VARCHAR(255),
    rfid_tag_id VARCHAR(50) UNIQUE,
    digital_file_path VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ck_stok CHECK (jumlah_eksemplar >= 0
        AND tersedia BETWEEN 0 AND jumlah_eksemplar)
) ENGINE=InnoDB;

-- 4. R2
CREATE TABLE eksemplar (
    id_eksemplar INT AUTO_INCREMENT PRIMARY KEY,
    id_buku INT NOT NULL,
    kode_inventaris VARCHAR(50) UNIQUE NOT NULL,
    kondisi ENUM('baik','rusak_ringan','rusak_berat') NOT NULL DEFAULT 'baik',
    status ENUM('tersedia','dipinjam','perbaikan','hilang') NOT NULL DEFAULT 'tersedia',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_judul_salinan (id_buku, id_eksemplar),
    FOREIGN KEY (id_buku) REFERENCES koleksi(id_buku)
) ENGINE=InnoDB;

-- 5. R1, R4
CREATE TABLE peminjaman (
    id_transaksi VARCHAR(30) PRIMARY KEY,
    id_anggota VARCHAR(20) NOT NULL,
    tanggal_pinjam DATE NOT NULL,
    tanggal_kembali_rencana DATE NOT NULL,
    tanggal_kembali_aktual DATE,
    status ENUM('dipinjam','dikembalikan','terlambat') DEFAULT 'dipinjam',
    jumlah_extend INT DEFAULT 0,
    total_denda DECIMAL(10,2) DEFAULT 0.00,
    status_denda ENUM('belum_bayar','sudah_bayar','tidak_ada_denda')
        NOT NULL DEFAULT 'tidak_ada_denda',
    metode_deteksi ENUM('rfid','manual','qr_code') DEFAULT 'rfid',
    petugas_id VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_anggota) REFERENCES anggota(id_anggota),
    FOREIGN KEY (petugas_id) REFERENCES pengguna_internal(id_pengguna)
) ENGINE=InnoDB;

-- 6. R2, R3. Pemeriksa internal bergantung pada R1.
CREATE TABLE detail_peminjaman (
    id_detail INT AUTO_INCREMENT PRIMARY KEY,
    id_transaksi VARCHAR(30) NOT NULL,
    id_buku INT NOT NULL,
    kondisi_buku ENUM('baik','rusak_ringan','rusak_berat') DEFAULT 'baik',
    id_eksemplar INT NOT NULL,
    tanggal_kembali_aktual DATE,
    status_detail ENUM('dipinjam','dikembalikan','hilang') NOT NULL DEFAULT 'dipinjam',
    petugas_kembali_id VARCHAR(20),
    FOREIGN KEY (id_transaksi) REFERENCES peminjaman(id_transaksi),
    FOREIGN KEY (id_buku) REFERENCES koleksi(id_buku),
    FOREIGN KEY (id_buku, id_eksemplar) REFERENCES eksemplar(id_buku, id_eksemplar),
    FOREIGN KEY (petugas_kembali_id) REFERENCES pengguna_internal(id_pengguna)
) ENGINE=InnoDB;

-- 7. R4. UNIQUE hanya untuk kebijakan satu tagihan final.
CREATE TABLE denda (
    id_denda INT AUTO_INCREMENT PRIMARY KEY,
    id_transaksi VARCHAR(30) NOT NULL UNIQUE,
    jumlah_hari_terlambat INT NOT NULL,
    nominal_denda DECIMAL(10,2) NOT NULL,
    tanggal_bayar DATE,
    metode_pembayaran ENUM('tunai','transfer','e_wallet'),
    status_pembayaran ENUM('belum_bayar','lunas') DEFAULT 'belum_bayar',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_transaksi) REFERENCES peminjaman(id_transaksi),
    CONSTRAINT ck_hari CHECK (jumlah_hari_terlambat >= 0),
    CONSTRAINT ck_nominal CHECK (nominal_denda >= 0)
) ENGINE=InnoDB;

-- 8. R5
CREATE TABLE waiting_list (
    id_waitlist INT AUTO_INCREMENT PRIMARY KEY,
    id_buku INT NOT NULL,
    id_anggota VARCHAR(20) NOT NULL,
    tanggal_request DATE DEFAULT (CURRENT_DATE),
    status ENUM('menunggu','tersedia','dibatalkan','selesai','kedaluwarsa')
        DEFAULT 'menunggu',
    waktu_notifikasi DATETIME NULL,
    batas_pengambilan DATETIME NULL,
    FOREIGN KEY (id_buku) REFERENCES koleksi(id_buku),
    FOREIGN KEY (id_anggota) REFERENCES anggota(id_anggota)
) ENGINE=InnoDB;

-- 9. R1
CREATE TABLE audit_log (
    id_log INT AUTO_INCREMENT PRIMARY KEY,
    id_anggota VARCHAR(20),
    aksi VARCHAR(100),
    deskripsi TEXT,
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    id_pengguna_internal VARCHAR(20),
    FOREIGN KEY (id_anggota) REFERENCES anggota(id_anggota),
    FOREIGN KEY (id_pengguna_internal) REFERENCES pengguna_internal(id_pengguna)
) ENGINE=InnoDB;
```

## Jika persetujuan hanya sebagian

Terapkan hanya bagian yang tercantum dalam keputusan tertulis. R2 tanpa R3 tetap bisa melacak salinan dengan pengembalian utuh. R3 tanpa R2 menyimpan tanggal per detail berdasarkan judul, tanpa janji pelacakan fisik. Tanpa R1, lepas seluruh referensi internal dari usulan yang akan direvisi. Tanpa R4, pertahankan enum denda lama dan periksa nominal positif di aplikasi.

Untuk data lama, inventarisasi ID yatim, tagihan ganda, NULL, stok tidak konsisten dan riwayat sebelum menambah batasan. Jangan menebak salinan fisik atau siapa petugasnya. Susun pemetaan, salinan cadangan dan uji pemulihan sebelum migrasi yang diotorisasi terpisah. Jangan menjalankan CREATE TABLE di atas pada tabel yang sudah ada.
