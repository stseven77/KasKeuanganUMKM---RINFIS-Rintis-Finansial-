<?php
// process/transaksi/antrian_pesanan_process.php
// Pintu masuk JSON halaman. Logikanya ada di App\Controllers\Transaksi\DaftarAntrianController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Transaksi\DaftarAntrianController($pdo))->tangani();
