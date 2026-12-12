-- Pelepasan 30-11-2026: tabel pembayaran_paket tidak dipakai lagi (halaman admin tidak membacanya sejak kode 30-11-2026;
-- pembayaran paket kini dicatat sebagai piutang di tabel tagihan_admin).
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL).
--
-- JALANKAN SETELAH kode 30-11-2026 terpasang (dashboard admin lama masih menghitung tabel ini; bila tabel hilang
-- sebelum kode baru terpasang, kartu statistik dashboard admin gagal dimuat).
--
-- ATURAN PROYEK: tidak ada data yang hilang tanpa persetujuan. Karena itu berkas ini MEMERIKSA isi tabel dulu:
--   - tabel KOSONG (0 baris)   -> di-DROP (dihapus), sesuai permintaan.
--   - tabel ADA ISINYA         -> TIDAK dihapus; hanya diganti nama menjadi pembayaran_paket_lama (data utuh).
--                                 Hapus sendiri nanti bila yakin: DROP TABLE `pembayaran_paket_lama`;
-- Aman diulang (bila tabel sudah tidak ada, tidak melakukan apa pun).

SET @ada := (SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pembayaran_paket');

-- Jumlah baris dihitung hanya bila tabelnya ada (kalau tidak, COUNT(*) langsung ke tabel akan galat).
SET @hitung := IF(@ada = 1, 'SELECT COUNT(*) INTO @baris FROM `pembayaran_paket`', 'SET @baris = 0');
PREPARE stmt FROM @hitung; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SELECT @ada AS tabel_ada, @baris AS jumlah_baris,
       IF(@ada = 0, 'tabel sudah tidak ada', IF(@baris = 0, 'akan DIHAPUS (kosong)', 'akan DIGANTI NAMA (ada isinya)')) AS tindakan;

SET @sql := IF(@ada = 0, 'SELECT ''tidak ada yang dilakukan'' AS info',
             IF(@baris = 0, 'DROP TABLE `pembayaran_paket`',
                'RENAME TABLE `pembayaran_paket` TO `pembayaran_paket_lama`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- PERIKSA: pembayaran_paket harus 0 (tidak ada lagi). pembayaran_paket_lama hanya 1 bila tadi ada isinya.
SELECT
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pembayaran_paket') AS pembayaran_paket,
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pembayaran_paket_lama') AS pembayaran_paket_lama;
