# PROJECT ANALYSIS — RT/RW DIGITAL

**Sumber analisis:** `PRD_RT_RW_Digital_v1.5.md`, `DATABASE_DESIGN_RT_RW_Digital_v1.5.md`, `schema_mysql_v1.5.sql`
**Tanggal analisis:** 26 Desember 2026
**Status:** Baseline Phase 0 — hasil pembacaan penuh dokumen

Dokumen ini merangkum hasil pembacaan PRD v1.5 beserta keputusan nyata yang dipakai
untuk membangun fondasi repositori. PRD tetap menjadi sumber kebenaran kebutuhan produk;
dokumen ini tidak mengubah PRD.

---

## 1. Ringkasan Produk

RT/RW Digital adalah PWA untuk mengelola administrasi dan pelayanan warga satu RW
(beberapa RT): data kependudukan, iuran, kas RT dan kas RW terpisah, surat pengantar,
artikel/UMKM, kegiatan, ronda, aduan, SOS, pemeriksaan konsistensi data (DCC), dan
bantuan sosial (BNS).

Keputusan produk yang dikunci (PRD §4.1):

| Komponen | Keputusan |
|---|---|
| Platform | PWA responsif (tanpa transaksi offline) |
| Cakupan | Satu RW + beberapa RT per instalasi |
| Akun warga | Hybrid: klaim mandiri atau dibuat pengurus; **satu akun utama per KK** (MVP) |
| Keuangan | Kas RW dan setiap Kas RT adalah buku kas terpisah; setoran antar-kas = transfer tertaut |
| Database | **MySQL 8.0.16+ — satu-satunya database yang didukung** (keputusan pemilik produk, ADR-0002; PRD v1.5 masih menyebut opsi MariaDB 10.6+ dan tidak diubah) |
| Frontend | Next.js App Router + TypeScript, **static export** (tanpa Node.js runtime di server) |
| Backend | Laravel REST API + Laravel Sanctum (cookie/session SPA) |
| Deployment | LAMP/LEMP |
| Bahasa | Bahasa Indonesia; zona waktu tampilan Asia/Jakarta (DB UTC) |
| Instalasi | Web installer Laravel (`/install`) sebagai cara utama |

Ruang lingkup MVP: AUT, WRG, IUR, KAS, SRT, INF/PUB/UMK, KGT, TGS, ADU, SOS, DCC, BNS,
SYS (installer + health check). P2/future: WhatsApp API, payment gateway, OTP, multi-RW
(SaaS), integrasi DTKS, inventaris (INV), pendatang & buku tamu, akun login per anggota
keluarga (PRD §4.5–4.6).

---

## 2. Daftar Modul Aplikasi

| Kode | Modul | Prioritas | Ringkasan |
|---|---|---|---|
| AUT | Akun & Autentikasi | P0 (+P1/P2) | Login, registrasi klaim KK, akun bantuan pengurus, reset kata sandi, serah terima peran |
| WRG | Wilayah, Rumah, KK, Warga | P0 | RW/RT/rumah/KK/anggota, status warga, impor CSV/Excel, peristiwa warga |
| IUR | Iuran & Tagihan | P0 (+P1) | Jenis iuran, tagihan otomatis, pembayaran tunai/transfer, cicilan, alokasi, kredit KK |
| KAS | Kas RW & Kas RT | P0 (+P1) | Buku kas terpisah, kategori, transfer antar-kas tertaut, tutup buku, rekap, publikasi rekap RW |
| SRT | Administrasi Surat | P0 (+P1) | Jenis surat, slot lampiran, alur RT→RW, nomor resmi, PDF, revisi, arsip |
| INF/PUB/UMK | Artikel & Landing Page | P0 (+P1) | Artikel pengumuman/berita/UMKM, agenda publik, landing page, rekap Kas RW publik |
| KGT | Kegiatan & Notulensi | P0 (+P1) | Kegiatan, jadwal berulang, RSVP, kehadiran, dokumentasi, notulensi, tindak lanjut |
| TGS | Penugasan & Ronda | P1 (P2 umum) | Jadwal ronda manual per periode, penggantian, log kejadian, rekap kehadiran |
| ADU | Aduan Warga | P0 (+P1) | Aduan privat per RT, penerusan ke RW, tanggapan, status, rekap |
| SOS | Tombol Darurat | P1 | SOS ke pengurus RT/RW, status, log, histori pelapor (polling ≤30 detik) |
| DCC | Pemeriksaan Konsistensi Data | P1 | 12 aturan pemeriksaan harian di antrean, temuan, tinjau, ekspor CSV, notifikasi |
| BNS | Bantuan Sosial | P1 | Jenis bantuan, penandaan calon, usulan RT→RW, keputusan kelurahan (eksternal), realisasi |
| INV | Inventaris & Peminjaman | P2 | Aset, peminjaman, pengembalian (ditunda setelah MVP stabil) |
| SYS | Installer & Health Check | P0 (+P1) | Compatibility check, konfigurasi `.env`, migrasi, akun Ketua RW, lock, `/api/health`, status sistem |

---

## 3. Daftar Kebutuhan Fungsional

Prioritas: **P0** inti operasional; **P1** bagian MVP; **P2** ditunda setelah MVP stabil.
Daftar lengkap ada di PRD §7; berikut ringkasan per modul.

### 3.1 AUT — Akun & Autentikasi (PRD §7.1)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| AUT-01 | Login nomor HP/username + kata sandi; maks. 5 gagal / 15 menit per akun | P0 |
| AUT-02 | Registrasi mandiri klaim 1 KK terdata; menunggu verifikasi RT | P0 |
| AUT-03 | Pengurus membuat akun KK (kredensial acak, tampil sekali, wajib ganti) | P0 |
| AUT-04 | Wajib ganti kata sandi pada login pertama akun buatan pengurus | P0 |
| AUT-05 | Satu akun utama per KK; role pengurus tambahan pada akun yang sama | P0 |
| AUT-06 | Reset kata sandi oleh pengurus dengan proses tercatat | P0 |
| AUT-07 | Serah terima peran pengurus + riwayat masa jabatan | P1 |
| AUT-08 | OTP / verifikasi SMS/WA | P2 |

### 3.2 WRG — Wilayah, Rumah, KK, Warga (PRD §7.2)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| WRG-01 | Kelola RW, RT, rumah, KK, anggota keluarga | P0 |
| WRG-02 | Status warga: tetap, kontrak/sewa, sementara, pindah, meninggal | P0 |
| WRG-03 | Pencarian & filter RT/status/KK | P0 |
| WRG-04 | Impor Excel/CSV dengan pratinjau & validasi per baris | P0 |
| WRG-05 | Ekspor data warga sesuai kewenangan | P1 |
| WRG-06 | Catat kelahiran (anggota baru + dokumen) | P1 |
| WRG-07 | Catat kematian (status + dampak tagihan) | P1 |
| WRG-08 | Catat pindah masuk/keluar | P1 |
| WRG-09 | Pendataan pendatang | P2 |
| WRG-10 | Buku tamu menginap | P2 |

### 3.3 IUR — Iuran & Tagihan (PRD §7.3)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| IUR-01 | Konfigurasi jenis iuran, nominal, periode, target KK/RT, akun penerimaan | P0 |
| IUR-02 | Tagihan otomatis per KK per periode (idempotent) | P0 |
| IUR-03 | Pembayaran tunai/transfer; status belum bayar, sebagian, lunas, menunggu verifikasi | P0 |
| IUR-04 | Unggah bukti transfer; verifikasi bendahara sesuai rekening tujuan | P0 |
| IUR-05 | Riwayat pembayaran per KK & daftar tunggakan per RT | P0 |
| IUR-06 | Koreksi pembayaran wajib alasan + audit log (tanpa hapus histori) | P0 |
| IUR-07 | Cicilan sampai lunas | P0 |
| IUR-08 | Satu pembayaran melunasi beberapa tagihan (tunggakan tertua dulu; muka maks. 3 bulan; sisa jadi kredit) | P0 |
| IUR-09 | Iuran insidental (sekali jalan, target opsional, batas waktu) | P1 |
| IUR-10 | Setiap pembayaran tertaut ke kas penerima aktual (Kas RT atau Kas RW) | P0 |
| IUR-11 | Laporan iuran gabungan RW + rincian per RT | P0 |

### 3.4 KAS — Kas RW & Kas RT (PRD §7.4)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| KAS-01 | Buku kas & saldo terpisah untuk Kas RW dan setiap Kas RT | P0 |
| KAS-02 | Pemasukan/pengeluaran dengan kategori per kas | P0 |
| KAS-03 | Pembayaran iuran terverifikasi otomatis menghasilkan tepat 1 catatan kas | P0 |
| KAS-04 | Lampiran bukti/nota | P1 |
| KAS-05 | Rekap bulanan per kategori + ekspor PDF/Excel | P0 |
| KAS-06 | Isolasi kas antar-RT | P0 |
| KAS-07 | Bendahara RW melihat kas RT untuk rekonsiliasi tanpa hak ubah | P0 |
| KAS-08 | Transfer antar-kas: transaksi pasangan tertaut + status dana dalam perjalanan | P0 |
| KAS-09 | Penutupan periode kas + koreksi setelah tutup buku | P1 |
| KAS-10 | Publikasi rekap Kas RW (agregat, tanpa data pribadi) ke landing page | P0 |

### 3.5 SRT — Administrasi Surat (PRD §7.5)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| SRT-01 | Kelola jenis surat, template, format nomor, slot lampiran | P0 |
| SRT-02 | Pengajuan surat oleh warga/pengurus; lampiran diunggah per slot | P0 |
| SRT-03 | Semua surat melewati RT lalu RW | P0 |
| SRT-04 | Cetak PDF untuk tanda tangan basah RT & RW | P0 |
| SRT-05 | Catat penyelesaian setelah ditandatangani | P0 |
| SRT-06 | Warga melihat status, alasan penolakan, surat final | P0 |
| SRT-07 | Arsip, pencarian, filter, histori surat | P0 |
| SRT-08 | Pengajuan ulang mempertahankan berkas lama; hanya slot yang perlu diperbaiki diunggah ulang | P1 |

### 3.6 INF/PUB/UMK — Artikel & Landing Page (PRD §7.6)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| INF-01 | Artikel: judul, isi Markdown tersanitasi, foto utama opsional, tipe, visibilitas, draf/terbit | P0 |
| INF-02 | Feed artikel filter Semua/Pengumuman/Berita/UMKM | P0 |
| INF-03 | Agenda publik dari modul KGT | P0 |
| INF-04 | Notulensi rapat dibaca warga sesuai visibilitas | P1 |
| UMK-01 | Artikel UMKM tampil dengan badge UMKM (tanpa direktori/kontak/kategori khusus) | P1 |
| PUB-01 | Landing page: profil RW, RT, pengurus yang disetujui publikasi | P0 |
| PUB-02 | Landing page: artikel publik + agenda publik | P0 |
| PUB-03 | Landing page: rekap Kas RW bulanan per kategori tanpa data pribadi | P0 |

### 3.7 KGT — Kegiatan, Agenda, Notulensi (PRD §7.7)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| KGT-01 | Kelola kegiatan: jenis, waktu, lokasi, deskripsi, penyelenggara RT/RW | P0 |
| KGT-02 | Jadwal berulang untuk kegiatan rutin (tanpa duplikasi jadwal) | P1 |
| KGT-03 | RSVP/pendaftaran peserta | P1 |
| KGT-04 | Zona/tugas + penanggung jawab kerja bakti | P1 |
| KGT-05 | Pencatatan kehadiran manual | P1 |
| KGT-06 | Dokumentasi foto + catatan hasil | P1 |
| KGT-07 | Notulensi rapat + daftar tindak lanjut (penanggung jawab, tenggat, status) | P1 |
| KGT-08 | Rekap kehadiran per warga/KK dan jenis kegiatan | P1 |

### 3.8 TGS — Penugasan & Ronda (PRD §7.8)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| TGS-01 | Jadwal ronda manual per periode; default per KK, dapat per individu | P1 |
| TGS-02 | Warga melihat jadwal KK & mengajukan penggantian dengan alasan | P1 |
| TGS-03 | Pengurus RT menyetujui/menolak penggantian; perubahan tercatat | P1 |
| TGS-04 | Log kejadian ronda (waktu, pelapor, deskripsi, lampiran opsional) | P1 |
| TGS-05 | Rekap kehadiran ronda per KK/periode | P1 |
| TGS-06 | Penugasan umum selain ronda | P2 |

### 3.9 ADU dan SOS (PRD §7.9–7.10)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| ADU-01 | Kirim aduan: kategori, uraian, lokasi, foto opsional | P0 |
| ADU-02 | Aduan masuk RT asal; dapat diteruskan ke RW | P0 |
| ADU-03 | Status diterima/diproses/selesai/ditolak (alasan wajib saat menolak/menutup) | P0 |
| ADU-04 | Tanggapan pengurus + riwayat untuk pelapor | P0 |
| ADU-05 | Rekap aduan per kategori/RT/status | P1 |
| SOS-01 | Tombol SOS dengan konfirmasi; jenis medis/keamanan/kebakaran/lainnya | P1 |
| SOS-02 | Notifikasi mendesak dashboard pengurus RT & RW (polling ≤30 detik) | P1 |
| SOS-03 | Data SOS: pelapor, KK, alamat, jenis, catatan, waktu | P1 |
| SOS-04 | Status diterima → ditangani → selesai + catatan | P1 |
| SOS-05 | Histori SOS milik pelapor | P1 |
| SOS-06 | Pengurus melihat SOS aktif & riwayat per RT | P1 |

### 3.10 DCC, BNS, INV, SYS (PRD §7.11–7.14)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| DCC-01 | Pemeriksaan otomatis harian (antrean) + dapat dipicu manual | P1 |
| DCC-02 | 12 aturan pemeriksaan awal (duplikasi NIK/KK, KK tanpa kepala, dst.) | P1 |
| DCC-03 | Temuan ditinjau, ditandai, diperbaiki sesuai kewenangan | P1 |
| DCC-04 | Laporan temuan per RT/RW + ekspor CSV | P1 |
| DCC-05 | Notifikasi ke pengurus RT atas temuan baru | P1 |
| BNS-01–10 | Jenis bantuan; penandaan calon; atribut kelayakan terbatas; usulan RT→RW; verifikasi RW; catat keputusan kelurahan (nomor/tanggal/dokumen); riwayat per KK; realisasi; warga lihat status KK sendiri; histori status | P1 |
| INV-01–03 | Aset, peminjaman, pengembalian | P2 |
| SYS-01 | Compatibility check (PHP ≥8.3, ekstensi, **MySQL ≥ 8.0.16 — MariaDB ditolak, ADR-0002**, izin tulis, upload, memori, web server) | P0 |
| SYS-02 | Form konfigurasi `.env` via web + uji koneksi DB & SMTP opsional | P0 |
| SYS-03 | Pembuatan akun Ketua RW pertama | P0 |
| SYS-04 | Pengisian profil RW awal | P0 |
| SYS-05 | Migrasi/seeder via installer terbatas atau instruksi CLI | P0 |
| SYS-06 | Kunci installer setelah selesai (404/403 untuk semua akses) | P0 |
| SYS-07 | Endpoint `/api/health` | P1 |
| SYS-08 | Halaman status sistem (Ketua RW) | P1 |
| SYS-09 | Perubahan `.env` pascainstalasi hanya lewat server | P1 |
| SYS-10 | Panduan upgrade tanpa mengubah data | P1 |

---

## 4. Role dan Hak Akses

Peran aplikasi (PRD §6.1). **Pengelola teknis** bekerja di luar aplikasi (server, installer,
backup) dan tidak otomatis memiliki akses data warga. **Publik** hanya melihat landing page,
artikel publik, agenda publik, pengurus yang dipublikasikan, dan rekap Kas RW terpublikasi.

| Peran | Cakupan | Tanggung jawab utama |
|---|---|---|
| Ketua RW | RW | Admin operasional: profil wilayah, pengurus, hak akses, konfigurasi, persetujuan surat, artikel, bansos, pengawasan, status sistem |
| Sekretaris RW | RW | Data warga, surat, artikel, agenda, notulensi, konfigurasi jenis surat/lampiran, pencatatan hasil keputusan bansos |
| Bendahara RW | RW | Jenis iuran, tagihan RW, Kas RW, laporan, transfer masuk/keluar RW, rekonsiliasi baca-saja Kas RT |
| Ketua RT | RT sendiri | Data RT-nya, verifikasi akun KK, persetujuan surat, aduan, usulan bansos, penugasan ronda RT-nya |
| Sekretaris RT | RT sendiri | Input warga, proses surat, artikel RT, kegiatan, ronda, notulensi, tindak lanjut RT |
| Bendahara RT | RT sendiri | Penagihan & pencatatan pembayaran, Kas RT, kirim/konfirmasi transfer |
| Warga (akun KK) | KK sendiri | Profil & anggota KK, tagihan, pembayaran, surat, artikel, agenda, penggantian ronda, aduan, SOS, status bansos KK |
| Publik | — | Landing page, artikel/agenda publik, rekap Kas RW terbit |

Aturan akses inti (PRD §6.2):

1. Pengurus RT hanya melihat/mengubah data RT-nya; pengecualian hanya ringkasan yang dibuka eksplisit untuk RW.
2. Satu akun utama per KK; akun hanya mengelola anggota KK yang ditautkan.
3. NIK/KK dan data identitas inti terenkripsi; perubahan oleh warga butuh verifikasi pengurus.
4. Pergantian Ketua RW memindahkan peran admin dan mencabut akses pejabat lama; riwayat masa jabatan disimpan.
5. Aduan milik RT asal; RW dapat melihat, menanggapi, menutup.
6. Bansos: RT menandai/mengusulkan → RW verifikasi/teruskan → kelurahan menetapkan (di luar sistem) → RW mencatat hasil. **Tidak ada aksi menetapkan penerima oleh RT/RW.**
7. Kas RT terisolasi per RT; Bendahara RW hanya baca untuk rekonsiliasi.
8. SOS hanya untuk pelapor, pengurus RT terkait, pengurus RW; tidak pernah tampil publik.
9. Lampiran surat di private storage; akses hanya pemohon + pengurus berwenang; berkas revisi lama disimpan.
10. Installer hanya aktif sebelum lock; setelah terkunci semua endpoint instalasi menolak.
11. **Otorisasi ditegakkan di Laravel Policy pada setiap endpoint**; proteksi route/menu di frontend hanya UX tambahan.

Matriks lengkap per resource ada di PRD §6.3 (L/B/U/H/S/V per peran, dengan batas "RT sendiri").

---

## 5. Aturan Bisnis Penting

1. **Model akun hybrid**: data KK diimpor pengurus → warga klaim KK (pencocokan identitas, data sensitif dimasking) → status `pending` sampai diverifikasi Ketua/Sekretaris RT → persetujuan mengisi `users.household_id` dan mengaktifkan akun dalam satu transaksi DB. KK yang belum ada → permohonan `new_household`. Akun bantuan pengurus: kata sandi acak tampil sekali, disimpan sebagai hash, `must_change_password = 1`. Tidak ada OTP di MVP.
2. **Keuangan terpisah**: kas RW dan tiap kas RT adalah buku kas berbeda; saldo dihitung dari entri `posted`, bukan angka manual. Iuran dikonfigurasi di RW, tetapi uang masuk ke kas aktual penerima: tunai via RT → Kas RT; transfer ke rekening RW → Kas RW setelah verifikasi.
3. **Alur pembayaran**: bukti transfer belum diverifikasi = `pending_verification` (tidak menambah saldo, tidak melunasi tagihan). Verifikasi dalam satu transaksi: kunci baris tagihan (`SELECT ... FOR UPDATE`) → buat 1 `cash_entries` → alokasi ke tunggakan tertua → boleh buat tagihan maju maks. 3 bulan → kelebihan menjadi kredit KK (`household_credit_ledger`). Refund manual dengan otorisasi Bendahara RW + alasan + audit log. Koreksi memakai pembalikan, bukan hapus.
4. **Transfer antar-kas tertaut**: saat `sent` → entri `transfer_out` di kas sumber (saldo sumber berkurang, tercatat sebagai dana dalam perjalanan). Saat penerima konfirmasi → entri `transfer_in` di kas tujuan. Kedua entri memakai `transfer_id` sama; laporan gabungan tidak menghitungnya sebagai pendapatan/beban. Transfer ditolak/dibatalkan setelah dikirim wajib pembalikan tercatat.
5. **Tutup buku per akun per bulan**; transaksi mundur setelah tutup ditolak kecuali periode dibuka kembali oleh pejabat berwenang dengan alasan.
6. **Surat**: `request_id` permanen; `revision_number` bertambah; nomor surat resmi baru dialokasikan saat status siap tanda tangan, atomik dengan `SELECT ... FOR UPDATE` pada `letter_number_sequences`. Alur: `Diajukan → Disetujui RT → Disetujui RW/Siap Tanda Tangan → Dicetak → Ditandatangani → Selesai`; alternatif: `Perlu Perbaikan`, `Ditolak RT`, `Ditolak RW`, `Dibatalkan`. Surat ditolak RT tidak diteruskan. Slot lampiran: 1 berkas aktif per slot per revisi; KTP dan KK slot berbeda; validasi tipe/ukuran di frontend dan wajib diulang backend; berkas lama tidak ditimpa.
7. **Artikel**: satu tabel `articles`, tipe `announcement|news|umkm`, visibilitas `public|residents|rt_specific` (`rt_specific` wajib `rt_id`). Konten Markdown disanitasi; tanpa MDX/JSX. Landing page hanya artikel `published` + `public`.
8. **Kegiatan vs ronda**: entitas berbeda, UI disatukan di halaman "Agenda & Ronda" (tab Kegiatan & Ronda). Ronda & jadwal tidak tampil di landing page. Penugasan ronda manual (bukan otomatis).
9. **Aduan & SOS**: privat per RT asal; SOS memakai polling ≤30 detik pada dashboard terbuka + penanda menetap sampai ditangani; UI wajib menyatakan SOS bukan layanan darurat resmi; tidak ada panggilan otomatis ke 110/119.
10. **Bansos**: atribut kelayakan di tabel terpisah; status `ditetapkan_kelurahan`/`tidak_ditetapkan` hanya setelah ada referensi keputusan (nomor + tanggal); ekspor dibatasi & diaudit.
11. **DCC**: 12 aturan (NIK/KK duplikat, KK tanpa kepala, anggota tanpa KK, KK tanpa rumah, rumah tanpa KK, warga pindah/meninggal bertagihan, KK nonaktif bertagihan, tanggal lahir tidak wajar, hubungan keluarga invalid, format HP, akun KK ganda). Temuan = peringatan, bukan blokir; `finding_key` deterministik agar scan berulang tidak duplikat; jalan di antrean.
12. **Privasi identitas**: NIK/KK disimpan terenkripsi + HMAC blind index deterministik; kunci terpisah dari APP_KEY & tidak disimpan di database; masking default; tidak ditulis ke log/URL/error.
13. **Installer**: `/install` ditangani Laravel; compatibility check → konfigurasi `.env` (uji koneksi DB dulu) → migrasi/seeder terbatas (tanpa shell bebas) → akun Ketua RW pertama → profil RW → lock atomik. Setelah lock → 404/403. `.env` target permission 600; rahasia tidak ditampilkan ulang/dicatat.
14. **Audit log** untuk autentikasi penting, perubahan identitas/peran, surat, transaksi, bansos, ekspor, SOS, installer.
15. **Retensi** (usulan yang perlu disahkan): pindah 5 th, keuangan 10 th, bansos 5 th, SOS 2 th, artikel 3 th (PRD §12.6).

---

## 6. Relasi Database (ringkas — detail di DATABASE_REVIEW.md)

Skema v1.5 berisi **87 tabel**. Pengelompokan domain (Database Design §4):

| Domain | Tabel | Relasi kunci |
|---|---|---|
| Wilayah | `rws`, `rts`, `houses` | `rts.rw_id → rws`; `houses.rt_id → rts`; unique `rts(rw_id, rt_number)` |
| Kependudukan | `households`, `residents`, `resident_events`, `resident_documents` | `households(rt_id → rts, house_id → houses, head_resident_id → residents)`; `residents(household_id nullable → households)`; `users.household_id UNIQUE`; NIK/KK unik per RW via HMAC |
| Akun & organisasi | `users`, `roles`, `user_roles`, `kk_claims`, `organization_positions`, `officer_terms` | `user_roles(user, role, rw, rt, valid_from/until, status)`; `kk_claims` punya 2 kunci unik nullable (`active_household_id`, `active_claim_hmac`) sebagai lock klaim aktif |
| File & sistem | `stored_files`, `settings`, `notifications`, `audit_logs`, + tabel framework (`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`) | `stored_files` di private disk; semua FK ke file memakai `file_id → stored_files` |
| Iuran | `due_types`, `due_type_rt_targets`, `due_type_household_targets`, `due_type_cash_accounts`, `dues`, `payments`, `payment_allocations`, `household_credit_ledger`, `credit_allocations`, `payment_logs` | `dues` unique `(due_type_id, household_id, period_key)`; `payments.cash_entry_id UNIQUE`; `payments.cash_account_id → cash_accounts`; `payment_allocations(payment_id, due_id)` unik & `allocation_order` unik per payment |
| Kas | `cash_accounts`, `cash_categories`, `cash_entries`, `cash_transfers`, `cash_transfer_logs`, `cash_period_closings`, `cash_reports`, `cash_report_lines` | `cash_accounts(scope_type rw/rt, rt_id nullable, CHECK scope)`; `cash_entries(cash_account_id, transfer_id, source_type/source_id unik, reversal_of_id)`; `cash_transfers(source/destination account, source_entry_id, destination_entry_id)` dua arah FK ke `cash_entries` |
| Surat | `letter_types`, `letter_type_attachments`, `letter_templates`, `letter_number_sequences`, `letter_requests`, `letter_revisions`, `letter_attachments`, `letter_approvals`, `letter_issued_documents`, `letter_logs` | `letter_requests → households, letter_types, rts`; `letter_revisions(letter_request_id, revision_no unik)`; `letter_attachments(revision, slot unik, stored_file, source_attachment_id self-FK)`; `letter_issued_documents(letter_request_id unik, nomor & urutan unik per RW/jenis/tahun)` |
| Artikel | `articles` | unique `(rw_id, slug)`; CHECK tipe/visibilitas/status + `rt_specific ⇒ rt_id NOT NULL` |
| Kegiatan | `activity_series`, `activities`, `activity_zones`, `activity_registrations`, `activity_attendances`, `activity_photos`, `activity_followups`, `minutes` | `activities(series_id, rw_id, rt_id)`; registrasi & kehadiran XOR KK/individu via CHECK |
| Ronda | `task_types`, `tasks`, `task_assignments`, `task_swaps`, `task_logs` | `task_assignments` XOR KK/individu; `task_swaps → task_assignments` |
| Aduan & SOS | `complaints`, `complaint_attachments`, `complaint_logs`, `sos_requests`, `sos_logs` | nomor unik per RW; status CHECK; log status per entitas |
| DCC | `data_consistency_rules`, `data_consistency_findings` | 12 rule di-seed; `finding_key UNIQUE` deterministik |
| Bansos | `social_aid_types`, `social_aid_eligibility`, `social_aid_marks`, `social_aid_applications`, `social_aid_decisions`, `social_aid_decision_items`, `social_aid_distributions`, `social_aid_logs` | `social_aid_applications` unik per (jenis, KK); `social_aid_decision_items.application_id UNIQUE` (satu keputusan per aplikasi) |
| P2 | `newcomers`, `visitors`, `assets`, `asset_loans` | disiapkan, tidak dipakai MVP |
| Import | `data_import_batches`, `data_import_rows` | pratinjau & validasi per baris impor |

ERD per domain (Mermaid) ada di `DATABASE_DESIGN_RT_RW_Digital_v1.5.md` §5.

---

## 7. Ketergantungan Antarmodul

```text
SYS (installer, lock, /api/health)
 └─► AUT (akun, role, policy) ──► WRG (RW, RT, rumah, KK, warga)
                                     ├─► IUR (tagihan, pembayaran) ──► KAS (kas RW/RT, transfer, laporan)
                                     │        └─► pembayaran membuat 1 cash_entries pada kas penerima
                                     ├─► SRT (surat: butuh KK/RT, lampiran → stored_files)
                                     ├─► KGT (kegiatan, RSVP, kehadiran, notulensi)
                                     ├─► TGS (ronda: butuh KK/individu per RT)
                                     ├─► ADU & SOS (per KK/RT; notifikasi ke pengurus)
                                     ├─► BNS (per KK/RT; keputusan eksternal)
                                     └─► DCC (memeriksa kualitas data warga, tagihan, akun)
INF/PUB/UMK (artikel & landing page) ◄── KGT (agenda publik), KAS (rekap Kas RW terbit), WRG (profil/pengurus)
```

Urutan ketergantungan yang disarankan untuk implementasi:
`fondasi DB + AUT → WRG → IUR → KAS → SRT → KGT/TGS → ADU/SOS → DCC → BNS → INF/PUB/UMK`,
dengan SYS installer dibangun setelah lapisan dasar DB/AUT tersedia.

---

## 8. Persyaratan Teknis (PRD §10, §13)

| Aspek | Persyaratan |
|---|---|
| Runtime server | PHP ≥ 8.3 + ekstensi `pdo_mysql, mbstring, xml, curl, zip, gd, fileinfo, openssl, bcmath, intl`; Apache ≥2.4 atau Nginx ≥1.18; PHP-FPM; **tanpa Node.js** di produksi |
| Database | **MySQL 8.0.16+ saja** (ADR-0002 MySQL-only; MariaDB tidak dipakai); InnoDB; `utf8mb4` |
| Frontend | Next.js App Router + TypeScript + Tailwind + shadcn/ui; **static export** (`out/`); tanpa SSR/ISR/Server Actions/Middleware; halaman dinamis via query param (mis. `/letters/detail?id=…`) |
| Auth | Sanctum cookie/session SPA satu top-level domain; CSRF cookie; tidak menyimpan token di localStorage |
| API | REST/JSON, versioning `/api/v1`, pagination default 25, whitelist filter/sort, format respons konsisten, request ID, rate limit endpoint sensitif, audit event |
| File | Private storage di luar web root; validasi MIME dari konten; JPG/PNG/WEBP ≤2MB, PDF ≤5MB default; nama disamarkan; akses via endpoint berotorisasi |
| Keamanan | HTTPS wajib; password Argon2id/bcrypt; login gagal 5×/15 menit; CSRF; Policy per wilayah; validasi backend; installer terkunci |
| Kinerja | API read p95 <500ms; landing <3 detik; 500 KK & 2.000 warga; health check <1 detik; DCC ≤5 menit untuk 2.000 warga |
| UI | Mobile-first ≥360px; font isi ≥16px; tombol ≥44×44px; WCAG 2.1 AA; tanggal `DD-MM-YYYY`; uang `Rp1.234.567`; status tidak hanya warna |
| Backup | Harian off-server; retensi 14 harian + 3 bulanan; RPO 24 jam; RTO 4 jam; uji restore per 3 bulan |
| Installer | Compatibility check ≤30 detik; uji DB ≤5 detik; lock → 404/403 ≤200ms |
| Timezone | DB menyimpan UTC, tampilan Asia/Jakarta |

---

## 9. Acceptance Criteria Utama

PRD mendefinisikan acceptance criteria per kebutuhan (PRD §7) dan syarat selesai per tahap
(PRD §15). Ringkasan gerbang kualitas per tahap:

| Tahap | Isi | Syarat selesai |
|---|---|---|
| 1. Fondasi | Installer, autentikasi, role, wilayah, rumah, KK, warga, registrasi hybrid, peristiwa warga | Installer berjalan di lingkungan bersih dan terkunci; klaim KK/akun dibantu berhasil; akses lintas RT ditolak |
| 2. Iuran & Keuangan | Jenis iuran, tagihan, pembayaran, alokasi, kredit, Kas RW/RT, transfer tertaut, laporan & rekonsiliasi | Pembayaran cocok dengan tagihan dan kas penerima; Kas RT terisolasi; transfer tidak menggandakan nilai; laporan cocok dengan data uji |
| 3. Surat | Template, nomor, slot lampiran, alur RT→RW, PDF, revisi, arsip | Permohonan ≥2 lampiran selesai; pengajuan ulang mempertahankan berkas; nomor resmi hanya saat siap tanda tangan |
| 4. Artikel, Kegiatan, Ronda, Aduan, Landing | Artikel, feed, kegiatan, RSVP, ronda, notulensi, aduan, halaman publik | Feed terfilter; Agenda & Ronda berfungsi; tidak ada data pribadi di publik; aduan tertelusur |
| 5. Layanan Tambahan | SOS, DCC, BNS, health check, status sistem | SOS tampil ≤30 detik di dashboard aktif; temuan DCC dapat ditinjau; BNS mencatat keputusan kelurahan; health check berfungsi |
| 6. Pilot & UAT | Pilot 1 RT 2 minggu, pelatihan, perbaikan, deployment final | Pengurus mandiri menyelesaikan tugas dasar; seluruh AC P0 lulus; tidak ada cacat tinggi terbuka |

Contoh AC kuantitatif penting: IUR-03 (tagihan Rp50.000 dibayar Rp30.000 → status sebagian,
sisa Rp20.000); KAS-08 (transfer Rp500.000 RT→RW mengurangi saldo RT saat dikirim, dana dalam
perjalanan, menambah saldo RW setelah diterima, laporan gabungan tidak dobel); SRT-02 (tombol
kirim nonaktif bila slot wajib kosong; tipe/ukuran salah ditolak); SOS-02 (≤30 detik);
AUT-01 (5 kegagalan/15 menit ditolak sementara); WRG-04 (pratinjau impor, baris invalid ditolak
dengan alasan tanpa duplikasi identitas).

---

## 10. Potensi Inkonsistensi (temuan audit dokumen)

Detail dan rekomendasi lengkap ada di `docs/DATABASE_REVIEW.md` (§Temuan). Ringkasan:

| # | Temuan | Sumber | Dampak |
|---|---|---|---|
| I-01 | Status `letter_requests.current_status` di SQL tidak memuat `rt_rejected`, `printed`, `cancelled` seperti istilah PRD (Ditolak RT, Dicetak, Dibatalkan) | PRD §7.5 vs SQL CHECK | Mapping status harus diputuskan sebelum modul SRT (Phase 3) |
| I-02 | Role `petugas_keamanan` di-seed di SQL, tidak ada di PRD §6.1/§6.3 | SQL vs PRD | Hak akses role ini belum terdefinisi |
| I-03 | Tabel `personal_access_tokens` (Sanctum) tidak ada dalam 87 tabel | SQL vs kebutuhan Sanctum | Ditambahkan sebagai tabel dukungan framework (sudah dibuat via `install:api`) |
| I-04 | `letter_types.template_body` vs tabel `letter_templates.template_content` | SQL internal | Dua sumber template; perlu ditetapkan mana yang kanonik |
| I-05 | Kolom `settings.is_secret` berisiko disalahgunakan menyimpan rahasia (PRD melarang) | SQL vs PRD §12.5 | Risiko keamanan; perlu kebijakan tegas |
| I-06 | Flag `approval_rt_required`/`approval_rw_required` pada `letter_types` berpotensi melanggar aturan "semua surat lewat RT lalu RW" | SQL vs PRD §6.2/§7.5 | Perlu semantik yang jelas (mis. hanya untuk tahapan tambahan) |
| I-07 | `users` tidak punya kolom `name` standar Laravel | SQL vs skeleton Laravel | Model `User` default harus disesuaikan di Phase 1 (sudah dicatat di roadmap) |
| I-08 | Pembahasan "uji skenario pada Bab 14 dokumen desain" (README paket ZIP) — dokumen desain hanya 11 bab | README ZIP vs dokumen | Referensi bab keliru; tidak memblokir |

---

## 11. Kebutuhan yang Belum Memiliki Spesifikasi Cukup

| # | Kebutuhan | Kondisi saat ini | Rekomendasi fase |
|---|---|---|---|
| U-01 | Format `recurrence_rule` kegiatan berulang (KGT-02) | Kolom `VARCHAR(255)` tanpa format baku | Tetapkan iCalendar RRULE subset atau format JSON di Phase 4 |
| U-02 | Pilihan library PDF surat & laporan | Belum ditetapkan di PRD | Putuskan di Phase 2/3 (kandidat: dompdf/barryvdh, atau Browsershot ditolak karena butuh Node) |
| U-03 | Pilihan library ekspor Excel | Belum ditetapkan | Putuskan di Phase 2 (kandidat: openspout / maatwebsite/excel) |
| U-04 | Sanitizer Markdown artikel (whitelist) | Disebut "disanitasi" tanpa daftar tag | Tetapkan whitelist di Phase 4 + uji XSS |
| U-05 | Mekanisme `settings` key yang dipakai (key, tipe, nilai awal) | Tabel tersedia, daftar key belum ada | Definisikan daftar key di Phase 1/2 |
| U-06 | Skema notifikasi in-app (jenis, penerima, polling vs queue) | ✅ **Keputusan desain disetujui Product Owner (Phase 1A.3e):** kanal MVP hanya in-app; satu baris per penerima; jenis awal `sos.created` & `dcc.finding_created`; penerima SOS pengurus aktif RT asal + pengurus RW, DCC pengurus aktif RT terkait; prioritas SOS `urgent`, DCC `normal`; status baca via `read_at` (membuka daftar tidak otomatis menandai terbaca); tanpa auto-delete sebelum kebijakan retensi U-11; WhatsApp/SMS/email/push/WebSocket/SSE di luar MVP. Tabel `notifications` + model `Notification` sudah diimplementasikan (migration + model + test); mekanisme kirim belum | Implementasi mekanisme (dispatcher/pengiriman, polling dashboard ≤30 dtk, queue worker, API notifikasi) ditunda ke fase Service/API |
| U-07 | Format `.env` yang ditulis installer & daftar field form | Alur ada, daftar field final belum | Tetapkan di Phase 1 (SYS-02) |
| U-08 | Kebijakan reset kata sandi via SMTP (template email, token lifetime) | Disebut sebagai ketergantungan | Ikuti default Laravel password broker; dokumentasikan Phase 1 |
| U-09 | Jadwal DCC harian (jam berapa, timezone) & retensi temuan | Belum ada | Tetapkan di Phase 5 (mis. 02:00 Asia/Jakarta → setara UTC) |
| U-10 | Format & isi ekspor CSV DCC | Kolom disebut di AC DCC-04 | Konkretkan saat implementasi Phase 5 |
| U-11 | Kebijakan retensi final (PRD §12.6 masih usulan) | Perlu pengesahan pengelola data | Sahkan sebelum produksi |
| U-12 | Kategori kas awal & jenis iuran contoh | Contoh ada di PRD §7.4, bukan seed final | Jadikan konfigurasi RW, seed contoh di Phase 2 |
| U-13 | Destination backup off-server | Disebut "di luar server" | Tetapkan media (S3/rsync/Cloud) saat deployment Phase 6 |
| U-14 | Istilah "rekap Kas RW yang disamarkan" di landing (PRD §4.3.10 vs KAS-10) | KAS-10 menyatakan agregat per kategori tanpa data pribadi | Gunakan definisi KAS-10 (agregat) — catat sebagai klarifikasi |







