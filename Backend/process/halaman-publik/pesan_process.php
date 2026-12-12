<?php
// process/halaman-publik/pesan_process.php
// Pintu masuk JSON halaman pelanggan (tanpa login). Logikanya ada di App\Controllers\HalamanPublik\PesananPublikController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\HalamanPublik\PesananPublikController($pdo))->tangani();
