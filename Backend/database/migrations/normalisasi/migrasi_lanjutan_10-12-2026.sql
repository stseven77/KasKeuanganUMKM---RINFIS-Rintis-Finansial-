-- ====================================================================================================
-- Migrasi lanjutan 10-12-2026 (jalankan SETELAH migrasi_lanjutan_03-12-2026.sql). AMAN DIULANG: setiap langkah memeriksa dulu
-- kolom / tabel / kunci yang dibuatnya. BELUM DIUJI di MySQL / MariaDB: BACKUP dulu, coba di salinan database.
--
--   1. Tabel PELANGGAN (jenis: 'umum' | 'member'). pemesanan dan antrian_pesanan memanggilnya lewat pelanggan_id.
--      Nama dan nomor telepon DIPINDAH dari pemesanan dan antrian_pesanan ke pelanggan (data lama ikut dipindah), lalu kedua
--      kolom itu dibuang dari pemesanan dan antrian_pesanan. Satu nomor telepon = satu pelanggan per toko (dijaga kunci unik).
--   2. Tabel TRANSAKSI_BAHAN_BAKU + DETAIL_TRANSAKSI_BAHAN_BAKU (pembelian / masuk bahan baku). mutasi_kas.transaksi_bahan_baku_id
--      menunjuk transaksinya (uang keluar dicatat sebagai mutasi kas).
--   3. item_diskon TANPA polimorfik: kolom jenis_sasaran + id_sasaran diganti produk_id dan bahan_baku_id (kunci asing).
--      Fitur DISKON KATEGORI dihapus: diskon bertipe potongan_kategori IKUT TERHAPUS beserta sasarannya (detail pesanan yang
--      memakainya tetap ada, hanya kolom diskon_id-nya dikosongkan).
--   4. Fitur TARGET dihapus: tabel target_penjualan dan item_target dibuang (data target hilang).
--   5. fitur: judul dua halaman tanpa kata "Target", dan tiga halaman baru (Transaksi Bahan Baku, Pelanggan Member, Antrian Pesanan).
--
-- Urutan memasang: backup -> jalankan berkas ini (sekali, dari atas sampai bawah) -> unggah kode 10-12-2026.
-- Kode baru memakai nama baru; kode lama TIDAK jalan di skema ini.
-- ====================================================================================================

-- ====================================================================================================
-- 1a. Tabel pelanggan
-- ====================================================================================================
CREATE TABLE IF NOT EXISTS `pelanggan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `jenis` enum('umum','member') NOT NULL DEFAULT 'umum',
  `nama` varchar(255) NOT NULL,
  `nomor_telepon` varchar(20) DEFAULT NULL,
  `kode_member` varchar(20) DEFAULT NULL,
  `tanggal_daftar` date DEFAULT NULL,
  `poin` int(11) NOT NULL DEFAULT 0,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pelanggan_toko_telepon` (`toko_id`,`nomor_telepon`),
  UNIQUE KEY `uk_pelanggan_kode_member` (`kode_member`),
  KEY `idx_pelanggan_toko_jenis` (`toko_id`,`jenis`),
  CONSTRAINT `fk_pelanggan_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kolom pelanggan_id (sementara NULL sampai data dipindahkan)
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan' AND COLUMN_NAME = 'pelanggan_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `pemesanan` ADD COLUMN `pelanggan_id` INT(11) NULL DEFAULT NULL AFTER `pengguna_id`',
  'SELECT ''pemesanan.pelanggan_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'antrian_pesanan' AND COLUMN_NAME = 'pelanggan_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `antrian_pesanan` ADD COLUMN `pelanggan_id` INT(11) NULL DEFAULT NULL AFTER `toko_id`',
  'SELECT ''antrian_pesanan.pelanggan_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ====================================================================================================
-- 1b. Pindahkan nama + telepon ke pelanggan (hanya bila kolom lama masih ada)
--     Sumber: pemesanan DAN antrian_pesanan. Telepon kosong = NULL. Pelanggan dengan telepon = satu per (toko, telepon);
--     tanpa telepon = satu per (toko, nama). Telepon di-TRIM, jadi variasi spasi tidak menjadi dua pelanggan.
--     Hasil: nama lama dipakai apa adanya (tidak ada nama yang diubah); tiap pelanggan baru jenisnya 'umum'.
--     Catatan: variasi penulisan telepon yang berbeda (mis. 0812… vs +62812…) tetap menjadi dua pelanggan; itu tidak
--     dinormalisasi di SQL. Gabungkan manual lewat halaman bila perlu.
-- ====================================================================================================
SET @pindah := (SELECT COUNT(*) = 2 FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'nama_pelanggan' AND TABLE_NAME IN ('pemesanan', 'antrian_pesanan'));

SET @sql := IF(@pindah = 1,
  'INSERT IGNORE INTO `pelanggan` (`toko_id`, `jenis`, `nama`, `nomor_telepon`)
   SELECT `s`.`toko_id`, ''umum'', MAX(`s`.`nama`), `s`.`telepon`
   FROM (SELECT `toko_id`, NULLIF(TRIM(`nomor_telepon`), '''') AS `telepon`, TRIM(`nama_pelanggan`) AS `nama` FROM `pemesanan`
         UNION ALL
         SELECT `toko_id`, NULLIF(TRIM(`nomor_telepon`), ''''), TRIM(`nama_pelanggan`) FROM `antrian_pesanan`) AS `s`
   WHERE `s`.`telepon` IS NOT NULL
   GROUP BY `s`.`toko_id`, `s`.`telepon`',
  'SELECT ''lewati: kolom nama_pelanggan sudah dibuang (pelanggan telepon)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@pindah = 1,
  'INSERT INTO `pelanggan` (`toko_id`, `jenis`, `nama`, `nomor_telepon`)
   SELECT `s`.`toko_id`, ''umum'', `s`.`nama`, NULL
   FROM (SELECT `toko_id`, NULLIF(TRIM(`nomor_telepon`), '''') AS `telepon`, TRIM(`nama_pelanggan`) AS `nama` FROM `pemesanan`
         UNION ALL
         SELECT `toko_id`, NULLIF(TRIM(`nomor_telepon`), ''''), TRIM(`nama_pelanggan`) FROM `antrian_pesanan`) AS `s`
   WHERE `s`.`telepon` IS NULL
     AND NOT EXISTS (SELECT 1 FROM `pelanggan` AS `x`
                     WHERE `x`.`toko_id` = `s`.`toko_id` AND `x`.`nomor_telepon` IS NULL AND `x`.`nama` = `s`.`nama`)
   GROUP BY `s`.`toko_id`, `s`.`nama`',
  'SELECT ''lewati: kolom nama_pelanggan sudah dibuang (pelanggan tanpa telepon)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@pindah = 1,
  'UPDATE `pemesanan` AS `p`
   JOIN `pelanggan` AS `pl`
     ON `pl`.`toko_id` = `p`.`toko_id`
    AND `pl`.`nomor_telepon` <=> NULLIF(TRIM(`p`.`nomor_telepon`), '''')
    AND (`pl`.`nomor_telepon` IS NOT NULL OR `pl`.`nama` = TRIM(`p`.`nama_pelanggan`))
   SET `p`.`pelanggan_id` = `pl`.`id`
   WHERE `p`.`pelanggan_id` IS NULL',
  'SELECT ''lewati: pemesanan sudah terhubung'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@pindah = 1,
  'UPDATE `antrian_pesanan` AS `a`
   JOIN `pelanggan` AS `pl`
     ON `pl`.`toko_id` = `a`.`toko_id`
    AND `pl`.`nomor_telepon` <=> NULLIF(TRIM(`a`.`nomor_telepon`), '''')
    AND (`pl`.`nomor_telepon` IS NOT NULL OR `pl`.`nama` = TRIM(`a`.`nama_pelanggan`))
   SET `a`.`pelanggan_id` = `pl`.`id`
   WHERE `a`.`pelanggan_id` IS NULL',
  'SELECT ''lewati: antrian sudah terhubung'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Semua baris harus sudah punya pelanggan. Bila masih ada yang NULL, perintah ini GAGAL (aman): periksa dulu.
ALTER TABLE `pemesanan` MODIFY `pelanggan_id` INT(11) NOT NULL;
ALTER TABLE `antrian_pesanan` MODIFY `pelanggan_id` INT(11) NOT NULL;

-- Kunci asing + indeks pelanggan_id
SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan' AND INDEX_NAME = 'idx_pemesanan_pelanggan');
SET @sql := IF(@ada = 0, 'ALTER TABLE `pemesanan` ADD INDEX `idx_pemesanan_pelanggan` (`pelanggan_id`)', 'SELECT ''idx_pemesanan_pelanggan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan' AND CONSTRAINT_NAME = 'fk_pemesanan_pelanggan');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `pemesanan` ADD CONSTRAINT `fk_pemesanan_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE',
  'SELECT ''fk_pemesanan_pelanggan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'antrian_pesanan' AND INDEX_NAME = 'idx_antrian_pelanggan');
SET @sql := IF(@ada = 0, 'ALTER TABLE `antrian_pesanan` ADD INDEX `idx_antrian_pelanggan` (`pelanggan_id`)', 'SELECT ''idx_antrian_pelanggan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'antrian_pesanan' AND CONSTRAINT_NAME = 'fk_antrian_pelanggan');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `antrian_pesanan` ADD CONSTRAINT `fk_antrian_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE',
  'SELECT ''fk_antrian_pelanggan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Buang nama + telepon dari pemesanan dan antrian_pesanan (hanya bila masih ada)
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan' AND COLUMN_NAME = 'nama_pelanggan');
SET @sql := IF(@ada = 1,
  'ALTER TABLE `pemesanan` DROP COLUMN `nama_pelanggan`, DROP COLUMN `nomor_telepon`',
  'SELECT ''pemesanan: nama_pelanggan sudah dibuang'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'antrian_pesanan' AND COLUMN_NAME = 'nama_pelanggan');
SET @sql := IF(@ada = 1,
  'ALTER TABLE `antrian_pesanan` DROP COLUMN `nama_pelanggan`, DROP COLUMN `nomor_telepon`',
  'SELECT ''antrian_pesanan: nama_pelanggan sudah dibuang'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ====================================================================================================
-- 2. Transaksi bahan baku (pembelian / masuk bahan baku) + detailnya
-- ====================================================================================================
-- status_stok: 'belum_masuk' = uang / nota dicatat tetapi stok belum ditambah (menunggu tombol "Masukkan ke stok");
--              'sudah_masuk' = stok sudah bertambah (langsung saat simpan, atau lewat tombol itu).
CREATE TABLE IF NOT EXISTS `transaksi_bahan_baku` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `nomor_nota` varchar(100) NOT NULL,
  `pihak` varchar(255) DEFAULT NULL,
  `tanggal` date NOT NULL,
  `total_biaya` decimal(15,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(500) DEFAULT NULL,
  `status_stok` enum('belum_masuk','sudah_masuk') NOT NULL DEFAULT 'belum_masuk',
  `masuk_stok_pada` timestamp NULL DEFAULT NULL,
  `pengguna_id` int(11) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_transaksi_bb_nota` (`toko_id`,`nomor_nota`),
  KEY `idx_transaksi_bb_tanggal` (`toko_id`,`tanggal`),
  KEY `idx_transaksi_bb_pengguna` (`pengguna_id`),
  CONSTRAINT `fk_transaksi_bb_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_transaksi_bb_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- isi: salinan teks baris (JSON: nama bahan, satuan, jumlah, harga) saat transaksi disimpan, seperti isi_pesanan pada antrian.
--      Tetap terbaca walau bahan dihapus / diganti nama (bahan_baku_id menjadi NULL).
CREATE TABLE IF NOT EXISTS `detail_transaksi_bahan_baku` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaksi_bahan_baku_id` int(11) NOT NULL,
  `bahan_baku_id` int(11) DEFAULT NULL,
  `isi` text NOT NULL,
  `jumlah_input` decimal(15,2) NOT NULL DEFAULT 0.00,
  `harga_satuan` decimal(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_dtbb_transaksi` (`transaksi_bahan_baku_id`),
  KEY `idx_dtbb_bahan` (`bahan_baku_id`),
  CONSTRAINT `fk_dtbb_transaksi` FOREIGN KEY (`transaksi_bahan_baku_id`) REFERENCES `transaksi_bahan_baku` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_dtbb_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- mutasi_kas.transaksi_bahan_baku_id: mutasi keluar dari pembelian bahan baku menunjuk transaksinya
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'transaksi_bahan_baku_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `mutasi_kas` ADD COLUMN `transaksi_bahan_baku_id` INT(11) NULL DEFAULT NULL AFTER `pelunasan_id`',
  'SELECT ''mutasi_kas.transaksi_bahan_baku_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND INDEX_NAME = 'idx_mutasi_transaksi_bb');
SET @sql := IF(@ada = 0, 'ALTER TABLE `mutasi_kas` ADD INDEX `idx_mutasi_transaksi_bb` (`transaksi_bahan_baku_id`)', 'SELECT ''idx_mutasi_transaksi_bb sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND CONSTRAINT_NAME = 'fk_mutasi_transaksi_bb');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `mutasi_kas` ADD CONSTRAINT `fk_mutasi_transaksi_bb` FOREIGN KEY (`transaksi_bahan_baku_id`) REFERENCES `transaksi_bahan_baku` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
  'SELECT ''fk_mutasi_transaksi_bb sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ====================================================================================================
-- 3. Diskon: hapus tipe KATEGORI, lalu item_diskon tanpa polimorfik
-- ====================================================================================================
-- 3a. Diskon kategori (tipe potongan_kategori) beserta sasarannya dibuang. Hanya bila enum-nya masih memuatnya.
SET @kat := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'diskon' AND COLUMN_NAME = 'tipe_diskon' AND COLUMN_TYPE LIKE '%potongan_kategori%');

SET @sql := IF(@kat = 1,
  'UPDATE `detail_pemesanan` SET `diskon_id` = NULL WHERE `diskon_id` IN (SELECT `id` FROM `diskon` WHERE `tipe_diskon` = ''potongan_kategori'')',
  'SELECT ''tidak ada diskon kategori (detail)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@kat = 1,
  'DELETE FROM `item_diskon` WHERE `diskon_id` IN (SELECT `id` FROM `diskon` WHERE `tipe_diskon` = ''potongan_kategori'')',
  'SELECT ''tidak ada diskon kategori (item)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@kat = 1,
  'DELETE FROM `diskon` WHERE `tipe_diskon` = ''potongan_kategori''',
  'SELECT ''tidak ada diskon kategori (diskon)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@kat = 1,
  'ALTER TABLE `diskon` MODIFY `tipe_diskon` enum(''paket_harga'',''potongan_produk'',''bahan_baku_kritis'') NOT NULL',
  'SELECT ''enum tipe_diskon sudah tanpa kategori'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3b. item_diskon: kolom baru produk_id + bahan_baku_id (hanya bila jenis_sasaran / id_sasaran masih ada)
SET @sas := (SELECT COUNT(*) = 2 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND COLUMN_NAME IN ('jenis_sasaran', 'id_sasaran'));

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND COLUMN_NAME = 'produk_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `item_diskon` ADD COLUMN `produk_id` INT(11) NULL DEFAULT NULL AFTER `diskon_id`, ADD COLUMN `bahan_baku_id` INT(11) NULL DEFAULT NULL AFTER `produk_id`',
  'SELECT ''item_diskon.produk_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Sasaran yang induknya sudah tidak ada dibuang (kalau tidak, kunci asing di bawah gagal)
SET @sql := IF(@sas = 1,
  'DELETE FROM `item_diskon` WHERE `jenis_sasaran` = ''produk'' AND `id_sasaran` NOT IN (SELECT `id` FROM `produk`)',
  'SELECT ''lewati: item_diskon sudah tanpa polimorfik (produk yatim)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@sas = 1,
  'DELETE FROM `item_diskon` WHERE `jenis_sasaran` = ''bahan_baku'' AND `id_sasaran` NOT IN (SELECT `id` FROM `bahan_baku`)',
  'SELECT ''lewati: item_diskon sudah tanpa polimorfik (bahan yatim)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Sasaran kategori (dari diskon non-kategori yang ikut punya baris kategori) ikut dibuang
SET @sql := IF(@sas = 1,
  'DELETE FROM `item_diskon` WHERE `jenis_sasaran` = ''kategori''',
  'SELECT ''lewati: tidak ada sasaran kategori'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@sas = 1,
  'UPDATE `item_diskon` SET `produk_id` = `id_sasaran` WHERE `jenis_sasaran` = ''produk'' AND `produk_id` IS NULL',
  'SELECT ''lewati: produk_id sudah diisi'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@sas = 1,
  'UPDATE `item_diskon` SET `bahan_baku_id` = `id_sasaran` WHERE `jenis_sasaran` = ''bahan_baku'' AND `bahan_baku_id` IS NULL',
  'SELECT ''lewati: bahan_baku_id sudah diisi'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Sasaran ganda (diskon yang sama, produk / bahan yang sama) disisakan satu, yang id-nya paling kecil
DELETE `d1` FROM `item_diskon` AS `d1`
  JOIN `item_diskon` AS `d2`
    ON `d2`.`diskon_id` = `d1`.`diskon_id` AND `d2`.`id` < `d1`.`id`
   AND ((`d1`.`produk_id` IS NOT NULL AND `d2`.`produk_id` = `d1`.`produk_id`)
     OR (`d1`.`bahan_baku_id` IS NOT NULL AND `d2`.`bahan_baku_id` = `d1`.`bahan_baku_id`));

-- Baris tanpa sasaran sama sekali tidak bermakna
SET @sql := IF(@sas = 1,
  'DELETE FROM `item_diskon` WHERE `produk_id` IS NULL AND `bahan_baku_id` IS NULL',
  'SELECT ''lewati: tidak ada baris kosong'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Kolom polimorfik dibuang (indeks lama yang memuatnya ikut hilang otomatis)
SET @sql := IF(@sas = 1,
  'ALTER TABLE `item_diskon` DROP COLUMN `jenis_sasaran`, DROP COLUMN `id_sasaran`',
  'SELECT ''kolom polimorfik item_diskon sudah dibuang'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3c. Indeks, kunci asing, dan aturan "tepat satu sasaran"
SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND INDEX_NAME = 'uk_item_diskon_produk');
SET @sql := IF(@ada = 0, 'ALTER TABLE `item_diskon` ADD UNIQUE KEY `uk_item_diskon_produk` (`diskon_id`, `produk_id`)', 'SELECT ''uk_item_diskon_produk sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND INDEX_NAME = 'uk_item_diskon_bahan');
SET @sql := IF(@ada = 0, 'ALTER TABLE `item_diskon` ADD UNIQUE KEY `uk_item_diskon_bahan` (`diskon_id`, `bahan_baku_id`)', 'SELECT ''uk_item_diskon_bahan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND INDEX_NAME = 'idx_item_diskon_produk');
SET @sql := IF(@ada = 0, 'ALTER TABLE `item_diskon` ADD INDEX `idx_item_diskon_produk` (`produk_id`)', 'SELECT ''idx_item_diskon_produk sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND INDEX_NAME = 'idx_item_diskon_bahan');
SET @sql := IF(@ada = 0, 'ALTER TABLE `item_diskon` ADD INDEX `idx_item_diskon_bahan` (`bahan_baku_id`)', 'SELECT ''idx_item_diskon_bahan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND CONSTRAINT_NAME = 'fk_item_diskon_produk');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `item_diskon` ADD CONSTRAINT `fk_item_diskon_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE ON UPDATE CASCADE',
  'SELECT ''fk_item_diskon_produk sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND CONSTRAINT_NAME = 'fk_item_diskon_bahan');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `item_diskon` ADD CONSTRAINT `fk_item_diskon_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE CASCADE ON UPDATE CASCADE',
  'SELECT ''fk_item_diskon_bahan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Aturan "tepat satu dari produk_id / bahan_baku_id" TIDAK dipasang sebagai CHECK di database.
-- MySQL 8 menolak CHECK pada kolom yang dipakai FK dengan ON UPDATE CASCADE (error 1901).
-- Aturan ini dijaga kode: DiskonRepository::gantiItem hanya mengisi satu kolom per baris,
-- dan jenis sasaran diambil dari tipe diskon di DiskonService.

-- ====================================================================================================
-- 4. Fitur TARGET dihapus: item_target (anak) lebih dulu, lalu target_penjualan
-- ====================================================================================================
DROP TABLE IF EXISTS `item_target`;
DROP TABLE IF EXISTS `target_penjualan`;

-- ====================================================================================================
-- 5. fitur: judul halaman tanpa kata "Target", dan halaman baru
-- ====================================================================================================
UPDATE `fitur` SET `nama_fitur` = 'Pengaturan Toko' WHERE `path_berkas` = 'toko.php';
UPDATE `fitur` SET `nama_fitur` = 'Perusahaan' WHERE `path_berkas` = 'multicabang/perusahaan.php';

INSERT IGNORE INTO `fitur` (`nama_fitur`, `path_berkas`, `kategori`) VALUES
  ('Transaksi Bahan Baku', 'transaksi_bahan_baku.php', 'Produk & Inventaris'),
  ('Pelanggan Member', 'pelanggan_member.php', 'Transaksi'),
  ('Antrian Pesanan', 'antrian_pesanan.php', 'Transaksi');

-- ====================================================================================================
-- Pemeriksaan (hanya membaca). Bandingkan dengan jumlah sebelum migrasi:
--   pemesanan = jumlah lama; antrian_pesanan = jumlah lama; pelanggan = jumlah pelanggan unik per toko (telepon / nama).
--   Kolom nama_pelanggan / nomor_telepon sudah tidak ada di pemesanan dan antrian_pesanan.
-- ====================================================================================================
SELECT COUNT(*) AS jumlah_pelanggan FROM `pelanggan`;
SELECT COUNT(*) AS jumlah_pemesanan FROM `pemesanan`;
SELECT COUNT(*) AS jumlah_antrian FROM `antrian_pesanan`;
SELECT COUNT(*) AS item_diskon_tanpa_sasaran FROM `item_diskon` WHERE `produk_id` IS NULL AND `bahan_baku_id` IS NULL;
