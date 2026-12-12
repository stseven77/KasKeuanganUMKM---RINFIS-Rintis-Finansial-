-- Migrasi 26-11-2026: PENGATURAN DESAIN STRUK per toko (halaman Desain Struk) + katalog akses_halaman.
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL). AMAN DIULANG; tidak ada baris lain yang diubah.
--
-- Isi:
--   1. pengaturan_struk : satu baris per toko berisi pilihan isi dan tampilan struk (logo, alamat, telepon, kasir, teks atas / bawah,
--                         lebar kertas 58 / 80 mm, ukuran huruf, perataan, gaya garis). Toko tanpa baris memakai bawaan di kode
--                         (PengaturanStrukService::BAWAAN), jadi struk lama tetap tampil seperti biasa sampai toko mengubahnya.
--   2. akses_halaman    : halaman Desain Struk (desain_struk.php, kategori Transaksi).
-- Logo struk memakai perusahaan.logo (unggah di halaman Perusahaan & Target Pusat; berkas di upload-foto/foto-logo/).
--
-- JALANKAN SEBELUM mengunggah kode 26-11-2026. Tanpa migrasi ini struk dan halaman lain tetap jalan dengan desain bawaan;
-- hanya halaman Desain Struk menampilkan peringatan.

CREATE TABLE IF NOT EXISTS `pengaturan_struk` (
  `toko_id` int(11) NOT NULL,
  `tampil_logo` tinyint(1) NOT NULL DEFAULT 1,
  `tampil_nama_toko` tinyint(1) NOT NULL DEFAULT 1,
  `tampil_alamat` tinyint(1) NOT NULL DEFAULT 1,
  `tampil_telepon` tinyint(1) NOT NULL DEFAULT 1,
  `tampil_pelanggan` tinyint(1) NOT NULL DEFAULT 1,
  `tampil_antrian` tinyint(1) NOT NULL DEFAULT 1,
  `tampil_kasir` tinyint(1) NOT NULL DEFAULT 1,
  `tampil_metode` tinyint(1) NOT NULL DEFAULT 1,
  `tampil_catatan` tinyint(1) NOT NULL DEFAULT 1,
  `tampil_hemat` tinyint(1) NOT NULL DEFAULT 1,
  `judul` varchar(60) NOT NULL DEFAULT 'Struk Pembayaran',
  `teks_atas` varchar(150) DEFAULT NULL,
  `teks_bawah` varchar(300) DEFAULT NULL,
  `lebar_kertas` enum('58','80') NOT NULL DEFAULT '80',
  `ukuran_huruf` enum('kecil','normal','besar') NOT NULL DEFAULT 'normal',
  `perataan` enum('tengah','kiri') NOT NULL DEFAULT 'tengah',
  `gaya_garis` enum('putus','solid','titik') NOT NULL DEFAULT 'putus',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`toko_id`),
  CONSTRAINT `fk_pengaturan_struk_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `akses_halaman` (`nama_halaman`, `file_path`, `kategori`, `urutan`) VALUES
  ('Desain Struk', 'desain_struk.php', 'Transaksi', 55)
ON DUPLICATE KEY UPDATE
  `nama_halaman` = VALUES(`nama_halaman`),
  `kategori`     = VALUES(`kategori`),
  `urutan`       = VALUES(`urutan`);

-- PERIKSA (hasil yang diharapkan di komentar)
SHOW TABLES LIKE 'pengaturan_struk';                                             -- 1 baris
SELECT file_path, nama_halaman, urutan FROM `akses_halaman` WHERE file_path = 'desain_struk.php';   -- 1 baris
SELECT COUNT(*) AS toko_dengan_desain_sendiri FROM `pengaturan_struk`;           -- 0 (semua toko memakai bawaan sampai diubah)
