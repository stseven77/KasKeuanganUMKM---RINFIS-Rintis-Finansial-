-- Migrasi 23-11-2026: pesanan BERHUTANG yang piutangnya sudah LUNAS dianggap transaksi SELESAI (dibayar).
-- Pilih dulu database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL). AMAN DIULANG.
--
-- Latar belakang: sebelum 23-11-2026, saat piutang pesanan Kasir dilunasi di halaman Tagihan, pesanannya TIDAK pernah
-- mendapat baris `transaksi`; akibatnya pesanan itu tetap dianggap "belum dibayar" (tidak masuk Riwayat Transaksi,
-- omzet, target, dan tidak bisa diberi rating). Kode baru membuat baris transaksinya otomatis saat piutang lunas.
-- Berkas ini MENYUSULKAN baris itu untuk piutang yang sudah terlanjur lunas (data uji / lama). Tidak ada mutasi kas yang
-- dibuat: uangnya sudah tercatat saat tiap cicilan diterima (mutasi_kas.tagihan_id), jadi saldo tidak berubah.
--
-- Aturan baris yang disusulkan: piutang induk (induk_id IS NULL) berstatus 'lunas' yang menunjuk pesanan (pemesanan_id)
-- yang TIDAK dibatalkan dan BELUM punya transaksi. Akun = akun dari cicilan terakhir yang memakai akun; bila semua
-- cicilan tanpa akun, akun utama toko, lalu akun terkecil toko; bila toko tidak punya akun, baris itu dilewati.
-- Tanggal transaksi = tanggal cicilan terakhir (bukan tanggal pesanan), supaya omzet masuk pada hari uangnya diterima.

INSERT INTO `transaksi` (`toko_id`, `pemesanan_id`, `akun_pembayaran_id`, `nomor_invoice`, `total_belanja`, `jumlah_bayar`, `kembalian`, `tanggal_transaksi`)
SELECT
    tg.`toko_id`,
    tg.`pemesanan_id`,
    COALESCE(
        (SELECT c.`akun_pembayaran_id` FROM `tagihan` c
          WHERE c.`induk_id` = tg.`id` AND c.`jenis_bayar` = 'bayar' AND c.`akun_pembayaran_id` IS NOT NULL
          ORDER BY c.`id` DESC LIMIT 1),
        (SELECT a.`id` FROM `akun_pembayaran` a WHERE a.`toko_id` = tg.`toko_id` AND a.`utama` = 'iya' ORDER BY a.`id` ASC LIMIT 1),
        (SELECT MIN(a2.`id`) FROM `akun_pembayaran` a2 WHERE a2.`toko_id` = tg.`toko_id`)
    ) AS akun_id,
    CONCAT('INV-', DATE_FORMAT(
        COALESCE((SELECT MAX(c2.`tanggal_bayar`) FROM `tagihan` c2 WHERE c2.`induk_id` = tg.`id` AND c2.`jenis_bayar` = 'bayar'), CURDATE()),
        '%Y%m%d'), '-', LPAD(tg.`pemesanan_id`, 6, '0')) AS nomor_invoice,
    tg.`total_nominal`,
    tg.`total_nominal`,
    0,
    COALESCE(
        (SELECT TIMESTAMP(MAX(c3.`tanggal_bayar`), '12:00:00') FROM `tagihan` c3 WHERE c3.`induk_id` = tg.`id` AND c3.`jenis_bayar` = 'bayar'),
        NOW())
FROM `tagihan` tg
JOIN `pemesanan` p ON p.`id` = tg.`pemesanan_id`
WHERE tg.`induk_id` IS NULL
  AND tg.`jenis` = 'piutang'
  AND tg.`status` = 'lunas'
  AND tg.`pemesanan_id` IS NOT NULL
  AND p.`status_pesanan` <> 'batal'
  AND NOT EXISTS (SELECT 1 FROM `transaksi` t WHERE t.`pemesanan_id` = tg.`pemesanan_id`)
  AND COALESCE(
        (SELECT c.`akun_pembayaran_id` FROM `tagihan` c
          WHERE c.`induk_id` = tg.`id` AND c.`jenis_bayar` = 'bayar' AND c.`akun_pembayaran_id` IS NOT NULL
          ORDER BY c.`id` DESC LIMIT 1),
        (SELECT a.`id` FROM `akun_pembayaran` a WHERE a.`toko_id` = tg.`toko_id` AND a.`utama` = 'iya' ORDER BY a.`id` ASC LIMIT 1),
        (SELECT MIN(a2.`id`) FROM `akun_pembayaran` a2 WHERE a2.`toko_id` = tg.`toko_id`)
      ) IS NOT NULL;

-- Jejak di riwayat pesanan (sekali per pesanan)
INSERT INTO `riwayat_pemesanan` (`toko_id`, `pemesanan_id`, `aksi`, `status_lama`, `status_baru`, `keterangan`)
SELECT p.`toko_id`, p.`id`, 'piutang_lunas', p.`status_pesanan`, p.`status_pesanan`, 'Piutang lunas, transaksi dicatat selesai (disusulkan migrasi 23-11-2026)'
FROM `pemesanan` p
JOIN `transaksi` t ON t.`pemesanan_id` = p.`id`
JOIN `tagihan` tg ON tg.`pemesanan_id` = p.`id` AND tg.`jenis` = 'piutang' AND tg.`induk_id` IS NULL AND tg.`status` = 'lunas'
WHERE NOT EXISTS (SELECT 1 FROM `riwayat_pemesanan` r WHERE r.`pemesanan_id` = p.`id` AND r.`aksi` IN ('piutang_lunas', 'dibayar'));

-- PERIKSA
-- a) Piutang lunas yang pesanannya masih tanpa transaksi: HARUS 0 baris (selain toko tanpa akun pembayaran)
SELECT tg.id, tg.nama_tagihan, tg.toko_id FROM `tagihan` tg
JOIN `pemesanan` p ON p.id = tg.pemesanan_id
WHERE tg.induk_id IS NULL AND tg.jenis = 'piutang' AND tg.status = 'lunas' AND p.status_pesanan <> 'batal'
  AND NOT EXISTS (SELECT 1 FROM `transaksi` t WHERE t.pemesanan_id = tg.pemesanan_id);
-- b) Transaksi yang baru disusulkan (nomor invoice INV-...): tanggalnya = tanggal cicilan terakhir
SELECT t.id, t.toko_id, t.pemesanan_id, t.nomor_invoice, t.total_belanja, t.tanggal_transaksi
FROM `transaksi` t JOIN `tagihan` tg ON tg.pemesanan_id = t.pemesanan_id AND tg.jenis = 'piutang' AND tg.induk_id IS NULL
ORDER BY t.id DESC LIMIT 20;
