-- =====================================================================
-- MIGRASI: Barang Setengah Jadi (contoh: Air Jahe untuk STMJ)
-- Aman untuk data lama: hanya menambah nilai ENUM dan 2 tabel baru.
-- Tabel produk, resep_produk, dan semua data lama TIDAK diubah.
-- Jalankan satu kali. Disarankan backup database dulu.
-- =====================================================================

-- 1. Tambah tipe baru 'setengah_jadi' (nilai lama tetap utuh)
ALTER TABLE `bahan_baku`
  MODIFY COLUMN `tipe_item`
  ENUM('bahan_mentah', 'setengah_jadi', 'barang_jadi')
  NOT NULL DEFAULT 'bahan_mentah';

-- 2. Resep setengah jadi (header): hasil 1 batch + tautan ke produk jual
--    produk_jual_id NULL   = tidak dijual langsung (hanya jadi bahan)
--    produk_jual_id terisi = juga dijual sebagai produk
CREATE TABLE IF NOT EXISTS `resep_setengah_jadi` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `bahan_baku_id` INT NOT NULL,
  `hasil_per_batch` DECIMAL(15,2) NOT NULL DEFAULT 1.00,
  `produk_jual_id` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_rsj_bahan` (`bahan_baku_id`),
  FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`produk_jual_id`) REFERENCES `produk`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Komposisi setengah jadi (detail): bahan mentah ATAU setengah jadi lain
--    jumlah_pakai dalam satuan dasar komponen, per 1 batch.
--    RESTRICT: komponen yang masih dipakai resep tidak terhapus diam-diam.
CREATE TABLE IF NOT EXISTS `resep_setengah_jadi_item` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `resep_setengah_jadi_id` INT NOT NULL,
  `komponen_bahan_baku_id` INT NOT NULL,
  `jumlah_pakai` DECIMAL(15,2) NOT NULL,
  FOREIGN KEY (`resep_setengah_jadi_id`) REFERENCES `resep_setengah_jadi`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`komponen_bahan_baku_id`) REFERENCES `bahan_baku`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Daftarkan halaman baru ke tabel hak akses (opsional)
INSERT IGNORE INTO `akses_halaman` (`nama_halaman`, `file_path`, `kategori`)
VALUES ('Setengah Jadi', 'setengah_jadi.php', 'Produk & Inventaris');
