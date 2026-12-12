<?php
// process/transaksi/riwayat_process.php
// Pintu masuk JSON halaman Riwayat Transaksi. Logikanya ada di App\Controllers\Transaksi\RiwayatTransaksiController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Transaksi\RiwayatTransaksiController($pdo))->tangani();
