-- Migrasi 15-11-2026: kode OTP lupa sandi (tabel otp_tokens).
-- SQL biasa: tanpa PREPARE, prosedur, fungsi, atau view. Tidak mengubah baris users / toko / transaksi.
-- Pilih database aplikasi di phpMyAdmin, lalu jalankan SELURUH berkas ini (tab SQL).
--
-- JALANKAN SEBELUM mengunggah kode 15-11-2026.
-- Berkas ini dijalankan SEKALI. Langkah 1 dan 2 aman diulang. Langkah 3 hanya sekali: bila gagal
-- dengan "Duplicate column name 'percobaan'", berarti sudah pernah berhasil; lewati saja.
--
-- Isi:
--   1. otp_code VARCHAR(10) -> VARCHAR(255). Kode disimpan sebagai HASH (password_hash, 60 karakter).
--   2. Kode aktif lama yang masih teks biasa (kurang dari 20 karakter) dinonaktifkan.
--   3. Kolom percobaan: hitungan salah input. Pada percobaan ke-5 kode dikunci.

-- Langkah 1
ALTER TABLE `otp_tokens` MODIFY `otp_code` VARCHAR(255) NOT NULL;

-- Langkah 2
UPDATE `otp_tokens` SET `status` = 'kadaluarsa'
WHERE `status` = 'aktif' AND CHAR_LENGTH(`otp_code`) < 20;

-- Langkah 3 (sekali saja)
ALTER TABLE `otp_tokens` ADD COLUMN `percobaan` TINYINT(4) NOT NULL DEFAULT 0;

-- Pemeriksaan: harus ada otp_code varchar(255) dan percobaan tinyint(4) NOT NULL DEFAULT 0
SHOW COLUMNS FROM `otp_tokens`;
