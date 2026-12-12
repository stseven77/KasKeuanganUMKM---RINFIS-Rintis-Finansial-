<?php
// process/bantuan/rifa_process.php
// Pintu masuk JSON asisten RIFA (halaman Bantuan). Logikanya ada di App\Controllers\Bantuan\RifaController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Bantuan\RifaController($pdo))->tangani();
