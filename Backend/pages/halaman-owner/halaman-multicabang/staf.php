<?php
// pages/halaman-owner/halaman-multicabang/staf.php
//
// Manajemen staf SEMUA CABANG: owner utama melihat seluruh penjaga pusat, owner cabang, dan karyawan di semua tokonya,
// menyaring per cabang / peran / status, membuat akun baru dengan memilih cabangnya (penjaga pusat tanpa cabang: melayani
// semua cabang; hanya owner yang boleh membuatnya), dan memindahkan staf antar cabang.
// Versi satu toko (hanya staf toko yang sedang dibuka) ada di pages/halaman-owner/halaman-toko/operasional/staf.php.
// Tampilan + skrip ada di include/bersama/staf_panel.php; tambah / ubah diproses process/staf/staf_process.php.
require_once __DIR__ . '/../../../include/halaman-owner/header.php';

$daftar_staf = [];
$daftar_toko = [];
$galat_staf = null;

if ($skema_pesan === null) {
    try {
        $daftar_toko = (new \App\Repositories\Toko\TokoRepository($pdo))->milikPerusahaan((int)$perusahaan_id);
        $daftar_staf = (new \App\Services\Staf\StafService($pdo))->daftar($user_data);
    } catch (\Throwable $e) {
        error_log('multicabang/staf: ' . $e->getMessage());
        $galat_staf = 'Daftar staf gagal dimuat. Coba muat ulang halaman.';
    }
}

$staf_cfg = [
    // Peran yang boleh dikelola pelaku: owner -> semua; penjaga pusat (26-11-2026) -> owner cabang + karyawan.
    // Paket Bisnis (dan di bawahnya) tidak dapat menambah penjaga pusat: opsinya dibuang (Enterprise / Custom saja).
    'peran_opsi' => array_intersect_key(
        \App\Services\Staf\StafService::LABEL_PERAN,
        array_flip(\App\Services\Staf\StafService::peranBisaDikelola((string)$role_user, (string)$paket_user))
    ),
    'daftar' => $daftar_staf,
    'toko_opsi' => $daftar_toko,
    'toko_tetap' => null,
    'judul' => 'Staf Semua Cabang',
    'deskripsi' => 'Semua penjaga pusat, owner cabang, dan karyawan di seluruh cabang Anda. Buat akun baru lalu tugaskan ke satu cabang (penjaga pusat melayani semua cabang); mereka login memakai email.',
    'skema' => $skema_pesan,
    'galat' => $galat_staf,
];

require_once __DIR__ . '/../../../include/bersama/staf_panel.php';
require_once __DIR__ . '/../../../include/halaman-owner/footer.php';
