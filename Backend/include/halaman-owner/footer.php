<?php
// include/halaman-owner/footer.php
//
// Penutup SEMUA halaman owner (mode Multi Cabang, mode Toko, dan halaman umum): footer + navigasi bawah (khusus ponsel) +
// skrip. Dipakai setelah </main>, pasangan header.php. (Footer Multi Cabang yang lama sudah digabung ke sini 18-11-2026.)
//
// Semua tautan di sini DISUSUN DARI BERKAS YANG BENAR-BENAR ADA di pages/halaman-owner/ (is_file) DAN yang boleh
// dibuka user (peran + paket, lihat HalamanService), bukan ditulis tetap. Halaman yang belum dibuat tidak ditampilkan,
// jadi tidak ada tautan yang berujung 404; begitu berkasnya dibuat, tautannya muncul sendiri.
//
// Navigasi bawah mengikuti MODE sidebar ($mode_sidebar dari header.php): menu toko (Dashboard, Produk, Kasir, Stok, Laporan)
// di mode Toko, menu cabang (Dashboard, Cabang, Staf, Feedback) di mode Multi Cabang. Navigasi bawah TIDAK dirender di Kasir
// ($tampilkan_nav_bawah = false, ditentukan header.php): panel keranjang Kasir menempel di dasar layar ponsel, dan
// dua-duanya di sana saling menimpa.
//
// Variabel dari header.php: $root_path, $base_proyek, $base_owner, $halaman_rel, $tampilkan_nav_bawah, $mode_sidebar, $nav_tampil.
// Path 'file' di bawah relatif terhadap pages/halaman-owner/; 'kunci' = kunci katalog hak akses (HalamanService).
// Fragmen ini hanya boleh dimuat oleh halaman lain, bukan dibuka langsung lewat alamat.
if (count(get_included_files()) === 1) {
    $skrip = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $akar = preg_replace('#/(include|process|pages|app|config)/.*$#', '', $skrip);
    header('Location: ' . $akar . '/pages/halaman-autentifikasi/login.php');
    exit;
}
$footer_root = $root_path ?? dirname(__DIR__, 2);
$footer_dir_halaman = rtrim($footer_root, '/\\') . '/pages/halaman-owner/';
$footer_rel = $halaman_rel ?? '';
$footer_tampil_nav = $tampilkan_nav_bawah ?? true;
$footer_mode = $mode_sidebar ?? 'toko';

/** Apakah halaman ($rel = path di bawah pages/halaman-owner/) ada di server. */
$footer_ada = static fn (string $rel): bool => is_file($footer_dir_halaman . $rel);

/**
 * Apakah user boleh membuka halaman berkunci $kunci (peran + paket; $nav_tampil dari header.php). Tautan ke halaman
 * yang tidak diizinkan tidak ditampilkan, sama seperti menu sidebar. Tanpa header (tidak mungkin) = diizinkan.
 */
$footer_boleh = isset($nav_tampil) && is_callable($nav_tampil)
    ? static fn (string $kunci): bool => (bool)$nav_tampil($kunci)
    : static fn (string $kunci): bool => true;

/*
| Tautan teks di footer (halaman umum, sejajar dengan folder halaman-multicabang dan halaman-toko).
*/
$footer_tautan = array_values(array_filter([
    ['label' => 'Paket',    'file' => 'paket.php',    'kunci' => 'paket.php'],
    ['label' => 'Bantuan',  'file' => 'bantuan.php',  'kunci' => 'bantuan.php'],
    ['label' => 'Profil',   'file' => 'profil.php',   'kunci' => 'profil.php'],
    ['label' => 'Feedback', 'file' => 'feedback.php', 'kunci' => 'feedback_website.php'],
], static fn (array $t): bool => $footer_ada($t['file']) && $footer_boleh($t['kunci'])));

/*
| Navigasi bawah (ponsel). 'file' = tujuan; 'cocok' = halaman yang membuat item ini tampil aktif;
| 'tengah' = tombol bulat besar di tengah.
*/
if ($footer_mode === 'multicabang') {
    $footer_nav_semua = [
        [
            'label' => 'Dashboard', 'ikon' => 'fa-chart-line', 'file' => 'halaman-multicabang/dashboard.php', 'kunci' => 'multicabang/dashboard.php',
            'cocok' => ['halaman-multicabang/dashboard.php']
        ],
        [
            'label' => 'Cabang', 'ikon' => 'fa-store', 'file' => 'halaman-multicabang/multicabang.php', 'kunci' => 'multicabang.php',
            'cocok' => ['halaman-multicabang/multicabang.php']
        ],
        [
            'label' => 'Staf', 'ikon' => 'fa-users', 'file' => 'halaman-multicabang/staf.php', 'kunci' => 'multicabang/staf.php',
            'cocok' => ['halaman-multicabang/staf.php']
        ],
        [
            'label' => 'Feedback', 'ikon' => 'fa-star', 'file' => 'halaman-multicabang/feedback.php', 'kunci' => 'multicabang/feedback.php',
            'cocok' => ['halaman-multicabang/feedback.php']
        ],
        [
            'label' => 'Pusat', 'ikon' => 'fa-building', 'file' => 'halaman-multicabang/perusahaan.php', 'kunci' => 'multicabang/perusahaan.php',
            'cocok' => ['halaman-multicabang/perusahaan.php']
        ],
        [
            // 03-12-2026: setup cabang dari pusat (produk & inventaris, akun pembayaran, diskon, desain struk); antar halaman setup
            // berpindah lewat tab di bagian atas halamannya.
            'label' => 'Setup', 'ikon' => 'fa-sliders', 'file' => 'halaman-multicabang/produk.php', 'kunci' => 'multicabang/produk.php',
            'cocok' => [
                'halaman-multicabang/produk.php', 'halaman-multicabang/akun_pembayaran.php',
                'halaman-multicabang/diskon.php', 'halaman-multicabang/desain_struk.php'
            ]
        ],
    ];
} else {
    $footer_nav_semua = [
        [
            'label' => 'Dashboard', 'ikon' => 'fa-chart-pie', 'file' => 'halaman-toko/dashboard.php', 'kunci' => 'dashboard.php',
            'cocok' => ['halaman-toko/dashboard.php']
        ],
        [
            'label' => 'Produk', 'ikon' => 'fa-boxes-stacked', 'file' => 'halaman-toko/produk-inventaris/produk.php', 'kunci' => 'produk.php',
            'cocok' => [
                'halaman-toko/produk-inventaris/produk.php',
                'halaman-toko/produk-inventaris/kategori_produk.php',
                'halaman-toko/produk-inventaris/resep_produk.php',
                'halaman-toko/produk-inventaris/konversi_bahan.php'
            ]
        ],
        [
            'label' => 'Kasir', 'ikon' => 'fa-cash-register', 'file' => 'halaman-toko/transaksi/kasir.php', 'kunci' => 'kasir.php', 'tengah' => true,
            'cocok' => ['halaman-toko/transaksi/kasir.php']
        ],
        [
            'label' => 'Stok', 'ikon' => 'fa-warehouse', 'file' => 'halaman-toko/produk-inventaris/bahan_baku.php', 'kunci' => 'bahan_baku.php',
            'cocok' => ['halaman-toko/produk-inventaris/bahan_baku.php', 'halaman-toko/produk-inventaris/riwayat_stok.php']
        ],
        [
            'label' => 'Laporan', 'ikon' => 'fa-receipt', 'file' => 'halaman-toko/transaksi/riwayat_transaksi.php', 'kunci' => 'riwayat_transaksi.php',
            'cocok' => ['halaman-toko/transaksi/riwayat_transaksi.php', 'halaman-toko/keuangan/mutasi_kas.php']
        ],
    ];
}

$footer_nav = array_values(array_filter($footer_nav_semua, static fn (array $n): bool => $footer_ada($n['file']) && $footer_boleh($n['kunci'])));
?>
            <footer class="bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800 py-6 mt-auto transition-colors duration-300">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="flex items-center space-x-2 min-w-0">
                        <div class="w-6 h-6 rounded-lg overflow-hidden bg-white dark:bg-slate-800 flex items-center justify-center border border-slate-100 dark:border-slate-700 shrink-0">
                            <img src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/img/logo/rinfisunguawal.png" alt="Logo Rinfis" class="w-full h-full object-cover">
                        </div>
                        <span class="text-xs font-bold tracking-tight text-slate-900 dark:text-white truncate">RIN<span class="text-indigo-600 dark:text-indigo-400">FIS</span></span>
                        <span class="text-slate-300 dark:text-slate-700">|</span>
                        <p class="text-xs text-slate-500 dark:text-slate-400 truncate">&copy; 2026 Rinfis POS System. Hak Cipta Dilindungi.</p>
                    </div>
                    <?php if ($footer_tautan): ?>
                    <div class="flex items-center space-x-4 text-xs text-slate-500 dark:text-slate-400 shrink-0">
                        <?php foreach ($footer_tautan as $t): ?>
                        <a href="<?= htmlspecialchars($base_owner . '/' . $t['file'], ENT_QUOTES, 'UTF-8') ?>" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition"><?= htmlspecialchars($t['label'], ENT_QUOTES, 'UTF-8') ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </footer>

            <?php if ($footer_tampil_nav && $footer_nav): ?>
            <div class="h-20 md:hidden"></div>
            <?php endif; ?>

        </div>

    </div>

<?php if ($footer_tampil_nav && $footer_nav): ?>
    <!-- Mobile Bottom Navigation (disusun dari halaman yang ada; tidak dirender di Kasir) -->
    <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800 z-40 px-3 py-2 flex items-center justify-around shadow-lg transition-colors duration-300" aria-label="Navigasi utama">
        <?php foreach ($footer_nav as $n):
            $aktif = in_array($footer_rel, $n['cocok'], true);
            $href = htmlspecialchars($base_owner . '/' . $n['file'], ENT_QUOTES, 'UTF-8');
            $label = htmlspecialchars($n['label'], ENT_QUOTES, 'UTF-8');
        ?>
            <?php if (!empty($n['tengah'])): ?>
        <a href="<?= $href ?>" class="flex flex-col items-center -top-4 relative"<?= $aktif ? ' aria-current="page"' : '' ?>>
            <div class="w-12 h-12 rounded-full bg-indigo-600 text-white flex items-center justify-center shadow-md shadow-indigo-300 dark:shadow-none border-4 border-slate-50 dark:border-slate-950">
                <i class="fa-solid <?= $n['ikon'] ?> text-base"></i>
            </div>
            <span class="text-[10px] font-bold text-indigo-600 dark:text-indigo-400 mt-0.5"><?= $label ?></span>
        </a>
            <?php else: ?>
        <a href="<?= $href ?>" class="flex flex-col items-center transition <?= $aktif ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400' ?>"<?= $aktif ? ' aria-current="page"' : '' ?>>
            <i class="fa-solid <?= $n['ikon'] ?> text-lg mb-1"></i>
            <span class="text-[10px] <?= $aktif ? 'font-semibold' : 'font-medium' ?>"><?= $label ?></span>
        </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

    <!-- Script JavaScript -->
    <script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/halaman-owner/dashboard.js"></script>
    <!-- Format rupiah untuk semua input harga / nominal (hanya bekerja pada input[data-rupiah]) -->
    <script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/umum/rupiah.js"></script>
    <!-- Kotak tabel setinggi 6 baris untuk tabel riwayat / mutasi (hanya bekerja pada [data-tabel-gulir]) -->
    <script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/umum/tabel_gulir.js"></script>
    <script>
        // Ikon tema mengikuti tema yang tersimpan (ikon di header selalu dirender sebagai matahari).
        (function () {
            const ikon = document.getElementById('dark-mode-icon');
            if (ikon && document.documentElement.classList.contains('dark')) {
                ikon.className = 'fa-solid fa-moon text-sm sm:text-base text-slate-300';
            }
        })();
    </script>
</body>
</html>
