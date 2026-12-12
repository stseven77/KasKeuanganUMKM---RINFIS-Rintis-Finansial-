<?php
// process/admin/tagihan_admin_process.php
// Pintu masuk AJAX halaman Tagihan Admin (hutang, piutang, biaya, langganan paket). Seluruh logikanya ada di App\Controllers\Admin\TagihanAdminController.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Admin\TagihanAdminController($pdo))->tangani();
