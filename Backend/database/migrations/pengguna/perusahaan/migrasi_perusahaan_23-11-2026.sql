-- Migrasi 23-11-2026 (TAHAP 1 dari 2): entitas PERUSAHAAN, peran penjaga_pusat, target global, katalog akses halaman.
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL).
-- AMAN DIULANG. TIDAK ADA data yang dihapus: kolom toko.pengguna_id TETAP ADA dan terisi (hanya dibuat boleh kosong);
-- baru dilepas di TAHAP 2 (lepas_pengguna_id_toko_23-11-2026.sql) setelah kode baru terpasang dan diuji.
--
-- JALANKAN SEBELUM mengunggah kode 23-11-2026. Tidak ada tabel / kolom yang dibuang, jadi kode lama (21-11-2026)
-- tetap jalan sampai kode baru diunggah. Jeda antara migrasi ini dan unggah kode sebaiknya singkat: toko yang dibuat
-- kode lama pada jeda itu belum punya perusahaan_id; TAHAP 2 mengisinya lagi sebelum menutup.
--
-- Isi:
--   1. perusahaan            : tabel baru (rancangan panduan_database_logika_multicabang.md). Semua isian awal '-'
--                              (nama, alamat, telepon, email); owner paket Enterprise / Custom mengisinya lewat modal
--                              saat login. Logo NULL (bukan '-', karena '-' bukan nama berkas gambar).
--   2. users.role            : ditambah 'penjaga_pusat'.
--   3. users.perusahaan_id   : setiap OWNER mendapat SATU baris perusahaan; staf (owner_cabang / karyawan) memakai
--                              perusahaan tokonya. super_admin yang tidak punya toko tetap NULL (bukan bagian bisnis mana pun).
--   4. toko.perusahaan_id    : diisi dari perusahaan pemilik lama (toko.pengguna_id -> users.perusahaan_id).
--                              toko.pengguna_id dibuat boleh kosong (kode baru tidak menulisnya lagi); FK lamanya dilepas.
--   5. target_penjualan.kode_global : penanda target yang diberlakukan sama ke semua cabang (halaman Perusahaan).
--   6. akses_halaman         : halaman baru (Perusahaan & Target Pusat, Diskon & Promo) + urutan disamakan dengan menu.
--   7. kunci asing baru (terakhir, boleh dilewati bila error 1215 / 1005).

-- ---------------------------------------------------------------------------------------------
-- 1. Tabel perusahaan
-- ---------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `perusahaan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_perusahaan` varchar(255) NOT NULL DEFAULT '-',
  `logo` varchar(255) DEFAULT NULL,
  `alamat_pusat` text DEFAULT NULL,
  `telepon` varchar(20) DEFAULT '-',
  `email_bisnis` varchar(255) DEFAULT '-',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kolom bantu: dari user mana baris ini dibuat. Dipakai migrasi ini agar aman diulang (tidak membuat perusahaan ganda)
-- dan dibuang di TAHAP 2.
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'asal_user_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `perusahaan` ADD COLUMN `asal_user_id` INT(11) NULL DEFAULT NULL',
  'SELECT ''perusahaan.asal_user_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 2. users.role: tambah 'penjaga_pusat' (nilai yang sudah ada tidak berubah)
-- ---------------------------------------------------------------------------------------------
ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('super_admin','owner','owner_cabang','karyawan','penjaga_pusat') NOT NULL;

-- ---------------------------------------------------------------------------------------------
-- 3. users.perusahaan_id
-- ---------------------------------------------------------------------------------------------
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'perusahaan_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `users` ADD COLUMN `perusahaan_id` INT(11) NULL DEFAULT NULL AFTER `paket`',
  'SELECT ''users.perusahaan_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'idx_users_perusahaan');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `users` ADD INDEX `idx_users_perusahaan` (`perusahaan_id`)',
  'SELECT ''idx_users_perusahaan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Satu perusahaan untuk setiap OWNER (dan setiap akun yang memiliki toko, mis. admin yang pernah menguji sebagai owner).
-- Hanya untuk user yang belum punya perusahaan_id dan belum pernah dibuatkan baris (aman diulang).
INSERT INTO `perusahaan` (`nama_perusahaan`, `logo`, `alamat_pusat`, `telepon`, `email_bisnis`, `asal_user_id`)
SELECT '-', NULL, '-', '-', '-', u.`id`
FROM `users` u
WHERE u.`perusahaan_id` IS NULL
  AND (u.`role` = 'owner' OR EXISTS (SELECT 1 FROM `toko` t WHERE t.`pengguna_id` = u.`id`))
  AND NOT EXISTS (SELECT 1 FROM `perusahaan` p WHERE p.`asal_user_id` = u.`id`);

UPDATE `users` u
JOIN `perusahaan` p ON p.`asal_user_id` = u.`id`
SET u.`perusahaan_id` = p.`id`
WHERE u.`perusahaan_id` IS NULL;

-- ---------------------------------------------------------------------------------------------
-- 4. toko.perusahaan_id (diisi dari pemilik lama) + toko.pengguna_id boleh kosong
-- ---------------------------------------------------------------------------------------------
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'toko' AND COLUMN_NAME = 'perusahaan_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `toko` ADD COLUMN `perusahaan_id` INT(11) NULL DEFAULT NULL AFTER `pengguna_id`',
  'SELECT ''toko.perusahaan_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `toko` t
JOIN `users` u ON u.`id` = t.`pengguna_id`
SET t.`perusahaan_id` = u.`perusahaan_id`
WHERE t.`perusahaan_id` IS NULL AND u.`perusahaan_id` IS NOT NULL;

SET @ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'toko' AND INDEX_NAME = 'idx_perusahaan_id');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `toko` ADD INDEX `idx_perusahaan_id` (`perusahaan_id`)',
  'SELECT ''idx_perusahaan_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Lepas kunci asing lama toko.pengguna_id -> users (namanya dicari otomatis; di database ini 'toko_ibfk_1'), lalu
-- izinkan NULL supaya kode baru yang tidak menulis kolom itu tetap bisa menambah toko. Datanya TIDAK dihapus.
SET @fk := (SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'toko' AND COLUMN_NAME = 'pengguna_id'
              AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1);
SET @sql := IF(@fk IS NULL,
  'SELECT ''toko.pengguna_id tidak punya kunci asing'' AS info',
  CONCAT('ALTER TABLE `toko` DROP FOREIGN KEY `', @fk, '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE `toko` MODIFY COLUMN `pengguna_id` INT(11) NULL DEFAULT NULL;

-- Staf (owner_cabang / karyawan) ikut perusahaan tokonya.
UPDATE `users` s
JOIN `toko` t ON t.`id` = s.`toko_id`
SET s.`perusahaan_id` = t.`perusahaan_id`
WHERE s.`perusahaan_id` IS NULL AND s.`role` IN ('owner_cabang', 'karyawan') AND t.`perusahaan_id` IS NOT NULL;

-- ---------------------------------------------------------------------------------------------
-- 5. target_penjualan.kode_global (hanya bila tabel target sudah ada: migrasi 21-11-2026)
-- ---------------------------------------------------------------------------------------------
SET @tabel := (SELECT COUNT(*) FROM information_schema.TABLES
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'target_penjualan');
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'target_penjualan' AND COLUMN_NAME = 'kode_global');
SET @sql := IF(@tabel = 0,
  'SELECT ''tabel target_penjualan belum ada: jalankan migrasi 21-11-2026 dulu'' AS info',
  IF(@ada = 0,
    'ALTER TABLE `target_penjualan` ADD COLUMN `kode_global` CHAR(32) NULL DEFAULT NULL AFTER `produk_id`, ADD INDEX `idx_target_global` (`kode_global`)',
    'SELECT ''target_penjualan.kode_global sudah ada'' AS info'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 6. Katalog halaman (upsert: nama / kategori / urutan diperbarui, kolom `aktif` dan hak akses yang sudah dicentang
--    tidak berubah). Urutan disamakan dengan urutan MENU sidebar (HalamanService::KATALOG), karena sesudah login
--    staf diarahkan ke halaman paling atas yang boleh dibukanya menurut urutan itu.
-- ---------------------------------------------------------------------------------------------
INSERT INTO `akses_halaman` (`nama_halaman`, `file_path`, `kategori`, `urutan`) VALUES
  ('Dashboard',                                'dashboard.php',              'Dashboard',           10),
  ('Multi Cabang (Daftar & Kelola Cabang)',    'multicabang.php',            'Multi Cabang',        20),
  ('Dashboard Multi Cabang',                   'multicabang/dashboard.php',  'Multi Cabang',        21),
  ('Staf Semua Cabang',                        'multicabang/staf.php',       'Multi Cabang',        22),
  ('Feedback Semua Cabang',                    'multicabang/feedback.php',   'Multi Cabang',        23),
  ('Perusahaan & Target Pusat',                'multicabang/perusahaan.php', 'Multi Cabang',        24),
  ('Manajemen Staf',                           'staf.php',                   'Operasional',         30),
  ('Feedback Pelanggan',                       'feedback.php',               'Operasional',         31),
  ('Pengaturan Toko & Target',                 'toko.php',                   'Operasional',         32),
  ('Produk',                                   'produk.php',                 'Produk & Inventaris', 40),
  ('Kategori Produk',                          'kategori_produk.php',        'Produk & Inventaris', 41),
  ('Bahan Baku',                               'bahan_baku.php',             'Produk & Inventaris', 42),
  ('Resep Produk',                             'resep_produk.php',           'Produk & Inventaris', 43),
  ('Riwayat Stok',                             'riwayat_stok.php',           'Produk & Inventaris', 44),
  ('Konversi Satuan',                          'konversi_bahan.php',         'Produk & Inventaris', 45),
  ('Kasir (POS)',                              'kasir.php',                  'Transaksi',           50),
  ('Riwayat Transaksi',                        'riwayat_transaksi.php',      'Transaksi',           51),
  ('QR Order',                                 'qr_order.php',               'Transaksi',           52),
  ('Daftar Pesanan',                           'daftar_pesanan.php',         'Transaksi',           53),
  ('Diskon & Promo',                           'diskon.php',                 'Transaksi',           54),
  ('Akun Pembayaran',                          'akun_pembayaran.php',        'Keuangan',            60),
  ('Mutasi Kas',                               'mutasi_kas.php',             'Keuangan',            61),
  ('Tagihan (Hutang, Piutang, Biaya)',         'tagihan.php',                'Keuangan',            62)
ON DUPLICATE KEY UPDATE
  `nama_halaman` = VALUES(`nama_halaman`),
  `kategori`     = VALUES(`kategori`),
  `urutan`       = VALUES(`urutan`);

-- ---------------------------------------------------------------------------------------------
-- 7. Kunci asing baru (TERAKHIR; aplikasi tidak bergantung padanya). Bila phpMyAdmin menjawab error 1215 / 1005,
--    lewati bagian ini. users: perusahaan dihapus -> perusahaan_id user menjadi NULL. toko: perusahaan dihapus ->
--    toko ikut terhapus (sama dengan perilaku lama saat pemilik dihapus).
-- ---------------------------------------------------------------------------------------------
SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND CONSTRAINT_NAME = 'fk_users_perusahaan');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `users` ADD CONSTRAINT `fk_users_perusahaan` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`) ON DELETE SET NULL ON UPDATE CASCADE',
  'SELECT ''fk_users_perusahaan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'toko' AND CONSTRAINT_NAME = 'fk_toko_perusahaan');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `toko` ADD CONSTRAINT `fk_toko_perusahaan` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE',
  'SELECT ''fk_toko_perusahaan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- PERIKSA (hasil yang diharapkan di komentar)
-- ---------------------------------------------------------------------------------------------
SHOW COLUMNS FROM `users` WHERE Field IN ('role', 'perusahaan_id');          -- role memuat 'penjaga_pusat'; perusahaan_id int(11) NULL
SHOW COLUMNS FROM `toko`  WHERE Field IN ('pengguna_id', 'perusahaan_id');   -- pengguna_id NULL (masih terisi); perusahaan_id int(11) NULL
-- a) Toko tanpa perusahaan: HARUS 0 baris (bila ada, kirim hasilnya; jangan lanjut ke TAHAP 2)
SELECT t.id, t.nama_toko, t.pengguna_id FROM `toko` t WHERE t.perusahaan_id IS NULL;
-- b) Pemilik lama = pemilik perusahaan baru? HARUS 0 baris
SELECT t.id, t.nama_toko FROM `toko` t JOIN `users` u ON u.id = t.pengguna_id WHERE u.perusahaan_id <> t.perusahaan_id;
-- c) Owner tanpa perusahaan: HARUS 0 baris
SELECT id, nama, role FROM `users` WHERE role = 'owner' AND perusahaan_id IS NULL;
-- d) Staf tanpa perusahaan: HARUS 0 baris
SELECT id, nama, role, toko_id FROM `users` WHERE role IN ('owner_cabang', 'karyawan') AND perusahaan_id IS NULL;
-- e) Ringkasan: satu perusahaan per pemilik; isinya masih '-'
SELECT p.id, p.nama_perusahaan, p.asal_user_id, (SELECT COUNT(*) FROM toko t WHERE t.perusahaan_id = p.id) AS jumlah_toko FROM `perusahaan` p ORDER BY p.id;
SELECT file_path, nama_halaman, urutan FROM `akses_halaman` ORDER BY urutan;   -- 23 baris
