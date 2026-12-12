<?php
// process/autentifikasi/reset_password_process.php
// Lupa sandi langkah 3 (AJAX): simpan sandi baru setelah kode OTP dibenarkan.
// Logika ada di App\Controllers\Autentifikasi\AuthController::aturSandiBaru.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Autentifikasi\AuthController($pdo))->aturSandiBaru();
