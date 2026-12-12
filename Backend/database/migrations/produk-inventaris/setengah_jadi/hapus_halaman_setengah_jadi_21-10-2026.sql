-- =====================================================================
-- 21-10-2026: Halaman "Setengah Jadi" dihapus (dikelola lewat modal di Bahan Baku)
-- Menghapus daftar halaman setengah_jadi.php dari tabel hak akses.
-- Hak akses per user (user_akses_halaman) ikut terhapus otomatis (ON DELETE CASCADE).
-- AMAN DIJALANKAN BERULANG. Tidak mengubah data stok/resep sama sekali.
-- =====================================================================

DELETE FROM `akses_halaman` WHERE `file_path` = 'setengah_jadi.php';

-- Periksa: harus 0 baris
SELECT * FROM `akses_halaman` WHERE `file_path` = 'setengah_jadi.php';
