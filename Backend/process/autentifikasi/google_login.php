<?php
// process/autentifikasi/google_login.php
// Pintu masuk "Masuk dengan Google". Logikanya ada di App\Controllers\Autentifikasi\GoogleLoginController.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Autentifikasi\GoogleLoginController())->arahkan();
