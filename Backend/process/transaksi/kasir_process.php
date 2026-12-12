<?php
// process/transaksi/kasir_process.php
// Pintu masuk JSON halaman Kasir. Logikanya ada di App\Controllers\Transaksi\KasirController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Transaksi\KasirController($pdo))->tangani();
