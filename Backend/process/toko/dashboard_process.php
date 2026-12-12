<?php
// process/toko/dashboard_process.php
// Data grafik dashboard toko (JSON, hanya membaca). Logikanya ada di App\Controllers\Toko\DashboardController.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Toko\DashboardController($pdo))->tangani();
