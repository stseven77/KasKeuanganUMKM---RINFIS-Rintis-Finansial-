<?php
// pages/halaman-owner/halaman-toko/transaksi/daftar_pesanan.php
//
// Daftar Pesanan & Kitchen Display (dapur). Desain: daftar_pesanan.html.
// Isi halaman diambil lewat process/transaksi/pesanan_process.php (JSON) dan diperbarui otomatis
// (polling ringan, tanpa muat ulang) oleh assets/js/halaman-owner/daftar_pesanan.js.
//
// Alur dapur (13-11-2026): per ITEM, bukan per pesanan. Item: Menunggu -> [Atur Bahan] -> Proses (stok & bahan resep item
// itu berkurang) -> Selesai. Pesanan otomatis "diproses" saat item pertamanya diproses dan "selesai" bila SEMUA itemnya
// selesai. Dua tampilan: Per Item (papan item makanan / minuman) dan Per Pesanan (pesanan siapa saja + rincian itemnya).
// Pesanan "bayar nanti" / "berhutang" tetap bisa dimasak; pembayarannya lewat Kasir (Pesanan Pelanggan) atau Tagihan (piutang).

ob_start();
require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!');window.location.href='../dashboard.php';</script>";
    exit;
}

// Token CSRF halaman Transaksi (sama dengan kasir.php)
if (empty($_SESSION['kasir_csrf_token'])) {
    $_SESSION['kasir_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['kasir_csrf_token'];
$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/daftar_pesanan.js') ?: 1;
?>

<style>
.dp-kartu { animation: dpMasuk .2s ease-out; }
@keyframes dpMasuk { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
.dp-baru { box-shadow: 0 0 0 3px rgba(99, 102, 241, .45); }
.dp-modal { transition: opacity .2s ease; }
</style>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-5">

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">Daftar Pesanan & Kitchen Display</h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Papan status pesanan untuk dapur dan karyawan. Diperbarui otomatis, tanpa muat ulang.</p>
        </div>

        <span id="dpStatusKoneksi" class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 text-[10px] font-extrabold border border-emerald-500/20">
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Langsung
        </span>
    </div>

    <div id="dpGalat" class="hidden p-4 rounded-2xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 text-xs"></div>

    <!-- Pengalih tampilan: Per Item (dapur) / Per Pesanan (siapa saja + rincian). Hanya untuk tab aktif. -->
    <div id="dpTampil" class="flex items-center justify-between gap-3 flex-wrap">
        <div class="inline-flex p-1 rounded-xl bg-slate-100 dark:bg-slate-800 gap-1">
            <button type="button" data-tampil="item" class="dp-tampil px-3.5 py-2 rounded-lg text-xs font-bold transition bg-white dark:bg-slate-700 text-indigo-600 dark:text-indigo-300 shadow-sm"><i class="fa-solid fa-utensils mr-1.5"></i>Per Item</button>
            <button type="button" data-tampil="pesanan" class="dp-tampil px-3.5 py-2 rounded-lg text-xs font-bold transition text-slate-500 dark:text-slate-400"><i class="fa-solid fa-receipt mr-1.5"></i>Per Pesanan</button>
        </div>
        <p class="text-[11px] text-slate-400">Angka di tab = jumlah <span id="dpSatuanHitung" class="font-bold">item</span>. Stok berkurang saat <b>item</b> diproses.</p>
    </div>

    <!-- Tab status -->
    <div class="flex items-center gap-2 overflow-x-auto no-scrollbar">
        <button type="button" data-tab="aktif" data-saring="" class="dp-tab shrink-0 px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-xs font-bold transition">
            Semua Aktif <span id="cntAktif" class="ml-1 opacity-80">0</span>
        </button>
        <button type="button" data-tab="aktif" data-saring="menunggu" class="dp-tab shrink-0 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold transition">
            Menunggu <span id="cntMenunggu" class="ml-1 opacity-80">0</span>
        </button>
        <button type="button" data-tab="aktif" data-saring="diproses" class="dp-tab shrink-0 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold transition">
            Diproses <span id="cntDiproses" class="ml-1 opacity-80">0</span>
        </button>
        <button type="button" data-tab="riwayat" data-saring="" class="dp-tab shrink-0 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold transition">
            <i class="fa-solid fa-clock-rotate-left mr-1"></i> Riwayat Pemesanan
        </button>
    </div>

    <!-- Cari + filter sumber -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 sm:p-5 shadow-sm flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
        <div class="relative w-full md:w-96">
            <span class="absolute inset-y-0 left-0 flex items-center pl-4 pointer-events-none text-slate-400">
                <i class="fa-solid fa-magnifying-glass text-sm"></i>
            </span>
            <input type="search" id="dpCari" autocomplete="off" placeholder="Cari nomor antrean, invoice, atau nama pelanggan..."
                class="w-full bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl pl-11 pr-4 py-2.5 text-xs text-slate-900 dark:text-white outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/10">
        </div>

        <div class="flex items-center gap-2 overflow-x-auto no-scrollbar">
            <button type="button" data-sumber="" class="dp-sumber shrink-0 px-3.5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold transition">Semua Sumber</button>
            <button type="button" data-sumber="qr_order" class="dp-sumber shrink-0 px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 text-xs font-semibold transition">QR Order</button>
            <button type="button" data-sumber="kasir" class="dp-sumber shrink-0 px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 text-xs font-semibold transition">Kasir</button>

            <select id="dpRentang" class="hidden shrink-0 bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white outline-none">
                <option value="hari_ini">Hari ini</option>
                <option value="7_hari">7 hari terakhir</option>
                <option value="30_hari">30 hari terakhir</option>
                <option value="semua">Semua</option>
            </select>
        </div>
    </div>

    <!-- Ringkasan perlu dikerjakan (tampilan Per Item) -->
    <div id="dpRingkasItem" class="hidden"></div>

    <!-- Kartu item / pesanan -->
    <div id="dpGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6"></div>

    <div id="dpKosong" class="hidden py-16 text-center">
        <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center text-xl">
            <i class="fa-solid fa-list-check"></i>
        </div>
        <div class="mt-4 text-sm font-bold text-slate-700 dark:text-slate-200">Tidak ada pesanan</div>
        <div class="text-xs text-slate-400 mt-1">Pesanan baru muncul di sini otomatis.</div>
    </div>

    <div id="dpMemuat" class="py-16 text-center text-xs text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat pesanan...</div>
</main>

<!-- ===== MODAL DETAIL ===== -->
<div id="dpModalDetail" class="dp-modal fixed inset-0 z-[100] hidden opacity-0 pointer-events-none bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5">
    <div class="w-full max-w-lg bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800 shrink-0">
            <div class="min-w-0">
                <h3 id="dpDetailJudul" class="font-black text-sm sm:text-base text-slate-900 dark:text-white truncate">Detail Pemesanan</h3>
                <p id="dpDetailSub" class="text-[11px] text-slate-400 truncate"></p>
            </div>
            <button type="button" data-tutup="dpModalDetail" aria-label="Tutup" class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 shrink-0">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div id="dpDetailIsi" class="p-5 space-y-4 text-xs overflow-y-auto flex-1 min-h-0"></div>

        <div id="dpDetailAksi" class="px-5 py-4 border-t border-slate-100 dark:border-slate-800 flex flex-wrap justify-end gap-2 shrink-0"></div>
    </div>
</div>

<!-- ===== MODAL ATUR BAHAN ===== -->
<div id="dpModalTakaran" class="dp-modal fixed inset-0 z-[110] hidden opacity-0 pointer-events-none bg-slate-950/70 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5">
    <div class="w-full max-w-xl bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-h-[92vh] flex flex-col">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 dark:border-slate-800 shrink-0">
            <div class="min-w-0">
                <h3 class="font-black text-sm sm:text-base text-slate-900 dark:text-white">Atur Bahan yang Dikurangi</h3>
                <p id="dpTakaranSub" class="text-[11px] text-slate-400 truncate"></p>
            </div>
            <button type="button" data-tutup="dpModalTakaran" aria-label="Tutup" class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 shrink-0">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="px-5 pt-4 text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed shrink-0">
            Takaran awal = resep produk x jumlah porsi. Ubah bila pesanan ini memakai bahan lebih / kurang dari biasanya.
            Yang tersimpan di sini yang dikurangi dari stok saat pesanan <strong>diproses</strong>. Jumlah 0 = bahan itu tidak dikurangi.
        </div>

        <div id="dpTakaranIsi" class="p-5 space-y-4 overflow-y-auto flex-1 min-h-0"></div>
    </div>
</div>

<div id="dpToast" role="status" aria-live="polite"
    class="fixed top-5 right-5 z-[130] max-w-[90vw] bg-slate-900 text-white px-4 py-3 rounded-xl shadow-xl text-xs font-medium transform -translate-y-[200%] transition-transform duration-300 flex items-center gap-2">
    <i id="dpToastIkon" class="fa-solid fa-circle-check text-emerald-400"></i>
    <span id="dpToastPesan">Notifikasi</span>
</div>

<script>
window.DAFTAR_PESANAN_CFG = {
    tokoId: <?= (int)$active_toko_id ?>,
    csrf: <?= json_encode($csrf) ?>,
    endpoint: <?= json_encode($base_proyek . '/process/transaksi/pesanan_process.php') ?>,
    interval: 5000
};
</script>
<script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/halaman-owner/daftar_pesanan.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
