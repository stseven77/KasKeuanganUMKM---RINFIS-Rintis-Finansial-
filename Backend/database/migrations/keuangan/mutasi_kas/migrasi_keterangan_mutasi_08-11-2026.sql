-- Migrasi 08-11-2026: kolom keterangan pada mutasi_kas (untuk halaman Keuangan > Mutasi Kas).
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini.
-- AMAN DIULANG: kolom hanya ditambah bila belum ada. Tidak ada baris lama yang diubah atau dihapus.
--
-- Mengapa: mutasi MANUAL (uang masuk / keluar yang dicatat sendiri, tanpa transaksi penjualan)
-- butuh catatan "untuk apa uang ini". Mutasi dari transaksi penjualan tidak memakai kolom ini
-- (keterangannya disusun halaman dari nomor invoice dan nama pelanggan).
--   mutasi_kas.transaksi_id IS NULL      -> mutasi manual   (boleh diedit)
--   mutasi_kas.transaksi_id IS NOT NULL  -> dari penjualan  (terkunci, tidak bisa diedit)

SET @ada := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'mutasi_kas'
    AND COLUMN_NAME = 'keterangan'
);

SET @sql := IF(
  @ada = 0,
  'ALTER TABLE `mutasi_kas` ADD COLUMN `keterangan` VARCHAR(255) NULL DEFAULT NULL AFTER `tanggal`',
  'SELECT ''kolom keterangan sudah ada, tidak ada yang diubah'' AS info'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Periksa: harus muncul 1 baris dengan Field = keterangan
SHOW COLUMNS FROM `mutasi_kas` LIKE 'keterangan';
