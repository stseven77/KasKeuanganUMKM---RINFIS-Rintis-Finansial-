<?php
// pages/halaman-owner/halaman-toko/dashboard.php
// Dashboard SATU toko (toko aktif di bilah atas). Sejak 21-11-2026 SEMUA angka di halaman ini berasal dari database
// (sebelumnya angka contoh): kartu ringkasan, grafik (dashboard_toko.js lewat process/toko/dashboard_process.php),
// ringkasan, aksi cepat (tautan ke halaman PHP di halaman-owner/), stok kritis, staf,
// produk terlaris, transaksi dan aktivitas terbaru, arus kas, dan KPI. Definisi angka: App\Services\Toko\DashboardService.
// Unduh laporan (Excel / PDF) memakai modal bersama include/halaman-owner/modal_laporan.php.
require_once __DIR__ . '/../../../include/halaman-owner/header.php';

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$rp = static fn (float $n): string => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
$desimal = static fn (float $n, int $d = 1): string => number_format($n, $d, ',', '.');

$d = null;
$grafik_awal = null;
$galat_data = null;

if ($active_toko_id !== null) {
    try {
        $layanan_dashboard = new \App\Services\Toko\DashboardService($pdo);
        $d = $layanan_dashboard->muat((int)$active_toko_id, $role_user === 'owner' ? (int)$perusahaan_id : null);
        $grafik_awal = $layanan_dashboard->grafik((int)$active_toko_id, '7_hari');
    } catch (\Throwable $e) {
        error_log('dashboard toko: ' . $e->getMessage());
        $galat_data = 'Data dashboard gagal dimuat. Coba muat ulang halaman.';
    }

} else {
    $galat_data = 'Belum ada toko. Selesaikan setup toko terlebih dahulu.';
}

if ($d === null) {
?>
            <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 min-w-0">
                <div class="p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm" role="alert"><?= $h($galat_data) ?></div>
            </main>
<?php
    require_once __DIR__ . '/../../../include/halaman-owner/footer.php';
    exit;
}

$link = static fn (string $path): string => $base_toko . '/' . $path;

// ---------- Aksi cepat: tautan ke halaman PHP yang ada (hanya yang boleh dibuka user + berkasnya ada; lihat $nav_tampil di header.php)
$aksi_utama = [
    ['kasir.php',             'transaksi/kasir.php',              'fa-cash-register',  'Tambah Transaksi', 'Buka POS Kasir'],
    ['bahan_baku.php',        'produk-inventaris/bahan_baku.php', 'fa-boxes-stacked',  'Restock Cepat',    'Tambah stok barang'],
    ['riwayat_transaksi.php', 'transaksi/riwayat_transaksi.php',  'fa-file-lines',     'Cek Laporan',      'Riwayat transaksi'],
    ['staf.php',              'operasional/staf.php',             'fa-user-plus',      'Tambah Pegawai',   'Kelola staf kasir'],
];
$aksi_lain = [
    ['toko.php',              'operasional/toko.php',                  'fa-sliders',             'Pengaturan Toko', 'Detail & jam operasional'],
    ['akun_pembayaran.php',   'keuangan/akun_pembayaran.php',          'fa-wallet',              'Akun Kas',        'Cek saldo bank'],
    ['produk.php',            'produk-inventaris/produk.php',          'fa-box',                 'Produk & Menu',   'Daftar menu POS'],
    ['kategori_produk.php',   'produk-inventaris/kategori_produk.php', 'fa-tags',                'Kategori',        'Kelompok produk'],
    ['resep_produk.php',      'produk-inventaris/resep_produk.php',    'fa-book-open',           'Resep Produk',    'Takaran bahan'],
    ['riwayat_stok.php',      'produk-inventaris/riwayat_stok.php',    'fa-clock-rotate-left',   'Riwayat Stok',    'Pergerakan stok'],
    ['daftar_pesanan.php',    'transaksi/daftar_pesanan.php',          'fa-list-check',          'Daftar Pesanan',  'Pantau pesanan'],
    ['qr_order.php',          'transaksi/qr_order.php',                'fa-qrcode',              'QR Order',        'Pesan lewat QR'],
    ['mutasi_kas.php',        'keuangan/mutasi_kas.php',               'fa-money-bill-transfer', 'Mutasi Kas',      'Uang masuk & keluar'],
    ['tagihan.php',           'keuangan/tagihan.php',                  'fa-file-invoice-dollar', 'Tagihan',         'Hutang & piutang'],
    ['feedback.php',          'operasional/feedback.php',              'fa-star',                'Feedback',        'Ulasan pelanggan'],
];
$aksi_utama = array_values(array_filter($aksi_utama, static fn (array $a): bool => $nav_tampil($a[0])));
$aksi_lain = array_values(array_filter($aksi_lain, static fn (array $a): bool => $nav_tampil($a[0])));

$kls_aksi = 'bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 hover:border-indigo-600 dark:hover:border-indigo-500 shadow-sm premium-hover transition group flex items-center space-x-3 min-w-0';

// ---------- Turunan tampilan
$stok = $d['stok'];
$persen_ubah = $d['perubahan_persen'];
$batas_tipis = (int)\App\Services\Toko\DashboardService::BATAS_STOK_TIPIS;
$staf_aktif = count(array_filter($d['staf'], static fn (array $s): bool => $s['status_akun'] === 'aktif'));
$label_peran = ['penjaga_pusat' => 'Penjaga Pusat', 'owner_cabang' => 'Owner Cabang', 'karyawan' => 'Kasir / Karyawan'];
$ikon_akun = ['tunai' => 'fa-money-bill-wave', 'bank' => 'fa-building-columns', 'ewallet' => 'fa-qrcode'];
$medali = ['🥇', '🥈', '🥉'];
$bulan_pendek = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$tgl_pendek = static function (string $tanggal) use ($bulan_pendek): string {
    $t = strtotime($tanggal);
    return $t === false ? $tanggal : (int)date('j', $t) . ' ' . $bulan_pendek[(int)date('n', $t) - 1];
};
$hari_db = $d['hari'];
$waktu_transaksi = static fn (string $w): string => \App\Services\Toko\DashboardService::formatWaktu($w, $hari_db);
$pesanan_aktif_total = $d['pesanan_aktif']['menunggu'] + $d['pesanan_aktif']['diproses'];
?>
            <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-8 min-w-0 overflow-hidden">

               <div class="bg-gradient-to-r from-indigo-900 to-indigo-800 rounded-3xl p-6 sm:p-8 text-white shadow-xl flex flex-col md:flex-row items-start md:items-center justify-between gap-6 relative overflow-hidden">
                    <!-- Icon Background Transparan -->
                    <div class="absolute -right-10 -bottom-10 opacity-10 text-9xl pointer-events-none">
                        <i class="fa-solid fa-store"></i>
                    </div>

                    <!-- Informasi Banner & Dynamic Status -->
                    <div class="relative z-10 min-w-0 flex-1">
                        <?php if ($is_multicabang_aktif): ?>
                            <span class="inline-block bg-indigo-700/60 text-indigo-200 text-xs font-bold uppercase tracking-wider px-3.5 py-1.5 rounded-full mb-3 border border-indigo-500/30">
                                <i class="fa-solid fa-layer-group mr-1.5 text-xs"></i> Multi-Cabang Aktif
                            </span>
                        <?php else: ?>
                            <span class="inline-block bg-slate-700/60 text-slate-300 text-xs font-bold uppercase tracking-wider px-3.5 py-1.5 rounded-full mb-3 border border-slate-500/30">
                                <i class="fa-solid fa-store mr-1.5 text-xs"></i> Single-Cabang / Standar
                            </span>
                        <?php endif; ?>

                        <h2 id="banner-nama-toko" class="text-xl sm:text-3xl font-extrabold tracking-tight mb-2 truncate">
                            <?= $h($nama_toko_aktif) ?>
                        </h2>
                        <p class="text-indigo-100 text-xs sm:text-base leading-relaxed">
                            Ringkasan finansial dan operasional di bawah ini berfokus pada performa cabang terpilih. Data per <?= $h(date('H.i')) ?> (jam server).
                        </p>
                    </div>

                    <!-- Tombol Aksi (Excel, PDF, Refresh) -->
                    <div class="relative z-10 flex flex-wrap gap-2 shrink-0 w-full md:w-auto">
                        <div class="relative group flex-1 md:flex-none">
                            <button type="button" onclick="bukaModalLaporan('xlsx')" class="w-full px-4 py-2.5 bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs font-semibold rounded-xl backdrop-blur-md transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-file-excel text-emerald-400 shrink-0"></i>
                                <span class="truncate">Unduh Excel</span>
                            </button>
                            <div class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 px-2.5 py-1 bg-slate-900 text-white text-[10px] font-medium rounded-lg shadow-xl opacity-0 group-hover:opacity-100 transition pointer-events-none whitespace-nowrap z-50">
                                Riwayat stok, transaksi, mutasi kas &amp; tagihan
                            </div>
                        </div>

                        <div class="relative group flex-1 md:flex-none">
                            <button type="button" onclick="bukaModalLaporan('pdf')" class="w-full px-4 py-2.5 bg-white text-indigo-900 hover:bg-indigo-50 text-xs font-bold rounded-xl shadow-lg transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-file-pdf text-red-500 shrink-0"></i>
                                <span class="truncate">Cetak PDF</span>
                            </button>
                            <div class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 px-2.5 py-1 bg-slate-900 text-white text-[10px] font-medium rounded-lg shadow-xl opacity-0 group-hover:opacity-100 transition pointer-events-none whitespace-nowrap z-50">
                                Laporan rapi per topik, pilih periodenya
                            </div>
                        </div>

                        <!-- Refresh Halaman Browser -->
                        <div class="relative group shrink-0">
                            <button onclick="window.location.reload();" class="px-3 py-2.5 bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs font-semibold rounded-xl backdrop-blur-md transition flex items-center justify-center" aria-label="Muat ulang dashboard">
                                <i class="fa-solid fa-rotate"></i>
                            </button>
                            <div class="absolute bottom-full mb-2 right-0 px-2.5 py-1 bg-slate-900 text-white text-[10px] font-medium rounded-lg shadow-xl opacity-0 group-hover:opacity-100 transition pointer-events-none whitespace-nowrap z-50">
                                Refresh halaman dashboard
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4 Summary Cards -->
                <div id="cards-container" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div class="card-item bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover min-w-0">
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-sm font-medium text-slate-500 dark:text-slate-400 truncate">Omzet Hari Ini</span>
                            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold shrink-0">
                                <i class="fa-solid fa-wallet"></i>
                            </div>
                        </div>
                        <div class="card-content-wrap">
                            <div id="stat-omzet" class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white mb-1 truncate"><?= $h($rp($d['omzet'])) ?></div>
                            <?php if ($persen_ubah === null): ?>
                            <div class="text-xs text-slate-500 dark:text-slate-400 font-medium truncate"><span class="truncate">Belum ada penjualan kemarin sebagai pembanding</span></div>
                            <?php else: ?>
                            <div class="text-xs <?= $persen_ubah >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' ?> font-semibold flex items-center truncate">
                                <i class="fa-solid <?= $persen_ubah >= 0 ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down' ?> mr-1 shrink-0"></i>
                                <span class="truncate"><?= $persen_ubah >= 0 ? '+' : '-' ?><?= $h($desimal(abs($persen_ubah))) ?>% <span class="text-slate-400 dark:text-slate-500 font-normal ml-1">dari kemarin</span></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card-item bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover min-w-0">
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-sm font-medium text-slate-500 dark:text-slate-400 truncate">Laba Bersih Hari Ini</span>
                            <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950 text-emerald-600 dark:text-emerald-400 flex items-center justify-center font-bold shrink-0">
                                <i class="fa-solid fa-chart-line"></i>
                            </div>
                        </div>
                        <div class="card-content-wrap">
                            <div id="stat-laba" class="text-xl sm:text-2xl font-extrabold <?= $d['laba'] >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' ?> mb-1 truncate"><?= $h($rp($d['laba'])) ?></div>
                            <div class="text-xs text-slate-500 dark:text-slate-400 font-medium truncate" title="Laba kas: omzet dikurangi pengeluaran. Harga pokok belum dicatat di database.">
                                <span class="truncate"><?= $d['margin_persen'] === null ? 'Omzet dikurangi pengeluaran kas' : 'Margin ' . $h($desimal($d['margin_persen'])) . '% dari omzet' ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="card-item bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover min-w-0">
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-sm font-medium text-slate-500 dark:text-slate-400 truncate">Pengeluaran Hari Ini</span>
                            <div class="w-10 h-10 rounded-xl bg-red-50 dark:bg-red-950 text-red-600 dark:text-red-400 flex items-center justify-center font-bold shrink-0">
                                <i class="fa-solid fa-arrow-trend-down"></i>
                            </div>
                        </div>
                        <div class="card-content-wrap">
                            <div id="stat-pengeluaran" class="text-xl sm:text-2xl font-extrabold text-red-600 dark:text-red-400 mb-1 truncate"><?= $h($rp($d['pengeluaran'])) ?></div>
                            <div class="text-xs text-slate-500 dark:text-slate-400 font-medium truncate">
                                <span class="truncate"><?= $d['jumlah_pengeluaran'] > 0 ? (int)$d['jumlah_pengeluaran'] . ' pengeluaran tercatat (kas &amp; tagihan)' : 'Belum ada pengeluaran tercatat' ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="card-item bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover min-w-0">
                        <div class="flex items-center justify-between mb-4">
                            <span class="text-sm font-medium text-slate-500 dark:text-slate-400 truncate">Produk Hampir Habis</span>
                            <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950 text-amber-600 dark:text-amber-400 flex items-center justify-center font-bold shrink-0">
                                <i class="fa-solid fa-triangle-exclamation"></i>
                            </div>
                        </div>
                        <div class="card-content-wrap">
                            <div id="stat-kritis" class="text-xl sm:text-2xl font-extrabold <?= $stok['produk'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400' ?> mb-1 truncate"><?= (int)$stok['produk'] ?> Item</div>
                            <div class="text-xs <?= $stok['produk'] > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-500 dark:text-slate-400' ?> font-medium truncate">
                                <span class="truncate"><?= $stok['produk'] > 0 ? 'Stok tersedia &le; ' . $batas_tipis . ', perlu restock' : 'Semua produk stoknya aman' ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Grafik Dinamis & Ringkasan -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <div class="lg:col-span-2 bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover flex flex-col justify-between min-w-0">
                        <div>
                            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between mb-6 gap-3">
                                <div class="min-w-0">
                                    <h3 class="text-lg font-bold text-slate-900 dark:text-white truncate">Grafik Performa Bisnis</h3>
                                    <p id="label-grafik-sub" class="text-xs text-slate-500 dark:text-slate-400 truncate">Analisis tren data - <?= $h($nama_toko_aktif) ?></p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto justify-end">
                                    <select id="select-metrik-grafik" onchange="gantiMetrikGrafik(this.value)" aria-label="Metrik grafik" class="bg-slate-100 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-800 dark:text-slate-200 focus:outline-none cursor-pointer truncate max-w-[140px]">
                                        <option value="omzet">Omzet Penjualan</option>
                                        <option value="profit">Profit / Laba Bersih</option>
                                        <option value="pengeluaran">Pengeluaran</option>
                                        <option value="transaksi">Jumlah Transaksi</option>
                                        <option value="produk_terjual">Produk Terjual</option>
                                    </select>
                                    <div id="filter-rentang" class="flex bg-slate-100 dark:bg-slate-800 p-1 rounded-xl text-xs font-semibold overflow-x-auto no-scrollbar max-w-full">
                                        <button type="button" data-rentang="hari_ini" onclick="ubahFilterWaktuGrafik('hari_ini', this)" class="px-2.5 py-1.5 rounded-lg text-slate-600 dark:text-slate-400 hover:text-indigo-600 transition shrink-0">Hari Ini</button>
                                        <button type="button" data-rentang="7_hari" onclick="ubahFilterWaktuGrafik('7_hari', this)" class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-sm transition shrink-0">7 Hari</button>
                                        <button type="button" data-rentang="30_hari" onclick="ubahFilterWaktuGrafik('30_hari', this)" class="px-2.5 py-1.5 rounded-lg text-slate-600 dark:text-slate-400 hover:text-indigo-600 transition shrink-0">30 Hari</button>
                                        <button type="button" data-rentang="1_tahun" onclick="ubahFilterWaktuGrafik('1_tahun', this)" class="px-2.5 py-1.5 rounded-lg text-slate-600 dark:text-slate-400 hover:text-indigo-600 transition shrink-0">1 Tahun</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="relative h-72 w-full">
                            <canvas id="salesChart"></canvas>
                            <p id="grafik-pesan" class="hidden absolute inset-0 flex items-center justify-center text-xs text-slate-400 text-center px-6"></p>
                        </div>
                    </div>

                    <div class="space-y-6 flex flex-col justify-between min-w-0">
                        <!-- Ringkasan Bisnis Hari Ini -->
                        <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover min-w-0 flex-1 flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between mb-4">
                                    <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2 truncate">
                                        <i class="fa-solid fa-clipboard-list text-indigo-600 shrink-0"></i> <span class="truncate">Ringkasan Hari Ini</span>
                                    </h3>
                                    <span class="text-[10px] font-medium text-slate-400 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded shrink-0">Otomatis</span>
                                </div>
                                <ul class="space-y-2.5 text-xs text-slate-700 dark:text-slate-300">
                                    <li class="flex items-center space-x-2 truncate">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-600 shrink-0"></span>
                                        <span class="truncate"><?= $d['transaksi'] > 0 ? '<b>' . (int)$d['transaksi'] . ' transaksi</b> berhasil' : 'Belum ada transaksi hari ini' ?></span>
                                    </li>
                                    <?php if ($d['transaksi'] > 0): ?>
                                    <li class="flex items-center space-x-2 truncate">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-600 shrink-0"></span>
                                        <span class="truncate">Rata-rata transaksi <b><?= $h($rp($d['rata_rata_transaksi'])) ?></b></span>
                                    </li>
                                    <?php endif; ?>
                                    <li class="flex items-center space-x-2 truncate">
                                        <span class="w-1.5 h-1.5 rounded-full <?= $stok['total'] > 0 ? 'bg-amber-500' : 'bg-emerald-500' ?> shrink-0"></span>
                                        <span class="truncate"><?= $stok['total'] > 0 ? '<b>' . (int)$stok['total'] . ' item</b> hampir / sudah habis' : 'Stok aman, tidak ada yang menipis' ?></span>
                                    </li>
                                    <li class="flex items-center space-x-2 truncate">
                                        <span class="w-1.5 h-1.5 rounded-full <?= $pesanan_aktif_total > 0 ? 'bg-amber-500' : 'bg-emerald-500' ?> shrink-0"></span>
                                        <span class="truncate"><?= $pesanan_aktif_total > 0
                                            ? '<b>' . (int)$d['pesanan_aktif']['menunggu'] . ' pesanan</b> menunggu, <b>' . (int)$d['pesanan_aktif']['diproses'] . '</b> diproses'
                                            : 'Tidak ada pesanan yang menunggu' ?></span>
                                    </li>
                                    <?php if ($d['cabang_tertinggi'] !== null): ?>
                                    <li class="flex items-center space-x-2 truncate">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                                        <span class="truncate">Cabang <b><?= $h($d['cabang_tertinggi']['nama']) ?></b> omzet tertinggi hari ini</span>
                                    </li>
                                    <?php elseif ($d['produk_terlaris']): ?>
                                    <li class="flex items-center space-x-2 truncate">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                                        <span class="truncate">Terlaris 30 hari: <b><?= $h($d['produk_terlaris'][0]['nama']) ?></b></span>
                                    </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                            <div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800">
                                <p class="text-[11px] text-slate-400 dark:text-slate-500 truncate">Owner bisa membaca kondisi bisnis dalam beberapa detik.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions: tautan ke halaman PHP di halaman-owner/halaman-toko (hanya yang boleh dibuka akun ini) -->
                <div class="min-w-0">
                    <h3 class="text-sm font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-3">Aksi Cepat Operasional</h3>
                    <div id="quick-actions-grid" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                        <?php foreach ($aksi_utama as $a): ?>
                        <a href="<?= $h($link($a[1])) ?>" class="<?= $kls_aksi ?>">
                            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold group-hover:scale-110 transition shrink-0">
                                <i class="fa-solid <?= $h($a[2]) ?>"></i>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-bold text-slate-900 dark:text-white truncate"><?= $h($a[3]) ?></div>
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 truncate"><?= $h($a[4]) ?></div>
                            </div>
                        </a>
                        <?php endforeach; ?>
                        <button type="button" onclick="bukaModalLainnya()" class="bg-indigo-50 dark:bg-indigo-950/40 p-4 rounded-2xl border border-indigo-200 dark:border-indigo-800 hover:bg-indigo-100 transition group flex items-center space-x-3 text-left min-w-0 col-span-2 sm:col-span-1 premium-hover">
                            <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center font-bold group-hover:scale-110 transition shrink-0 shadow-sm">
                                <i class="fa-solid fa-ellipsis"></i>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-bold text-indigo-900 dark:text-indigo-300 truncate">Lainnya</div>
                                <div class="text-[10px] text-indigo-600 dark:text-indigo-400 truncate">Aksi tambahan</div>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Peringatan Stok -->
                <?php if ($stok['total'] > 0): ?>
                <div class="bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900/50 rounded-2xl p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm min-w-0 premium-hover">
                    <div class="flex items-center space-x-3 min-w-0 flex-1">
                        <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-900/50 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h4 class="text-sm font-bold text-amber-900 dark:text-amber-300 truncate">Peringatan Stok Menipis!</h4>
                            <p class="text-xs text-amber-700 dark:text-amber-400">
                                Terdapat <?= (int)$stok['total'] ?> item (<?= (int)$stok['produk'] ?> produk bersisa &le; <?= $batas_tipis ?>, <?= (int)$stok['bahan_habis'] ?> bahan baku habis) di cabang ini<?= $stok['contoh'] ? ': ' . $h(implode(', ', $stok['contoh'])) . ($stok['total'] > count($stok['contoh']) ? ', dll.' : '.') : '.' ?>
                            </p>
                        </div>
                    </div>
                    <?php if ($nav_tampil('bahan_baku.php')): ?>
                    <a href="<?= $h($link('produk-inventaris/bahan_baku.php')) ?>" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold rounded-xl shadow-sm transition shrink-0 w-full sm:w-auto text-center">
                        Kelola Stok Sekarang
                    </a>
                    <?php elseif ($nav_tampil('produk.php')): ?>
                    <a href="<?= $h($link('produk-inventaris/produk.php')) ?>" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold rounded-xl shadow-sm transition shrink-0 w-full sm:w-auto text-center">
                        Lihat Produk
                    </a>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <div class="bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-900/50 rounded-2xl p-4 flex items-center gap-3 shadow-sm min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <p class="text-xs font-semibold text-emerald-800 dark:text-emerald-300">Stok aman: tidak ada produk yang menipis dan tidak ada bahan baku yang habis di cabang ini.</p>
                </div>
                <?php endif; ?>

                <!-- Bagian Bawah Dashboard -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <div class="space-y-6 min-w-0">
                        <!-- Widget Kasir & Staf -->
                        <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover min-w-0">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-base font-bold text-slate-900 dark:text-white truncate">Kasir &amp; Staf</h3>
                                <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/40 px-2.5 py-1 rounded-full shrink-0"><?= (int)$staf_aktif ?> akun aktif</span>
                            </div>
                            <div id="kasir-container" class="space-y-3">
                                <?php if (!$d['staf']): ?>
                                <div class="py-6 text-center space-y-2">
                                    <div class="text-slate-300 dark:text-slate-700 text-2xl"><i class="fa-solid fa-user-slash"></i></div>
                                    <p class="text-xs font-medium text-slate-600 dark:text-slate-400">Belum ada kasir atau staf di toko ini.</p>
                                    <?php if ($nav_tampil('staf.php')): ?>
                                    <a href="<?= $h($link('operasional/staf.php')) ?>" class="inline-block text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Tambah staf &rarr;</a>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                <?php foreach ($d['staf'] as $s):
                                    $kata = preg_split('/\s+/', trim($s['nama'])) ?: [''];
                                    $inisial = strtoupper(substr($kata[0], 0, 1)) . (count($kata) > 1 ? strtoupper(substr(end($kata), 0, 1)) : '');
                                    $aktif_s = $s['status_akun'] === 'aktif';
                                ?>
                                <div class="flex items-center justify-between p-2 rounded-xl bg-slate-50 dark:bg-slate-800/50 min-w-0">
                                    <div class="flex items-center space-x-3 min-w-0 flex-1">
                                        <div class="relative shrink-0">
                                            <div class="w-9 h-9 rounded-full bg-indigo-100 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-xs"><?= $h($inisial) ?></div>
                                            <span class="absolute bottom-0 right-0 w-2.5 h-2.5 <?= $aktif_s ? 'bg-emerald-500' : 'bg-slate-400' ?> border-2 border-white dark:border-slate-900 rounded-full"></span>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate"><?= $h($s['nama']) ?></div>
                                            <div class="text-[10px] text-slate-500 dark:text-slate-400 truncate"><?= $h($label_peran[$s['role']] ?? $s['role']) ?> &bull; <?= (int)$s['pesanan_hari_ini'] ?> pesanan hari ini</div>
                                        </div>
                                    </div>
                                    <span class="text-[10px] font-semibold <?= $aktif_s ? 'text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950' : 'text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-800' ?> px-2 py-0.5 rounded shrink-0"><?= $aktif_s ? 'Aktif' : 'Nonaktif' ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Widget Produk Terlaris -->
                        <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover min-w-0">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-base font-bold text-slate-900 dark:text-white truncate">Produk Terlaris</h3>
                                <span class="text-xs text-indigo-600 dark:text-indigo-400 font-semibold shrink-0">Top 3 &middot; 30 hari</span>
                            </div>
                            <div id="produk-terlaris-container" class="space-y-3">
                                <?php if (!$d['produk_terlaris']): ?>
                                <div class="py-6 text-center space-y-2">
                                    <div class="text-slate-300 dark:text-slate-700 text-2xl"><i class="fa-solid fa-box-open"></i></div>
                                    <p class="text-xs font-medium text-slate-600 dark:text-slate-400">Belum ada penjualan dalam 30 hari terakhir.</p>
                                </div>
                                <?php endif; ?>
                                <?php foreach ($d['produk_terlaris'] as $i => $p): ?>
                                <div class="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 min-w-0">
                                    <div class="flex items-center space-x-3 min-w-0 flex-1">
                                        <span class="text-lg shrink-0"><?= $medali[$i] ?? '' ?></span>
                                        <div class="min-w-0 flex-1">
                                            <div class="text-xs font-bold text-slate-900 dark:text-white truncate"><?= $h($p['nama']) ?></div>
                                            <div class="text-[10px] text-slate-500 truncate"><?= $h($p['kategori'] ?? 'Tanpa kategori') ?></div>
                                        </div>
                                    </div>
                                    <span class="text-xs font-extrabold text-indigo-600 dark:text-indigo-400 shrink-0"><?= number_format($p['terjual'], 0, ',', '.') ?> terjual</span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Widget Transaksi Terbaru -->
                    <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover flex flex-col justify-between min-w-0">
                        <div class="min-w-0">
                            <div class="flex items-center justify-between mb-4 gap-2">
                                <h3 class="text-base font-bold text-slate-900 dark:text-white truncate">Transaksi Terbaru</h3>
                                <?php if ($nav_tampil('riwayat_transaksi.php')): ?>
                                <a href="<?= $h($link('transaksi/riwayat_transaksi.php')) ?>" class="text-xs text-indigo-600 dark:text-indigo-400 font-semibold hover:underline truncate shrink-0">Lihat Semua</a>
                                <?php endif; ?>
                            </div>

                            <div id="transaksi-container" class="min-w-0">
                                <?php if (!$d['transaksi_terbaru']): ?>
                                <div class="py-8 text-center space-y-3">
                                    <div class="w-14 h-14 mx-auto bg-slate-100 dark:bg-slate-800 text-slate-400 rounded-full flex items-center justify-center text-xl shadow-inner">
                                        <i class="fa-solid fa-receipt"></i>
                                    </div>
                                    <div class="space-y-1">
                                        <p class="text-xs font-bold text-slate-700 dark:text-slate-300">Belum ada transaksi.</p>
                                        <p class="text-[11px] text-slate-400">Transaksi baru akan muncul di sini setelah dibayar di Kasir.</p>
                                    </div>
                                </div>
                                <?php else: ?>
                                <div class="divide-y divide-slate-100 dark:divide-slate-800">
                                    <?php foreach ($d['transaksi_terbaru'] as $t): ?>
                                    <div class="py-2.5 flex items-center justify-between min-w-0">
                                        <div class="flex items-center space-x-3 min-w-0 flex-1">
                                            <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-xs font-bold shrink-0">
                                                <i class="fa-solid <?= $h($ikon_akun[$t['jenis_akun'] ?? ''] ?? 'fa-receipt') ?>"></i>
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <div class="text-xs font-bold text-slate-900 dark:text-white truncate <?= $t['batal'] ? 'line-through opacity-60' : '' ?>"><?= $h($t['nomor_invoice']) ?></div>
                                                <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate"><?= $h($t['akun'] ?? 'Akun dihapus') ?> &bull; <?= $h($waktu_transaksi($t['waktu'])) ?><?= $t['batal'] ? ' &bull; <span class="text-red-500">Dibatalkan</span>' : '' ?></div>
                                            </div>
                                        </div>
                                        <span class="text-xs font-bold text-slate-900 dark:text-white shrink-0 ml-2 <?= $t['batal'] ? 'line-through opacity-60' : '' ?>"><?= $h($rp($t['total'])) ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 text-center">
                            <span class="text-[11px] text-slate-400 truncate block"><i class="fa-solid fa-shield-halved mr-1 text-indigo-600 dark:text-indigo-400"></i> Dibaca langsung dari database</span>
                        </div>
                    </div>

                    <!-- Widget Aktivitas Terbaru -->
                    <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover flex flex-col justify-between min-w-0">
                        <div class="min-w-0">
                            <div class="flex items-center justify-between mb-4 min-w-0">
                                <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2 truncate">
                                    <i class="fa-solid fa-clock-rotate-left text-indigo-600 shrink-0"></i> <span class="truncate">Aktivitas Terbaru</span>
                                </h3>
                                <span class="text-[10px] text-slate-400 shrink-0"><?= count($d['aktivitas']) ?> Aktivitas</span>
                            </div>
                            <div id="aktivitas-container" class="space-y-3 text-xs min-w-0">
                                <?php if (!$d['aktivitas']): ?>
                                <div class="py-6 text-center space-y-2">
                                    <div class="text-slate-300 dark:text-slate-700 text-2xl"><i class="fa-solid fa-circle-info"></i></div>
                                    <p class="text-xs font-medium text-slate-600 dark:text-slate-400">Belum ada aktivitas.</p>
                                </div>
                                <?php endif; ?>
                                <?php foreach ($d['aktivitas'] as $i => $a): ?>
                                <div class="flex items-start space-x-3 <?= $i < count($d['aktivitas']) - 1 ? 'pb-2.5 border-b border-slate-100 dark:border-slate-800' : '' ?> min-w-0">
                                    <span class="font-mono text-indigo-600 dark:text-indigo-400 font-semibold shrink-0"><?= $h($a['waktu']) ?></span>
                                    <span class="text-slate-600 dark:text-slate-300 truncate flex-1" title="<?= $h($a['teks']) ?>"><?= $h($a['teks']) ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 text-center">
                            <span class="text-[11px] text-slate-400 truncate block">Dari riwayat pesanan, stok, dan transaksi</span>
                        </div>
                    </div>
                </div>

                <!-- Arus Kas & Enterprise KPI -->
                <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover space-y-6 min-w-0">
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800 gap-4 min-w-0">
                        <div class="min-w-0 flex-1">
                            <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2 truncate">
                                <i class="fa-solid fa-wallet text-indigo-600 shrink-0"></i> <span class="truncate">Arus Kas Operasional Harian</span>
                            </h3>
                           
                        </div>
                        <?php if ($nav_tampil('akun_pembayaran.php')): ?>
                        <a href="<?= $h($link('keuangan/akun_pembayaran.php')) ?>" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline shrink-0">Kelola Akun Kas &amp; Bank &rarr;</a>
                        <?php endif; ?>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/50 min-w-0">
                            <span class="text-xs text-slate-500 dark:text-slate-400 font-medium truncate block">Total Uang Masuk (Kasir + Transfer)</span>
                            <div class="text-lg sm:text-xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 truncate"><?= $h($rp($d['uang_masuk'])) ?></div>
                            <span class="text-[10px] text-slate-400 mt-1 block truncate"><?= (int)$d['transaksi'] ?> transaksi sukses tercatat</span>
                        </div>
                        <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/50 min-w-0">
                            <span class="text-xs text-slate-500 dark:text-slate-400 font-medium truncate block">Pengeluaran Operasional / Belanja</span>
                            <div class="text-lg sm:text-xl font-extrabold text-red-600 dark:text-red-400 mt-1 truncate"><?= $h($rp($d['pengeluaran'])) ?></div>
                            <span class="text-[10px] text-slate-400 mt-1 block truncate"><?= $d['jumlah_pengeluaran'] > 0 ? (int)$d['jumlah_pengeluaran'] . ' pengeluaran hari ini' : 'Belum ada pengeluaran hari ini' ?></span>
                        </div>
                        <div class="p-4 rounded-xl bg-indigo-50/50 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/50 min-w-0">
                            <span class="text-xs text-indigo-900 dark:text-indigo-300 font-semibold truncate block">Saldo Kas Semua Akun</span>
                            <div id="saldo-bersih-widget" class="text-lg sm:text-xl font-extrabold text-indigo-600 dark:text-indigo-400 mt-1 truncate"><?= $h($rp($d['saldo_kas'])) ?></div>
                            <span class="text-[10px] text-indigo-700 dark:text-indigo-400 mt-1 block truncate">Gabungan <?= (int)$d['jumlah_akun'] ?> akun pembayaran</span>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-100 dark:border-slate-800 min-w-0">
                        <h4 class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-3 truncate">Enterprise KPI &amp; Performa Cabang</h4>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 text-center">
                            <div class="p-3 bg-slate-50 dark:bg-slate-800/40 rounded-xl min-w-0">
                                <div class="text-[11px] text-slate-500 truncate">Average Order Value</div>
                                <div class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white mt-1 truncate"><?= $d['transaksi'] > 0 ? $h($rp($d['rata_rata_transaksi'])) : '&mdash;' ?></div>
                            </div>
                            <div class="p-3 bg-slate-50 dark:bg-slate-800/40 rounded-xl min-w-0">
                                <div class="text-[11px] text-slate-500 truncate">Customer Hari Ini</div>
                                <div class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white mt-1 truncate"><?= (int)$d['pelanggan']['pesanan'] ?> Orang</div>
                            </div>
                            <div class="p-3 bg-slate-50 dark:bg-slate-800/40 rounded-xl min-w-0" title="Dari pelanggan yang namanya diisi (bukan Pelanggan Umum): berapa persen yang sudah pernah memesan sebelum hari ini">
                                <div class="text-[11px] text-slate-500 truncate">Repeat Customer</div>
                                <div class="text-xs sm:text-sm font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 truncate"><?= $d['persen_kembali'] === null ? '&mdash;' : $h($desimal($d['persen_kembali'], 0)) . '%' ?></div>
                            </div>
                            <div class="p-3 bg-slate-50 dark:bg-slate-800/40 rounded-xl min-w-0" title="Porsi omzet hari ini: non-tunai (bank, e-wallet, QRIS) berbanding tunai">
                                <div class="text-[11px] text-slate-500 truncate">Non-Tunai vs Tunai</div>
                                <div class="text-xs sm:text-sm font-extrabold text-indigo-600 dark:text-indigo-400 mt-1 truncate"><?= $d['bayar']['persen_non_tunai'] === null ? '&mdash;' : $h($desimal($d['bayar']['persen_non_tunai'], 0)) . '% : ' . $h($desimal(100 - $d['bayar']['persen_non_tunai'], 0)) . '%' ?></div>
                            </div>
                            <div class="p-3 bg-slate-50 dark:bg-slate-800/40 rounded-xl min-w-0" title="Jam dengan transaksi terbanyak dalam 30 hari terakhir">
                                <div class="text-[11px] text-slate-500 truncate">Jam Teramai</div>
                                <div class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white mt-1 truncate"><?= $d['jam_teramai'] === null ? '&mdash;' : $h(sprintf('%02d:00 - %02d:00', $d['jam_teramai']['jam'], ($d['jam_teramai']['jam'] + 1) % 24)) ?></div>
                            </div>
                            <div class="p-3 bg-slate-50 dark:bg-slate-800/40 rounded-xl min-w-0">
                                <div class="text-[11px] text-slate-500 truncate">Margin Keuntungan</div>
                                <div class="text-xs sm:text-sm font-extrabold <?= ($d['margin_persen'] ?? 0) >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' ?> mt-1 truncate"><?= $d['margin_persen'] === null ? '&mdash;' : $h($desimal($d['margin_persen'])) . '%' ?></div>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-400 mt-3">Laba dan margin adalah laba kas (omzet dikurangi pengeluaran); harga pokok produk belum dicatat di database. Customer Hari Ini = jumlah pesanan yang sudah dibayar hari ini.</p>
                    </div>
                </div>

            </main>

    <!-- Modal "Lainnya": semua halaman toko lain yang boleh dibuka akun ini -->
    <div id="modal-lainnya" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl max-w-md w-full p-6 border border-slate-200 dark:border-slate-800 shadow-2xl space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Aksi Cepat Lainnya</h3>
                <button type="button" onclick="tutupModalLainnya()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" aria-label="Tutup">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <button type="button" onclick="tutupModalLainnya(); bukaModalLaporan('xlsx')" class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition text-left flex items-center space-x-3 min-w-0">
                    <i class="fa-solid fa-print text-indigo-600 shrink-0"></i>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-bold text-slate-900 dark:text-white truncate">Unduh Laporan</div>
                        <div class="text-[10px] text-slate-500 truncate">Excel &amp; PDF</div>
                    </div>
                </button>
                <?php if ($tampil_multi): ?>
                <a href="<?= $h($tujuan_multi) ?>" class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition text-left flex items-center space-x-3 min-w-0">
                    <i class="fa-solid fa-layer-group text-indigo-600 shrink-0"></i>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-bold text-slate-900 dark:text-white truncate">Semua Cabang</div>
                        <div class="text-[10px] text-slate-500 truncate">Kelola outlet</div>
                    </div>
                </a>
                <?php endif; ?>
                <?php foreach ($aksi_lain as $a): ?>
                <a href="<?= $h($link($a[1])) ?>" class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition text-left flex items-center space-x-3 min-w-0">
                    <i class="fa-solid <?= $h($a[2]) ?> text-indigo-600 shrink-0"></i>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-bold text-slate-900 dark:text-white truncate"><?= $h($a[3]) ?></div>
                        <div class="text-[10px] text-slate-500 truncate"><?= $h($a[4]) ?></div>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

<?php
$laporan_mode = 'toko';
$laporan_toko_id = (int)$active_toko_id;
$laporan_toko_nama = $nama_toko_aktif;
require __DIR__ . '/../../../include/halaman-owner/modal_laporan.php';
?>
    <script>
        window.DASHBOARD_TOKO = <?= json_encode([
            'tokoId' => (int)$active_toko_id,
            'endpoint' => $base_proyek . '/process/toko/dashboard_process.php',
            'grafikAwal' => $grafik_awal
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    </script>
    <script src="<?= $h($base_proyek) ?>/assets/js/halaman-owner/dashboard_toko.js?v=<?= (int)(@filemtime(__DIR__ . '/../../../assets/js/halaman-owner/dashboard_toko.js') ?: 1) ?>"></script>

<?php require_once __DIR__ . '/../../../include/halaman-owner/footer.php'; ?>
