-- Migrasi 18-11-2026: menggabung tabel tagihan_pembayaran ke tabel tagihan (satu tabel untuk tagihan + riwayat pembayarannya).
-- SQL biasa: tanpa PREPARE, prosedur, fungsi, atau view. TIDAK menghapus / mengubah / mengganti nama tabel atau baris apa pun:
-- tagihan_pembayaran tetap utuh sebagai cadangan (pelepasannya ada di berkas terpisah, lepas_tagihan_pembayaran_18-11-2026.sql).
-- Pilih database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL).
--
-- SYARAT: migrasi_tagihan_hutang_piutang_13-11-2026.sql sudah dijalankan (tabel tagihan_pembayaran dan kolom tagihan.pemesanan_id ada).
-- JALANKAN SEBELUM mengunggah kode 18-11-2026, lalu LANGKAH 3 dan 4 dijalankan lagi SETELAH kode terpasang (lihat di bawah).
--
-- Cara kerjanya: satu tabel menyimpan dua jenis baris.
--   baris TAGIHAN      induk_id IS NULL   (tidak berubah sama sekali: id, kolom, nilai, dan mutasi_kas.tagihan_id tetap benar)
--   baris PEMBAYARAN   induk_id = id tagihan induknya; jenis_bayar 'awal' | 'bayar'; akun_pembayaran_id, nominal_bayar,
--                      tanggal_bayar; keterangan, users_id, created_at disalin dari tagihan_pembayaran.
--                      nama_tagihan, jenis, tenggat_waktu disalin dari induknya (kolom wajib tagihan); status 'lunas' dan
--                      sisa 0 supaya baris pembayaran tidak pernah dihitung sebagai tagihan yang masih terbuka.
-- asal_pembayaran_id = id baris asal di tagihan_pembayaran; kunci unik di kolom ini membuat langkah salin AMAN DIULANG
-- (tidak pernah menggandakan baris). Kolom ini cuma penanda migrasi dan boleh dibuang nanti.
--
-- Langkah 1 dan 2 hanya sekali: bila gagal dengan "Duplicate column name 'induk_id'" atau "Duplicate key name ...",
-- berarti sudah pernah berhasil; lewati. Langkah 3 dan 4 aman diulang.

-- Langkah 1: kolom baru (satu perintah, semuanya atau tidak sama sekali)
ALTER TABLE `tagihan`
  ADD COLUMN `induk_id` INT(11) NULL DEFAULT NULL,
  ADD COLUMN `jenis_bayar` ENUM('awal','bayar') NULL DEFAULT NULL,
  ADD COLUMN `akun_pembayaran_id` INT(11) NULL DEFAULT NULL,
  ADD COLUMN `nominal_bayar` DECIMAL(15,2) NULL DEFAULT NULL,
  ADD COLUMN `tanggal_bayar` DATE NULL DEFAULT NULL,
  ADD COLUMN `asal_pembayaran_id` INT(11) NULL DEFAULT NULL;

-- Langkah 2: indeks (induk_id untuk mencari riwayat satu tagihan; asal_pembayaran_id unik agar salinan tidak ganda)
ALTER TABLE `tagihan`
  ADD KEY `idx_tagihan_induk` (`induk_id`),
  ADD UNIQUE KEY `uk_tagihan_asal_bayar` (`asal_pembayaran_id`);

-- Langkah 3: salin semua riwayat pembayaran lama menjadi baris anak. Aman diulang: hanya yang belum tersalin.
INSERT INTO `tagihan`
  (`toko_id`, `induk_id`, `nama_tagihan`, `jenis`, `tenggat_waktu`, `total_nominal`, `sisa_nominal`, `status`, `frekuensi`,
   `jenis_bayar`, `akun_pembayaran_id`, `nominal_bayar`, `tanggal_bayar`, `keterangan`, `users_id`, `created_at`, `asal_pembayaran_id`)
SELECT tp.`toko_id`, tp.`tagihan_id`, t.`nama_tagihan`, t.`jenis`, t.`tenggat_waktu`, 0, 0, 'lunas', 'sekali',
       tp.`jenis`, tp.`akun_pembayaran_id`, tp.`nominal`, tp.`tanggal`, tp.`keterangan`, tp.`users_id`, tp.`created_at`, tp.`id`
FROM `tagihan_pembayaran` tp
JOIN `tagihan` t ON t.`id` = tp.`tagihan_id` AND t.`induk_id` IS NULL
WHERE NOT EXISTS (SELECT 1 FROM `tagihan` x WHERE x.`asal_pembayaran_id` = tp.`id`);

-- Langkah 4: pemeriksaan. baris_lama harus = baris_baru dan nominal_lama harus = nominal_baru.
-- baris_tanpa_induk = riwayat lama yang tagihannya sudah tidak ada (yatim); wajar bila > 0 dan tidak ikut disalin.
SELECT
  (SELECT COUNT(*) FROM `tagihan_pembayaran`) AS baris_lama,
  (SELECT COUNT(*) FROM `tagihan` WHERE `induk_id` IS NOT NULL) AS baris_baru,
  (SELECT COALESCE(SUM(`nominal`), 0) FROM `tagihan_pembayaran`) AS nominal_lama,
  (SELECT COALESCE(SUM(`nominal_bayar`), 0) FROM `tagihan` WHERE `induk_id` IS NOT NULL) AS nominal_baru,
  (SELECT COUNT(*) FROM `tagihan_pembayaran` tp WHERE NOT EXISTS (SELECT 1 FROM `tagihan` t WHERE t.`id` = tp.`tagihan_id`)) AS baris_tanpa_induk,
  (SELECT COUNT(*) FROM `tagihan` WHERE `induk_id` IS NULL) AS jumlah_tagihan;
