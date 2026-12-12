-- ====================================================================================================
-- Migrasi lanjutan 03-12-2026 (jalankan SETELAH migrasi_normalisasi_02-12-2026.sql). Aman diulang. BELUM DIUJI di MySQL / MariaDB; backup dulu.
-- 
--   1. item_target.jenis_sasaran: tambah 'bahan_baku' (target penjualan per bahan baku).
--   2. produk.barang_jadi_id -> produk.bahan_baku_id (tujuannya kini jelas: produk KELONTONG yang dijual langsung dari satu bahan baku, tanpa resep),
--      dengan kunci asing ke bahan_baku (RESTRICT; dilewati bila ada nilai yatim: lihat bagian bawah berkas ini).
--   3. fitur: empat halaman baru Multi Cabang (produk & inventaris, akun pembayaran, diskon, desain struk) untuk hak akses per pengguna.
-- ====================================================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ====================================================================================================
-- 1. item_target: sasaran bahan baku
-- ====================================================================================================
-- item_target.jenis_sasaran + 'bahan_baku'
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_target' AND COLUMN_NAME = 'jenis_sasaran') > 0 AND NOT (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_target' AND COLUMN_NAME = 'jenis_sasaran' AND COLUMN_TYPE LIKE '%bahan_baku%') > 0, 'ALTER TABLE `item_target` MODIFY `jenis_sasaran` enum(''produk'',''kategori'',''bahan_baku'') NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ====================================================================================================
-- 2. produk.barang_jadi_id -> bahan_baku_id
-- ====================================================================================================
-- produk.barang_jadi_id -> bahan_baku_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produk' AND COLUMN_NAME = 'barang_jadi_id') > 0, 'ALTER TABLE `produk` CHANGE `barang_jadi_id` `bahan_baku_id` int(11) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- kunci asing produk.bahan_baku_id -> bahan_baku (RESTRICT)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produk' AND COLUMN_NAME = 'bahan_baku_id') > 0 AND NOT ((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produk' AND CONSTRAINT_NAME = 'fk_produk_bahan_baku') > 0) AND (SELECT COUNT(*) FROM `produk` p LEFT JOIN `bahan_baku` b ON b.`id` = p.`bahan_baku_id` WHERE p.`bahan_baku_id` IS NOT NULL AND b.`id` IS NULL) = 0, 'ALTER TABLE `produk` ADD CONSTRAINT `fk_produk_bahan_baku` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ====================================================================================================
-- 3. fitur: halaman Multi Cabang baru
-- ====================================================================================================
INSERT IGNORE INTO `fitur` (`nama_fitur`, `path_berkas`, `kategori`) VALUES
  ('Produk & Inventaris Cabang', 'multicabang/produk.php', 'Multi Cabang'),
  ('Akun Pembayaran Cabang', 'multicabang/akun_pembayaran.php', 'Multi Cabang'),
  ('Diskon Cabang', 'multicabang/diskon.php', 'Multi Cabang'),
  ('Desain Struk Cabang', 'multicabang/desain_struk.php', 'Multi Cabang');

SET FOREIGN_KEY_CHECKS = 1;

-- Pemeriksaan: produk dengan tautan bahan baku yatim (seharusnya 0 baris; bila ada, kunci asing di atas dilewati).
SELECT p.`id`, p.`toko_id`, p.`nama_produk`, p.`bahan_baku_id` AS bahan_baku_id_yatim FROM `produk` p LEFT JOIN `bahan_baku` b ON b.`id` = p.`bahan_baku_id` WHERE p.`bahan_baku_id` IS NOT NULL AND b.`id` IS NULL;
SELECT 'Migrasi lanjutan 03-12-2026 selesai.' AS info;
