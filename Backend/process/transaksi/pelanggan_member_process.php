<?php
// process/transaksi/pelanggan_member_process.php
// Pintu masuk JSON halaman. Logikanya ada di App\Controllers\Toko\DaftarPelangganController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Toko\DaftarPelangganController($pdo))->tangani();
