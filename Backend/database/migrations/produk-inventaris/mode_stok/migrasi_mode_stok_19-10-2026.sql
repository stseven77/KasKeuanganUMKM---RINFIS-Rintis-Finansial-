-- =====================================================================
-- MIGRASI 19-10-2026: Mode Stok (Otomatis / Catat Sendiri) + Riwayat Stok Produk
-- Prasyarat: migrasi_setengah_jadi.sql sudah dijalankan.
-- AMAN DIJALANKAN BERULANG: tiap perubahan dicek dulu (tidak error bila sudah ada).
-- WAJIB dijalankan di database yang DIPAKAI aplikasi (pilih database-nya dulu
-- di phpMyAdmin sebelum menjalankan). Backup dulu.
--
-- Riwayat stok produk disimpan di tabel yang SAMA (riwayat_stok):
--   baris bahan  : bahan_baku_id terisi, produk_id NULL
--   baris produk : bahan_baku_id NULL,   produk_id terisi
-- Jadi tidak ada tabel riwayat terpisah. Bila sebelumnya sempat dibuat tabel
-- riwayat_stok_produk, isinya dipindahkan lalu tabelnya dihapus.
-- =====================================================================

SET @db = DATABASE();

-- 1. resep_setengah_jadi.mode_stok
--    catat_sendiri : stok hanya bertambah lewat tombol Produksi (perilaku lama)
--    otomatis      : bila stok siap kurang, sistem membuat batch otomatis dari bahannya
SET @ada = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'resep_setengah_jadi' AND COLUMN_NAME = 'mode_stok'
);
SET @sql = IF(@ada = 0,
  'ALTER TABLE `resep_setengah_jadi` ADD COLUMN `mode_stok` ENUM(''catat_sendiri'', ''otomatis'') NOT NULL DEFAULT ''catat_sendiri'' AFTER `hasil_per_batch`',
  'SELECT ''resep_setengah_jadi.mode_stok sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. produk.mode_stok (hanya berarti untuk produk yang punya resep)
--    otomatis      : stok dihitung dari bahan; saat terjual bahan resep berkurang
--    catat_sendiri : stok produk dicatat sendiri (produk.stok) lewat "Catat Produksi"
SET @ada = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'produk' AND COLUMN_NAME = 'mode_stok'
);
SET @sql = IF(@ada = 0,
  'ALTER TABLE `produk` ADD COLUMN `mode_stok` ENUM(''otomatis'', ''catat_sendiri'') NOT NULL DEFAULT ''otomatis'' AFTER `satuan`',
  'SELECT ''produk.mode_stok sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. riwayat_stok.bahan_baku_id boleh NULL (baris riwayat milik produk tidak punya bahan)
SET @nullable = (
  SELECT IS_NULLABLE FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'bahan_baku_id'
);
SET @sql = IF(@nullable = 'NO',
  'ALTER TABLE `riwayat_stok` MODIFY COLUMN `bahan_baku_id` INT NULL',
  'SELECT ''riwayat_stok.bahan_baku_id sudah boleh NULL'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. riwayat_stok.produk_id (baru, NULL untuk baris bahan)
SET @ada = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'produk_id'
);
SET @sql = IF(@ada = 0,
  'ALTER TABLE `riwayat_stok` ADD COLUMN `produk_id` INT NULL AFTER `bahan_baku_id`, ADD KEY `idx_rs_produk` (`produk_id`), ADD CONSTRAINT `fk_riwayat_stok_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk`(`id`) ON DELETE CASCADE',
  'SELECT ''riwayat_stok.produk_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Bila sebelumnya sempat dibuat tabel riwayat_stok_produk: pindahkan isinya, lalu hapus
SET @tabel = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'riwayat_stok_produk'
);
SET @sql = IF(@tabel > 0,
  'INSERT INTO `riwayat_stok` (toko_id, bahan_baku_id, produk_id, jenis_pergerakan, jumlah, stok_sebelum, stok_sesudah, keterangan, created_at) SELECT toko_id, NULL, produk_id, jenis_pergerakan, jumlah, stok_sebelum, stok_sesudah, keterangan, created_at FROM `riwayat_stok_produk`',
  'SELECT ''tidak ada riwayat_stok_produk (tidak ada yang dipindahkan)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@tabel > 0,
  'DROP TABLE `riwayat_stok_produk`',
  'SELECT ''tabel riwayat_stok_produk tidak ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. PERIKSA HASIL
--    a) 2 baris: produk.mode_stok dan resep_setengah_jadi.mode_stok
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
    (COLUMN_NAME = 'mode_stok' AND TABLE_NAME IN ('produk', 'resep_setengah_jadi'))
    OR (TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME IN ('bahan_baku_id', 'produk_id'))
  )
ORDER BY TABLE_NAME, COLUMN_NAME;
--    b) harus 4 baris: mode_stok x2, riwayat_stok.bahan_baku_id (IS_NULLABLE = YES), riwayat_stok.produk_id
