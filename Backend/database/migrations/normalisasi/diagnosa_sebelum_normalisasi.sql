-- ====================================================================================================
-- Diagnosa SEBELUM migrasi normalisasi 02-12-2026 (jalankan pada skema lama 28-11-2026; hanya membaca, tidak mengubah apa pun).
-- Setiap baris = satu pemeriksaan. Kolom "jumlah" 0 = aman. Isi kolom "akibat" menjelaskan apa yang terjadi pada migrasi bila angkanya > 0.
-- Bila sebagian tabel sudah berganti nama (migrasi pernah berjalan sebagian), pemeriksaan pada tabel lama akan galat: itu wajar; lewati.
-- ====================================================================================================

SELECT 'transaksi tanpa pemesanan_id' AS pemeriksaan, (SELECT COUNT(*) FROM transaksi WHERE pemesanan_id IS NULL) AS jumlah, 'migrasi BERHENTI di transaksi.pemesanan_id NOT NULL; hubungkan ke pesanan atau pindahkan dulu' AS akibat
UNION ALL
SELECT 'transaksi dengan toko berbeda dari pesanannya' AS pemeriksaan, (SELECT COUNT(*) FROM transaksi t JOIN pemesanan p ON p.id = t.pemesanan_id WHERE p.toko_id <> t.toko_id) AS jumlah, 'toko transaksi kini = toko pesanan' AS akibat
UNION ALL
SELECT 'mutasi_kas dengan toko berbeda dari akunnya' AS pemeriksaan, (SELECT COUNT(*) FROM mutasi_kas m JOIN akun_pembayaran a ON a.id = m.akun_pembayaran_id WHERE a.toko_id <> m.toko_id) AS jumlah, 'toko mutasi kini = toko akun' AS akibat
UNION ALL
SELECT 'ulasan pelanggan tanpa pesanan (bisa diturunkan dari transaksi)' AS pemeriksaan, (SELECT COUNT(*) FROM feedback_pelanggan_usaha f LEFT JOIN transaksi t ON t.id = f.transaksi_id WHERE f.pemesanan_id IS NULL AND t.pemesanan_id IS NULL) AS jumlah, 'diarsipkan ke ulasan_pelanggan_lama' AS akibat
UNION ALL
SELECT 'ulasan ganda untuk satu pesanan' AS pemeriksaan, (SELECT COUNT(*) FROM (SELECT pemesanan_id FROM feedback_pelanggan_usaha WHERE pemesanan_id IS NOT NULL GROUP BY pemesanan_id HAVING COUNT(*) > 1) x) AS jumlah, 'yang lebih lama diarsipkan' AS akibat
UNION ALL
SELECT 'karyawan / owner cabang tanpa toko' AS pemeriksaan, (SELECT COUNT(*) FROM users WHERE role IN ('karyawan','owner_cabang') AND toko_id IS NULL) AS jumlah, 'CHECK pengguna.toko_id dilewati' AS akibat
UNION ALL
SELECT 'pengguna tanpa perusahaan_id (akan masuk perusahaan internal / perusahaan tokonya)' AS pemeriksaan, (SELECT COUNT(*) FROM users WHERE perusahaan_id IS NULL) AS jumlah, 'diberi perusahaan; periksa hasilnya' AS akibat
UNION ALL
SELECT 'resep yang tidak tepat satu target' AS pemeriksaan, (SELECT COUNT(*) FROM resep WHERE (produk_id IS NULL) = (bahan_baku_id IS NULL)) AS jumlah, 'CHECK resep dilewati' AS akibat
UNION ALL
SELECT 'konversi pemakaian resep tanpa aturan konversi' AS pemeriksaan, (SELECT COUNT(*) FROM resep_konversi_pemakaian WHERE bahan_baku_konversi_id IS NULL) AS jumlah, 'diturunkan dari satuan_konversi bila bisa; sisanya dihapus' AS akibat
UNION ALL
SELECT 'detail pesanan tanpa nama_produk' AS pemeriksaan, (SELECT COUNT(*) FROM detail_pemesanan WHERE nama_produk IS NULL) AS jumlah, 'diisi dari produk (atau ''(produk dihapus)'')' AS akibat
UNION ALL
SELECT 'baris riwayat_stok milik PRODUK' AS pemeriksaan, (SELECT COUNT(*) FROM riwayat_stok WHERE bahan_baku_id IS NULL) AS jumlah, 'dipindah ke riwayat_stok_produk_lama' AS akibat
UNION ALL
SELECT 'baris pembayaran di tabel tagihan (induk_id terisi)' AS pemeriksaan, (SELECT COUNT(*) FROM tagihan WHERE induk_id IS NOT NULL) AS jumlah, 'dipindah ke pelunasan_tagihan' AS akibat
UNION ALL
SELECT 'pembayaran tagihan TANPA akun (tidak punya mutasi kas)' AS pemeriksaan, (SELECT COUNT(*) FROM tagihan WHERE induk_id IS NOT NULL AND akun_pembayaran_id IS NULL) AS jumlah, 'tetap menjadi pelunasan tanpa mutasi (aturan baru: tiap pelunasan lewat akun)' AS akibat
UNION ALL
SELECT 'mutasi_kas.tagihan_id yang bukan tagihan induk' AS pemeriksaan, (SELECT COUNT(*) FROM mutasi_kas m JOIN tagihan t ON t.id = m.tagihan_id WHERE t.induk_id IS NOT NULL) AS jumlah, 'tidak terpetakan otomatis' AS akibat
UNION ALL
SELECT 'tagihan admin (tagihan_admin)' AS pemeriksaan, (SELECT COUNT(*) FROM tagihan_admin) AS jumlah, 'digabung ke tagihan' AS akibat
UNION ALL
SELECT 'fitur (akses_halaman) nonaktif' AS pemeriksaan, (SELECT COUNT(*) FROM akses_halaman WHERE aktif = 0) AS jumlah, 'dihapus beserta hak aksesnya' AS akibat
UNION ALL
SELECT 'produk dengan barang_jadi_id yatim (bukan bahan baku)' AS pemeriksaan, (SELECT COUNT(*) FROM produk p LEFT JOIN bahan_baku b ON b.id = p.barang_jadi_id WHERE p.barang_jadi_id IS NOT NULL AND b.id IS NULL) AS jumlah, 'kunci asing produk.bahan_baku_id dilewati di migrasi lanjutan' AS akibat;
