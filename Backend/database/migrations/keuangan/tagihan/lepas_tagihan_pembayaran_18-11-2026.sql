-- Pelepasan tabel lama tagihan_pembayaran setelah digabung ke tabel tagihan (18-11-2026). SQL biasa.
-- Pilih database aplikasi di phpMyAdmin.
--
-- JALANKAN HANYA SETELAH:
--   1. migrasi_gabung_tagihan_18-11-2026.sql dijalankan (langkah 1-4);
--   2. KODE 18-11-2026 SUDAH TERPASANG di hosting; kode baru tidak lagi menulis ke tagihan_pembayaran;
--   3. halaman Tagihan dicoba: daftar tampil, detail memuat riwayat, bayar cicilan tercatat, hapus tagihan tanpa pembayaran.
-- Berkas ini tidak menghapus data: hanya mengganti nama tabel lama. Mengembalikannya semudah RENAME balik.

-- Langkah 1: ulangi migrasi salin (langkah 3 berkas migrasi) bila perlu, lalu periksa. Kedua pasang angka harus sama.
SELECT
  (SELECT COUNT(*) FROM `tagihan_pembayaran`) AS baris_lama,
  (SELECT COUNT(*) FROM `tagihan` WHERE `induk_id` IS NOT NULL) AS baris_baru,
  (SELECT COALESCE(SUM(`nominal`), 0) FROM `tagihan_pembayaran`) AS nominal_lama,
  (SELECT COALESCE(SUM(`nominal_bayar`), 0) FROM `tagihan` WHERE `induk_id` IS NOT NULL) AS nominal_baru;

-- Langkah 2: jalankan HANYA bila angka di atas sama (baris_baru boleh lebih besar karena cicilan baru setelah kode terpasang;
-- yang tidak boleh adalah baris_baru atau nominal_baru LEBIH KECIL dari angka lama).
RENAME TABLE `tagihan_pembayaran` TO `tagihan_pembayaran_lama`;

-- Langkah 3 (opsional, jauh hari setelah yakin semuanya aman): buang tabel lama dan penanda migrasi.
-- DROP TABLE `tagihan_pembayaran_lama`;
-- ALTER TABLE `tagihan` DROP INDEX `uk_tagihan_asal_bayar`, DROP COLUMN `asal_pembayaran_id`;
