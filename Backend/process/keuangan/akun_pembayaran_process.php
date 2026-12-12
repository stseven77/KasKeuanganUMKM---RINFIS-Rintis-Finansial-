<?php
// process/keuangan/akun_pembayaran_process.php
// Pintu masuk form halaman Akun Pembayaran. Logikanya ada di App\Controllers\Keuangan\AkunPembayaranController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Keuangan\AkunPembayaranController($pdo))->tangani();
