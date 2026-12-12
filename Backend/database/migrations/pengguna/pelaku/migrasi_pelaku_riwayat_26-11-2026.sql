-- Migrasi 26-11-2026: kolom PELAKU (users_id) pada mutasi_kas dan riwayat_stok, untuk kolom "Oleh" di halaman Mutasi Kas dan Riwayat Stok.
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL). AMAN DIULANG; tidak ada baris yang diubah atau dihapus.
--
-- Hasil pemeriksaan kamus data (PDF 26-11-2026): hanya pemesanan.users_id dan riwayat_pemesanan.users_id (juga tagihan.users_id) yang menyimpan
-- user. mutasi_kas dan riwayat_stok TIDAK punya penanda pelaku, jadi ditambahkan di sini. Riwayat Transaksi tidak perlu kolom baru: kasirnya
-- sudah dibaca dari riwayat_pemesanan.users_id (aksi 'dibayar' / 'piutang_lunas').
--
-- Catatan lama (sebelum migrasi) tetap NULL dan tampil "-"; khusus baris mutasi yang berasal dari penjualan, halaman Mutasi Kas mengisi
-- "Oleh" dari kasir pembayarannya. JALANKAN SEBELUM mengunggah kode 26-11-2026: kode baru tetap jalan tanpa kolom ini (tanpa "Oleh").

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'users_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `mutasi_kas` ADD COLUMN `users_id` INT(11) NULL DEFAULT NULL, ADD INDEX `idx_mutasi_users` (`users_id`)',
  'SELECT ''mutasi_kas.users_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'users_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `riwayat_stok` ADD COLUMN `users_id` INT(11) NULL DEFAULT NULL, ADD INDEX `idx_rs_users` (`users_id`)',
  'SELECT ''riwayat_stok.users_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Kunci asing (TERAKHIR; boleh dilewati bila error 1215 / 1005). User dihapus -> pelaku menjadi NULL, riwayatnya tetap.
SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND CONSTRAINT_NAME = 'fk_mutasi_users');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `mutasi_kas` ADD CONSTRAINT `fk_mutasi_users` FOREIGN KEY (`users_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
  'SELECT ''fk_mutasi_users sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND CONSTRAINT_NAME = 'fk_rs_users');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `riwayat_stok` ADD CONSTRAINT `fk_rs_users` FOREIGN KEY (`users_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
  'SELECT ''fk_rs_users sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- PERIKSA (hasil yang diharapkan di komentar)
SHOW COLUMNS FROM `mutasi_kas`   WHERE Field = 'users_id';   -- 1 baris: int(11) NULL
SHOW COLUMNS FROM `riwayat_stok` WHERE Field = 'users_id';   -- 1 baris: int(11) NULL
SELECT COUNT(*) AS mutasi_tanpa_pelaku FROM `mutasi_kas` WHERE users_id IS NULL;     -- = jumlah baris lama (belum ada pelaku)
