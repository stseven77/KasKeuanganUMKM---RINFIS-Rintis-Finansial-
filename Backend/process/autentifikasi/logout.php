<?php
// process/autentifikasi/logout.php
// Pintu masuk logout. Tidak memuat koneksi database; logikanya ada di App\Controllers\Autentifikasi\AuthController.
require_once __DIR__ . '/../../app/autoload.php';

\App\Controllers\Autentifikasi\AuthController::keluar();
