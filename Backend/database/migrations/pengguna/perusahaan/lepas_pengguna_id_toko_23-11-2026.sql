-- Migrasi 23-11-2026 (TAHAP 2 dari 2): melepas toko.pengguna_id sebagai pengganti toko.perusahaan_id.
-- JALANKAN SETELAH kode 23-11-2026 terpasang di hosting dan sudah dicoba (login owner, buka Daftar Cabang, tambah toko).
-- Syarat: migrasi_perusahaan_23-11-2026.sql sudah dijalankan.
--
-- Isi (urut; setiap langkah aman diulang):
--   1. Isi ulang toko.perusahaan_id untuk toko yang dibuat kode LAMA pada jeda antara TAHAP 1 dan unggah kode.
--   2. Cadangkan pasangan lama (toko.id, toko.pengguna_id) ke tabel `toko_pengguna_lama` supaya data lama TIDAK hilang.
--   3. Periksa: bila masih ada toko tanpa perusahaan_id, langkah 4 dan 5 TIDAK dijalankan (tidak ada yang rusak).
--   4. Buang indeks + kolom toko.pengguna_id.
--   5. toko.perusahaan_id menjadi NOT NULL.
--   6. Buang kolom bantu perusahaan.asal_user_id.
-- Pemakaian: jalankan langkah 1 sampai 3 dulu (blok pertama), lihat hasil "boleh lanjut", baru jalankan sisanya.

-- ---------------------------------------------------------------------------------------------
-- 1. Isi ulang perusahaan_id yang kosong (toko baru dari kode lama)
-- ---------------------------------------------------------------------------------------------
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'toko' AND COLUMN_NAME = 'pengguna_id');

-- pemilik toko lama yang belum punya perusahaan: buatkan (sama dengan TAHAP 1)
SET @sql := IF(@ada = 0, 'SELECT ''pengguna_id sudah dilepas'' AS info',
  'INSERT INTO `perusahaan` (`nama_perusahaan`, `logo`, `alamat_pusat`, `telepon`, `email_bisnis`, `asal_user_id`)
   SELECT ''-'', NULL, ''-'', ''-'', ''-'', u.`id` FROM `users` u
   WHERE u.`perusahaan_id` IS NULL AND EXISTS (SELECT 1 FROM `toko` t WHERE t.`pengguna_id` = u.`id` AND t.`perusahaan_id` IS NULL)
     AND NOT EXISTS (SELECT 1 FROM `perusahaan` p WHERE p.`asal_user_id` = u.`id`)');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@ada = 0, 'SELECT ''pengguna_id sudah dilepas'' AS info',
  'UPDATE `users` u JOIN `perusahaan` p ON p.`asal_user_id` = u.`id` SET u.`perusahaan_id` = p.`id` WHERE u.`perusahaan_id` IS NULL');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@ada = 0, 'SELECT ''pengguna_id sudah dilepas'' AS info',
  'UPDATE `toko` t JOIN `users` u ON u.`id` = t.`pengguna_id` SET t.`perusahaan_id` = u.`perusahaan_id`
   WHERE t.`perusahaan_id` IS NULL AND u.`perusahaan_id` IS NOT NULL');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 2. Cadangan pasangan lama
-- ---------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `toko_pengguna_lama` (
  `toko_id` int(11) NOT NULL,
  `pengguna_id` int(11) DEFAULT NULL,
  `dicadangkan_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`toko_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @sql := IF(@ada = 0, 'SELECT ''pengguna_id sudah dilepas'' AS info',
  'INSERT IGNORE INTO `toko_pengguna_lama` (`toko_id`, `pengguna_id`) SELECT `id`, `pengguna_id` FROM `toko`');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 3. Pemeriksaan sebelum melepas
-- ---------------------------------------------------------------------------------------------
SET @kosong := (SELECT COUNT(*) FROM `toko` WHERE `perusahaan_id` IS NULL);
SELECT @kosong AS toko_tanpa_perusahaan,
       IF(@kosong = 0, 'boleh lanjut ke langkah 4', 'JANGAN LANJUT: periksa toko tanpa perusahaan') AS keputusan;

SELECT t.id, t.nama_toko FROM `toko` t WHERE t.perusahaan_id IS NULL;   -- HARUS 0 baris
SELECT COUNT(*) AS cadangan, (SELECT COUNT(*) FROM `toko`) AS jumlah_toko FROM `toko_pengguna_lama`;  -- dua angka sama

-- ---------------------------------------------------------------------------------------------
-- 4. Buang indeks + kolom toko.pengguna_id (hanya bila @kosong = 0 dan kolomnya masih ada)
-- ---------------------------------------------------------------------------------------------
SET @fk := (SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'toko' AND COLUMN_NAME = 'pengguna_id'
              AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1);
SET @sql := IF(@ada = 0 OR @kosong > 0 OR @fk IS NULL, 'SELECT ''tidak ada FK pengguna_id yang dilepas'' AS info',
  CONCAT('ALTER TABLE `toko` DROP FOREIGN KEY `', @fk, '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'toko' AND INDEX_NAME = 'pengguna_id');
SET @sql := IF(@ada = 0 OR @kosong > 0 OR @idx = 0, 'SELECT ''tidak ada indeks pengguna_id yang dibuang'' AS info',
  'ALTER TABLE `toko` DROP INDEX `pengguna_id`');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@ada = 0 OR @kosong > 0, 'SELECT ''kolom pengguna_id TIDAK dibuang'' AS info',
  'ALTER TABLE `toko` DROP COLUMN `pengguna_id`');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 5. perusahaan_id wajib terisi
-- ---------------------------------------------------------------------------------------------
SET @sql := IF(@kosong > 0, 'SELECT ''perusahaan_id TIDAK diwajibkan (masih ada yang kosong)'' AS info',
  'ALTER TABLE `toko` MODIFY COLUMN `perusahaan_id` INT(11) NOT NULL');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 6. Buang kolom bantu (hanya bila semua toko sudah punya perusahaan)
-- ---------------------------------------------------------------------------------------------
SET @bantu := (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'perusahaan' AND COLUMN_NAME = 'asal_user_id');
SET @sql := IF(@kosong > 0 OR @bantu = 0, 'SELECT ''kolom bantu dibiarkan'' AS info',
  'ALTER TABLE `perusahaan` DROP COLUMN `asal_user_id`');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- PERIKSA
SHOW COLUMNS FROM `toko`;            -- tidak ada pengguna_id; perusahaan_id int(11) NOT NULL
SELECT * FROM `toko_pengguna_lama`;  -- cadangan pasangan toko -> pemilik lama (jangan dihapus sebelum yakin)
