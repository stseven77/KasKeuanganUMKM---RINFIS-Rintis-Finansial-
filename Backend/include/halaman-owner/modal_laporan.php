<?php
    // Fragmen ini hanya boleh dimuat oleh halaman lain, bukan dibuka langsung lewat alamat.
if (count(get_included_files()) === 1) {
    $skrip = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $akar = preg_replace('#/(include|process|pages|app|config)/.*$#', '', $skrip);
    header('Location: ' . $akar . '/pages/halaman-autentifikasi/login.php');
    exit;
}
// include/halaman-owner/modal_laporan.php
// Modal "Unduh Laporan" (PDF / Excel) bersama: dashboard toko, Pengaturan Toko, Dashboard Multi Cabang, Daftar Cabang.
// Dipakai dengan: $laporan_mode ('toko' | 'semua'), $laporan_toko_id, $laporan_toko_nama diisi halaman sebelum require.
// Prasyarat dari header.php: $base_proyek, $nav_tampil. Logika unduh: assets/js/halaman-owner/laporan.js (fetch ke
// process/laporan/laporan_process.php). Topik yang tidak boleh dibuka akun ini tampil terkunci dan tidak bisa dicentang;
// server memeriksanya lagi (LaporanController), jadi mengubah HTML tidak membuka akses.
$laporan_mode = $laporan_mode ?? 'toko';
$laporan_toko_id = (int)($laporan_toko_id ?? 0);
$laporan_toko_nama = (string)($laporan_toko_nama ?? '');

$lap_h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

// Kunci topik (sama dengan LaporanService::BAGIAN) => [label, deskripsi singkat, ikon].
$lap_topik = [
    'riwayat_stok'      => ['Riwayat Stok',      'Stok masuk, keluar, penyesuaian, retur',  'fa-boxes-stacked'],
    'riwayat_transaksi' => ['Riwayat Transaksi', 'Invoice, pelanggan, akun bayar, total',   'fa-receipt'],
    'mutasi_kas'        => ['Mutasi Kas',        'Uang masuk dan keluar tiap akun',         'fa-money-bill-transfer'],
    'tagihan'           => ['Tagihan',           'Hutang, piutang, dan biaya',              'fa-file-invoice-dollar'],
    'antrian_pesanan'   => ['Antrian Pesanan',   'Antrean masuk, status, pesan / alasan',   'fa-list-ol'],
    'pelanggan_member'  => ['Pelanggan Member',  'Member, poin, jumlah pembelian, belanja', 'fa-id-card'],
    'transaksi_bahan_baku' => ['Transaksi Bahan Baku', 'Nota pembelian + rincian bahan',    'fa-truck-ramp-box'],
    'pemesanan'         => ['Pemesanan',         'Pesanan, pelanggan, sumber, status, total', 'fa-clipboard-list'],
    'ulasan_pelanggan'  => ['Ulasan Pelanggan',  'Bintang dan komentar pelanggan',          'fa-star'],
];
$lap_izin = [];

foreach (\App\Services\Laporan\LaporanService::BAGIAN as $lap_kunci => $lap_info) {
    $lap_izin[$lap_kunci] = $nav_tampil($lap_info[1]);
}

$lap_ada = in_array(true, $lap_izin, true);
$lap_hari = '';

try {
    $lap_hari = (string)$pdo->query('SELECT CURDATE()')->fetchColumn();
} catch (\Throwable $e) {
    $lap_hari = date('Y-m-d');
}

$lap_semua = ($laporan_mode === 'semua');
?>
    <!-- MODAL UNDUH LAPORAN -->
    <div id="modal-laporan" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="laporan-judul">
        <div class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl max-w-lg w-full p-6 border border-slate-200 dark:border-slate-800 shadow-2xl space-y-5">
            <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
                <div class="min-w-0">
                    <h3 id="laporan-judul" class="text-base font-bold text-slate-900 dark:text-white">Unduh Laporan</h3>
                    <p id="laporan-sasaran" class="text-xs text-slate-500 dark:text-slate-400 truncate"><?= $lap_semua ? 'Semua cabang milik Anda' : $lap_h($laporan_toko_nama) ?></p>
                </div>
                <button type="button" onclick="tutupModalLaporan()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 shrink-0" aria-label="Tutup">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <?php if (!$lap_ada): ?>
            <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900/50 text-xs text-amber-800 dark:text-amber-300">
                Akun Anda belum memiliki akses ke halaman yang laporannya bisa diunduh, jadi belum ada laporan yang bisa diunduh.
                Riwayat stok, transaksi, dan mutasi kas tersedia di paket Premium ke atas.
            </div>
            <?php else: ?>
            <div>
                <div class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Format</div>
                <div class="grid grid-cols-2 gap-3" id="laporan-format">
                    <button type="button" data-format="xlsx" class="laporan-format-btn p-3 rounded-xl border-2 border-slate-200 dark:border-slate-700 text-left flex items-center gap-3 transition">
                        <i class="fa-solid fa-file-excel text-emerald-500 text-xl shrink-0"></i>
                        <span class="min-w-0"><span class="block text-xs font-bold text-slate-900 dark:text-white">Excel (.xlsx)</span><span class="block text-[10px] text-slate-500">Satu tab per topik</span></span>
                    </button>
                    <button type="button" data-format="pdf" class="laporan-format-btn p-3 rounded-xl border-2 border-slate-200 dark:border-slate-700 text-left flex items-center gap-3 transition">
                        <i class="fa-solid fa-file-pdf text-red-500 text-xl shrink-0"></i>
                        <span class="min-w-0"><span class="block text-xs font-bold text-slate-900 dark:text-white">PDF</span><span class="block text-[10px] text-slate-500">Satu topik per halaman</span></span>
                    </button>
                </div>
            </div>

            <div>
                <div class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Periode</div>
                <div class="flex flex-wrap gap-2 mb-3" id="laporan-preset">
                    <button type="button" data-preset="hari_ini" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition">Hari ini</button>
                    <button type="button" data-preset="7_hari" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition">7 hari</button>
                    <button type="button" data-preset="30_hari" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition">30 hari</button>
                    <button type="button" data-preset="bulan_ini" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition">Bulan ini</button>
                    <button type="button" data-preset="bulan_lalu" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition">Bulan lalu</button>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block min-w-0">
                        <span class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Dari tanggal</span>
                        <input type="date" id="laporan-dari" class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-base text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </label>
                    <label class="block min-w-0">
                        <span class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Sampai tanggal</span>
                        <input type="date" id="laporan-sampai" class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-base text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </label>
                </div>
            </div>

            <div>
                <div class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Isi laporan</div>
                <div class="space-y-2" id="laporan-topik">
                    <?php foreach ($lap_topik as $lap_kunci => $lap_t): $lap_boleh = !empty($lap_izin[$lap_kunci]); ?>
                    <label class="flex items-center gap-3 p-3 rounded-xl border <?= $lap_boleh ? 'border-slate-200 dark:border-slate-700 cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50' : 'border-slate-100 dark:border-slate-800 opacity-60 cursor-not-allowed' ?> transition">
                        <input type="checkbox" value="<?= $lap_h($lap_kunci) ?>" class="laporan-topik w-4 h-4 accent-indigo-600 shrink-0" <?= $lap_boleh ? 'checked' : 'disabled' ?>>
                        <i class="fa-solid <?= $lap_h($lap_t[2]) ?> text-indigo-600 dark:text-indigo-400 shrink-0"></i>
                        <span class="min-w-0 flex-1">
                            <span class="block text-xs font-bold text-slate-900 dark:text-white truncate"><?= $lap_h($lap_t[0]) ?></span>
                            <span class="block text-[10px] text-slate-500 truncate"><?= $lap_boleh ? $lap_h($lap_t[1]) : 'Tidak ada akses (paket / izin akun)' ?></span>
                        </span>
                        <?php if (!$lap_boleh): ?><i class="fa-solid fa-lock text-slate-400 text-xs shrink-0"></i><?php endif; ?>
                    </label>
                    <?php endforeach; ?>
                </div>
                <p class="text-[10px] text-slate-400 mt-2">Periode paling lama 366 hari; tiap topik memuat paling banyak 10.000 baris (jika lebih, persempit periodenya).</p>
            </div>

            <div id="laporan-pesan" class="hidden p-3 rounded-xl text-xs font-medium" role="alert"></div>

            <div class="flex gap-3 pt-1">
                <button type="button" onclick="tutupModalLaporan()" class="flex-1 px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition">Batal</button>
                <button type="button" id="laporan-unduh" onclick="unduhLaporan()" class="flex-1 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition flex items-center justify-center gap-2 disabled:opacity-60 disabled:cursor-not-allowed">
                    <i class="fa-solid fa-download"></i> <span id="laporan-unduh-teks">Unduh</span>
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <script>
        window.LAPORAN_CFG = <?= json_encode([
            'endpoint' => $base_proyek . '/process/laporan/laporan_process.php',
            'mode' => $laporan_mode,
            'tokoId' => $laporan_toko_id,
            'tokoNama' => $laporan_toko_nama,
            'hari' => $lap_hari
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    </script>
    <script src="<?= $lap_h($base_proyek) ?>/assets/js/halaman-owner/laporan.js?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/js/halaman-owner/laporan.js') ?: 1) ?>"></script>
