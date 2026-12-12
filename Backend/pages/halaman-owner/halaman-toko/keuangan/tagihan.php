<?php
// pages/halaman-owner/halaman-toko/keuangan/tagihan.php
//
// Tagihan toko aktif: HUTANG (kita berutang), PIUTANG (orang berutang ke kita), dan BIAYA OPERASIONAL. Desain: tagihan.html.
// Data dibaca & ditulis lewat process/keuangan/tagihan_process.php (JSON) oleh assets/js/halaman-owner/tagihan.js.
//
// Aturan kas (App\Services\Keuangan\TagihanService):
//   - hutang diterima MASUK ke akun pembayaran -> uang masuk; tidak lewat akun -> tidak ada mutasi.
//   - piutang yang uangnya KELUAR dari akun -> uang keluar; tidak keluar (mis. pelanggan berhutang di Kasir) -> tidak ada mutasi.
//   - membayar hutang / biaya = uang keluar; menerima cicilan piutang = uang masuk. Selalu lewat akun pembayaran (dicatat di mutasi kas).
//   - piutang dari Kasir ("Berhutang") dibuat otomatis oleh Kasir dan membawa nama + nomor telepon pelanggan.
// Perlu migrasi (berurutan): database/migrations/keuangan/tagihan/migrasi_tagihan_hutang_piutang_13-11-2026.sql, lalu
// migrasi_gabung_tagihan_18-11-2026.sql (riwayat pembayaran dilebur ke tabel tagihan; tabel tagihan_pembayaran tidak dipakai lagi).

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!'); window.location.href='../dashboard.php';</script>";
    exit;
}

// Token CSRF yang sama dengan halaman Transaksi / Mutasi Kas.
if (empty($_SESSION['kasir_csrf_token'])) {
    $_SESSION['kasir_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['kasir_csrf_token'];
$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/tagihan.js') ?: 1;
$json_aman = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$kelas_input = 'w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">Tagihan, Hutang & Piutang</h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Catat hutang usaha, piutang pelanggan, dan biaya rutin. Uang hanya bergerak bila memang lewat akun pembayaran.</p>
        </div>
        <button type="button" id="tgTambah" class="hidden shrink-0 h-10 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs inline-flex items-center gap-2 shadow-sm">
            <i class="fa-solid fa-plus"></i> Tambah Tagihan
        </button>
    </div>

    <div id="tgGalat" class="hidden p-4 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 text-xs"></div>

    <div id="tgSkema" class="hidden flex p-4 rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 text-xs items-start gap-2">
        <i class="fa-solid fa-triangle-exclamation text-base shrink-0 mt-0.5"></i>
        <span>Tabel tagihan belum siap. Jalankan <code class="font-mono">migrasi_normalisasi_02-12-2026.sql</code>
            (folder database/migrations/normalisasi)
            di phpMyAdmin, lalu muat ulang halaman ini.</span>
    </div>

    <!-- Kartu ringkasan -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs text-slate-400 font-medium">Sisa Hutang Kita</span>
                <span class="w-9 h-9 rounded-xl bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400 flex items-center justify-center text-sm"><i class="fa-solid fa-arrow-up-right-from-square"></i></span>
            </div>
            <h3 id="tgSisaHutang" class="text-lg sm:text-xl font-extrabold text-rose-600 dark:text-rose-400 mt-2 truncate">-</h3>
            <div id="tgNHutang" class="text-[10px] text-slate-400 mt-0.5">&nbsp;</div>
        </div>
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs text-slate-400 font-medium">Sisa Piutang Kita</span>
                <span class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-sm"><i class="fa-solid fa-hand-holding-dollar"></i></span>
            </div>
            <h3 id="tgSisaPiutang" class="text-lg sm:text-xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-2 truncate">-</h3>
            <div id="tgNPiutang" class="text-[10px] text-slate-400 mt-0.5">&nbsp;</div>
        </div>
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs text-slate-400 font-medium">Biaya Belum Dibayar</span>
                <span class="w-9 h-9 rounded-xl bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 flex items-center justify-center text-sm"><i class="fa-solid fa-file-invoice-dollar"></i></span>
            </div>
            <h3 id="tgSisaOps" class="text-lg sm:text-xl font-extrabold text-amber-600 dark:text-amber-400 mt-2 truncate">-</h3>
            <div id="tgNOps" class="text-[10px] text-slate-400 mt-0.5">&nbsp;</div>
        </div>
        <button type="button" id="tgKartuLewat" class="text-left bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm hover:border-rose-300 dark:hover:border-rose-800 transition">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs text-slate-400 font-medium">Lewat Tenggat</span>
                <span class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 flex items-center justify-center text-sm"><i class="fa-solid fa-bell"></i></span>
            </div>
            <h3 id="tgLewat" class="text-lg sm:text-xl font-extrabold text-slate-900 dark:text-white mt-2">-</h3>
            <div class="text-[10px] text-slate-400 mt-0.5">Ketuk untuk menyaring</div>
        </button>
    </div>

    <!-- Daftar -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-100 dark:border-slate-800 space-y-3">
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar">
                <button type="button" data-jenis="" class="tg-jenis shrink-0 px-4 py-2 rounded-xl text-xs font-bold transition">Semua</button>
                <button type="button" data-jenis="hutang" class="tg-jenis shrink-0 px-4 py-2 rounded-xl text-xs font-bold transition">Hutang</button>
                <button type="button" data-jenis="piutang" class="tg-jenis shrink-0 px-4 py-2 rounded-xl text-xs font-bold transition">Piutang</button>
                <button type="button" data-jenis="operasional" class="tg-jenis shrink-0 px-4 py-2 rounded-xl text-xs font-bold transition">Biaya Operasional</button>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <div class="relative flex-1">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400"><i class="fa-solid fa-magnifying-glass text-xs"></i></span>
                    <input type="search" id="tgCari" autocomplete="off" placeholder="Cari nama tagihan, pihak, atau nomor telepon..."
                        class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl pl-9 pr-3 py-2.5 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <select id="tgStatus" class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="aktif">Belum lunas</option>
                    <option value="lunas">Lunas</option>
                    <option value="">Semua status</option>
                </select>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-400 font-semibold border-b border-slate-100 dark:border-slate-800 uppercase tracking-wider text-[10px]">
                        <th class="py-3 px-4">Tagihan / Pihak</th>
                        <th class="py-3 px-4">Jenis</th>
                        <th class="py-3 px-4">Tenggat</th>
                        <th class="py-3 px-4 text-right">Total / Sisa</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody id="tgTabel" class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                    <tr><td colspan="6" class="py-6 text-center text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat tagihan...</td></tr>
                </tbody>
            </table>
        </div>
    </div>

</main>

<!-- ===== MODAL TAMBAH / UBAH ===== -->
<div id="tgModal" class="tg-modal fixed inset-0 z-[100] hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-lg p-6 space-y-4 max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 id="tgModalJudul" class="font-bold text-sm sm:text-base text-slate-900 dark:text-white">Tambah Tagihan</h3>
            <button type="button" data-tutup="tgModal" aria-label="Tutup" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="tgForm" class="space-y-4 text-xs" novalidate>
            <input type="hidden" id="tgId" value="0">
            <div id="tgFormGalat" class="hidden p-3 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300"></div>
            <div id="tgFormKunci" class="hidden p-3 rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/30 text-amber-800 dark:text-amber-300 text-[11px]"></div>

            <div>
                <span class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis</span>
                <div class="grid grid-cols-3 gap-2" id="tgJenisPilih">
                    <button type="button" data-pilih="hutang" class="tg-pilih h-10 rounded-xl text-[11px] font-bold border transition">Hutang<span class="block text-[9px] font-normal opacity-70">kita berutang</span></button>
                    <button type="button" data-pilih="piutang" class="tg-pilih h-10 rounded-xl text-[11px] font-bold border transition">Piutang<span class="block text-[9px] font-normal opacity-70">orang berutang</span></button>
                    <button type="button" data-pilih="operasional" class="tg-pilih h-10 rounded-xl text-[11px] font-bold border transition">Biaya<span class="block text-[9px] font-normal opacity-70">listrik, sewa...</span></button>
                </div>
            </div>

            <div>
                <label for="tgNama" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Tagihan</label>
                <input type="text" id="tgNama" maxlength="255" placeholder="Contoh: Hutang bahan ke Toko Makmur / Listrik bulan ini" class="<?= $kelas_input ?>">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="tgPihak" id="tgPihakLabel" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pihak</label>
                    <input type="text" id="tgPihak" maxlength="255" placeholder="Nama pihak terkait" class="<?= $kelas_input ?>">
                </div>
                <div>
                    <label for="tgTelp" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Telepon</label>
                    <input type="tel" id="tgTelp" maxlength="20" inputmode="tel" placeholder="Opsional" class="<?= $kelas_input ?>">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="tgPokok" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nominal Pokok (Rp)</label>
                    <input type="number" id="tgPokok" min="1" step="1" inputmode="numeric" placeholder="Contoh: 1500000" class="<?= $kelas_input ?>">
                </div>
                <div>
                    <label for="tgBunga" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Bunga Flat (%)</label>
                    <input type="number" id="tgBunga" min="0" max="100" step="0.01" inputmode="decimal" value="0" class="<?= $kelas_input ?>">
                </div>
            </div>
            <p id="tgTotalHint" class="-mt-2 text-[11px] text-slate-400"></p>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="tgTenggat" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tenggat Waktu</label>
                    <input type="date" id="tgTenggat" class="<?= $kelas_input ?>">
                </div>
                <div>
                    <label for="tgFrekuensi" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berulang</label>
                    <select id="tgFrekuensi" class="<?= $kelas_input ?>">
                        <option value="sekali">Sekali saja</option>
                        <option value="harian">Setiap hari</option>
                        <option value="mingguan">Setiap minggu</option>
                        <option value="bulanan">Setiap bulan</option>
                        <option value="enam_bulan">Setiap 6 bulan</option>
                        <option value="tahunan">Setiap tahun</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="tgKet" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Keterangan</label>
                <input type="text" id="tgKet" maxlength="500" placeholder="Opsional" class="<?= $kelas_input ?>">
            </div>

            <!-- Pergerakan kas awal: hanya untuk hutang / piutang baru -->
            <div id="tgKasBox" class="hidden rounded-xl border border-slate-200 dark:border-slate-700 p-3 space-y-2">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" id="tgCatatKas" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span><span id="tgKasJudul" class="block font-bold text-slate-800 dark:text-slate-200"></span>
                        <span id="tgKasKet" class="text-[11px] text-slate-500 dark:text-slate-400"></span></span>
                </label>
                <div id="tgKasAkunWrap" class="hidden">
                    <select id="tgKasAkun" class="<?= $kelas_input ?>"></select>
                    <p id="tgKasSaldo" class="mt-1 text-[11px] text-slate-400"></p>
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                <button type="button" data-tutup="tgModal" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">Batal</button>
                <button type="submit" id="tgSimpan" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-md disabled:opacity-60">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- ===== MODAL BAYAR / TERIMA ===== -->
<div id="tgModalBayar" class="tg-modal fixed inset-0 z-[110] hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-md p-6 space-y-4 max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 id="tgBayarJudul" class="font-bold text-sm sm:text-base text-slate-900 dark:text-white">Bayar Tagihan</h3>
            <button type="button" data-tutup="tgModalBayar" aria-label="Tutup" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="tgFormBayar" class="space-y-4 text-xs" novalidate>
            <input type="hidden" id="tgBayarId" value="0">
            <div id="tgBayarGalat" class="hidden p-3 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300"></div>

            <div id="tgBayarRingkas" class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-800 space-y-1"></div>

            <div>
                <label for="tgBayarNominal" id="tgBayarNominalLabel" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nominal (Rp)</label>
                <div class="flex gap-2">
                    <input type="number" id="tgBayarNominal" min="1" step="1" inputmode="numeric" class="<?= $kelas_input ?>">
                    <button type="button" id="tgBayarLunas" class="shrink-0 px-3 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-bold text-[11px]">Lunasi</button>
                </div>
            </div>

            <div>
                <label for="tgBayarAkun" id="tgBayarAkunLabel" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Akun Pembayaran</label>
                <select id="tgBayarAkun" class="<?= $kelas_input ?>"></select>
                <p id="tgBayarAkunHint" class="mt-1 text-[11px] text-slate-400"></p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="tgBayarTanggal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal</label>
                    <input type="date" id="tgBayarTanggal" class="<?= $kelas_input ?>">
                </div>
                <div>
                    <label for="tgBayarKet" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Keterangan</label>
                    <input type="text" id="tgBayarKet" maxlength="255" placeholder="Opsional" class="<?= $kelas_input ?>">
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                <button type="button" data-tutup="tgModalBayar" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">Batal</button>
                <button type="submit" id="tgBayarSimpan" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold shadow-md disabled:opacity-60">Catat</button>
            </div>
        </form>
    </div>
</div>

<!-- ===== MODAL DETAIL ===== -->
<div id="tgModalDetail" class="tg-modal fixed inset-0 z-[100] hidden flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm">
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-lg p-6 space-y-4 max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
            <h3 id="tgDetailJudul" class="font-bold text-sm sm:text-base text-slate-900 dark:text-white truncate">Detail Tagihan</h3>
            <button type="button" data-tutup="tgModalDetail" aria-label="Tutup" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500 shrink-0"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="tgDetailIsi" class="text-xs space-y-4"></div>
    </div>
</div>

<!-- Toast -->
<div id="tgToast" role="status" aria-live="polite"
    class="fixed top-5 right-5 z-[130] max-w-[90vw] bg-slate-900 text-white px-4 py-3 rounded-xl shadow-xl text-xs font-medium transform -translate-y-[200%] transition-transform duration-300 flex items-center gap-2">
    <i id="tgToastIkon" class="fa-solid fa-circle-check text-emerald-400"></i>
    <span id="tgToastPesan">Notifikasi</span>
</div>

<script>
window.TAGIHAN_CFG = {
    tokoId: <?= (int)$active_toko_id ?>,
    csrf: <?= json_encode($csrf, $json_aman) ?>,
    endpoint: <?= json_encode($base_proyek . '/process/keuangan/tagihan_process.php', $json_aman) ?>,
    halamanAkun: <?= json_encode($base_toko . '/keuangan/akun_pembayaran.php', $json_aman) ?>
};
</script>
<script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/halaman-owner/tagihan.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
