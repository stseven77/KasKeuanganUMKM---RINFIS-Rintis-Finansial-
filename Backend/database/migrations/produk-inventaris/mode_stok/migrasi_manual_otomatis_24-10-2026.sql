-- =====================================================================
-- MIGRASI 24-10-2026: Catat Manual vs Otomatisasi (aturan relasi / FK)
-- Prasyarat: migrasi_mode_stok_19-10-2026.sql sudah dijalankan.
-- AMAN DIJALANKAN BERULANG. Tidak menghapus data; hanya menyelaraskan kolom mode_stok.
--
-- Aturan baru:
--   CATAT MANUAL  -> tidak terhubung ke apa pun: tanpa barang jadi, tanpa setengah jadi, tanpa resep.
--                    Stoknya angka yang dicatat sendiri (produk.stok / bahan_baku.stok).
--   OTOMATISASI   -> terhubung: barang jadi, setengah jadi, atau resep.
-- =====================================================================

-- 0. PRATINJAU: baris yang akan berubah (jalankan dulu bila ingin memeriksa)
SELECT 'produk otomatis tanpa relasi -> manual' AS jenis, COUNT(*) AS jumlah
FROM produk p
WHERE p.mode_stok = 'otomatis' AND p.barang_jadi_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM resep_produk rp WHERE rp.produk_id = p.id)
UNION ALL
SELECT 'produk manual yang masih punya relasi -> otomatis', COUNT(*)
FROM produk p
WHERE p.mode_stok = 'catat_sendiri'
  AND (p.barang_jadi_id IS NOT NULL OR EXISTS (SELECT 1 FROM resep_produk rp WHERE rp.produk_id = p.id))
UNION ALL
SELECT 'setengah jadi manual yang masih punya resep -> otomatis', COUNT(*)
FROM resep_setengah_jadi r
WHERE r.mode_stok = 'catat_sendiri'
  AND EXISTS (SELECT 1 FROM resep_setengah_jadi_item i WHERE i.resep_setengah_jadi_id = r.id);

-- 1. Produk otomatis yang tidak terhubung ke apa pun sebenarnya berstok manual
--    (stok produk = angka di produk.stok), jadi ditandai manual. Perilaku stoknya tidak berubah.
UPDATE produk p
SET p.mode_stok = 'catat_sendiri'
WHERE p.mode_stok = 'otomatis'
  AND p.barang_jadi_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM resep_produk rp WHERE rp.produk_id = p.id);

-- 2. Produk manual yang masih punya barang jadi / resep (kombinasi lama, sudah tidak ada di form)
--    dijadikan otomatis agar relasinya tetap dipakai. Stok produk lalu dihitung dari bahan.
UPDATE produk p
SET p.mode_stok = 'otomatis'
WHERE p.mode_stok = 'catat_sendiri'
  AND (p.barang_jadi_id IS NOT NULL
       OR EXISTS (SELECT 1 FROM resep_produk rp WHERE rp.produk_id = p.id));

-- 3. Setengah jadi manual yang masih punya resep (kombinasi lama) dijadikan otomatis.
UPDATE resep_setengah_jadi r
SET r.mode_stok = 'otomatis'
WHERE r.mode_stok = 'catat_sendiri'
  AND EXISTS (SELECT 1 FROM resep_setengah_jadi_item i WHERE i.resep_setengah_jadi_id = r.id);

-- 4. PERIKSA: semua angka harus 0
SELECT 'produk manual dengan relasi' AS pelanggaran, COUNT(*) AS jumlah
FROM produk p
WHERE p.mode_stok = 'catat_sendiri'
  AND (p.barang_jadi_id IS NOT NULL OR EXISTS (SELECT 1 FROM resep_produk rp WHERE rp.produk_id = p.id))
UNION ALL
SELECT 'setengah jadi manual dengan resep', COUNT(*)
FROM resep_setengah_jadi r
WHERE r.mode_stok = 'catat_sendiri'
  AND EXISTS (SELECT 1 FROM resep_setengah_jadi_item i WHERE i.resep_setengah_jadi_id = r.id);
