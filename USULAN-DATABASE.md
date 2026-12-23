# SiMPus STMIK-MI | Usulan revisi database untuk diskusi dosen

**23 Desember 2026 · Belum disetujui dosen · Bahan diskusi (expand & migrate diuji pada DB development/test terisolasi)**

## Keputusan yang dimohon

Kami ingin mempertahankan tujuh tabel BAB IV dan memohon izin merevisi **R1** menjadi **satu tabel `anggota`** sebagai sumber identitas dan akun seluruh pengguna (tanpa tabel `pengguna_internal` terpisah pada rancangan target), serta menambah tabel **`eksemplar`** (R2) bila setiap salinan buku wajib dilacak. Dengan penyatuan R1, rancangan target menjadi **delapan tabel** bila R2 disetujui (atau **tujuh tabel** bila tanpa R2). Selama masa transisi menuju persetujuan dosen, tabel `pengguna_internal` lama tetap dipertahankan (*expand → migrate → contract*) agar rollback tetap aman.

| ID | Kasus yang belum terwakili | Usulan terbaru | Jika tetap kolom BAB IV |
| --- | --- | --- | --- |
| R1 | Excel berisi pegawai dan pimpinan, tetapi `jenis_anggota` hanya menerima mahasiswa dan dosen. Asal `petugas_id` tidak didefinisikan. | **Penyatuan satu tabel `anggota`**: perluas `jenis_anggota ENUM('mahasiswa','dosen','pegawai') NOT NULL` dan tambah `role ENUM('anggota','petugas','pimpinan') NOT NULL DEFAULT 'anggota'`. Relasikan `peminjaman.petugas_id`, `detail_peminjaman.petugas_kembali_id`, dan `audit_log.id_anggota` (serta kolom transisi `audit_log.id_pengguna_internal`) ke `anggota.id_anggota`. **Tidak perlu tabel `pengguna_internal` terpisah.** | Gunakan sumber identitas resmi kampus bila tersedia. Tanpa sumber itu, batasi pengujian peran internal pada simulasi. |
| R2 | Lima salinan satu judul punya stok bersama. QR judul tidak menunjukkan salinan mana yang hilang. | Tambah `eksemplar` dan relasi detail ke salinan fisik yang benar. | QR per judul untuk prototipe. Tidak menjanjikan pelacakan per salinan. |
| R3 | Tiga buku satu transaksi kembali pada hari berbeda. Tanggal aktual hanya ada pada induk. | Simpan tanggal aktual, status dan pemeriksa per detail. | Usulan satu transaksi per buku dalam satu konfirmasi. Jika ditolak, transaksi multibuku hanya dikembalikan utuh. |
| R4 | Stok dapat negatif dan pinjaman tanpa denda berstatus belum bayar. | Batasi stok, bedakan nominal nol dan tetapkan aturan tagihan. | Validasi di Laravel, kunci baris, tagih hanya nominal positif yang belum lunas. |
| R5 | Antrean hanya mengenal menunggu, tersedia dan dibatalkan. | Tambah status selesai dan kedaluwarsa, waktu pemberitahuan serta batas pengambilan. | Tampilkan antrean dan ketersediaan. Minta aturan penutupan sebelum mengotomatisasi reservasi. |

**Pemisahan `jenis_anggota` dan `role` pada R1.**
- `jenis_anggota` menentukan kategori civitas akademika dan kebijakan peminjaman (durasi, kuota, denda, perpanjangan, prioritas antrean).
- `role` menentukan hak akses aplikasi, dashboard tujuan pasca-login, dan otorisasi modul.
- Contoh kombinasi valid: `mahasiswa+anggota`, `dosen+anggota`, `pegawai+petugas`, `pegawai+pimpinan`, `dosen+petugas`, `dosen+pimpinan`.
- Dosen dengan `role` `petugas`/`pimpinan` tetap memiliki hak peminjaman sebagai dosen dan dapat berpindah ruang kerja melalui menu akun tanpa login ulang.
- `pegawai` **tidak** mendapat hak peminjaman otomatis sampai kebijakan kampus ditetapkan.

**Contoh untuk diskusi.** Dua buku jatuh tempo 8 Maret. Buku pertama kembali tanggal 8 dan buku kedua tanggal 10. Denda mahasiswa seharusnya Rp2.000. Mengalikan keterlambatan buku terakhir dengan kedua buku akan menghasilkan Rp4.000. R3 mempertahankan satu nomor transaksi tanpa menagih buku pertama.

**Mohon konfirmasi juga** apakah pemindaian QR melalui browser HP memenuhi opsi mobile, unit mana yang mengesahkan akses staf, kebijakan peminjaman bagi `pegawai`, serta apakah pengembalian parsial atau pembayaran per buku wajib. Tarif, kuota, kalender semester, hak antrean dan akses pertama perlu keputusan operasional tersendiri.

| Keputusan | R1 (revisi satu tabel `anggota`) | R2 | R3 | R4 | R5 |
| --- | --- | --- | --- | --- | --- |
| Status | Terbuka (usulan direvisi, diuji lokal expand/migrate) | Terbuka | Terbuka | Terbuka | Terbuka |
| Tanggal dan pemberi persetujuan | Menunggu persetujuan dosen | — | — | — | — |
| Catatan atau alternatif | Tahap *contract* (`000005_drop_pengguna_internal_table`) telah dijalankan pada DB lokal `simpus` & `simpus_test` atas persetujuan pemilik proyek (8 tabel InnoDB bersih). Kolom transisi `audit_log.id_pengguna_internal` masih dipertahankan (FK ke `anggota.id_anggota`). | — | — | — | — |

## Hubungan data yang diusulkan

Diagram menunjukkan rancangan target terbaru. Satu akun `anggota` dengan `role` `petugas`/`pimpinan` dapat melayani banyak peminjaman, memeriksa pengembalian, dan tercatat pada audit. Peminjaman mandiri melalui QR tetap memakai `petugas_id = NULL`.

```mermaid
erDiagram
    anggota ||--o{ peminjaman : "meminjam (id_anggota)"
    anggota o|--o{ peminjaman : "melayani (petugas_id)"
    anggota o|--o{ audit_log : "bertindak (id_anggota)"
    anggota o|--o{ detail_peminjaman : "memeriksa (petugas_kembali_id)"
    peminjaman ||--|{ detail_peminjaman : berisi
    koleksi ||--o{ eksemplar : memiliki
    koleksi ||--o{ detail_peminjaman : tercatat
    eksemplar ||--o{ detail_peminjaman : dipinjam
    peminjaman ||--o| denda : ditagih
```

## Perbedaan terhadap BAB IV halaman 5–7

| Objek | Kondisi dosen | Draf revisi lengkap terbaru |
| --- | --- | --- |
| `anggota` | NIM/NIP unik, `password_hash`, dua jenis anggota (`mahasiswa`, `dosen`) | R1 revisi. Perluas `jenis_anggota` menjadi `ENUM('mahasiswa','dosen','pegawai')` dan tambah `role ENUM('anggota','petugas','pimpinan') NOT NULL DEFAULT 'anggota'`. Menjadi satu-satunya sumber autentikasi (guard `web`). |
| `pengguna_internal` | Tidak ada | **Dihapus** pada rancangan target maupun DB lokal `simpus` & `simpus_test` melalui migration `2026_12_23_000005_drop_pengguna_internal_table.php` (backup `mysqldump` tersimpan sebelum penghapusan). |
| `koleksi` | Stok per judul | R4. Tolak NULL, nilai negatif dan stok melebihi total. R2 menjadikan stok ringkasan data eksemplar. |
| `eksemplar` | Tidak ada | R2. Kode inventaris unik, kondisi fisik dan status sirkulasi. Cetak QR dari kode tanpa menyimpan gambar. |
| `peminjaman` | Petugas opsional tanpa FK, default denda belum bayar | R1 revisi. FK `petugas_id` → `anggota(id_anggota)` (tetap nullable untuk QR mandiri). R4. Tambah status nol. Tetap tulis metode QR secara eksplisit. |
| `detail_peminjaman` | ID transaksi, buku, kondisi | R2. ID eksemplar dan FK berpasangan. R3. Tanggal aktual, status per buku, pemeriksa `petugas_kembali_id` → `anggota(id_anggota)`. |
| `denda` | Bisa banyak baris per transaksi | R4. Satu tagihan final per transaksi **hanya jika** pembayaran dilakukan sekaligus saat seluruh buku selesai. Jika pembayaran per pengembalian dibutuhkan, tunda UNIQUE dan rancang rincian tagihan bersama dosen. |
| `waiting_list` | Tiga status, tanggal tanpa jam | R5. Dua status akhir dan dua waktu baru. Prioritas dosen, urut tanggal dan ID sebagai pembeda. |
| `audit_log` | ID anggota tanpa FK | R1 revisi. FK `id_anggota` → `anggota(id_anggota)`. Kolom transisi `id_pengguna_internal` juga diarahkan ke `anggota(id_anggota)` (constraint `fk_audit_aktor_anggota`) sampai disetujui untuk diganti/disederhanakan. Aktivitas sistem boleh tanpa pelaku manusia. |

### Mengapa perubahan ini terbatas dan bagaimana strategi migrasinya

- **Satu sumber login.** `anggota` menjadi satu-satunya tabel autentikasi (guard `web`, identifier `nim_nip`, sandi `password_hash`). Tidak ada pemilihan role sebelum login dan tidak ada tabel `users` bawaan Laravel.
- **Hak internal.** Operator awal ditunjuk kampus dan diprovisikan lewat CLI teraudit (`simpus:buat-pengguna-internal`). Kolom `role` pada impor Excel tidak boleh menaikkan hak ke `petugas`/`pimpinan` atau menimpa role lama bila kosong.
- **Strategi Expand → Migrate → Contract.** Migration `000004` + `000005`:
  1. Memperluas `anggota.jenis_anggota` (`pegawai`) dan menambah `anggota.role` (`DEFAULT 'anggota'`).
  2. Memindahkan baris `pengguna_internal` yang bebas konflik `nim_nip`/`email` ke `anggota` (`jenis_anggota='pegawai'`, mempertahankan `id_anggota`, `password_hash`, `status_aktif`, `role`, `created_at`). Berhenti dengan error bila ada konflik identitas.
  3. Mengisi balik `audit_log.id_anggota = id_pengguna_internal` bila masih kosong.
  4. Mengarahkan ulang FK `peminjaman.petugas_id`, `detail_peminjaman.petugas_kembali_id`, dan `audit_log.id_pengguna_internal` ke `anggota(id_anggota)`.
  5. Menghapus tabel `pengguna_internal` melalui migration terpisah `2026_12_23_000005_drop_pengguna_internal_table.php` (setelah memastikan nol FK yang merujuk ke tabel tersebut dan cadangan `mysqldump` tersedia).
- **Prosedur rollback & pemulihan.**
  - Sebelum menerapkan migrasi pada database yang berisi data, selalu lakukan `mysqldump` cadangan di luar repo.
  - `down()` pada `000005` membuat ulang struktur tabel `pengguna_internal` kosong; `down()` pada `000004` dijaga agar menolak rollback bila ada baris `pegawai` baru atau transaksi/antrean yang bergantung pada baris hasil migrasi.
  - Karena DDL MySQL tidak sepenuhnya transaksional, pemulihan penuh darurat tetap menggunakan file cadangan `mysqldump`.
- **Eksemplar, Stok, Tanggal, Denda, Kompatibilitas.** Tidak berubah dari usulan sebelumnya: FK gabungan `(id_buku, id_eksemplar)`, `0 <= tersedia <= jumlah_eksemplar`, R3 satu jatuh tempo per induk, denda dihitung per hari keterlambatan per buku, dan `DATE DEFAULT (CURRENT_DATE)` untuk MySQL 8.x.

## Lampiran | Draf target delapan tabel untuk MySQL 8.4

**Asumsi hanya untuk menilai desain** — R1 (revisi satu tabel `anggota`) dan R2–R5 diterima, tagihan tunggal, seluruh peminjaman fisik baru memiliki kode inventaris. Gunakan skema resmi kelas sebagai acuan sebelum ada persetujuan. Contoh ini mendeskripsikan database kosong. Jangan menjalankan `CREATE TABLE` di bawah pada tabel yang sudah ada.

```sql
-- 1. Anggota (R1 revisi: identitas tunggal & pemisahan jenis_anggota vs role)
CREATE TABLE anggota (
    id_anggota VARCHAR(20) PRIMARY KEY,
    nim_nip VARCHAR(20) UNIQUE NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE,
    no_telepon VARCHAR(15),
    jenis_anggota ENUM('mahasiswa','dosen','pegawai') NOT NULL,
    jurusan_prodi VARCHAR(50),
    role ENUM('anggota','petugas','pimpinan') NOT NULL DEFAULT 'anggota',
    status_aktif BOOLEAN DEFAULT TRUE,
    tanggal_daftar DATE DEFAULT (CURRENT_DATE),
    rfid_tag_id VARCHAR(50) UNIQUE,
    password_hash VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- (Catatan: tabel pengguna_internal tidak dibuat pada rancangan target.
--  Pada DB transisi yang sudah memilikinya, tabel tetap disimpan sampai persetujuan contract/drop.)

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

-- 5. R1 revisi, R4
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
    FOREIGN KEY (petugas_id) REFERENCES anggota(id_anggota)
) ENGINE=InnoDB;

-- 6. R2, R3. Pemeriksa internal merujuk ke anggota(id_anggota).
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
    FOREIGN KEY (petugas_kembali_id) REFERENCES anggota(id_anggota)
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

-- 9. R1 revisi (target: satu kolom id_anggota; pada DB transisi id_pengguna_internal tetap FK ke anggota)
CREATE TABLE audit_log (
    id_log INT AUTO_INCREMENT PRIMARY KEY,
    id_anggota VARCHAR(20),
    aksi VARCHAR(100),
    deskripsi TEXT,
    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    FOREIGN KEY (id_anggota) REFERENCES anggota(id_anggota)
) ENGINE=InnoDB;
```

## Jika persetujuan hanya sebagian

Terapkan hanya bagian yang tercantum dalam keputusan tertulis. R2 tanpa R3 tetap bisa melacak salinan dengan pengembalian utuh. R3 tanpa R2 menyimpan tanggal per detail berdasarkan judul, tanpa janji pelacakan fisik. Tanpa R1, lepas seluruh referensi internal dari usulan yang akan direvisi. Tanpa R4, pertahankan enum denda lama dan periksa nominal positif di aplikasi.

Untuk data lama, inventarisasi ID yatim, tagihan ganda, NULL, stok tidak konsisten dan riwayat sebelum menambah batasan. Jangan menebak salinan fisik atau siapa petugasnya. Susun pemetaan, salinan cadangan dan uji pemulihan sebelum migrasi yang diotorisasi terpisah. Jangan menjalankan CREATE TABLE di atas pada tabel yang sudah ada.
