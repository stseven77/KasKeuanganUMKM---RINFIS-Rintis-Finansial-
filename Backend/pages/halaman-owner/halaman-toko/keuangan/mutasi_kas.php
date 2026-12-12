<?php
// pages/halaman-owner/halaman-toko/keuangan/mutasi_kas.php
//
// Mutasi Kas toko aktif: riwayat semua uang masuk / keluar. Desain: mutasi_kas.html.
// Data dibaca & ditulis lewat process/keuangan/mutasi_kas_process.php (JSON) oleh
// assets/js/halaman-owner/mutasi_kas.js; cari, filter jenis, dan halaman dikerjakan di server.
//
// Dua macam baris:
//   - dari PENJUALAN (pembayaran / pembatalan di Kasir): terkunci, tidak bisa diedit.
//   - MANUAL (dicatat dari tombol "Catat Mutasi Kas"): bisa diedit (hanya owner).
// Setiap mutasi menggeser saldo akun (lihat AkunPembayaranRepository::ubahSaldo).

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

// Hanya menentukan tampilan awal (tombol); server menegakkan aturan yang sama di endpoint.
$boleh_kelola = in_array($role_user, $role_pemilik, true);

$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/mutasi_kas.js') ?: 1;
$json_aman = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<!-- =========================================================
     MAIN CONTENT
========================================================= -->
<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">

    <div id="mkGalat" class="hidden p-4 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 text-xs"></div>

    <div id="mkPeringatan" class="hidden flex p-4 rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 text-xs items-start gap-2">
        <i class="fa-solid fa-triangle-exclamation text-base shrink-0 mt-0.5"></i>
        <span>Kolom <b>keterangan</b> belum ada di tabel mutasi_kas, jadi mencatat dan mengubah mutasi dinonaktifkan sementara. Jalankan
            <code class="font-mono">database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</span>
    </div>

    <?php if (!$boleh_kelola): ?>
        <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-100/60 dark:bg-slate-900 text-slate-600 dark:text-slate-300 text-xs flex items-center gap-2">
            <i class="fa-solid fa-lock text-slate-400"></i>
            Anda dapat melihat riwayat mutasi kas. Hanya owner yang dapat mencatat atau mengubah mutasi.
        </div>
    <?php endif; ?>

    <!-- Statistik Singkat Ringkasan Kas -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">
            <div class="min-w-0">
                <span class="text-xs text-slate-400 font-medium block">Total Saldo Aktif Semua Akun</span>
                <h3 id="mkSaldo" class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white mt-1 truncate">-</h3>
            </div>
            <div class="w-12 h-12 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-lg border border-indigo-100 dark:border-indigo-900/50 shrink-0">
                <i class="fa-solid fa-wallet"></i>
            </div>
        </div>
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">
            <div class="min-w-0">
                <span class="text-xs text-slate-400 font-medium block">Uang Masuk (Hari Ini)</span>
                <h3 id="mkMasuk" class="text-lg sm:text-xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 truncate">-</h3>
            </div>
            <div class="w-12 h-12 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-lg border border-emerald-100 dark:border-emerald-900/50 shrink-0">
                <i class="fa-solid fa-arrow-trend-up"></i>
            </div>
        </div>
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">
            <div class="min-w-0">
                <span class="text-xs text-slate-400 font-medium block">Uang Keluar (Hari Ini)</span>
                <h3 id="mkKeluar" class="text-lg sm:text-xl font-extrabold text-red-600 dark:text-red-400 mt-1 truncate">-</h3>
            </div>
            <div class="w-12 h-12 rounded-xl bg-red-50 dark:bg-red-950/60 text-red-600 dark:text-red-400 flex items-center justify-center text-lg border border-red-100 dark:border-red-900/50 shrink-0">
                <i class="fa-solid fa-arrow-trend-down"></i>
            </div>
        </div>
    </div>

    <!-- Bagian Tabel Mutasi & Log Riwayat -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
        <!-- Filter & Pencarian Bar -->
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4">
            <div class="flex items-center space-x-2">
                <div class="relative flex-1 sm:w-72">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <i class="fa-solid fa-magnifying-glass text-xs"></i>
                    </span>
                    <input type="search" id="mkCari" autocomplete="off" placeholder="Cari keterangan, akun, atau ID..." class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl pl-9 pr-4 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <select id="mkFilterJenis" class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">Semua Jenis</option>
                    <option value="masuk">Uang Masuk</option>
                    <option value="keluar">Uang Keluar</option>
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" id="mkTambah" class="<?= $boleh_kelola ? '' : 'hidden ' ?>px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs flex items-center justify-center gap-2 shadow-sm transition disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="fa-solid fa-plus text-xs"></i> Catat Mutasi Kas
                </button>
            </div>
        </div>

        <!-- Tabel Log Riwayat Mutasi -->
        <!-- Kotak tabel setinggi 6 baris data (gulir vertikal + horizontal bila perlu; tabel_gulir.js, 26-11-2026) -->
        <div class="tabel-gulir" data-tabel-gulir="6" data-lebar-min="56rem">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-400 font-semibold border-b border-slate-100 dark:border-slate-800 uppercase tracking-wider text-[10px]">
                        <th class="py-3 px-4">Waktu / ID</th>
                        <th class="py-3 px-4">Akun / Rekening / Laci</th>
                        <th class="py-3 px-4">Keterangan / Transaksi</th>
                        <th class="py-3 px-4">Oleh</th>
                        <th class="py-3 px-4">Jenis</th>
                        <th class="py-3 px-4 text-right">Nominal</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="mkTabel" class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                    <tr><td colspan="7" class="py-6 text-center text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat riwayat mutasi kas...</td></tr>
                </tbody>
            </table>
        </div>

        <!-- Halaman -->
        <div id="mkHalaman" class="hidden p-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3">
            <div id="mkInfoHalaman" class="text-[11px] text-slate-400"></div>
            <div class="flex items-center gap-1.5">
                <button type="button" id="mkSebelum" class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 disabled:opacity-40" aria-label="Halaman sebelumnya"><i class="fa-solid fa-chevron-left text-xs"></i></button>
                <span id="mkNomorHalaman" class="px-3 text-xs font-bold text-slate-600 dark:text-slate-300"></span>
                <button type="button" id="mkSesudah" class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 disabled:opacity-40" aria-label="Halaman berikutnya"><i class="fa-solid fa-chevron-right text-xs"></i></button>
            </div>
        </div>
    </div>

</main>

<!-- MODAL CATAT / UBAH MUTASI KAS -->
<div id="mkModal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm opacity-0 pointer-events-none transition-all duration-300">
    <div id="mkModalBox" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-md p-6 transform scale-95 transition-all duration-300 space-y-4 max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 id="mkModalJudul" class="font-bold text-sm sm:text-base text-slate-900 dark:text-white">Catat Mutasi Kas Baru</h3>
            <button type="button" id="mkTutup" aria-label="Tutup" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500 hover:text-slate-700">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="mkForm" class="space-y-4 text-xs" novalidate>
            <input type="hidden" id="mkId" value="0">

            <div id="mkFormGalat" class="hidden p-3 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300"></div>

            <div>
                <label for="mkAkun" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pilih Akun / Dompet / Laci Kas</label>
                <select id="mkAkun" required class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500"></select>
                <p id="mkSaldoHint" class="mt-1 text-[11px] text-slate-400"></p>
            </div>
            <div>
                <label for="mkJenisInput" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Mutasi</label>
                <select id="mkJenisInput" required class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="masuk">Uang Masuk (+)</option>
                    <option value="keluar">Uang Keluar (-)</option>
                </select>
            </div>
            <div>
                <label for="mkNominal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nominal (Rp)</label>
                <input type="number" id="mkNominal" required min="0.01" step="0.01" inputmode="decimal" placeholder="Contoh: 150000" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500" data-rupiah="desimal">
            </div>
            <div>
                <label for="mkKeterangan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Keterangan / Catatan</label>
                <input type="text" id="mkKeterangan" required maxlength="255" placeholder="Contoh: Penjualan Langsung / Pembelian ATK Toko" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                <button type="button" id="mkBatal" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">Batal</button>
                <button type="submit" id="mkSimpan" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-md disabled:opacity-60">Simpan Mutasi</button>
            </div>
        </form>
    </div>
</div>

<!-- Toast Notification -->
<div id="mkToast" role="status" aria-live="polite"
    class="fixed top-5 right-5 z-[130] max-w-[90vw] bg-slate-900 text-white px-4 py-3 rounded-xl shadow-xl text-xs font-medium transform -translate-y-[200%] transition-transform duration-300 flex items-center gap-2">
    <i id="mkToastIkon" class="fa-solid fa-circle-check text-emerald-400"></i>
    <span id="mkToastPesan">Notifikasi</span>
</div>

<script>
window.MUTASI_CFG = {
    tokoId: <?= (int)$active_toko_id ?>,
    csrf: <?= json_encode($csrf, $json_aman) ?>,
    endpoint: <?= json_encode($base_proyek . '/process/keuangan/mutasi_kas_process.php', $json_aman) ?>,
    halamanAkun: <?= json_encode($base_toko . '/keuangan/akun_pembayaran.php', $json_aman) ?>
};
</script>
<script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/halaman-owner/mutasi_kas.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
