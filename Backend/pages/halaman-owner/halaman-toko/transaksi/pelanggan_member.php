<?php
// pages/halaman-owner/halaman-toko/transaksi/pelanggan_member.php
//
// Daftar Pelanggan Member toko aktif (hanya baca). Data dimuat lewat process/transaksi/pelanggan_member_process.php
// oleh assets/js/halaman-owner/pelanggan_member.js. "Pembelian" = pemesanan berstatus selesai.

ob_start();
require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!');window.location.href='../dashboard.php';</script>";
    exit;
}

$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/pelanggan_member.js') ?: 1;
$kelas_input = 'bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white outline-none focus:border-indigo-500';
$kelas_kartu = 'bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-5">

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">Pelanggan Member</h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Daftar member toko ini beserta poin, jumlah pembelian (pesanan selesai), dan total belanjanya.</p>
        </div>
        <button type="button" id="pmSegarkan" class="shrink-0 h-10 px-4 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold hover:border-indigo-300 transition">
            <i class="fa-solid fa-rotate mr-1.5"></i> Segarkan
        </button>
    </div>

    <div id="pmGalat" class="hidden p-4 rounded-2xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 text-xs"></div>

    <div class="grid grid-cols-3 gap-3 sm:gap-4">
        <div class="<?= $kelas_kartu ?>">
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Jumlah Member</div>
            <div id="pmSumMember" class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white mt-1">-</div>
        </div>
        <div class="<?= $kelas_kartu ?>">
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Poin</div>
            <div id="pmSumPoin" class="text-xl sm:text-2xl font-black text-indigo-600 dark:text-indigo-300 mt-1">-</div>
        </div>
        <div class="<?= $kelas_kartu ?>">
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Pembelian</div>
            <div id="pmSumBeli" class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white mt-1">-</div>
        </div>
    </div>

    <div class="<?= $kelas_kartu ?> sm:p-5 grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="relative sm:col-span-2">
            <span class="absolute inset-y-0 left-0 flex items-center pl-4 pointer-events-none text-slate-400"><i class="fa-solid fa-magnifying-glass text-sm"></i></span>
            <input type="search" id="pmCari" autocomplete="off" placeholder="Cari nama, nomor telepon, atau kode member..." class="w-full pl-11 pr-4 <?= $kelas_input ?>">
        </div>
        <select id="pmUrut" class="<?= $kelas_input ?>">
            <option value="pembelian">Pembelian terbanyak</option>
            <option value="belanja">Total belanja terbesar</option>
            <option value="poin">Poin terbanyak</option>
            <option value="terakhir">Terakhir belanja</option>
            <option value="terbaru">Terbaru daftar</option>
            <option value="nama">Nama (A-Z)</option>
        </select>
    </div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
        <div class="tabel-gulir" data-tabel-gulir="8" data-lebar-min="58rem">
            <table class="w-full text-left">
                <thead class="bg-slate-50 dark:bg-slate-800/50 text-[11px] font-black text-slate-500 uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Nama</th>
                        <th class="px-4 py-3">Telepon</th>
                        <th class="px-4 py-3">Daftar</th>
                        <th class="px-4 py-3 text-right">Poin</th>
                        <th class="px-4 py-3 text-right">Pembelian</th>
                        <th class="px-4 py-3 text-right">Total Belanja</th>
                        <th class="px-4 py-3">Terakhir Belanja</th>
                    </tr>
                </thead>
                <tbody id="pmTabel" class="divide-y divide-slate-100 dark:divide-slate-800 text-xs"></tbody>
            </table>
        </div>
    </div>

    <div id="pmKosong" class="hidden py-12 text-center text-xs text-slate-400">Belum ada member yang cocok.</div>
    <div id="pmMemuat" class="py-12 text-center text-xs text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat member...</div>
    <div id="pmCatatan" class="hidden text-[11px] text-slate-400 text-center">Hanya sebagian member ditampilkan; gunakan pencarian untuk mempersempit.</div>
</main>

<script>
window.PELANGGAN_MEMBER_CFG = {
    tokoId: <?= (int)$active_toko_id ?>,
    endpoint: <?= json_encode($base_proyek . '/process/transaksi/pelanggan_member_process.php') ?>
};
</script>
<script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/halaman-owner/pelanggan_member.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
