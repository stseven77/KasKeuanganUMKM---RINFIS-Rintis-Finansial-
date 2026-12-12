-- =====================================================================================================
-- Skema Rinfis setelah normalisasi (kamus data 02-12-2026) + perubahan 03-12-2026 + perubahan 10-12-2026.
--
-- Untuk DATABASE BARU / KOSONG dan sebagai acuan kode. Database yang sudah berisi data memakai
-- database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql lalu migrasi_lanjutan_03-12-2026.sql.
--
-- Beda dengan kamus 02-12-2026 (semuanya perintah 03-12-2026):
--   * item_target.jenis_sasaran : 'produk','kategori' + 'bahan_baku'
--   * produk.barang_jadi_id     : diganti nama menjadi produk.bahan_baku_id (kunci asing ke bahan_baku, RESTRICT)
--   * produk.satuan             : sudah VARCHAR(50) bebas di kamus; kode kini juga membiarkannya bebas (pcs, botol, ...)
--   * pengguna.perusahaan_id    : kamus menulis SET NULL padahal NOT NULL (MySQL menolak); dipakai RESTRICT
--
-- Perubahan 10-12-2026 (sama dengan migrasi_lanjutan_10-12-2026.sql): tabel pelanggan (pemesanan & antrian memanggilnya,
--   nama + telepon dipindah ke sana); transaksi_bahan_baku + detail_transaksi_bahan_baku (mutasi_kas memanggilnya);
--   item_diskon tanpa polimorfik (produk_id, bahan_baku_id); diskon kategori dibuang; target_penjualan + item_target dibuang.
-- Belum dijalankan di MySQL / MariaDB (sandbox tanpa keduanya). Urutan tabel mengikuti kunci asing.
-- =====================================================================================================

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE `perusahaan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_perusahaan` varchar(255) NOT NULL DEFAULT '-',
  `logo` varchar(255) DEFAULT NULL,
  `alamat_pusat` text DEFAULT NULL,
  `telepon` varchar(20) DEFAULT '-',
  `email_bisnis` varchar(255) DEFAULT '-',
  `paket` enum('free','starter','premium','bisnis','enterprise','custom') DEFAULT NULL,
  `periode_paket` enum('bulanan','enam_bulan','tahunan') NOT NULL DEFAULT 'bulanan',
  `batas_toko` int(11) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `toko` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `perusahaan_id` int(11) NOT NULL,
  `nama_toko` varchar(255) NOT NULL,
  `tipe` enum('utama','cabang') NOT NULL DEFAULT 'utama',
  `status_operasional` enum('aktif','tutup_sementara','maintanence','tidak_aktif') NOT NULL DEFAULT 'aktif',
  `alamat` text DEFAULT NULL,
  `jam_buka` varchar(10) DEFAULT NULL,
  `jam_tutup` varchar(10) DEFAULT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_perusahaan_id` (`perusahaan_id`),
  CONSTRAINT `fk_toko_perusahaan` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `pengguna` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `no_telepon` varchar(20) DEFAULT NULL,
  `kata_sandi` varchar(255) NOT NULL,
  `peran` enum('super_admin','owner','owner_cabang','karyawan','penjaga_pusat') NOT NULL,
  `perusahaan_id` int(11) NOT NULL,
  `toko_id` int(11) DEFAULT NULL,
  `pin_transaksi` varchar(255) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  `id_google` varchar(255) DEFAULT NULL,
  `status_akun` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `peran_asli` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `id_google` (`id_google`),
  KEY `idx_pengguna_perusahaan` (`perusahaan_id`),
  KEY `fk_pengguna_toko` (`toko_id`),
  CONSTRAINT `fk_pengguna_perusahaan` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_pengguna_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `ck_pengguna_toko` CHECK (`peran` NOT IN ('karyawan','owner_cabang') OR `toko_id` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `fitur` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama_fitur` varchar(255) NOT NULL,
  `path_berkas` varchar(255) NOT NULL,
  `kategori` varchar(100) NOT NULL DEFAULT 'Lainnya',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_fitur_path` (`path_berkas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `pengguna_fitur` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pengguna_id` int(11) NOT NULL,
  `fitur_id` int(11) NOT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pengguna_fitur` (`pengguna_id`,`fitur_id`),
  KEY `idx_pengguna_fitur_fitur` (`fitur_id`),
  CONSTRAINT `fk_pengguna_fitur_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pengguna_fitur_fitur` FOREIGN KEY (`fitur_id`) REFERENCES `fitur` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `kode_otp` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pengguna_id` int(11) NOT NULL,
  `kode` varchar(255) NOT NULL,
  `status` enum('aktif','terpakai','kadaluarsa') NOT NULL DEFAULT 'aktif',
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  `kedaluwarsa_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `percobaan` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_kode_otp_pengguna` (`pengguna_id`),
  CONSTRAINT `fk_kode_otp_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `masukan_website` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pengguna_id` int(11) NOT NULL,
  `kategori` enum('saran_fitur','laporan_bug','performa','pujian','lainnya') NOT NULL DEFAULT 'lainnya',
  `bintang` tinyint(4) NOT NULL,
  `komentar` text DEFAULT NULL,
  `status` enum('baru','dibaca','selesai') NOT NULL DEFAULT 'baru',
  `ditinjau_pada` timestamp NULL DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_masukan_pengguna` (`pengguna_id`),
  KEY `idx_masukan_status_kategori` (`status`,`kategori`),
  CONSTRAINT `fk_masukan_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `kategori` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `nama_kategori` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `toko_id` (`toko_id`),
  CONSTRAINT `fk_kategori_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `bahan_baku` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `nama_item` varchar(255) NOT NULL,
  `stok` decimal(15,2) NOT NULL DEFAULT 0.00,
  `satuan` varchar(50) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `toko_id` (`toko_id`),
  CONSTRAINT `fk_bahan_baku_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `produk` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `kategori_id` int(11) DEFAULT NULL,
  `bahan_baku_id` int(11) DEFAULT NULL,
  `nama_produk` varchar(255) NOT NULL,
  `harga_jual` decimal(15,2) NOT NULL DEFAULT 0.00,
  `stok` int(11) NOT NULL DEFAULT 0,
  `foto_produk` varchar(255) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `satuan` varchar(50) NOT NULL DEFAULT 'piring',
  `mode_stok` enum('otomatis','catat_sendiri') NOT NULL DEFAULT 'otomatis',
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `toko_id` (`toko_id`),
  KEY `kategori_id` (`kategori_id`),
  KEY `idx_produk_bahan_baku` (`bahan_baku_id`),
  CONSTRAINT `fk_produk_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_produk_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_produk_bahan_baku` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `konversi_bahan_baku` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bahan_baku_id` int(11) NOT NULL,
  `satuan_asal` varchar(50) NOT NULL,
  `satuan_tujuan` varchar(50) NOT NULL,
  `jumlah_asal` decimal(15,4) NOT NULL,
  `jumlah_tujuan` decimal(15,4) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_bahan_tujuan` (`bahan_baku_id`,`satuan_tujuan`),
  CONSTRAINT `fk_konversi_bahan_baku` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `resep` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `produk_id` int(11) DEFAULT NULL,
  `bahan_baku_id` int(11) DEFAULT NULL,
  `hasil_per_produksi` decimal(15,2) NOT NULL DEFAULT 1.00,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_resep_produk` (`produk_id`),
  UNIQUE KEY `uk_resep_bahan` (`bahan_baku_id`),
  CONSTRAINT `fk_resep_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_resep_bahan_baku` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `ck_resep_tepat_satu` CHECK ((`produk_id` IS NOT NULL AND `bahan_baku_id` IS NULL) OR (`produk_id` IS NULL AND `bahan_baku_id` IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `item_resep` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `resep_id` int(11) NOT NULL,
  `bahan_baku_id` int(11) NOT NULL,
  `jumlah_pakai` decimal(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_item_resep_resep` (`resep_id`),
  KEY `idx_item_resep_bahan` (`bahan_baku_id`),
  CONSTRAINT `fk_item_resep_resep` FOREIGN KEY (`resep_id`) REFERENCES `resep` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_item_resep_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `konversi_pemakaian_resep` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bahan_baku_konversi_id` int(11) NOT NULL,
  `jumlah_konversi` decimal(15,4) NOT NULL,
  `resep_item_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_kpr_konversi` (`bahan_baku_konversi_id`),
  KEY `idx_kpr_item_resep` (`resep_item_id`),
  CONSTRAINT `fk_kpr_konversi` FOREIGN KEY (`bahan_baku_konversi_id`) REFERENCES `konversi_bahan_baku` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_kpr_item_resep` FOREIGN KEY (`resep_item_id`) REFERENCES `item_resep` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `riwayat_stok` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bahan_baku_id` int(11) NOT NULL,
  `jenis_pergerakan` enum('masuk','keluar','penyesuaian','retur') NOT NULL,
  `jumlah` decimal(15,2) NOT NULL DEFAULT 0.00,
  `stok_sebelum` decimal(15,2) NOT NULL DEFAULT 0.00,
  `stok_sesudah` decimal(15,2) NOT NULL DEFAULT 0.00,
  `keterangan` varchar(255) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  `pengguna_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `bahan_baku_id` (`bahan_baku_id`),
  KEY `idx_riwayat_stok_pengguna` (`pengguna_id`),
  CONSTRAINT `fk_riwayat_stok_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_riwayat_stok_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `meja` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `nama_meja` varchar(50) NOT NULL,
  `kapasitas` int(11) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_meja_toko_nama` (`toko_id`,`nama_meja`),
  CONSTRAINT `fk_meja_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `akun_pembayaran` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `nama_akun` varchar(100) NOT NULL,
  `nomor_rekening` varchar(100) DEFAULT NULL,
  `nama_pemilik` varchar(100) DEFAULT NULL,
  `jenis` enum('tunai','bank','ewallet') NOT NULL,
  `saldo` decimal(15,2) NOT NULL DEFAULT 0.00,
  `utama` enum('iya','tidak') NOT NULL DEFAULT 'tidak',
  `foto_qris` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `toko_id` (`toko_id`),
  CONSTRAINT `fk_akun_pembayaran_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `diskon` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `nama_diskon` varchar(255) NOT NULL,
  `tipe_diskon` enum('paket_harga','potongan_produk','bahan_baku_kritis') NOT NULL,
  `jenis_potongan` enum('nominal','persen','harga_pas') NOT NULL,
  `nilai_potongan` decimal(15,2) NOT NULL DEFAULT 0.00,
  `waktu_mulai` datetime DEFAULT NULL,
  `waktu_selesai` datetime DEFAULT NULL,
  `hari_berlaku` varchar(20) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_diskon_toko` (`toko_id`),
  KEY `idx_diskon_toko_aktif` (`toko_id`,`aktif`),
  CONSTRAINT `fk_diskon_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `item_diskon` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `diskon_id` int(11) NOT NULL,
  `produk_id` int(11) DEFAULT NULL,
  `bahan_baku_id` int(11) DEFAULT NULL,
  `jumlah_syarat` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `fk_item_diskon_diskon` (`diskon_id`),
  UNIQUE KEY `uk_item_diskon_produk` (`diskon_id`,`produk_id`),
  UNIQUE KEY `uk_item_diskon_bahan` (`diskon_id`,`bahan_baku_id`),
  KEY `idx_item_diskon_produk` (`produk_id`),
  KEY `idx_item_diskon_bahan` (`bahan_baku_id`),
  CONSTRAINT `fk_item_diskon_diskon` FOREIGN KEY (`diskon_id`) REFERENCES `diskon` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_item_diskon_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_item_diskon_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `pelanggan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `jenis` enum('umum','member') NOT NULL DEFAULT 'umum',
  `nama` varchar(255) NOT NULL,
  `nomor_telepon` varchar(20) DEFAULT NULL,
  `kode_member` varchar(20) DEFAULT NULL,
  `tanggal_daftar` date DEFAULT NULL,
  `poin` int(11) NOT NULL DEFAULT 0,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pelanggan_toko_telepon` (`toko_id`,`nomor_telepon`),
  UNIQUE KEY `uk_pelanggan_kode_member` (`kode_member`),
  KEY `idx_pelanggan_toko_jenis` (`toko_id`,`jenis`),
  CONSTRAINT `fk_pelanggan_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `pemesanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `meja_id` int(11) DEFAULT NULL,
  `pengguna_id` int(11) DEFAULT NULL,
  `pelanggan_id` int(11) NOT NULL,
  `sumber_pesanan` enum('kasir','qr_order') NOT NULL DEFAULT 'kasir',
  `nomor_antrian` int(11) DEFAULT NULL,
  `status_pesanan` enum('menunggu','diproses','selesai','batal') NOT NULL DEFAULT 'menunggu',
  `tanggal` timestamp NULL DEFAULT current_timestamp(),
  `kode_lacak` char(32) DEFAULT NULL,
  `diproses_pada` timestamp NULL DEFAULT NULL,
  `selesai_pada` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pemesanan_kode_lacak` (`kode_lacak`),
  KEY `toko_id` (`toko_id`),
  KEY `pengguna_id` (`pengguna_id`),
  KEY `idx_pemesanan_meja` (`meja_id`),
  KEY `idx_pemesanan_pelanggan` (`pelanggan_id`),
  CONSTRAINT `fk_pemesanan_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pemesanan_meja` FOREIGN KEY (`meja_id`) REFERENCES `meja` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pemesanan_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pemesanan_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `detail_pemesanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pemesanan_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `nama_produk` varchar(255) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `harga_satuan` decimal(15,2) NOT NULL DEFAULT 0.00,
  `diskon_id` int(11) DEFAULT NULL,
  `nominal_diskon` decimal(15,2) NOT NULL DEFAULT 0.00,
  `catatan_item` varchar(500) DEFAULT NULL,
  `status_item` enum('menunggu','diproses','selesai','batal') NOT NULL DEFAULT 'menunggu',
  `stok_terpotong` tinyint(1) NOT NULL DEFAULT 0,
  `diproses_pada` timestamp NULL DEFAULT NULL,
  `selesai_pada` timestamp NULL DEFAULT NULL,
  `tambahan` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `pemesanan_id` (`pemesanan_id`),
  KEY `produk_id` (`produk_id`),
  KEY `idx_detail_pesanan_status` (`pemesanan_id`,`status_item`),
  KEY `idx_detail_diskon` (`diskon_id`),
  CONSTRAINT `fk_detail_pemesanan_pemesanan` FOREIGN KEY (`pemesanan_id`) REFERENCES `pemesanan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_detail_pemesanan_produk` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_detail_pemesanan_diskon` FOREIGN KEY (`diskon_id`) REFERENCES `diskon` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `detail_pemesanan_bahan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `detail_pemesanan_id` int(11) NOT NULL,
  `bahan_baku_id` int(11) NOT NULL,
  `jumlah_pakai` decimal(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `detail_pemesanan_id` (`detail_pemesanan_id`),
  KEY `bahan_baku_id` (`bahan_baku_id`),
  CONSTRAINT `fk_dpb_detail` FOREIGN KEY (`detail_pemesanan_id`) REFERENCES `detail_pemesanan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_dpb_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `riwayat_pemesanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pemesanan_id` int(11) NOT NULL,
  `aksi` varchar(30) NOT NULL,
  `status_lama` varchar(20) DEFAULT NULL,
  `status_baru` varchar(20) DEFAULT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `pengguna_id` int(11) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `pemesanan_id` (`pemesanan_id`),
  KEY `idx_riwayat_pemesanan_pengguna` (`pengguna_id`),
  CONSTRAINT `fk_riwayat_pemesanan_pemesanan` FOREIGN KEY (`pemesanan_id`) REFERENCES `pemesanan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_riwayat_pemesanan_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `antrian_pesanan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `pelanggan_id` int(11) NOT NULL,
  `kode_lacak` char(32) NOT NULL,
  `isi_pesanan` text NOT NULL,
  `jumlah_item` int(11) NOT NULL DEFAULT 0,
  `status` enum('antri','diproses','berhasil','gagal') NOT NULL DEFAULT 'antri',
  `pemesanan_id` int(11) DEFAULT NULL,
  `pesan` varchar(255) DEFAULT NULL,
  `hash_ip` char(40) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  `diambil_pada` timestamp NULL DEFAULT NULL,
  `selesai_pada` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_antrian_kode` (`kode_lacak`),
  KEY `idx_antrian_toko_status` (`toko_id`,`status`),
  KEY `idx_antrian_ip` (`hash_ip`,`dibuat_pada`),
  KEY `idx_antrian_pemesanan` (`pemesanan_id`),
  KEY `idx_antrian_pelanggan` (`pelanggan_id`),
  CONSTRAINT `fk_antrian_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_antrian_pemesanan` FOREIGN KEY (`pemesanan_id`) REFERENCES `pemesanan` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_antrian_pelanggan` FOREIGN KEY (`pelanggan_id`) REFERENCES `pelanggan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `transaksi` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pemesanan_id` int(11) NOT NULL,
  `akun_pembayaran_id` int(11) NOT NULL,
  `nomor_invoice` varchar(100) NOT NULL,
  `total_belanja` decimal(15,2) NOT NULL DEFAULT 0.00,
  `jumlah_bayar` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tanggal_transaksi` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `nomor_invoice` (`nomor_invoice`),
  KEY `pemesanan_id` (`pemesanan_id`),
  KEY `akun_pembayaran_id` (`akun_pembayaran_id`),
  CONSTRAINT `fk_transaksi_pemesanan` FOREIGN KEY (`pemesanan_id`) REFERENCES `pemesanan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_transaksi_akun` FOREIGN KEY (`akun_pembayaran_id`) REFERENCES `akun_pembayaran` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `ulasan_pelanggan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pemesanan_id` int(11) NOT NULL,
  `bintang` tinyint(4) NOT NULL,
  `komentar` text DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ulasan_pemesanan` (`pemesanan_id`),
  CONSTRAINT `fk_ulasan_pemesanan` FOREIGN KEY (`pemesanan_id`) REFERENCES `pemesanan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `tagihan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) DEFAULT NULL,
  `perusahaan_id` int(11) DEFAULT NULL,
  `pemesanan_id` int(11) DEFAULT NULL,
  `nama_tagihan` varchar(255) NOT NULL,
  `pihak` varchar(255) DEFAULT NULL,
  `nomor_telepon` varchar(20) DEFAULT NULL,
  `keterangan` varchar(500) DEFAULT NULL,
  `jenis` enum('hutang','piutang','operasional') NOT NULL,
  `total_nominal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `sisa_nominal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `bunga_persen` decimal(5,2) DEFAULT 0.00,
  `tenggat_waktu` date NOT NULL,
  `status` enum('belum_lunas','sebagian','lunas') NOT NULL DEFAULT 'belum_lunas',
  `frekuensi` enum('sekali','harian','mingguan','bulanan','enam_bulan','tahunan') NOT NULL DEFAULT 'sekali',
  `sumber` enum('manual','paket') NOT NULL DEFAULT 'manual',
  `paket` varchar(20) DEFAULT NULL,
  `periode_mulai` date DEFAULT NULL,
  `periode_akhir` date DEFAULT NULL,
  `pengguna_id` int(11) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_tagihan_pemesanan` (`pemesanan_id`),
  KEY `idx_tagihan_toko_status` (`toko_id`,`status`,`tenggat_waktu`),
  KEY `idx_tagihan_perusahaan` (`perusahaan_id`),
  KEY `idx_tagihan_pengguna` (`pengguna_id`),
  CONSTRAINT `fk_tagihan_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_tagihan_perusahaan` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_tagihan_pemesanan` FOREIGN KEY (`pemesanan_id`) REFERENCES `pemesanan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_tagihan_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `pelunasan_tagihan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tagihan_id` int(11) NOT NULL,
  `jenis_bayar` enum('awal','bayar') NOT NULL DEFAULT 'bayar',
  `nominal_bayar` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tanggal_bayar` date NOT NULL,
  `keterangan` varchar(500) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pelunasan_tagihan` (`tagihan_id`),
  CONSTRAINT `fk_pelunasan_tagihan` FOREIGN KEY (`tagihan_id`) REFERENCES `tagihan` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `transaksi_bahan_baku` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `toko_id` int(11) NOT NULL,
  `nomor_nota` varchar(100) NOT NULL,
  `pihak` varchar(255) DEFAULT NULL,
  `tanggal` date NOT NULL,
  `total_biaya` decimal(15,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(500) DEFAULT NULL,
  `status_stok` enum('belum_masuk','sudah_masuk') NOT NULL DEFAULT 'belum_masuk',
  `masuk_stok_pada` timestamp NULL DEFAULT NULL,
  `pengguna_id` int(11) DEFAULT NULL,
  `dibuat_pada` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_transaksi_bb_nota` (`toko_id`,`nomor_nota`),
  KEY `idx_transaksi_bb_tanggal` (`toko_id`,`tanggal`),
  KEY `idx_transaksi_bb_pengguna` (`pengguna_id`),
  CONSTRAINT `fk_transaksi_bb_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_transaksi_bb_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `detail_transaksi_bahan_baku` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaksi_bahan_baku_id` int(11) NOT NULL,
  `bahan_baku_id` int(11) DEFAULT NULL,
  `isi` text NOT NULL,
  `jumlah_input` decimal(15,2) NOT NULL DEFAULT 0.00,
  `harga_satuan` decimal(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_dtbb_transaksi` (`transaksi_bahan_baku_id`),
  KEY `idx_dtbb_bahan` (`bahan_baku_id`),
  CONSTRAINT `fk_dtbb_transaksi` FOREIGN KEY (`transaksi_bahan_baku_id`) REFERENCES `transaksi_bahan_baku` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_dtbb_bahan` FOREIGN KEY (`bahan_baku_id`) REFERENCES `bahan_baku` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `mutasi_kas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaksi_id` int(11) DEFAULT NULL,
  `pelunasan_id` int(11) DEFAULT NULL,
  `transaksi_bahan_baku_id` int(11) DEFAULT NULL,
  `akun_pembayaran_id` int(11) DEFAULT NULL,
  `nominal_masuk` decimal(15,2) NOT NULL DEFAULT 0.00,
  `nominal_keluar` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tanggal` timestamp NULL DEFAULT current_timestamp(),
  `keterangan` varchar(255) DEFAULT NULL,
  `pengguna_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_mutasi_transaksi` (`transaksi_id`),
  KEY `idx_mutasi_pelunasan` (`pelunasan_id`),
  KEY `idx_mutasi_transaksi_bb` (`transaksi_bahan_baku_id`),
  KEY `akun_pembayaran_id` (`akun_pembayaran_id`),
  KEY `idx_mutasi_pengguna` (`pengguna_id`),
  CONSTRAINT `fk_mutasi_akun` FOREIGN KEY (`akun_pembayaran_id`) REFERENCES `akun_pembayaran` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_mutasi_pelunasan` FOREIGN KEY (`pelunasan_id`) REFERENCES `pelunasan_tagihan` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_mutasi_pengguna` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_mutasi_transaksi_bb` FOREIGN KEY (`transaksi_bahan_baku_id`) REFERENCES `transaksi_bahan_baku` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `pengaturan_struk` (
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
  `diubah_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`toko_id`),
  CONSTRAINT `fk_pengaturan_struk_toko` FOREIGN KEY (`toko_id`) REFERENCES `toko` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
