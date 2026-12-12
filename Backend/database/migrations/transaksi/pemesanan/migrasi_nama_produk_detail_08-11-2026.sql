-- Migrasi 08-11-2026 (1 dari 2): snapshot nama produk di detail_pemesanan.
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini.
-- AMAN DIULANG. JALANKAN SEBELUM mengunggah kode baru.
-- Aman untuk kode lama maupun baru: kolom baru boleh kosong, kode lama mengabaikannya.
--
-- Mengapa: struk dan riwayat hanya menyimpan produk_id lalu mengambil nama lewat tabel produk,
-- sehingga produk yang diganti nama / dihapus mengubah struk lama ("Produk dihapus").
-- Dengan nama_produk disalin saat pesanan dibuat, struk lama tidak ikut berubah.
-- detail_pemesanan kini satu-satunya tabel isi pesanan (detail_transaksi dilepas di berkas 2 dari 2).

SET @db := DATABASE();

-- 1. Kolom nama_produk (boleh NULL: baris tanpa nama dibaca dari produk seperti sebelumnya)
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'detail_pemesanan' AND COLUMN_NAME = 'nama_produk');

SET @sql := IF(@ada = 0,
  'ALTER TABLE `detail_pemesanan` ADD COLUMN `nama_produk` VARCHAR(255) NULL DEFAULT NULL AFTER `produk_id`',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. Isi baris lama dengan nama produk SAAT INI (satu-satunya nama yang masih tersimpan).
--    Hanya baris yang masih kosong, jadi tidak menimpa snapshot yang sudah benar bila diulang.
--    Catatan: bila sebuah produk pernah diganti nama sebelum migrasi ini, baris lamanya
--    mendapat nama barunya; snapshot yang sebenarnya hanya berlaku untuk pesanan setelah ini.
UPDATE `detail_pemesanan` d
JOIN `produk` p ON p.id = d.produk_id
SET d.nama_produk = p.nama_produk
WHERE d.nama_produk IS NULL;

-- Periksa: tanpa_nama = jumlah baris yang produknya sudah terhapus (nama tak bisa dipulihkan).
-- Untuk data Anda sekarang diharapkan 0.
SELECT COUNT(*) AS total_baris, COALESCE(SUM(nama_produk IS NULL), 0) AS tanpa_nama
FROM `detail_pemesanan`;
SHOW COLUMNS FROM `detail_pemesanan` LIKE 'nama_produk';
