<?php
// process/perusahaan/perusahaan_process.php
// Pintu masuk data perusahaan (modal "isi data perusahaan" saat login dan halaman Perusahaan).
// Logikanya ada di App\Controllers\Perusahaan\PerusahaanController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Perusahaan\PerusahaanController($pdo))->tangani();
