-- Migrasi 11-11-2026: perombakan peran + paket + hak akses halaman.
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL).
-- AMAN DIULANG: kolom / tabel hanya dibuat bila belum ada; katalog halaman memakai upsert.
-- Tidak ada baris user / toko / transaksi yang diubah atau dihapus.
--
-- JALANKAN SEBELUM mengunggah kode 11-11-2026 (header, halaman admin, multi cabang, staf, login).
-- Bila terlanjur diunggah lebih dulu: login dan header tetap jalan (membaca kolom lama), tetapi
-- halaman Admin / Staf / Multi Cabang menampilkan peringatan merah "jalankan migrasi".
--
-- Isi:
--   1. users.status_akun   : 'aktif' | 'nonaktif'  (staf yang dinonaktifkan owner tidak bisa login)
--   2. users.role_asli     : 'super_admin' bila admin sedang "menguji sebagai owner" (tombol di header),
--                            NULL untuk semua akun lain. Disimpan di database (bukan hanya sesi)
--                            agar admin tidak terkunci di peran owner bila sesinya habis.
--   3. users.batas_toko    : jumlah toko maksimum khusus paket 'custom' (hasil nego). NULL = 1.
--   4. users.paket         : enum ditambah 'custom'.
--   5. users.pin_transaksi : dilebarkan ke VARCHAR(255) supaya muat hash (PIN admin disimpan ter-hash,
--                            bukan teks biasa). Kolom ini belum dipakai kode lain.
--   6. akses_halaman       : daftar halaman aplikasi (katalog) + user_akses_halaman: halaman yang
--                            diizinkan untuk satu user (dipakai paket 'custom').
--
-- Catatan: `akses_halaman` pernah ada (dipakai migrasi 15-10 dan 21-10) tetapi TIDAK ada lagi di
-- database saat ini (lihat PDF phpMyAdmin 8-11-2026), jadi dibuat ulang di sini dengan kolom tambahan
-- `urutan` dan `aktif`. file_path = NAMA BERKAS halaman owner (mis. 'kasir.php'; harus unik di seluruh
-- pages/halaman-owner/). Halaman di pages/halaman-multicabang/ memakai awalan 'multicabang/' (mis.
-- 'multicabang/staf.php') karena namanya sama dengan halaman owner (staf.php, feedback.php); satu-satunya
-- yang tanpa awalan adalah 'multicabang.php' (daftar cabang) agar baris lama tidak berubah.
-- Diperbarui 11-11-2026 (lanjutan): 3 halaman multi cabang baru + label 'multicabang.php'. Bila migrasi ini sudah pernah
-- dijalankan, jalankan SEKALI LAGI berkas yang sama (aman diulang; hak akses custom yang sudah ada tidak berubah).

-- ---------------------------------------------------------------------------------------------
-- 1. users.status_akun
-- ---------------------------------------------------------------------------------------------
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'status_akun');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `users` ADD COLUMN `status_akun` ENUM(''aktif'',''nonaktif'') NOT NULL DEFAULT ''aktif''',
  'SELECT ''users.status_akun sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 2. users.role_asli
-- ---------------------------------------------------------------------------------------------
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role_asli');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `users` ADD COLUMN `role_asli` VARCHAR(20) NULL DEFAULT NULL',
  'SELECT ''users.role_asli sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 3. users.batas_toko
-- ---------------------------------------------------------------------------------------------
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'batas_toko');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `users` ADD COLUMN `batas_toko` INT(11) NULL DEFAULT NULL',
  'SELECT ''users.batas_toko sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------------------------
-- 4. users.paket: tambah 'custom' (MODIFY memang aman diulang; nilai yang sudah ada tidak berubah)
-- ---------------------------------------------------------------------------------------------
ALTER TABLE `users`
  MODIFY COLUMN `paket` ENUM('free','starter','premium','bisnis','enterprise','custom') NULL DEFAULT NULL;

-- ---------------------------------------------------------------------------------------------
-- 5. users.pin_transaksi: muat hash
-- ---------------------------------------------------------------------------------------------
ALTER TABLE `users`
  MODIFY COLUMN `pin_transaksi` VARCHAR(255) NULL DEFAULT NULL;

-- ---------------------------------------------------------------------------------------------
-- 6. Katalog halaman + hak akses per user
-- ---------------------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `akses_halaman` (
  `id`           INT(11)      NOT NULL AUTO_INCREMENT,
  `nama_halaman` VARCHAR(255) NOT NULL,                      -- label di daftar centang admin, mis. 'Produk'
  `file_path`    VARCHAR(255) NOT NULL,                      -- nama berkas, mis. 'produk.php'
  `kategori`     VARCHAR(100) NOT NULL DEFAULT 'Lainnya',    -- pengelompok di daftar centang
  `urutan`       INT(11)      NOT NULL DEFAULT 0,            -- urutan tampil (kecil = atas)
  `aktif`        TINYINT(1)   NOT NULL DEFAULT 1,            -- 0 = disembunyikan dari daftar centang
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_akses_halaman_file` (`file_path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bila tabel lama (tanpa urutan / aktif) ternyata masih ada, lengkapi kolomnya.
SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'akses_halaman' AND COLUMN_NAME = 'urutan');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `akses_halaman` ADD COLUMN `urutan` INT(11) NOT NULL DEFAULT 0',
  'SELECT ''akses_halaman.urutan sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @ada := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'akses_halaman' AND COLUMN_NAME = 'aktif');
SET @sql := IF(@ada = 0,
  'ALTER TABLE `akses_halaman` ADD COLUMN `aktif` TINYINT(1) NOT NULL DEFAULT 1',
  'SELECT ''akses_halaman.aktif sudah ada'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `user_akses_halaman` (
  `id`               INT(11)   NOT NULL AUTO_INCREMENT,
  `users_id`         INT(11)   NOT NULL,
  `akses_halaman_id` INT(11)   NOT NULL,
  `created_at`       TIMESTAMP NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_halaman` (`users_id`, `akses_halaman_id`),
  KEY `idx_uah_halaman` (`akses_halaman_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Katalog halaman (upsert: nama / kategori / urutan diperbarui, kolom `aktif` tidak disentuh).
INSERT INTO `akses_halaman` (`nama_halaman`, `file_path`, `kategori`, `urutan`) VALUES
  ('Dashboard',                          'dashboard.php',         'Dashboard',           10),
  ('Multi Cabang (Daftar & Kelola Cabang)', 'multicabang.php',    'Multi Cabang',        20),
  ('Dashboard Multi Cabang',            'multicabang/dashboard.php', 'Multi Cabang',    21),
  ('Staf Semua Cabang',                 'multicabang/staf.php',  'Multi Cabang',        22),
  ('Feedback Semua Cabang',             'multicabang/feedback.php', 'Multi Cabang',     23),
  ('Manajemen Staf',                     'staf.php',              'Operasional',         30),
  ('Feedback Pelanggan',                 'feedback.php',          'Operasional',         31),
  ('Produk',                             'produk.php',            'Produk & Inventaris', 40),
  ('Kategori Produk',                    'kategori_produk.php',   'Produk & Inventaris', 41),
  ('Bahan Baku',                         'bahan_baku.php',        'Produk & Inventaris', 42),
  ('Resep Produk',                       'resep_produk.php',      'Produk & Inventaris', 43),
  ('Konversi Satuan',                    'konversi_bahan.php',    'Produk & Inventaris', 44),
  ('Riwayat Stok',                       'riwayat_stok.php',      'Produk & Inventaris', 45),
  ('Kasir (POS)',                        'kasir.php',             'Transaksi',           50),
  ('Riwayat Transaksi',                  'riwayat_transaksi.php', 'Transaksi',           51),
  ('QR Order',                           'qr_order.php',          'Transaksi',           52),
  ('Daftar Pesanan',                     'daftar_pesanan.php',    'Transaksi',           53),
  ('Akun Pembayaran',                    'akun_pembayaran.php',   'Keuangan',            60),
  ('Mutasi Kas',                         'mutasi_kas.php',        'Keuangan',            61),
  ('Tagihan (Hutang, Piutang, Biaya)',   'tagihan.php',           'Keuangan',            62)
ON DUPLICATE KEY UPDATE
  `nama_halaman` = VALUES(`nama_halaman`),
  `kategori`     = VALUES(`kategori`),
  `urutan`       = VALUES(`urutan`);

-- ---------------------------------------------------------------------------------------------
-- OPSIONAL: kunci asing (hapus user / halaman -> baris hak akses ikut terhapus).
-- Jalankan BAGIAN INI TERPISAH, setelah semua di atas berhasil. Bila phpMyAdmin menjawab error
-- 1215 / 1005 (tipe / mesin tabel `users` tidak cocok), lewati saja: aplikasi tidak bergantung padanya.
-- ---------------------------------------------------------------------------------------------
-- ALTER TABLE `user_akses_halaman`
--   ADD CONSTRAINT `fk_uah_user`    FOREIGN KEY (`users_id`)         REFERENCES `users` (`id`)          ON DELETE CASCADE,
--   ADD CONSTRAINT `fk_uah_halaman` FOREIGN KEY (`akses_halaman_id`) REFERENCES `akses_halaman` (`id`) ON DELETE CASCADE;

-- ---------------------------------------------------------------------------------------------
-- PERIKSA (hasil yang diharapkan di komentar)
-- ---------------------------------------------------------------------------------------------
SHOW COLUMNS FROM `users` WHERE Field IN ('status_akun','role_asli','batas_toko','paket','pin_transaksi');  -- 5 baris; paket memuat 'custom'; pin_transaksi varchar(255)
SELECT COUNT(*) AS jumlah_halaman FROM `akses_halaman`;                                                    -- 20 (atau lebih)
SHOW TABLES LIKE 'user_akses_halaman';                                                                      -- 1 baris

-- Cek data lama sebelum memakai kode baru (tidak mengubah apa pun):
--   a) Paket tiap owner. NULL dianggap 'free' oleh kode; batas toko dan halaman mengikuti paket ini.
SELECT id, nama, email, role, paket, toko_id FROM `users` ORDER BY role, id;
--   b) Jumlah toko per owner (bandingkan dengan batas paket: free/starter/premium = 1, bisnis = 5, enterprise = 10).
SELECT pengguna_id, COUNT(*) AS jumlah_toko FROM `toko` GROUP BY pengguna_id;
