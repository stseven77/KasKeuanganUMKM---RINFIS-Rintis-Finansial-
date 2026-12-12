<?php
// process/transaksi/pesanan_process.php
// Pintu masuk JSON halaman Daftar Pesanan (dapur). Logikanya ada di App\Controllers\Transaksi\PesananController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Transaksi\PesananController($pdo))->tangani();
