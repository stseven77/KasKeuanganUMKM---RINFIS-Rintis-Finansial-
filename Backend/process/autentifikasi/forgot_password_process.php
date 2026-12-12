<?php
// process/autentifikasi/forgot_password_process.php
// Lupa sandi (AJAX). Tanpa aksi = minta kode baru; aksi=ulang = kirim ulang kode tahap yang berjalan.
// Logika ada di App\Controllers\Autentifikasi\AuthController::lupaSandi / lupaSandiUlang.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

$controller = new \App\Controllers\Autentifikasi\AuthController($pdo);

if (($_POST['aksi'] ?? '') === 'ulang') {
    $controller->lupaSandiUlang();
} else {
    $controller->lupaSandi();
}
