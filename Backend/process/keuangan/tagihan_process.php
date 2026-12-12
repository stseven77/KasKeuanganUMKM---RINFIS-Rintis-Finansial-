<?php
// process/keuangan/tagihan_process.php
// Pintu masuk JSON halaman Tagihan (hutang, piutang, biaya). Logikanya ada di App\Controllers\Keuangan\TagihanController.
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

(new \App\Controllers\Keuangan\TagihanController($pdo))->tangani();
