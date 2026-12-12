<?php
// pages/halaman-owner/halaman-toko/operasional/staf.php
//
// Manajemen staf SATU TOKO: hanya staf yang ditugaskan (users.toko_id) di TOKO AKTIF yang tampil, dan staf baru otomatis
// ditugaskan di toko itu. Untuk melihat / mengatur staf semua cabang sekaligus ada halaman Staf di Multi Cabang
// (pages/halaman-owner/halaman-multicabang/staf.php).
//
// Dibuka oleh (23-11-2026): owner utama, PENJAGA PUSAT, dan OWNER CABANG, selama paket owner memuat fitur multi kasir &
// hak akses staf (Bisnis / Enterprise, atau Custom yang mencentang halaman ini); selain itu header.php sudah mengembalikan
// user ke halaman utamanya. Siapa boleh menambah siapa (StafService::BISA_DIKELOLA):
//   Owner          -> Owner Cabang, Karyawan (Penjaga Pusat hanya dari halaman Staf Semua Cabang, karena tidak terikat satu toko)
//   Penjaga Pusat  -> Owner Cabang, Karyawan (bukan rekan Penjaga Pusat)
//   Owner Cabang   -> Karyawan di tokonya sendiri (bukan Owner Cabang lain atau Penjaga Pusat)
//
// Hak akses staf yang dibuat di sini ditentukan HalamanService:
//   Karyawan      -> hanya kasir, bahan baku, resep produk, daftar pesanan, mutasi kas, tagihan
//   Owner Cabang  -> seluruh halaman toko penugasannya, tanpa multi cabang
//   Penjaga Pusat -> staf, feedback, pengaturan toko, bahan baku, resep, riwayat stok, riwayat transaksi, mutasi kas, tagihan
// Tampilan + skrip ada di include/bersama/staf_panel.php (dipakai bersama halaman Multi Cabang).

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';

$skema_staf = (new \App\Services\Akses\SkemaAksesService($pdo))->pesanKurang();
$daftar_staf = [];
$galat_staf = null;

if ($skema_staf === null && $active_toko_id) {
    try {
        // Toko aktif sudah divalidasi header.php terhadap daftar toko milik perusahaan ini; daftar hanya memuat staf yang
        // boleh dikelola peran yang membuka halaman ini.
        $daftar_staf = (new \App\Services\Staf\StafService($pdo))->daftar($user_data, (int)$active_toko_id);
    } catch (\Throwable $e) {
        error_log('staf: ' . $e->getMessage());
        $galat_staf = 'Daftar staf gagal dimuat. Coba muat ulang halaman.';
    }
}

// Peran yang boleh dibuat dari halaman satu toko ini (penjaga pusat tidak terikat toko: hanya dari Staf Semua Cabang).
$peran_opsi_toko = [];
foreach (\App\Services\Staf\StafService::peranBisaDikelola((string)$role_user) as $peran_kode) {
    if ($peran_kode !== 'penjaga_pusat') {
        $peran_opsi_toko[$peran_kode] = \App\Services\Staf\StafService::LABEL_PERAN[$peran_kode];
    }
}

$staf_cfg = [
    'peran_opsi' => $peran_opsi_toko,
    'daftar' => $daftar_staf,
    'toko_opsi' => $active_toko_id ? [['id' => (int)$active_toko_id, 'nama_toko' => $nama_toko_aktif]] : [],
    'toko_tetap' => $active_toko_id ? (int)$active_toko_id : null,
    'nama_toko_tetap' => $nama_toko_aktif,
    'tautan_semua' => $nav_tampil('multicabang/staf.php')
        ? $base_multi . '/staf.php'
        : null,
    'judul' => 'Staf Toko Ini',
    'deskripsi' => $role_user === 'owner_cabang'
        ? 'Buat akun karyawan (kasir) untuk toko Anda. Mereka login memakai email.'
        : 'Buat akun owner cabang dan karyawan (kasir) untuk toko yang sedang dibuka. Mereka login memakai email.',
    'skema' => $skema_staf,
    'galat' => $galat_staf,
];

require_once __DIR__ . '/../../../../include/bersama/staf_panel.php';
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
