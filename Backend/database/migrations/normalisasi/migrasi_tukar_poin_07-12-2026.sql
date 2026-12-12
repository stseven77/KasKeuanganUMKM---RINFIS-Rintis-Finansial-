-- =====================================================================================================
-- Migrasi tukar poin untuk database Rinfis yang SUDAH BERJALAN (07-12-2026).
--
-- Jalankan SEKALI, dari atas ke bawah (phpMyAdmin > SQL, atau klien MySQL), pada database yang sudah berisi data.
-- Setiap langkah satu ALTER TABLE. Bila muncul error berikut, berarti langkah itu sudah pernah dijalankan:
--   "Duplicate column name" / "Duplicate key name" / "Duplicate foreign key constraint name"
-- Lewati error itu dan tetap jalankan langkah berikutnya.
--
-- Isi (sama dengan bagian tukar poin di database/skema-penuh/create_semua_tabel_07-12-2026.sql):
--   1. diskon.khusus_member dan diskon.poin_tukar (diskon khusus member dengan tukar poin)
--   2. pemesanan.tukar_diskon_id, index idx_pemesanan_tukar_diskon, dan FK fk_pemesanan_tukar_diskon
--
-- Sengaja TIDAK memuat:
--   - dinonaktifkan_paket (pengguna) dan terkunci_paket (toko): kolom itu sudah ada di server.
--   - CHECK ck_pengguna_toko dan ck_resep_tepat_satu: tidak dipasang, karena MySQL 8 menolak CHECK pada kolom
--     yang dipakai FK ON UPDATE CASCADE / ON DELETE SET NULL (error 1901). Aturannya dijaga kode PHP.
--     Migrasi 02-12-2026 memasangnya bersyarat. Bila server ternyata masih punya kedua CHECK itu, hapus dulu
--     secara manual (cek dengan SHOW CREATE TABLE pengguna; dan SHOW CREATE TABLE resep;), karena bentrok dengan FK SET NULL.
-- =====================================================================================================

-- 1. diskon: diskon khusus member (tukar poin)
ALTER TABLE `diskon` ADD COLUMN `khusus_member` tinyint(1) NOT NULL DEFAULT 0 AFTER `aktif`;

ALTER TABLE `diskon` ADD COLUMN `poin_tukar` int unsigned NULL AFTER `khusus_member`;

-- 2. pemesanan: diskon hasil tukar poin (kolom, index, lalu FK)
ALTER TABLE `pemesanan` ADD COLUMN `tukar_diskon_id` int NULL AFTER `kode_lacak`;

ALTER TABLE `pemesanan` ADD INDEX `idx_pemesanan_tukar_diskon` (`tukar_diskon_id`);

ALTER TABLE `pemesanan` ADD CONSTRAINT `fk_pemesanan_tukar_diskon` FOREIGN KEY (`tukar_diskon_id`) REFERENCES `diskon` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
