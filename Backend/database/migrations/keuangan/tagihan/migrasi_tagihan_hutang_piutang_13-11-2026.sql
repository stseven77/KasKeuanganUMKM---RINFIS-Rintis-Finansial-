-- Migrasi 13-11-2026 (2 dari 2): TAGIHAN = HUTANG, PIUTANG, DAN BIAYA OPERASIONAL (halaman tagihan.php) + opsi
-- "Berhutang" di Kasir (pesanan selesai, pembayaran belum -> masuk piutang pelanggan).
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini. AMAN DIULANG.
-- JALANKAN SEBELUM mengunggah kode baru.
--
-- ATURAN KAS (inti permintaan):
--   HUTANG  (kita berutang) : bila uangnya MASUK ke akun pembayaran -> dicatat uang masuk (mutasi_kas + saldo naik).
--                             bila tidak masuk ke akun (mis. beli barang dengan tempo) -> tidak ada mutasi.
--                             Membayar cicilan -> uang keluar dari akun yang dipilih.
--   PIUTANG (orang berutang ke kita): bila ada uang KELUAR dari akun (mis. meminjamkan uang) -> dicatat uang keluar.
--                             bila tidak ada uang keluar (mis. pelanggan berhutang di Kasir) -> tidak ada mutasi.
--                             Menerima cicilan -> uang masuk ke akun yang dipilih.
--   Pembayaran / penerimaan boleh TANPA akun (tidak memengaruhi kas) bila memang tidak lewat akun pembayaran.
--
-- 1) tagihan: kolom pihak (nama kreditur / peminjam / pelanggan), nomor_telepon, keterangan, pemesanan_id (piutang dari
--    Kasir; satu pesanan hanya boleh punya satu piutang), users_id (pencatat).
-- 2) tagihan_pembayaran: riwayat uang bergerak pada sebuah tagihan.
--       jenis 'awal'  = pergerakan kas saat tagihan dibuat (hutang diterima / piutang diberikan); tidak mengurangi sisa
--       jenis 'bayar' = cicilan / pelunasan; mengurangi sisa
-- 3) mutasi_kas.tagihan_id: mutasi yang berasal dari tagihan TERKUNCI di halaman Mutasi Kas (seperti mutasi penjualan),
--    supaya saldo tidak bisa dirusak lewat edit manual.

SET @db := DATABASE();

-- ---------- 1. tagihan ----------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tagihan' AND COLUMN_NAME='pihak');
SET @sql := IF(@c=0, "ALTER TABLE `tagihan` ADD COLUMN `pihak` VARCHAR(255) NULL DEFAULT NULL AFTER `nama_tagihan`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tagihan' AND COLUMN_NAME='nomor_telepon');
SET @sql := IF(@c=0, "ALTER TABLE `tagihan` ADD COLUMN `nomor_telepon` VARCHAR(20) NULL DEFAULT NULL AFTER `pihak`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tagihan' AND COLUMN_NAME='keterangan');
SET @sql := IF(@c=0, "ALTER TABLE `tagihan` ADD COLUMN `keterangan` VARCHAR(500) NULL DEFAULT NULL AFTER `nomor_telepon`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tagihan' AND COLUMN_NAME='pemesanan_id');
SET @sql := IF(@c=0, "ALTER TABLE `tagihan` ADD COLUMN `pemesanan_id` INT(11) NULL DEFAULT NULL AFTER `toko_id`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tagihan' AND COLUMN_NAME='users_id');
SET @sql := IF(@c=0, "ALTER TABLE `tagihan` ADD COLUMN `users_id` INT(11) NULL DEFAULT NULL AFTER `frekuensi`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @i := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tagihan' AND INDEX_NAME='uk_tagihan_pemesanan');
SET @sql := IF(@i=0, 'ALTER TABLE `tagihan` ADD UNIQUE KEY `uk_tagihan_pemesanan` (`pemesanan_id`)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @i := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='tagihan' AND INDEX_NAME='idx_tagihan_toko_status');
SET @sql := IF(@i=0, 'ALTER TABLE `tagihan` ADD KEY `idx_tagihan_toko_status` (`toko_id`, `status`, `tenggat_waktu`)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------- 2. tagihan_pembayaran ----------
CREATE TABLE IF NOT EXISTS `tagihan_pembayaran` (
  `id`                 INT(11) NOT NULL AUTO_INCREMENT,
  `tagihan_id`         INT(11) NOT NULL,
  `toko_id`            INT(11) NOT NULL,
  `jenis`              ENUM('awal','bayar') NOT NULL DEFAULT 'bayar',
  `akun_pembayaran_id` INT(11) NULL DEFAULT NULL,
  `nominal`            DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `tanggal`            DATE NOT NULL,
  `keterangan`         VARCHAR(255) NULL DEFAULT NULL,
  `users_id`           INT(11) NULL DEFAULT NULL,
  `created_at`         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tp_tagihan` (`tagihan_id`),
  KEY `idx_tp_toko` (`toko_id`),
  KEY `idx_tp_akun` (`akun_pembayaran_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 3. mutasi_kas.tagihan_id ----------
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='mutasi_kas' AND COLUMN_NAME='tagihan_id');
SET @sql := IF(@c=0, "ALTER TABLE `mutasi_kas` ADD COLUMN `tagihan_id` INT(11) NULL DEFAULT NULL AFTER `transaksi_id`", 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @i := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='mutasi_kas' AND INDEX_NAME='idx_mutasi_tagihan');
SET @sql := IF(@i=0, 'ALTER TABLE `mutasi_kas` ADD KEY `idx_mutasi_tagihan` (`tagihan_id`)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Periksa
SHOW COLUMNS FROM `tagihan`;
SHOW COLUMNS FROM `tagihan_pembayaran`;
SHOW COLUMNS FROM `mutasi_kas`;
