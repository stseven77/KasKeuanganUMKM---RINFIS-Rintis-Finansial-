-- Migrasi 13-11-2026 (1 dari 2): STATUS PER ITEM PESANAN (detail_pemesanan).
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini.
-- AMAN DIULANG. JALANKAN SEBELUM mengunggah kode baru (kode baru membaca kolom-kolom ini).
--
-- Mengapa: dapur kini bekerja per ITEM (mis. "2x Nasi Goreng", "1x Es Teh"), bukan per pesanan utuh.
--   - stok (dan bahan resep yang terkait) berkurang saat ITEM itu diproses, bukan saat seluruh pesanan diproses;
--   - bila salah satu item sudah diproses, pesanannya otomatis berstatus "diproses";
--   - pesanan baru "selesai" bila SEMUA itemnya selesai;
--   - pelanggan (halaman pesan_makanan.php) melihat status tiap item.
--
-- Kolom baru di detail_pemesanan:
--   status_item     menunggu | diproses | selesai | batal   (batal = ikut pesanan yang dibatalkan)
--   stok_terpotong  1 = stok item ini sudah dikurangi (mencegah pengurangan ganda)
--   diproses_pada   kapan item mulai diproses
--   selesai_pada    kapan item selesai
--   tambahan        1 = item ditambahkan kasir SETELAH pesanan mulai dikerjakan (lencana TAMBAHAN di dapur)
--
-- Data lama: status & stok_terpotong tiap item disalin dari pesanannya, sekali saja (saat kolom baru dibuat).
-- Pesanan lama yang sudah "diproses / selesai" tetap tampil sama; pesanan "menunggu" tetap menunggu.

SET @db := DATABASE();

-- 0. Apakah ini pertama kali dijalankan? (kolom status_item belum ada)
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'status_item');
SET @baru := IF(@ada = 0, 1, 0);

-- 1. Kolom-kolom baru
SET @sql := IF(@ada = 0,
  "ALTER TABLE `detail_pemesanan` ADD COLUMN `status_item` ENUM('menunggu','diproses','selesai','batal') NOT NULL DEFAULT 'menunggu' AFTER `catatan_item`",
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @ada2 := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'stok_terpotong');
SET @sql := IF(@ada2 = 0,
  'ALTER TABLE `detail_pemesanan` ADD COLUMN `stok_terpotong` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status_item`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @ada3 := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'diproses_pada');
SET @sql := IF(@ada3 = 0,
  'ALTER TABLE `detail_pemesanan` ADD COLUMN `diproses_pada` TIMESTAMP NULL DEFAULT NULL AFTER `stok_terpotong`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @ada4 := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'selesai_pada');
SET @sql := IF(@ada4 = 0,
  'ALTER TABLE `detail_pemesanan` ADD COLUMN `selesai_pada` TIMESTAMP NULL DEFAULT NULL AFTER `diproses_pada`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @ada5 := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'tambahan');
SET @sql := IF(@ada5 = 0,
  'ALTER TABLE `detail_pemesanan` ADD COLUMN `tambahan` TINYINT(1) NOT NULL DEFAULT 0 AFTER `selesai_pada`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. Indeks (daftar dapur mencari item menunggu / diproses per pesanan)
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'detail_pemesanan' AND INDEX_NAME = 'idx_detail_pesanan_status');
SET @sql := IF(@idx = 0,
  'ALTER TABLE `detail_pemesanan` ADD INDEX `idx_detail_pesanan_status` (`pemesanan_id`, `status_item`)',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 3. Salin status & stok_terpotong dari pesanan ke item-itemnya. HANYA saat kolom baru saja dibuat
--    (@baru = 1); dijalankan ulang tidak akan menimpa status per item yang sudah berjalan.
SET @sql := IF(@baru = 1,
  'UPDATE `detail_pemesanan` d JOIN `pemesanan` p ON p.id = d.pemesanan_id
   SET d.status_item   = p.status_pesanan,
       d.stok_terpotong = p.stok_terpotong,
       d.diproses_pada = p.diproses_pada,
       d.selesai_pada  = p.selesai_pada',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Periksa: jumlah item per status (tidak boleh ada status di luar empat nilai itu).
SELECT status_item, COUNT(*) AS jumlah_baris, COALESCE(SUM(stok_terpotong), 0) AS stok_sudah_terpotong
FROM `detail_pemesanan`
GROUP BY status_item;
SHOW COLUMNS FROM `detail_pemesanan`;
