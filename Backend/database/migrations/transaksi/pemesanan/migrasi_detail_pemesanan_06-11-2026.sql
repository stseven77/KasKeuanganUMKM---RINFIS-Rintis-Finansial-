-- Migrasi 06-11-2026: pemesanan bertahap (kasir -> dapur -> pelanggan).
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini.
-- AMAN DIULANG: tabel memakai IF NOT EXISTS, kolom baru hanya ditambah bila belum ada.
-- Tidak ada baris lama yang diubah atau dihapus.

-- 1. detail_pemesanan: produk apa saja dalam satu pemesanan (sumber kebenaran isi pesanan).
--    Dibuat SEBELUM pembayaran, sehingga pesanan "bayar nanti" tetap punya daftar produk.
CREATE TABLE IF NOT EXISTS `detail_pemesanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pemesanan_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `harga_satuan` decimal(15,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `catatan_item` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pemesanan_id` (`pemesanan_id`),
  KEY `produk_id` (`produk_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. detail_pemesanan_bahan: takaran bahan yang DIEDIT dapur untuk satu baris pesanan.
--    Bila ada baris di sini, saat pesanan diproses bahan yang dikurangi = baris ini
--    (bukan resep bawaan produk). jumlah_pakai = TOTAL untuk seluruh jumlah porsi baris itu.
CREATE TABLE IF NOT EXISTS `detail_pemesanan_bahan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `detail_pemesanan_id` int(11) NOT NULL,
  `bahan_baku_id` int(11) NOT NULL,
  `jumlah_pakai` decimal(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `detail_pemesanan_id` (`detail_pemesanan_id`),
  KEY `bahan_baku_id` (`bahan_baku_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. riwayat_pemesanan: jejak setiap kejadian pada sebuah pemesanan
--    (dibuat, diedit, bahan diedit, diproses, selesai, dibayar, dibatalkan).
CREATE TABLE IF NOT EXISTS `riwayat_pemesanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `pemesanan_id` int(11) NOT NULL,
  `aksi` varchar(30) NOT NULL,
  `status_lama` varchar(20) DEFAULT NULL,
  `status_baru` varchar(20) DEFAULT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `users_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `pemesanan_id` (`pemesanan_id`),
  KEY `toko_id` (`toko_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. antrian_pesanan: antrean kiriman pesanan dari halaman pelanggan (QR Order).
--    Pesanan masuk ke sini dulu, lalu diproses satu per satu menurut prioritas
--    (lihat app/Services/Transaksi/AntrianPesananService.php).
CREATE TABLE IF NOT EXISTS `antrian_pesanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `kode_lacak` char(32) NOT NULL,
  `nama_pelanggan` varchar(255) NOT NULL,
  `nomor_telepon` varchar(20) DEFAULT NULL,
  `isi_pesanan` text NOT NULL,
  `jumlah_item` int(11) NOT NULL DEFAULT 0,
  `status` enum('antri','diproses','berhasil','gagal') NOT NULL DEFAULT 'antri',
  `pemesanan_id` int(11) DEFAULT NULL,
  `pesan` varchar(255) DEFAULT NULL,
  `ip_hash` char(40) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  `diambil_pada` timestamp NULL DEFAULT NULL,
  `selesai_pada` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_antrian_kode` (`kode_lacak`),
  KEY `idx_antrian_toko_status` (`toko_id`,`status`),
  KEY `idx_antrian_ip` (`ip_hash`,`dibuat_pada`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. pemesanan: kode pelacakan (acak, tidak bisa ditebak) + waktu diproses / selesai (+ 5b di bawah).
--    Kolom ditambah hanya bila belum ada.
SET @db := DATABASE();

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='pemesanan' AND COLUMN_NAME='kode_lacak')=0,
  'ALTER TABLE `pemesanan` ADD COLUMN `kode_lacak` char(32) NULL DEFAULT NULL',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='pemesanan' AND COLUMN_NAME='diproses_pada')=0,
  'ALTER TABLE `pemesanan` ADD COLUMN `diproses_pada` timestamp NULL DEFAULT NULL',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='pemesanan' AND COLUMN_NAME='selesai_pada')=0,
  'ALTER TABLE `pemesanan` ADD COLUMN `selesai_pada` timestamp NULL DEFAULT NULL',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='pemesanan' AND INDEX_NAME='uk_pemesanan_kode_lacak')=0,
  'ALTER TABLE `pemesanan` ADD UNIQUE KEY `uk_pemesanan_kode_lacak` (`kode_lacak`)',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 5b. pemesanan.stok_terpotong: 1 = stok bahan SUDAH dikurangi untuk pesanan ini.
--     Alur baru mengurangi stok saat dapur menekan "Proses" (bukan saat bayar), jadi pesanan
--     buatan kasir LAMA (stok sudah dikurangi saat bayar) ditandai 1 satu kali di sini, agar
--     tidak dikurangi dua kali. Penandaan massal hanya jalan saat kolom pertama kali dibuat.
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='pemesanan' AND COLUMN_NAME='stok_terpotong');

SET @sql := IF(@ada=0,
  'ALTER TABLE `pemesanan` ADD COLUMN `stok_terpotong` tinyint(1) NOT NULL DEFAULT 0',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := IF(@ada=0, 'UPDATE `pemesanan` SET `stok_terpotong` = 1', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 6. Pesanan lama (dari kasir sebelum migrasi) belum punya baris detail_pemesanan.
--    Salin dari detail_transaksi supaya dapur & riwayat tetap menampilkan isinya.
--    Hanya untuk pemesanan yang belum punya detail_pemesanan (aman diulang).
INSERT INTO `detail_pemesanan` (`pemesanan_id`, `produk_id`, `jumlah`, `harga_satuan`, `subtotal`, `catatan_item`)
SELECT t.pemesanan_id, d.produk_id, d.jumlah, d.harga_satuan, d.subtotal, d.catatan_item
FROM `detail_transaksi` d
JOIN `transaksi` t ON t.id = d.transaksi_id
WHERE t.pemesanan_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `detail_pemesanan` x WHERE x.pemesanan_id = t.pemesanan_id);

-- Periksa: keempat tabel harus ada, dan pemesanan punya 4 kolom baru
SHOW TABLES LIKE 'detail_pemesanan%';
SHOW TABLES LIKE 'riwayat_pemesanan';
SHOW TABLES LIKE 'antrian_pesanan';
SHOW COLUMNS FROM `pemesanan` WHERE Field IN ('kode_lacak','diproses_pada','selesai_pada','stok_terpotong');
