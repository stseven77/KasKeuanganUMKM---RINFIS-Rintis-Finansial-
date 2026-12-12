<?php
    // Fragmen ini hanya boleh dimuat oleh halaman lain, bukan dibuka langsung lewat alamat.
if (count(get_included_files()) === 1) {
    $skrip = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $akar = preg_replace('#/(include|process|pages|app|config)/.*$#', '', $skrip);
    header('Location: ' . $akar . '/pages/halaman-autentifikasi/login.php');
    exit;
}
// include/halaman-owner/halaman-multicabang/menu.php
//
// Kelompok sidebar "SEMUA CABANG": dashboard gabungan, daftar & kelola cabang, staf semua cabang, feedback semua cabang,
// perusahaan (23-11-2026), dan setup cabang dari pusat (03-12-2026): produk & inventaris, akun pembayaran, diskon,
// desain struk (halaman di pages/halaman-owner/halaman-multicabang/). Dimuat header.php hanya bila owner boleh membuka Multi Cabang
// ($tampil_multi).
//
// Hanya dimuat header.php di MODE MULTI CABANG; menu toko tidak dirender sama sekali di mode ini. Di mode Toko kelompok ini
// tidak ada (diganti satu tautan "Semua Cabang" di halaman-toko/menu.php). Halaman yang sedang dibuka disorot.
//
// Variabel & pembantu dari header.php: $base_multi, $nav_tampil, $nav_link.

$multi_item = array_values(array_filter([
    ['multicabang/dashboard.php', $base_multi . '/dashboard.php',   'fa-chart-line', 'Dashboard Cabang'],
    ['multicabang.php',           $base_multi . '/multicabang.php', 'fa-store',      'Daftar Cabang'],
    ['multicabang/staf.php',      $base_multi . '/staf.php',        'fa-users',      'Staf Keseluruhan'],
    ['multicabang/feedback.php',  $base_multi . '/feedback.php',    'fa-star',       'Feedback Cabang'],
    ['multicabang/perusahaan.php', $base_multi . '/perusahaan.php', 'fa-building',   'Perusahaan'],
    ['multicabang/produk.php',    $base_multi . '/produk.php',      'fa-boxes-stacked', 'Produk & Inventaris'],
    ['multicabang/akun_pembayaran.php', $base_multi . '/akun_pembayaran.php', 'fa-wallet', 'Akun Pembayaran'],
    ['multicabang/diskon.php',    $base_multi . '/diskon.php',      'fa-tags',       'Diskon Cabang'],
    ['multicabang/desain_struk.php', $base_multi . '/desain_struk.php', 'fa-receipt', 'Desain Struk'],
], static fn (array $m): bool => $nav_tampil($m[0])));
?>
                <div class="space-y-1" data-kelompok="semua-cabang">
                    <div class="px-4 pt-1 pb-1 flex items-center justify-between gap-2">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Semua Cabang</span>
                    </div>
                    <?php foreach ($multi_item as $m): ?>
                    <?= $nav_link($m[0], $m[1], $m[2], $m[3]) ?>

                    <?php endforeach; ?>
                </div>
