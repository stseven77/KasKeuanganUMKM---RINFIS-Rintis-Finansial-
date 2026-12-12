<?php
// process/admin/admin_process.php
// Pintu masuk AJAX area admin (PIN, ubah paket, uji sebagai owner / kembali ke admin).
// Seluruh logikanya ada di App\Controllers\Admin\AdminController.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Admin\AdminController($pdo))->tangani();
