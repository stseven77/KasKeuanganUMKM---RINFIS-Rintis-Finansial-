-- Pilih dulu database yang dipakai aplikasi di phpMyAdmin, lalu jalankan:
ALTER TABLE `akun_pembayaran`
  ADD COLUMN `foto_qris` VARCHAR(255) NULL DEFAULT NULL AFTER `utama`;

-- Periksa: harus muncul 1 baris dengan Field = foto_qris
SHOW COLUMNS FROM `akun_pembayaran` LIKE 'foto_qris';