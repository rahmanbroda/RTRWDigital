# PRODUCT REQUIREMENTS DOCUMENT (PRD)

# RT/RW Digital

**Sistem Informasi Manajemen dan Pelayanan Masyarakat Tingkat RT/RW**

| Informasi | Keterangan |
|---|---|
| Nama produk | RT/RW Digital |
| Versi | 1.5 |
| Tanggal | 26 Desember 2026 |
| Status | Baseline kebutuhan produk untuk technical design dan development |
| Pemilik produk | Ketua RW (sponsor), Sekretaris RW (product owner operasional) |
| Reviewer | Ketua RW, Sekretaris RW, Bendahara RW, perwakilan Ketua RT |
| Platform | Progressive Web App (PWA) |
| Cakupan awal | Satu RW dengan beberapa RT dalam satu instalasi |
| Frontend | Next.js App Router + TypeScript, static export |
| Backend | Laravel REST API |
| Database | MySQL 8.0+ atau MariaDB 10.6+ |
| UI | Tailwind CSS + shadcn/ui |
| Deployment | LAMP/LEMP; tidak membutuhkan Node.js runtime pada server |
| Bahasa | Bahasa Indonesia |

---

## Riwayat Dokumen

| Versi | Tanggal | Keterangan |
|---|---|---|
| 1.0 | 13 Desember 2026 | Baseline awal kebutuhan produk. |
| 1.4 | 25 Desember 2026 | Penambahan spesifikasi operasional, iuran, kas RT, lampiran surat per slot, artikel, kegiatan, ronda, aduan, SOS, DCC, BNS, landing page, installer, health check, acceptance criteria, NFR, dan deployment static export. |
| 1.5 | 26 Desember 2026 | Konsolidasi v1.4 dengan keputusan produk: akun warga hybrid (registrasi mandiri dan bantuan pengurus), satu akun utama per KK pada MVP, kas RT dan kas RW terpisah, serta MySQL sebagai database. Memperjelas arus pembayaran dan transfer kas, revisi surat, keamanan installer, enkripsi dan deteksi duplikasi identitas, batas kewenangan, serta urutan penerimaan fitur. |

## 1. Ringkasan Eksekutif

RT/RW Digital adalah aplikasi untuk membantu pengurus dan warga mengelola data kependudukan, iuran, kas RW dan kas RT, surat pengantar, artikel (pengumuman, berita, UMKM), kegiatan, penugasan ronda, notulensi, aduan warga, bantuan sosial, tombol darurat, pemeriksaan konsistensi data, serta informasi publik dalam satu sistem yang dapat diakses melalui komputer dan ponsel.

Satu instalasi melayani satu RW dengan beberapa RT. Nama wilayah, jumlah RT, pengurus, jenis iuran, jenis surat dan lampirannya, jenis kegiatan, serta jenis bantuan sosial harus dapat dikonfigurasi tanpa mengubah kode aplikasi. Desain data dan aplikasi tetap disiapkan agar dapat dikembangkan menjadi multi-RW pada masa mendatang, tetapi multi-RW/SaaS bukan ruang lingkup MVP.

Akun warga menggunakan model **hybrid**. Warga dapat mengklaim atau mendaftarkan akun secara mandiri untuk satu KK yang telah terdata, lalu diverifikasi oleh pengurus RT. Warga yang tidak dapat melakukan registrasi sendiri dapat dibantu pengurus. Pada MVP, satu KK memiliki satu akun utama; anggota keluarga dikelola melalui akun KK tersebut. Pengurus yang juga warga menggunakan akun yang sama dengan penugasan peran pengurus tambahan.

Keuangan menggunakan **kas RT dan kas RW yang terpisah**. Setiap RT memiliki buku kas sendiri yang tidak dapat diubah RT lain. Kas RW dikelola Bendahara RW. Bendahara RW dapat melihat laporan kas RT untuk rekonsiliasi tanpa hak mengubah transaksi RT. Iuran dan tagihan dikelola dari konfigurasi RW, tetapi pembayaran dicatat ke kas tempat uang benar-benar diterima. Transfer kas antar-tingkat harus memiliki pasangan transaksi yang tertaut agar tidak terjadi selisih pencatatan.

Instalasi menggunakan web installer Laravel. Frontend Next.js dibangun sebagai static export dan hasilnya disajikan oleh Apache/Nginx; Node.js tidak perlu berjalan di server produksi. Laravel menangani REST API, otorisasi, logika bisnis, installer, dokumen, pekerjaan terjadwal, antrean, dan health check.

Target rilis MVP adalah Tahap 6 selesai dan pilot satu RT berhasil. Fitur P0 merupakan inti operasional; fitur P1 tetap menjadi bagian MVP sesuai prioritas dan tahapan pada dokumen ini; P2 ditunda sampai MVP stabil.

## 2. Latar Belakang dan Masalah

### 2.1 Kondisi saat ini

- Data warga dan keluarga dicatat di buku atau Excel per RT sehingga sering tidak sinkron dengan RW.
- Iuran ditagih manual; tunggakan sulit dilacak dan rekap bulanan memakan waktu.
- Kas RW dan kas RT dicatat dalam buku terpisah dan belum memiliki mekanisme rekonsiliasi yang konsisten.
- Pengajuan surat dilakukan dengan komunikasi langsung; status tidak jelas dan lampiran dapat tertukar atau hilang.
- Pengumuman, berita, agenda, dan notulensi tersebar di grup pesan.
- Aduan lingkungan disampaikan secara lisan dan sulit dipantau sampai selesai.
- Jadwal ronda dan kerja bakti ditempel di papan pengumuman; penggantian dan kehadiran tidak terdokumentasi dengan baik.
- Usulan bantuan sosial disimpan di catatan pribadi pengurus; riwayat usulan dan keputusan kelurahan sulit ditelusuri.
- Keadaan darurat disampaikan melalui telepon atau pesan pribadi; tidak ada jalur cepat yang tercatat dan terpantau.
- Instalasi aplikasi sering memerlukan konfigurasi `.env`, database, dan migrasi melalui CLI oleh operator teknis.

### 2.2 Dampak jika tidak dibangun

- Tunggakan iuran tidak terdeteksi secara konsisten.
- Rekap kas sulit dicocokkan antara catatan RT, RW, dan uang yang benar-benar diterima.
- Pengurus menghabiskan waktu untuk rekap manual.
- Warga tidak mengetahui status surat, aduan, dan usulan bantuan.
- Data warga tidak terpusat dan kualitasnya menurun.
- Kejadian darurat dan kejadian ronda tidak terdokumentasi.
- Pemasangan aplikasi bergantung pada operator teknis.

### 2.3 Peluang

- Digitalisasi meningkatkan efisiensi administrasi dan kepercayaan warga.
- Data yang konsisten memudahkan pelaporan kepada kelurahan/desa dan pihak lain yang berwenang.
- Web installer mengurangi hambatan pemasangan bagi RW yang tidak memiliki operator CLI.
- Dashboard, histori, dan laporan membantu pengurus mengevaluasi program kerja.

## 3. Visi, Tujuan, dan Ukuran Keberhasilan

### 3.1 Visi produk

Mewujudkan tata kelola lingkungan RT/RW yang tertib administrasi, transparan, aman, partisipatif, dan berorientasi pada peningkatan kualitas pelayanan serta kesejahteraan masyarakat melalui pemanfaatan teknologi digital.

### 3.2 Misi produk

1. Mendigitalisasi administrasi dan pendataan kependudukan lingkungan.
2. Meningkatkan kecepatan, kemudahan, dan kualitas pelayanan warga.
3. Mewujudkan pengelolaan keuangan RT dan RW yang transparan, tertib, dan dapat direkonsiliasi.
4. Meningkatkan komunikasi dan partisipasi masyarakat.
5. Memperkuat keamanan, ketertiban, dan kerukunan warga.
6. Mendukung pelaksanaan program kerja serta evaluasi kinerja pengurus.

### 3.3 Tujuan bisnis dan target

| Kode | Tujuan | Baseline | Target |
|---|---|---:|---:|
| OBJ-01 | Pembayaran iuran tercatat | 0% | 100% pembayaran yang diterima tercatat |
| OBJ-02 | Transparansi kas | Belum konsisten | Rekap kas RW bulan sebelumnya diterbitkan paling lambat tanggal 7 bulan berikutnya |
| OBJ-03 | Status pengajuan surat | Belum terpusat | 100% pengajuan memiliki status dan histori |
| OBJ-04 | Jangkauan informasi | 0% terukur | Minimal 70% KK membuka/mengakses informasi dalam periode 3 bulan |
| OBJ-05 | Data kependudukan terpusat | 0 KK | 100% KK target operasional terdata sebelum penggunaan penuh |
| OBJ-06 | Kualitas data | Belum terukur | Temuan konsistensi yang belum ditinjau maksimal 5% dari data warga setelah masa pembersihan awal |
| OBJ-07 | Instalasi mandiri | Belum terukur | Minimal 90% instalasi uji dapat diselesaikan tanpa menjalankan CLI oleh pengurus/operator browser |

### 3.4 KPI operasional

| Metrik | Target | Cara ukur |
|---|---:|---|
| Waktu proses surat dari diajukan sampai siap tanda tangan | ≤ 2 hari kerja sebagai target layanan | Selisih timestamp status; tidak termasuk waktu menunggu pemohon memperbaiki lampiran |
| Deteksi tagihan belum lunas | 100% | Cocokkan daftar tunggakan dengan data uji |
| Rekonsiliasi kas | 100% cocok pada data uji | Uji transaksi kas RT, RW, dan transfer antar-kas |
| SOS tampil di dashboard pengurus terbuka | ≤ 30 detik | Uji notifikasi/polling |
| Tugas dasar pengurus RT pilot | 100% dapat diselesaikan mandiri | Uji pengguna |
| Installer di lingkungan bersih | ≤ 15 menit untuk prasyarat yang sudah tersedia | Uji instalasi bersih |
| Respons API baca umum | p95 < 500 ms pada lingkungan uji yang ditetapkan | Monitoring performa |

Target merupakan sasaran produk dan harus diukur dengan kondisi pengujian yang terdokumentasi.

## 4. Keputusan Produk dan Ruang Lingkup

### 4.1 Keputusan produk yang dikunci untuk v1.5

| Komponen | Keputusan v1.5 |
|---|---|
| Platform | PWA berbasis web responsif |
| Cakupan instalasi | Satu RW dengan beberapa RT |
| Model akun warga | Hybrid: registrasi mandiri atau dibantu pengurus |
| Kepemilikan akun warga | Satu akun utama per KK pada MVP; anggota keluarga dikelola dari akun KK |
| Verifikasi | Pengurus RT memverifikasi klaim akun; RW dapat melakukan pemeriksaan/eskalasi sesuai kebijakan |
| Keuangan | Kas RW dan kas RT terpisah, dengan alur transfer tertaut dan rekonsiliasi |
| Iuran | Jenis dan tagihan dikonfigurasi di tingkat RW; pembayaran dicatat ke buku kas tempat dana diterima |
| Database | MySQL 8.0+; MariaDB 10.6+ dapat didukung sebagai kompatibilitas deployment |
| Frontend | Next.js App Router + TypeScript, static export |
| Backend | Laravel REST API |
| Deployment | LAMP/LEMP, tanpa Node.js runtime di server |
| Instalasi | Web installer Laravel sebagai cara utama; CLI hanya untuk pemeliharaan/kasus khusus |
| Bahasa | Bahasa Indonesia |
| Offline | Tidak ada transaksi offline pada MVP; koneksi diperlukan untuk semua aksi data |
| Integrasi WhatsApp dan payment gateway | Ditunda ke fase berikutnya |

### 4.2 Model akun hybrid

1. Sebelum registrasi mandiri digunakan secara luas, pengurus memasukkan atau mengimpor data KK dan anggota keluarga.
2. Warga dapat membuat akun dengan mengisi nomor KK, identitas kepala KK atau data pencocokan yang ditentukan, nomor HP, dan kata sandi.
3. Sistem mencocokkan klaim dengan data KK yang sudah terdaftar. Data identitas sensitif tidak ditampilkan penuh.
4. Klaim akun berstatus menunggu verifikasi sampai Ketua/Sekretaris RT yang berwenang menyetujuinya.
5. Jika KK belum tersedia, warga mengirim permohonan pendataan/registrasi baru; akun tetap terbatas sampai data diverifikasi dan dibuat oleh pengurus.
6. Pengurus dapat membuat akun secara dibantu untuk KK yang tidak memiliki kemampuan/perangkat untuk registrasi mandiri. Kata sandi awal dibuat secara aman dan wajib diganti pada login pertama.
7. Pada MVP hanya ada satu akun utama per KK. Tidak ada akun login terpisah bagi setiap anggota keluarga. Perluasan akun anggota keluarga dapat menjadi fase berikutnya.
8. Pengurus yang juga warga menggunakan satu akun dengan relasi peran tambahan; tidak membuat akun ganda untuk identitas yang sama.
9. OTP tidak termasuk MVP. Verifikasi nomor HP dilakukan sesuai kemampuan layanan yang tersedia; persetujuan keanggotaan tetap dilakukan pengurus. Jangan menyebut nomor HP telah diverifikasi OTP jika OTP tidak diimplementasikan.

### 4.3 Model keuangan terpisah

1. Kas RW dan masing-masing Kas RT merupakan buku kas yang terpisah.
2. Setiap RT hanya dapat mengelola buku kas RT-nya sendiri sesuai hak akses.
3. Bendahara RW mengelola kas RW dan hanya memiliki akses baca/rekonsiliasi ke buku kas RT.
4. Ketua RW dapat melihat laporan kas RW dan laporan ringkasan kas RT sesuai kewenangan, tetapi perubahan transaksi kas RT dilakukan oleh pengurus RT yang berwenang.
5. Jenis iuran, besaran, periode, target KK, dan aturan tagihan dikonfigurasi di tingkat RW.
6. Setiap pembayaran dialokasikan ke tagihan KK. Pembayaran juga harus ditautkan ke akun kas yang benar-benar menerima uang: Kas RT atau Kas RW.
7. Pembayaran tunai yang diterima penagih/bendahara RT dicatat sebagai penerimaan Kas RT. Transfer langsung ke rekening RW dicatat sebagai penerimaan Kas RW setelah bukti diverifikasi oleh petugas yang berwenang.
8. Setoran dari Kas RT ke Kas RW atau sebaliknya dilakukan melalui fitur transfer antar-kas yang menghasilkan transaksi pasangan tertaut. Dilarang mencatat sisi keluar dan sisi masuk sebagai dua transaksi pemasukan/pengeluaran biasa yang tidak saling merujuk.
9. Transfer yang dikirim tetapi belum diterima dicatat sebagai dana dalam perjalanan dan ditampilkan pada daftar rekonsiliasi; saldo tersedia tiap kas tidak boleh menganggap transfer sudah diterima oleh kas tujuan.
10. Rekap kas RT tidak ditampilkan pada landing page publik pada MVP. Landing page hanya menampilkan rekap Kas RW yang diterbitkan dan telah disamarkan.
11. Penutupan periode kas dilakukan terpisah untuk masing-masing kas. Koreksi setelah penutupan menggunakan transaksi penyesuaian/pembalik dengan alasan dan audit log.

### 4.4 Termasuk ruang lingkup MVP

- Web installer, compatibility check, konfigurasi awal, pembuatan akun Ketua RW, profil RW, migrasi, penguncian installer, health check.
- Autentikasi, akun, peran, pengurus, dan hak akses.
- Data RT, rumah, KK, warga, dan peristiwa warga.
- Registrasi mandiri akun KK dan jalur bantuan pengurus.
- Iuran rutin, iuran insidental, tagihan, pembayaran tunai/transfer, verifikasi, cicilan, alokasi pembayaran, kredit KK.
- Kas RW dan kas RT, transaksi, transfer antar-kas tertaut, rekap dan rekonsiliasi.
- Pengajuan dan pencetakan surat, lampiran ganda per jenis surat, revisi dan histori.
- Artikel pengumuman, berita, dan UMKM.
- Landing page publik dengan profil, artikel, agenda publik, dan rekap Kas RW.
- Kegiatan, RSVP, kehadiran, dokumentasi, notulensi dan tindak lanjut.
- Jadwal ronda manual, penggantian jadwal dan log kejadian.
- Aduan warga.
- SOS.
- DCC (Data Consistency Check / pemeriksaan konsistensi data).
- BNS (Bantuan Sosial): usulan dan pencatatan hasil keputusan kelurahan/desa.

### 4.5 Fase berikutnya (P2/future)

- WhatsApp Business API.
- Payment gateway (QRIS/VA) dan rekonsiliasi otomatis.
- OTP.
- Satu instalasi untuk banyak RW (SaaS).
- Integrasi DTKS atau sistem kelurahan/desa.
- Inventaris dan peminjaman aset (P2).
- Pendataan pendatang dan buku tamu (P2).
- Akun login individual untuk anggota keluarga selain akun utama KK.
- Penugasan umum selain ronda apabila kebutuhan dikonfirmasi.

### 4.6 Di luar lingkup MVP

- Penetapan penerima bansos oleh aplikasi atau pengurus RT/RW; keputusan tetap milik kelurahan/desa/instansi berwenang.
- Penyaluran dana bansos otomatis.
- Panggilan otomatis ke 110/119 melalui SOS.
- Pelacakan GPS real-time dan integrasi CCTV.
- Jadwal ronda otomatis.
- Data medis posyandu (berat balita, imunisasi, ibu hamil); sistem hanya mengelola jadwal, kehadiran, dan dokumentasi kegiatan nonmedis.
- Direktori UMKM terpisah, kontak usaha, kategori usaha, dan galeri khusus.
- Persetujuan khusus artikel UMKM; artikel UMKM mengikuti alur editorial artikel biasa.
- Node.js runtime untuk Next.js SSR/ISR/Server Actions/Middleware di server produksi.
- Akses installer setelah instalasi terkunci.

## 5. Persona dan User Journey

### 5.1 Persona

| Persona | Kebutuhan dan karakteristik |
|---|---|
| Ketua RT | Membutuhkan tombol besar, teks jelas, alur pendek, data warga dan tunggakan yang mudah ditemukan. |
| Warga/keluarga | Menggunakan ponsel; ingin melihat tagihan, mengirim bukti transfer, mengajukan surat, membaca agenda, dan mengirim aduan. |
| Bendahara RW | Membutuhkan laporan Kas RW, rekonsiliasi transfer dan ringkasan Kas RT, serta ekspor laporan. |
| Sekretaris RT | Menginput warga, mengelola surat, artikel, jadwal ronda, dan notulensi. |
| Ketua RW | Memantau seluruh RW, mengelola pengurus, mengesahkan surat, menerbitkan artikel, dan mencatat hasil keputusan bansos. |
| Pengelola teknis | Menyiapkan LAMP/LEMP, menjalankan installer, backup, upgrade, dan health check tanpa Node.js runtime. |

### 5.2 Journey utama

| Journey | Pelaku | Ringkasan |
|---|---|---|
| Instalasi | Pengelola teknis, Ketua RW | Buka installer → compatibility check → konfigurasi → uji DB → migrasi → akun Ketua RW → profil RW → lock installer |
| Persiapan data | Ketua RW, Sekretaris RW/RT | Isi RT, pengurus, iuran, surat dan slot lampiran, kegiatan, bansos; impor KK/warga |
| Registrasi mandiri | Warga, pengurus RT | Warga klaim KK → verifikasi RT → akun aktif |
| Registrasi dibantu | Warga, pengurus RT | Pengurus membuat akun KK → memberikan kredensial awal secara aman → warga mengganti kata sandi |
| Bayar iuran tunai | Warga, Bendahara RT | Warga membayar ke RT → pembayaran dicatat dan dialokasikan → Kas RT bertambah |
| Bayar iuran transfer | Warga, Bendahara RT/RW | Warga transfer ke rekening tujuan → unggah bukti → verifikasi → alokasi tagihan → kas tujuan bertambah |
| Setor Kas RT ke RW | Bendahara RT, Bendahara RW | Buat transfer → kirim → konfirmasi penerimaan → transaksi pasangan tertaut → rekonsiliasi |
| Ajukan surat | Warga, RT, RW | Ajukan dengan lampiran per slot → persetujuan RT → RW → siap tanda tangan → cetak → tanda tangan basah → selesai |
| Artikel | Pengurus | Buat artikel tipe pengumuman/berita/UMKM → terbitkan sesuai visibilitas |
| Kegiatan | Pengurus, warga | Buat kegiatan → RSVP → hadir → dokumentasi → tindak lanjut |
| Ronda | Pengurus RT, warga | Susun jadwal → warga melihat → ajukan penggantian → keputusan RT → log kejadian |
| Aduan | Warga, RT, RW | Kirim aduan → RT menangani/teruskan → RW menanggapi/menutup bila perlu |
| Bansos | RT, RW, kelurahan | Tandai calon → usulkan → RW verifikasi/teruskan → kelurahan putuskan di luar sistem → RW catat hasil |
| Darurat | Warga, pengurus | Tekan SOS → pengurus RT/RW menerima peringatan → tangani → selesai |
| Peristiwa warga | Pengurus RT | Catat kelahiran/kematian/pindah → status diperbarui → aturan tagihan diterapkan |

## 6. Peran, Hak Akses, dan Batas Kewenangan

### 6.1 Peran aplikasi

| Peran | Tanggung jawab |
|---|---|
| Pengelola teknis (di luar aplikasi) | Menyiapkan server, menjalankan installer, pemeliharaan, backup, upgrade, dan troubleshooting. Tidak otomatis memiliki akses data warga. |
| Ketua RW | Admin sistem operasional; mengatur profil wilayah, pengurus, hak akses, konfigurasi, persetujuan surat, artikel, bansos, dan pengawasan. |
| Sekretaris RW | Mengelola data warga, surat, artikel, agenda, notulensi, konfigurasi jenis surat/lampiran, dan pencatatan hasil keputusan bansos. |
| Bendahara RW | Mengelola jenis iuran, tagihan tingkat RW, Kas RW, laporan, transfer masuk/keluar RW, dan rekonsiliasi baca-saja Kas RT. |
| Ketua RT | Mengelola/menyetujui data RT-nya, verifikasi akun KK, persetujuan surat, aduan, usulan bansos, dan penugasan ronda RT-nya. |
| Sekretaris RT | Input warga, proses surat, artikel RT, kegiatan, ronda, notulensi, dan tindak lanjut RT. |
| Bendahara RT | Menagih/menandai pembayaran warga RT-nya, mengelola Kas RT, mengirim/konfirmasi transfer sesuai kewenangan. |
| Warga (akun KK) | Mengelola profil dan anggota KK sendiri, tagihan, pembayaran, surat, artikel publik, agenda, penggantian ronda, aduan, SOS, dan status bansos KK sendiri. |
| Publik | Melihat landing page, artikel publik, agenda publik, profil pengurus yang dipublikasikan, dan rekap Kas RW yang telah diterbitkan. |

Satu pengguna dapat memiliki lebih dari satu penugasan peran. Pengurus yang juga warga menggunakan satu akun yang terhubung ke KK dan memperoleh peran pengurus tambahan.

### 6.2 Aturan akses inti

1. Pengurus RT hanya melihat dan mengubah data warga RT-nya, kecuali ringkasan yang secara eksplisit dibuka untuk RW.
2. Satu akun utama per KK pada MVP. Akun hanya dapat mengelola anggota KK yang ditautkan kepadanya.
3. Pengurus dapat memasukkan data warga/KK yang tidak memiliki ponsel.
4. Warga hanya mengubah data profil yang diizinkan; perubahan NIK/KK dan data identitas inti memerlukan verifikasi pengurus.
5. Saat pergantian Ketua RW, peran admin dipindahkan dan akses pejabat lama dicabut; riwayat masa jabatan disimpan.
6. Aduan dimiliki RT asal pelapor; RW dapat melihat, menanggapi, dan menutup sesuai kewenangan.
7. Bansos: RT menandai dan mengusulkan; RW memverifikasi dan meneruskan; kelurahan/desa menetapkan; RW hanya mencatat hasil keputusan. Tidak ada aksi menetapkan penerima oleh RT/RW.
8. Kas RT terisolasi per RT. Bendahara RW hanya melihat untuk rekonsiliasi dan tidak dapat mengubah transaksi RT.
9. SOS hanya dapat dilihat pelapor, pengurus RT terkait, dan pengurus RW; tidak tampil publik.
10. Data bansos dan atribut kelayakan dibatasi ketat dan tidak tampil pada landing page.
11. Lampiran surat berada di private storage. Akses hanya untuk pemohon dan pengurus RT/RW yang berwenang. Berkas revisi lama tetap disimpan untuk audit.
12. Semua surat melewati RT lalu RW. Surat yang ditolak RT tidak diteruskan ke RW. Surat yang ditolak RW dikembalikan ke warga untuk revisi atau ditutup sesuai keputusan pemeriksa.
13. Artikel dibuat pengurus. Warga hanya melihat artikel sesuai visibilitasnya.
14. Kegiatan dan ronda adalah entitas berbeda meskipun ditampilkan bersama dalam satu halaman Agenda & Ronda.
15. Installer hanya aktif sebelum instalasi selesai; setelah terkunci, endpoint harus menolak seluruh akses instalasi.
16. Otorisasi ditegakkan di Laravel pada setiap endpoint. Proteksi route/menu di frontend hanya lapisan UX tambahan.

### 6.3 Matriks hak akses ringkas

Keterangan: L = lihat, B = buat, U = ubah, H = hapus/arsip (hanya bila aman), S = setujui/tolak, V = verifikasi. "RT sendiri" berarti data RT tempat penugasan melekat. Semua aksi sensitif tetap dibatasi oleh policy backend.

| Resource | Ketua RW | Sekretaris RW | Bendahara RW | Ketua RT | Sekretaris RT | Bendahara RT | Warga |
|---|---|---|---|---|---|---|---|
| Profil RW/RT | L/U | L | L | L | L | L | L (ringkas) |
| Akun pengurus | B/U/H | — | — | — | — | — | — |
| Akun KK | L/B/U | L/B/U | — | L/B/U (RT sendiri) | L/B/U (RT sendiri) | — | U (akun/KK sendiri) |
| Data KK/warga | L | L/B/U | — | L/B/U (RT sendiri) | L/B/U (RT sendiri) | L (RT sendiri) | L/U terbatas (KK sendiri) |
| Peristiwa warga | L | L/B/U | L terbatas | L/B/U (RT sendiri) | L/B/U (RT sendiri) | L terbatas | — |
| Jenis iuran dan tagihan | L/B/U | L | L/B/U | L | L (RT sendiri) | L (RT sendiri) | L (KK sendiri) |
| Pembayaran iuran | L | — | L | L (RT sendiri) | — | L/B/U/V (RT sendiri) | B (KK sendiri) |
| Kas RW | L | — | L/B/U | — | — | — | — |
| Kas RT | L (rekonsiliasi) | — | L (rekonsiliasi saja) | L (RT sendiri) | L (RT sendiri) | L/B/U (RT sendiri) | — |
| Transfer antarkas | L/S sesuai otorisasi | — | B/U/S sisi RW | S sisi RT | B sesuai penugasan | B/U/S sisi RT | — |
| Rekap kas diterbitkan | L/B/U/S | L | L/B/U/S | L | — | L | L (publik) |
| Jenis surat/template/slot | L/B/U/H | L/B/U/H | — | L | L | — | — |
| Permohonan surat | L/S | L/B/U/S | — | L/S (RT sendiri) | L/B/U/S (RT sendiri) | — | L/B (sendiri) |
| Lampiran surat | L | L | — | L (RT sendiri) | L/B/U sesuai status | — | L/B/U sendiri saat Diajukan |
| Artikel | L/B/U/H | L/B/U/H | L | L/B/U (RT sendiri) | L/B/U (RT sendiri) | L terbatas | L sesuai visibilitas |
| Kegiatan | L/B/U/H | L/B/U/H | L | L/B/U (RT sendiri) | L/B/U (RT sendiri) | L | L/RSVP |
| Ronda/penugasan | L | L | — | L/B/U (RT sendiri) | L/B/U (RT sendiri) | L | L, ajukan penggantian |
| Aduan | L/U/S | L/U/S | — | L/U/S (RT sendiri) | L/U/S (RT sendiri) | — | B/L milik sendiri |
| SOS | L/U | L/U | — | L/U (RT sendiri) | L/U (RT sendiri) | — | B/L milik sendiri |
| DCC | L | L/U | L terbatas | L/U (RT sendiri) | L/U (RT sendiri) | L terbatas | — |
| Bansos | L/B/U/S | L/B/U/S | L terbatas | L/B/U (RT sendiri) | L/B/U (RT sendiri) | — | L status KK sendiri |
| Inventaris (P2) | L/B/U/H | L/B/U | L | L/B/U (RT sendiri) | L/B/U (RT sendiri) | L | L/B pengajuan pinjam |
| Status sistem | L | — | — | — | — | — | — |
| Audit log | L | L terbatas | L keuangan | — | — | — | — |

## 7. Kebutuhan Fungsional

Prioritas: **P0** wajib untuk rilis inti; **P1** bagian MVP dan diselesaikan dalam tahapan sebelum pilot final; **P2** ditunda setelah MVP stabil.

### 7.1 Akun dan autentikasi (AUT)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| AUT-01 | Login menggunakan nomor HP atau username dan kata sandi | P0 |
| AUT-02 | Registrasi mandiri untuk mengklaim satu KK yang telah terdata; status menunggu verifikasi RT | P0 |
| AUT-03 | Pengurus dapat membuat akun KK untuk warga yang dibantu; kata sandi awal acak ditampilkan satu kali dan wajib diganti | P0 |
| AUT-04 | Wajib mengganti kata sandi pada login pertama untuk akun yang dibuat pengurus | P0 |
| AUT-05 | Satu akun utama terhubung ke satu KK; satu pengguna dapat memiliki penugasan peran pengurus tambahan | P0 |
| AUT-06 | Pengurus dapat mereset kata sandi akun KK dengan proses tercatat | P0 |
| AUT-07 | Serah terima peran pengurus dengan riwayat masa jabatan | P1 |
| AUT-08 | OTP dan verifikasi nomor melalui SMS/WA | P2 |

Aturan:
- Registrasi mandiri tidak mengaktifkan akun sebelum diverifikasi RT.
- Satu KK tidak boleh diklaim oleh dua akun utama aktif.
- Jika data KK belum tersedia, registrasi menjadi permohonan pendataan baru.
- Login gagal dibatasi maksimal 5 percobaan per 15 menit per akun (ditambah kontrol berbasis IP bila sesuai).
- Akun yang dicurigai diambil alih dapat dibekukan sementara oleh pengurus berwenang.

Acceptance criteria:
- AUT-01: Akun aktif dengan kredensial benar masuk ke dashboard sesuai peran; lima kegagalan dalam 15 menit memicu penolakan sementara.
- AUT-02: Warga mengisi data pencocokan KK yang benar; permohonan klaim tersimpan sebagai menunggu verifikasi dan belum dapat mengakses data privat KK.
- AUT-03: Pengurus RT membuat akun KK untuk warga; kredensial awal dibuat acak, ditampilkan sekali, dan tidak disimpan sebagai teks biasa.
- AUT-04: Akun baru yang dibuat pengurus diwajibkan mengganti kata sandi sebelum mengakses fitur lain.
- AUT-05: Sistem menolak akun utama kedua untuk KK yang sama; penugasan pengurus dapat ditambahkan ke akun warga yang sama.
- AUT-07: Pergantian pengurus mencabut akses masa jabatan lama dan menyimpan histori.

### 7.2 Data wilayah, rumah, KK, dan warga (WRG)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| WRG-01 | Kelola RW, RT, rumah, KK, dan anggota keluarga | P0 |
| WRG-02 | Status warga: tetap, kontrak/sewa, penduduk sementara, pindah, meninggal | P0 |
| WRG-03 | Pencarian dan filter berdasarkan RT, status, dan KK | P0 |
| WRG-04 | Impor data warga dari Excel/CSV dengan pratinjau dan validasi per baris | P0 |
| WRG-05 | Ekspor data warga sesuai kewenangan | P1 |
| WRG-06 | Catat kelahiran: anggota baru, tanggal, hubungan, dan dokumen | P1 |
| WRG-07 | Catat kematian: tanggal, dokumen, perubahan status, dampak tagihan | P1 |
| WRG-08 | Catat pindah masuk/keluar: tanggal, alamat asal/tujuan, dokumen | P1 |
| WRG-09 | Pendataan pendatang | P2 |
| WRG-10 | Buku tamu menginap | P2 |

Aturan dampak peristiwa:
- Kematian dan pindah keluar: tagihan periode berjalan tetap berlaku; tagihan periode berikutnya dihentikan untuk KK sesuai aturan yang ditentukan. Jika satu anggota meninggal tetapi KK masih aktif, tagihan KK tidak otomatis dihentikan.
- Jika kepala KK meninggal/pindah, pengurus harus menetapkan kepala KK pengganti sebelum perubahan memengaruhi kepemilikan akun.
- Kelahiran menambah anggota keluarga; tidak membuat tagihan baru terpisah sebelum periode berikutnya.
- Mutasi tidak menghapus histori warga atau pembayaran.

Acceptance criteria:
- WRG-01: KK baru tersimpan dan muncul hanya pada RT yang tepat.
- WRG-02: Status pindah/meninggal mengubah daftar aktif sesuai aturan dan semua perubahan tercatat.
- WRG-03: Filter RT dan status hanya menampilkan data yang sesuai.
- WRG-04: Sistem menampilkan pratinjau, menolak baris invalid dengan alasan, dan menyimpan baris valid tanpa menggandakan identitas.
- WRG-07: Peristiwa kematian tercatat; tagihan periode berjalan mengikuti aturan, dan periode berikutnya dihentikan hanya jika KK tidak lagi aktif.

### 7.3 Iuran dan tagihan (IUR)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| IUR-01 | Atur jenis iuran, nominal, periode, target KK/RT, dan akun penerimaan yang tersedia | P0 |
| IUR-02 | Buat tagihan otomatis per KK dan periode | P0 |
| IUR-03 | Catat pembayaran tunai atau transfer; status belum bayar, sebagian, lunas, menunggu verifikasi | P0 |
| IUR-04 | Warga mengunggah bukti transfer untuk diverifikasi bendahara RT/RW sesuai rekening tujuan | P0 |
| IUR-05 | Riwayat pembayaran per KK dan daftar tunggakan per RT | P0 |
| IUR-06 | Koreksi pembayaran wajib memiliki alasan dan audit log | P0 |
| IUR-07 | Satu tagihan dapat dicicil sampai lunas | P0 |
| IUR-08 | Satu pembayaran dapat melunasi beberapa tagihan sesuai urutan jatuh tempo, termasuk pembayaran di muka | P0 |
| IUR-09 | Iuran insidental: sekali jalan, target nominal opsional, batas waktu | P1 |
| IUR-10 | Setiap pembayaran terhubung ke kas penerima aktual (Kas RT atau Kas RW) | P0 |
| IUR-11 | Laporan iuran gabungan tingkat RW dan rincian per RT | P0 |

Aturan:
1. Jenis iuran dan pembuatan tagihan dikelola pada tingkat RW.
2. Penagihan dapat dilakukan oleh Bendahara RT.
3. Pembayaran tunai yang diterima RT masuk ke Kas RT. Transfer langsung ke rekening RW masuk ke Kas RW setelah diverifikasi.
4. Bukti transfer yang belum diverifikasi tidak mengubah status lunas dan tidak menambah saldo kas.
5. Pembayaran dialokasikan ke tunggakan terlama terlebih dahulu.
6. Pembayaran di muka dapat mencakup maksimal 3 bulan ke depan. Tagihan mendatang dibuat bila diperlukan dan kelebihan di luar alokasi menjadi saldo kredit KK.
7. Saldo kredit dapat ditelusuri ke pembayaran asal. Refund hanya dilakukan manual dengan otorisasi Bendahara RW, alasan, dan audit log; kas sumber refund harus jelas.
8. Iuran insidental tidak mengikuti periode bulanan dan ditargetkan ke KK tertentu atau kelompok sasaran.
9. Pembayaran dan alokasinya tidak boleh dihapus langsung setelah diposting; koreksi memakai pembalikan dan alokasi ulang yang tercatat.

Acceptance criteria:
- IUR-02: Saat periode aktif dimulai, sistem membuat satu tagihan per KK yang memenuhi kriteria.
- IUR-03: Tagihan Rp50.000 dibayar Rp30.000 menghasilkan status sebagian dan sisa Rp20.000.
- IUR-07: Pembayaran sisa Rp20.000 membuat tagihan lunas dan kedua alokasi tercatat.
- IUR-08: Tunggakan Januari dan Februari masing-masing Rp50.000; pembayaran Rp150.000 melunasi Januari, Februari, Maret jika tagihan/aturan pembayaran di muka mengizinkan, dan sisa menjadi kredit bila melebihi batas.
- IUR-04: Bukti transfer berstatus menunggu verifikasi; setelah disetujui, tagihan dialokasikan dan buku kas penerima bertambah.
- IUR-10: Pembayaran tunai yang diterima RT menambah Kas RT; transfer langsung ke rekening RW menambah Kas RW setelah verifikasi.
- IUR-06: Koreksi mengubah status/alokasi melalui transaksi koreksi dan audit log, bukan menghapus histori.

### 7.4 Kas RW dan Kas RT (KAS)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| KAS-01 | Kas RW dan setiap Kas RT memiliki buku kas dan saldo terpisah | P0 |
| KAS-02 | Catat pemasukan dan pengeluaran dengan kategori yang dapat diatur per kas | P0 |
| KAS-03 | Pembayaran iuran yang sudah diverifikasi otomatis menghasilkan catatan kas pada kas penerima | P0 |
| KAS-04 | Lampirkan bukti/nota | P1 |
| KAS-05 | Rekap bulanan per kategori dan ekspor PDF/Excel | P0 |
| KAS-06 | Kas RT terisolasi antar-RT | P0 |
| KAS-07 | Bendahara RW dapat melihat kas RT untuk rekonsiliasi tanpa mengubah transaksi RT | P0 |
| KAS-08 | Transfer antar-kas menghasilkan transaksi pasangan tertaut dan status dana dalam perjalanan | P0 |
| KAS-09 | Penutupan periode kas dan koreksi setelah penutupan | P1 |
| KAS-10 | Rekap Kas RW yang dipublikasikan ke landing page tanpa data pribadi | P0 |

Contoh kategori Kas RW: iuran langsung ke RW, setoran RT, CSR, hibah, bantuan pemerintah, sumbangan, operasional RW, kegiatan, bantuan ke RT. Contoh kategori Kas RT: penerimaan iuran warga, sumbangan RT, keamanan, kebersihan, kegiatan RT, dan operasional RT. Kategori dapat dikonfigurasi.

Aturan transfer antar-kas:
- Transfer dibuat oleh pemegang kas sumber.
- Transfer memiliki nomor unik, kas sumber, kas tujuan, nominal, tanggal, bukti, pembuat, dan status.
- Saat ditandai dikirim, kas sumber berkurang dan nilai muncul sebagai dana dalam perjalanan.
- Kas tujuan bertambah hanya setelah penerima mengonfirmasi penerimaan.
- Sistem membuat pasangan entri yang memiliki `transfer_id` yang sama.
- Jika transfer ditolak atau dibatalkan setelah dikirim, penyelesaian dan pembalikan dicatat; tidak boleh menghapus transaksi asal.
- Transfer tidak boleh dihitung sebagai pemasukan/pengeluaran eksternal pada laporan gabungan RW.

Aturan akses:
- Bendahara RT mengelola buku kas RT-nya sendiri.
- Bendahara RW mengelola Kas RW.
- Bendahara RW dan Ketua RW dapat melihat rekap Kas RT untuk rekonsiliasi sesuai kewenangan; tidak dapat mengubah entri RT.
- Rekap kas RT tidak ditampilkan pada landing page MVP.

Acceptance criteria:
- KAS-01: Sistem menampilkan saldo dan transaksi terpisah untuk Kas RW dan masing-masing Kas RT.
- KAS-06: Bendahara RT 2 tidak dapat melihat atau mengubah entri RT 3.
- KAS-07: Bendahara RW dapat melihat rekap Kas RT tetapi tidak mempunyai aksi edit/delete.
- KAS-08: Transfer Rp500.000 dari Kas RT ke Kas RW mengurangi saldo RT saat dikirim, tercatat sebagai dana dalam perjalanan, dan menambah saldo RW setelah diterima; laporan gabungan tidak menggandakan nilai transfer.
- KAS-03: Pembayaran iuran yang diverifikasi menambah buku kas yang menerima uang tepat satu kali.
- KAS-10: Rekap publik hanya memuat nominal agregat per kategori, total, dan saldo Kas RW.

### 7.5 Administrasi surat (SRT)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| SRT-01 | Kelola jenis surat, template, format nomor, dan daftar slot lampiran | P0 |
| SRT-02 | Warga atau pengurus mengajukan surat; lampiran diunggah per slot | P0 |
| SRT-03 | Semua surat melewati pemeriksaan RT lalu RW | P0 |
| SRT-04 | Cetak PDF untuk tanda tangan basah RT dan RW | P0 |
| SRT-05 | Catat penyelesaian setelah surat ditandatangani | P0 |
| SRT-06 | Warga melihat status, alasan penolakan, dan surat final miliknya | P0 |
| SRT-07 | Arsip, pencarian, filter, dan histori surat | P0 |
| SRT-08 | Pengajuan ulang mempertahankan berkas lama; hanya slot yang perlu diperbaiki diunggah ulang | P1 |

Jenis surat awal dapat mencakup Surat Pengantar SKCK, Domisili, Usaha, Tidak Mampu, Kelahiran, Kematian, dan lainnya sesuai konfigurasi RW. Daftar final tidak hard-coded.

Definisi slot lampiran:
- Satu slot = satu berkas aktif per revisi.
- Setiap slot memiliki label, wajib/opsional, tipe berkas, batas ukuran, dan urutan.
- KTP dan KK merupakan slot berbeda.
- Tombol Kirim nonaktif jika slot wajib belum lengkap.
- Validasi file dilakukan di frontend untuk UX dan wajib diulang di backend.
- Lampiran dapat diubah warga saat status masih Diajukan; setelah pemeriksaan RT dimulai, lampiran terkunci kecuali slot dikembalikan untuk revisi.
- Berkas lama dari revisi sebelumnya disimpan dan tidak ditimpa.

Identitas permohonan dan nomor surat:
- `request_id` adalah identitas permanen permohonan dan tidak berubah saat revisi.
- `revision_number` adalah urutan revisi permohonan.
- Nomor pengajuan internal dapat diberikan saat permohonan dibuat.
- Nomor surat resmi hanya dialokasikan ketika status Siap Tanda Tangan, setelah persetujuan RT dan RW.
- Revisi tidak membuat nomor surat resmi baru sebelum dokumen siap ditandatangani.
- Nomor final memiliki format yang dapat dikonfigurasi per jenis surat; nomor urut direset setiap tahun sesuai kebijakan RW.

Alur status:
`Diajukan` → `Disetujui RT` → `Disetujui RW / Siap Tanda Tangan` → `Dicetak` → `Ditandatangani` → `Selesai`.
Status alternatif: `Perlu Perbaikan`, `Ditolak RT`, `Ditolak RW`, `Dibatalkan`.
Surat yang ditolak RT tidak diteruskan ke RW. Surat yang ditolak RW dikembalikan ke warga dengan alasan. Persetujuan final dicatat setelah tanda tangan basah sesuai prosedur RW.

Acceptance criteria:
- SRT-01: Jenis surat dengan slot wajib KTP dan KK serta slot opsional pas foto menampilkan konfigurasi slot tersebut dalam form.
- SRT-02: Tombol Kirim nonaktif ketika slot wajib kosong; file dengan tipe/ukuran tidak sesuai ditolak dengan pesan yang jelas.
- SRT-03: Persetujuan RT meneruskan ke RW; penolakan RT tidak diteruskan dan alasan tampil ke warga.
- SRT-04: PDF menampilkan kop, nomor surat resmi, isi, dan ruang tanda tangan RT/RW.
- SRT-05: Setelah tanda tangan dicatat, status menjadi Selesai dan surat final dapat diakses pemohon.
- SRT-08: Pengajuan ulang memiliki request_id sama, revision_number baru, mempertahankan lampiran yang valid, dan menyimpan lampiran lama.

### 7.6 Artikel, Informasi, dan Landing Page Publik (INF/PUB/UMK)

Artikel menggunakan satu entitas `articles` dengan tipe:
- `announcement` (pengumuman)
- `news` (berita)
- `umkm` (UMKM)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| INF-01 | Pengurus membuat artikel dengan judul, isi, tipe, foto utama opsional, visibilitas, status draf/terbit | P0 |
| INF-02 | Feed artikel dapat difilter Semua, Pengumuman, Berita, UMKM | P0 |
| INF-03 | Agenda kegiatan publik diambil dari modul KGT | P0 |
| INF-04 | Notulensi rapat dapat dibaca warga sesuai visibilitas yang ditetapkan | P1 |
| UMK-01 | Artikel UMKM dibuat pengurus dan tampil pada feed dengan badge UMKM | P1 |
| PUB-01 | Landing page memuat profil RW, RT, dan pengurus yang disetujui untuk publikasi | P0 |
| PUB-02 | Landing page memuat artikel publik dan agenda kegiatan publik | P0 |
| PUB-03 | Landing page menampilkan rekap Kas RW bulanan per kategori tanpa data pribadi | P0 |

Aturan:
- Artikel dibuat oleh Ketua/Sekretaris RT/RW sesuai hak akses.
- Artikel dapat memiliki visibilitas `public`, `residents`, atau `rt_specific`; `rt_specific` wajib memiliki rt_id.
- Artikel UMKM dibuat pengurus, mengikuti form artikel biasa, tanpa direktori, field kontak khusus, kategori usaha, galeri, atau approval khusus.
- Konten artikel menggunakan Markdown yang disanitasi; jangan mengeksekusi MDX/JSX bebas dari input pengurus.
- Artikel publik tampil di landing page. Artikel warga/RT tertentu hanya tampil setelah autentikasi dan pemeriksaan akses.
- Profil seksi/pengurus hanya menampilkan informasi yang disetujui untuk publikasi.
- Rekap publik hanya menampilkan nominal agregat per kategori pemasukan/pengeluaran Kas RW, total, dan saldo. Tidak memuat nama, KK, NIK, alamat, atau rincian pembayaran.
- Rekap Kas RT tidak dipublikasikan pada MVP.

Acceptance criteria:
- INF-01: Artikel RT-specific hanya terlihat oleh warga RT sasaran.
- INF-02: Filter UMKM hanya menampilkan artikel bertipe umkm.
- UMK-01: Artikel UMKM tanpa foto tetap tampil sebagai kartu yang valid dan tidak menampilkan tombol kontak/kategori/galeri khusus.
- PUB-02: Landing page menampilkan artikel dan kegiatan publik tanpa data pribadi.
- PUB-03: Rekap hanya berisi data agregat Kas RW yang sudah diterbitkan.

### 7.7 Kegiatan, Agenda, dan Notulensi (KGT)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| KGT-01 | Kelola kegiatan: judul, jenis, tanggal/waktu, lokasi, deskripsi, penyelenggara RT/RW | P0 |
| KGT-02 | Jadwal berulang untuk kegiatan rutin | P1 |
| KGT-03 | RSVP/pendaftaran peserta | P1 |
| KGT-04 | Pembagian zona/tugas dan penanggung jawab kerja bakti | P1 |
| KGT-05 | Pencatatan kehadiran manual oleh pengurus | P1 |
| KGT-06 | Dokumentasi foto dan catatan hasil | P1 |
| KGT-07 | Notulensi rapat dan daftar tindak lanjut/penanggung jawab/status | P1 |
| KGT-08 | Rekap kehadiran per warga/KK dan jenis kegiatan | P1 |

Jenis contoh: kerja bakti, posyandu, rapat, musyawarah, kegiatan sosial, dan kegiatan lain yang dapat dikonfigurasi. Data medis posyandu tidak dicatat.

Tampilan: satu halaman `Agenda & Ronda` dengan tab `Kegiatan` dan `Ronda`; entitas kegiatan dan ronda tetap terpisah. Kalender gabungan dapat menjadi tampilan tambahan.

Acceptance criteria:
- KGT-01: Kegiatan yang diterbitkan tampil pada tab Kegiatan dengan filter jenis/tanggal.
- KGT-02: Kegiatan berulang menghasilkan jadwal berikutnya melalui scheduler tanpa menggandakan jadwal.
- KGT-03: RSVP tercatat dan dapat dilihat pengurus.
- KGT-04: Pembagian zona dan penanggung jawab tampil pada detail kegiatan.
- KGT-05/06: Kehadiran dan dokumentasi dapat disimpan serta ditampilkan pada laporan kegiatan.
- KGT-07: Keputusan rapat memiliki penanggung jawab, tenggat (bila ada), dan status tindak lanjut.

### 7.8 Penugasan dan Ronda (TGS)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| TGS-01 | Susun jadwal ronda manual per periode, default per KK dan dapat dikonfigurasi per individu | P1 |
| TGS-02 | Warga melihat jadwal KK dan mengajukan penggantian dengan alasan | P1 |
| TGS-03 | Pengurus RT menyetujui/menolak penggantian; perubahan tercatat | P1 |
| TGS-04 | Log kejadian ronda dengan waktu dan pelapor | P1 |
| TGS-05 | Rekap kehadiran ronda per KK/periode | P1 |
| TGS-06 | Penugasan umum selain ronda | P2 |

Aturan:
- Jadwal ronda disusun manual, tidak otomatis.
- Penugasan default per KK; dapat diubah ke per individu.
- Ronda ditampilkan pada tab Ronda di halaman Agenda & Ronda.
- Jadwal dan log kejadian tidak ditampilkan di landing page publik.

Acceptance criteria:
- TGS-01: Jadwal untuk lima KK tersimpan dan setiap KK melihat jadwalnya sendiri.
- TGS-02: Pengajuan penggantian muncul pada daftar pengurus RT dengan alasan.
- TGS-03: Persetujuan mengganti jadwal dan menyimpan riwayat pihak yang menyetujui.
- TGS-04: Log kejadian menyimpan waktu, pelapor, deskripsi, dan lampiran opsional.

### 7.9 Aduan Warga (ADU)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| ADU-01 | Warga mengirim aduan: kategori, uraian, lokasi, foto opsional | P0 |
| ADU-02 | Aduan masuk ke RT asal dan dapat diteruskan ke RW | P0 |
| ADU-03 | Status diterima, diproses, selesai, atau ditolak dengan alasan | P0 |
| ADU-04 | Pengurus memberi tanggapan; pelapor melihat riwayat | P0 |
| ADU-05 | Rekap aduan per kategori, RT, dan status | P1 |

Aturan:
- Identitas dan isi aduan hanya dapat dilihat pelapor, pengurus RT terkait, dan pengurus RW yang berwenang.
- Aduan tidak tampil di landing page.
- Pengurus harus mencatat alasan saat menolak atau menutup aduan.

Acceptance criteria:
- ADU-02: Aduan warga RT 2 tampil di daftar RT 2; setelah diteruskan, RW melihat penanda diteruskan.
- ADU-03: Penolakan menyimpan alasan dan alasan dapat dibaca pelapor.
- ADU-04: Tanggapan baru tampil pada timeline pelapor dan pengurus yang berwenang.

### 7.10 Tombol Darurat (SOS)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| SOS-01 | Warga menekan tombol SOS dan memilih jenis: medis, keamanan, kebakaran, lainnya | P1 |
| SOS-02 | Notifikasi mendesak pada dashboard pengurus RT terkait dan RW | P1 |
| SOS-03 | Data SOS: pelapor, KK, alamat, jenis, catatan, waktu | P1 |
| SOS-04 | Pengurus mengubah status diterima → ditangani → selesai dengan catatan | P1 |
| SOS-05 | Pelapor melihat histori SOS miliknya | P1 |
| SOS-06 | Pengurus melihat SOS aktif dan riwayat per RT | P1 |

Aturan:
- SOS hanya menjangkau pengurus RT asal dan pengurus RW.
- MVP memakai notifikasi dalam aplikasi (banner + bunyi opsional) dengan polling maksimal 30 detik pada dashboard yang sedang terbuka.
- Penanda SOS aktif menetap sampai status ditangani atau selesai.
- Bunyi dapat dimatikan per pengguna, tetapi penanda visual tetap tampil.
- UI wajib menjelaskan bahwa SOS hanya menghubungi pengurus RT/RW dan bukan layanan gawat darurat resmi.
- Tampilkan akses cepat ke nomor darurat resmi sebagai informasi statis yang dikonfigurasi pengurus; aplikasi tidak mengklaim melakukan panggilan otomatis.
- SOS tidak tampil pada landing page publik.

Acceptance criteria:
- SOS-01: Permintaan tercatat dengan waktu, pelapor, jenis kejadian, dan status diterima.
- SOS-02: Dashboard pengurus yang aktif menerima penanda dalam ≤30 detik pada kondisi jaringan normal.
- SOS-04: Perubahan status dan catatan tindak lanjut tercatat.
- SOS-05: Pelapor melihat status terbaru dan riwayatnya.

### 7.11 Pemeriksaan Konsistensi Data (DCC)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| DCC-01 | Pemeriksaan otomatis harian dan dapat dipicu manual | P1 |
| DCC-02 | Jalankan aturan pemeriksaan awal | P1 |
| DCC-03 | Temuan dapat ditinjau, ditandai sudah diperiksa, dan diperbaiki sesuai hak akses | P1 |
| DCC-04 | Laporan temuan per RT/RW dan ekspor CSV | P1 |
| DCC-05 | Notifikasi kepada pengurus RT terkait jika temuan baru | P1 |

Aturan pemeriksaan awal:
1. NIK duplikat di dalam satu RW.
2. Nomor KK duplikat.
3. KK tanpa kepala keluarga.
4. Anggota keluarga tanpa KK.
5. KK tanpa rumah terdaftar.
6. Rumah tanpa KK.
7. Warga berstatus pindah/meninggal tetapi masih memiliki tagihan yang perlu ditinjau.
8. Tagihan aktif untuk KK yang tidak lagi aktif.
9. Tanggal lahir di masa depan atau lebih dari 120 tahun lalu.
10. Hubungan keluarga di luar nilai yang diizinkan.
11. Nomor HP tidak sesuai format dasar (peringatan, bukan kesalahan).
12. KK dengan akun utama ganda.

Aturan privasi dan indeks duplikasi:
- NIK/KK disimpan terenkripsi.
- Untuk pencarian kesamaan dan deteksi duplikasi, gunakan HMAC/blind index dengan secret key terpisah, bukan membandingkan ciphertext acak atau hash biasa tanpa kunci.
- Secret key tidak disimpan dalam database yang sama dengan nilai indeks dan tidak dikirim ke frontend.

Temuan bersifat peringatan, bukan pemblokiran otomatis. Temuan dapat ditandai sudah diperiksa dengan alasan. Temuan baru muncul lagi bila data terkait berubah atau aturan pemeriksaan menghasilkan kondisi baru. Pemeriksaan berjalan di antrean agar tidak mengunci tabel utama.

Acceptance criteria:
- DCC-01: Scheduler menjalankan pemeriksaan harian dan menyimpan hasil.
- DCC-02: Dua KK dengan HMAC NIK identik menghasilkan temuan duplikasi tanpa menampilkan NIK penuh.
- DCC-03: Perbaikan data menghilangkan temuan setelah pemeriksaan ulang.
- DCC-04: CSV memuat aturan, RT, referensi KK yang dimasking, deskripsi, status, dan waktu deteksi.
- DCC-05: Pengurus RT terkait menerima notifikasi temuan baru.

### 7.12 Bantuan Sosial (BNS)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| BNS-01 | Kelola jenis bantuan: nama, bentuk (uang/barang/layanan), periode, status aktif | P1 |
| BNS-02 | RT menandai warga/KK sebagai calon untuk bantuan dan periode | P1 |
| BNS-03 | Catat atribut kelayakan yang diperlukan secara terbatas | P1 |
| BNS-04 | RT mengajukan usulan calon penerima ke RW | P1 |
| BNS-05 | RW memverifikasi: teruskan, tolak dengan alasan, atau minta perbaikan | P1 |
| BNS-06 | Catat hasil keputusan kelurahan/desa: nomor/tanggal keputusan, daftar ditetapkan/tidak, lampiran | P1 |
| BNS-07 | Riwayat bantuan per KK | P1 |
| BNS-08 | Catat realisasi penyaluran sederhana | P1 |
| BNS-09 | Warga melihat status bantuan KK sendiri | P1 |
| BNS-10 | Histori perubahan status dan alasan | P1 |

Status:
- `calon`: ditandai RT, belum diusulkan.
- `diusulkan`: dikirim RT ke RW.
- `diteruskan`: RW meneruskan ke kelurahan/desa.
- `ditolak_rw`: RW menolak dengan alasan.
- `perlu_perbaikan`: RW meminta perbaikan.
- `ditetapkan_kelurahan`: tercatat menerima berdasarkan dokumen keputusan kelurahan/desa.
- `tidak_ditetapkan`: hasil keputusan menyatakan tidak ditetapkan.
- `direalisasikan`: bantuan telah dicatat disalurkan, jika relevan.

Aturan:
- Tidak ada tombol atau aksi untuk menetapkan penerima oleh RT/RW.
- Status ditetapkan/tidak ditetapkan hanya dapat diinput setelah ada referensi keputusan kelurahan/desa (nomor dan tanggal dokumen).
- Koreksi hasil keputusan hanya dapat dilakukan RW dengan alasan dan audit log.
- Data kelayakan disimpan terpisah dari data warga umum dan hanya dapat diakses peran yang berwenang.
- Warga hanya melihat status KK sendiri; daftar penerima tidak tampil untuk publik.
- Ekspor data bansos hanya untuk Ketua RW/Sekretaris RW sesuai kewenangan dan selalu tercatat.

Acceptance criteria:
- BNS-02: RT menandai KK sebagai calon dan atribut kelayakan disimpan pada tabel terpisah.
- BNS-04: Usulan berubah menjadi diusulkan dan muncul pada daftar RW.
- BNS-05: RW menolak/teruskan/minta perbaikan dengan histori.
- BNS-06: Hasil keputusan kelurahan dengan nomor/tanggal dokumen menyimpan daftar KK ditetapkan dan tidak ditetapkan.
- BNS-06 larangan: tidak ada opsi menetapkan penerima tanpa dokumen keputusan kelurahan/desa.
- BNS-09: Warga hanya dapat melihat status KK miliknya.

### 7.13 Inventaris dan Peminjaman (INV — P2)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| INV-01 | Daftar aset RT/RW: nama, jumlah, kondisi, lokasi | P2 |
| INV-02 | Warga mengajukan peminjaman; pengurus menyetujui dan menetapkan tanggal kembali | P2 |
| INV-03 | Riwayat peminjaman dan kondisi saat kembali | P2 |

### 7.14 Sistem: Installer dan Health Check (SYS)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| SYS-01 | Compatibility check: PHP, ekstensi, MySQL/MariaDB, izin tulis, upload, memori, web server | P0 |
| SYS-02 | Form konfigurasi awal `.env` melalui web, uji koneksi database dan SMTP opsional | P0 |
| SYS-03 | Pembuatan akun Ketua RW pertama | P0 |
| SYS-04 | Pengisian profil RW awal | P0 |
| SYS-05 | Menjalankan migrasi/seeder melalui mekanisme installer yang dibatasi atau menampilkan instruksi CLI | P0 |
| SYS-06 | Mengunci installer setelah selesai | P0 |
| SYS-07 | Endpoint `/api/health` | P1 |
| SYS-08 | Halaman status sistem untuk Ketua RW | P1 |
| SYS-09 | Perubahan `.env` pascainstalasi hanya melalui server, bukan browser | P1 |
| SYS-10 | Panduan upgrade tanpa mengubah data | P1 |

Persyaratan compatibility check:
- PHP ≥ 8.3.
- Ekstensi: pdo_mysql, mbstring, xml, curl, zip, gd, fileinfo, openssl, bcmath, intl.
- MySQL ≥ 8.0 atau MariaDB ≥ 10.6.
- Apache ≥ 2.4 atau Nginx ≥ 1.18 (informasi kompatibilitas).
- Izin tulis `storage/` dan `bootstrap/cache/` selama diperlukan.
- `upload_max_filesize` dan `post_max_size` ≥ 10M.
- `memory_limit` ≥ 256M.
- Uji SMTP bersifat opsional.
- Tidak memeriksa Node.js karena tidak dibutuhkan pada server produksi.

Alur installer:
1. Pengelola teknis membuka `/install` pada instalasi baru.
2. Laravel memeriksa status instalasi; jika sudah terkunci, endpoint mengembalikan 404/403.
3. Compatibility check berjalan di sisi Laravel.
4. Pengguna mengisi konfigurasi aplikasi, koneksi DB, SMTP opsional, serta domain/session Sanctum.
5. Laravel menguji koneksi DB sebelum menyimpan konfigurasi.
6. Laravel membuat atau melengkapi `.env` dengan nilai yang tervalidasi, termasuk APP_KEY yang aman.
7. Migrasi dan seeder dijalankan melalui runner yang dibatasi; tidak boleh ada eksekusi perintah shell arbitrer dari input pengguna.
8. Akun Ketua RW pertama dibuat.
9. Profil RW awal disimpan.
10. File lock instalasi dibuat secara atomik; installer dikunci dan pengguna diarahkan ke login.

Ketentuan keamanan installer:
- Route `/install` harus ditangani oleh Laravel atau aturan web server yang meneruskan request ke Laravel; jangan mengandalkan halaman static export untuk menegakkan lock/404.
- UI installer boleh menggunakan aset hasil build frontend, tetapi status dan izin akses ditentukan server-side.
- Proses hanya dapat berjalan bila belum ada lock dan belum ada administrator awal.
- Gunakan token sesi/nonce instalasi sekali pakai, rate limit, validasi input ketat, dan proteksi CSRF.
- `.env` ditulis dengan permission paling ketat yang dapat digunakan (target 600); jangan menampilkan nilai rahasia setelah disimpan dan jangan mencatat password ke log.
- Setelah instalasi, hak tulis yang tidak diperlukan harus dicabut dan `/install` harus mengembalikan 404/403.
- Proses gagal harus dapat dilanjutkan dengan aman tanpa membuat akun/admin atau migrasi duplikat.
- Upgrade/restore setelah instalasi dilakukan melalui prosedur pemeliharaan terpisah, bukan membuka installer kembali.

Acceptance criteria:
- SYS-01: PHP/ekstensi/database yang tidak memenuhi syarat ditandai gagal beserta pesan perbaikan; tombol lanjut nonaktif.
- SYS-02: Koneksi DB gagal menampilkan pesan spesifik; koneksi berhasil memungkinkan proses berikutnya; rahasia tidak ditampilkan ulang.
- SYS-03: Akun Ketua RW pertama dibuat satu kali dan memiliki role admin operasional.
- SYS-04: Profil RW tersimpan dan digunakan pada dashboard/landing page.
- SYS-05: Migrasi dan seeder berhasil atau instruksi CLI yang tepat ditampilkan; tidak ada perintah shell bebas.
- SYS-06: Setelah lock dibuat, semua endpoint dan route installer mengembalikan 404/403 dan tidak mengubah konfigurasi.
- SYS-07: `/api/health` mengembalikan status komponen tanpa membocorkan rahasia.
- SYS-08: Ketua RW melihat status DB, queue, scheduler/cron, versi, dan ruang disk; nilai rahasia tidak ditampilkan.

## 8. Alur Utama Operasional

### 8.1 Persiapan awal

1. Pengelola teknis memasang LAMP/LEMP dan menyalin aplikasi.
2. Installer membuat konfigurasi, migrasi, akun Ketua RW, dan profil RW.
3. Ketua RW mengatur daftar RT, pengurus, peran, jenis iuran, kategori kas, jenis surat/slot lampiran, artikel, kegiatan, dan jenis bantuan.
4. Sekretaris RW/RT memasukkan atau mengimpor data rumah, KK, dan warga.
5. Pengurus mengundang/menginformasikan warga untuk registrasi mandiri; akun yang dibantu dibuat bagi warga yang membutuhkan.

### 8.2 Pembayaran tunai

1. Tagihan periode aktif tersedia untuk KK yang memenuhi syarat.
2. Warga membayar kepada penagih RT atau kas RW sesuai kebijakan.
3. Penerima mencatat pembayaran dengan kas penerima yang benar.
4. Sistem mengalokasikan pembayaran ke tagihan tertua dan memperbarui status.
5. Penerimaan masuk ke buku kas penerima; laporan iuran tetap dapat direkap lintas RT tanpa mencampur saldo kas.

### 8.3 Pembayaran transfer

1. Warga transfer ke rekening yang ditetapkan.
2. Warga mengunggah bukti atau pengurus memasukkan bukti atas nama warga.
3. Pembayaran berstatus menunggu verifikasi; tagihan belum dianggap lunas.
4. Bendahara sesuai rekening tujuan memeriksa bukti.
5. Setelah disetujui, pembayaran dialokasikan ke tagihan dan dimasukkan ke Kas RT atau Kas RW sesuai rekening penerima.
6. Penolakan menyimpan alasan dan tidak mengubah saldo/tagihan.

### 8.4 Setoran Kas RT ke Kas RW

1. Bendahara RT membuat transfer dari Kas RT ke Kas RW dengan nominal dan bukti.
2. Sistem membuat nomor transfer unik dan status Dikirim.
3. Saldo tersedia Kas RT berkurang; nominal dicatat sebagai dana dalam perjalanan.
4. Bendahara RW mengonfirmasi dana diterima.
5. Sistem membuat entri penerimaan pada Kas RW dengan referensi transfer yang sama.
6. Transfer menjadi Selesai dan dapat direkonsiliasi.
7. Jika ada selisih atau penolakan, transfer tetap terbuka/ditindaklanjuti dan tidak dihapus.

### 8.5 Pengajuan surat

1. Warga memilih jenis surat.
2. Form menampilkan persyaratan dan slot lampiran sesuai konfigurasi.
3. Warga mengisi data dan mengunggah satu berkas pada setiap slot.
4. Sistem memvalidasi kelengkapan, tipe, dan ukuran.
5. Ketua/Sekretaris RT memeriksa dan menyetujui atau menolak dengan alasan per slot.
6. Surat yang disetujui RT diteruskan ke RW.
7. RW memeriksa dan menyetujui/menolak.
8. Setelah disetujui, nomor surat resmi dialokasikan dan PDF disiapkan.
9. RT/RW menandatangani basah sesuai prosedur.
10. Pengurus mencatat penyelesaian; warga mengakses surat final.

### 8.6 Artikel dan UMKM

1. Pengurus memilih tipe pengumuman, berita, atau UMKM.
2. Pengurus mengisi judul, isi Markdown yang disanitasi, foto utama opsional, dan visibilitas.
3. Artikel diterbitkan.
4. Artikel publik muncul di landing page; artikel khusus warga/RT hanya di portal setelah login dan pemeriksaan akses.

### 8.7 Kegiatan dan ronda

1. Pengurus membuat kegiatan atau jadwal ronda pada modul masing-masing.
2. Kegiatan muncul di tab Kegiatan; ronda muncul di tab Ronda pada halaman Agenda & Ronda.
3. Warga RSVP jika dibuka dan melihat jadwal ronda KK-nya.
4. Pengurus mencatat kehadiran, dokumentasi, notulensi, tindak lanjut, atau log kejadian.

### 8.8 Aduan

1. Warga mengirim kategori, uraian, lokasi, dan foto opsional.
2. Aduan masuk ke RT asal.
3. RT menindaklanjuti, menolak dengan alasan, atau meneruskan ke RW.
4. Pengurus mencatat tanggapan dan penyelesaian.
5. Pelapor melihat timeline; aduan tidak ditampilkan publik.

### 8.9 SOS

1. Warga menekan tombol darurat dan memilih jenis kejadian.
2. Sistem mencatat SOS dan memberi peringatan pada dashboard pengurus RT terkait dan RW.
3. Pengurus mengakui penerimaan, menandai ditangani, dan memberi catatan.
4. Setelah tertangani, pengurus menandai selesai.
5. Pelapor melihat histori; halaman selalu menjelaskan keterbatasan SOS.

### 8.10 DCC dan BNS

- DCC berjalan harian di antrean dan dapat dijalankan manual; pengurus meninjau temuan dan memperbaiki data sesuai kewenangan.
- BNS berjalan dari penandaan calon oleh RT, pengusulan, verifikasi RW, pencatatan keputusan kelurahan/desa, lalu realisasi bila ada. Aplikasi tidak menetapkan penerima.

## 9. UI/UX Requirements

### 9.1 Prinsip desain

- Bahasa Indonesia dengan istilah lokal yang dikenal: ronda, posyandu, notulensi, kerja bakti.
- Mobile-first; lebar minimum target 360 px.
- Font isi minimum 16 px untuk pengalaman utama.
- Area sentuh tombol minimum 44 × 44 px.
- Kontras mengikuti WCAG 2.1 AA sejauh memungkinkan.
- Label form jelas; jangan mengandalkan placeholder sebagai satu-satunya label.
- Pesan kesalahan tampil dekat field terkait.
- Tabel menggunakan pagination dan filter.
- Aksi simpan menampilkan feedback; aksi destruktif/ireversibel meminta konfirmasi.
- Format tanggal `DD-MM-YYYY` dan uang `Rp1.234.567` (rupiah bulat) secara konsisten.
- Status tidak dibedakan hanya dengan warna; gunakan label teks dan ikon.

### 9.2 Identitas visual

| Elemen | Rekomendasi |
|---|---|
| Primary | `#155EEF` |
| Success | `#16A36A` |
| Warning | `#E9A23B` |
| Danger | `#DC4545` |
| Background | `#F8FAFC` |
| Surface | `#FFFFFF` |
| Text primary | `#172B4D` |
| Text secondary | `#64748B` |
| Font | Inter atau Plus Jakarta Sans |

Gunakan Tailwind CSS dan shadcn/ui secara konsisten. Hindari dekorasi berlebihan dan pastikan halaman administrasi berorientasi pada tugas, bukan tampilan landing page.

### 9.3 Navigasi warga

Navigasi utama warga pada layar ponsel:
1. Beranda.
2. Layanan.
3. Notifikasi.
4. Profil.

Dashboard warga menampilkan status akun/KK, pintasan surat, tagihan dan riwayat pembayaran, artikel yang relevan, agenda, jadwal ronda KK, aduan, status bansos KK sendiri, dan tombol SOS.

### 9.4 Navigasi pengurus

Menu dikelompokkan berdasarkan tugas dan disesuaikan peran:
- Dashboard.
- Warga dan KK.
- Iuran.
- Kas.
- Surat.
- Artikel.
- Agenda & Ronda.
- Aduan.
- SOS.
- Bansos.
- DCC.
- Laporan.
- Pengaturan/Pengurus.
- Status Sistem (Ketua RW).

Pada ponsel gunakan menu drawer/navigasi adaptif. Jangan menampilkan menu yang tidak diizinkan role.

### 9.5 Halaman yang harus dirancang

- Landing page publik.
- Halaman installer dan compatibility check.
- Login, registrasi/klaim KK, reset kata sandi, ganti kata sandi pertama.
- Dashboard warga, Ketua RT, Ketua RW, Bendahara RW, Bendahara RT.
- Profil RW/RT dan pengurus.
- Daftar rumah, KK, warga, detail warga, peristiwa warga, import/export.
- Daftar klaim akun dan verifikasi.
- Jenis iuran, tagihan, pembayaran, bukti transfer, tunggakan, saldo kredit.
- Dashboard Kas RW, Kas RT, transaksi, transfer, rekonsiliasi, tutup buku, laporan.
- Jenis surat, konfigurasi slot, permohonan, detail, verifikasi, revisi, preview PDF, arsip.
- Feed dan detail artikel, form artikel, filter pengumuman/berita/UMKM.
- Agenda & Ronda dengan tab Kegiatan dan Ronda.
- RSVP, kehadiran, zona kegiatan, dokumentasi, notulensi, tindak lanjut.
- Aduan, detail aduan, timeline dan penugasan.
- SOS aktif dan histori.
- DCC temuan dan ekspor.
- BNS jenis bantuan, calon, usulan, hasil keputusan, realisasi.
- Inventaris/peminjaman (P2).
- Halaman status sistem.

### 9.6 Feed artikel

Landing page menampilkan filter/tab: Semua, Pengumuman, Berita, UMKM. Kartu berisi judul, ringkasan, foto jika ada, tanggal, dan badge tipe. Detail artikel menampilkan isi yang telah disanitasi.

### 9.7 Agenda & Ronda

Satu halaman dengan tab Kegiatan dan Ronda.
- Tab Kegiatan: daftar kegiatan, filter jenis/tanggal, detail, RSVP, dokumentasi.
- Tab Ronda: jadwal per periode, KK terjadwal, penggantian jadwal, log sesuai akses.
- Kalender gabungan bersifat opsional.
- Ronda tidak tampil di landing page publik.

### 9.8 Halaman SOS dan BNS

- Tombol SOS terlihat jelas tetapi harus meminta konfirmasi sebelum pengiriman untuk mengurangi salah tekan.
- Teks keterbatasan SOS selalu terlihat.
- BNS menampilkan teks bahwa status penetapan berdasarkan keputusan kelurahan/desa; tidak ada tombol menetapkan penerima oleh RW/RT.
- Halaman kegiatan posyandu tidak memiliki kolom data medis.

### 9.9 Installer dan status sistem

- Installer menggunakan langkah berurutan: compatibility check → konfigurasi → uji database → migrasi → akun Ketua RW → profil RW → selesai.
- Item wajib hijau/merah dengan pesan perbaikan.
- Tombol lanjut nonaktif sampai item wajib terpenuhi.
- Tidak ada navigasi dasbor pada installer.
- Halaman status sistem hanya untuk Ketua RW dan tidak menampilkan rahasia `.env`.

## 10. Arsitektur Teknis

### 10.1 Lapisan teknologi

| Lapisan | Teknologi | Tanggung jawab |
|---|---|---|
| Frontend | Next.js App Router + TypeScript, static export | Landing page, portal warga, dashboard pengurus, installer UI assets |
| UI | Tailwind CSS + shadcn/ui | Komponen konsisten dan responsif |
| Backend | Laravel REST API | Business logic, autentikasi, otorisasi, PDF, scheduler, queue, installer, health check |
| Database | MySQL 8.0+ / MariaDB 10.6+ | Penyimpanan data transaksional |
| Autentikasi | Laravel Sanctum, cookie/session | Sesi login SPA satu top-level domain |
| Web server | Apache atau Nginx + PHP-FPM | Menyajikan static export dan meneruskan API ke Laravel |
| File storage | Private local storage atau S3-compatible | Lampiran surat, bukti bayar, foto, dokumen bansos |
| Backup | Job terjadwal dan penyimpanan off-server | Backup database dan berkas |

### 10.2 Deployment static export

- Next.js dibangun pada komputer pengembang atau CI menggunakan output static export (`out/`).
- Node.js tidak perlu berjalan di server produksi.
- Apache/Nginx menyajikan file statis frontend.
- Request `/api/*` dan `/sanctum/*` diteruskan ke Laravel melalui PHP-FPM.
- Data aplikasi diambil dari API melalui browser.
- SSR, ISR, Server Actions, dan Next.js Middleware tidak digunakan.
- Halaman dinamis menggunakan query parameter, misalnya `/letters/detail?id=...`, atau rute statis yang telah dihasilkan; jangan mengandalkan dynamic route runtime yang memerlukan server Next.js.
- Semua kontrol akses tetap dilakukan Laravel.
- PWA menggunakan manifest dan service worker untuk aset statis; tidak ada cache data pribadi atau transaksi offline.

### 10.3 Routing installer

`/install` harus ditangani oleh Laravel atau aturan web server yang meneruskan request ke Laravel terlebih dahulu. Laravel hanya menyajikan installer sebelum lock dibuat dan mengembalikan 404/403 setelah instalasi. Halaman installer boleh menggunakan aset frontend hasil build, tetapi keputusan akses tidak boleh bergantung pada JavaScript client.

### 10.4 Autentikasi SPA

- Gunakan Laravel Sanctum dengan cookie/session untuk SPA satu top-level domain.
- Konfigurasikan stateful domains, session domain, CSRF cookie, CORS, SameSite, Secure, dan HTTPS secara benar.
- Frontend mengambil CSRF cookie sebelum login dan mengirim credential sesuai kontrak Sanctum.
- Hindari menyimpan access token sensitif di localStorage.
- Untuk domain yang tidak memenuhi persyaratan Sanctum SPA, desain ulang autentikasi melalui skema yang ditinjau keamanan; jangan mengasumsikan cookie lintas domain akan berfungsi.

### 10.5 Struktur repositori yang disarankan

```text
project-root/
├── apps/
│   ├── api/                 # Laravel
│   └── web/                 # Next.js static export
├── deploy/
│   ├── apache/
│   ├── nginx/
│   ├── backup/
│   └── scripts/
├── docs/
│   ├── PRD.md
│   ├── SRS.md
│   ├── API.md
│   └── DEPLOYMENT.md
└── README.md
```

## 11. API Requirements

API menggunakan REST/JSON dan harus memiliki:
- Versioning endpoint (`/api/v1/...`) sebelum kontrak produksi dibekukan.
- Authentication dan authorization Laravel Policy.
- Validasi input di backend.
- Pagination default 25 data per halaman.
- Filter/sort yang dibatasi whitelist field.
- Format respons dan error konsisten.
- Request ID/correlation ID untuk penelusuran.
- Rate limiting untuk endpoint sensitif.
- Audit event untuk perubahan data dan transaksi penting.

Kelompok endpoint utama:

| Kelompok | Contoh endpoint |
|---|---|
| Auth | `/api/v1/auth/login`, `/register`, `/logout`, `/me` |
| Registration claim | `/api/v1/kk-claims`, `/kk-claims/{id}/approve` |
| Wilayah | `/api/v1/rts`, `/houses`, `/households`, `/residents` |
| Peristiwa | `/api/v1/resident-events` |
| Iuran | `/api/v1/due-types`, `/dues`, `/payments`, `/payment-allocations` |
| Kas | `/api/v1/cash-accounts`, `/cash-entries`, `/cash-transfers`, `/cash-reports` |
| Surat | `/api/v1/letter-types`, `/letters`, `/letters/{id}/revisions`, `/attachments` |
| Artikel | `/api/v1/articles` |
| Kegiatan | `/api/v1/activities`, `/rsvp`, `/attendances`, `/minutes` |
| Ronda | `/api/v1/tasks`, `/task-swaps`, `/task-logs` |
| Aduan | `/api/v1/complaints`, `/complaint-logs` |
| SOS | `/api/v1/sos-requests`, `/sos-logs` |
| DCC | `/api/v1/data-consistency/rules`, `/findings`, `/run` |
| BNS | `/api/v1/social-aid/types`, `/applications`, `/decisions`, `/distributions` |
| Sistem | `/api/health`, endpoint installer khusus sebelum lock |

Dokumentasi API final harus menjelaskan schema request/response, kode error, validasi, paginasi, autentikasi, dan akses untuk setiap role.

## 12. Rancangan Data dan Database

### 12.1 Ketentuan database

- Database utama MySQL 8.0+; MariaDB 10.6+ dapat digunakan jika seluruh query, migration, indeks, dan constraint diuji kompatibilitasnya.
- Gunakan InnoDB dan `utf8mb4`.
- Primary key konsisten: BIGINT identity atau UUID. Pilihan final dikunci pada technical design; jangan mencampur tanpa alasan.
- Foreign key dan indeks untuk relasi/pencarian.
- Nominal menggunakan `BIGINT` rupiah atau `DECIMAL(18,0)`; jangan gunakan FLOAT.
- NIK dan nomor KK disimpan sebagai teks terenkripsi; tampilan selalu dimasking kecuali petugas berwenang.
- Tanggal/waktu disimpan dengan standar timezone server yang disepakati (disarankan UTC di database, ditampilkan Asia/Jakarta).
- Data penting memiliki `created_at`, `updated_at`, dan `created_by`/`updated_by` bila relevan.
- Penghapusan transaksi dan dokumen penting tidak dilakukan permanen; gunakan arsip/status dan pembalikan.
- File disimpan di luar web root/public storage; unduh melalui endpoint terotorisasi.

### 12.2 Kelompok tabel inti

| Kelompok | Tabel yang disarankan | Fungsi |
|---|---|---|
| Sistem | `settings`, `system_installations` atau file lock | Konfigurasi nonrahasia dan status instalasi |
| Wilayah | `rws`, `rts`, `houses` | Profil RW/RT dan rumah |
| Kependudukan | `households`, `residents`, `resident_events`, `resident_documents` | KK, anggota, peristiwa, dokumen |
| Akun | `users`, `roles`, `user_roles`, `kk_claims`, `positions`, `org_profiles` | Akun, klaim KK, peran, pengurus |
| Iuran | `due_types`, `dues`, `payments`, `payment_allocations`, `credit_ledger` | Jenis iuran, tagihan, pembayaran, alokasi, kredit |
| Kas | `cash_accounts`, `cash_categories`, `cash_entries`, `cash_transfers`, `cash_reports`, `cash_period_closings` | Buku kas RW/RT, transfer dan laporan |
| Surat | `letter_types`, `letter_type_attachments`, `letter_requests`, `letter_revisions`, `letter_attachments`, `letter_logs` | Permohonan, revisi, lampiran per slot, status |
| Artikel | `articles` | Pengumuman, berita, UMKM |
| Kegiatan | `activities`, `activity_zones`, `activity_registrations`, `activity_attendances`, `activity_followups`, `activity_photos`, `minutes` | Agenda, RSVP, hadir, dokumentasi dan notulensi |
| Ronda | `tasks`, `task_assignments`, `task_swaps`, `task_logs` | Penugasan, jadwal, penggantian, kejadian |
| Aduan | `complaints`, `complaint_logs`, `complaint_attachments` | Aduan dan histori |
| SOS | `sos_requests`, `sos_logs` | Permintaan darurat dan histori |
| DCC | `data_consistency_rules`, `data_consistency_findings` | Aturan dan temuan |
| BNS | `social_aid_types`, `social_aid_eligibility`, `social_aid_marks`, `social_aid_applications`, `social_aid_decisions`, `social_aid_distributions`, `social_aid_logs` | Usulan dan keputusan bantuan sosial |
| P2 | `visitors`, `newcomers`, `assets`, `asset_loans` | Pendatang, buku tamu, inventaris |
| Audit | `audit_logs` | Jejak aktivitas sensitif |

### 12.3 Relasi konseptual

```mermaid
erDiagram
    RWS ||--|{ RTS : memiliki
    RTS ||--o{ HOUSES : memiliki
    RTS ||--o{ HOUSEHOLDS : menaungi
    HOUSES ||--o{ HOUSEHOLDS : ditempati
    HOUSEHOLDS ||--|{ RESIDENTS : berisi
    RESIDENTS ||--o{ RESIDENT_EVENTS : mengalami
    HOUSEHOLDS ||--o| USERS : akun_utama
    USERS ||--o{ USER_ROLES : memiliki
    ROLES ||--o{ USER_ROLES : menentukan
    HOUSEHOLDS ||--o{ KK_CLAIMS : diklaim

    HOUSEHOLDS ||--o{ DUES : ditagih
    DUE_TYPES ||--o{ DUES : menghasilkan
    PAYMENTS ||--|{ PAYMENT_ALLOCATIONS : dialokasikan
    DUES ||--o{ PAYMENT_ALLOCATIONS : dibayar
    CASH_ACCOUNTS ||--o{ CASH_ENTRIES : mencatat
    CASH_ACCOUNTS ||--o{ CASH_TRANSFERS : sumber_atau_tujuan
    PAYMENTS ||--o| CASH_ENTRIES : menghasilkan

    LETTER_TYPES ||--o{ LETTER_TYPE_ATTACHMENTS : mendefinisikan
    HOUSEHOLDS ||--o{ LETTER_REQUESTS : mengajukan
    LETTER_REQUESTS ||--|{ LETTER_REVISIONS : memiliki
    LETTER_REVISIONS ||--o{ LETTER_ATTACHMENTS : memiliki
    LETTER_REQUESTS ||--o{ LETTER_LOGS : mencatat

    USERS ||--o{ ARTICLES : membuat
    ACTIVITIES ||--o{ ACTIVITY_REGISTRATIONS : menerima
    ACTIVITIES ||--o{ ACTIVITY_ATTENDANCES : memiliki
    ACTIVITIES ||--o{ MINUTES : memiliki
    TASKS ||--o{ TASK_ASSIGNMENTS : menugaskan
    TASK_ASSIGNMENTS ||--o{ TASK_SWAPS : dapat_diganti

    USERS ||--o{ COMPLAINTS : mengirim
    COMPLAINTS ||--o{ COMPLAINT_LOGS : memiliki
    USERS ||--o{ SOS_REQUESTS : mengirim
    SOS_REQUESTS ||--o{ SOS_LOGS : memiliki

    SOCIAL_AID_TYPES ||--o{ SOCIAL_AID_APPLICATIONS : jenis
    HOUSEHOLDS ||--o{ SOCIAL_AID_APPLICATIONS : diusulkan
    SOCIAL_AID_APPLICATIONS ||--o{ SOCIAL_AID_LOGS : memiliki
    SOCIAL_AID_APPLICATIONS ||--o{ SOCIAL_AID_DECISIONS : diputuskan_eksternal
```

Catatan: diagram adalah model konseptual. Kardinalitas final, nullable rules, index, unique constraint, dan struktur kolom wajib ditetapkan pada dokumen Database Design sebelum migration dibuat.

### 12.4 Aturan tabel keuangan

`cash_accounts` minimal memiliki:
- `id`
- `scope_type` (`rw` atau `rt`)
- `rt_id` nullable; wajib bila `scope_type = rt`
- `name`
- `opening_balance`
- `is_active`

`cash_entries` minimal memiliki:
- `id`, `cash_account_id`, `category_id`, `entry_number`, `entry_date`, `entry_type`, `amount`, `description`, `source_type`, `source_id`, `status`, `created_by`, `approved_by`, `posted_at`, `reversal_of_id`.

`cash_transfers` minimal memiliki:
- `id`, `transfer_number`, `source_cash_account_id`, `destination_cash_account_id`, `amount`, `status`, `sent_at`, `received_at`, `sent_by`, `received_by`, `proof_file_id`, `notes`.

Ketentuan integritas:
- Kas RT harus selalu memiliki rt_id dan tidak boleh memakai rt_id milik RT lain.
- Kas RW tidak memiliki rt_id.
- Transfer tidak boleh memiliki akun sumber dan tujuan yang sama.
- Sisi transfer harus memiliki referensi yang sama dan tidak dihitung sebagai pemasukan/pengeluaran eksternal pada laporan gabungan.
- Pembayaran iuran hanya menghasilkan satu entri kas setelah diverifikasi/di-posting.
- Refund dan koreksi menyimpan referensi ke transaksi asal.

### 12.5 Aturan data sensitif dan deduplikasi

- NIK/KK dienkripsi pada saat disimpan menggunakan mekanisme enkripsi yang dikelola server.
- Untuk pengecekan duplikasi, simpan HMAC/blind index yang deterministik menggunakan secret key terpisah.
- Secret key disimpan di environment/config secret management dan tidak di database yang sama.
- Jangan menampilkan NIK/KK penuh pada tabel, log, URL, atau pesan error.
- Akses dekripsi hanya untuk role yang benar-benar memerlukan dan harus dapat diaudit.

### 12.6 Retensi data

Kebijakan retensi awal yang diusulkan dan harus disahkan pengelola data sebelum produksi:
- Data warga pindah: minimal 5 tahun, lalu dapat diarsipkan sesuai kewajiban administrasi.
- Data warga meninggal: disimpan sesuai kebutuhan administrasi dengan akses dibatasi.
- Data keuangan: minimal 10 tahun atau mengikuti ketentuan hukum/akuntansi yang berlaku.
- Data bansos: minimal 5 tahun sebagai usulan awal, dengan tinjauan legal dan pembatasan akses.
- Riwayat SOS: minimal 2 tahun, lalu dapat diarsipkan.
- Artikel: minimal 3 tahun setelah terbit.
- Lampiran surat: mengikuti retensi arsip surat.
- Ekspor data tercatat pada audit log.

Retensi bukan pengganti dasar pemrosesan, pemberitahuan privasi, persetujuan yang diperlukan, dan prosedur pemenuhan hak subjek data sesuai UU Pelindungan Data Pribadi.

## 13. Non-Functional Requirements

### 13.1 Keamanan

- HTTPS wajib.
- Password menggunakan Argon2id atau bcrypt.
- Batasi login gagal 5 kali per 15 menit per akun dan terapkan rate limit tambahan.
- CSRF protection untuk session-based SPA.
- Otorisasi per wilayah menggunakan Laravel Policy/Gate.
- Setiap endpoint memeriksa peran, kepemilikan data, dan cakupan RT.
- Validasi semua input pada backend.
- File upload memeriksa MIME berdasarkan konten, ekstensi, ukuran, dan nama; file disimpan di luar public root.
- Installer hanya aktif sebelum lock; `.env` permission target 600; nilai rahasia tidak ditampilkan atau dicatat.
- Audit log untuk autentikasi penting, perubahan identitas, perubahan peran, surat, transaksi, bansos, ekspor, SOS, dan installer.

### 13.2 Privasi

- NIK dan nomor KK dienkripsi dan dimasking.
- Data bansos, SOS, atribut kelayakan, pengaduan pribadi, dan lampiran surat dibatasi.
- Landing page tidak memuat data pribadi.
- Pemrosesan mengacu pada UU Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi.
- Sediakan pemberitahuan privasi, tujuan pemrosesan, retensi, koreksi, dan penanganan insiden.

### 13.3 Berkas

- Gambar JPG/PNG/WEBP maksimal 2 MB secara default.
- PDF maksimal 5 MB secara default.
- Slot surat dapat memiliki batas lebih ketat melalui konfigurasi.
- Validasi tipe dan ukuran dilakukan kembali oleh backend.
- Nama file disamarkan; akses melalui endpoint berotorisasi.
- Lampiran lama dari revisi surat tidak ditimpa.

### 13.4 Backup dan pemulihan

- Backup database dan file dilakukan otomatis setiap hari ke lokasi di luar server.
- Retensi usulan: 14 backup harian dan 3 backup bulanan.
- RPO target 24 jam.
- RTO target 4 jam.
- Restore diuji minimal setiap 3 bulan.
- Backup harus dienkripsi dan aksesnya dibatasi.

### 13.5 Kinerja dan kapasitas

- API read p95 < 500 ms pada kondisi uji dan endpoint yang dikecualikan didokumentasikan.
- Landing page < 3 detik pada koneksi seluler yang ditentukan.
- Feed artikel ≤ 2 detik pada dataset uji.
- Daftar default 25 baris per halaman.
- Mendukung minimal 500 KK dan 2.000 warga per instalasi tanpa penurunan berarti pada konfigurasi server minimum yang ditetapkan.
- Health check < 1 detik untuk pemeriksaan dasar.
- DCC selesai ≤ 5 menit untuk 2.000 warga tanpa mengunci tabel utama.
- Agenda dan ronda terbuka < 2 detik pada koneksi uji.

### 13.6 Kemudahan pakai dan kompatibilitas

- Bahasa Indonesia.
- Font minimum 16 px untuk konten utama.
- Target perangkat minimum 360 px.
- Browser Chrome, Firefox, Safari, Edge dua versi terakhir.
- Tombol utama minimum 44 × 44 px.
- Kontras WCAG 2.1 AA sebagai target desain.
- PWA dapat dipasang pada perangkat/browser yang mendukung.

### 13.7 Notifikasi SOS

- SOS muncul di dashboard pengurus yang terbuka dalam ≤30 detik pada kondisi jaringan normal.
- Penanda aktif tidak hilang sampai status ditangani/selesai.
- Bunyi dapat dimatikan per pengguna; tanda visual tidak dapat dimatikan selama SOS aktif.
- Notifikasi SMS, push background, dan WhatsApp adalah fase berikutnya.

### 13.8 Installer

- Compatibility check ≤30 detik.
- Uji koneksi database ≤5 detik pada kondisi normal.
- Installer tidak membutuhkan Node.js.
- Setelah terkunci, route installer menghasilkan 404/403 ≤200 ms pada kondisi normal.
- Pengujian wajib mencakup kegagalan di tengah proses dan percobaan akses ulang setelah lock.

## 14. Asumsi dan Ketergantungan

### 14.1 Asumsi

- Satu RW memiliki sekitar 3–8 RT dan 300–800 KK pada tahap awal; contoh acuan dapat memakai 5 RT.
- Setiap KK memiliki setidaknya satu nomor HP yang dapat dihubungi atau dapat dibantu pengurus.
- Pengurus RT bersedia memasukkan data awal secara bertahap.
- Warga memiliki akses ponsel/komputer dan internet, dengan jalur bantuan untuk warga yang tidak memilikinya.
- Nama wilayah, jumlah RT, pengurus, iuran, surat/slot lampiran, kegiatan, dan jenis bansos dapat dikonfigurasi.
- Kelurahan/desa memiliki mekanisme penetapan bansos di luar aplikasi.
- Pengurus bersedia mengelola artikel dan laporan.
- Server memenuhi LAMP/LEMP dan kompatibilitas MySQL/MariaDB.
- Pengelola teknis dapat menjalankan installer melalui browser dan menangani backup/upgrade.

### 14.2 Ketergantungan

- Domain dan HTTPS.
- Server Linux dengan Apache/Nginx, PHP 8.3+, MySQL 8.0+ atau MariaDB 10.6+.
- PHP-FPM dan ekstensi yang disyaratkan.
- SMTP untuk reset kata sandi (OTP tidak termasuk MVP).
- Penyimpanan file privat yang cukup.
- Scheduler/cron dan queue worker untuk DCC, notifikasi, dan jadwal berulang.
- Dokumen keputusan kelurahan/desa untuk pencatatan hasil bansos.
- Cloudflare/Tunnel dapat digunakan sebagai opsi akses, bukan persyaratan aplikasi.

## 15. Rencana Rilis dan Tahapan

| Tahap | Isi | Syarat selesai |
|---|---|---|
| 1. Fondasi | Setup proyek, installer, autentikasi, role, wilayah, rumah, KK, warga, registrasi hybrid, peristiwa warga | Installer berjalan di lingkungan bersih dan terkunci; klaim KK/akun dibantu berhasil; akses lintas RT ditolak |
| 2. Iuran dan Keuangan | Jenis iuran, tagihan, pembayaran, alokasi, kredit KK, Kas RW, Kas RT, transfer tertaut, laporan dan rekonsiliasi | Pembayaran cocok dengan tagihan dan kas penerima; Kas RT terisolasi; transfer tidak menggandakan nilai; laporan cocok dengan data uji |
| 3. Surat | Template, nomor, slot lampiran, alur RT→RW, PDF, revisi, arsip | Permohonan dengan ≥2 lampiran dapat selesai; pengajuan ulang mempertahankan berkas; nomor resmi hanya diberikan saat siap tanda tangan |
| 4. Artikel, Kegiatan, Ronda, Aduan, Landing Page | Artikel, feed, kegiatan, RSVP, ronda, notulensi, aduan, halaman publik | Feed dapat difilter; Agenda & Ronda berfungsi; data pribadi tidak tampil publik; aduan dapat ditelusuri |
| 5. Layanan Tambahan | SOS, DCC, BNS, health check, status sistem | SOS tampil ≤30 detik pada dashboard aktif; temuan DCC dapat ditinjau; BNS mencatat hasil keputusan kelurahan; health check berfungsi |
| 6. Pilot dan UAT | Pilot satu RT selama 2 minggu, pelatihan, perbaikan, deployment final | Pengurus menyelesaikan tugas dasar mandiri; seluruh acceptance criteria P0 lulus; tidak ada cacat tinggi terbuka; rekonsiliasi, surat, SOS, BNS, dan installer lulus uji |

Estimasi awal 21 minggu mengikuti pembagian tahap di atas. Jadwal dapat berubah setelah technical design, kapasitas tim, dan kesiapan data diketahui. MVP final ditargetkan setelah Tahap 6.

## 16. Risiko dan Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Kas RT dan RW tidak cocok | Tinggi | Transfer tertaut, rekonsiliasi bulanan, bukti transfer, histori koreksi |
| Pembayaran tercatat pada kas yang salah | Tinggi | Pilihan kas penerima wajib, validasi, audit log dan rekonsiliasi |
| Warga tidak dapat registrasi sendiri | Sedang | Jalur dibantu pengurus dan akun KK dengan ganti password pertama |
| Akun KK diklaim pihak tidak berhak | Tinggi | Pencocokan identitas, verifikasi RT, pembatasan percobaan, histori klaim |
| Data warga tidak lengkap | Sedang | Impor, DCC, pendataan bertahap |
| Kebocoran NIK/KK | Tinggi | Enkripsi, HMAC index, masking, RBAC, audit, private storage |
| Lampiran surat bocor | Tinggi | Simpan di luar public root dan unduh melalui endpoint berotorisasi |
| Installer dijalankan ulang | Tinggi | Lock server-side, route Laravel, rate limit, lock atomik |
| `.env` tidak dapat ditulis | Sedang | Compatibility check dan instruksi izin minimum |
| Installer gagal di tengah proses | Sedang | Step state, operasi idempotent, backup konfigurasi, uji instalasi bersih |
| Server kecil/listrik mati | Tinggi | Backup off-server, restore drill, pemantauan disk |
| Warga jarang menggunakan aplikasi | Sedang | Jalur layanan dibantu RT dan sosialisasi |
| Adopsi rendah warga lansia | Sedang | UI sederhana, font besar, tombol besar, pelatihan |
| SOS tidak dilihat pengurus | Tinggi | Banner menetap, bunyi opsional, pengingat dan evaluasi kanal tambahan |
| SOS dianggap layanan darurat resmi | Tinggi | Peringatan eksplisit dan informasi nomor darurat resmi |
| Data bansos bocor/stigma | Tinggi | Tabel terpisah, akses ketat, status privat, ekspor diaudit |
| Sistem dianggap menetapkan penerima bansos | Tinggi | Tidak ada aksi penetapan; wajib referensi keputusan kelurahan/desa |
| Data medis posyandu masuk | Sedang | Tidak menyediakan kolom medis; pelatihan |
| DCC menghasilkan terlalu banyak temuan | Sedang | Aturan awal terbatas, severity, status sudah diperiksa |
| Lampiran salah slot | Sedang | Label slot jelas, validasi dan alasan penolakan per slot |
| Artikel berisi skrip berbahaya | Tinggi | Markdown sanitized; tidak menjalankan MDX/JSX bebas |
| Scope creep | Sedang | Prioritas P0/P1/P2 dan persetujuan perubahan oleh Ketua RW |

## 17. Definition of Done dan Strategi Pengujian

### 17.1 Definition of Done per fitur

- Kode telah di-merge dan lolos review.
- Unit/feature test untuk logika penting tersedia.
- Acceptance criteria terkait terpenuhi dan diuji.
- Otorisasi diuji untuk semua role relevan dan skenario lintas RT.
- Validasi backend dan penanganan error tersedia.
- Tidak ada data pribadi pada halaman publik.
- Audit log tersedia untuk aksi sensitif.
- Dokumentasi API/UI diperbarui.
- Tampilan responsif dan dapat diakses.
- Tidak ada cacat kritis/tinggi yang belum diselesaikan.

### 17.2 Strategi uji

**Unit test:**
- Alokasi pembayaran, cicilan, pembayaran di muka, kredit KK, refund.
- Transfer Kas RT/RW dan saldo dana dalam perjalanan.
- Format nomor surat dan nomor revisi.
- Validasi lampiran per slot.
- Aturan dampak peristiwa warga terhadap tagihan.
- DCC dan blind index duplikasi.
- Transisi status BNS.
- Compatibility check dan penguncian installer.

**Feature test:**
- RBAC seluruh peran.
- Registrasi mandiri dan pembuatan akun dibantu.
- Isolasi data warga antar-RT.
- Isolasi kas RT antar-RT dan akses baca-saja Bendahara RW.
- Pembayaran iuran dengan kas penerima berbeda.
- Transfer RT ke RW dan RW ke RT.
- Surat dua atau lebih slot lampiran sampai revisi dan arsip.
- Artikel dengan filter tipe dan visibilitas.
- Agenda & Ronda.
- Aduan, SOS, DCC, BNS.
- Landing page tanpa data pribadi.
- Installer dari awal sampai terkunci.

**UAT:**
- UAT dilakukan per tahap.
- Data uji disiapkan bersama Sekretaris RW dan Bendahara RW.
- Hasil UAT ditandatangani Ketua RW atau perwakilan yang ditunjuk.

**Uji pilot:**
- Satu RT menggunakan sistem dengan data nyata selama 2 minggu.
- Pengurus RT pilot menyelesaikan tugas dasar tanpa pendampingan.
- Uji SOS dan BNS menggunakan skenario terkontrol tanpa menimbulkan klaim bantuan/keadaan darurat palsu.
- Installer diuji ulang pada lingkungan bersih.

### 17.3 Kriteria lulus UAT MVP

- Seluruh acceptance criteria P0 lulus.
- Tidak ada cacat terbuka tingkat kritis/tinggi.
- Data warga dan registrasi hybrid teruji.
- Rekap pembayaran cocok dengan alokasi tagihan dan kas penerima.
- Kas RT terisolasi dan transfer tertaut dapat direkonsiliasi.
- Surat dengan lampiran ganda dapat selesai sampai arsip; revisi mempertahankan berkas lama.
- Feed artikel dapat difilter.
- Agenda & Ronda dapat digunakan.
- Aduan dapat ditelusuri sampai selesai/ditolak.
- SOS sampai ke dashboard pengurus aktif ≤30 detik pada kondisi uji.
- BNS mencatat hasil keputusan kelurahan/desa tanpa menetapkan penerima dari dalam aplikasi.
- Halaman publik tidak menampilkan data pribadi.
- Installer selesai di lingkungan bersih ≤15 menit setelah prasyarat server tersedia dan terkunci.
- `/api/health` memberikan status yang benar.

## 18. Keputusan Terbuka dan Pengelolaan Perubahan

### 18.1 Keputusan produk yang telah dikunci pada v1.5

| Topik | Keputusan |
|---|---|
| Akun warga | Hybrid, satu akun utama per KK pada MVP, registrasi mandiri atau dibantu, diverifikasi RT |
| Keuangan | Kas RT dan Kas RW terpisah; transfer antar-kas tertaut; Bendahara RW baca-saja terhadap transaksi RT |
| Database | MySQL 8.0+; MariaDB 10.6+ dapat didukung dengan pengujian kompatibilitas |
| Frontend server | Next.js static export; tidak ada Node.js runtime di server |
| Installer | Web installer Laravel sebagai jalur utama; CLI hanya untuk maintenance/restore/upgrade khusus |
| WhatsApp/payment gateway | Ditunda |
| OTP | Ditunda |
| Bansos | Kelurahan/desa yang menetapkan; sistem hanya mencatat usulan dan hasil |
| Artikel UMKM | Artikel biasa bertipe UMKM, dibuat pengurus, tanpa direktori/kontak khusus |
| Kegiatan/ronda | Entitas data terpisah, UI satu halaman dengan tab |
| Landing page | Rekap Kas RW agregat saja; kas RT, bansos, SOS, aduan, dan lampiran tidak publik |

### 18.2 Konfigurasi operasional sebelum rilis

Hal-hal berikut bukan perubahan arsitektur dan diselesaikan oleh pengurus melalui konfigurasi atau keputusan operasional sebelum modul terkait dirilis:

1. Daftar final jenis surat, format nomor, dan slot lampiran — Sekretaris RW, sebelum Tahap 3.
2. Daftar final jenis kegiatan dan jenis penugasan — Sekretaris RW, sebelum Tahap 4.
3. Daftar jenis bantuan sosial dan atribut yang benar-benar diperlukan — Ketua RW/Sekretaris RW, sebelum Tahap 5.
4. Kebijakan editorial artikel publik: Ketua/Sekretaris RW dan/atau RT sesuai role — Ketua RW, sebelum Tahap 4.
5. Nilai dan batas nominal persetujuan transaksi/transfer — Ketua RW dan Bendahara RW, sebelum Tahap 2.
6. Rekening tujuan pembayaran dan siapa yang memverifikasi bukti transfer — Ketua RW/Bendahara RW, sebelum Tahap 2.
7. Kebijakan retensi final dan pemberitahuan privasi — Ketua RW/Sekretaris RW, sebelum data nyata dimasukkan.
8. Kontak/nomor darurat resmi yang ditampilkan pada halaman SOS — Ketua RW, sebelum Tahap 5.
9. Petugas instalasi dan pemeliharaan server — Ketua RW, sebelum deployment.

### 18.3 Mekanisme perubahan

Perubahan ruang lingkup, aturan keuangan, model akun, privasi, atau teknologi setelah v1.5 disetujui harus:
- diajukan sebagai change request;
- menjelaskan alasan dan dampak terhadap pengguna, data, keamanan, jadwal, dan biaya;
- disetujui Ketua RW sebagai sponsor dan product owner operasional yang ditunjuk;
- dicatat dalam riwayat versi PRD;
- diikuti pembaruan acceptance criteria, API, database, dan frontend bila terdampak.

## 19. Glosarium

| Istilah | Arti |
|---|---|
| RW | Rukun Warga |
| RT | Rukun Tetangga |
| KK | Kartu Keluarga; dalam aplikasi menjadi unit rumah tangga untuk akun utama |
| NIK | Nomor Induk Kependudukan |
| Kas RT | Buku kas yang dimiliki dan dikelola masing-masing RT |
| Kas RW | Buku kas yang dikelola Bendahara RW |
| Transfer antar-kas | Perpindahan dana antara Kas RT dan Kas RW dengan referensi transaksi tertaut |
| Saldo kredit KK | Kelebihan bayar yang disimpan untuk tagihan berikutnya |
| Ronda | Jadwal jaga malam warga |
| KGT | Modul Kegiatan |
| TGS | Modul Penugasan/Ronda |
| ADU | Modul Aduan Warga |
| SOS | Tombol darurat untuk menghubungi pengurus RT/RW |
| DCC | Data Consistency Check / pemeriksaan konsistensi data |
| BNS | Modul Bantuan Sosial |
| P2 | Prioritas setelah MVP stabil |
| Slot lampiran | Satu posisi unggah berkas pada jenis surat, misalnya KTP atau KK |
| Artikel | Konten editorial pengurus dengan tipe pengumuman, berita, atau UMKM |
| Landing page | Halaman publik yang dapat diakses tanpa login |
| Static export | Hasil build Next.js berupa file statis; tidak memerlukan Node.js runtime di server |
| PWA | Progressive Web App, web yang dapat dipasang di layar utama perangkat |
| LAMP/LEMP | Linux, Apache/Nginx, MySQL/MariaDB, dan PHP |
| Installer | Halaman web awal untuk memeriksa server, mengonfigurasi aplikasi, membuat admin, menjalankan migrasi, dan mengunci instalasi |
| Health check | Endpoint untuk memeriksa status layanan aplikasi |
| HMAC/blind index | Nilai pembanding berbasis secret untuk pencarian duplikasi tanpa membuka nilai identitas asli |

## Lampiran A — Contoh Slot Lampiran per Jenis Surat

### A.1 Surat Pengantar SKCK

| Slot | Label | Wajib | Tipe | Batas |
|---:|---|---|---|---|
| 1 | Fotokopi KTP | Ya | JPG/PNG/PDF | 2 MB gambar / 5 MB PDF |
| 2 | Fotokopi KK | Ya | JPG/PNG/PDF | 2 MB gambar / 5 MB PDF |
| 3 | Pas foto 3×4 | Opsional | JPG/PNG | 2 MB |

### A.2 Surat Keterangan Domisili

| Slot | Label | Wajib | Tipe | Batas |
|---:|---|---|---|---|
| 1 | Fotokopi KTP | Ya | JPG/PNG/PDF | 2 MB gambar / 5 MB PDF |
| 2 | Fotokopi KK | Ya | JPG/PNG/PDF | 2 MB gambar / 5 MB PDF |

### A.3 Surat Keterangan Usaha

| Slot | Label | Wajib | Tipe | Batas |
|---:|---|---|---|---|
| 1 | Fotokopi KTP | Ya | JPG/PNG/PDF | 2 MB gambar / 5 MB PDF |
| 2 | Foto tempat usaha | Ya | JPG/PNG | 2 MB |
| 3 | Surat kuasa (bila diwakilkan) | Opsional | PDF | 5 MB |

Daftar ini merupakan contoh awal. Daftar final ditetapkan Sekretaris RW melalui konfigurasi.

## Lampiran B — Tipe Artikel

| Tipe | Deskripsi | Pembuat | Visibilitas default | Field khusus |
|---|---|---|---|---|
| `announcement` | Pengumuman | Pengurus | Public atau warga/RT | Tidak ada |
| `news` | Berita/kabar warga | Pengurus | Public atau warga/RT | Tidak ada |
| `umkm` | Artikel UMKM warga | Pengurus | Public | Tidak ada; tanpa field kontak, kategori, atau galeri khusus |

Semua tipe menggunakan form artikel yang sama. Tipe membedakan badge, filter, dan visibilitas. Artikel RT-specific wajib memiliki rt_id.

## Lampiran C — Daftar Periksa Installer

### C.1 Compatibility check

| No. | Item | Syarat | Wajib |
|---:|---|---|---|
| 1 | Versi PHP | ≥ 8.3 | Ya |
| 2 | pdo_mysql | Terpasang | Ya |
| 3 | mbstring | Terpasang | Ya |
| 4 | xml | Terpasang | Ya |
| 5 | curl | Terpasang | Ya |
| 6 | zip | Terpasang | Ya |
| 7 | gd | Terpasang | Ya |
| 8 | fileinfo | Terpasang | Ya |
| 9 | openssl | Terpasang | Ya |
| 10 | bcmath | Terpasang | Ya |
| 11 | intl | Terpasang | Ya |
| 12 | MySQL | ≥ 8.0 | Ya |
| 13 | MariaDB (jika dipakai) | ≥ 10.6 | Ya |
| 14 | Izin tulis `storage/` | Dapat ditulis selama instalasi | Ya |
| 15 | Izin tulis `bootstrap/cache/` | Dapat ditulis | Ya |
| 16 | `upload_max_filesize` | ≥ 10M | Ya |
| 17 | `post_max_size` | ≥ 10M | Ya |
| 18 | `memory_limit` | ≥ 256M | Ya |
| 19 | Koneksi SMTP | Dapat dihubungi | Opsional |
| 20 | Web server | Apache 2.4+ atau Nginx 1.18+ | Informasi |

Node.js tidak diperiksa karena tidak dibutuhkan pada server produksi.

### C.2 Langkah installer

1. Buka `/install` pada instalasi baru.
2. Compatibility check; seluruh item wajib harus lulus.
3. Isi APP_NAME, APP_URL, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD, MAIL_*, SANCTUM_STATEFUL_DOMAINS, dan SESSION_DOMAIN.
4. Uji koneksi database.
5. Laravel menulis `.env` dengan permission aman; rahasia tidak ditampilkan ulang.
6. Jalankan migrasi dan seeder melalui proses installer terbatas atau berikan instruksi CLI yang jelas.
7. Buat akun Ketua RW pertama.
8. Isi profil RW awal.
9. Buat lock instalasi secara atomik.
10. Arahkan pengguna ke login; `/install` berikutnya mengembalikan 404/403.

### C.3 Setelah installer selesai

- Ketua RW login dan mengganti kata sandi bila diminta.
- Ketua RW mengatur RT, pengurus, iuran, kategori kas, surat, kegiatan, bansos, dan konfigurasi lain.
- Halaman status sistem menampilkan informasi nonrahasia.
- `/api/health` dapat dipantau.
- Upgrade dan restore mengikuti panduan pemeliharaan; jangan membuka kembali installer.

## Lampiran D — Traceability Prioritas MVP

| Area | ID rentang | Tahap utama |
|---|---|---|
| Installer dan autentikasi | SYS-01..06, AUT-01..06 | 1 |
| Wilayah dan kependudukan | WRG-01..08 | 1 |
| Iuran dan pembayaran | IUR-01..11 | 2 |
| Kas RW/RT | KAS-01..10 | 2 |
| Surat | SRT-01..08 | 3 |
| Artikel dan landing page | INF-01..04, UMK-01, PUB-01..03 | 4 |
| Kegiatan | KGT-01..08 | 4 |
| Ronda | TGS-01..05 | 4 |
| Aduan | ADU-01..05 | 4 |
| SOS | SOS-01..06 | 5 |
| DCC | DCC-01..05 | 5 |
| Bantuan sosial | BNS-01..10 | 5 |
| Health check/status sistem | SYS-07..10 | 5 |
| Inventaris dan buku tamu | INV-01..03, WRG-09..10 | P2 |

---

**Akhir dokumen PRD RT/RW Digital v1.5**

Dokumen ini menjadi baseline kebutuhan produk. Sebelum implementasi database dan backend, tim harus menurunkan dokumen ini menjadi SRS, ERD final, database schema/migration, API specification, UI/UX specification, deployment guide, dan test plan. Apabila ada perbedaan antara mockup frontend dan aturan bisnis dalam PRD, aturan bisnis dan hak akses pada PRD menjadi acuan.
