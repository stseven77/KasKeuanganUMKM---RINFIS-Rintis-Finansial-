-- ====================================================================================================
-- Lepas tabel arsip sementara normalisasi 02-12-2026. JALANKAN HANYA SETELAH aplikasi diuji penuh di database hasil migrasi
-- (kasir, transaksi, tagihan toko + admin, mutasi kas, target, multi cabang) dan backup terbaru sudah aman.
-- DROP tidak bisa dibatalkan.
-- 
--   riwayat_stok_produk_lama   riwayat stok PRODUK lama (dihapus dari desain)
--   tagihan_admin_lama         tabel tagihan_admin sebelum digabung ke tagihan / pelunasan_tagihan
--   mutasi_kas_admin_lama      tabel mutasi_kas_admin sebelum digabung ke mutasi_kas
--   ulasan_pelanggan_lama      ulasan yang tidak bisa dipertahankan (tanpa pesanan / ganda per pesanan)
-- ====================================================================================================

DROP TABLE IF EXISTS `riwayat_stok_produk_lama`;
DROP TABLE IF EXISTS `tagihan_admin_lama`;
DROP TABLE IF EXISTS `mutasi_kas_admin_lama`;
DROP TABLE IF EXISTS `ulasan_pelanggan_lama`;
SELECT 'Tabel arsip normalisasi dilepas.' AS info;
