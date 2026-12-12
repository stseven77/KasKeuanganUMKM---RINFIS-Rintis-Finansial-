-- Migrasi 21-11-2026: tabel target penjualan + halaman "Pengaturan Toko & Target" (toko.php) di katalog hak akses.
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL).
-- AMAN DIULANG: tabel dibuat hanya bila belum ada; katalog halaman memakai upsert. Tidak ada baris yang diubah / dihapus.
--
-- JALANKAN SEBELUM mengunggah kode 21-11-2026. Bila terlanjur diunggah lebih dulu: dashboard, toko.php, dan Multi Cabang
-- tetap terbuka, tetapi bagian target menampilkan peringatan "jalankan migrasi" dan tombol simpannya nonaktif
-- (TargetRepository::skemaSiap()). Halaman toko.php hanya muncul di menu setelah barisnya ada di akses_halaman
-- (untuk paket custom dan akses kustom staf).
--
-- Isi:
--   1. target_penjualan : satu baris = satu target (nama, periode, target transaksi dan / atau nominal), untuk
--                         seluruh toko (kategori_id dan produk_id sama-sama NULL), satu kategori, atau satu produk.
--                         Status berjalan / tercapai / gagal dihitung kode (TargetService::sinkronkan).
--   2. akses_halaman    : satu baris baru, 'toko.php' (kategori Operasional). Dengan baris ini owner utama bisa
--                         mencentang halaman itu untuk karyawan / owner cabang (akses kustom staf) dan untuk paket custom.

-- ---------------------------------------------------------------------------------------------
-- 1. Tabel target_penjualan (definisi persis seperti yang diminta; hanya ditambah IF NOT EXISTS agar aman diulang)
-- ---------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `target_penjualan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `kategori_id` int(11) DEFAULT NULL,
  `produk_id` int(11) DEFAULT NULL,

  `nama_target` varchar(255) NOT NULL,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date NOT NULL,
  `target_transaksi` int(11) NOT NULL DEFAULT 0,
  `target_nominal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `status` enum('berjalan','tercapai','gagal') NOT NULL DEFAULT 'berjalan',
  `created_at` timestamp NULL DEFAULT current_timestamp(),

  PRIMARY KEY (`id`),
  KEY `idx_target_toko` (`toko_id`),
  KEY `idx_target_kategori` (`kategori_id`),
  KEY `idx_target_produk` (`produk_id`),

  CONSTRAINT `fk_target_toko` FOREIGN KEY (`toko_id`)
    REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,

  CONSTRAINT `fk_target_kategori` FOREIGN KEY (`kategori_id`)
    REFERENCES `kategori` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,

  CONSTRAINT `fk_target_produk` FOREIGN KEY (`produk_id`)
    REFERENCES `produk` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------------------------
-- 2. Katalog halaman: toko.php (Pengaturan Toko & Target)
--    file_path = nama berkas halaman toko (sama seperti 'kasir.php'). Upsert: nama / kategori / urutan diperbarui,
--    kolom `aktif` tidak disentuh. Hak akses custom yang sudah ada tidak berubah.
-- ---------------------------------------------------------------------------------------------
INSERT INTO `akses_halaman` (`nama_halaman`, `file_path`, `kategori`, `urutan`) VALUES
  ('Pengaturan Toko & Target', 'toko.php', 'Operasional', 32)
ON DUPLICATE KEY UPDATE
  `nama_halaman` = VALUES(`nama_halaman`),
  `kategori`     = VALUES(`kategori`),
  `urutan`       = VALUES(`urutan`);

-- ---------------------------------------------------------------------------------------------
-- PERIKSA (hasil yang diharapkan di komentar)
-- ---------------------------------------------------------------------------------------------
SHOW TABLES LIKE 'target_penjualan';                                                  -- 1 baris
SHOW CREATE TABLE `target_penjualan`;                                                 -- tiga CONSTRAINT fk_target_* ada
SELECT id, nama_halaman, file_path, kategori, urutan, aktif FROM `akses_halaman` WHERE file_path = 'toko.php';  -- 1 baris, aktif = 1
SELECT COUNT(*) AS jumlah_halaman FROM `akses_halaman`;                               -- 21 (20 sebelumnya + toko.php)

-- Bila CREATE TABLE gagal dengan error 1005 / 1215 (kunci asing): periksa bahwa tabel `toko`, `kategori`, dan `produk`
-- bermesin InnoDB dan kolom `id`-nya int(11) (lihat PDF kamus data).
--
-- CATATAN PERILAKU (akibat ON DELETE SET NULL pada definisi di atas): bila sebuah kategori / produk dihapus, target yang
-- menunjuknya TIDAK ikut terhapus, tetapi kategori_id / produk_id-nya menjadi NULL, sehingga target itu berubah
-- menjadi target untuk SELURUH toko. Periksa daftar target setelah menghapus kategori / produk.
