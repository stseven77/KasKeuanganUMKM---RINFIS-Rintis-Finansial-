-- Migrasi 05-12-2026: penurunan paket yang MENGUNCI, tidak menghapus (PenurunanPaketService).
-- SQL biasa + PREPARE, AMAN DIULANG, TIDAK menghapus / mengubah data yang ada.
-- JALANKAN SEBELUM mengunggah kode 05-12-2026. Tanpa migrasi ini ubah paket tetap jalan seperti biasa
-- (PenurunanPaketService mencatat galat di log dan melewati penguncian), tetapi toko / staf tidak ikut terkunci.
--
-- Isi:
--   1. pengguna.dinonaktifkan_paket (TINYINT 0/1): 1 = akun dinonaktifkan OTOMATIS oleh turun paket, sehingga saat paket
--      naik lagi hanya akun bertanda 1 yang diaktifkan kembali. Akun yang dinonaktifkan owner secara manual tetap 0.
--   2. toko.terkunci_paket (TINYINT 0/1): 1 = toko melebihi batas toko paket; hanya-baca (tidak bisa transaksi / pesanan baru).

-- 1. pengguna.dinonaktifkan_paket
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'dinonaktifkan_paket');
SET @sql := IF(@ada > 0, 'SELECT ''pengguna.dinonaktifkan_paket sudah ada'' AS info',
  'ALTER TABLE `pengguna` ADD COLUMN `dinonaktifkan_paket` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status_akun`');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. toko.terkunci_paket
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'toko' AND COLUMN_NAME = 'terkunci_paket');
SET @sql := IF(@ada > 0, 'SELECT ''toko.terkunci_paket sudah ada'' AS info',
  'ALTER TABLE `toko` ADD COLUMN `terkunci_paket` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status_operasional`');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- PERIKSA: dua baris, masing-masing berisi nama kolomnya.
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'dinonaktifkan_paket') OR (TABLE_NAME = 'toko' AND COLUMN_NAME = 'terkunci_paket'));
