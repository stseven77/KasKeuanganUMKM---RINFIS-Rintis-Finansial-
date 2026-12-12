<?php
// process/admin/mutasi_kas_admin_process.php
// Pintu masuk AJAX halaman Mutasi Kas Admin. Seluruh logikanya ada di App\Controllers\Admin\MutasiKasAdminController.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Admin\MutasiKasAdminController($pdo))->tangani();
