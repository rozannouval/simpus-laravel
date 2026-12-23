# Antigravity | Lanjutkan SiMPus dari progres terakhir

Lanjutkan implementasi di repositori SiMPus yang sudah ada. Prioritaskan revisi login, beranda anggota dan dashboard internal di bawah. Setelah verifikasi, lanjutkan pekerjaan siap berikutnya di PLAN.md. Ini revisi cakupan yang saya minta secara eksplisit. Terapkan langsung, jangan hanya menulis rekomendasi atau membuat ulang rencana.

## 1. Baca progres lokal sebelum mengedit

Baca AGENTS.md, penanda dan log PLAN.md, SPEC.md (F01, F02, F09 dan D01), serta USULAN-DATABASE.md (R1). Periksa status Git, komponen layout, auth, rute, props Inertia dan token tema. Gunakan keadaan repo lokal yang paling baru. Jangan mengembalikan penunjuk ke T00 atau menghapus pekerjaan anggota tim.

- Selaraskan SPEC F01 dan F09 serta aturan desain di AGENTS dengan arahan ini. Tandai referensi warna dan mockup BAB V sebagai inspirasi opsional. Aturan bisnis dan skema kelas tetap mengikuti keputusan dosen.
- Catat revisi hanya pada bagian T04–T07, T19, T24, T26, T32 dan tes yang benar-benar terdampak. Jangan membuka ulang seluruh tugas. Pisahkan kelulusan UI internal dari otorisasi nyata T26.
- Ambil gambar awal halaman yang sudah tersedia di browser lokal. Gunakan data uji. Jangan membuat rute bypass login, menyentuh database bersama, menjalankan migration, mengubah .env atau melakukan deploy.
- Gunakan skill yang tersedia secara terarah. Taste untuk memilih satu komposisi, shadcn untuk membangun, Unslop untuk mengevaluasi tampilan hasil render, simpus-ui-check untuk interaksi. Jangan ulangi instalasi atau brainstorming. Jika skill tidak tersedia, lanjutkan dengan kriteria berikut.

## 2. Satu halaman masuk untuk semua orang

Gunakan satu URL publik /login dengan satu form “NIM atau NIP”, “Kata sandi”, tampilkan sandi, tombol “Masuk” dan bantuan akses. Tidak ada tab, kartu, radio, dropdown atau tautan “Masuk sebagai petugas”. Pertahankan nol di depan ID. Gunakan satu proses submit dan error generik. Dukung keyboard, autofill, fokus, loading dan pencegahan klik ganda. Ikuti autentikasi sesi Laravel yang sudah ada, throttle, CSRF dan regenerasi sesi. Perbarui tautan lama ke form yang sama tanpa membuka akses baru.

- Server memverifikasi kredensial dan status aktif, lalu memilih tujuan dari izin yang terverifikasi. Abaikan role yang dikirim dari client. Setiap rute tetap dilindungi middleware dan policy. Arahkan hanya ke URL lokal yang diizinkan.
- Mahasiswa dan dosen membuka Beranda. Petugas membuka Sirkulasi. Pimpinan membuka Ringkasan laporan yang hanya bisa dibaca.
- Jika satu identitas benar-benar memiliki beberapa hak, buka ruang kerja terakhir yang masih sah atau Beranda anggota. Sediakan “Ganti ruang kerja” di menu akun sesudah login. Verifikasi ulang izin setiap kali beralih.
- Kesamaan NIP pada dua tabel tidak membuktikan keduanya satu akun. Jangan menggabungkan akun atau role dan jangan memilih hak paling tinggi secara otomatis. Jika pemetaan ambigu, hentikan login secara aman tanpa membocorkan akun lain, catat kebutuhan penyelesaian D01. Bila hanya satu kredensial terverifikasi, batasi sesi pada identitas tersebut.
- Dua provider internal boleh tetap ada jika implementasinya sah. Jangan menanyakan role sebelum autentikasi. Jangan menyimpulkan hak dari file Excel, username, email atau parameter URL.
- Skema aktif tetap tujuh tabel sampai ada bukti persetujuan. Tanpa R1 atau sumber identitas staf resmi, jangan query pengguna_internal. Bangun kedua UI internal melalui fixture komponen atau tes terisolasi. Akses internal aplikasi tetap tertutup. T26 tetap TUNGGU. Jangan mengklaim login staf lulus.

## 3. Identitas visual SiMPus | Kartu pinjam dan penanda buku

Buat satu identitas pada login, beranda, dan ruang kerja internal. Gunakan warna hijau tinta untuk tindakan, kertas hangat untuk latar, dan ujung penanda halaman berwarna kuning madu sebagai ciri khas. Pakai motif ini sekali pada wordmark SiMPus atau buku yang paling dekat jatuh tempo. Jangan mengulangnya di setiap panel. Pertahankan nama STMIK-MI dan logo resmi jika tersedia. Jangan menciptakan lambang kampus baru.

| Token                     | Warna             | Penggunaan                                                               |
| ------------------------- | ----------------- | ------------------------------------------------------------------------ |
| primary / foreground      | #125849 / #FFFFFF | Tombol Cari, Masuk, dan aksi utama pada layar terkait                    |
| secondary / foreground    | #DAEBE2 / #103D34 | Aksi sekunder, navigasi aktif, Pindai QR                                 |
| brand-accent / foreground | #F3BA57 / #173B32 | Penanda halaman atau sorotan terpilih, gunakan hemat                     |
| background / foreground   | #F7F6EF / #172B26 | Kanvas kertas dan teks                                                   |
| card / border             | #FFFFFF / #DCE2D9 | Permukaan seperlunya dan pemisah dekoratif                               |
| muted-foreground          | #5C675F           | Pengarang dan informasi tambahan di latar terang                         |
| warning / foreground      | #FFEAC5 / #632D0E | Jatuh tempo mendekat, selalu sertai teks                                 |
| destructive / foreground  | #A44129 / #FCFBF6 | Terlambat, gagal dan tindakan destruktif                                 |
| ring                      | #125849           | Fokus terlihat pada latar terang, pakai ring terang pada permukaan gelap |

Pusatkan token pada CSS variables sesuai versi Tailwind dan shadcn lokal. Gunakan accent bawaan shadcn yang lembut untuk hover menu agar seluruh dropdown tidak menjadi kuning. Pakai brand-accent khusus identitas. Sesuaikan token sidebar, chart, input, hover dan disabled. Jangan menyalin hex ke setiap komponen. Light mode untuk kunjungan pertama, hormati pilihan eksplisit pengguna. Dark mode memakai latar hijau arang, permukaan berjenjang dan teks terang. Uji kontras kedua tema, fokus serta batas input.

Gunakan **Bricolage Grotesque** bobot 600–700 untuk wordmark dan judul utama beranda, **Source Sans 3** bobot 400–600 untuk teks, tabel dan navigasi. Utamakan aset lokal berlisensi dan fallback sans-serif. Periksa font yang benar-benar ter-render. Hindari font ketiga. Target judul 32–40 px desktop, 26–30 px HP, isi 16 px dan metadata 14 px. Gunakan angka tabular untuk rupiah. Tidak perlu judul serif dekoratif atau angka monospace di seluruh layar.

## 4. Beranda anggota | Buku dan tindakan lebih dulu

Pertahankan navigasi atas yang ringan. Tampilkan Beranda, Katalog, Pinjaman Saya dan menu avatar sesuai fitur yang berfungsi. Pada HP, prioritaskan navigasi ringkas dan tombol Pindai yang mudah dicapai. Jangan menggandakan tombol di dua tempat pada viewport yang sama.

1. Hapus baris tanggal hari ini, “Mahasiswa”, NIM, dan “Mode pratinjau demo” di atas sapaan. Pindahkan identitas lengkap ke Profil. Mode demo cukup ditandai satu kali dengan label kecil “Demo” pada lingkungan demo. Hilangkan kalimat teknis seperti “Contoh tampilan pinjaman lokal” dan instruksi lokasi menu dari konten utama.
2. Ganti sapaan besar dengan judul yang mendorong tindakan, misalnya “Cari buku, Ayu”. Pencarian lebar berlabel aksesibel, tombol Cari, dan aksi sekunder Pindai QR. Enter mengirim kata kunci ke katalog. Jangan tampilkan tombol yang belum punya tujuan.
3. Gunakan sebuah rak horizontal “Sedang dipinjam”. Urutkan tenggat terdekat dahulu. Setiap item memuat sampul 2:3, judul, pengarang, satu informasi “Kembali 24 Des · 2 hari lagi” dan tindakan relevan. Hitung teks relatif dari tanggal server. Jangan mengulang kode rak di sampul dan isi kartu. Kode rak lebih berguna saat mencari buku di katalog.
4. Hilangkan panel “Pengingat & status” jika hanya mengulang jumlah pinjaman, tanggal dan Rp0. Tampilkan peringatan satu kali bila perlu tindakan. Sediakan jalan ke rincian. Tanpa pinjaman, ringkas bagian ini dan naikkan koleksi terbaru. Jika pinjaman banyak, tampilkan dua atau tiga terdekat dan tautan ke daftar lengkap.
5. Buat rak “Baru di perpustakaan” dengan sampul vertikal, judul, pengarang dan tautan katalog terfilter. Gunakan cover asli yang tersedia atau fallback tipografis yang bervariasi terkontrol per kategori. Jangan mencomot sampul dari referensi. Tampilkan “Sering dipinjam” hanya jika didukung data dan tidak sekadar mengulang rak pertama.
6. Di lebar 1366 × 768, targetkan pencarian, buku paling mendesak dan awal rak terbaru terlihat tanpa scroll. Gunakan kontainer sekitar 1160–1200 px dan ritme jarak konsisten. Jangan mengisi ruang dengan kartu statistik. Pada HP, satu kolom dengan rak horizontal yang dapat dijelajahi lewat sentuhan dan keyboard.
7. Avatar → nama dan peran, Profil, Keamanan, preferensi tampilan jika tersedia, Ganti ruang kerja bila sah, dan Keluar melalui POST. Uji Escape dan pengembalian fokus. Jangan letakkan Keluar di navbar.

## 5. Dashboard internal | Sidebar resmi shadcn/ui

Periksa components.json, package manager, alias dan sidebar yang sudah ada. Gunakan kembali SidebarProvider, Sidebar, SidebarHeader, SidebarContent, SidebarGroup, SidebarMenu, SidebarFooter, SidebarInset dan SidebarTrigger dari shadcn/ui sesuai versi lokal. Tidak perlu menimpa layout starter atau menyalin kode Next.js. Gunakan Link Inertia dan rute Laravel yang benar.

Sidebar dapat dilipat menjadi ikon dengan tooltip di desktop. Di HP gunakan drawer, tutup setelah navigasi dan dukung Escape. Tandai rute aktif, tampilkan breadcrumb singkat, serta tempatkan menu akun di footer sidebar. Pakai satu layout internal dengan navigasi berbasis izin server.

- **Petugas.** Buka ke meja sirkulasi dengan pencarian anggota atau buku, akses pinjam/kembali dan daftar transaksi yang perlu ditindaklanjuti. Kelompokkan menu menjadi Sirkulasi (Pinjam, Kembali, Antrean, Denda), Data (Anggota, Impor BAAK, Koleksi), dan Laporan. Tampilkan hanya aksi tersedia dan diizinkan.
- **Pimpinan.** Buka ke ringkasan periode. Utamakan filter waktu, tren peminjaman, keterlambatan, denda yang benar-benar diterima dan judul populer. Sidebar memuat Ringkasan, Analitik koleksi dan Laporan jika tersedia. Ekspor mengikuti filter dan hak akses. Tanpa tombol mutasi, impor atau data pribadi anggota yang tidak diperlukan.

## 6. Referensi visual pilihan

Gunakan komposisi, proporsi dan interaksinya sebagai inspirasi. Jangan menyalin identitas, ilustrasi atau data. Jika gambar eksternal tidak dimuat, buka tautan sumber atau lanjutkan berdasarkan arahan teks.

### Beranda | Pencarian dan tenggat

[University Online Library Dashboard · OIga Sh](https://dribbble.com/shots/16821277-University-online-library-dashboard) — pelajari susunan pencarian, sampul dan informasi pengembalian.

![Beranda perpustakaan kampus](https://cdn.dribbble.com/users/2761292/screenshots/16821277/media/d5e7d038b39f6797098940d2f923147e.jpg)

[Dartmouth Libraries](https://www.library.dartmouth.edu/news/dartmouth-libraries-search-upgrade-and-homepage-refresh) — contoh kampus sungguhan yang menempatkan pencarian sebagai tindakan utama.

![Pencarian Dartmouth Libraries](https://www.library.dartmouth.edu/sites/default/files/styles/reduced_original/public/media-images/new_look_homepage_0.png?itok=l5rhJnFQ)

### Dashboard | Sirkulasi dan pelaporan

[Library Admin Dashboard · Md. Al Amin](https://dribbble.com/shots/27004861-Library-Admin-Dashboard-UI) — pelajari sidebar dan kerapatan tabel transaksi. Dahulukan antrian kerja petugas.

![Dashboard perpustakaan](https://cdn.dribbble.com/userupload/46459093/file/d378496f6027b7a539d7608e2ed85311.png)

[Sidebar resmi shadcn/ui](https://ui.shadcn.com/blocks/sidebar) dan [Dashboard resmi shadcn/ui](https://ui.shadcn.com/blocks/dashboard) — gunakan struktur sidebar dan susunan filter, grafik dan tabel terutama untuk pimpinan. Jangan membawa metrik bisnis dari template ke SiMPus.

## 7. Uji, catat, lalu lanjutkan

- Uji role tunggal, akun multiakses sah, NIP ambigu, akun nonaktif, manipulasi role di browser, URL lintas peran, logout dan sesi lama. Jangan mengaku menguji peran nyata jika masih memakai fixture.
- Periksa lebar 360, 768, 1366 dan 1440 px. Ambil screenshot sebelum dan sesudah untuk layar yang berubah jika browser tersedia. Cek mode terang/gelap, keyboard, nama panjang, tanpa sampul, kosong, pinjaman terlambat, gagal jaringan, filter dan menu HP.
- Jalankan tes aplikasi, tipe, lint dan build yang relevan pada lingkungan aman. Jangan mengklaim pengujian visual dari hasil build saja. Koreksi masalah terukur lalu tutup revisi. Jika browser tidak tersedia, tandai pemeriksaan yang tertunda dan lanjutkan pekerjaan independen.
- Perbarui bukti dan penunjuk lokal PLAN.md. Pertahankan tugas yang sudah lulus. Ambil tugas siap berikutnya dan lanjutkan dalam sesi yang sama. Jangan menunggu persetujuan desain rutin. Saat berhenti, laporkan singkat perubahan, bukti, batasan dan ID berikutnya.
