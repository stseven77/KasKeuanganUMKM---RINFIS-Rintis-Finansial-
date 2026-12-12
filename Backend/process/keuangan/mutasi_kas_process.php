<?php
// process/keuangan/mutasi_kas_process.php
// Pintu masuk JSON halaman Mutasi Kas. Logikanya ada di App\Controllers\Keuangan\MutasiKasController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Keuangan\MutasiKasController($pdo))->tangani();
