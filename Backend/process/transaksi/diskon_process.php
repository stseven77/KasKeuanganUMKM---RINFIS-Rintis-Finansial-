<?php
// process/transaksi/diskon_process.php
// Pintu masuk JSON halaman Diskon & Promo. Logikanya ada di App\Controllers\Transaksi\DiskonController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Transaksi\DiskonController($pdo))->tangani();
