# SiMPus STMIK-MI · Spesifikasi sistem

**Revisi 2 · 22 Desember 2026.** Starter kit Laravel + React terpasang menurut pemilik. Login dan dashboard masih bawaan. Migration belum dicoba oleh pemilik. Agen harus memverifikasi kondisi aktual di T00. Belum ada persetujuan perubahan skema yang tercatat.

**Tujuan** — Anggota menemukan buku, memindai QR dari browser HP, memeriksa tanggal kembali, lalu mengonfirmasi pinjaman. Petugas memverifikasi pengembalian fisik dan mencatat pembayaran. Pimpinan memantau layanan melalui laporan.

**Acuan** — Dokumen Analisis Dan Perancangan SiMPus (1).pdf, STMIK-MI. BAB II halaman 1 memuat aktor, koleksi, dan denda. BAB III halaman 2–5 memuat alur. BAB IV halaman 5–7 memuat SQL. BAB V–VI halaman 7–9 memuat desain dan pertanyaan terbuka. BAB VII halaman 9–10 memberi urutan pengembangan.

Baca [PLAN.md](./PLAN.md) untuk tahapan dan [AGENTS.md](./AGENTS.md) untuk batas kerja agen.

## 1. Keputusan dan batas produk

| Dasar                    | Ketentuan                                                                                                                                                                                          |
| ------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Arahan dosen             | Gunakan skema yang sama dengan kelas. Setiap perubahan memerlukan persetujuan dosen sebelumnya.                                                                                                    |
| Pilihan pemilik proyek   | Web Laravel, React, shadcn/ui, MySQL melalui Laragon untuk pengembangan lokal, pemindaian QR melalui kamera perangkat.                                                                             |
| Rekomendasi implementasi | Pertahankan satu aplikasi Laravel + React dengan Inertia, TypeScript, Tailwind dan shadcn/ui sesuai lockfile. Gunakan pustaka QR yang sudah ada atau evaluasi `qrcode.react` dan `@zxing/browser`. |
| Sasaran demo awal        | Login anggota, katalog, pemindaian, pratinjau, pinjam, riwayat, pengembalian terverifikasi dan contoh denda dengan data sintetis.                                                                  |
| Di luar demo awal        | RFID, computer vision, aplikasi native, payment gateway, rekomendasi AI, gamifikasi, dan integrasi SIAKAD.                                                                                         |

QR adalah opsi 2 dalam BAB III. Penggunaan browser HP sebagai pengganti aplikasi mobile khusus perlu dikonfirmasi. Usulan teknis di bawah dapat diprototipekan dengan data uji selama tidak mengubah skema.

### Jalur implementasi

- **A · Aktif** — Tujuh tabel BAB IV. Hanya andalkan kolom yang benar-benar ada. Kembangkan proses impor anggota, katalog dan layanan sirkulasi. Uji alur petugas dengan aktor simulasi hanya di tes. Tidak ada tombol pengubah role pada aplikasi nyata.
- **B · Usulan** — Lihat [USULAN-DATABASE.md](./USULAN-DATABASE.md). R1 identitas internal, R2 inventaris, R3 pengembalian per detail, R4 stok dan tagihan, R5 antrean. Setiap bagian menunggu persetujuan terpisah. R1 dan R2 bersama menghasilkan sembilan tabel. R3–R5 mengubah kolom atau aturan.
- Implementasikan jalur yang dipilih tanpa membuat dua aplikasi. Jangan menjalankan query ke tabel usulan pada jalur A. Keputusan parsial memengaruhi hanya modul yang bersangkutan. Jika SQL resmi berbeda dari PDF, catat perbedaan sebelum menyentuh struktur.

## 2. Siapa boleh melakukan apa

| Aktor     | Hak dalam sistem                                                                                               | Pembatasan                                                                       |
| --------- | -------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| Mahasiswa | Katalog, pinjam, riwayat sendiri, perpanjang, antre, lihat denda, baca digital sesuai izin                     | Tidak boleh mengubah stok, mengesahkan pengembalian, atau melunasi denda sendiri |
| Dosen     | Hak anggota, durasi satu semester, prioritas antrean, akses digital sesuai izin                                | Jenis anggota dosen tidak memberi hak petugas                                    |
| Petugas   | Kelola anggota dan koleksi, impor, transaksi manual, cetak QR, verifikasi pengembalian dan pembayaran, laporan | Identitas dan hak akses menunggu D01                                             |
| Pimpinan  | Dashboard statistik dan laporan agregat                                                                        | Akses baca saja, menunggu D01                                                    |

Pengguna tanpa sesi hanya mendapat halaman masuk pada rancangan awal. Persetujuan katalog publik dapat ditambahkan kemudian. Semua pemeriksaan hak dilakukan di server, termasuk akses langsung ke URL dan berkas.

## 3. Kontrak database

Nama di bawah mengikuti BAB IV. Tabel ini merangkum pemetaan, sedangkan DDL lengkap tetap mengikuti SQL resmi.

| Tabel               | Kunci utama                | Pemetaan penting                                                                                                                |
| ------------------- | -------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| `anggota`           | `id_anggota` VARCHAR(20)   | `nim_nip` dan `email` unik. `jenis_anggota` hanya `mahasiswa` atau `dosen`. Gunakan `status_aktif` dan `password_hash`.         |
| `koleksi`           | `id_buku` INT otomatis     | `jumlah_eksemplar` adalah total. `tersedia` adalah stok bebas. `rfid_tag_id` tetap untuk RFID.                                  |
| `peminjaman`        | `id_transaksi` VARCHAR(30) | FK `id_anggota`. Tanggal, status, perpanjangan dan total denda berlaku per transaksi. `petugas_id` tidak memiliki FK dalam PDF. |
| `detail_peminjaman` | `id_detail` INT otomatis   | FK `id_transaksi` dan `id_buku`. Satu baris mewakili satu buku yang dipinjam. Tidak ada tanggal kembali per baris.              |
| `denda`             | `id_denda` INT otomatis    | FK `id_transaksi`. Jumlah hari, nominal, status, tanggal dan metode pembayaran.                                                 |
| `waiting_list`      | `id_waitlist` INT otomatis | FK `id_buku` dan `id_anggota`. `tanggal_request` bertipe DATE.                                                                  |
| `audit_log`         | `id_log` INT otomatis      | `id_anggota` tanpa FK, `aksi`, `deskripsi`, `timestamp` dan `ip_address`.                                                       |

Ketujuh tabel kelas tidak memiliki `updated_at`. Tabel `anggota`, `koleksi`, `peminjaman` dan `denda` memiliki `created_at`. Tiga tabel lainnya memakai kolom sesuai DDL masing-masing. ID transaksi dibuat server, unik dan maksimal 30 karakter. Jangan menjadikan ISBN sebagai kunci karena tidak dijamin unik.

### Batas yang memengaruhi perilaku

- Untuk koleksi fisik, pertahankan `0 ≤ tersedia ≤ jumlah_eksemplar`. Jika nilai kosong atau melanggar batas, hentikan transaksi koleksi itu dan tampilkan kebutuhan koreksi data.
- Batasi duplikasi item pada keranjang. Pada A, prototipekan satu induk dan satu detail per buku dalam satu konfirmasi atomik untuk mendukung pengembalian terpisah. Ini usulan alur D05. Jika dosen meminta satu induk untuk banyak buku tanpa R3, semua detail diproses bersama. Pada R3, transaksi multibuku mendukung pengembalian per detail.
- Status induk transaksi hanya `dipinjam`, `terlambat`, `dikembalikan`. Label UI “Selesai” dipetakan ke `dikembalikan`. Pinjaman terbuka yang melewati jatuh tempo tetap dianggap terlambat meski pembaruan status terjadwal belum berjalan.
- QR per koleksi tidak membuktikan keberadaan fisik atau membedakan dua salinan. Foto QR bisa dipakai kembali. Penerimaan risiko peminjaman jarak jauh dibahas dalam D02.

## 4. Spesifikasi fitur dan kriteria penerimaan

### F01 · Login, sesi, profil dan izin

**Pertahankan fondasi starter kit.** Periksa implementasi lokal, termasuk Fortify bila ada, sebelum mengubah auth. Halaman login dan dashboard bisa dirender walau provider, tabel sesi atau rute pengaturan masih salah. Uji siklus sesi lengkap.

| Titik integrasi    | Kontrak yang harus dipenuhi                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| ------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Model dan provider | `Anggota` mengimplementasikan autentikasi Laravel. `config/auth.php` menunjuk model yang benar. Pakai PK string `id_anggota` non-increment, `getAuthPasswordName()` mengembalikan `password_hash`. Jangan menulis `updated_at`. Sembunyikan hash.                                                                                                                                                                                                                                  |
| Masuk              | Satu halaman publik `/login` tanpa pemilihan role sebelum login (tanpa tab/radio/tautan “Masuk sebagai petugas”). Label “NIM atau NIP”, kirim sebagai string `nim_nip` dengan nol depan terjaga. Server memverifikasi kredensial dan status aktif, mengabaikan role dari client, dan mengarahkan sesuai izin terverifikasi. Kecocokan ambigu di dua tabel ditolak aman tanpa membocorkan akun. Tautan lama `/internal/login` diarahkan ke `/login`. Regenerasi sesi saat berhasil. |
| Sesi               | Konfigurasi lokal awal `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`. Periksa izin penyimpanan sesi. Tolak akses pada sesi lama jika akun dinonaktifkan. Jangan hapus data proyek yang sudah ada.                                                                                                                                                                                                                                                             |
| Fitur bawaan       | Tutup registrasi publik karena akun berasal dari kampus. Nonaktifkan remember me, reset berbasis token, verifikasi email, 2FA atau passkey yang mengandalkan tabel/kolom yang belum ada. Hilangkan pula endpoint dan referensi frontend terkait, middleware usang, impor rute hasil generator, serta penghapusan akun mandiri.                                                                                                                                                     |
| Data halaman       | Periksa middleware Inertia, tipe TypeScript, layout, pengaturan, factory dan tes yang mengasumsikan `users.id`, `name`, `email_verified_at` atau avatar tersimpan. Kirim hanya ID publik, nama, jenis, dan izin yang diperlukan.                                                                                                                                                                                                                                                   |
| Staf               | Sesudah R1 dan D01, login internal lewat provider terpisah, NIP dan akun aktif. Role berasal dari server. Jika NIP sama dengan dosen, konteks masuk eksplisit, tanpa pewarisan izin. Jika SSO dipilih, ikuti identitas dan peran yang diverifikasi kampus.                                                                                                                                                                                                                         |
| Akun               | Profil berisi nama, NIM/NIP, prodi atau unit bila ada, jenis akun, kontak dan status. Data induk baca saja dengan arahan koreksi ke pengelola. Keamanan untuk ganti sandi lokal memakai sandi saat ini dan konfirmasi sandi baru. Akun SSO diarahkan ke portal resmi jika disediakan.                                                                                                                                                                                              |
| Keluar             | Dari menu akun, gunakan POST berproteksi CSRF, batalkan sesi dan regenerasi token. Kembali ke login. Akses ulang halaman privat wajib ditolak.                                                                                                                                                                                                                                                                                                                                     |

**Lulus** jika pengguna sah tetap dikenali setelah refresh, pengguna lain tidak dapat membaca pinjamannya, hash tidak keluar di props, dan seluruh aksi akun berjalan tanpa query ke tabel bawaan yang tidak ada. Bantuan masuk menjelaskan cara menghubungi petugas tanpa menawarkan reset palsu.

### F02 · Sinkronisasi data kampus melalui XLSX dan CSV

BAB III halaman 2 mengatur impor mahasiswa/dosen. Impor internal adalah tambahan yang memerlukan R1 atau integrasi resmi pengganti. BAAK menyediakan identitas anggota. Unit yang berwenang mengesahkan peran pegawai. Berkas Excel tidak membuktikan kewenangan pengunggah.

**Navigasi petugas** — Anggota → Impor data kampus → Unduh template → Unggah → Periksa → Konfirmasi → Ringkasan. Sediakan template anggota dan template internal terpisah. Template internal tampil hanya untuk pengelola akses yang disahkan. Profil pegawai tidak dicampurkan sebagai anggota fiktif.

| Kolom template anggota | Tujuan dan validasi                                                                                                                                                          |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `nim_nip`              | Wajib, teks hingga 20 karakter, unik. Trim spasi tepi. Pertahankan nol awal. Jangan menebak digit jika Excel sudah membulatkan angka atau memakai notasi ilmiah.             |
| `nama_lengkap`         | Wajib, hingga 100 karakter. Pertahankan ejaan.                                                                                                                               |
| `email`                | Wajib dalam template, format email, hingga 100 karakter. Deteksi konflik dengan pemilik NIM/NIP lain.                                                                        |
| `no_telepon`           | Wajib, teks hingga 15 karakter setelah normalisasi yang terdokumentasi. Pertahankan awalan 0 atau +.                                                                         |
| `status`               | Wajib. “Mahasiswa” atau “Dosen” dipetakan ke `jenis_anggota`. Jangan petakan ke boolean aktif.                                                                               |
| `jurusan_prodi`        | Wajib menurut PDF, hingga 50 karakter.                                                                                                                                       |
| `status_aktif`         | Ekstensi opsional yang perlu kesepakatan sumber. Hanya “aktif” atau “nonaktif”. Nilai kosong untuk pengguna lama mempertahankan status. Perubahan status dipratinjau khusus. |

Contoh sintetis CSV anggota. Template XLSX memformat NIM/NIP dan telepon sebagai teks.

```csv
nim_nip,nama_lengkap,email,no_telepon,status,jurusan_prodi
001234,Ayu Laras,ayu@example.invalid,081200000001,Mahasiswa,Sistem Informasi
008765,Arif Raka,arif@example.invalid,081200000002,Dosen,Teknik Informatika
```

Template internal usulan R1 memuat `nip,nama_lengkap,email,no_telepon,role,status_aktif`. Role terbatas pada `petugas` dan `pimpinan`. Akun internal awal diprovisikan sekali oleh pengelola yang ditunjuk kampus, melalui kanal administratif yang diaudit tanpa kredensial bawaan. Importir anggota tidak otomatis boleh memprovisikan staf atau menaikkan hak sendiri. Tanpa pemberi otorisasi yang sah, impor internal terkunci. Akun hasil impor internal tetap nonaktif sampai diverifikasi.

#### Kontrak proses

1. **Unggah.** Validasi izin, ukuran, tipe nyata, encoding CSV, header dan batas baris sebelum memproses. Usulan awal 5 MiB dan 5.000 baris, dapat disetel setelah uji. Baca per bagian. Tolak macro, formula, format berbahaya, header ganda dan kolom hak akses tak dikenal. Jangan mengevaluasi formula. Pakai berkas privat sementara, hapus saat batal, selesai atau kedaluwarsa.
2. **Periksa.** Cocokkan anggota lewat `nim_nip` dan internal lewat `nip` di sumber masing-masing. Laporkan duplikat dalam file dan konflik email dengan nomor baris serta alasan. Jika ID tidak sama tetapi email sama, hentikan baris untuk pemeriksaan. Jangan menggabungkan berdasarkan nama. Sediakan filter dan unduhan kesalahan yang aman dari formula spreadsheet.
3. **Pratinjau.** Bagi setiap baris tepat satu kali ke Baru, Berubah, Tetap atau Bermasalah. Jumlahnya harus sama dengan jumlah baris data. Untuk perubahan tampilkan nilai lama dan baru termasuk status. Perubahan email, jenis, status aktif atau peran butuh sumber dan persetujuan yang sesuai. Pratinjau tidak mengubah data akun. Jika ada masalah, blokir seluruh konfirmasi dan izinkan unggah ulang.
4. **Konfirmasi.** Ikat pratinjau pada operator, jenis impor, isi file dan batas waktu. Periksa ulang otorisasi, versi data dan duplikasi di server. Perubahan setelah pratinjau membatalkan konfirmasi dan meminta pratinjau baru. Gunakan satu transaksi untuk batch dalam batas yang ditetapkan, batalkan seluruh perubahan bila satu gagal. Jangan menerima daftar role atau hasil klasifikasi browser sebagai kebenaran.
5. **Sinkronisasi.** ID baru maksimal 20 karakter dibuat server. Pertahankan ID lama, password, tanggal daftar, pinjaman, denda dan riwayat. Berkas yang sama dua kali tidak menciptakan akun, audit sukses ganda untuk satu konfirmasi, atau notifikasi ganda. Pertahankan akun anggota yang tidak muncul di berkas. Nonaktif eksplisit tetap memerlukan tinjauan pinjaman terbuka dan jalur pengembalian petugas.
6. **Selesai.** Tampilkan jumlah aktual, waktu, petugas, nomor referensi proses dan tindakan “Lihat anggota” serta “Impor lagi”. Audit menyimpan ringkasan tanpa isi file. Jangan menjanjikan histori impor mendetail yang tidak disimpan. Kirim akses awal hanya untuk akun baru, setelah commit, melalui mekanisme D07. Kegagalan kirim dilaporkan terpisah agar tidak mengulang impor.
7. **Akses pertama.** Usulan adaptasi dari password default di PDF adalah aktivasi individual berumur pendek melalui kontak terverifikasi dan pengaturan sandi sendiri. Simpan hanya hash. Tanpa mekanisme aktivasi yang disepakati, gunakan akun uji sintetis dan penampung notifikasi lokal. Jangan membuat sandi massal dari NIM, NIP atau tanggal lahir. Akun nyata tanpa akses awal terverifikasi tidak boleh login.

**Bukti minimum.** Dua baris contoh menghasilkan dua akun pada DB uji kosong. Impor kembali menghasilkan dua Tetap. Ubah satu prodi menghasilkan satu Berubah dan satu Tetap. Tambahkan email bentrok, batalkan, atau putuskan transaksi di tengah proses. Pada ketiga keadaan itu data awal tetap utuh.

### F03 · Koleksi dan katalog

Petugas mengelola metadata, sampul, rak, total dan ketersediaan. Cegah penghapusan koleksi yang memiliki riwayat atau antrean serta pengurangan total di bawah jumlah yang sedang dipinjam. Anggota mencari berdasarkan judul, pengarang, ISBN, kategori atau tahun. Sediakan filter jenis dan ketersediaan, paginasi, tombol reset serta detail buku.

| Jenis sesuai enum                | Perlakuan                                              |
| -------------------------------- | ------------------------------------------------------ |
| `buku_komputer`, `buku_umum`     | Dapat dipinjam keluar jika memenuhi syarat             |
| `majalah`, `jurnal`, `referensi` | Hanya baca di tempat                                   |
| `buku_digital`                   | Akses digital sesuai izin, tidak mengurangi stok fisik |

**Diterima jika** pencarian dan filter bisa digabung, detail menampilkan sinopsis, rak, sampul cadangan, stok dan tindakan yang sesuai. Permintaan langsung ke backend untuk meminjam referensi tetap ditolak.

### F04 · QR dan kamera

Pada A, usulan format label adalah `SIMPUS:BOOK:42` untuk `koleksi.id_buku = 42`. Cetak bersama judul dan ID yang terbaca manusia. Buat QR saat dibutuhkan tanpa menyimpan gambar atau payload di database. Terima hanya awalan persis `SIMPUS:BOOK:` diikuti representasi desimal positif tanpa nol awal, sesuai rentang INT dan ID yang ada. Tolak URL, teks tambahan, dan ID asing.

Jika R2 disetujui, format label salinan baru `SIMPUS:BOOK:INV-0001` memakai `eksemplar.kode_inventaris`. Gunakan kode berawalan INV- dengan digit unik agar formatnya berbeda dari ID judul. QR lama hanya membuka detail judul, tidak boleh memilih salinan secara acak. Kunci salinan dan validasi status fisiknya. Kode yang sama pada dua salinan ditolak. Tampilkan nomor inventaris pada label, konfirmasi dan bukti.

1. Anggota mengetuk **Buka kamera**. Minta izin saat itu dan prioritaskan kamera belakang.
2. Setelah satu hasil valid, jeda pemindai, ambil data server, dan tampilkan judul, stok, kelayakan, serta jatuh tempo. Opsi berikutnya adalah tambah buku, hapus, batal, atau konfirmasi.
3. Abaikan pembacaan berulang pada keranjang yang sama. Lepaskan kamera ketika layar ditutup. Jika akses ditolak, berikan petunjuk mengaktifkan izin dan opsi bantuan petugas.
4. Gunakan HTTPS yang dipercaya HP. Uji akses dari perangkat nyata. Alamat HTTP jaringan lokal tidak boleh menjadi satu-satunya cara demo.

**Diterima jika** QR salah, kamera gagal, pemindaian berulang, atau batal menghasilkan nol transaksi. Frame kamera diproses di perangkat dan tidak disimpan.

### F05 · Peminjaman dan riwayat

| Kebijakan           | Mahasiswa                                                      | Dosen                                |
| ------------------- | -------------------------------------------------------------- | ------------------------------------ |
| Durasi              | Tanggal pinjam + 7 hari kalender                               | Satu semester, tanggal mengikuti D04 |
| Kuota               | Menunggu D03                                                   | Lebih besar, menunggu D03            |
| Perpanjangan        | Maksimal dua kali, masing-masing +7 hari                       | Menunggu D04                         |
| Denda keterlambatan | Rp1.000 per hari per buku menurut BAB II, konfirmasi akhir D06 | Tidak dikenai denda keterlambatan    |
| Antrean             | Urutan permintaan dalam kelompok                               | Prioritas atas mahasiswa             |

**Pratinjau** menampilkan daftar judul, tenggat dan tarif keterlambatan. Pada konfirmasi, server mengambil anggota dari sesi, memeriksa status aktif, tunggakan, kuota buku aktif ditambah keranjang, jenis, ketersediaan dan hak antrean. Kuota menghitung buku yang masih dipinjam, termasuk yang terlambat. Pada R3 abaikan detail yang telah kembali meski induk masih terbuka.

**Penyimpanan** menggunakan satu transaksi MySQL. Kunci anggota, lalu data transaksi terkait dan koleksi menurut urutan ID yang konsisten. Baca ulang kondisi setelah kunci didapat. Simpan seluruh induk, detail, pengurangan stok, perubahan salinan bila R2, dan audit bersama. Pada A, jumlah induk mengikuti D05. Peminjaman mandiri memakai `petugas_id=NULL`. Pada layanan manual, petugas berasal dari sesi tepercaya. Tetapkan `metode_deteksi = qr_code` secara eksplisit atau `manual` untuk layanan manual. Default SQL adalah `rfid`. Kirim bukti setelah commit.

**Usulan untuk pengiriman ulang** — Kaitkan satu konfirmasi dengan daftar ID transaksi tetap yang diterbitkan server dan terikat pada sesi, masa berlaku serta isi pratinjau. Gunakan PK yang ada untuk mencegah duplikasi. Untuk permintaan ulang yang cocok, tampilkan bukti lama. Tolak token berubah, kedaluwarsa atau milik pihak lain tanpa membocorkan transaksi.

**Diterima jika** kegagalan satu judul membatalkan seluruh keranjang. Dua pengguna yang memperebutkan satu stok hanya menghasilkan satu pinjaman. Klik ganda tidak menggandakan detail, stok, atau audit. Riwayat menampilkan bukti dan status milik pengguna.

### F06 · Perpanjangan dan antrean

Perpanjangan mahasiswa menambah tujuh hari dari jatuh tempo sebelumnya dan menaikkan `jumlah_extend` tepat satu kali. Tolak jika sudah dua kali, ada tunggakan, pinjaman telah ditutup, atau anggota lain menunggu salah satu judul. Periksa ulang syarat di dalam transaksi. Kebijakan pinjaman yang sudah terlambat menunggu D04.

Saat stok habis, tawarkan antrean. Cegah dua entri aktif anggota yang sama untuk judul yang sama. Usulan urutan adalah dosen dahulu, lalu `tanggal_request` dan `id_waitlist` terkecil dalam kelompok. Pada A, status resmi hanya `menunggu`, `tersedia`, `dibatalkan`. D05 menentukan penutupan antrean setelah buku diambil. Tanpa keputusan, jangan menyamakan pengambilan dengan pembatalan. R5 menambah `selesai` dan `kedaluwarsa`. Hanya satu penerima per salinan yang tersedia. Saat hak berakhir atau dibatalkan, lepaskan alokasi tepat sekali dan proses anggota berikutnya. Dengan R3 tolak perpanjangan induk setelah pengembalian pertama.

**Diterima jika** perpanjangan ketiga ditolak tanpa mengubah tanggal, antrean aktif menghalangi perpanjangan, dan pengembalian tidak menjanjikan satu salinan kepada dua orang.

### F07 · Pengembalian dan denda

Petugas memeriksa buku fisik, memilih transaksi yang benar dan mencocokkan setiap detail yang akan ditutup. ID buku saja tidak cukup untuk memilih peminjam. Catat kondisi `baik`, `rusak_ringan` atau `rusak_berat`. Gunakan alur pengecualian D06 untuk buku rusak atau hilang. Jangan otomatis memasukkan buku rusak ke stok siap pinjam.

Untuk pengembalian normal, kunci data, cek detail masih terbuka dan pulihkan stok buku layak tepat sekali. Pada A, tutup induk beserta semua detailnya. Pada R3 catat tanggal aktual, kondisi dan pemeriksa pada detail yang dipilih. Jika semua detail sudah dikembalikan, isi tanggal aktual induk dan ubah status induk menjadi `dikembalikan`. R2 memindahkan buku rusak ke perbaikan dan memperbarui stok ringkasan. Tanpa R2, eskalasi kasus rusak atau hilang untuk verifikasi manual. Hitung selisih tanggal kalender menurut zona waktu kampus. Simpan denda dan audit dalam transaksi yang sama.

```text
hari_per_buku = maks(0, tanggal_aktual_buku − jatuh_tempo_transaksi)
denda_mahasiswa = jumlah(hari_per_buku) × Rp1.000
denda_dosen = Rp0
```

Contoh mahasiswa meminjam dua buku pada 1 Maret. Jatuh tempo 8 Maret. Kembali 8 Maret berarti Rp0. Kembali 10 Maret berarti 2 × Rp1.000 × 2 = **Rp4.000**. Jika satu buku kembali tanggal 8 dan satu tanggal 10, totalnya **Rp2.000**. Hitung per detail pada R3 atau jumlahkan dua induk pada A. Untuk transaksi utuh, tanggal aktual induk berlaku pada seluruh detail.

- Nominal nol tidak menciptakan tunggakan. Jangan memblokir pengguna hanya karena nilai bawaan `status_denda` adalah `belum_bayar`.
- Sebelum transaksi multibuku ditutup, tampilkan nilai berjalan sebagai estimasi pada skenario tagihan tunggal. Jika positif saat penutupan, buat satu catatan `denda` per transaksi, samakan `total_denda` dan `nominal_denda`. Untuk pembayaran tertunda gunakan `belum_bayar` pada keduanya.
- Saat petugas mengonfirmasi pembayaran penuh tunai atau transfer, isi metode dan tanggal. Ubah `denda.status_pembayaran` menjadi `lunas` dan `peminjaman.status_denda` menjadi `sudah_bayar` secara atomik. Enum `e_wallet` tidak otomatis mengaktifkan layanan pembayaran.

**Diterima jika** proses ulang pengembalian atau pembayaran tidak menambah stok, denda atau penerimaan. Bukti menampilkan rincian hitungan dan status pembayaran.

### F08 · Digital, laporan, notifikasi dan audit

| Modul      | Kriteria penerimaan                                                                                                                                                                                                                               |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Digital    | Periksa akses setiap permintaan. Mahasiswa membaca daring dengan unduhan terbatas. Dosen dapat mengunduh penuh dengan batas cetak sesuai lisensi. Jangan membuka `digital_file_path` sebagai URL publik.                                          |
| Laporan    | Filter bulanan, triwulanan, tahunan. Bedakan jumlah transaksi dari jumlah buku. Tampilkan anggota aktif, judul populer, keterlambatan, denda lunas berdasarkan tanggal bayar dan tren koleksi digital. Cocokkan ekspor PDF/Excel dengan data uji. |
| Notifikasi | Uji pengingat H−3, terlambat, tunggakan, buku tersedia dan koleksi baru dengan kanal simulasi. Hindari pengiriman ganda dan pengiriman sebelum transaksi berhasil.                                                                                |
| Audit      | Catat aksi penting, referensi transaksi, waktu dan pelaku yang tersedia sesuai skema. Jangan mencatat kata sandi, token, atau isi lengkap berkas impor.                                                                                           |

Rating, ulasan, progres baca, anotasi, bookmark, DRM, akses luring berbatas waktu dan utilisasi ruang baca memerlukan sumber data atau layanan yang belum ditetapkan. Tampilkan hanya metrik yang dapat dihitung. Lihat D08.

## 5. F09 · Desain dan perilaku layar

**Arah visual terbaru (keputusan pemilik proyek · `SIMPUS-REDESIGN.md` & `SiMPus-UI/IMPLEMENTASI.md` · 22 Desember 2026)** — Frontend tidak wajib mengikuti mockup maupun warna BAB V dokumen dosen (dokumen dosen tetap menjadi acuan kebutuhan bisnis, fitur, aktor, dan struktur database).

- **Halaman anggota & autentikasi** (`/login`, `/dashboard`, `/katalog`, `/settings/*`): gunakan identitas **Kartu pinjam dan penanda buku** — hijau tinta `#125849`, sekunder `#DAEBE2`/`#103D34`, kuning madu `#F3BA57` hemat, kertas hangat `#F7F6EF`/`#FFFFFF`, tinta `#172B26` (dark mode hijau arang opsional), font `Bricolage Grotesque` (600–700) & `Source Sans 3` (400–600), header atas ringan.
- **Ruang kerja internal petugas & pimpinan** (`/internal/*`, `/petugas/*`, scope `.internal-shell`): ikuti acuan terbaru `SiMPus-UI/IMPLEMENTASI.md` (`Dashboard-1366.png`, `Dashboard-360.png`, `Anggota-1366.png`, `Anggota-360.png`) — kanvas `#F5F6F7`, sidebar putih 220 px `shadcn/ui Sidebar` tanpa garis pembatas vertikal tebal (pil aktif `#084C49`, ikon mint `#44D7C3`, `Bantuan` di bawah), toolbar putih mengambang bulat 62 px, kartu putih `rounded-[22px]`, font `DM Sans` (400/500/700) angka tabular tanpa monospace di tabel, teks `#102322`/`#536260`, pemisah `#E9EDEC`, grafik `#005B56`/`#009C90`/`#44D7C3`/`#FAC955`/`#FC896F`, pil status bertitik (`mint`, `yellow`, `coral`), dan dark mode internal terpisah. Semua metrik, grafik, dan tabel harus berasal dari query backend nyata (tanpa angka fiktif atau sparkline dekoratif tanpa riwayat). Hindari informasi teknis internal pada UI pengguna dan tombol tanpa tujuan.

| Layar              | Prioritas isi dan interaksi yang harus selesai                                                                                                                                                                                                                                                                                                                                                       |
| ------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Masuk              | Satu halaman `/login` dengan form ringkas “NIM atau NIP”, kata sandi (tampilkan/sembunyikan), kirim lewat Enter, loading, kesalahan generik, bantuan akses kampus. Tanpa pemilihan role sebelum login dan tanpa tautan pendaftaran kosong.                                                                                                                                                           |
| Navigasi           | Desktop menampilkan identitas SiMPus, tujuan utama sesuai peran, indikator aktif dan avatar kanan atas. Di HP, navigasi anggota memuat Beranda, Katalog, Pindai dan Pinjaman. Profil tetap mudah dicapai. Navigasi petugas memakai sidebar yang dapat dilipat.                                                                                                                                       |
| Menu akun          | Avatar atau inisial membuka dropdown berisi identitas pengguna (nama, NIM/NIP, peran), Profil saya, Keamanan akun, Preferensi tampilan (Terang/Gelap/Sistem), pemisah dan Keluar. Tidak ada tombol Keluar langsung di navbar. Tab mencapai pemicu, Enter membuka, panah memilih, Escape menutup dan mengembalikan fokus. Klik di luar menutup. Di HP gunakan menu atau sheet dengan tindakan setara. |
| Beranda anggota    | Pinjaman paling dekat jatuh tempo, akses ke pencarian dan pindai, ringkasan antrean/denda yang benar-benar ada. Saat kosong, ajak mencari buku.                                                                                                                                                                                                                                                      |
| Katalog dan detail | Judul panjang terbaca, badge stok disertai teks, filter tetap ketika kembali dari detail. Tampilkan lokasi rak dan tindakan yang sesuai, termasuk antre jika habis.                                                                                                                                                                                                                                  |
| Pindai dan bukti   | Jangan meminta kamera saat beranda dimuat. Setelah pindai tampilkan ringkasan serta tombol konfirmasi yang menyebut jumlah buku. Selesai mengarah ke bukti dan Pinjaman saya.                                                                                                                                                                                                                        |
| Pinjaman saya      | Pisahkan aktif, riwayat, antrean dan denda. Tampilkan tanggal serta alasan perpanjangan ditolak. Sediakan rincian tagihan per buku dan bukti pembayaran.                                                                                                                                                                                                                                             |
| Beranda petugas    | Dahulukan pencarian anggota, pengembalian dan aktivitas hari ini. Aksi baris memiliki label, pratinjau perubahan dan konfirmasi untuk operasi berisiko.                                                                                                                                                                                                                                              |
| Impor BAAK         | Perlihatkan langkah, contoh kolom, progres, filter baris invalid, akses ke koreksi, batal dan jumlah riil sebelum simpan. Jangan menampilkan persen palsu.                                                                                                                                                                                                                                           |
| Pimpinan           | Pemilih periode, definisi metrik, tren yang punya sumber data dan ekspor memakai filter yang sama. Tanpa kontrol perubahan data.                                                                                                                                                                                                                                                                     |

**Pemeriksaan bersama** — Uji kondisi memuat, data kosong, hasil pencarian nol, gagal, sukses, akses ditolak dan kirim berulang sesuai konteks. Pertahankan input yang aman saat validasi gagal. Tabel pada HP dapat memakai tampilan baris ringkas atau gulir lokal dengan header jelas. Sediakan tombol kembali dan bukti setelah aksi penting.

- Tampilan utama anggota mengutamakan **Cari buku**, **Scan QR**, dan **Pinjaman saya**. Pada HP selebar 360 px, tombol konfirmasi dan nominal tetap terlihat tanpa gulir horizontal.
- Gunakan sampul buku berasio 2:3 untuk rak editorial dan katalog, tabel dengan filter untuk petugas, serta ringkasan angka dan grafik terukur untuk pimpinan. Uji kontras setiap pasangan teks terhadap latar (≥ 4.5:1).
- Sediakan label teks selain warna, fokus keyboard yang terlihat, status memuat, hasil kosong, pesan gagal dan cara mencoba ulang. Saat koneksi terputus setelah konfirmasi, periksa riwayat sebelum memulai pinjaman baru.
- Gunakan Bahasa Indonesia, tanggal yang tidak ambigu dan rupiah. Usulan zona waktu adalah `Asia/Jakarta`, konsisten pada server, tes, dan tampilan.

## 6. Keputusan yang perlu dikonfirmasi

Semua keputusan di tabel ini berstatus **terbuka** pada revisi 2. Keputusan R1–R5 di lampiran menyangkut struktur. Keputusan D01–D08 berikut menyangkut operasi. Setelah ada jawaban, catat keputusan, pemberi persetujuan, tanggal, dampak skema dan tes yang berubah. Angka contoh hanya untuk simulasi.

| ID  | Pertanyaan untuk dosen atau pengelola                                                                                                               | Sikap sebelum ada jawaban                                                                             |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| D01 | Siapa mengesahkan akses internal dan operator pertama? Apakah kampus menyediakan SSO dengan hak akses atau berkas kepegawaian saja?                 | Tutup rute istimewa. Uji layanan dengan aktor simulasi di lingkungan tes.                             |
| D02 | Apakah web kamera dan satu QR per koleksi cukup? Apakah setiap salinan atau kehadiran fisik harus diverifikasi?                                     | Prototipe QR per koleksi. Tunda cetak massal dan penggunaan nyata.                                    |
| D03 | Berapa kuota buku aktif tiap jenis anggota?                                                                                                         | Gunakan parameter uji, misalnya 3 dan 10. Jangan tetapkan sebagai kebijakan produksi.                 |
| D04 | Bagaimana menentukan akhir semester, perpanjangan dosen, dan perpanjangan saat terlambat?                                                           | Gunakan kalender uji. Jangan menyamakan semester dengan tepat 180 hari.                               |
| D05 | Apakah pengembalian parsial wajib? Berapa lama hak antrean berlaku dan bagaimana menutup antrean yang terpenuhi?                                    | Uji satu transaksi per buku dalam satu konfirmasi. Simulasikan prioritas tanpa menciptakan enum baru. |
| D06 | Apakah tarif final Rp1.000? Apakah pembayaran tunggal saat penutupan atau per pengembalian? Bagaimana menangani kehilangan, kerusakan, dan koreksi? | Pakai tarif BAB II untuk contoh. Jangan membebankan biaya lain.                                       |
| D07 | Siapa pemilik data BAAK, bagaimana akses pertama, status nonaktif, retensi berkas, kanal notifikasi, zona waktu dan backup ditetapkan?              | Pakai data sintetis dan kanal lokal.                                                                  |
| D08 | Sumber apa yang menyimpan fitur digital lanjutan, ulasan dan data ruang baca?                                                                       | Tunda fitur yang belum memiliki sumber sah. Jangan mengisi angka fiktif.                              |
