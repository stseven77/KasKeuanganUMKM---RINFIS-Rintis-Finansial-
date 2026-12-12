<?php
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\ProdukInventaris\ImporInventarisController($pdo))->tangani();
