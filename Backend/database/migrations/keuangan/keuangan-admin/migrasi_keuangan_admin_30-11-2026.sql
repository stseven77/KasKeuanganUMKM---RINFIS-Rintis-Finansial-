-- Migrasi 30-11-2026: Tagihan Admin, Mutasi Kas Admin, periode paket pengguna, dan frekuensi "per 6 bulan".
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL).
-- AMAN DIULANG: kolom ditambah hanya bila belum ada, tabel dibuat hanya bila belum ada, perubahan ENUM bersifat idempoten.
-- TIDAK menghapus atau mengubah satu pun baris data yang sudah ada.
--
-- JALANKAN SEBELUM mengunggah kode 30-11-2026. Bila kode terlanjur diunggah lebih dulu: halaman Data Pengguna tetap
-- terbuka (kolom periode disembunyikan), halaman Tagihan Admin dan Mutasi Kas Admin menampilkan peringatan kuning
-- "jalankan migrasi", dan Tagihan toko tetap jalan tetapi pilihan "Per 6 bulan" ditolak database.
--
-- Isi:
--   1. users.periode_paket     : periode langganan paket owner (bulanan | enam_bulan | tahunan), DEFAULT 'bulanan'.
--                                Semua pengguna lama otomatis 'bulanan'.
--   2. tagihan.frekuensi       : ENUM ditambah 'enam_bulan' (Tagihan toko). Nilai lama tidak berubah.
--   3. tagihan_admin           : tagihan khusus admin (hutang / piutang / biaya operasional). Satu tabel berisi baris tagihan
--                                (induk_id IS NULL) dan baris pembayarannya (induk_id = id tagihan), sama seperti tabel
--                                tagihan toko sejak 18-11-2026. Tanpa kolom toko, akun pembayaran, pemesanan, maupun transaksi.
--                                Kolom sumber = 'paket' menandai piutang langganan paket owner yang dibuat sistem
--                                (nominal, periode, dan frekuensinya mengikuti tabel users, tidak bisa diubah tangan).
--   4. mutasi_kas_admin        : mutasi kas khusus admin (uang masuk / keluar). Satu-satunya tabel yang dirujuk lewat
--                                kunci asing adalah users. Saldo kas admin = jumlah masuk - jumlah keluar (tidak disimpan).

-- ---------------------------------------------------------------------------------------------
-- 1. users.periode_paket
-- ---------------------------------------------------------------------------------------------
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'periode_paket');
SET @sql := IF(@ada = 0,
  "ALTER TABLE `users` ADD COLUMN `periode_paket` ENUM('bulanan','enam_bulan','tahunan') NOT NULL DEFAULT 'bulanan' AFTER `paket`",
  'SELECT ''users.periode_paket sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 2. tagihan.frekuensi: tambah 'enam_bulan' (MODIFY dengan daftar lengkap; aman diulang, urutan nilai lama dipertahankan)
-- ---------------------------------------------------------------------------------------------
ALTER TABLE `tagihan`
  MODIFY COLUMN `frekuensi` ENUM('sekali','harian','mingguan','bulanan','enam_bulan','tahunan') NOT NULL DEFAULT 'sekali';

-- ---------------------------------------------------------------------------------------------
-- 3. tagihan_admin
-- ---------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tagihan_admin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `users_id` int(11) DEFAULT NULL COMMENT 'admin yang mencatat',
  `pengguna_id` int(11) DEFAULT NULL COMMENT 'owner yang berutang paket (hanya sumber = paket)',
  `sumber` enum('manual','paket') NOT NULL DEFAULT 'manual',
  `paket` varchar(20) DEFAULT NULL,
  `periode_mulai` date DEFAULT NULL,
  `periode_akhir` date DEFAULT NULL,

  `nama_tagihan` varchar(255) NOT NULL,
  `pihak` varchar(255) DEFAULT NULL,
  `nomor_telepon` varchar(20) DEFAULT NULL,
  `keterangan` varchar(500) DEFAULT NULL,
  `jenis` enum('hutang','piutang','operasional') NOT NULL,
  `total_nominal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `sisa_nominal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `bunga_persen` decimal(5,2) DEFAULT 0.00,
  `tenggat_waktu` date NOT NULL,
  `status` enum('belum_lunas','sebagian','lunas') NOT NULL DEFAULT 'belum_lunas',
  `frekuensi` enum('sekali','harian','mingguan','bulanan','enam_bulan','tahunan') NOT NULL DEFAULT 'sekali',

  `induk_id` int(11) DEFAULT NULL,
  `jenis_bayar` enum('awal','bayar') DEFAULT NULL,
  `nominal_bayar` decimal(15,2) DEFAULT NULL,
  `tanggal_bayar` date DEFAULT NULL,
  `dicatat_kas` tinyint(1) NOT NULL DEFAULT 0,

  `created_at` timestamp NULL DEFAULT current_timestamp(),

  PRIMARY KEY (`id`),
  KEY `idx_ta_induk` (`induk_id`),
  KEY `idx_ta_status` (`status`, `tenggat_waktu`),
  KEY `idx_ta_pengguna` (`pengguna_id`, `sumber`),
  KEY `idx_ta_users` (`users_id`),

  CONSTRAINT `fk_ta_users` FOREIGN KEY (`users_id`)
    REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,

  CONSTRAINT `fk_ta_pengguna` FOREIGN KEY (`pengguna_id`)
    REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------------------------
-- 4. mutasi_kas_admin
--    tagihan_admin_id TANPA kunci asing (sama seperti mutasi_kas.tagihan_id): jejak uang tetap ada walau tagihannya dihapus.
-- ---------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mutasi_kas_admin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `users_id` int(11) DEFAULT NULL COMMENT 'admin yang mencatat',
  `tagihan_admin_id` int(11) DEFAULT NULL,
  `nominal_masuk` decimal(15,2) NOT NULL DEFAULT 0.00,
  `nominal_keluar` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tanggal` timestamp NULL DEFAULT current_timestamp(),
  `keterangan` varchar(255) DEFAULT NULL,

  PRIMARY KEY (`id`),
  KEY `idx_mka_users` (`users_id`),
  KEY `idx_mka_tagihan` (`tagihan_admin_id`),
  KEY `idx_mka_tanggal` (`tanggal`),

  CONSTRAINT `fk_mka_users` FOREIGN KEY (`users_id`)
    REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------------------------
-- 5. PERIKSA (hasil yang benar: kolom_periode = 1, enum_frekuensi memuat enam_bulan, dua tabel = 1, pengguna_bulanan = jumlah users)
-- ---------------------------------------------------------------------------------------------
SELECT
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'periode_paket') AS kolom_periode,
  (SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan' AND COLUMN_NAME = 'frekuensi') AS enum_frekuensi,
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tagihan_admin') AS tabel_tagihan_admin,
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_kas_admin') AS tabel_mutasi_kas_admin,
  (SELECT COUNT(*) FROM `users` WHERE `periode_paket` = 'bulanan') AS pengguna_bulanan,
  (SELECT COUNT(*) FROM `users`) AS pengguna_total;
