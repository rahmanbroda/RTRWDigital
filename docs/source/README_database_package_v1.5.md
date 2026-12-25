# RT/RW Digital v1.5 — Database Design Package

Package ini berisi:

1. `DATABASE_DESIGN_RT_RW_Digital_v1.5.md` — ERD per domain, ringkasan kamus data, aturan integritas, alur transaksi, keamanan, dan panduan Laravel.
2. `schema_mysql_v1.5.sql` — DDL baseline MySQL, 87 tabel, foreign key, index, CHECK constraints, serta seed awal role dan rule DCC.

Target DDL: MySQL 8.0.16+ dengan InnoDB dan utf8mb4. Jangan jalankan langsung pada database produksi sebelum review, uji instalasi bersih, dan uji backup/restore.

## Urutan penggunaan

1. Tinjau dokumen desain.
2. Buat database kosong dengan charset utf8mb4.
3. Jalankan DDL di database development/staging.
4. Jalankan pemeriksaan relasi dan uji skenario pada Bab 14 dokumen desain.
5. Konversi DDL menjadi Laravel migrations yang terurut dan dapat diuji.
6. Implementasikan Policy dan Service Layer untuk aturan bisnis lintas tabel.

