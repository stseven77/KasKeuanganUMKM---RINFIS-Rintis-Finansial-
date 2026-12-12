-- =====================================================================
-- MIGRASI 19-11-2026: Resep universal (tabel `resep` + `resep_item`)
-- Menggantikan resep_produk, resep_setengah_jadi, dan resep_setengah_jadi_item.
-- Spesifikasi: resep.md. Pilih database aplikasi di phpMyAdmin (tab SQL), BACKUP dulu, lalu jalankan SELURUH berkas.
--
-- BERKAS INI TIDAK MENGHAPUS / MENGGANTI NAMA TABEL ATAU BARIS APA PUN. Isinya hanya:
--   - membuat tabel baru resep dan resep_item,
--   - menyalin resep lama ke tabel baru (AMAN DIULANG: yang sudah tersalin tidak digandakan),
--   - menambah kolom resep_item_id di resep_konversi_pemakaian lalu mengisinya (resep_produk_id dibuat boleh NULL
--     supaya kode baru bisa menulis tanpa kolom itu; kolom lamanya baru dibuang di lepas_resep_lama_19-11-2026.sql).
-- Kode lama tetap bisa berjalan sampai kode 19-11-2026 diunggah, karena semua perubahan di sini bersifat menambah.
--
-- URUTAN: (1) berkas ini  ->  (2) unggah kode 19-11-2026  ->  (3) uji  ->  (4) lepas_resep_lama_19-11-2026.sql
--
-- PEMETAAN
--   resep_produk (1 baris = 1 bahan sebuah produk)
--       -> resep       : 1 baris per produk (produk_id terisi, bahan_baku_id NULL, hasil_per_batch 1.00 = per 1 porsi)
--       -> resep_item  : 1 baris per baris lama (jumlah_pakai sama persis); asal_resep_produk_id = id baris lama
--   resep_setengah_jadi + resep_setengah_jadi_item (hanya yang punya >= 1 komponen)
--       -> resep       : 1 baris per bahan baku (bahan_baku_id terisi, produk_id NULL, hasil_per_batch disalin)
--       -> resep_item  : 1 baris per komponen; asal_setengah_jadi_item_id = id baris lama
--   resep_konversi_pemakaian.resep_produk_id -> resep_konversi_pemakaian.resep_item_id (lewat penanda asal_resep_produk_id)
--
-- YANG SENGAJA TIDAK DIPINDAH (bukan data resep; tetap utuh di tabel lama sampai dilepas):
--   - setengah jadi TANPA komponen (resep_setengah_jadi tanpa baris item): bahan itu tetap bahan baku biasa tanpa resep.
--   - resep_setengah_jadi.mode_stok dan produk_jual_id. Bahan beresep selalu otomatis; bahan tanpa resep memakai stok tercatat.
--     Produk yang menjual setengah jadi punya baris resep_produk sendiri, jadi ikut pindah sebagai resep produk.
-- =====================================================================

SET @db = DATABASE();

-- ---------------------------------------------------------------------
-- LANGKAH 0: PEMERIKSAAN AWAL (hanya membaca). Lihat hasilnya sebelum lanjut.
-- ---------------------------------------------------------------------
-- 0a. Produk yang memakai bahan YANG SAMA lebih dari sekali dalam satu resep (data lama; tetap disalin apa adanya,
--     tetapi form baru akan meminta digabung bila produknya diedit). Boleh ada baris.
SELECT rp.`produk_id`, rp.`bahan_baku_id`, COUNT(*) AS jumlah_baris
FROM `resep_produk` rp
GROUP BY rp.`produk_id`, rp.`bahan_baku_id`
HAVING COUNT(*) > 1;

-- 0b. Setengah jadi bermode catat_sendiri yang masih punya komponen. Setelah migrasi bahan ini akan DIPRODUKSI
--     otomatis dari komponennya (perilaku baru). Idealnya kosong; bila ada baris, periksa dulu resepnya.
SELECT bb.`id`, bb.`nama_item`, rsj.`mode_stok`, COUNT(i.`id`) AS jumlah_komponen
FROM `resep_setengah_jadi` rsj
JOIN `bahan_baku` bb ON bb.`id` = rsj.`bahan_baku_id`
JOIN `resep_setengah_jadi_item` i ON i.`resep_setengah_jadi_id` = rsj.`id`
WHERE rsj.`mode_stok` = 'catat_sendiri'
GROUP BY bb.`id`, bb.`nama_item`, rsj.`mode_stok`;

-- 0c. Setengah jadi tanpa komponen (TIDAK dibuatkan resep). Hanya informasi.
SELECT bb.`id`, bb.`nama_item`, rsj.`hasil_per_batch`, rsj.`mode_stok`, rsj.`produk_jual_id`
FROM `resep_setengah_jadi` rsj
JOIN `bahan_baku` bb ON bb.`id` = rsj.`bahan_baku_id`
WHERE NOT EXISTS (SELECT 1 FROM `resep_setengah_jadi_item` i WHERE i.`resep_setengah_jadi_id` = rsj.`id`);

-- ---------------------------------------------------------------------
-- LANGKAH 1: tabel resep. Satu resep = satu target (produk ATAU bahan baku).
-- Kunci unik pada kedua kolom target (NULL boleh berulang) memastikan satu target hanya punya satu resep.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `resep` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `produk_id` INT(11) NULL DEFAULT NULL,
  `bahan_baku_id` INT(11) NULL DEFAULT NULL,
  `hasil_per_batch` DECIMAL(15,2) NOT NULL DEFAULT 1.00,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_resep_produk` (`produk_id`),
  UNIQUE KEY `uk_resep_bahan` (`bahan_baku_id`),
  CONSTRAINT `fk_resep_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_resep_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- LANGKAH 2: tabel resep_item (komponen resep, selalu bahan baku).
-- asal_resep_produk_id / asal_setengah_jadi_item_id = penanda migrasi (id baris lama), unik agar salinan tidak ganda.
-- Keduanya boleh dibuang di langkah pembersihan akhir.
-- RESTRICT pada bahan_baku_id: bahan yang masih menjadi komponen resep tidak bisa terhapus diam-diam.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `resep_item` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `resep_id` INT(11) NOT NULL,
  `bahan_baku_id` INT(11) NOT NULL,
  `jumlah_pakai` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `asal_resep_produk_id` INT(11) NULL DEFAULT NULL,
  `asal_setengah_jadi_item_id` INT(11) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_resep_item_resep` (`resep_id`),
  KEY `idx_resep_item_bahan` (`bahan_baku_id`),
  UNIQUE KEY `uk_resep_item_asal_rp` (`asal_resep_produk_id`),
  UNIQUE KEY `uk_resep_item_asal_sji` (`asal_setengah_jadi_item_id`),
  CONSTRAINT `fk_resep_item_resep` FOREIGN KEY (`resep_id`) REFERENCES `resep` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_resep_item_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- LANGKAH 3: salin resep PRODUK (resep_produk -> resep + resep_item). Aman diulang.
-- ---------------------------------------------------------------------
INSERT INTO `resep` (`produk_id`, `hasil_per_batch`)
SELECT DISTINCT rp.`produk_id`, 1.00
FROM `resep_produk` rp
JOIN `produk` p ON p.`id` = rp.`produk_id`
WHERE NOT EXISTS (SELECT 1 FROM `resep` r WHERE r.`produk_id` = rp.`produk_id`);

INSERT INTO `resep_item` (`resep_id`, `bahan_baku_id`, `jumlah_pakai`, `asal_resep_produk_id`)
SELECT r.`id`, rp.`bahan_baku_id`, rp.`jumlah_pakai`, rp.`id`
FROM `resep_produk` rp
JOIN `resep` r ON r.`produk_id` = rp.`produk_id`
WHERE NOT EXISTS (SELECT 1 FROM `resep_item` x WHERE x.`asal_resep_produk_id` = rp.`id`)
ORDER BY rp.`id`;

-- ---------------------------------------------------------------------
-- LANGKAH 4: salin resep SETENGAH JADI yang punya komponen (-> resep target bahan baku + resep_item). Aman diulang.
-- ---------------------------------------------------------------------
INSERT INTO `resep` (`bahan_baku_id`, `hasil_per_batch`)
SELECT rsj.`bahan_baku_id`, rsj.`hasil_per_batch`
FROM `resep_setengah_jadi` rsj
WHERE EXISTS (SELECT 1 FROM `resep_setengah_jadi_item` i WHERE i.`resep_setengah_jadi_id` = rsj.`id`)
  AND NOT EXISTS (SELECT 1 FROM `resep` r WHERE r.`bahan_baku_id` = rsj.`bahan_baku_id`);

INSERT INTO `resep_item` (`resep_id`, `bahan_baku_id`, `jumlah_pakai`, `asal_setengah_jadi_item_id`)
SELECT r.`id`, i.`komponen_bahan_baku_id`, i.`jumlah_pakai`, i.`id`
FROM `resep_setengah_jadi_item` i
JOIN `resep_setengah_jadi` rsj ON rsj.`id` = i.`resep_setengah_jadi_id`
JOIN `resep` r ON r.`bahan_baku_id` = rsj.`bahan_baku_id`
WHERE NOT EXISTS (SELECT 1 FROM `resep_item` x WHERE x.`asal_setengah_jadi_item_id` = i.`id`)
ORDER BY i.`id`;

-- ---------------------------------------------------------------------
-- LANGKAH 5: resep_konversi_pemakaian -> menunjuk ke resep_item.
-- 5a. kolom baru resep_item_id (+ indeks + FK CASCADE), hanya bila belum ada.
-- 5b. resep_produk_id dibuat boleh NULL, hanya bila masih NOT NULL (FK dimatikan sebentar agar ALTER diizinkan).
-- ---------------------------------------------------------------------
SET @ada = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'resep_konversi_pemakaian' AND COLUMN_NAME = 'resep_item_id'
);
SET @sql = IF(@ada = 0,
  'ALTER TABLE `resep_konversi_pemakaian` ADD COLUMN `resep_item_id` INT(11) NULL DEFAULT NULL, ADD KEY `idx_rkp_resep_item` (`resep_item_id`), ADD CONSTRAINT `fk_rkp_resep_item` FOREIGN KEY (`resep_item_id`) REFERENCES `resep_item` (`id`) ON DELETE CASCADE',
  'SELECT ''resep_konversi_pemakaian.resep_item_id sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @nullable = (
  SELECT IS_NULLABLE FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'resep_konversi_pemakaian' AND COLUMN_NAME = 'resep_produk_id'
);
SET FOREIGN_KEY_CHECKS = 0;
SET @sql = IF(@nullable = 'NO',
  'ALTER TABLE `resep_konversi_pemakaian` MODIFY COLUMN `resep_produk_id` INT(11) NULL DEFAULT NULL',
  'SELECT ''resep_konversi_pemakaian.resep_produk_id sudah boleh NULL (atau sudah dilepas)'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET FOREIGN_KEY_CHECKS = 1;

-- 5c. isi resep_item_id dari penanda asal. Aman diulang (hanya yang masih kosong).
UPDATE `resep_konversi_pemakaian`
SET `resep_item_id` = (
  SELECT ri.`id` FROM `resep_item` ri
  WHERE ri.`asal_resep_produk_id` = `resep_konversi_pemakaian`.`resep_produk_id`
)
WHERE `resep_item_id` IS NULL
  AND `resep_produk_id` IS NOT NULL
  AND EXISTS (
    SELECT 1 FROM `resep_item` ri2
    WHERE ri2.`asal_resep_produk_id` = `resep_konversi_pemakaian`.`resep_produk_id`
  );

-- ---------------------------------------------------------------------
-- LANGKAH 6: PEMERIKSAAN HASIL. Semua kolom bernama "selisih" harus 0. Bila tidak 0, JANGAN lanjut ke pelepasan.
-- ---------------------------------------------------------------------
SELECT
  (SELECT COUNT(*) FROM `resep_produk`) AS baris_resep_produk_lama,
  (SELECT COUNT(*) FROM `resep_item` WHERE `asal_resep_produk_id` IS NOT NULL) AS item_produk_baru,
  (SELECT COUNT(*) FROM `resep_produk`) - (SELECT COUNT(*) FROM `resep_item` WHERE `asal_resep_produk_id` IS NOT NULL) AS selisih_item_produk,
  (SELECT COALESCE(SUM(`jumlah_pakai`), 0) FROM `resep_produk`) - (SELECT COALESCE(SUM(`jumlah_pakai`), 0) FROM `resep_item` WHERE `asal_resep_produk_id` IS NOT NULL) AS selisih_jumlah_produk,
  (SELECT COUNT(DISTINCT `produk_id`) FROM `resep_produk`) - (SELECT COUNT(*) FROM `resep` WHERE `produk_id` IS NOT NULL) AS selisih_resep_produk;

SELECT
  (SELECT COUNT(*) FROM `resep_setengah_jadi_item`) AS item_setengah_jadi_lama,
  (SELECT COUNT(*) FROM `resep_item` WHERE `asal_setengah_jadi_item_id` IS NOT NULL) AS item_bahan_baru,
  (SELECT COUNT(*) FROM `resep_setengah_jadi_item`) - (SELECT COUNT(*) FROM `resep_item` WHERE `asal_setengah_jadi_item_id` IS NOT NULL) AS selisih_item_bahan,
  (SELECT COALESCE(SUM(`jumlah_pakai`), 0) FROM `resep_setengah_jadi_item`) - (SELECT COALESCE(SUM(`jumlah_pakai`), 0) FROM `resep_item` WHERE `asal_setengah_jadi_item_id` IS NOT NULL) AS selisih_jumlah_bahan,
  (SELECT COUNT(DISTINCT `resep_setengah_jadi_id`) FROM `resep_setengah_jadi_item`) - (SELECT COUNT(*) FROM `resep` WHERE `bahan_baku_id` IS NOT NULL) AS selisih_resep_bahan;

SELECT
  (SELECT COUNT(*) FROM `resep_konversi_pemakaian` WHERE `resep_produk_id` IS NOT NULL) AS konversi_lama,
  (SELECT COUNT(*) FROM `resep_konversi_pemakaian` WHERE `resep_item_id` IS NOT NULL) AS konversi_terpetakan,
  (SELECT COUNT(*) FROM `resep_konversi_pemakaian` WHERE `resep_produk_id` IS NOT NULL AND `resep_item_id` IS NULL) AS selisih_konversi;

-- Integritas: semuanya harus 0. (resep tanpa target / dengan dua target / target dobel dicegah kunci unik dan CHECK di langkah 7)
SELECT
  (SELECT COUNT(*) FROM `resep` WHERE (`produk_id` IS NULL AND `bahan_baku_id` IS NULL) OR (`produk_id` IS NOT NULL AND `bahan_baku_id` IS NOT NULL)) AS resep_target_tidak_valid,
  (SELECT COUNT(*) FROM `resep_item` ri WHERE NOT EXISTS (SELECT 1 FROM `resep` r WHERE r.`id` = ri.`resep_id`)) AS item_tanpa_resep,
  (SELECT COUNT(*) FROM `resep_item` WHERE `jumlah_pakai` <= 0) AS item_jumlah_nol;

-- ---------------------------------------------------------------------
-- LANGKAH 7 (TERAKHIR): CHECK "tepat satu target". Dipasang paling akhir karena beberapa versi MySQL menolak CHECK
-- bila kolomnya dipakai FK dengan ON DELETE CASCADE (MariaDB 10.2+ menerimanya). Bila langkah ini error, abaikan:
-- aturan yang sama sudah dijaga ResepService dan ResepRepository, dan seluruh langkah di atas sudah berhasil.
-- ---------------------------------------------------------------------
SET @ada = (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'resep' AND CONSTRAINT_NAME = 'chk_resep_satu_target'
);
SET @sql = IF(@ada = 0,
  'ALTER TABLE `resep` ADD CONSTRAINT `chk_resep_satu_target` CHECK ((`produk_id` IS NOT NULL AND `bahan_baku_id` IS NULL) OR (`produk_id` IS NULL AND `bahan_baku_id` IS NOT NULL))',
  'SELECT ''chk_resep_satu_target sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
