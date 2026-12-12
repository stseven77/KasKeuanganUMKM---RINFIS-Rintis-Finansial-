-- Migrasi 18-11-2026: melengkapi tabel feedback_website untuk halaman Feedback Website
-- (pages/halaman-owner/feedback.php = form pengguna; pages/halaman-admin/feedback_admin.php = kotak masuk admin).
-- HANYA MENAMBAH KOLOM + INDEKS. Tidak membuat tabel baru, tidak mengubah / menghapus kolom atau baris yang ada.
-- SQL biasa: tanpa PREPARE, prosedur, fungsi, atau view.
-- Pilih database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL).
--
-- JALANKAN SEBELUM mengunggah kode 18-11-2026 (tanpa ini halaman Feedback menampilkan peringatan dan tidak bisa mengirim).
-- Berkas ini dijalankan SEKALI. Bila satu langkah gagal dengan "Duplicate column name '...'" atau "Duplicate key name '...'",
-- langkah itu sudah pernah berhasil: lewati saja dan lanjutkan ke langkah berikutnya.
--
-- Tabel feedback_website sebelumnya: id, users_id, bintang, komentar, created_at.
-- Desain feedback.html punya satu isian yang belum punya kolom: "Kategori Masukan". Dua kolom lain (status, ditinjau_pada)
-- ditambahkan supaya admin bisa menandai masukan yang sudah dibaca / selesai dikerjakan.
--
-- Isi:
--   1. kategori       jenis masukan dari pengguna. Nilai 'pujian' = apresiasi; selain itu = perlu diperbaiki / ditindaklanjuti.
--                     Dua nilai pertama berasal dari opsi desain ("Saran Fitur Baru", "Laporan Bug / Kendala Teknis",
--                     "Performa & Kecepatan Sistem", "Lainnya"); 'pujian' ditambahkan agar admin bisa memisahkan pujian.
--   2. status         tindak lanjut admin: baru -> dibaca -> selesai.
--   3. ditinjau_pada  waktu admin terakhir mengubah status (NULL selama masih 'baru').
--   4. indeks         untuk filter kotak masuk admin (status + kategori).

-- Langkah 1
ALTER TABLE `feedback_website`
  ADD COLUMN `kategori` ENUM('saran_fitur','laporan_bug','performa','pujian','lainnya') NOT NULL DEFAULT 'lainnya' AFTER `users_id`;

-- Langkah 2
ALTER TABLE `feedback_website`
  ADD COLUMN `status` ENUM('baru','dibaca','selesai') NOT NULL DEFAULT 'baru' AFTER `komentar`;

-- Langkah 3
ALTER TABLE `feedback_website`
  ADD COLUMN `ditinjau_pada` TIMESTAMP NULL DEFAULT NULL AFTER `status`;

-- Langkah 4
ALTER TABLE `feedback_website`
  ADD KEY `idx_fw_status_kategori` (`status`, `kategori`);

-- Pemeriksaan: harus ada kolom kategori (enum), status (enum), ditinjau_pada (timestamp NULL)
SHOW COLUMNS FROM `feedback_website`;
