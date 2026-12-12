<?php
// include/halaman-owner/halaman-toko/modal_target.php
// Modal target penjualan bersama: formulir tambah / ubah target, daftar target satu cabang (dipakai Daftar Cabang di Multi
// Cabang), dan formulir hapus. Dipakai toko.php dan multicabang.php. Logika: assets/js/halaman-owner/target.js; penyimpanan:
// process/toko/target_process.php (TargetController: gerbang berlapis, tabel target_penjualan).
// Prasyarat dari header.php: $base_proyek, $csrf_akses. Opsional: $kembali_target (alamat tujuan setelah simpan; bawaan alamat
// halaman ini), $skema_target_siap (false = migrasi normalisasi belum dijalankan: tombol simpan dikunci).
$tm_h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$tm_kembali = (string)($kembali_target ?? ($_SERVER['REQUEST_URI'] ?? ''));
$tm_siap = $skema_target_siap ?? true;
$tm_hari = '';

try {
    $tm_hari = (string)$pdo->query('SELECT CURDATE()')->fetchColumn();
} catch (\Throwable $e) {
    $tm_hari = date('Y-m-d');
}

$tm_kelas_input = 'w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500';
?>
    <!-- MODAL FORMULIR TARGET -->
    <div id="modal-target-form" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[60] hidden flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="target-form-judul">
        <div class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl max-w-lg w-full p-6 border border-slate-200 dark:border-slate-800 shadow-2xl">
            <div class="flex items-start justify-between gap-3 pb-3 mb-4 border-b border-slate-100 dark:border-slate-800">
                <div class="min-w-0">
                    <h3 id="target-form-judul" class="text-base font-bold text-slate-900 dark:text-white">Target Baru</h3>
                    <p id="target-form-toko" class="text-xs text-slate-500 dark:text-slate-400 truncate"></p>
                </div>
                <button type="button" onclick="tutupFormTarget()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 shrink-0" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>

            <form id="form-target" method="POST" action="<?= $tm_h($base_proyek) ?>/process/toko/target_process.php" class="space-y-4" onsubmit="return periksaFormTarget(event)">
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="csrf" value="<?= $tm_h($csrf_akses) ?>">
                <input type="hidden" name="kembali" value="<?= $tm_h($tm_kembali) ?>">
                <input type="hidden" name="toko_id" id="target-toko-id" value="">
                <input type="hidden" name="id" id="target-id" value="">

                <div class="space-y-1">
                    <label for="target-nama" class="text-xs font-bold text-slate-700 dark:text-slate-300">Nama Target</label>
                    <input type="text" name="nama_target" id="target-nama" maxlength="255" required placeholder="Contoh: Target November" class="<?= $tm_kelas_input ?>">
                </div>

                <p class="text-[11px] text-slate-500 dark:text-slate-400 -mt-1">
                    Target ini hanya berlaku untuk <b>toko yang tertera di atas</b>.
                    <?php if (!empty($tautan_target_pusat)): ?>
                    Untuk target yang sama di <b>beberapa cabang sekaligus</b> (Anda yang memilih cabangnya), buat dari <a href="<?= $tm_h($tautan_target_pusat) ?>" class="text-indigo-600 dark:text-indigo-400 font-semibold hover:underline">Perusahaan &amp; Target Pusat</a>.
                    <?php endif; ?>
                </p>

                <div class="space-y-1">
                    <label for="target-cakupan" class="text-xs font-bold text-slate-700 dark:text-slate-300">Berlaku untuk</label>
                    <select name="cakupan" id="target-cakupan" class="<?= $tm_kelas_input ?>">
                        <option value="toko">Seluruh penjualan toko ini</option>
                        <option value="sasaran">Produk, kategori, atau bahan baku tertentu</option>
                    </select>
                </div>
                <div id="target-grup-sasaran" class="space-y-2 hidden">
                    <input type="search" id="target-cari-sasaran" placeholder="Cari nama produk / kategori / bahan baku..." autocomplete="off" class="<?= $tm_kelas_input ?>">
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Centang satu atau lebih. Penjualan yang cocok dengan salah satunya dihitung (satu baris pesanan dihitung sekali). Bahan baku menghitung produk yang dijual langsung dari bahan itu atau yang resepnya memakainya.</p>
                    <div class="space-y-2" id="target-daftar-sasaran">
                        <div data-sasaran-grup="produk">
                            <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1"><i class="fa-solid fa-bowl-food mr-1"></i> Produk</div>
                            <div id="target-sasaran-produk" class="max-h-32 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 p-2 space-y-1 text-xs"></div>
                        </div>
                        <div data-sasaran-grup="kategori">
                            <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1"><i class="fa-solid fa-tags mr-1"></i> Kategori</div>
                            <div id="target-sasaran-kategori" class="max-h-28 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 p-2 space-y-1 text-xs"></div>
                        </div>
                        <div data-sasaran-grup="bahan_baku">
                            <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1"><i class="fa-solid fa-boxes-stacked mr-1"></i> Bahan Baku</div>
                            <div id="target-sasaran-bahan_baku" class="max-h-32 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 p-2 space-y-1 text-xs"></div>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Periode</span>
                        <span class="flex gap-1.5">
                            <button type="button" data-tpreset="harian" class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-[11px] font-semibold text-slate-700 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition">Hari ini</button>
                            <button type="button" data-tpreset="mingguan" class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-[11px] font-semibold text-slate-700 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition">7 hari</button>
                            <button type="button" data-tpreset="bulanan" class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-[11px] font-semibold text-slate-700 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition">Bulan ini</button>
                        </span>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block min-w-0"><span class="block text-[11px] text-slate-500 mb-1">Mulai</span>
                            <input type="date" name="tanggal_mulai" id="target-mulai" required class="<?= $tm_kelas_input ?>"></label>
                        <label class="block min-w-0"><span class="block text-[11px] text-slate-500 mb-1">Selesai</span>
                            <input type="date" name="tanggal_selesai" id="target-selesai" required class="<?= $tm_kelas_input ?>"></label>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="target-nominal" class="text-xs font-bold text-slate-700 dark:text-slate-300">Target Nominal (Rp)</label>
                        <input type="number" name="target_nominal" id="target-nominal" min="0" step="1000" inputmode="numeric" placeholder="Contoh: 5000000" class="<?= $tm_kelas_input ?>" data-rupiah>
                    </div>
                    <div class="space-y-1">
                        <label for="target-transaksi" class="text-xs font-bold text-slate-700 dark:text-slate-300">Target Jumlah Transaksi</label>
                        <input type="number" name="target_transaksi" id="target-transaksi" min="0" step="1" inputmode="numeric" placeholder="Contoh: 200" class="<?= $tm_kelas_input ?>">
                    </div>
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Isi salah satu atau keduanya (kosong / 0 = tidak dipakai). Target tercapai bila semua yang diisi terpenuhi. Progres dihitung otomatis dari transaksi yang dibayar (pesanan dibatalkan tidak dihitung).</p>

                <div id="target-form-pesan" class="hidden p-3 rounded-xl text-xs font-medium bg-red-50 text-red-700" role="alert"></div>
                <?php if (!$tm_siap): ?>
                <div class="p-3 rounded-xl text-xs font-medium bg-amber-50 text-amber-800" role="alert">Tabel target belum ada. Jalankan migrasi normalisasi 02-12-2026 dan migrasi lanjutan 03-12-2026 dulu.</div>
                <?php endif; ?>

                <div class="flex gap-3 pt-1">
                    <button type="button" onclick="tutupFormTarget()" class="flex-1 px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition">Batal</button>
                    <button type="submit" id="target-simpan" <?= $tm_siap ? '' : 'disabled' ?> class="flex-1 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition disabled:opacity-60 disabled:cursor-not-allowed"><i class="fa-solid fa-check mr-1"></i> Simpan Target</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL DAFTAR TARGET SATU CABANG (Multi Cabang) -->
    <div id="modal-target-daftar" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="target-daftar-judul">
        <div class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl max-w-xl w-full p-6 border border-slate-200 dark:border-slate-800 shadow-2xl">
            <div class="flex items-start justify-between gap-3 pb-3 mb-4 border-b border-slate-100 dark:border-slate-800">
                <div class="min-w-0">
                    <h3 id="target-daftar-judul" class="text-base font-bold text-slate-900 dark:text-white">Target Penjualan</h3>
                    <p id="target-daftar-toko" class="text-xs text-slate-500 dark:text-slate-400 truncate"></p>
                </div>
                <button type="button" onclick="tutupDaftarTarget()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 shrink-0" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <div id="target-daftar-isi" class="space-y-3 min-h-[3rem]"></div>
            <div class="pt-4 flex gap-3">
                <button type="button" onclick="tutupDaftarTarget()" class="flex-1 px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition">Tutup</button>
                <button type="button" id="target-daftar-tambah" class="flex-1 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition"><i class="fa-solid fa-plus mr-1"></i> Tambah Target</button>
            </div>
        </div>
    </div>

    <!-- Formulir hapus (diisi dan dikirim target.js) -->
    <form id="form-hapus-target" method="POST" action="<?= $tm_h($base_proyek) ?>/process/toko/target_process.php" class="hidden">
        <input type="hidden" name="aksi" value="hapus">
        <input type="hidden" name="csrf" value="<?= $tm_h($csrf_akses) ?>">
        <input type="hidden" name="kembali" value="<?= $tm_h($tm_kembali) ?>">
        <input type="hidden" name="toko_id" id="hapus-target-toko" value="">
        <input type="hidden" name="id" id="hapus-target-id" value="">
    </form>
    <script>
        window.TARGET_CFG = <?= json_encode([
            'endpoint' => $base_proyek . '/process/toko/target_process.php',
            'hari' => $tm_hari,
            'siap' => (bool)$tm_siap
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    </script>
    <script src="<?= $tm_h($base_proyek) ?>/assets/js/halaman-owner/target.js?v=<?= (int)(@filemtime(__DIR__ . '/../../../assets/js/halaman-owner/target.js') ?: 1) ?>"></script>
