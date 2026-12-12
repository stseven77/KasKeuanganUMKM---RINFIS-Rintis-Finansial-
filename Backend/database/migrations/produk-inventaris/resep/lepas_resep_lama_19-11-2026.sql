-- =====================================================================
-- PELEPASAN 19-11-2026: tabel resep lama + kolom bahan_baku.tipe_item
-- Pilih database aplikasi di phpMyAdmin (tab SQL), lalu jalankan SELURUH berkas.
--
-- JALANKAN HANYA SETELAH:
--   1. migrasi_resep_universal_19-11-2026.sql dijalankan dan semua kolom "selisih" = 0;
--   2. KODE 19-11-2026 SUDAH TERPASANG di hosting (kode lama masih membaca tabel yang akan dilepas);
--   3. diuji: tambah bahan baku tanpa dan dengan resep, edit resep bahan, tambah produk Produk Jadi dan Resep, edit produk,
--      kasir menjual produk (stok bahan berkurang, bahan beresep dibuat otomatis), halaman Resep Produk, Riwayat Stok.
--
-- BERKAS INI TIDAK MENGHAPUS DATA. Tabel lama hanya diganti nama (akhiran _lama) dan nilai bahan_baku.tipe_item
-- dicadangkan dulu ke tabel bahan_baku_tipe_lama sebelum kolomnya dibuang. Mengembalikannya = RENAME balik.
-- Setiap perintah dijaga: bila pemeriksaan awal TIDAK lolos, semua perintah ditolak (muncul pesan DIBATALKAN).
-- =====================================================================

SET @db = DATABASE();

-- LANGKAH 1: pemeriksaan keamanan. @aman = 1 hanya bila semua data lama sudah ada di tabel baru.
-- Dibuat lewat PREPARE supaya berkas ini tetap bisa dijalankan ulang setelah tabel lama diganti nama (tidak error).
SET @baru_ada = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME IN ('resep', 'resep_item'));
SET @lama_ada = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'resep_produk');
SET @aman = IF(@baru_ada = 2 AND @lama_ada = 0, 1, 0);
SET @sql = IF(@baru_ada = 2 AND @lama_ada = 1,
  'SELECT (
      (SELECT COUNT(*) FROM `resep_produk` rp WHERE NOT EXISTS (SELECT 1 FROM `resep_item` ri WHERE ri.`asal_resep_produk_id` = rp.`id`)) = 0
      AND (SELECT COUNT(*) FROM `resep_setengah_jadi_item` i WHERE NOT EXISTS (SELECT 1 FROM `resep_item` ri WHERE ri.`asal_setengah_jadi_item_id` = i.`id`)) = 0
      AND (SELECT COUNT(*) FROM `resep_konversi_pemakaian` k WHERE k.`resep_produk_id` IS NOT NULL AND k.`resep_item_id` IS NULL) = 0
    ) INTO @aman',
  'SELECT ''pemeriksaan data lama dilewati (tabel baru belum ada, atau tabel lama sudah dilepas)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SELECT IF(@aman = 1, 'AMAN: perintah berikutnya dijalankan', 'DIBATALKAN: ada data lama yang belum ada di resep / resep_item (atau tabel baru belum ada). Jalankan ulang migrasi_resep_universal_19-11-2026.sql dan periksa kolom selisih') AS status_pemeriksaan;

-- LANGKAH 2: cadangkan jenis bahan lama (tipe_item) ke tabel terpisah sebelum kolomnya dibuang.
SET @ada_kolom = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bahan_baku' AND COLUMN_NAME = 'tipe_item');
SET @sql = IF(@aman = 1 AND @ada_kolom = 1,
  'CREATE TABLE IF NOT EXISTS `bahan_baku_tipe_lama` AS SELECT `id` AS `bahan_baku_id`, `toko_id`, `nama_item`, `tipe_item` FROM `bahan_baku`',
  'SELECT ''dilewati: pemeriksaan tidak lolos atau tipe_item sudah dilepas'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- LANGKAH 3: resep_konversi_pemakaian tidak lagi menunjuk resep_produk: buang FK (nama dicari otomatis) dan kolom resep_produk_id,
-- lalu resep_item_id menjadi wajib.
SET @fk = (
  SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'resep_konversi_pemakaian' AND COLUMN_NAME = 'resep_produk_id'
    AND REFERENCED_TABLE_NAME IS NOT NULL
  LIMIT 1
);
SET @sql = IF(@aman = 1 AND @fk IS NOT NULL,
  CONCAT('ALTER TABLE `resep_konversi_pemakaian` DROP FOREIGN KEY `', @fk, '`'),
  'SELECT ''dilewati: FK resep_produk_id tidak ada / pemeriksaan tidak lolos'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada_kolom = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'resep_konversi_pemakaian' AND COLUMN_NAME = 'resep_produk_id');
SET @sql = IF(@aman = 1 AND @ada_kolom = 1,
  'ALTER TABLE `resep_konversi_pemakaian` DROP COLUMN `resep_produk_id`',
  'SELECT ''dilewati: kolom resep_produk_id sudah dibuang / pemeriksaan tidak lolos'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(@aman = 1 AND (SELECT COUNT(*) FROM `resep_konversi_pemakaian` WHERE `resep_item_id` IS NULL) = 0,
  'ALTER TABLE `resep_konversi_pemakaian` MODIFY COLUMN `resep_item_id` INT(11) NOT NULL',
  'SELECT ''dilewati: resep_item_id belum bisa dijadikan wajib (ada baris kosong) / pemeriksaan tidak lolos'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- LANGKAH 4: ganti nama tabel resep lama (data utuh, hanya tidak dipakai kode lagi).
SET @ada_tabel = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'resep_produk');
SET @sql = IF(@aman = 1 AND @ada_tabel = 1,
  'RENAME TABLE `resep_setengah_jadi_item` TO `resep_setengah_jadi_item_lama`, `resep_setengah_jadi` TO `resep_setengah_jadi_lama`, `resep_produk` TO `resep_produk_lama`',
  'SELECT ''dilewati: tabel lama sudah diganti nama / pemeriksaan tidak lolos'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- LANGKAH 5: buang kolom bahan_baku.tipe_item (jenis bahan baku sudah tidak dibedakan; nilai lamanya ada di bahan_baku_tipe_lama).
SET @ada_kolom = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bahan_baku' AND COLUMN_NAME = 'tipe_item');
SET @ada_cadangan = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bahan_baku_tipe_lama');
SET @sql = IF(@aman = 1 AND @ada_kolom = 1 AND @ada_cadangan = 1,
  'ALTER TABLE `bahan_baku` DROP COLUMN `tipe_item`',
  'SELECT ''dilewati: tipe_item sudah dibuang / cadangan belum ada / pemeriksaan tidak lolos'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- LANGKAH 6: periksa. Tidak boleh ada tabel resep_produk / resep_setengah_jadi / resep_setengah_jadi_item dan tidak ada kolom tipe_item.
SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA = @db AND TABLE_NAME IN ('resep_produk', 'resep_setengah_jadi', 'resep_setengah_jadi_item', 'resep', 'resep_item', 'resep_produk_lama', 'resep_setengah_jadi_lama', 'resep_setengah_jadi_item_lama', 'bahan_baku_tipe_lama')
ORDER BY TABLE_NAME;
SELECT COUNT(*) AS kolom_tipe_item_tersisa FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'bahan_baku' AND COLUMN_NAME = 'tipe_item';

-- LANGKAH 7 (OPSIONAL, jauh hari setelah yakin semuanya aman): buang tabel cadangan dan penanda migrasi. Hapus tanda "-- " untuk menjalankan.
-- DROP TABLE `resep_setengah_jadi_item_lama`;
-- DROP TABLE `resep_setengah_jadi_lama`;
-- DROP TABLE `resep_produk_lama`;
-- DROP TABLE `bahan_baku_tipe_lama`;
-- ALTER TABLE `resep_item` DROP INDEX `uk_resep_item_asal_rp`, DROP INDEX `uk_resep_item_asal_sji`, DROP COLUMN `asal_resep_produk_id`, DROP COLUMN `asal_setengah_jadi_item_id`;
