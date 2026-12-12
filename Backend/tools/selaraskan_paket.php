<?php
// tools/selaraskan_paket.php
//
// Jalankan SEKALI lewat terminal setelah migrasi_penurunan_paket_05-12-2026.sql, untuk perusahaan yang SUDAH berada di paket
// rendah sebelum fitur penurunan paket ada (toko berlebih dikunci, staf yang tidak didukung dinonaktifkan; tanpa hapus data):
//
//     php tools/selaraskan_paket.php            -> semua perusahaan (langsung diterapkan, bukan simulasi)
//     php tools/selaraskan_paket.php 12         -> hanya perusahaan dengan id 12
//
// Aman diulang. Setelah ini, setiap ubah paket dari halaman admin menjalankan penyelarasan yang sama otomatis.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require_once $root . '/config/koneksi.php';
require_once $root . '/app/autoload.php';

$layanan = new \App\Services\Akses\PenurunanPaketService($pdo);
$id = isset($argv[1]) ? (int)$argv[1] : 0;
$hasil = $id > 0 ? [$id => $layanan->selaraskan($id)] : $layanan->selaraskanSemua();

foreach ($hasil as $perusahaanId => $r) {
    if (array_sum($r) === 0) {
        continue;
    }

    echo 'perusahaan #' . $perusahaanId . ': toko dikunci ' . $r['toko_terkunci'] . ', toko dibuka ' . $r['toko_dibuka']
        . ', staf dinonaktifkan ' . $r['staf_dinonaktifkan'] . ', staf diaktifkan ' . $r['staf_diaktifkan'] . PHP_EOL;
}

echo 'Selesai: ' . count($hasil) . ' perusahaan diperiksa.' . PHP_EOL;
