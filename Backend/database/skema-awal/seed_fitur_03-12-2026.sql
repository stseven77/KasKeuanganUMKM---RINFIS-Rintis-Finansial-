-- Isi katalog fitur (hak akses per halaman) untuk DATABASE BARU: sama dengan HalamanService::KATALOG per 03-12-2026.
-- path_berkas = kunci halaman (nama berkas, atau 'multicabang/<berkas>'). Aman diulang (INSERT IGNORE pada path_berkas unik).
-- Database hasil migrasi sudah punya baris-barisnya; berkas ini tidak perlu dijalankan di sana.

INSERT IGNORE INTO `fitur` (`nama_fitur`, `path_berkas`, `kategori`) VALUES
  ('Dashboard Multi Cabang', 'multicabang/dashboard.php', 'Multi Cabang'),
  ('Multi Cabang (Daftar & Kelola Cabang)', 'multicabang.php', 'Multi Cabang'),
  ('Staf Semua Cabang', 'multicabang/staf.php', 'Multi Cabang'),
  ('Feedback Semua Cabang', 'multicabang/feedback.php', 'Multi Cabang'),
  ('Perusahaan & Target Pusat', 'multicabang/perusahaan.php', 'Multi Cabang'),
  ('Produk & Inventaris Cabang', 'multicabang/produk.php', 'Multi Cabang'),
  ('Akun Pembayaran Cabang', 'multicabang/akun_pembayaran.php', 'Multi Cabang'),
  ('Diskon Cabang', 'multicabang/diskon.php', 'Multi Cabang'),
  ('Desain Struk Cabang', 'multicabang/desain_struk.php', 'Multi Cabang'),
  ('Dashboard', 'dashboard.php', 'Dashboard'),
  ('Manajemen Staf', 'staf.php', 'Operasional'),
  ('Feedback Pelanggan', 'feedback.php', 'Operasional'),
  ('Pengaturan Toko & Target', 'toko.php', 'Operasional'),
  ('Produk', 'produk.php', 'Produk & Inventaris'),
  ('Kategori Produk', 'kategori_produk.php', 'Produk & Inventaris'),
  ('Bahan Baku', 'bahan_baku.php', 'Produk & Inventaris'),
  ('Resep Produk', 'resep_produk.php', 'Produk & Inventaris'),
  ('Riwayat Stok', 'riwayat_stok.php', 'Produk & Inventaris'),
  ('Konversi Satuan', 'konversi_bahan.php', 'Produk & Inventaris'),
  ('Kasir (POS)', 'kasir.php', 'Transaksi'),
  ('Riwayat Transaksi', 'riwayat_transaksi.php', 'Transaksi'),
  ('QR Order', 'qr_order.php', 'Transaksi'),
  ('Daftar Pesanan', 'daftar_pesanan.php', 'Transaksi'),
  ('Diskon & Promo', 'diskon.php', 'Transaksi'),
  ('Desain Struk', 'desain_struk.php', 'Transaksi'),
  ('Akun Pembayaran', 'akun_pembayaran.php', 'Keuangan'),
  ('Mutasi Kas', 'mutasi_kas.php', 'Keuangan'),
  ('Tagihan (Hutang, Piutang, Biaya)', 'tagihan.php', 'Keuangan');
