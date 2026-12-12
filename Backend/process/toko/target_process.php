<?php
// process/toko/target_process.php
// Pintu masuk target penjualan: simpan / hapus (formulir biasa) dan opsi / daftar (JSON). Logikanya ada di
// App\Controllers\Toko\TargetController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Toko\TargetController($pdo))->tangani();
