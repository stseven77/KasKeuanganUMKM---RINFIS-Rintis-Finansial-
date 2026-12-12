<?php
// process/autentifikasi/setup_process.php
// Pintu masuk setup toko pertama (AJAX). Seluruh logikanya ada di App\Controllers\Autentifikasi\AuthController.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Autentifikasi\AuthController($pdo))->setupToko();
