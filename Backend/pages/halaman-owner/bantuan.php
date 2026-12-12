<?php
// pages/halaman-owner/bantuan.php
//
// Bantuan & RIFA AI. RIFA bukan sekadar FAQ: ia MENGANALISIS data toko aktif (penjualan, stok, kas, tagihan, dapur,
// pelanggan, staf, paket) dan menjelaskan cara memakai fitur. Pertanyaan dikirim ke process/bantuan/rifa_process.php
// (JSON, hanya baca); jawabannya (ringkasan, poin, tabel, grafik, saran, tautan) digambar assets/js/halaman-owner/rifa-ai.js.
// Terbuka untuk semua akun toko (HalamanService::UMUM), tetapi isi analisis dibatasi peran, akses halaman, dan paket.

require_once __DIR__ . '/../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!'); window.location.href='dashboard.php';</script>";
    exit;
}

if (empty($_SESSION['kasir_csrf_token'])) {
    $_SESSION['kasir_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['kasir_csrf_token'];
$js_versi = @filemtime(__DIR__ . '/../../assets/js/halaman-owner/rifa-ai.js') ?: 1;
$json_aman = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

// Tautan halaman yang boleh dibuka akun ini (RIFA menyarankan halaman terkait di tiap jawaban).
$peta_halaman = [];

foreach (\App\Services\Akses\HalamanService::KATALOG as $berkas_k => $info_k) {
    if ($akses->boleh($user_data, $berkas_k) && $akses->berkasAda($berkas_k)) {
        $peta_halaman[$berkas_k] = ['nama' => $info_k[0], 'url' => $base_proyek . '/pages/' . $info_k[2]];
    }
}

$topik = [
    ['Penjualan', 'fa-chart-line', 'indigo', ['Omzet minggu ini', 'Produk terlaris 30 hari terakhir', 'Produk yang kurang laku', 'Jam dan hari paling ramai', 'Penjualan per kategori']],
    ['Stok & Bahan', 'fa-boxes-stacked', 'amber', ['Stok yang akan habis', 'Bahan paling banyak terpakai', 'Daftar belanja bahan']],
    ['Keuangan', 'fa-wallet', 'emerald', ['Saldo semua akun', 'Arus kas bulan ini', 'Tagihan yang jatuh tempo', 'Siapa yang berhutang?']],
    ['Dapur & Pelanggan', 'fa-kitchen-set', 'rose', ['Pesanan aktif sekarang', 'Kecepatan dapur 7 hari terakhir', 'Rating pelanggan', 'Pelanggan paling sering']],
    ['Cara Pakai', 'fa-circle-question', 'violet', ['Cara pelanggan berhutang di Kasir', 'Cara membuat bahan baku punya resep', 'Cara mengatur akses staf', 'Cara kerja QR Order']],
];

$warna_topik = [
    'indigo' => 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300',
    'amber' => 'bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-300',
    'emerald' => 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-300',
    'rose' => 'bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300',
    'violet' => 'bg-violet-50 dark:bg-violet-950/40 text-violet-600 dark:text-violet-300',
];
?>

<main class="flex-1 max-w-5xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-4 sm:py-6 space-y-4">

    <section id="faq" class="bg-white dark:bg-slate-900 rounded-2xl border border-indigo-100 dark:border-slate-800 shadow-sm overflow-hidden">
        <div class="max-w-4xl mx-auto px-4 py-6 sm:p-6">
            <div class="text-center max-w-2xl mx-auto mb-5">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-indigo-50 dark:bg-slate-800 border border-indigo-200 dark:border-slate-700 text-indigo-700 dark:text-indigo-300 text-[11px] font-bold mb-3">
                    <i class="fa-solid fa-robot text-indigo-600 dark:text-indigo-400"></i> RIFA AI Assistant
                </span>
                <h2 class="text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight">Tanya apa saja soal toko Anda</h2>
                <p class="mt-1 text-slate-600 dark:text-slate-300 text-xs sm:text-sm">
                    RIFA membaca data toko aktif Anda untuk menganalisis penjualan, stok, kas, tagihan, dan dapur, serta menjelaskan cara memakai fitur.
                </p>
            </div>

            <div class="bg-gradient-to-b from-indigo-50/60 to-white dark:from-slate-800/80 dark:to-slate-900 rounded-2xl border border-indigo-200 dark:border-slate-700 shadow-md overflow-hidden flex flex-col h-[72vh] min-h-[28rem]">

                <div class="px-4 py-3 bg-white dark:bg-slate-800 border-b border-indigo-100 dark:border-slate-700 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="relative">
                            <div class="w-9 h-9 rounded-xl overflow-hidden bg-indigo-600 flex items-center justify-center text-white shadow-md border border-indigo-100 dark:border-slate-700">
                                <img src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/img/ai%20rifa/rifakece.png" alt="RIFA" class="w-full h-full object-cover" onerror="this.replaceWith(Object.assign(document.createElement('i'),{className:'fa-solid fa-robot text-sm'}))">
                            </div>
                            <span class="absolute bottom-0 right-0 w-2.5 h-2.5 bg-emerald-500 border-2 border-white dark:border-slate-800 rounded-full"></span>
                        </div>
                        <div>
                            <h3 class="text-xs sm:text-sm font-bold text-slate-900 dark:text-white">RIFA (RINFIS Smart Assistant)</h3>
                            <p class="text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">Membaca data toko Anda secara langsung</p>
                        </div>
                    </div>
                    <button type="button" id="rifaReset" class="text-xs font-semibold text-slate-600 hover:text-indigo-600 dark:text-slate-300 dark:hover:text-indigo-400 transition" title="Mulai percakapan baru">
                        <i class="fa-solid fa-rotate-right mr-1"></i> Reset Chat
                    </button>
                </div>

                <div id="rifaPesan" class="flex-1 p-4 overflow-y-auto space-y-3 text-sm" aria-live="polite"></div>

                <div id="rifaCepat" class="px-4 py-2 bg-indigo-50/50 dark:bg-slate-800/40 border-t border-indigo-100 dark:border-slate-700/60 flex items-center gap-2 overflow-x-auto whitespace-nowrap text-xs">
                    <span class="text-slate-500 font-medium mr-1 text-[11px]">Coba:</span>
                    <?php foreach (['Ringkasan toko', 'Omzet minggu ini', 'Stok yang akan habis', 'Tagihan yang jatuh tempo', 'Apa yang bisa kamu lakukan?'] as $cepat): ?>
                    <button type="button" data-tanya="<?= htmlspecialchars($cepat, ENT_QUOTES, 'UTF-8') ?>" class="rifa-tanya px-2.5 py-1 rounded-lg bg-white dark:bg-slate-700 text-slate-800 dark:text-slate-100 border border-indigo-100 dark:border-slate-600 hover:bg-indigo-600 hover:text-white dark:hover:bg-indigo-600 font-medium transition shrink-0"><?= htmlspecialchars($cepat, ENT_QUOTES, 'UTF-8') ?></button>
                    <?php endforeach; ?>
                </div>

                <form id="rifaForm" class="p-3 bg-white dark:bg-slate-800 border-t border-indigo-100 dark:border-slate-700 flex items-center gap-2" autocomplete="off">
                    <input type="text" id="rifaInput" maxlength="300" placeholder="Contoh: omzet bulan lalu, stok gula, siapa yang berhutang..."
                        class="flex-1 px-3.5 py-2.5 rounded-xl bg-indigo-50/50 dark:bg-slate-900 border border-indigo-200 dark:border-slate-700 text-slate-900 dark:text-white text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <button type="submit" id="rifaKirim" class="w-10 h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white flex items-center justify-center shadow-md transition disabled:opacity-60" aria-label="Kirim">
                        <i class="fa-solid fa-paper-plane text-xs"></i>
                    </button>
                </form>
            </div>

            <p class="mt-3 text-[11px] text-slate-400 text-center leading-relaxed">
                RIFA hanya membaca data (tidak mengubah apa pun) dan menjawab dengan aturan bawaan, bukan layanan AI luar. Laba bersih belum bisa dihitung karena harga beli belum disimpan; yang dianalisis adalah omzet.
            </p>
        </div>
    </section>

    <!-- Topik cepat: contoh pertanyaan per bidang -->
    <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($topik as [$judul_t, $ikon_t, $warna_t, $contoh_t]): ?>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-4">
            <div class="flex items-center gap-2 mb-3">
                <span class="w-8 h-8 rounded-lg flex items-center justify-center text-sm <?= $warna_topik[$warna_t] ?>"><i class="fa-solid <?= $ikon_t ?>"></i></span>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white"><?= htmlspecialchars($judul_t, ENT_QUOTES, 'UTF-8') ?></h3>
            </div>
            <div class="flex flex-col gap-1.5">
                <?php foreach ($contoh_t as $c): ?>
                <button type="button" data-tanya="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" class="rifa-tanya text-left text-xs px-3 py-2 rounded-lg bg-slate-50 dark:bg-slate-800/60 hover:bg-indigo-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 transition">
                    <i class="fa-regular fa-comment-dots mr-1.5 text-slate-400"></i><?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>
                </button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </section>

</main>

<!-- Tombol WhatsApp ke tim support -->
<a href="https://wa.me/628112224984?text=Halo%20Tim%20Support%20Rinfis,%20saya%20ingin%20bertanya%20seputar%20layanan." target="_blank" rel="noopener"
   class="fixed bottom-24 lg:bottom-6 right-6 z-40 w-14 h-14 bg-emerald-500 hover:bg-emerald-600 text-white rounded-full flex items-center justify-center shadow-lg shadow-emerald-500/40 transition"
   title="Hubungi Tim Support via WhatsApp">
    <i class="fa-brands fa-whatsapp text-3xl"></i>
</a>

<script>
window.RIFA_CFG = {
    tokoId: <?= (int)$active_toko_id ?>,
    csrf: <?= json_encode($csrf, $json_aman) ?>,
    endpoint: <?= json_encode($base_proyek . '/process/bantuan/rifa_process.php', $json_aman) ?>,
    halaman: <?= json_encode($peta_halaman, $json_aman) ?>
};
</script>
<script src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/js/halaman-owner/rifa-ai.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../include/halaman-owner/footer.php';
