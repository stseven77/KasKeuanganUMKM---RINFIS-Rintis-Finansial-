<?php
// pages/halaman-owner/halaman-toko/transaksi/riwayat_transaksi.php
//
// Riwayat Transaksi toko. Desain: riwayat_transaksi.html.
// Data diambil lewat process/transaksi/riwayat_process.php (JSON) oleh
// assets/js/halaman-owner/riwayat_transaksi.js: filter, urutan, dan halaman dikerjakan di server
// (aman untuk ribuan transaksi). Status "Dibatalkan" berasal dari status pemesanannya (batal).

ob_start();
require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!');window.location.href='../dashboard.php';</script>";
    exit;
}

if (empty($_SESSION['kasir_csrf_token'])) {
    $_SESSION['kasir_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['kasir_csrf_token'];
$akun_list = [];

try {
    $akun_list = (new \App\Repositories\Transaksi\TransaksiRepository($pdo))->akunToko((int)$active_toko_id);
} catch (Throwable $e) {
    error_log('riwayat_transaksi (akun): ' . $e->getMessage());
}

function rt_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/riwayat_transaksi.js') ?: 1;
$struk_versi = @filemtime(__DIR__ . '/../../../../assets/js/umum/struk.js') ?: 1;
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-5">

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">Riwayat Transaksi</h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Semua pembayaran yang tercatat: lihat detail, cetak ulang struk, atau batalkan transaksi yang belum dimasak.</p>
        </div>
        <button type="button" id="rtSegarkan" class="shrink-0 h-10 px-4 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold hover:border-indigo-300 transition">
            <i class="fa-solid fa-rotate mr-1.5"></i> Segarkan
        </button>
    </div>

    <div id="rtGalat" class="hidden p-4 rounded-2xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 text-xs"></div>

    <!-- Ringkasan -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Transaksi</div>
            <div id="rtSumTotal" class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white mt-1">-</div>
        </div>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Penjualan</div>
            <div id="rtSumJual" class="text-xl sm:text-2xl font-black text-indigo-600 dark:text-indigo-300 mt-1">-</div>
        </div>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Transaksi Hari Ini</div>
            <div id="rtSumHariIni" class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white mt-1">-</div>
        </div>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Pembayaran Tunai</div>
            <div id="rtSumTunai" class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white mt-1">-</div>
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 sm:p-5 shadow-sm space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="relative lg:col-span-2">
                <span class="absolute inset-y-0 left-0 flex items-center pl-4 pointer-events-none text-slate-400"><i class="fa-solid fa-magnifying-glass text-sm"></i></span>
                <input type="search" id="rtCari" autocomplete="off" placeholder="Cari invoice, pelanggan, atau nama produk..."
                    class="w-full bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl pl-11 pr-4 py-2.5 text-xs text-slate-900 dark:text-white outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/10">
            </div>

            <select id="rtTanggal" class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white outline-none">
                <option value="hari_ini">Hari ini</option>
                <option value="kemarin">Kemarin</option>
                <option value="7_hari">7 hari terakhir</option>
                <option value="30_hari">30 hari terakhir</option>
                <option value="semua">Semua waktu</option>
                <option value="custom">Pilih tanggal...</option>
            </select>

            <select id="rtAkun" class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white outline-none">
                <option value="">Semua metode</option>
                <?php foreach ($akun_list as $a): ?>
                    <option value="<?= (int)$a['id'] ?>"><?= rt_h($a['nama_akun']) ?></option>
                <?php endforeach; ?>
            </select>

            <select id="rtStatus" class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white outline-none">
                <option value="">Semua status</option>
                <option value="berhasil">Berhasil</option>
                <option value="dibatalkan">Dibatalkan</option>
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <div id="rtRentangCustom" class="hidden flex items-center gap-2">
                <input type="date" id="rtMulai" class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white outline-none">
                <span class="text-xs text-slate-400">s/d</span>
                <input type="date" id="rtAkhir" class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white outline-none">
            </div>

            <div class="ml-auto flex items-center gap-2">
                <span class="text-[11px] text-slate-400">Urutkan</span>
                <select id="rtUrut" class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white outline-none">
                    <option value="terbaru">Terbaru</option>
                    <option value="terlama">Terlama</option>
                    <option value="terbesar">Nominal terbesar</option>
                    <option value="terkecil">Nominal terkecil</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Tabel (desktop) -->
    <div class="hidden md:block bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
        <!-- Kotak tabel setinggi 6 baris data (gulir vertikal + horizontal bila perlu; tabel_gulir.js, 26-11-2026) -->
        <div class="tabel-gulir" data-tabel-gulir="6" data-lebar-min="60rem">
            <table class="w-full text-left">
                <thead class="bg-slate-50 dark:bg-slate-800/50 text-[11px] font-black text-slate-500 uppercase tracking-wider">
                    <tr>
                        <th class="px-5 py-3">Invoice</th>
                        <th class="px-5 py-3">Waktu</th>
                        <th class="px-5 py-3">Pelanggan</th>
                        <th class="px-5 py-3">Kasir</th>
                        <th class="px-5 py-3">Metode</th>
                        <th class="px-5 py-3 text-right">Total</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="rtTabel" class="divide-y divide-slate-100 dark:divide-slate-800 text-xs"></tbody>
            </table>
        </div>
    </div>

    <!-- Kartu (mobile) -->
    <div id="rtKartu" class="md:hidden space-y-3"></div>

    <div id="rtKosong" class="hidden py-16 text-center">
        <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center text-xl"><i class="fa-solid fa-receipt"></i></div>
        <div class="mt-4 text-sm font-bold text-slate-700 dark:text-slate-200">Tidak ada transaksi</div>
        <div class="text-xs text-slate-400 mt-1">Ubah filter atau rentang tanggal.</div>
    </div>

    <div id="rtMemuat" class="py-16 text-center text-xs text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat transaksi...</div>

    <!-- Halaman -->
    <div id="rtHalaman" class="hidden flex items-center justify-between gap-3">
        <div id="rtInfoHalaman" class="text-[11px] text-slate-400"></div>
        <div class="flex items-center gap-1.5">
            <button type="button" id="rtSebelum" class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 disabled:opacity-40" aria-label="Halaman sebelumnya"><i class="fa-solid fa-chevron-left text-xs"></i></button>
            <span id="rtNomorHalaman" class="px-3 text-xs font-bold text-slate-600 dark:text-slate-300"></span>
            <button type="button" id="rtSesudah" class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 disabled:opacity-40" aria-label="Halaman berikutnya"><i class="fa-solid fa-chevron-right text-xs"></i></button>
        </div>
    </div>
</main>

<!-- Modal detail -->
<div id="rtModal" class="fixed inset-0 z-[100] hidden opacity-0 pointer-events-none bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5 transition-opacity">
    <div class="w-full max-w-lg bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800 shrink-0">
            <div class="min-w-0">
                <h3 id="rtDetailJudul" class="font-black text-sm sm:text-base text-slate-900 dark:text-white truncate">Detail Transaksi</h3>
                <p id="rtDetailSub" class="text-[11px] text-slate-400 truncate"></p>
            </div>
            <button type="button" id="rtTutup" aria-label="Tutup" class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 shrink-0"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="rtDetailIsi" class="p-5 space-y-4 text-xs overflow-y-auto flex-1 min-h-0"></div>
        <div id="rtDetailAksi" class="px-5 py-4 border-t border-slate-100 dark:border-slate-800 flex flex-wrap justify-end gap-2 shrink-0"></div>
    </div>
</div>

<div id="rtToast" role="status" aria-live="polite"
    class="fixed top-5 right-5 z-[130] max-w-[90vw] bg-slate-900 text-white px-4 py-3 rounded-xl shadow-xl text-xs font-medium transform -translate-y-[200%] transition-transform duration-300 flex items-center gap-2">
    <i id="rtToastIkon" class="fa-solid fa-circle-check text-emerald-400"></i>
    <span id="rtToastPesan">Notifikasi</span>
</div>

<script>
window.RIWAYAT_CFG = {
    tokoId: <?= (int)$active_toko_id ?>,
    csrf: <?= json_encode($csrf) ?>,
    endpoint: <?= json_encode($base_proyek . '/process/transaksi/riwayat_process.php') ?>
};
</script>
<script src="<?= rt_h($base_proyek) ?>/assets/js/umum/struk.js?v=<?= (int)$struk_versi ?>"></script>
<script src="<?= rt_h($base_proyek) ?>/assets/js/halaman-owner/riwayat_transaksi.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
