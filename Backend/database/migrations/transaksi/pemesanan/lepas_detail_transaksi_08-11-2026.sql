-- Migrasi 08-11-2026 (2 dari 2): lepas tabel detail_transaksi (salinan isi pesanan).
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini.
-- AMAN DIULANG. JALANKAN SETELAH kode baru (08-11-2026) terpasang dan Kasir sudah dicoba:
-- kode lama masih menulis ke detail_transaksi, jadi menggantinya namanya lebih awal akan
-- membuat pembayaran dari kode lama gagal.
--
-- Yang dilakukan: tabel TIDAK dihapus, hanya diganti nama menjadi detail_transaksi_lama.
-- Datanya utuh untuk jaga-jaga; kode baru tidak lagi membacanya.
-- Penggantian nama hanya jalan bila isi lama terbukti sama dengan detail_pemesanan:
-- untuk setiap transaksi lama, jumlah item dan total rupiahnya harus sama. Bila tidak sama,
-- tidak ada yang diubah dan pesan DIBATALKAN muncul di akhir.

SET @db := DATABASE();

SET @ada  := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'detail_transaksi');
SET @lama := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'detail_transaksi_lama');

-- Dua pemeriksaan di bawah menyebut tabel detail_transaksi, jadi dijalankan sebagai SQL dinamis
-- HANYA bila tabelnya masih ada (kalau tidak, berkas ini error saat diulang setelah penggantian nama).
SET @beda_isi := 0;
SET @yatim := 0;

-- Transaksi lama yang jumlah item / total rupiahnya BEDA antara detail_transaksi dan detail_pemesanan
SET @sql := IF(@ada = 1,
  'SET @beda_isi := (
     SELECT COUNT(*) FROM `transaksi` t
     WHERE EXISTS (SELECT 1 FROM `detail_transaksi` x WHERE x.transaksi_id = t.id)
       AND (
         (SELECT COALESCE(SUM(x.jumlah), 0)   FROM `detail_transaksi` x WHERE x.transaksi_id = t.id)
           <> (SELECT COALESCE(SUM(d.jumlah), 0)   FROM `detail_pemesanan` d WHERE d.pemesanan_id = t.pemesanan_id)
         OR
         (SELECT COALESCE(SUM(x.subtotal), 0) FROM `detail_transaksi` x WHERE x.transaksi_id = t.id)
           <> (SELECT COALESCE(SUM(d.subtotal), 0) FROM `detail_pemesanan` d WHERE d.pemesanan_id = t.pemesanan_id)
       )
   )',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Baris detail_transaksi yatim: transaksinya tak ada, atau transaksinya tak punya pemesanan
SET @sql := IF(@ada = 1,
  'SET @yatim := (
     SELECT COUNT(*) FROM `detail_transaksi` x
     LEFT JOIN `transaksi` t ON t.id = x.transaksi_id
     WHERE t.id IS NULL OR t.pemesanan_id IS NULL
   )',
  'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql := CASE
  WHEN @ada = 0 AND @lama = 1 THEN 'SELECT ''sudah dilepas sebelumnya, tidak ada yang diubah'' AS info'
  WHEN @ada = 0                THEN 'SELECT ''tabel detail_transaksi tidak ditemukan, tidak ada yang diubah'' AS info'
  WHEN @lama = 1               THEN 'SELECT ''DIBATALKAN: detail_transaksi_lama sudah ada, periksa manual'' AS info'
  WHEN @beda_isi > 0 OR @yatim > 0 THEN 'SELECT ''DIBATALKAN: ada transaksi lama yang isinya berbeda atau baris yatim, lihat angka beda_isi dan yatim di hasil berikutnya'' AS info'
  ELSE 'RENAME TABLE `detail_transaksi` TO `detail_transaksi_lama`'
END;

PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Periksa: beda_isi dan yatim harus 0. Setelah berhasil, hanya detail_transaksi_lama yang tampil.
SELECT @beda_isi AS beda_isi, @yatim AS yatim;
SHOW TABLES LIKE 'detail_transaksi%';

-- Setelah beberapa hari aman dan Anda yakin, tabel lama boleh dihapus permanen (tidak bisa dibatalkan):
-- DROP TABLE `detail_transaksi_lama`;
