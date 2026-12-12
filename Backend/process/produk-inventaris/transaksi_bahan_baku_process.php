<?php
// process/produk-inventaris/transaksi_bahan_baku_process.php
// Pintu masuk JSON halaman Transaksi Bahan Baku. Logikanya ada di App\Controllers\ProdukInventaris\TransaksiBahanBakuController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\ProdukInventaris\TransaksiBahanBakuController($pdo))->tangani();
