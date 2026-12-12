<?php
// process/staf/staf_process.php
// Pintu masuk AJAX halaman Staf (tambah / ubah akun staf). Logikanya ada di App\Controllers\Staf\StafController.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Staf\StafController($pdo))->tangani();
