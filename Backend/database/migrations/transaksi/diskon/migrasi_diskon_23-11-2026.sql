-- Migrasi 23-11-2026: sistem DISKON (tabel diskon + diskon_item, kolom diskon di detail_pemesanan) dan halaman "Diskon & Promo".
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL).
-- AMAN DIULANG: tabel dan kolom dibuat hanya bila belum ada. Tidak ada baris yang diubah atau dihapus (harga dan subtotal
-- pesanan lama tetap; kolom diskon baru bernilai 0 / NULL untuk pesanan lama).
--
-- JALANKAN SEBELUM mengunggah kode 23-11-2026. Bila terlanjur diunggah lebih dulu: Kasir dan halaman pesan pelanggan
-- tetap jalan tanpa diskon (DiskonService memeriksa tabelnya dulu), tetapi halaman Diskon & Promo menampilkan peringatan.
--
-- Rancangan: dokumentasi_desain_diskon_dan_logika_sistem.md (relasi polimorfik: satu diskon punya banyak "syarat" yang
-- menunjuk produk / kategori / bahan baku). Perubahan terhadap rancangan itu, semuanya disengaja:
--   * tipe_diskon ditambah 'potongan_kategori' (diskon kategori penuh: cukup pilih kategori, tanpa mendaftar produknya satu per satu).
--   * kolom hari_berlaku (mis. '6,7' = Sabtu-Minggu) untuk promo akhir pekan; NULL = setiap hari. 1 = Senin ... 7 = Minggu.
--   * kolom created_at.
--   * diskon_item.qty_syarat berarti: paket_harga = jumlah porsi produk itu dalam SATU paket; potongan_produk = minimal porsi
--     produk itu agar diskon berlaku; potongan_kategori = minimal total porsi kategori itu; bahan_baku_kritis = tidak dipakai (1).
--   * kueri "bahan baku yang dipakai produk" di rancangan (SELECT bahan_baku_id FROM resep WHERE produk_id) tidak cocok dengan
--     skema resep universal 19-11-2026 (resep.bahan_baku_id adalah TARGET resep, komponennya di resep_item); DiskonRepository
--     memakai skema yang sebenarnya, termasuk bahan setengah jadi yang bersarang.

-- ---------------------------------------------------------------------------------------------
-- 1. diskon (master promo, satu baris per promo, milik satu toko)
-- ---------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `diskon` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `nama_diskon` varchar(255) NOT NULL,
  `tipe_diskon` enum('paket_harga','potongan_produk','bahan_baku_kritis','potongan_kategori') NOT NULL,
  `jenis_potongan` enum('nominal','persen','harga_pas') NOT NULL,
  `nilai_potongan` decimal(15,2) NOT NULL DEFAULT 0.00,
  `waktu_mulai` datetime DEFAULT NULL,
  `waktu_selesai` datetime DEFAULT NULL,
  `hari_berlaku` varchar(20) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_diskon_toko` (`toko_id`),
  KEY `idx_diskon_toko_aktif` (`toko_id`, `aktif`),
  CONSTRAINT `fk_diskon_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bila tabel `diskon` sudah ada dari rancangan lama (tanpa 'potongan_kategori' / hari_berlaku / created_at), lengkapi.
ALTER TABLE `diskon`
  MODIFY COLUMN `tipe_diskon` ENUM('paket_harga','potongan_produk','bahan_baku_kritis','potongan_kategori') NOT NULL;

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'diskon' AND COLUMN_NAME = 'hari_berlaku');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `diskon` ADD COLUMN `hari_berlaku` VARCHAR(20) NULL DEFAULT NULL AFTER `waktu_selesai`',
  'SELECT ''diskon.hari_berlaku sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'diskon' AND COLUMN_NAME = 'created_at');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `diskon` ADD COLUMN `created_at` TIMESTAMP NULL DEFAULT current_timestamp()',
  'SELECT ''diskon.created_at sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 2. diskon_item (syarat promo polimorfik: target_tipe + target_id)
-- ---------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `diskon_item` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `diskon_id` int(11) NOT NULL,
  `target_tipe` enum('produk','kategori','bahan_baku') NOT NULL,
  `target_id` int(11) NOT NULL,
  `qty_syarat` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_diskon_item_diskon` (`diskon_id`),
  KEY `idx_target_polymorphic` (`target_tipe`, `target_id`),
  CONSTRAINT `fk_diskon_item_diskon` FOREIGN KEY (`diskon_id`) REFERENCES `diskon` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------------------------
-- 3. detail_pemesanan: diskon yang dipakai baris pesanan.
--    subtotal = jumlah x harga_satuan - nominal_diskon  (harga_satuan tetap harga normal). Semua laporan, omzet,
--    transaksi.total_belanja dan target penjualan membaca subtotal, jadi otomatis memakai harga setelah diskon.
-- ---------------------------------------------------------------------------------------------
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'diskon_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `detail_pemesanan` ADD COLUMN `diskon_id` INT(11) NULL DEFAULT NULL AFTER `harga_satuan`',
  'SELECT ''detail_pemesanan.diskon_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'nominal_diskon');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `detail_pemesanan` ADD COLUMN `nominal_diskon` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `diskon_id`',
  'SELECT ''detail_pemesanan.nominal_diskon sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detail_pemesanan' AND INDEX_NAME = 'idx_detail_diskon');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `detail_pemesanan` ADD INDEX `idx_detail_diskon` (`diskon_id`)',
  'SELECT ''idx_detail_diskon sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Kunci asing (TERAKHIR; boleh dilewati bila error 1215 / 1005): diskon dihapus -> baris pesanan tetap, diskon_id menjadi NULL
-- (nominal_diskon dan subtotal tetap, jadi riwayat uangnya utuh). Aplikasi menonaktifkan diskon, tidak menghapusnya,
-- bila sudah pernah dipakai.
SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detail_pemesanan' AND CONSTRAINT_NAME = 'fk_detail_pemesanan_diskon');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `detail_pemesanan` ADD CONSTRAINT `fk_detail_pemesanan_diskon` FOREIGN KEY (`diskon_id`) REFERENCES `diskon` (`id`) ON DELETE SET NULL',
  'SELECT ''fk_detail_pemesanan_diskon sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 4. Katalog halaman: Diskon & Promo (supaya bisa dicentang untuk karyawan / penjaga pusat dan paket custom)
-- ---------------------------------------------------------------------------------------------
INSERT INTO `akses_halaman` (`nama_halaman`, `file_path`, `kategori`, `urutan`) VALUES
  ('Diskon & Promo', 'diskon.php', 'Transaksi', 54)
ON DUPLICATE KEY UPDATE
  `nama_halaman` = VALUES(`nama_halaman`),
  `kategori`     = VALUES(`kategori`),
  `urutan`       = VALUES(`urutan`);

-- ---------------------------------------------------------------------------------------------
-- PERIKSA (hasil yang diharapkan di komentar)
-- ---------------------------------------------------------------------------------------------
SHOW TABLES LIKE 'diskon%';                                                           -- diskon, diskon_item
SHOW COLUMNS FROM `detail_pemesanan` WHERE Field IN ('diskon_id', 'nominal_diskon');  -- 2 baris
SELECT COUNT(*) AS baris_dengan_diskon FROM `detail_pemesanan` WHERE nominal_diskon <> 0;  -- 0 (pesanan lama tidak berubah)
SELECT file_path, nama_halaman, urutan FROM `akses_halaman` WHERE file_path = 'diskon.php';  -- 1 baris
