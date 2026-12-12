<?php
// include/halaman-owner/halaman-toko/menu.php
//
// Menu sidebar MODE TOKO (menu pengoperasian satu toko): Dashboard, Operasional, Produk & Inventaris, Transaksi, Keuangan
// (halaman di pages/halaman-owner/halaman-toko/). Setiap tautan hanya muncul bila diizinkan peran + paket
// ($nav_tampil), dan berkasnya ada. Hanya dimuat header.php di mode Toko; menu Multi Cabang tidak dirender di sini.
//
// Paling atas ada SATU tautan "Semua Cabang" (seperti semula) bila owner boleh membuka Multi Cabang ($tampil_multi):
// satu-satunya jalan kembali ke mode Multi Cabang. Owner tanpa akses Multi Cabang tidak melihat tautan itu.
//
// Variabel & pembantu dari header.php: $tampil_multi, $tujuan_multi, $base_toko, $nav_tampil, $nav_link, $nav_grup, $nav_e.

/** Ubah daftar [kunci, path, ikon, label] menjadi [kunci, URL, ikon, label] yang lolos hak akses. */
$toko_item = static function (array $daftar) use ($nav_tampil, $base_toko): array {
    $hasil = [];

    foreach ($daftar as $d) {
        if ($nav_tampil($d[0])) {
            $hasil[] = [$d[0], $base_toko . '/' . $d[1], $d[2], $d[3]];
        }
    }

    return $hasil;
};
?>
                <!-- Multi Cabang: hanya owner utama berpaket Bisnis / Enterprise / Custom (kembali ke dashboard gabungan) -->
                <?php if ($tampil_multi): ?>
                <a href="<?= $nav_e($tujuan_multi) ?>" class="w-full flex items-center space-x-3 px-4 py-3 rounded-xl text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-indigo-600 dark:hover:text-indigo-400 text-sm font-medium transition">
                    <i class="fa-solid fa-layer-group w-5 shrink-0"></i>
                    <span class="truncate">Semua Cabang</span>
                </a>
                <?php endif; ?>

                <?php if ($nav_tampil('dashboard.php')): ?>
                <?= $nav_link('dashboard.php', $base_toko . '/dashboard.php', 'fa-chart-pie', 'Dashboard') ?>

                <?php endif; ?>

                <?= $nav_grup('operasional', 'fa-store', 'Operasional', $toko_item([
                    ['staf.php',     'operasional/staf.php',     'fa-users-gear', 'Staf'],
                    ['feedback.php', 'operasional/feedback.php', 'fa-star',       'Feedback Pelanggan'],
                    ['toko.php',     'operasional/toko.php',     'fa-sliders',    'Pengaturan Toko'],
                ]), true, '') ?>

                <?= $nav_grup('produk', 'fa-boxes-stacked', 'Produk & Inventaris', $toko_item([
                    ['produk.php',          'produk-inventaris/produk.php',          'fa-box',                   'Produk'],
                    ['kategori_produk.php', 'produk-inventaris/kategori_produk.php', 'fa-tags',                  'Kategori Produk'],
                    ['bahan_baku.php',      'produk-inventaris/bahan_baku.php',      'fa-warehouse',             'Bahan Baku'],
                    ['transaksi_bahan_baku.php', 'produk-inventaris/transaksi_bahan_baku.php', 'fa-file-invoice', 'Transaksi Bahan Baku'],
                    ['resep_produk.php',    'produk-inventaris/resep_produk.php',    'fa-book-open',             'Resep Produk'],
                    ['riwayat_stok.php',    'produk-inventaris/riwayat_stok.php',    'fa-clock-rotate-left',     'Riwayat Stok'],
                    ['konversi_bahan.php',  'produk-inventaris/konversi_bahan.php',  'fa-arrow-right-arrow-left', 'Konversi Satuan'],
                ]), true, '') ?>

                <?= $nav_grup('transaksi', 'fa-receipt', 'Transaksi', $toko_item([
                    ['kasir.php',             'transaksi/kasir.php',             'fa-cash-register',     'Kasir'],
                    ['riwayat_transaksi.php', 'transaksi/riwayat_transaksi.php', 'fa-clock-rotate-left', 'Riwayat Transaksi'],
                    ['qr_order.php',          'transaksi/qr_order.php',          'fa-qrcode',            'QR Order'],
                    ['daftar_pesanan.php',    'transaksi/daftar_pesanan.php',    'fa-list-check',        'Daftar Pesanan'],
                    ['pelanggan_member.php',  'transaksi/pelanggan_member.php',  'fa-id-card',           'Pelanggan Member'],
                    ['antrian_pesanan.php',   'transaksi/antrian_pesanan.php',   'fa-hourglass-half',    'Antrian Pesanan'],
                    ['diskon.php',            'transaksi/diskon.php',            'fa-percent',           'Diskon & Promo'],
                    ['desain_struk.php',      'transaksi/desain_struk.php',      'fa-receipt',           'Desain Struk'],
                ]), true, '') ?>

                <?= $nav_grup('keuangan', 'fa-wallet', 'Keuangan', $toko_item([
                    ['akun_pembayaran.php', 'keuangan/akun_pembayaran.php', 'fa-credit-card',        'Akun Pembayaran'],
                    ['mutasi_kas.php',      'keuangan/mutasi_kas.php',      'fa-money-bill-transfer', 'Mutasi Kas'],
                    ['tagihan.php',         'keuangan/tagihan.php',         'fa-file-invoice-dollar', 'Tagihan'],
                ]), true, '') ?>
