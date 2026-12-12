<?php
// pages/halaman-owner/halaman-toko/produk-inventaris/transaksi_bahan_baku.php
//
// Transaksi Bahan Baku toko aktif (10-12-2026): catat pembelian / masuk bahan baku dalam satu nota, beserta uang keluarnya
// di Mutasi Kas. Data dibaca & ditulis lewat process/produk-inventaris/transaksi_bahan_baku_process.php (JSON) oleh
// assets/js/halaman-owner/transaksi_bahan_baku.js; filter periode dan pencarian dikerjakan di server.
//
// Batasan: nota tidak bisa diedit atau dihapus. Stok bertambah hanya lewat nota ini (tombol tambah stok di Bahan Baku sudah dihapus).

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!'); window.location.href='../dashboard.php';</script>";
    exit;
}

// Token CSRF yang sama dengan halaman Transaksi (Sesi::tokenCsrf membaca kunci ini).
if (empty($_SESSION['kasir_csrf_token'])) {
    $_SESSION['kasir_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['kasir_csrf_token'];

// Hanya menentukan tampilan awal; server menegakkan aturan yang sama di endpoint.
$boleh_kelola = in_array($role_user, $role_pemilik, true);

$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/transaksi_bahan_baku.js') ?: 1;
$json_aman = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<!-- =========================================================
     MAIN CONTENT
========================================================= -->
<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">

    <div id="tbbGalat" class="hidden p-4 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 text-xs"></div>

    <?php if (!$boleh_kelola): ?>
        <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-100/60 dark:bg-slate-900 text-slate-600 dark:text-slate-300 text-xs flex items-center gap-2">
            <i class="fa-solid fa-lock text-slate-400"></i>
            Anda dapat melihat transaksi bahan baku. Hanya owner, owner cabang, dan penjaga pusat yang dapat mencatat pembelian atau memasukkan stok.
        </div>
    <?php endif; ?>

    <div class="p-4 rounded-xl border border-indigo-100 dark:border-indigo-900/40 bg-indigo-50/60 dark:bg-indigo-950/20 text-indigo-800 dark:text-indigo-200 text-xs flex items-start gap-2">
        <i class="fa-solid fa-circle-info mt-0.5"></i>
        <span>Setiap nota mencatat pembelian bahan baku dan uang keluar dari akun pembayaran yang dipilih. Stok bahan bertambah bila nota
            dicatat sebagai <b>langsung masuk stok</b>, atau lewat tombol <b>Masukkan ke stok</b> saat barang sudah diterima.
            Nota yang sudah dicatat tidak bisa diubah atau dihapus.</span>
    </div>

    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">

        <!-- Filter & pencarian -->
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-4">
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-1">
                <div class="relative flex-1 sm:w-72">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <i class="fa-solid fa-magnifying-glass text-xs"></i>
                    </span>
                    <input type="search" id="tbbCari" autocomplete="off" placeholder="Cari nomor nota atau pihak..." class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl pl-9 pr-4 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <select id="tbbPeriode" aria-label="Periode" class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">Semua Periode</option>
                    <option value="bulan_ini">Bulan Ini</option>
                    <option value="bulan_lalu">Bulan Lalu</option>
                    <option value="tahun_ini">Tahun Ini</option>
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="tbbTambah" class="<?= $boleh_kelola ? '' : 'hidden ' ?>px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs flex items-center justify-center gap-2 shadow-sm transition disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="fa-solid fa-plus text-xs"></i> Buat Transaksi
                </button>
            </div>
        </div>

        <!-- Kotak tabel setinggi 6 baris data (gulir vertikal + horizontal bila perlu; tabel_gulir.js) -->
        <div class="tabel-gulir" data-tabel-gulir="6" data-lebar-min="56rem">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-400 font-semibold border-b border-slate-100 dark:border-slate-800 uppercase tracking-wider text-[10px]">
                        <th class="py-3 px-4">Nota / Tanggal</th>
                        <th class="py-3 px-4">Pihak</th>
                        <th class="py-3 px-4">Akun Pembayaran</th>
                        <th class="py-3 px-4 text-center">Bahan</th>
                        <th class="py-3 px-4 text-right">Total</th>
                        <th class="py-3 px-4">Status Stok</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="tbbTabel" class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                    <tr><td colspan="7" class="py-6 text-center text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat transaksi bahan baku...</td></tr>
                </tbody>
            </table>
        </div>

        <!-- Halaman -->
        <div id="tbbHalaman" class="hidden p-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3">
            <div id="tbbInfoHalaman" class="text-[11px] text-slate-400"></div>
            <div class="flex items-center gap-1.5">
                <button type="button" id="tbbSebelum" class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 disabled:opacity-40" aria-label="Halaman sebelumnya"><i class="fa-solid fa-chevron-left text-xs"></i></button>
                <span id="tbbNomorHalaman" class="px-3 text-xs font-bold text-slate-600 dark:text-slate-300"></span>
                <button type="button" id="tbbSesudah" class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 disabled:opacity-40" aria-label="Halaman berikutnya"><i class="fa-solid fa-chevron-right text-xs"></i></button>
            </div>
        </div>
    </div>

</main>

<!-- MODAL BUAT TRANSAKSI BAHAN BAKU -->
<div id="tbbModal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm opacity-0 pointer-events-none transition-all duration-300">
    <div id="tbbModalBox" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-2xl p-6 transform scale-95 transition-all duration-300 space-y-4 max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 class="font-bold text-sm sm:text-base text-slate-900 dark:text-white">Transaksi Bahan Baku Baru</h3>
            <button type="button" id="tbbTutupForm" aria-label="Tutup" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500 hover:text-slate-700">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="tbbForm" class="space-y-4 text-xs" novalidate>
            <div id="tbbFormGalat" class="hidden p-3 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300"></div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="tbbNomor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Nota *</label>
                    <input type="text" id="tbbNomor" required maxlength="100" autocomplete="off" placeholder="Contoh: NT-0001" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label for="tbbTanggal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal *</label>
                    <input type="date" id="tbbTanggal" required class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label for="tbbPihak" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pemasok / Penjual</label>
                    <input type="text" id="tbbPihak" maxlength="255" placeholder="Contoh: Toko Sumber Rejeki" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label for="tbbAkun" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Dibayar dari Akun *</label>
                    <select id="tbbAkun" required class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500"></select>
                    <p id="tbbAkunHint" class="mt-1 text-[11px] text-slate-400"></p>
                </div>
            </div>

            <div>
                <span class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Langsung masuk stok?</span>
                <div class="flex flex-col sm:flex-row gap-2">
                    <label class="flex-1 flex items-start gap-2 p-3 rounded-xl border border-slate-200 dark:border-slate-700 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50/60 dark:has-[:checked]:bg-indigo-950/30">
                        <input type="radio" name="tbbMasuk" value="ya" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                        <span><span class="font-semibold text-slate-800 dark:text-slate-200 block">Ya, langsung masuk</span><span class="text-[11px] text-slate-400">Stok bahan bertambah sekarang.</span></span>
                    </label>
                    <label class="flex-1 flex items-start gap-2 p-3 rounded-xl border border-slate-200 dark:border-slate-700 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50/60 dark:has-[:checked]:bg-indigo-950/30">
                        <input type="radio" name="tbbMasuk" value="belum" checked class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                        <span><span class="font-semibold text-slate-800 dark:text-slate-200 block">Belum</span><span class="text-[11px] text-slate-400">Stok belum bertambah; masukkan nanti dari detail nota.</span></span>
                    </label>
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="font-semibold text-slate-700 dark:text-slate-300">Bahan Baku yang Dibeli *</span>
                    <button type="button" id="tbbTambahBaris" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline">+ Tambah Baris</button>
                </div>
                <div id="tbbBaris" class="space-y-2"></div>
                <p class="mt-2 text-[11px] text-slate-400">Jumlah ditulis dalam satuan bahan baku itu (tanpa konversi). Harga satuan 0 boleh untuk barang bonus.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                <div class="sm:col-span-2">
                    <label for="tbbCatatan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan</label>
                    <input type="text" id="tbbCatatan" maxlength="500" placeholder="Opsional" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div class="sm:text-right">
                    <span class="block text-[11px] text-slate-400">Total nota</span>
                    <span id="tbbTotal" class="block text-lg font-extrabold text-slate-900 dark:text-white">Rp 0</span>
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                <button type="button" id="tbbBatal" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">Batal</button>
                <button type="submit" id="tbbSimpan" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-md disabled:opacity-60">Simpan Transaksi</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL DETAIL TRANSAKSI -->
<div id="tbbDetail" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm opacity-0 pointer-events-none transition-all duration-300">
    <div id="tbbDetailBox" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-2xl p-6 transform scale-95 transition-all duration-300 space-y-4 max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 id="tbbDetailJudul" class="font-bold text-sm sm:text-base text-slate-900 dark:text-white">Detail Transaksi</h3>
            <button type="button" id="tbbTutupDetail" aria-label="Tutup" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500 hover:text-slate-700">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div id="tbbDetailIsi" class="space-y-4 text-xs"></div>

        <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <p class="text-[11px] text-slate-400">Nota tidak bisa diubah atau dihapus.</p>
            <div class="flex justify-end gap-2">
                <button type="button" id="tbbMasukStok" class="hidden px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold shadow-md disabled:opacity-60">
                    <i class="fa-solid fa-truck-ramp-box mr-1"></i> Masukkan ke stok
                </button>
                <button type="button" id="tbbTutupDetail2" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Toast -->
<div id="tbbToast" role="status" aria-live="polite"
    class="fixed top-5 right-5 z-[130] max-w-[90vw] bg-slate-900 text-white px-4 py-3 rounded-xl shadow-xl text-xs font-medium transform -translate-y-[200%] transition-transform duration-300 flex items-center gap-2">
    <i id="tbbToastIkon" class="fa-solid fa-circle-check text-emerald-400"></i>
    <span id="tbbToastPesan">Notifikasi</span>
</div>

<script>
window.TBB_CFG = {
    tokoId: <?= (int)$active_toko_id ?>,
    csrf: <?= json_encode($csrf, $json_aman) ?>,
    endpoint: <?= json_encode($base_proyek . '/process/produk-inventaris/transaksi_bahan_baku_process.php', $json_aman) ?>,
    halamanBahan: <?= json_encode($base_toko . '/produk-inventaris/bahan_baku.php', $json_aman) ?>,
    halamanAkun: <?= json_encode($base_toko . '/keuangan/akun_pembayaran.php', $json_aman) ?>,
    bisaKelola: <?= $boleh_kelola ? 'true' : 'false' ?>
};
</script>
<script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/halaman-owner/transaksi_bahan_baku.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
