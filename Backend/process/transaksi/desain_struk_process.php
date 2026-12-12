<?php
// process/transaksi/desain_struk_process.php
// Pintu masuk JSON halaman Desain Struk. Logikanya ada di App\Controllers\Transaksi\DesainStrukController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Transaksi\DesainStrukController($pdo))->tangani();
