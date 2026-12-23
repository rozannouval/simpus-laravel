# SiMPus | Dari starter kit sampai serah terima

**Panduan pengguna** — Letakkan isi paket di root yang sama dengan `artisan`. Buka root itu di Antigravity. Tulis “Baca AGENTS.md dan lanjutkan tugas siap berikutnya di PLAN.md. Langsung implementasikan dan verifikasi.” Setelah itu cukup tulis **lanjut**. Instalasi skill eksternal bersifat opsional dan dibahas paling bawah.

## Posisi kerja | Perbarui di tempat setelah setiap tugas

| Penanda | Nilai saat ini |
| --- | --- |
| Versi dokumen | 2 · 22 Desember 2026 |
| Terakhir lulus | **T16** · Pencarian QR ke server, keranjang pinjam, pratinjau aturan, dan pembatalan tanpa mutasi DB (setelah T14 & T15) |
| Aktif | — |
| Berikutnya | **T18** · Buat layanan pinjam manual dan QR (ID konfirmasi konsisten, kunci berurutan, validasi ulang, stok/detail/audit atomik) |
| Jalur database | **B** · 9 tabel R1–R5 disetujui pemilik proyek untuk lokal Laragon (2026-12-22). `D01` disetujui pemilik untuk lokal (`pengguna_internal` NIP + sandi + CLI provisi + seed demo sintetis). `D02–D08` tetap terbuka |
| Fakta dari pemilik | 2026-12-22: Pemilik menyetujui Jalur B (9 tabel R1–R5) untuk `simpus` & `simpus_test` serta `D01` lokal (`pengguna_internal`) dan seed data demo sintetis untuk pengujian 4 peran di `http://localhost:8000` |
| Terhalang | `D02–D08` (kebijakan kampus/produksi) dan kebijakan role staf produksi final masih terbuka. Tidak menghalangi `T18–T25` di lingkungan lokal |
| Catatan perubahan | 2026-12-22: **T14**, **T15**, dan **T16** selesai (katalog MySQL tanpa N+1 + manajemen koleksi petugas & label QR + parser QR murni + kamera lazy-loaded `@zxing/browser` + `/pindai` keranjang & pratinjau baca-saja) serta perbaikan breadcrumb `/pindai` dan `ProfileUpdateRequest.php`. Lulus Pint (128 file), PHPStan level 7 (0 error, 93/93 file), Unit 42/42 (270 assertion), Feature SiMPus 66/66 (934 assertion; `T03` 2/2 setelah TZ MySQL `+07:00`, `T14` 5/5, `T15/T16` 3/3), `vp check` (77 file, 0 warning), `tsc`, `vp build`, dan uji browser `1366/360`. |

**Acuan** — [AGENTS.md](./AGENTS.md) untuk cara kerja, [SPEC.md](./SPEC.md) untuk F01–F09 dan keputusan D01–D08, [USULAN-DATABASE.md](./USULAN-DATABASE.md) untuk R1–R5. Persetujuan harus mencatat siapa, tanggal, dan bagian yang disetujui. “Lanjut” tidak mengubah keputusan ini.

### Cara memilih pekerjaan tanpa mengulang

1. **Satu sumber progres.** Ganti status langsung di baris tugas. `BARU` → `AKTIF` → `LULUS`. Alternatifnya `TUNGGU` untuk hambatan nyata atau `N/A` untuk cabang yang resmi tidak berlaku. Hanya satu tugas AKTIF. Jangan mengganti seluruh file dengan salinan rencana awal.
2. **Pilih.** Lanjutkan AKTIF dahulu. Ambil tugas BARU bernomor terkecil yang prasyaratnya LULUS atau N/A beralasan. Angka di kolom “Sesudah” merujuk ke T dengan nomor yang sama. Baca syarat tambahan sebelum mulai. Bila penunjuk tidak cocok, koreksi dari tabel dan bukti. Jangan memulai kembali dari nol.
3. **Pisahkan yang macet.** Selesaikan bagian aman. Simpan sisa tindakan dan pemicu di log. Jangan mengulang tes atau membuka TUNGGU sampai ada input, perbaikan atau akses baru. Pilih tugas independen di sesi yang sama. Bila DB belum ada, prioritaskan form, parser murni, layar memakai fixture tes, kalkulator denda, dan pengujian komponen. Tidak ada bypass login di produksi.
4. **Bukti wajib.** Setelah tugas selesai, isi log dengan hasil nyata, tandai status, kosongkan Aktif, dan majukan Berikutnya. Tugas yang sudah ada cukup diverifikasi sekali. Koreksi hanya regresi yang dapat ditunjukkan. Jangan menunda semua pekerjaan demi satu detail kosmetik. Satu “lanjut” dapat menyelesaikan beberapa tugas.
5. **Cabang.** T26–T30 menunggu persetujuan yang relevan, bukan syarat untuk menunjukkan jalur A. Jika ditolak, catat N/A dan terapkan alternatif resmi. Jika disetujui sebagian, jangan ikut mengaktifkan bagian lain. Persetujuan tidak memberi izin menyentuh DB bersama. Jika keputusan baru mengubah perilaku, buka kembali hanya tes dan integrasi terkait.
6. **Konvergensi.** Setelah seluruh pekerjaan mandiri selesai, laporkan demo yang betul-betul siap dan daftar keputusan tersisa. Jangan menjadikan kata “lanjut” alasan menambah fitur baru. Untuk rilis nyata, semua prasyarat rilis harus memiliki bukti atau pengecualian ruang lingkup yang disahkan.

## 0 · Pastikan proyek bisa dikerjakan tanpa merusak instalasi

| ID | Status | Sesudah | Kerjakan | Bukti lulus |
| --- | --- | --- | --- | --- |
| T00 | LULUS | — | Periksa root, `git status --short`, manifest dan lockfile, auth yang aktif, struktur rute, migration, skrip Composer dan npm. Bedakan Laragon lokal dari Debian yang melayani pengguna. Jangan memasang ulang apa pun. | Catat versi, titik masuk login/dashboard dan skrip yang harus dihindari. Jika bukan root proyek, temukan root sebelum mengubah file. |
| T01 | LULUS | 00 | Audit tanpa mutasi. Periksa konfigurasi sesi/cache/queue, koneksi efektif dan keberadaan DB uji. Gunakan checklist SQL di bawah hanya jika tersedia dan diizinkan. Jangan menyimpulkan skema dari folder migrations. | Klasifikasi DB kosong, tujuh tabel, berbeda atau belum bisa diakses. Catat selisih dan risiko. “Tidak dapat diakses” sah untuk inventaris, tidak untuk tes tulis. |
| T02 | LULUS | 00 | Verifikasi lingkungan lokal terpisah, dependensi terkunci, perintah build, tes murni dan lint yang tersedia. Amankan bootstrap pengujian dari migrate otomatis. Simpan baseline hasil build. | Catat perintah, hasil satu pemeriksaan frontend dan satu tes murni tanpa DB. Isolasi kegagalan bawaan dari regresi baru. Tidak ada penulisan ke database operasional. |
| T03 | LULUS | 01,02 | Siapkan MySQL uji yang diizinkan dan terisolasi dengan salinan skema kelas, tanpa migration starter. Uji perlindungan target yang tidak dikenal. Siapkan fixture sintetis dan cara membersihkan hanya data tes. | Verifikasi tabel, default, FK, InnoDB dan rollback. Bila tidak tersedia, TUNGGU dan langsung lanjut ke T04. |

Perintah baca awal jika tersedia. Periksa skrip sebelum menjalankan Artisan atau Composer. Jangan menyalin keluaran yang memuat kredensial.

```bash
git status --short
php -v
composer --version
node --version
npm --version
npm run
php artisan --version
php artisan route:list --path=login
```

Pada koneksi yang diizinkan, periksa target dan daftar tabel dahulu. Hanya jalankan SHOW CREATE untuk tabel yang memang ada. Bandingkan dengan BAB IV, bukan lampiran revisi.

```sql
SELECT DATABASE() AS database_aktif, VERSION() AS versi_server;
SHOW TABLES;
SHOW CREATE TABLE anggota;
SHOW CREATE TABLE koleksi;
SHOW CREATE TABLE peminjaman;
SHOW CREATE TABLE detail_peminjaman;
SHOW CREATE TABLE denda;
SHOW CREATE TABLE waiting_list;
SHOW CREATE TABLE audit_log;
```

## 1 · Adaptasi starter kit dan pengalaman akun

| ID | Status | Sesudah | Kerjakan | Bukti lulus |
| --- | --- | --- | --- | --- |
| T04 | LULUS | 01,02 | Terapkan F01 pada pengembangan lokal. Petakan tujuh model, PK, relasi dan timestamps. Ubah provider anggota, kredensial dan rute aplikasi, tutup fitur starter yang tidak didukung. Pertahankan pengelolaan sesi Laravel. | Tes pemetaan dan pemeriksaan rute tidak menemukan asumsi tabel atau kolom starter pada alur aktif. Rute registrasi tertutup. Tes DB nyata ada di T07. |
| T05 | LULUS | 00 | Susun komponen dasar dari aset yang ada. Definisikan token desain, hierarki teks, tombol, formulir, status, tabel, kartu buku, menu akun dan layout adaptif F09. Buat satu layar acuan katalog tanpa memulai redesign berulang. | Satu tampilan sempit dan lebar, termasuk tanpa sampul, memperlihatkan hierarki judul, rak dan stok. Catat hasil browser atau tes komponen. |
| T06 | LULUS | 04,05 | Sambungkan login NIM/NIP, bantuan akses, menu avatar, Profil, Keamanan dan POST Keluar. Sesuaikan props Inertia dan tipe React. Buang tautan starter yang tidak berlaku. | Tes keyboard, form gagal, nama panjang, ganti sandi dan aksi menu. Tidak ada logout langsung di navbar atau link buntu. |
| T07 | LULUS | 03,06 | Verifikasi login nyata pada MySQL uji, sesi setelah refresh, pergantian password, logout, proteksi akun nonaktif, hak milik dan rute langsung. | U01, U02, U19 dan U20 lulus untuk anggota. Rute internal tertutup sampai D01. |

## 2 · Impor BAAK dan pengelolaan anggota

| ID | Status | Sesudah | Kerjakan | Bukti lulus |
| --- | --- | --- | --- | --- |
| T08 | LULUS | 00 | Buat kontrak F02, template XLSX/CSV anggota, parser dan normalisasi murni. Periksa dependensi yang ada sebelum menambah parser. Buat contoh valid, duplikat, formula, header salah dan nomor dengan nol awal. | Dua format menghasilkan data setara. Nomor asli dan nomor baris sumber terpelihara. File invalid tidak menyentuh DB. |
| T09 | LULUS | 05,08 | Bangun wizard Unggah → Periksa → Konfirmasi → Hasil. Pratinjau perubahan lama dan baru, filter error, batal, unggah ulang, ringkasan dan unduhan kesalahan aman. Uji dengan fixture komponen. | U21 lulus. Seluruh tombol bereaksi, langkah tidak dapat dilompati dan tidak ada akses staf publik. |
| T10 | LULUS | 03,04,08 | Bangun layanan sinkronisasi anggota. Pencocokan ID, validasi kedua, pembatasan batch, deteksi konflik lintas baris, konfirmasi sekali pakai, audit dan rollback. Gunakan simulasi aktor di tes jika D01 belum ada. | U16, U22–U24 lulus di DB uji. Status, tanggal, kredensial dan riwayat lama terpelihara. |
| T11 | LULUS | 04,09 | Buat daftar anggota, cari dan filter prodi/status, detail, edit bidang yang diizinkan, penonaktifan dengan alasan, dan tautan riwayat. Terapkan policy default tertutup. | Tes komponen dan penolakan akses. Perubahan sensitif memerlukan sumber sah, tidak ada hapus riwayat. |
| T12 | LULUS | 08 | Rancang akses pertama, kesalahan pengiriman dan kirim ulang melalui kanal lokal palsu sesuai D07. Pastikan akun belum terverifikasi tidak mendapat sesi. Jangan mengirim data nyata. | Tes undangan simulasi, kedaluwarsa dan replay. Impor ulang tidak mereset password atau mengirim ulang otomatis. |

## 3 · Koleksi, katalog dan kamera perangkat

| ID | Status | Sesudah | Kerjakan | Bukti lulus |
| --- | --- | --- | --- | --- |
| T13 | LULUS | 05 | Bangun katalog dan detail F03. Gunakan filter URL, paginasi, fallback sampul, status rak, daftar antre, baca digital dan kembali tanpa kehilangan posisi. | Tes komponen untuk keenam jenis koleksi, kondisi kosong dan teks panjang. |
| T14 | LULUS | 03,04,13 | Hubungkan katalog MySQL dan manajemen koleksi petugas. Validasi stok, berkas sampul, batas pengurangan, izin serta proteksi riwayat. | U03 lulus. Ukur query halaman dengan beberapa ukuran data. Hindari query tambahan per kartu. |
| T15 | LULUS | 05 | Buat parser QR murni, label uji per judul dan halaman kamera F04. Minta izin saat diklik, jeda setelah hasil sah, deduplikasi, berhenti di unmount dan sediakan alternatif bantuan. | U04 dan simulasi U05. Bundle kamera dimuat saat dibutuhkan. HP sungguhan tetap diuji T32. |
| T16 | LULUS | 14,15 | Hubungkan pencarian QR ke server dan tampilkan keranjang, detail, jumlah, aturan, tanggal, pesan stok habis, hapus, tambah dan batal. | Setelah pemindaian dan pembatalan stok serta jumlah transaksi tetap sama. Tidak ada perubahan sebelum konfirmasi. |

## 4 · Sirkulasi dan transaksi

| ID | Status | Sesudah | Kerjakan | Bukti lulus |
| --- | --- | --- | --- | --- |
| T17 | LULUS | 00 | Tulis tes murni dulu untuk F05–F07. Pisahkan kalender kampus, kuota, aturan jenis koleksi, tunggakan dan kalkulator denda. Gunakan parameter uji untuk D03–D06. | U11 dan batas tanggal lulus, termasuk lintas bulan serta pengembalian berbeda hari. |
| T18 | BARU | 03,04,17 | Buat layanan pinjam manual dan QR. Terbitkan ID konfirmasi konsisten, kunci anggota dan buku berurutan, validasi ulang, simpan stok, transaksi, detail dan audit secara atomik. | U06–U10 dengan dua koneksi nyata. Satu kegagalan membatalkan seluruh keranjang. |
| T19 | BARU | 07,16,18 | Sambungkan konfirmasi ke bukti, halaman Pinjaman Saya, riwayat, halaman denda dan beranda anggota. Sediakan pemulihan saat respons hilang. | Login → cari → scan → konfirmasi → muat ulang → bukti tetap sama. Akun lain tidak bisa membuka bukti. |
| T20 | BARU | 18 | Kembangkan verifikasi fisik petugas, pengembalian utuh jalur A, cek kondisi, pemulihan stok satu kali, perhitungan denda dan pembayaran tunai/transfer. | U11–U13 lulus pada layanan. Tidak ada tambahan stok atau penerimaan palsu pada klik ganda. |
| T21 | BARU | 18 | Implementasikan perpanjangan, daftar antrean dan pembatalan. Hitung prioritas dosen dan cek peminjam lain sebelum extend. Uji serentak. | U14–U15 sesuai jalur dasar. Jangan memalsukan status selesai selama R5 belum ada. |
| T22 | BARU | 19,20,21 | Tampilkan perpanjangan, antrean, ringkasan tagihan, bukti dan alasan tindakan diblokir. Siapkan layar loket untuk transaksi manual, kembali dan pembayaran di tes. | Uji dari status kosong hingga aktif, jatuh tempo, terlambat, dibayar dan dikembalikan. Bukti peran nyata diperiksa di T26. |

## 5 · Laporan dan layanan pendukung

| ID | Status | Sesudah | Kerjakan | Bukti lulus |
| --- | --- | --- | --- | --- |
| T23 | BARU | 14 | Lindungi file digital melalui otorisasi per permintaan. Implementasikan hak baca dan unduh sesuai data uji. Tunda integrasi pihak ketiga tanpa D08. | U17 bagian file. URL langsung, jalur palsu dan pengguna tanpa izin ditolak. |
| T24 | BARU | 20 | Buat dashboard operasional dan pimpinan serta ekspor PDF/Excel dengan filter periode yang sama. Tampilkan anggota aktif, buku populer, pinjaman, keterlambatan, denda lunas dan tren digital. Uji audit. | U17 bagian laporan. Cocokkan hasil dengan data uji manual dan pisahkan jumlah buku dari transaksi. |
| T25 | BARU | 20,21 | Buat notifikasi H−3, terlambat, denda, buku tersedia dan koleksi baru di kanal simulasi. Uji pekerjaan terjadwal, pembatalan dan duplikasi. | U18 lulus. Tidak ada pesan yang dikirim dari transaksi batal. Kanal nyata bergantung D07. |

## 6 · Keputusan dosen dan integrasi bersyarat

Periksa tabel ini saat keputusan baru datang. Bila persetujuan sudah tersedia lebih awal, kerjakan bagian yang dependensinya sudah siap tanpa menunggu nomor sebelumnya yang tidak berkaitan. T26 dan T27 dapat dimulai segera setelah T04 bila syaratnya terpenuhi. Lakukan seluruh pengembangan dan tes pada lingkungan yang diotorisasi. Jangan mengeksekusi SQL lampiran otomatis.

| ID | Status | Sesudah | Kerjakan | Bukti lulus |
| --- | --- | --- | --- | --- |
| T26 | LULUS | 03,04 | Setelah D01 ditetapkan, aktifkan R1 yang disetujui atau integrasi kampus resmi. Uji login staf dan pimpinan, operator pertama, pencabutan akses, audit dan pemisahan sesi. | U02 dan U25 dengan provider sebenarnya di pengujian. Setelah modul terkait siap, sambungkan halaman petugas dan pimpinan saat T31. |
| T27 | TUNGGU | 03,04 | Setelah R2 disetujui, petakan kode inventaris, label per salinan, kondisi, status, perhitungan stok dan FK judul. Konversi data lama hanya dari bukti inventaris. | U26 lulus. Tinjau ulang hanya parser, stok dan sirkulasi yang terdampak. |
| T28 | TUNGGU | 20 | Setelah R3 atau R4 diputuskan, aktifkan hanya perubahan disetujui untuk pengembalian per detail, denda, constraint dan waktu pembayaran sesuai D05/D06. | U27 lulus untuk cabang yang disetujui. Uji kompatibilitas tagihan lama dan denda nol. |
| T29 | TUNGGU | 21 | Setelah R5 dan kebijakan antrean D05 diputuskan, tambahkan pelepasan alokasi, notifikasi, pengambilan, pembatalan dan kedaluwarsa. | U15 pada siklus lengkap. Tidak ada dua janji atas salinan terakhir. |
| T30 | TUNGGU | 09,10,12,26 | Jika R1 dan D07 mengizinkan impor internal, pisahkan template dan izin. Uji data pegawai, persetujuan role, profil rangkap dosen/pimpinan, nonaktif dan akses pertama. | U25 dan U28 lulus. Jika sumber tunggal SSO tidak memakai Excel staf, catat N/A sesuai keputusan. |

## 7 · Integrasi, mutu dan serah terima

| ID | Status | Sesudah | Kerjakan | Bukti lulus |
| --- | --- | --- | --- | --- |
| T31 | BARU | 07,10,11,12,22,23,24,25 | Rangkai alur per aktor. Sambungkan setiap modul yang haknya sudah tersedia. Uji integrasi terisolasi untuk cabang tanpa D01, dengan rute publik tetap tertutup. | Catat secara terpisah alur nyata dan simulasi. Jika T26 atau cabang lain baru aktif sesudahnya, buka kembali hanya alur terdampak. |
| T32 | BARU | 06,15 | Jalankan pemeriksaan UI dan kamera lewat HTTPS tepercaya di HP. Uji keyboard, pembaca layar bila tersedia, lebar 360 dan 1440, izin ditolak, kamera belakang, pindah halaman, jaringan lambat. | U05, U19 dan U29. Pisahkan screenshot browser dari bukti kamera HP. Tanpa perangkat, catat uji tertunda. |
| T33 | BARU | 14,19 | Ukur query, ukuran aset per halaman, waktu impor jika T10 siap, pemuatan gambar dan modul kamera. Periksa hak akses, CSRF, pembatasan login, unggahan, log dan ekspor. | U30. Simpan temuan awal, perubahan dan hasil ulang. Jangan menerapkan optimasi spekulatif. |
| T34 | BARU | 31 | Jalankan suite aman dan skenario U01–U30 yang berlaku. Siapkan data sintetis demo, bukti dan panduan kelas. Bandingkan skema dengan keputusan. | Status demo memisahkan lulus, simulasi, belum diuji dan N/A. Demo boleh terbatas. Jangan menyatakan siap produksi. |
| T35 | BARU | 00 | Siapkan panduan instalasi salinan lokal dan checklist Debian, daftar variabel tanpa nilai rahasia, health check, backup, uji pemulihan, rollback aplikasi dan prosedur operator. | Instruksi tidak memanggil migrate otomatis, tidak menimpa APP_KEY, dan membedakan DB lokal dari produksi. |
| T36 | BARU | 32,33,34,35 | Periksa seluruh keputusan yang memengaruhi rilis, termasuk akses peran nyata, D07 dan semua cabang yang disetujui. Siapkan kandidat rilis di staging terisolasi bila tersedia. | Build, hasil tes, DDL, login setiap peran, akses berkas, kamera, impor, backup dan pemulihan staging terverifikasi. Hambatan nyata tetap TUNGGU. |
| T37 | TUNGGU | 36 | Hanya setelah izin rilis eksplisit dan target pasti. Cadangkan, verifikasi pemulihan, deploy versi disetujui, uji kesehatan, aset, login, HTTPS, izin, log dan jadwal. Bila gagal, pulihkan versi aplikasi sesuai runbook. | Catat versi, jam, hasil tes pascarilis, pemilik operasi dan panduan serah terima. Tanpa izin, berhenti pada kandidat rilis. |

## Log bukti dan hambatan | Isi satu baris per ID

Ganti baris contoh saat mulai. Perbarui entri yang sama, simpan riwayat ringkas hanya bila ada kegagalan penting. Gunakan ringkasan hasil tes, bukan sekadar “sudah dicek”.

| ID | Perubahan dan lokasi | Bukti, tanggal, hasil aktual | Sisa atau pemicu untuk melanjutkan |
| --- | --- | --- | --- |
| T00 | Root `c:\laragon\www\simpus`, `composer.json`, `package.json`, `routes/`, `database/migrations/`, `app/Models/` | 2026-12-22: PHP 8.3.25, Laravel 13.48.0, React 19.2, Inertia 3, Tailwind 4, `laravel/boost` v2.11.2. Awal: 47 rute starter (Fortify penuh, passkeys, 2FA, register), 5 migration starter, 1 model `User`. Skrip berisiko (jangan dijalankan): `composer setup` & `post-create-project-cmd` (memuat `migrate`/`key:generate`). | Selesai. Lingkungan terverifikasi lokal (Laragon Windows, bukan Debian server). |
| T01 | Audit read-only `config/` & koneksi PDO efektif tanpa mutasi | 2026-12-22: `.env` lokal aktif mengarah ke `mysql` `127.0.0.1:3306` DB `simpus`, driver `session`/`cache`/`queue` = `database`, `mail` = `log`, `timezone` awal `UTC`. Koneksi PDO gagal: `SQLSTATE[HY000] [2002]` (target menolak koneksi). Klasifikasi: **belum bisa diakses**. | Selesai sebagai inventaris. Menyalakan MySQL & menyediakan DDL resmi membuka T03. |
| T02 | `tests/TestCase.php`, `tests/Unit/ExampleTest.php`, `tests/Unit/TestingDatabaseGuardTest.php` | 2026-12-22: Baseline awal Pint lulus, PHPStan lulus (0 error), `tsc --noEmit` lulus, `vp check` gagal format hanya pada 4 file dokumen/lockfile untracked (`PLAN.md`, `SPEC.md`, `USULAN-DATABASE.md`, `skills-lock.json`). Guard menolak DB `simpus`, host non-lokal, dan `RefreshDatabase`/`DatabaseMigrations` di MySQL. `php artisan test --testsuite=Unit` 6/6 lulus (57ms). Baseline `npm.cmd run build` lulus (`manifest.json` 12.08 kB, 13.10s). | Selesai. 12 file tes starter masih memakai `RefreshDatabase` (aman di `sqlite :memory:`, diblokir di MySQL). |
| T03 | `config/database.php` (`mysql_testing`), `database/migrations/simpus/` (3 file, 9 tabel Jalur B R1–R5), `app/Models/{PenggunaInternal,Eksemplar,Koleksi,Peminjaman,DetailPeminjaman,WaitingList,AuditLog}.php`, `tests/Concerns/UsesIsolatedMysqlTestDatabase.php`, `tests/Feature/Database/T03SchemaVerificationTest.php`, `tests/Unit/Models/SchemaMappingTest.php` | 2026-12-22: Atas izin eksplisit pemilik proyek, DB `simpus` & `simpus_test` dibuat dan dimigrasikan hanya dari `database/migrations/simpus/` (9 tabel InnoDB + `migrations`, 0 tabel starter). `T03SchemaVerificationTest` lulus: default MySQL, `CHECK ck_stok`/`ck_nominal`, composite FK `(id_buku, id_eksemplar)`, dan rollback terverifikasi. `Unit` 23/23 (197 assertions), Pint & PHPStan level 7 lulus (0 error). Tabel `simpus` & `simpus_test` bersih (0 baris). | Selesai. Catatan: 5 migration starter tetap tidak dijalankan. |
| T04 | 7 model di `app/Models/` (`Anggota`, `Koleksi`, `Peminjaman`, `DetailPeminjaman`, `Denda`, `WaitingList`, `AuditLog`), `config/{auth,fortify,app,session,cache,queue}.php`, `FortifyServiceProvider`, `EnsureAnggotaAktif`, `routes/{web,settings}.php`, `ProfileController`, `SecurityController`, `HandleInertiaRequests`, sinkronisasi minimal frontend & Wayfinder, `SchemaMappingTest`, `F01ContractTest` | 2026-12-22: Rute berkurang 47 → 18 (register/forgot/reset/verify/2FA/passkeys/profile.update/profile.destroy/appearance tertutup; tersisa `user/confirm-password` bawaan Fortify). `composer lint:check` lulus, `composer types:check` (level 7) lulus 0 error, Unit 10/10 lulus (104 assertions), `F01ContractTest` 19/19 lulus (88 assertions), `vp check resources/js` lulus (46 file, 0 warning/error), `npm.cmd run types:check` lulus, `npm.cmd run build` lulus (`manifest.json` 3.82 kB, 5.04s). Commit & push ke `origin/main` (`98be782`). | Selesai lokal. Tes login/ganti sandi/logout DB nyata menunggu T03 → T07. |
| T05 | `resources/css/app.css`, `components/ui/table.tsx`, `components/simpus/{status-badge,book-cover,book-card,data-table,empty-state,form-field,page-header}.tsx`, `app-logo.tsx`, `app-header.tsx`, `app-layout.tsx`, `app-header-layout.tsx`, `pages/dashboard.tsx`, `KatalogController`, `routes/web.php`, `types/katalog.ts`, `pages/katalog/index.tsx`, `KatalogReferenceTest` | 2026-12-22: Pint lulus, PHPStan level 7 lulus (0 error), Unit 10/10 (104 assertions), `F01ContractTest` + `KatalogReferenceTest` 23/23 (156 assertions), `vp check resources/js` lulus (55 file, 0 warning/error), `tsc --noEmit` lulus, `vp build` lulus (`manifest.json` 4.99 kB, 7.11s). Browser check `/login` (1440×900 & 360×800): HTTP 200, 0 error console/network, 0 overflow horizontal, toggle sandi berfungsi, tidak ada tautan register/lupa sandi/remember/passkey. | 3 temuan terukur telah diperbaiki di T06. Visual `/katalog` dengan login nyata menunggu T03 → T07. |
| T06 | `HandleAppearance`, `app.blade.php`, `use-appearance.tsx`, `app.tsx`, `auth-simple-layout.tsx`, `password-input.tsx`, `login.tsx`, `app-sidebar.tsx`, `user-info.tsx`, `security.tsx`, `T06AccountExperienceTest` | 2026-12-22: Browser check `/login` (1440×900 & 360×800): `<title>` `"Masuk - SiMPus"`, mode terang default tanpa `dark`, logo SiMPus/STMIK-MI, urutan `Tab` `#nim_nip` → `#password` → toggle sandi (`Enter`/`Space` + `aria-pressed`) → `Masuk`, 0 overflow horizontal, 0 error console/network. `T06AccountExperienceTest` 5/5 lulus (40 assertions: form login kosong, nama 100 karakter tanpa rahasia, validasi ganti sandi, appearance `light`, 0 tautan starter), `vp check resources/js` lulus (55 file, 0 error/warning), `tsc --noEmit` lulus, `vp build` lulus (5.91s). | Selesai lokal. Uji submit login/ganti sandi/logout nyata menunggu T03 → T07. |
| T17 | `app/Domain/Sirkulasi/{KebijakanSirkulasi,KalenderKampus,AturanJenisKoleksi,HasilKelayakan,EvaluasiKelayakanPinjam,KalkulatorDenda}.php`, `tests/Unit/Sirkulasi/SirkulasiDomainTest.php` | 2026-12-22: TDD Red 8/8 gagal (kelas belum ada) → Green: `php artisan test --testsuite=Unit` 18/18 lulus (160 assertions) termasuk U11 (Rp0, Rp4.000, beda hari Rp2.000, lintas bulan, tahun kabisat, dosen Rp0), kuota D03, akhir semester eksplisit D04, dan tunggakan positif vs nominal nol. Pint & PHPStan level 7 lulus (0 error). Push `3900f47` ke `origin/main`. | Selesai. Siap dipakai layanan transaksi T18 setelah T03 tersedia. |
| T08 | `app/Domain/Impor/{KontrakImporAnggota,NormalisasiAnggota,HasilParseImpor,ParserCsvAnggota,ParserXlsxAnggota,GeneratorTemplateAnggota,ImporAnggotaParser,KlasifikasiPratinjauAnggota}.php`, `tests/Unit/Impor/ImporAnggotaParserTest.php` | 2026-12-22: Tanpa dependency baru (memakai ekstensi PHP bawaan `zip`/`dom`/`xml`/`mbstring`). CSV & XLSX setara, nol awal & nomor baris terjaga, duplikat nim_nip/email terdeteksi, formula CSV & XML `<f>` & macro `.bin` ditolak, header salah/ganda/`role` ditolak, CSV kesalahan aman dari formula injection. `ImporAnggotaParserTest` 5/5 (30 assertions; seluruh `Unit` 23/23, 190 assertions), Pint & PHPStan level 7 lulus (0 error). | Selesai. Siap dihubungkan ke DB uji pada T10 setelah T03 tersedia. |
| T09 | `AppServiceProvider` (gate `impor-anggota` default tertutup), `ImporAnggotaController`, `routes/web.php`, `resources/js/types/impor.ts`, `resources/js/pages/petugas/impor-anggota.tsx`, `tests/Feature/Impor/ImporAnggotaWizardTest.php` | 2026-12-22: Tamu redirect `/login`, mahasiswa/dosen ditolak **403** di seluruh rute impor. Uji U21 (operator simulasi di tes): unduh template CSV/XLSX 200, campuran valid+error menghitung total tepat = baris sumber, lompat konfirmasi & konfirmasi bermasalah ditolak 422, unduh kesalahan CSV aman, batal membersihkan state. Feature 31/31 lulus (252 assertions), `vp check resources/js` lulus (57 file, 0 error/warning), `tsc --noEmit` lulus, `vp build` lulus (6.55s). | Selesai lokal. Sinkronisasi DB nyata menunggu T03 → T10; uji visual wizard dengan login staf menunggu D01/T26. |
| T07 | `tests/Feature/Auth/T07RealMysqlAuthTest.php` | 2026-12-22: U01, U02, U20 lulus pada MySQL 8.0.30 nyata (`simpus_test`, `3/3` lulus, `69` assertions): login benar & sesi refresh, sandi salah ditolak, akun nonaktif ditolak, penonaktifan di DB di tengah sesi ditolak pada request berikutnya (`Auth::forgetGuards()` untuk simulasi request baru), logout membatalkan sesi, ganti sandi memperbarui `password_hash` tanpa error `updated_at`, sandi lama gagal & baru berhasil, rute internal `/petugas/impor-anggota` ditolak 403, `/register` 404, 0 kebocoran `password_hash`/`rfid_tag_id`. Push `f5bf4c4` ke `origin/main`. | Selesai untuk anggota. Rute internal/staf tetap tertutup sampai D01/T26. |
| T10 | `app/Services/Impor/{PratinjauUsangException,KonfirmasiDuplikatException,SinkronisasiAnggotaService}.php`, integrasi `ImporAnggotaController`, `tests/Feature/Impor/T10SinkronisasiAnggotaMysqlTest.php` | 2026-12-22: U16, U22–U24 lulus pada MySQL `simpus_test` (`4/4` lulus, `31` assertions): nol awal terjaga, akun baru `password_hash = null` gagal login, impor ulang 2 `tetap`, ubah prodi mempertahankan `id_anggota`/`password_hash`/`tanggal_daftar`, replay token ditolak `KonfirmasiDuplikatException`, snapshot berubah ditolak `PratinjauUsangException`, kegagalan tengah transaksi me-rollback anggota & `audit_log`, anggota lama tetap aktif, kolom `role` ditolak. Pint & PHPStan level 7 lulus (0 error). | Selesai. Integrasi rute staf nyata menunggu D01/T26. |
| T11 | `app/Policies/AnggotaPolicy.php`, `AppServiceProvider`, `app/Http/Requests/Petugas/{UpdateAnggotaRequest,UbahStatusAnggotaRequest}.php`, `app/Http/Controllers/Petugas/AnggotaController.php`, `routes/web.php`, `resources/js/types/anggota.ts`, `resources/js/pages/petugas/anggota/{index,show}.tsx`, `app-header.tsx`, `internal/dashboard.tsx`, `petugas/impor-anggota.tsx`, `tests/Feature/Petugas/T11KelolaAnggotaMysqlTest.php` | 2026-12-22: Pint lulus, PHPStan level 7 lulus (0 error), `Unit` 23/23 (197 assertions), Feature SiMPus 49/49 (566 assertions) termasuk `T11KelolaAnggotaMysqlTest` di MySQL `simpus_test` (tamu redirect `/internal/login`, anggota & pimpinan 403, `DELETE` 404/405 & `Policy::delete` false, cari/filter tanpa bocoran rahasia, edit terbatas teraudit, manipulasi `nim_nip`/`jenis_anggota`/`status_aktif`/`role` ditolak 422, nonaktif/aktif wajib alasan ≥10 karakter & tercatat di `audit_log`). `vp check resources/js` (64 file, 0 warning/error), `tsc --noEmit`, & `vp build` (10.42s) lulus. | Selesai lokal (belum di-commit/push); uji interaksi browser halaman `/petugas/anggota` dapat dilakukan pemilik lewat akun petugas demo `1990001`. |
| T13 | `KatalogController` (`index` berpaginasi + `show`), `routes/web.php` (`katalog.show`), `types/katalog.ts`, `resources/js/pages/katalog/{index,show}.tsx`, `tests/Feature/Katalog/T13KatalogDetailTest.php` + revisi `SIMPUS-REDESIGN.md` (`UnifiedAuthController`, `Fortify::ignoreRoutes()`, `app.css`, `vite.config.ts`, `app-logo.tsx`, `book-cover.tsx`, `book-card.tsx`, `dashboard.tsx`, `internal-sidebar-layout.tsx`, `InternalDashboardController`, `internal/dashboard.tsx`, `T26InternalAuthMysqlTest`) | 2026-12-22: Pint lulus, PHPStan level 7 lulus (0 error), `Unit` 23/23 (197 assertions), Feature SiMPus 58/58 (722 assertions) termasuk login tunggal, kecocokan ambigu ditolak aman (`login_ambigu_ditolak`), filter `periode=triwulan` pimpinan baca-saja, paginasi & 6 jenis koleksi di `katalog/show`. `vp check resources/js` (65 file, 0 warning/error), `tsc --noEmit`, & `vp build` (`Bricolage Grotesque` + `Source Sans 3`) lulus. Browser `http://localhost:8000` terverifikasi: login tunggal tanpa role selector, beranda mahasiswa `1366×768` (pencarian + `Sedang dipinjam` + awal `Baru di perpustakaan` di atas fold), `1440×900`, `768×1024`, `360×800` (0 overflow), dark mode, katalog → filter `Referensi` → detail → kembali tetap `Referensi`, Petugas `shadcn/ui Sidebar` (expanded/collapsed/drawer mobile 360px), Pimpinan read-only + `?periode=triwulan`. | 3 polish minor diterapkan (`whitespace-nowrap` stok detail, sembunyikan label grup sidebar collapsed, sembunyikan scrollbar horizontal mobile); belum di-commit/push. |
| T12 | `app/Mail/UndanganAktivasiAnggota.php`, `app/Services/Auth/AktivasiAksesPertamaService.php`, `tests/Feature/Auth/T12AktivasiAksesPertamaTest.php` | 2026-12-22: Lulus pada MySQL `simpus_test` + `Mail::fake()` (`2/2` lulus): akun belum aktivasi gagal login, undangan simulasi terkirim, aktivasi menyetel hash sandi + mencatat `audit_log` tanpa token/sandi, replay & token kedaluwarsa ditolak, gagal kirim dilaporkan terpisah (`terkirim=false`), kirim ulang membatalkan token lama, akun yang sudah ber-sandi tidak direset/dikirim ulang otomatis. | Selesai di kanal lokal palsu. Kanal produksi & halaman aktivasi publik menunggu keputusan D07. |
| T26 | `config/auth.php`, `FortifyServiceProvider`, `EnsurePenggunaInternalAktif`, `AppServiceProvider`, `Internal/{InternalAuthController,InternalDashboardController}`, `ImporAnggotaController`, `HandleInertiaRequests`, `routes/web.php`, `resources/js/pages/{auth/internal-login,internal/dashboard}.tsx`, `auth/login.tsx`, `app-header.tsx`, `user-menu-content.tsx`, `types/auth.ts`, `BuatPenggunaInternalCommand`, `LocalDemoSeeder`, `ImporAnggotaWizardTest`, `T26InternalAuthMysqlTest` | 2026-12-22: Atas izin pemilik (D01 lokal), `guard: internal` (`pengguna_internal`) diaktifkan terpisah dari `web` (`anggota`). Pint lulus, PHPStan level 7 lulus (0 error), `Unit` 23/23 (197 assertions), Feature SiMPus 42/42 (422 assertions) + `KatalogReferenceTest` 4/4 (68 assertions) termasuk U02 & U25 pada MySQL `simpus_test` (login/logout audit actor, pimpinan baca-saja 403 di rute petugas, pencabutan `status_aktif` memaksa logout, isolasi dual-role NIP dosen/pimpinan, CLI `simpus:buat-pengguna-internal` teraudit & tolak duplikat). Frontend `vp check resources/js` (59 file, 0 error/warning), `tsc --noEmit`, & `vp build` (5.96s) lulus. `LocalDemoSeeder` mengisi `simpus` lokal (`anggota=3`, `pengguna_internal=2`, `koleksi=6`, `eksemplar=8`). | Selesai untuk lokal. Pengesahan SSO/role kampus produksi tetap menunggu keputusan kampus; verifikasi browser manual UI `/internal/login` & `/internal/dashboard` dapat dilakukan pemilik di `http://localhost:8000`. |
| T14 | `config/simpus.php`, `app/Models/Koleksi.php`, `DashboardController`, `KatalogController`, `app/Policies/KoleksiPolicy.php`, `AppServiceProvider`, `app/Http/Requests/Petugas/{StoreKoleksiRequest,UpdateKoleksiRequest}.php`, `app/Http/Controllers/Petugas/KoleksiController.php`, `routes/web.php`, `resources/js/types/koleksi.ts`, `qr-label-card.tsx`, `resources/js/pages/petugas/koleksi/{index,create,show,label-qr}.tsx`, `internal-sidebar-layout.tsx`, `internal/dashboard.tsx`, `ProfileUpdateRequest.php`, `tests/Feature/Katalog/T14KoleksiMysqlTest.php` | 2026-12-22: U03 & U30 lulus pada MySQL `simpus_test` (`T14KoleksiMysqlTest` 5/5; seluruh Feature SiMPus 66/66, 934 assertion; `T03` 2/2 lulus setelah TZ MySQL diselaraskan `+07:00`). Pengukuran query `/katalog`: 10 buku = 2 query (tanpa filter) / 3 query (dengan filter); 40 buku = 2 query (tanpa filter) / 3 query (dengan filter) — konstan tanpa N+1. Validasi stok, tahun `>= 1901`, normalisasi `buku_digital` 0/0, unggah/ganti/hapus sampul (`Storage::fake`), batas pengurangan & larangan ubah jenis saat dipinjam, proteksi hapus riwayat/antrean/eksemplar non-tersedia, RBAC petugas (tamu redirect, anggota/pimpinan 403), dan audit log lulus. `composer lint:check` (128 file) & PHPStan level 7 (93/93 file, 0 error). Browser `http://127.0.0.1:8000` (1366×768 & 360×800): `/katalog` filter+detail+kembali & `/petugas/koleksi` 0 overflow, 0 error console/HTTP. | Selesai lokal. Belum di-commit/push. |
| T15 | `app/Domain/Qr/{HasilParseQr,ParserQrKoleksi,GeneratorLabelQr}.php`, `resources/js/lib/{qr-parser,camera-qr-scanner}.ts`, `resources/js/pages/pindai/index.tsx`, `components/simpus/qr-label-card.tsx`, `app-header.tsx`, `dashboard.tsx`, `katalog/show.tsx`, `tests/Unit/Qr/ParserQrKoleksiTest.php` | 2026-12-22: `ParserQrKoleksiTest` lulus (`Unit` 42/42, 270 assertion): menerima `SIMPUS:BOOK:1..2147483647`, menolak kosong, URL, nol awal, negatif, overflow, huruf kecil, spasi/teks tambahan, dan `INV-`. `vp check resources/js` (77 file, 0 warning/error), `tsc --noEmit` (0 error), `vp build` (2.76s). Pemeriksaan `public/build/manifest.json`: `app.tsx`, `dashboard.tsx`, dan `katalog/index.tsx` tidak mengimpor `@zxing`; `pindai/index.tsx` hanya memuat `camera-qr-scanner.ts` → `@zxing/browser` (`esm-Cx36YY88.js`, 477.30 kB) secara dinamis saat diklik. Browser `http://127.0.0.1:8000`: `/pindai` idle tanpa izin kamera saat dimuat, URL ditolak jelas, tombol `Buka kamera` menampilkan panduan pemulihan izin & alternatif manual (U05), `/petugas/koleksi/1/label-qr` merender SVG QR `SIMPUS:BOOK:1`, 0 overflow di 1366×768 & 360×800. | Selesai lokal. Pengujian kamera HP fisik HTTPS tetap di T32. |
| T16 | `app/Services/Pindai/LayananPindaiQrService.php`, `app/Http/Controllers/PindaiController.php`, `routes/web.php`, `resources/js/types/pindai.ts`, `resources/js/pages/pindai/index.tsx`, `tests/Feature/Pindai/T15T16PindaiQrMysqlTest.php` | 2026-12-22: `T15T16PindaiQrMysqlTest` lulus (3/3 pada MySQL `simpus_test`): U04 menolak URL (422), nol awal (422), ID tak ada (404), duplikat keranjang (`duplikat: true`), tanpa membocorkan `rfid_tag_id`/`digital_file_path`. Menampilkan detail buku, kuota mahasiswa (3) & dosen (10, simulasi semester D04), tenggat, tarif denda, stok habis, penolakan referensi/digital/kuota/tunggakan (422). Snapshot DB sebelum & sesudah pemindaian/pratinjau/batal identik (0 mutasi pada `peminjaman`, `detail_peminjaman`, `audit_log`, `koleksi.tersedia`, `eksemplar`). Browser `http://127.0.0.1:8000`: `SIMPUS:BOOK:1` → tambah keranjang (`1 buku`) → `Periksa pratinjau` (`Pratinjau valid`) → `Batal` (`0 buku`), 0 overflow di 1366×768 & 360×800. | Selesai lokal. Siap lanjut ke T18 (penyimpanan pinjam atomik). |

### Pemicu awal untuk tugas TUNGGU

T27 menunggu R2. T28 menunggu R3 atau R4 dan aturan terkait. T29 menunggu R5 dan D05. T30 menunggu izin impor staf. T37 menunggu izin rilis. Bila hanya satu bagian disetujui, catat sisa putusan terpisah di log agar pekerjaan sah tidak tertahan.

## Matriks pengujian

Gunakan data sintetis. Siapkan dua mahasiswa aktif, satu mahasiswa nonaktif, satu dosen, dua buku yang bisa dipinjam dengan stok 1 dan 2, satu buku habis, serta contoh koleksi baca di tempat dan digital. Bekukan waktu uji untuk skenario tanggal. Isolasi setiap kasus agar hasilnya tidak bergantung pada urutan.

| ID | Tindakan | Hasil yang harus terlihat |
| --- | --- | --- |
| U01 | Login benar, salah, akun nonaktif, logout | Hanya akun aktif dengan kredensial sah yang memperoleh sesi. Sesi lama tidak dapat dipakai kembali. |
| U02 | Anggota membaca pinjaman orang lain atau membuka rute petugas | Akses ditolak tanpa kebocoran data atau perubahan stok. |
| U03 | Cari ISBN, kombinasikan filter, pinjam referensi lewat permintaan langsung | Filter akurat. Referensi ditolak server. |
| U04 | Scan URL asing, ID tak ada, lalu QR sama berulang kali | Pesan jelas, satu item valid, belum ada penulisan. |
| U05 | Tolak izin, buka ulang, lalu batalkan | Ada panduan pemulihan, kamera berhenti, stok tetap. |
| U06 | Pinjam dua judul pada 1 Maret sebagai mahasiswa | Jatuh tempo 8 Maret, dua detail, stok masing-masing turun satu, metode `qr_code`. |
| U07 | Ubah status anggota, tunggakan atau stok setelah pratinjau | Konfirmasi membaca ulang dan menolak transaksi yang tidak lagi layak. |
| U08 | Klik ganda atau kirim ulang setelah respons hilang | ID transaksi tetap sama untuk tiap item, satu pengurangan stok per buku, bukti yang sama. |
| U09 | Dua pengguna meminjam stok terakhir atau satu anggota memperebutkan sisa kuota satu | Hanya satu permintaan berhasil dalam setiap skenario. Stok dan kuota tetap valid. |
| U10 | Paksa kegagalan di tengah penyimpanan | Induk, detail, stok dan audit kembali ke kondisi awal. Tidak ada bukti sukses. |
| U11 | Dua buku jatuh tempo 8 Maret, kembali tanggal 8 atau 10 | Mahasiswa Rp0 atau Rp4.000. Satu tanggal 8 dan satu tanggal 10 menghasilkan Rp2.000 bila diproses terpisah. Dosen Rp0. |
| U12 | Ulangi pengembalian transaksi yang sudah selesai | Stok tidak bertambah lagi, denda tidak ganda. |
| U13 | Bayar Rp4.000 dua kali untuk tagihan yang sama | Satu pelunasan, kedua status sinkron, laporan menerima Rp4.000. |
| U14 | Perpanjang dari 8 Maret dua kali lalu sekali lagi | Tenggat 15 lalu 22 Maret. Percobaan ketiga ditolak. Tunggakan atau antrean orang lain juga memblokir. |
| U15 | Dua mahasiswa dan satu dosen mengantre untuk satu salinan | Dosen diprioritaskan. Satu salinan hanya ditawarkan kepada satu penerima. |
| U16 | Impor NIM bernol awal, duplikat email, batal, lalu impor valid | Nol awal terjaga. Duplikasi dilaporkan. Batal tidak menciptakan akun. |
| U17 | Buka file privat dari sesi tanpa izin dan periksa laporan periode | Berkas ditolak. Hasil ekspor cocok dengan hitungan manual. |
| U18 | Jalankan pengingat H−3 dua kali di kanal uji | Penerima yang tepat mendapat satu pengingat. Tidak ada email nyata. |
| U19 | Tab ke avatar, Enter, panah, Escape, buka Profil dan Keamanan, kemudian Keluar | Fokus kembali ke pemicu. Tidak ada tombol logout terpisah. Sesi lama ditolak. |
| U20 | Login, refresh dashboard, ubah sandi, cek rute registrasi dan ingat saya | Login memakai anggota. Sandi lama gagal. Tidak ada query pengguna, sesi atau token ke tabel bawaan yang tidak tersedia. |
| U21 | Pratinjau CSV/XLSX campuran, pilih baris bermasalah dan batal | Kategori berjumlah tepat sebanyak baris sumber. Error bisa ditelusuri. Batal meninggalkan nol perubahan. |
| U22 | Impor dua akun, ulangi file, lalu ubah satu prodi | Dua baru, kemudian dua tetap, lalu satu berubah. ID, hash dan riwayat tetap sama. |
| U23 | Konfirmasi bersamaan, ubah data sesudah preview, putuskan proses di tengah | Tidak ada duplikat. Versi usang meminta pratinjau baru. Batch gagal tidak meninggalkan data sebagian. |
| U24 | Hilangkan anggota lama dari file, manipulasi kolom role dan kirim formula | Anggota lama tetap aktif. Peningkatan hak dan input berbahaya ditolak. File privat dibersihkan. |
| U25 | Login staf dan pimpinan, coba ubah role sendiri dan buka aksi petugas sebagai pimpinan | Akses dibatasi server. Pelaku audit benar. Hak dicabut efektif untuk sesi lama. |
| U26 | Pinjam dua salinan judul sama dari akun berbeda, lalu coba salinan sama dan FK judul yang salah | Riwayat salinan terpisah. Pinjaman kedua pada salinan aktif dan FK tidak cocok ditolak. |
| U27 | Kembalikan satu dari dua detail, ulangi permintaan, lalu kembalikan sisanya terlambat | Jika R3, induk masih terbuka sampai detail terakhir. Stok pulih tepat sekali. Tanpa R3 uji alternatif D05. Jika R4, nilai nol dan tagihan mengikuti kebijakan final. |
| U28 | Kirim pengguna rangkap melalui dua sumber dan coba impor staf tanpa izin | Tidak ada hak otomatis lintas akun, staf belum aktif sampai disahkan, akses awal sesuai kanal yang ditetapkan. |
| U29 | HP 360 px, desktop 1440 px, nama panjang, tanpa sampul, putus jaringan, ulangi | Semua tindakan utama terjangkau. Tidak ada tampilan privat bocor, tombol mati atau duplikasi transaksi. |
| U30 | Bandingkan halaman katalog 10 dan 40 buku, impor uji bertingkat dan buka beranda tanpa kamera | Catat jumlah query, waktu, memori dan ukuran aset. Tidak ada query tambahan per kartu atau pemuatan kamera sebelum diperlukan. |

## Demo singkat dan serah terima

1. Gunakan akun dan data sintetis. Tunjukkan pratinjau satu berkas salah dan satu berkas benar. Ulangi untuk memperlihatkan hasil Tetap. Jika belum ada peran internal, tunjukkan hasil tes terisolasi dan beri label simulasi.
2. Masuk sebagai mahasiswa, buka profil dari avatar, cari judul, pindai dan batalkan. Tunjukkan stok tetap. Ulangi dan konfirmasi. Muat ulang bukti.
3. Buka sebagai mahasiswa kedua saat stok terakhir habis. Tunjukkan penolakan dan antrean. Peragakan pengembalian, keterlambatan dan rincian pembayaran dengan waktu uji terkendali.
4. Cocokkan nominal laporan terhadap bukti dan tunjukkan pembatasan akses pimpinan. Ringkas fitur yang menunggu persetujuan, hasil tes, jalur DB dan perbedaan dari dokumen dosen.

## Lampiran opsional | Skill untuk Antigravity

**Siap tanpa terminal.** Ekstrak folder tersembunyi `.agents` dari ZIP bersama ketiga dokumen di root proyek. Berkas `.agents/skills/simpus-ui-check/SKILL.md` memandu uji interaksi lokal. Buka percakapan baru dan minta agen membaca skill tersebut, lalu memeriksa satu alur yang sudah ada. Jika tidak terdeteksi, periksa root workspace dan baca berkas langsung. Lihat [lokasi resmi Antigravity](https://antigravity.google/docs/customization-discovery/).

**Tambahan yang disarankan** — Pilih yang dibutuhkan. Jalankan sekali di salinan pengembangan setelah T00, di mesin yang memuat workspace. Hindari pemasangan global, periksa sumber, izin, perubahan lockfile dan konfigurasi. Jangan mengganti AGENTS.md atau menaruh kredensial nyata di MCP. Installer dapat mengubah proyek. Batalkan bila meminta penimpaan yang tidak diinginkan.

| Kapan | Sumber dan cara pakai |
| --- | --- |
| Akses dokumentasi Laravel sesuai versi | [Laravel Boost](https://laravel.com/docs/13.x/boost) adalah alat development dengan MCP dan skills. Cek `composer show laravel/boost` dahulu. Jika tidak ada dan dibutuhkan, jalankan `composer require laravel/boost --dev` lalu `php artisan boost:install`. Pilih Antigravity bila ditawarkan serta hanya fitur yang diperlukan. Cek diff aturan proyek. Koneksi DB harus mengarah ke data uji. |
| Form, menu profil, dialog dan tabel | [Skill resmi shadcn/ui](https://ui.shadcn.com/docs/skills). Baca konfigurasi proyek, gunakan komponen yang ada lalu tinjau perubahan sebelum menambah komponen lain. |
| Kinerja React | [Vercel React Best Practices](https://github.com/vercel-labs/agent-skills/tree/main/skills/react-best-practices). Terapkan aturan React dan ukur sebelum serta sesudah. |
| Arah visual baru | [Taste](https://github.com/Leonxlnx/taste-skill) saat T05 saja jika belum ada arah desain. Hindari menambah dependency khusus hanya untuk meniru contoh. |
| Memperbaiki satu layar yang sudah ada | [Unslop](https://github.com/heydamir/unslop) untuk satu tinjauan visual setelah fungsi selesai. Jangan meminta Taste dan Unslop mendesain ulang layar yang sama berulang kali. |
| Menyelidiki bug rumit | [Superpowers](https://github.com/obra/superpowers) opsional. Pilih debugging sistematis bila perlu. Tahap brainstorming dan penulisan rencana baru tidak diperlukan untuk perintah “lanjut”. |

Contoh perintah melalui [Skills CLI](https://github.com/vercel-labs/skills) bila memilih terminal di root proyek. Jalankan hanya baris yang dipilih. Jika nama versi baru berbeda, periksa daftar melalui `npx skills add pemilik/repo --list`. Jangan pilih seluruh koleksi secara otomatis.

```bash
npx skills add shadcn/ui --skill shadcn --agent antigravity
npx skills add vercel-labs/agent-skills --skill vercel-react-best-practices --agent antigravity
npx skills add heydamir/unslop --skill unslop --agent antigravity
npx skills add Leonxlnx/taste-skill --skill design-taste-frontend --agent antigravity
npx skills list
```

**Alternatif tanpa mengetik perintah** — Tempel permintaan ini di Antigravity jika Anda memilih memasang tambahan.

> Di root SiMPus lokal, periksa skill yang sudah tersedia. Pasang hanya skill shadcn dari shadcn/ui, vercel-react-best-practices dari vercel-labs/agent-skills dan unslop dari heydamir/unslop jika belum ada. Gunakan sumber resmi, cakupan proyek dan pertahankan seluruh aturan yang ada. Verifikasi SKILL.md masing-masing dan laporkan nama yang terdeteksi. Jangan mengubah kode aplikasi, database, .env atau mengulang instalasi jika sudah ada.
