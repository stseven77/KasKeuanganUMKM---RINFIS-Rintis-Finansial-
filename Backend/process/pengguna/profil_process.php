<?php
// process/pengguna/profil_process.php
// Pintu masuk AJAX halaman Profil (simpan profil, kirim OTP, ganti sandi). Logikanya ada di
// App\Controllers\Pengguna\ProfilController.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

ob_end_clean();

(new \App\Controllers\Pengguna\ProfilController($pdo))->tangani();
