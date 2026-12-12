<?php
// process/laporan/laporan_process.php
// Unduh laporan toko (PDF / Excel). Hanya membaca. Logikanya ada di App\Controllers\Laporan\LaporanController.
// Keluaran apa pun sebelum berkas dikirim akan merusak PDF / XLSX, jadi galat tidak ditampilkan dan buffer dibuang.
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Laporan\LaporanController($pdo))->tangani();
