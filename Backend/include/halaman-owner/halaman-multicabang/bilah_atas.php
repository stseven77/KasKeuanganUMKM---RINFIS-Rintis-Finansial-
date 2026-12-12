<?php
    // Fragmen ini hanya boleh dimuat oleh halaman lain, bukan dibuka langsung lewat alamat.
if (count(get_included_files()) === 1) {
    $skrip = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $akar = preg_replace('#/(include|process|pages|app|config)/.*$#', '', $skrip);
    header('Location: ' . $akar . '/pages/halaman-autentifikasi/login.php');
    exit;
}
// include/halaman-owner/halaman-multicabang/bilah_atas.php
//
// Penanda konteks di bilah atas MODE MULTI CABANG: tidak ada toko aktif (owner melihat semua cabang), jadi yang tampil
// jumlah cabang dengan tautan ke Daftar Cabang. Pemilihan toko ada di Daftar Cabang ("Kelola Toko Ini").
// Variabel dari header.php: $toko_list, $tujuan_multi, $nav_tampil, $base_multi.

$bilah_tujuan = $nav_tampil('multicabang.php') ? $base_multi . '/multicabang.php' : $tujuan_multi;
?>
                        <a href="<?= htmlspecialchars((string)$bilah_tujuan, ENT_QUOTES, 'UTF-8') ?>" class="flex items-center space-x-1.5 px-3 py-1.5 sm:px-4 sm:py-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-200 dark:border-indigo-900 text-indigo-700 dark:text-indigo-300 text-xs sm:text-sm font-bold shadow-sm hover:bg-indigo-100 dark:hover:bg-indigo-900/60 transition shrink-0" title="Mode Multi Cabang: semua cabang Anda">
                            <i class="fa-solid fa-layer-group text-indigo-600 dark:text-indigo-400 text-xs sm:text-base"></i>
                            <span class="max-w-[90px] min-[390px]:max-w-[110px] sm:max-w-xs truncate">Semua Cabang</span>
                            <span class="px-1.5 py-0.5 rounded-md bg-white/70 dark:bg-slate-900/60 text-[10px] sm:text-[11px] font-bold"><?= count($toko_list) ?></span>
                        </a>
