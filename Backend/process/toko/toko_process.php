<?php
// process/toko/toko_process.php
// Pintu masuk form tambah / edit toko di modal header. Logikanya ada di App\Controllers\Toko\TokoController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Toko\TokoController($pdo))->tangani();
