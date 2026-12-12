<?php
// pages/halaman-owner/halaman-toko/transaksi/antrian_pesanan.php
//
// Antrian Pesanan (pesanan masuk dari QR Order / halaman publik). Hanya baca. Data dimuat lewat
// process/transaksi/antrian_pesanan_process.php oleh assets/js/halaman-owner/antrian_pesanan.js (tab Proses disegarkan otomatis ~25 detik).

ob_start();
require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!');window.location.href='../dashboard.php';</script>";
    exit;
}

$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/antrian_pesanan.js') ?: 1;
$hari_ini = date('Y-m-d');
$kelas_input = 'bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white outline-none focus:border-indigo-500';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-5">

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">Antrian Pesanan</h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Pesanan yang masuk lewat QR Order: sedang diproses, berhasil menjadi pesanan, atau gagal. Halaman ini hanya untuk dilihat.</p>
        </div>
        <button type="button" id="apSegarkan" class="shrink-0 h-10 px-4 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold hover:border-indigo-300 transition">
            <i class="fa-solid fa-rotate mr-1.5"></i> Segarkan
        </button>
    </div>

    <div id="apGalat" class="hidden p-4 rounded-2xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 text-xs"></div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
            <div class="relative sm:col-span-2">
                <span class="absolute inset-y-0 left-0 flex items-center pl-4 pointer-events-none text-slate-400"><i class="fa-solid fa-magnifying-glass text-sm"></i></span>
                <input type="search" id="apCari" autocomplete="off" placeholder="Cari nama, telepon, atau kode lacak..." class="w-full pl-11 pr-4 <?= $kelas_input ?>">
            </div>
            <input type="date" id="apMulai" value="<?= $hari_ini ?>" max="<?= $hari_ini ?>" aria-label="Dari tanggal" class="<?= $kelas_input ?>">
            <input type="date" id="apAkhir" value="<?= $hari_ini ?>" max="<?= $hari_ini ?>" aria-label="Sampai tanggal" class="<?= $kelas_input ?>">
        </div>

        <div class="flex flex-wrap gap-2" role="tablist">
            <button type="button" data-tab="proses" class="ap-tab px-4 h-9 rounded-xl text-xs font-bold border">Proses <span data-jml="proses" class="ml-1 opacity-70">0</span></button>
            <button type="button" data-tab="berhasil" class="ap-tab px-4 h-9 rounded-xl text-xs font-bold border">Berhasil <span data-jml="berhasil" class="ml-1 opacity-70">0</span></button>
            <button type="button" data-tab="gagal" class="ap-tab px-4 h-9 rounded-xl text-xs font-bold border">Gagal <span data-jml="gagal" class="ml-1 opacity-70">0</span></button>
        </div>
    </div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
        <div class="tabel-gulir" data-tabel-gulir="8" data-lebar-min="64rem">
            <table class="w-full text-left">
                <thead class="bg-slate-50 dark:bg-slate-800/50 text-[11px] font-black text-slate-500 uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3">Masuk</th>
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Pelanggan</th>
                        <th class="px-4 py-3 text-right">Item</th>
                        <th class="px-4 py-3">Isi Pesanan</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Pesan</th>
                        <th class="px-4 py-3">Pesanan</th>
                    </tr>
                </thead>
                <tbody id="apTabel" class="divide-y divide-slate-100 dark:divide-slate-800 text-xs"></tbody>
            </table>
        </div>
    </div>

    <div id="apKosong" class="hidden py-12 text-center text-xs text-slate-400">Tidak ada antrian pada tab dan tanggal ini.</div>
    <div id="apMemuat" class="py-12 text-center text-xs text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat antrian...</div>
    <div id="apCatatan" class="hidden text-[11px] text-slate-400 text-center">Hanya sebagian baris ditampilkan; persempit tanggal atau gunakan pencarian.</div>
</main>

<script>
window.ANTRIAN_CFG = {
    tokoId: <?= (int)$active_toko_id ?>,
    endpoint: <?= json_encode($base_proyek . '/process/transaksi/antrian_pesanan_process.php') ?>,
    polling: 25000
};
</script>
<script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/halaman-owner/antrian_pesanan.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
