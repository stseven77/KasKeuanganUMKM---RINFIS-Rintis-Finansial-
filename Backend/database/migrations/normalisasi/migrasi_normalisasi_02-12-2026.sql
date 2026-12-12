-- ====================================================================================================
-- Migrasi normalisasi Rinfis 02-12-2026: dari skema phpMyAdmin 28-11-2026 ke rancangan kamus data normalisasi 02-12-2026
-- (database/skema-awal/skema_normalisasi_03-12-2026.sql memuat skema akhirnya, termasuk perubahan lanjutan 03-12-2026).
-- 
-- BELUM DIUJI di MySQL / MariaDB (sandbox pembuat berkas ini tidak punya keduanya). WAJIB:
--   1. Ekspor / backup database lengkap lebih dulu (phpMyAdmin > Ekspor > Cepat > SQL).
--   2. Jalankan database/migrations/normalisasi/diagnosa_sebelum_normalisasi.sql dulu; semua angkanya harus 0 (atau Anda paham akibatnya).
--   3. Coba di salinan database (bukan produksi) dulu.
--   4. Jalankan berkas ini di tab SQL phpMyAdmin (satu kali penuh), lalu migrasi_lanjutan_03-12-2026.sql.
--   5. Setelah semua uji lulus: lepas_normalisasi_02-12-2026.sql membuang tabel arsip (*_lama).
-- Berkas ini AMAN DIULANG: tiap langkah memeriksa information_schema lebih dulu. Bila berhenti di tengah karena galat data, perbaiki
-- datanya lalu jalankan ulang dari awal.
-- 
-- Yang dilakukan (urut):
--   A. tabel arsip + tabel baru (pelunasan_tagihan, meja, item_target)       F. gabung tagihan_admin -> tagihan / pelunasan_tagihan
--   B. ganti nama tabel (10 tabel)                                           G. mutasi_kas (toko_id, tagihan_id dibuang; pelunasan_id)
--   C. paket langganan: users -> perusahaan; perusahaan internal super admin H. tabel lain: kolom dibuang / ganti nama / NOT NULL
--   D. ganti nama kolom + buang kolom per tabel                              I. kunci asing baru + indeks
--   E. pecah baris pembayaran tagihan -> pelunasan_tagihan; petakan mutasi
-- 
-- Beda yang disengaja dengan kamus: pengguna.perusahaan_id memakai kunci asing RESTRICT (bukan SET NULL: kolom NOT NULL).
-- Batasan data lama yang tidak bisa dipetakan sempurna: pasangan mutasi_kas <-> pelunasan lama dicocokkan lewat (tagihan, akun, nominal, urutan);
-- yang tidak cocok tetap sebagai mutasi manual. Urutan tampil katalog fitur kini mengikuti id (kolom urutan dibuang).
-- ====================================================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET @old_sql_mode = @@SQL_MODE;
SET SQL_MODE = REPLACE(@@SQL_MODE, 'ONLY_FULL_GROUP_BY', '');

-- ====================================================================================================
-- A. TABEL BARU DAN TABEL ARSIP
-- ====================================================================================================
-- meja (baru)
CREATE TABLE IF NOT EXISTS `meja` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `nama_meja` varchar(50) NOT NULL,
  `kapasitas` int(11) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_meja_toko_nama` (`toko_id`,`nama_meja`),
  CONSTRAINT `fk_meja_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- pelunasan_tagihan (baru; kolom asal_* sementara, dibuang di akhir bagian E / F)
CREATE TABLE IF NOT EXISTS `pelunasan_tagihan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tagihan_id` int(11) NOT NULL,
  `jenis_bayar` enum('awal','bayar') NOT NULL DEFAULT 'bayar',
  `nominal_bayar` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tanggal_bayar` date NOT NULL,
  `keterangan` varchar(500) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  `asal_id` int(11) DEFAULT NULL COMMENT 'SEMENTARA: id baris pembayaran lama di tagihan',
  `asal_admin_id` int(11) DEFAULT NULL COMMENT 'SEMENTARA: id baris pembayaran lama di tagihan_admin',
  `asal_akun_id` int(11) DEFAULT NULL COMMENT 'SEMENTARA: akun pembayaran lama',
  PRIMARY KEY (`id`),
  KEY `idx_pelunasan_tagihan` (`tagihan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- item_target (baru; jenis "bahan_baku" ditambahkan di migrasi lanjutan 03-12-2026)
CREATE TABLE IF NOT EXISTS `item_target` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `target_penjualan_id` int(11) NOT NULL,
  `jenis_sasaran` enum('produk','kategori') NOT NULL,
  `id_sasaran` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_item_target` (`target_penjualan_id`,`jenis_sasaran`,`id_sasaran`),
  KEY `idx_item_target_sasaran` (`jenis_sasaran`,`id_sasaran`),
  CONSTRAINT `fk_item_target_target` FOREIGN KEY (`target_penjualan_id`) REFERENCES `target_penjualan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- arsip riwayat_stok baris PRODUK (bahan_baku_id kosong) -> riwayat_stok_produk_lama (DROP setelah uji)
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'produk_id') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok_produk_lama') = 0, 'CREATE TABLE `riwayat_stok_produk_lama` AS SELECT * FROM `riwayat_stok` WHERE `bahan_baku_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- arsip ulasan yang tidak bisa dipertahankan (tanpa pesanan / ganda per pesanan) -> ulasan_pelanggan_lama
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan') > 0 OR (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'feedback_pelanggan_usaha') > 0, 'CREATE TABLE IF NOT EXISTS `ulasan_pelanggan_lama` (`id` int(11) NOT NULL, `toko_id` int(11) DEFAULT NULL, `transaksi_id` int(11) DEFAULT NULL, `pemesanan_id` int(11) DEFAULT NULL, `nama_pelanggan` varchar(255) DEFAULT NULL, `bintang` tinyint(4) DEFAULT NULL, `komentar` text DEFAULT NULL, `created_at` timestamp NULL DEFAULT NULL, `alasan` varchar(100) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ====================================================================================================
-- B. GANTI NAMA TABEL
-- ====================================================================================================
-- tabel akses_halaman -> fitur
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'akses_halaman') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fitur') = 0, 'RENAME TABLE `akses_halaman` TO `fitur`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tabel user_akses_halaman -> pengguna_fitur
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_akses_halaman') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna_fitur') = 0, 'RENAME TABLE `user_akses_halaman` TO `pengguna_fitur`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tabel users -> pengguna
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna') = 0, 'RENAME TABLE `users` TO `pengguna`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tabel bahan_baku_konversi -> konversi_bahan_baku
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bahan_baku_konversi') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_bahan_baku') = 0, 'RENAME TABLE `bahan_baku_konversi` TO `konversi_bahan_baku`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tabel diskon_item -> item_diskon
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'diskon_item') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon') = 0, 'RENAME TABLE `diskon_item` TO `item_diskon`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tabel feedback_pelanggan_usaha -> ulasan_pelanggan
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'feedback_pelanggan_usaha') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan') = 0, 'RENAME TABLE `feedback_pelanggan_usaha` TO `ulasan_pelanggan`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tabel feedback_website -> masukan_website
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'feedback_website') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'masukan_website') = 0, 'RENAME TABLE `feedback_website` TO `masukan_website`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tabel otp_tokens -> kode_otp
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'otp_tokens') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kode_otp') = 0, 'RENAME TABLE `otp_tokens` TO `kode_otp`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tabel resep_item -> item_resep
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'resep_item') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_resep') = 0, 'RENAME TABLE `resep_item` TO `item_resep`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tabel resep_konversi_pemakaian -> konversi_pemakaian_resep
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'resep_konversi_pemakaian') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_pemakaian_resep') = 0, 'RENAME TABLE `resep_konversi_pemakaian` TO `konversi_pemakaian_resep`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ====================================================================================================
-- C. PAKET LANGGANAN: pengguna -> perusahaan; PERUSAHAAN INTERNAL untuk super admin
-- ====================================================================================================
-- tambah perusahaan.paket
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'paket') = 0, 'ALTER TABLE `perusahaan` ADD COLUMN `paket` enum(''free'',''starter'',''premium'',''bisnis'',''enterprise'',''custom'') DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tambah perusahaan.periode_paket
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'periode_paket') = 0, 'ALTER TABLE `perusahaan` ADD COLUMN `periode_paket` enum(''bulanan'',''enam_bulan'',''tahunan'') NOT NULL DEFAULT ''bulanan''', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tambah perusahaan.batas_toko
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'batas_toko') = 0, 'ALTER TABLE `perusahaan` ADD COLUMN `batas_toko` int(11) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- owner yang belum punya perusahaan -> buat perusahaan kosong
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'role') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'asal_user_id') > 0, 'INSERT INTO `perusahaan` (`nama_perusahaan`, `logo`, `alamat_pusat`, `telepon`, `email_bisnis`, `asal_user_id`) SELECT ''-'', NULL, NULL, ''-'', ''-'', u.`id` FROM `pengguna` u WHERE u.`role` = ''owner'' AND u.`perusahaan_id` IS NULL AND NOT EXISTS (SELECT 1 FROM `perusahaan` p WHERE p.`asal_user_id` = u.`id`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'role') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'asal_user_id') > 0, 'UPDATE `pengguna` u JOIN `perusahaan` p ON p.`asal_user_id` = u.`id` SET u.`perusahaan_id` = p.`id` WHERE u.`perusahaan_id` IS NULL AND u.`role` = ''owner''', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- staf tanpa perusahaan -> perusahaan tokonya
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'perusahaan_id') > 0, 'UPDATE `pengguna` u JOIN `toko` t ON t.`id` = u.`toko_id` SET u.`perusahaan_id` = t.`perusahaan_id` WHERE u.`perusahaan_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- paket, periode_paket, batas_toko milik owner -> perusahaannya
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'paket') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'role') > 0, 'UPDATE `perusahaan` pr JOIN `pengguna` u ON u.`perusahaan_id` = pr.`id` AND u.`role` = ''owner'' SET pr.`paket` = u.`paket`, pr.`periode_paket` = u.`periode_paket`, pr.`batas_toko` = u.`batas_toko`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- perusahaan INTERNAL (super admin masuk perusahaan ini; paket enterprise)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'perusahaan_id') > 0, 'INSERT INTO `perusahaan` (`nama_perusahaan`, `logo`, `alamat_pusat`, `telepon`, `email_bisnis`, `paket`, `periode_paket`) SELECT ''Internal Rinfis (super admin)'', NULL, NULL, ''-'', ''-'', ''enterprise'', ''tahunan'' FROM DUAL WHERE EXISTS (SELECT 1 FROM `pengguna` WHERE `perusahaan_id` IS NULL) AND NOT EXISTS (SELECT 1 FROM `perusahaan` WHERE `nama_perusahaan` = ''Internal Rinfis (super admin)'')', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- sisa pengguna tanpa perusahaan (super admin, dan akun yatim) -> perusahaan internal
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'perusahaan_id') > 0, 'UPDATE `pengguna` SET `perusahaan_id` = (SELECT `id` FROM `perusahaan` WHERE `nama_perusahaan` = ''Internal Rinfis (super admin)'' ORDER BY `id` LIMIT 1) WHERE `perusahaan_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ====================================================================================================
-- D. GANTI NAMA KOLOM DAN BUANG KOLOM (per tabel)
-- ====================================================================================================
-- ---- pengguna_fitur
-- pengguna_fitur.users_id -> pengguna_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna_fitur' AND COLUMN_NAME = 'users_id') > 0, 'ALTER TABLE `pengguna_fitur` CHANGE `users_id` `pengguna_id` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pengguna_fitur.akses_halaman_id -> fitur_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna_fitur' AND COLUMN_NAME = 'akses_halaman_id') > 0, 'ALTER TABLE `pengguna_fitur` CHANGE `akses_halaman_id` `fitur_id` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pengguna_fitur.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna_fitur' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `pengguna_fitur` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- fitur (dulu akses_halaman)
-- fitur nonaktif dihapus (hak aksesnya ikut)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fitur' AND COLUMN_NAME = 'aktif') > 0, 'DELETE FROM `pengguna_fitur` WHERE `fitur_id` IN (SELECT `id` FROM `fitur` WHERE `aktif` = 0)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fitur' AND COLUMN_NAME = 'aktif') > 0, 'DELETE FROM `fitur` WHERE `aktif` = 0', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- fitur.nama_halaman -> nama_fitur
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fitur' AND COLUMN_NAME = 'nama_halaman') > 0, 'ALTER TABLE `fitur` CHANGE `nama_halaman` `nama_fitur` varchar(255) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- fitur.file_path -> path_berkas
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fitur' AND COLUMN_NAME = 'file_path') > 0, 'ALTER TABLE `fitur` CHANGE `file_path` `path_berkas` varchar(255) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang fitur.urutan
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fitur' AND COLUMN_NAME = 'urutan') > 0, 'ALTER TABLE `fitur` DROP COLUMN `urutan`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang fitur.aktif
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fitur' AND COLUMN_NAME = 'aktif') > 0, 'ALTER TABLE `fitur` DROP COLUMN `aktif`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- pengguna (dulu users)
-- pengguna.password -> kata_sandi
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'password') > 0, 'ALTER TABLE `pengguna` CHANGE `password` `kata_sandi` varchar(255) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pengguna.role -> peran
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'role') > 0, 'ALTER TABLE `pengguna` CHANGE `role` `peran` enum(''super_admin'',''owner'',''owner_cabang'',''karyawan'',''penjaga_pusat'') NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pengguna.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `pengguna` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pengguna.google_id -> id_google
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'google_id') > 0, 'ALTER TABLE `pengguna` CHANGE `google_id` `id_google` varchar(255) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pengguna.role_asli -> peran_asli
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'role_asli') > 0, 'ALTER TABLE `pengguna` CHANGE `role_asli` `peran_asli` varchar(20) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang pengguna.paket
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'paket') > 0, 'ALTER TABLE `pengguna` DROP COLUMN `paket`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang pengguna.periode_paket
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'periode_paket') > 0, 'ALTER TABLE `pengguna` DROP COLUMN `periode_paket`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang pengguna.batas_toko
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'batas_toko') > 0, 'ALTER TABLE `pengguna` DROP COLUMN `batas_toko`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing pengguna.perusahaan_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'perusahaan_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `pengguna` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pengguna.perusahaan_id NOT NULL
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND COLUMN_NAME = 'perusahaan_id') > 0, 'ALTER TABLE `pengguna` MODIFY `perusahaan_id` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- perusahaan
-- perusahaan.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `perusahaan` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing perusahaan.asal_user_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'asal_user_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `perusahaan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang perusahaan.asal_user_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'asal_user_id') > 0, 'ALTER TABLE `perusahaan` DROP COLUMN `asal_user_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- kode_otp, masukan_website
-- kode_otp.users_id -> pengguna_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kode_otp' AND COLUMN_NAME = 'users_id') > 0, 'ALTER TABLE `kode_otp` CHANGE `users_id` `pengguna_id` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- kode_otp.otp_code -> kode
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kode_otp' AND COLUMN_NAME = 'otp_code') > 0, 'ALTER TABLE `kode_otp` CHANGE `otp_code` `kode` varchar(255) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- kode_otp.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kode_otp' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `kode_otp` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- kode_otp.expires_at -> kedaluwarsa_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kode_otp' AND COLUMN_NAME = 'expires_at') > 0, 'ALTER TABLE `kode_otp` CHANGE `expires_at` `kedaluwarsa_pada` timestamp NOT NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- masukan_website.users_id -> pengguna_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'masukan_website' AND COLUMN_NAME = 'users_id') > 0, 'ALTER TABLE `masukan_website` CHANGE `users_id` `pengguna_id` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- masukan_website.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'masukan_website' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `masukan_website` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- antrian_pesanan, diskon, item_diskon, toko, target_penjualan, resep, pengaturan_struk
-- antrian_pesanan.ip_hash -> hash_ip
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'antrian_pesanan' AND COLUMN_NAME = 'ip_hash') > 0, 'ALTER TABLE `antrian_pesanan` CHANGE `ip_hash` `hash_ip` char(40) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- diskon.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'diskon' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `diskon` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- item_diskon.target_tipe -> jenis_sasaran
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND COLUMN_NAME = 'target_tipe') > 0, 'ALTER TABLE `item_diskon` CHANGE `target_tipe` `jenis_sasaran` enum(''produk'',''kategori'',''bahan_baku'') NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- item_diskon.target_id -> id_sasaran
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND COLUMN_NAME = 'target_id') > 0, 'ALTER TABLE `item_diskon` CHANGE `target_id` `id_sasaran` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- item_diskon.qty_syarat -> jumlah_syarat
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'item_diskon' AND COLUMN_NAME = 'qty_syarat') > 0, 'ALTER TABLE `item_diskon` CHANGE `qty_syarat` `jumlah_syarat` int(11) NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- toko.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'toko' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `toko` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- target_penjualan.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'target_penjualan' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `target_penjualan` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- resep.hasil_per_batch -> hasil_per_produksi
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'resep' AND COLUMN_NAME = 'hasil_per_batch') > 0, 'ALTER TABLE `resep` CHANGE `hasil_per_batch` `hasil_per_produksi` decimal(15,2) NOT NULL DEFAULT 1.00', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- resep.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'resep' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `resep` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pengaturan_struk.updated_at -> diubah_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengaturan_struk' AND COLUMN_NAME = 'updated_at') > 0, 'ALTER TABLE `pengaturan_struk` CHANGE `updated_at` `diubah_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- kategori: ikon, warna dibuang
-- buang kategori.ikon
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kategori' AND COLUMN_NAME = 'ikon') > 0, 'ALTER TABLE `kategori` DROP COLUMN `ikon`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang kategori.warna
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kategori' AND COLUMN_NAME = 'warna') > 0, 'ALTER TABLE `kategori` DROP COLUMN `warna`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- target_penjualan: kategori_id / produk_id -> item_target
-- sasaran produk
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'target_penjualan' AND COLUMN_NAME = 'produk_id') > 0, 'INSERT IGNORE INTO `item_target` (`target_penjualan_id`, `jenis_sasaran`, `id_sasaran`) SELECT `id`, ''produk'', `produk_id` FROM `target_penjualan` WHERE `produk_id` IS NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- sasaran kategori (target yang punya produk memakai produk saja, seperti aturan lama)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'target_penjualan' AND COLUMN_NAME = 'kategori_id') > 0, 'INSERT IGNORE INTO `item_target` (`target_penjualan_id`, `jenis_sasaran`, `id_sasaran`) SELECT `id`, ''kategori'', `kategori_id` FROM `target_penjualan` WHERE `kategori_id` IS NOT NULL AND `produk_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing target_penjualan.produk_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'target_penjualan' AND COLUMN_NAME = 'produk_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `target_penjualan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang target_penjualan.produk_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'target_penjualan' AND COLUMN_NAME = 'produk_id') > 0, 'ALTER TABLE `target_penjualan` DROP COLUMN `produk_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing target_penjualan.kategori_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'target_penjualan' AND COLUMN_NAME = 'kategori_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `target_penjualan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang target_penjualan.kategori_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'target_penjualan' AND COLUMN_NAME = 'kategori_id') > 0, 'ALTER TABLE `target_penjualan` DROP COLUMN `kategori_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- konversi_pemakaian_resep: satuan_konversi, jumlah_dasar, satuan_dasar dibuang; aturan konversi wajib
-- isi aturan konversi yang kosong dari satuan_konversi (sebelum kolom itu dibuang)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_pemakaian_resep' AND COLUMN_NAME = 'satuan_konversi') > 0, 'UPDATE `konversi_pemakaian_resep` k JOIN `item_resep` ri ON ri.`id` = k.`resep_item_id` JOIN `konversi_bahan_baku` kb ON kb.`bahan_baku_id` = ri.`bahan_baku_id` AND kb.`satuan_tujuan` = k.`satuan_konversi` SET k.`bahan_baku_konversi_id` = kb.`id` WHERE k.`bahan_baku_konversi_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- baris tanpa aturan konversi tidak bisa dipakai lagi dan dihapus
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_pemakaian_resep') > 0, 'DELETE FROM `konversi_pemakaian_resep` WHERE `bahan_baku_konversi_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang konversi_pemakaian_resep.satuan_konversi
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_pemakaian_resep' AND COLUMN_NAME = 'satuan_konversi') > 0, 'ALTER TABLE `konversi_pemakaian_resep` DROP COLUMN `satuan_konversi`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang konversi_pemakaian_resep.jumlah_dasar
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_pemakaian_resep' AND COLUMN_NAME = 'jumlah_dasar') > 0, 'ALTER TABLE `konversi_pemakaian_resep` DROP COLUMN `jumlah_dasar`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang konversi_pemakaian_resep.satuan_dasar
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_pemakaian_resep' AND COLUMN_NAME = 'satuan_dasar') > 0, 'ALTER TABLE `konversi_pemakaian_resep` DROP COLUMN `satuan_dasar`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing konversi_pemakaian_resep.bahan_baku_konversi_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_pemakaian_resep' AND COLUMN_NAME = 'bahan_baku_konversi_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `konversi_pemakaian_resep` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- bahan_baku_konversi_id NOT NULL
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_pemakaian_resep' AND COLUMN_NAME = 'bahan_baku_konversi_id') > 0, 'ALTER TABLE `konversi_pemakaian_resep` MODIFY `bahan_baku_konversi_id` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- produk: satuan bebas (VARCHAR 50)
-- produk.satuan ENUM -> VARCHAR(50)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'produk' AND COLUMN_NAME = 'satuan' AND COLUMN_TYPE LIKE 'enum%') > 0, 'ALTER TABLE `produk` MODIFY `satuan` varchar(50) NOT NULL DEFAULT ''piring''', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- pemesanan: users_id -> pengguna_id, meja_id baru, stok_terpotong dibuang
-- pemesanan.users_id -> pengguna_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan' AND COLUMN_NAME = 'users_id') > 0, 'ALTER TABLE `pemesanan` CHANGE `users_id` `pengguna_id` int(11) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tambah pemesanan.meja_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan' AND COLUMN_NAME = 'meja_id') = 0, 'ALTER TABLE `pemesanan` ADD COLUMN `meja_id` int(11) DEFAULT NULL AFTER `toko_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang pemesanan.stok_terpotong
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan' AND COLUMN_NAME = 'stok_terpotong') > 0, 'ALTER TABLE `pemesanan` DROP COLUMN `stok_terpotong`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- detail_pemesanan: subtotal dibuang, nama_produk wajib
-- isi nama_produk yang kosong dari produk
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'nama_produk') > 0, 'UPDATE `detail_pemesanan` d JOIN `produk` p ON p.`id` = d.`produk_id` SET d.`nama_produk` = p.`nama_produk` WHERE d.`nama_produk` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'nama_produk') > 0, 'UPDATE `detail_pemesanan` SET `nama_produk` = ''(produk dihapus)'' WHERE `nama_produk` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- nama_produk NOT NULL
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'nama_produk') > 0, 'ALTER TABLE `detail_pemesanan` MODIFY `nama_produk` varchar(255) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang detail_pemesanan.subtotal
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'subtotal') > 0, 'ALTER TABLE `detail_pemesanan` DROP COLUMN `subtotal`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- transaksi: toko_id, kembalian dibuang; pemesanan_id wajib
-- lepas kunci asing transaksi.pemesanan_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaksi' AND COLUMN_NAME = 'pemesanan_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `transaksi` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pemesanan_id NOT NULL (gagal bila ada transaksi tanpa pesanan: lihat diagnosa)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaksi' AND COLUMN_NAME = 'toko_id') > 0, 'ALTER TABLE `transaksi` MODIFY `pemesanan_id` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing transaksi.toko_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaksi' AND COLUMN_NAME = 'toko_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `transaksi` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang transaksi.toko_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaksi' AND COLUMN_NAME = 'toko_id') > 0, 'ALTER TABLE `transaksi` DROP COLUMN `toko_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang transaksi.kembalian
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaksi' AND COLUMN_NAME = 'kembalian') > 0, 'ALTER TABLE `transaksi` DROP COLUMN `kembalian`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- riwayat_pemesanan
-- riwayat_pemesanan.users_id -> pengguna_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_pemesanan' AND COLUMN_NAME = 'users_id') > 0, 'ALTER TABLE `riwayat_pemesanan` CHANGE `users_id` `pengguna_id` int(11) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- riwayat_pemesanan.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_pemesanan' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `riwayat_pemesanan` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing riwayat_pemesanan.toko_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_pemesanan' AND COLUMN_NAME = 'toko_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `riwayat_pemesanan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang riwayat_pemesanan.toko_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_pemesanan' AND COLUMN_NAME = 'toko_id') > 0, 'ALTER TABLE `riwayat_pemesanan` DROP COLUMN `toko_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- riwayat_stok: baris produk keluar (diarsipkan di atas), toko_id / produk_id dibuang, bahan wajib
-- hapus baris produk dari riwayat_stok (sudah di riwayat_stok_produk_lama)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'produk_id') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok_produk_lama') > 0, 'DELETE FROM `riwayat_stok` WHERE `bahan_baku_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- riwayat_stok.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `riwayat_stok` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- riwayat_stok.users_id -> pengguna_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'users_id') > 0, 'ALTER TABLE `riwayat_stok` CHANGE `users_id` `pengguna_id` int(11) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing riwayat_stok.toko_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'toko_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `riwayat_stok` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang riwayat_stok.toko_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'toko_id') > 0, 'ALTER TABLE `riwayat_stok` DROP COLUMN `toko_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing riwayat_stok.produk_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'produk_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `riwayat_stok` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang riwayat_stok.produk_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'produk_id') > 0, 'ALTER TABLE `riwayat_stok` DROP COLUMN `produk_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing riwayat_stok.bahan_baku_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'bahan_baku_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `riwayat_stok` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- bahan_baku_id NOT NULL
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND COLUMN_NAME = 'bahan_baku_id') > 0, 'ALTER TABLE `riwayat_stok` MODIFY `bahan_baku_id` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ---- ulasan_pelanggan: toko / transaksi / nama dibuang; satu ulasan per pesanan
-- isi pemesanan_id yang kosong lewat transaksinya
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'transaksi_id') > 0, 'UPDATE `ulasan_pelanggan` f JOIN `transaksi` t ON t.`id` = f.`transaksi_id` SET f.`pemesanan_id` = t.`pemesanan_id` WHERE f.`pemesanan_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- arsipkan ulasan tanpa pesanan
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'transaksi_id') > 0, 'INSERT IGNORE INTO `ulasan_pelanggan_lama` (`id`, `toko_id`, `transaksi_id`, `pemesanan_id`, `nama_pelanggan`, `bintang`, `komentar`, `created_at`, `alasan`) SELECT `id`, `toko_id`, `transaksi_id`, `pemesanan_id`, `nama_pelanggan`, `bintang`, `komentar`, `created_at`, ''tanpa pesanan'' FROM `ulasan_pelanggan` WHERE `pemesanan_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- arsipkan ulasan ganda per pesanan (yang terbaru dipertahankan)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'transaksi_id') > 0, 'INSERT IGNORE INTO `ulasan_pelanggan_lama` (`id`, `toko_id`, `transaksi_id`, `pemesanan_id`, `nama_pelanggan`, `bintang`, `komentar`, `created_at`, `alasan`) SELECT f.`id`, f.`toko_id`, f.`transaksi_id`, f.`pemesanan_id`, f.`nama_pelanggan`, f.`bintang`, f.`komentar`, f.`created_at`, ''ganda per pesanan'' FROM `ulasan_pelanggan` f WHERE f.`pemesanan_id` IS NOT NULL AND f.`id` < (SELECT MAX(g.`id`) FROM (SELECT `id`, `pemesanan_id` FROM `ulasan_pelanggan`) g WHERE g.`pemesanan_id` = f.`pemesanan_id`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- hapus yang sudah diarsipkan
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'transaksi_id') > 0, 'DELETE FROM `ulasan_pelanggan` WHERE `id` IN (SELECT `id` FROM `ulasan_pelanggan_lama`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ulasan_pelanggan.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `ulasan_pelanggan` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing ulasan_pelanggan.toko_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'toko_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `ulasan_pelanggan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang ulasan_pelanggan.toko_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'toko_id') > 0, 'ALTER TABLE `ulasan_pelanggan` DROP COLUMN `toko_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing ulasan_pelanggan.transaksi_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'transaksi_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `ulasan_pelanggan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang ulasan_pelanggan.transaksi_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'transaksi_id') > 0, 'ALTER TABLE `ulasan_pelanggan` DROP COLUMN `transaksi_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang ulasan_pelanggan.nama_pelanggan
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'nama_pelanggan') > 0, 'ALTER TABLE `ulasan_pelanggan` DROP COLUMN `nama_pelanggan`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing ulasan_pelanggan.pemesanan_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'pemesanan_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `ulasan_pelanggan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pemesanan_id NOT NULL
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND COLUMN_NAME = 'pemesanan_id') > 0, 'ALTER TABLE `ulasan_pelanggan` MODIFY `pemesanan_id` int(11) NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- satu ulasan per pesanan
SET @s = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND INDEX_NAME = 'uk_ulasan_pemesanan') = 0, 'ALTER TABLE `ulasan_pelanggan` ADD UNIQUE KEY `uk_ulasan_pemesanan` (`pemesanan_id`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ====================================================================================================
-- E. TAGIHAN: baris pembayaran (induk_id) -> pelunasan_tagihan
-- ====================================================================================================
-- tambah tagihan.perusahaan_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'perusahaan_id') = 0, 'ALTER TABLE `tagihan` ADD COLUMN `perusahaan_id` int(11) DEFAULT NULL AFTER `toko_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tambah tagihan.sumber
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'sumber') = 0, 'ALTER TABLE `tagihan` ADD COLUMN `sumber` enum(''manual'',''paket'') NOT NULL DEFAULT ''manual''', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tambah tagihan.paket
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'paket') = 0, 'ALTER TABLE `tagihan` ADD COLUMN `paket` varchar(20) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tambah tagihan.periode_mulai
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'periode_mulai') = 0, 'ALTER TABLE `tagihan` ADD COLUMN `periode_mulai` date DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tambah tagihan.periode_akhir
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'periode_akhir') = 0, 'ALTER TABLE `tagihan` ADD COLUMN `periode_akhir` date DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tambah tagihan.asal_admin_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'asal_admin_id') = 0, 'ALTER TABLE `tagihan` ADD COLUMN `asal_admin_id` int(11) DEFAULT NULL COMMENT ''SEMENTARA: id lama di tagihan_admin''', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tagihan.toko_id boleh NULL (tagihan paket dari Rinfis)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'toko_id') > 0, 'ALTER TABLE `tagihan` MODIFY `toko_id` int(11) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tagihan.users_id -> pengguna_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'users_id') > 0, 'ALTER TABLE `tagihan` CHANGE `users_id` `pengguna_id` int(11) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tagihan.created_at -> dibuat_pada
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'created_at') > 0, 'ALTER TABLE `tagihan` CHANGE `created_at` `dibuat_pada` timestamp NULL DEFAULT current_timestamp()', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- mutasi_kas.users_id -> pengguna_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'users_id') > 0, 'ALTER TABLE `mutasi_kas` CHANGE `users_id` `pengguna_id` int(11) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tambah mutasi_kas.pelunasan_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'pelunasan_id') = 0, 'ALTER TABLE `mutasi_kas` ADD COLUMN `pelunasan_id` int(11) DEFAULT NULL AFTER `transaksi_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- E1. baris pembayaran toko -> pelunasan_tagihan
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'induk_id') > 0, 'INSERT INTO `pelunasan_tagihan` (`tagihan_id`, `jenis_bayar`, `nominal_bayar`, `tanggal_bayar`, `keterangan`, `dibuat_pada`, `asal_id`, `asal_akun_id`) SELECT c.`induk_id`, COALESCE(c.`jenis_bayar`, ''bayar''), COALESCE(c.`nominal_bayar`, 0), COALESCE(c.`tanggal_bayar`, DATE(c.`dibuat_pada`), CURDATE()), c.`keterangan`, c.`dibuat_pada`, c.`id`, c.`akun_pembayaran_id` FROM `tagihan` c WHERE c.`induk_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `pelunasan_tagihan` x WHERE x.`asal_id` = c.`id`) ORDER BY c.`id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- E2. petakan mutasi_kas.tagihan_id -> pelunasan_id (cocok lewat tagihan + akun + nominal + urutan), lewat tabel sementara
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'tagihan_id') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'induk_id') > 0, 'DROP TEMPORARY TABLE IF EXISTS `tmp_pasang_pelunasan`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'tagihan_id') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'induk_id') > 0, 'CREATE TEMPORARY TABLE `tmp_pasang_pelunasan` AS SELECT mm.`id` AS mutasi_id, pl.`id` AS pelunasan_id FROM `mutasi_kas` mm JOIN `pelunasan_tagihan` pl ON pl.`tagihan_id` = mm.`tagihan_id` AND pl.`asal_akun_id` = mm.`akun_pembayaran_id`  AND ROUND(pl.`nominal_bayar`, 2) = ROUND(mm.`nominal_masuk` + mm.`nominal_keluar`, 2) WHERE mm.`tagihan_id` IS NOT NULL AND pl.`asal_id` IS NOT NULL  AND (SELECT COUNT(*) FROM `mutasi_kas` m2 WHERE m2.`tagihan_id` = mm.`tagihan_id` AND m2.`akun_pembayaran_id` = mm.`akun_pembayaran_id`       AND ROUND(m2.`nominal_masuk` + m2.`nominal_keluar`, 2) = ROUND(mm.`nominal_masuk` + mm.`nominal_keluar`, 2) AND m2.`id` <= mm.`id`)    = (SELECT COUNT(*) FROM `pelunasan_tagihan` p2 WHERE p2.`tagihan_id` = pl.`tagihan_id` AND p2.`asal_akun_id` = pl.`asal_akun_id`       AND ROUND(p2.`nominal_bayar`, 2) = ROUND(pl.`nominal_bayar`, 2) AND p2.`asal_id` IS NOT NULL AND p2.`id` <= pl.`id`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'tagihan_id') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'induk_id') > 0, 'UPDATE `mutasi_kas` m JOIN `tmp_pasang_pelunasan` t ON t.`mutasi_id` = m.`id` SET m.`pelunasan_id` = t.`pelunasan_id` WHERE m.`pelunasan_id` IS NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'tagihan_id') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'induk_id') > 0, 'DROP TEMPORARY TABLE IF EXISTS `tmp_pasang_pelunasan`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- E3. hapus baris pembayaran dari tagihan (sudah di pelunasan_tagihan)
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'induk_id') > 0 AND (SELECT COUNT(*) FROM `information_schema`.`TABLES` WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pelunasan_tagihan') > 0, 'DELETE FROM `tagihan` WHERE `induk_id` IS NOT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing tagihan.induk_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'induk_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `tagihan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang tagihan.induk_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'induk_id') > 0, 'ALTER TABLE `tagihan` DROP COLUMN `induk_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing tagihan.jenis_bayar (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'jenis_bayar' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `tagihan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang tagihan.jenis_bayar
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'jenis_bayar') > 0, 'ALTER TABLE `tagihan` DROP COLUMN `jenis_bayar`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing tagihan.akun_pembayaran_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'akun_pembayaran_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `tagihan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang tagihan.akun_pembayaran_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'akun_pembayaran_id') > 0, 'ALTER TABLE `tagihan` DROP COLUMN `akun_pembayaran_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing tagihan.nominal_bayar (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'nominal_bayar' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `tagihan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang tagihan.nominal_bayar
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'nominal_bayar') > 0, 'ALTER TABLE `tagihan` DROP COLUMN `nominal_bayar`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing tagihan.tanggal_bayar (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'tanggal_bayar' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `tagihan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang tagihan.tanggal_bayar
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'tanggal_bayar') > 0, 'ALTER TABLE `tagihan` DROP COLUMN `tanggal_bayar`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing tagihan.asal_pembayaran_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'asal_pembayaran_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `tagihan` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang tagihan.asal_pembayaran_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'asal_pembayaran_id') > 0, 'ALTER TABLE `tagihan` DROP COLUMN `asal_pembayaran_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- (info) semua mutasi tagihan lama terpetakan
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pelunasan_tagihan' AND COLUMN_NAME = 'asal_id') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'tagihan_id') > 0 AND (SELECT COUNT(*) FROM `mutasi_kas` WHERE `tagihan_id` IS NOT NULL AND `pelunasan_id` IS NULL) = 0, 'SELECT 1', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- lepas kunci asing mutasi_kas.tagihan_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'tagihan_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `mutasi_kas` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang mutasi_kas.tagihan_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'tagihan_id') > 0, 'ALTER TABLE `mutasi_kas` DROP COLUMN `tagihan_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ====================================================================================================
-- F. GABUNG tagihan_admin -> tagihan / pelunasan_tagihan
-- ====================================================================================================
-- F1. tagihan admin (induk) -> tagihan (toko_id NULL; pengguna_id owner -> perusahaan_id, users_id pencatat -> pengguna_id)
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan_admin') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'asal_admin_id') > 0, 'INSERT INTO `tagihan` (`toko_id`, `perusahaan_id`, `pemesanan_id`, `nama_tagihan`, `pihak`, `nomor_telepon`, `keterangan`, `jenis`, `total_nominal`, `sisa_nominal`, `bunga_persen`, `tenggat_waktu`, `status`, `frekuensi`, `sumber`, `paket`, `periode_mulai`, `periode_akhir`, `pengguna_id`, `dibuat_pada`, `asal_admin_id`) SELECT NULL, CASE WHEN a.`sumber` = ''paket'' THEN (SELECT u.`perusahaan_id` FROM `pengguna` u WHERE u.`id` = a.`pengguna_id`) ELSE NULL END, NULL, a.`nama_tagihan`, a.`pihak`, a.`nomor_telepon`, a.`keterangan`, a.`jenis`, a.`total_nominal`, a.`sisa_nominal`, a.`bunga_persen`, a.`tenggat_waktu`, a.`status`, a.`frekuensi`, a.`sumber`, a.`paket`, a.`periode_mulai`, a.`periode_akhir`, a.`users_id`, a.`created_at`, a.`id` FROM `tagihan_admin` a WHERE a.`induk_id` IS NULL AND NOT EXISTS (SELECT 1 FROM `tagihan` t WHERE t.`asal_admin_id` = a.`id`) ORDER BY a.`id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- F2. pembayaran tagihan admin -> pelunasan_tagihan (asal_akun_id = 0 menandai "tercatat di kas admin")
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan_admin') > 0 AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'asal_admin_id') > 0, 'INSERT INTO `pelunasan_tagihan` (`tagihan_id`, `jenis_bayar`, `nominal_bayar`, `tanggal_bayar`, `keterangan`, `dibuat_pada`, `asal_admin_id`, `asal_akun_id`) SELECT t.`id`, COALESCE(c.`jenis_bayar`, ''bayar''), COALESCE(c.`nominal_bayar`, 0), COALESCE(c.`tanggal_bayar`, DATE(c.`created_at`), CURDATE()), c.`keterangan`, c.`created_at`, c.`id`, CASE WHEN c.`dicatat_kas` = 1 THEN 0 ELSE NULL END FROM `tagihan_admin` c JOIN `tagihan` t ON t.`asal_admin_id` = c.`induk_id` WHERE c.`induk_id` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `pelunasan_tagihan` x WHERE x.`asal_admin_id` = c.`id`) ORDER BY c.`id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- F3. mutasi_kas_admin -> mutasi_kas (akun_pembayaran_id NULL); pelunasan_id dari tagihan_admin_id (cocok lewat nominal + urutan)
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas_admin') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan_admin') > 0, 'INSERT INTO `mutasi_kas` (`transaksi_id`, `pelunasan_id`, `akun_pembayaran_id`, `nominal_masuk`, `nominal_keluar`, `tanggal`, `keterangan`, `pengguna_id`) SELECT NULL, ( SELECT pl.`id` FROM `pelunasan_tagihan` pl JOIN `tagihan` t ON t.`id` = pl.`tagihan_id` AND t.`asal_admin_id` = k.`tagihan_admin_id`  AND pl.`asal_akun_id` = 0 AND ROUND(pl.`nominal_bayar`, 2) = ROUND(k.`nominal_masuk` + k.`nominal_keluar`, 2)  AND (SELECT COUNT(*) FROM `mutasi_kas_admin` k2 WHERE k2.`tagihan_admin_id` = k.`tagihan_admin_id` AND ROUND(k2.`nominal_masuk` + k2.`nominal_keluar`, 2) = ROUND(k.`nominal_masuk` + k.`nominal_keluar`, 2) AND k2.`id` <= k.`id`)    = (SELECT COUNT(*) FROM `pelunasan_tagihan` p2 WHERE p2.`tagihan_id` = pl.`tagihan_id` AND p2.`asal_akun_id` = 0 AND ROUND(p2.`nominal_bayar`, 2) = ROUND(pl.`nominal_bayar`, 2) AND p2.`id` <= pl.`id`) LIMIT 1), NULL, k.`nominal_masuk`, k.`nominal_keluar`, k.`tanggal`, k.`keterangan`, k.`users_id` FROM `mutasi_kas_admin` k WHERE NOT EXISTS (SELECT 1 FROM `mutasi_kas` z WHERE z.`akun_pembayaran_id` IS NULL AND z.`transaksi_id` IS NULL AND z.`keterangan` <=> k.`keterangan` AND z.`tanggal` <=> k.`tanggal` AND z.`nominal_masuk` = k.`nominal_masuk` AND z.`nominal_keluar` = k.`nominal_keluar` AND z.`pengguna_id` <=> k.`users_id`) ORDER BY k.`id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- tagihan_admin -> arsip tagihan_admin_lama (DROP setelah uji)
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan_admin') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan_admin_lama') = 0, 'RENAME TABLE `tagihan_admin` TO `tagihan_admin_lama`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- mutasi_kas_admin -> arsip mutasi_kas_admin_lama (DROP setelah uji)
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas_admin') > 0 AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas_admin_lama') = 0, 'RENAME TABLE `mutasi_kas_admin` TO `mutasi_kas_admin_lama`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang tagihan.asal_admin_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'asal_admin_id') > 0, 'ALTER TABLE `tagihan` DROP COLUMN `asal_admin_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang pelunasan_tagihan.asal_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pelunasan_tagihan' AND COLUMN_NAME = 'asal_id') > 0, 'ALTER TABLE `pelunasan_tagihan` DROP COLUMN `asal_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang pelunasan_tagihan.asal_admin_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pelunasan_tagihan' AND COLUMN_NAME = 'asal_admin_id') > 0, 'ALTER TABLE `pelunasan_tagihan` DROP COLUMN `asal_admin_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang pelunasan_tagihan.asal_akun_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pelunasan_tagihan' AND COLUMN_NAME = 'asal_akun_id') > 0, 'ALTER TABLE `pelunasan_tagihan` DROP COLUMN `asal_akun_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ====================================================================================================
-- G. mutasi_kas: toko_id dibuang; akun boleh NULL (kas admin)
-- ====================================================================================================
-- lepas kunci asing mutasi_kas.toko_id (bila ada)
SET @fk = (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ') FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'toko_id' AND REFERENCED_TABLE_NAME IS NOT NULL);
SET @s = IF(@fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE `mutasi_kas` ', @fk));
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- buang mutasi_kas.toko_id
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'toko_id') > 0, 'ALTER TABLE `mutasi_kas` DROP COLUMN `toko_id`', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- akun_pembayaran_id boleh NULL
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND COLUMN_NAME = 'akun_pembayaran_id') > 0, 'ALTER TABLE `mutasi_kas` MODIFY `akun_pembayaran_id` int(11) DEFAULT NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- ====================================================================================================
-- I. KUNCI ASING DAN INDEKS BARU
-- ====================================================================================================
-- kunci asing pemesanan.fk_pemesanan_meja
SET @s = IF(((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan') > 0) AND NOT ((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan' AND CONSTRAINT_NAME = 'fk_pemesanan_meja') > 0), 'ALTER TABLE `pemesanan` ADD CONSTRAINT `fk_pemesanan_meja` FOREIGN KEY (`meja_id`) REFERENCES `meja` (`id`) ON DELETE SET NULL ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- indeks meja
SET @s = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pemesanan' AND INDEX_NAME = 'idx_pemesanan_meja') = 0, 'ALTER TABLE `pemesanan` ADD KEY `idx_pemesanan_meja` (`meja_id`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- kunci asing transaksi.fk_transaksi_pemesanan
SET @s = IF(((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaksi') > 0) AND NOT ((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transaksi' AND CONSTRAINT_NAME = 'fk_transaksi_pemesanan') > 0), 'ALTER TABLE `transaksi` ADD CONSTRAINT `fk_transaksi_pemesanan` FOREIGN KEY (`pemesanan_id`) REFERENCES `pemesanan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- kunci asing riwayat_stok.fk_riwayat_stok_bahan
SET @s = IF(((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok') > 0) AND NOT ((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'riwayat_stok' AND CONSTRAINT_NAME = 'fk_riwayat_stok_bahan') > 0), 'ALTER TABLE `riwayat_stok` ADD CONSTRAINT `fk_riwayat_stok_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE CASCADE ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- kunci asing pelunasan_tagihan.fk_pelunasan_tagihan
SET @s = IF(((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pelunasan_tagihan') > 0) AND NOT ((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pelunasan_tagihan' AND CONSTRAINT_NAME = 'fk_pelunasan_tagihan') > 0), 'ALTER TABLE `pelunasan_tagihan` ADD CONSTRAINT `fk_pelunasan_tagihan` FOREIGN KEY (`tagihan_id`) REFERENCES `tagihan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- kunci asing mutasi_kas.fk_mutasi_pelunasan
SET @s = IF(((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas') > 0) AND NOT ((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND CONSTRAINT_NAME = 'fk_mutasi_pelunasan') > 0), 'ALTER TABLE `mutasi_kas` ADD CONSTRAINT `fk_mutasi_pelunasan` FOREIGN KEY (`pelunasan_id`) REFERENCES `pelunasan_tagihan` (`id`) ON DELETE SET NULL ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- indeks pelunasan
SET @s = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas' AND INDEX_NAME = 'idx_mutasi_pelunasan') = 0, 'ALTER TABLE `mutasi_kas` ADD KEY `idx_mutasi_pelunasan` (`pelunasan_id`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- kunci asing tagihan.fk_tagihan_perusahaan
SET @s = IF(((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan') > 0) AND NOT ((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND CONSTRAINT_NAME = 'fk_tagihan_perusahaan') > 0), 'ALTER TABLE `tagihan` ADD CONSTRAINT `fk_tagihan_perusahaan` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- indeks perusahaan pada tagihan
SET @s = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND INDEX_NAME = 'idx_tagihan_perusahaan') = 0, 'ALTER TABLE `tagihan` ADD KEY `idx_tagihan_perusahaan` (`perusahaan_id`)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- pengguna.perusahaan_id -> perusahaan (RESTRICT)
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME = 'fk_pengguna_perusahaan') = 0, 'ALTER TABLE `pengguna` ADD CONSTRAINT `fk_pengguna_perusahaan` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- ulasan_pelanggan.pemesanan_id -> pemesanan
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ulasan_pelanggan' AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME = 'fk_ulasan_pemesanan') = 0, 'ALTER TABLE `ulasan_pelanggan` ADD CONSTRAINT `fk_ulasan_pemesanan` FOREIGN KEY (`pemesanan_id`) REFERENCES `pemesanan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- konversi_pemakaian_resep -> konversi_bahan_baku
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'konversi_pemakaian_resep' AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME = 'fk_kpr_konversi') = 0, 'ALTER TABLE `konversi_pemakaian_resep` ADD CONSTRAINT `fk_kpr_konversi` FOREIGN KEY (`bahan_baku_konversi_id`) REFERENCES `konversi_bahan_baku` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- CHECK karyawan / owner cabang wajib punya toko (dilewati bila ada yang melanggar: lihat diagnosa)
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pengguna' AND CONSTRAINT_NAME = 'ck_pengguna_toko') = 0 AND (SELECT COUNT(*) FROM `pengguna` WHERE `peran` IN ('karyawan','owner_cabang') AND `toko_id` IS NULL) = 0, 'ALTER TABLE `pengguna` ADD CONSTRAINT `ck_pengguna_toko` CHECK (`peran` NOT IN (''karyawan'',''owner_cabang'') OR `toko_id` IS NOT NULL)', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
-- CHECK resep tepat satu target
SET @s = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'resep' AND CONSTRAINT_NAME = 'ck_resep_tepat_satu') = 0 AND (SELECT COUNT(*) FROM `resep` WHERE (`produk_id` IS NULL) = (`bahan_baku_id` IS NULL)) = 0, 'ALTER TABLE `resep` ADD CONSTRAINT `ck_resep_tepat_satu` CHECK ((`produk_id` IS NOT NULL AND `bahan_baku_id` IS NULL) OR (`produk_id` IS NULL AND `bahan_baku_id` IS NOT NULL))', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET FOREIGN_KEY_CHECKS = 1;
SET SQL_MODE = @old_sql_mode;

SELECT 'Migrasi normalisasi 02-12-2026 selesai. Lanjutkan dengan migrasi_lanjutan_03-12-2026.sql, uji aplikasi, lalu lepas_normalisasi_02-12-2026.sql.' AS info;
