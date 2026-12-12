<?php
// process/autentifikasi/verify_otp_process.php
// Konfirmasi kode OTP lupa sandi (AJAX). Logika ada di AuthController::verifikasiOtp.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Autentifikasi\AuthController($pdo))->verifikasiOtp();
