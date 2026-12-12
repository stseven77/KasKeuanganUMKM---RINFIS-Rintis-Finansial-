<?php
// pages/halaman-owner/halaman-multicabang/dashboard.php
// Dashboard Multi Cabang = TUJUAN AWAL setelah login owner Bisnis / Enterprise / Custom (HalamanService::beranda).
// Perbandingan SEMUA cabang owner dalam satu layar. Omzet dan transaksi hari ini, omzet 7 hari
// terakhir (grafik gabungan + per cabang), stok tersedia, jumlah staf, dan rating feedback per cabang.
// Hanya membaca. Tanggal "hari ini" mengikuti server MySQL (CURDATE()), sama dengan dashboard toko.
// Daftar & kelola cabang di multicabang.php; staf di staf.php; feedback di feedback.php (tab di header).
require_once __DIR__ . '/../../../include/halaman-owner/header.php';

$daftar_toko = [];
$omzet_toko = $stok_toko = $staf_toko = $harian = $rating_toko = [];
$galat_data = null;

try {
    $repo_toko = new \App\Repositories\Toko\TokoRepository($pdo);
    $daftar_toko = $repo_toko->milikPerusahaan((int)$perusahaan_id);
    $semua_id = array_map(static fn (array $t): int => (int)$t['id'], $daftar_toko);

    $omzet_toko = $repo_toko->omzetHariIni($semua_id);
    $stok_toko = $repo_toko->stokAman($semua_id);
    $staf_toko = $repo_toko->jumlahStaf($semua_id);
    $harian = $repo_toko->omzetHarian($semua_id, 7);
} catch (\Throwable $e) {
    error_log('multicabang/dashboard: ' . $e->getMessage());
    $galat_data = 'Data cabang gagal dimuat. Coba muat ulang halaman.';
}

// Rating dibaca terpisah: tabel feedback gagal dibaca tidak boleh mengosongkan seluruh dashboard.
try {
    $rating_toko = (new \App\Services\Operasional\FeedbackService($pdo))->perToko(
        array_map(static fn (array $t): int => (int)$t['id'], $daftar_toko)
    );
} catch (\Throwable $e) {
    error_log('multicabang/dashboard (feedback): ' . $e->getMessage());
}

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$rupiah = static fn (float $n): string => 'Rp ' . number_format($n, 0, ',', '.');
$singkat = static function (float $n): string {
    if ($n >= 1000000) return number_format($n / 1000000, 1, ',', '.') . ' jt';
    if ($n >= 1000) return number_format($n / 1000, 0, ',', '.') . ' rb';
    return number_format($n, 0, ',', '.');
};

// Omzet per hari (semua cabang) dan 7 hari per cabang. 'lalu' 0 = hari ini.
$per_hari = array_fill(0, 7, 0.0);
$omzet7 = [];
foreach ($harian as $r) {
    if ($r['lalu'] >= 0 && $r['lalu'] <= 6) {
        $per_hari[$r['lalu']] += $r['omzet'];
    }
    $omzet7[$r['toko_id']] = ($omzet7[$r['toko_id']] ?? 0.0) + $r['omzet'];
}
$total7 = array_sum($per_hari);
$maks_hari = max($per_hari) ?: 0.0;
$nama_hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

$status_label = [
    'aktif'           => ['Aktif', 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400', 'bg-emerald-500'],
    'tutup_sementara' => ['Tutup Sementara', 'bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400', 'bg-amber-500'],
    'maintanence'     => ['Maintenance', 'bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400', 'bg-amber-500'],
    'tidak_aktif'     => ['Tidak Aktif', 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400', 'bg-slate-400'],
];

$baris = [];
$total_hari_ini = 0.0;
$total_transaksi = 0;
$total_staf = 0;
$terbaik = null;

foreach ($daftar_toko as $t) {
    $id = (int)$t['id'];
    $o = $omzet_toko[$id] ?? ['omzet' => 0.0, 'transaksi' => 0];
    $s = $stok_toko[$id] ?? null;
    $f = $staf_toko[$id] ?? ['karyawan' => 0, 'owner_cabang' => 0];

    $baris[] = $t + [
        'omzet' => $o['omzet'],
        'transaksi' => $o['transaksi'],
        'omzet7' => $omzet7[$id] ?? 0.0,
        'stok_pct' => ($s && $s['total'] > 0) ? (int)round($s['aman'] / $s['total'] * 100) : null,
        'staf' => $f['karyawan'] + $f['owner_cabang'],
        'rating' => $rating_toko[$id] ?? null,
    ];

    $total_hari_ini += $o['omzet'];
    $total_transaksi += $o['transaksi'];
    $total_staf += $f['karyawan'] + $f['owner_cabang'];

    if ($o['omzet'] > 0 && ($terbaik === null || $o['omzet'] > $terbaik['omzet'])) {
        $terbaik = ['nama' => $t['nama_toko'], 'omzet' => $o['omzet']];
    }
}

$jumlah_toko = count($baris);
?>
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">

        <?php if ($skema_pesan !== null): ?>
        <div class="flex items-start gap-3 p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm" role="alert">
            <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
            <span><?= $h($skema_pesan) ?></span>
        </div>
        <?php endif; ?>

        <?php if ($galat_data !== null): ?>
        <div class="p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm"><?= $h($galat_data) ?></div>
        <?php endif; ?>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Dashboard Multi Cabang</h2>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Perbandingan seluruh cabang Anda: hari ini dan 7 hari terakhir. Pilih "Kelola" untuk masuk ke satu toko.</p>
            </div>
            <div class="flex gap-2 shrink-0">
                <button type="button" onclick="bukaModalLaporan('xlsx')" class="px-4 py-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 hover:bg-emerald-50 dark:hover:bg-emerald-950/30 text-slate-700 dark:text-slate-200 text-xs font-semibold transition flex items-center gap-2 shadow-sm">
                    <i class="fa-solid fa-file-excel text-emerald-500"></i> Unduh Excel
                </button>
                <button type="button" onclick="bukaModalLaporan('pdf')" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition flex items-center gap-2 shadow-sm">
                    <i class="fa-solid fa-file-pdf"></i> Cetak PDF
                </button>
            </div>
        </div>

        <!-- Statistik gabungan -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover flex items-center space-x-3.5">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-lg shrink-0"><i class="fa-solid fa-store"></i></div>
                <div class="min-w-0">
                    <span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium">Total Cabang</span>
                    <span class="text-base sm:text-lg font-bold text-slate-900 dark:text-white"><?= (int)$jumlah_toko ?> Toko</span>
                    <span class="text-[10px] text-slate-400 block"><?= (int)$total_staf ?> staf terdaftar</span>
                </div>
            </div>
            <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover flex items-center space-x-3.5">
                <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-950 text-blue-600 dark:text-blue-400 flex items-center justify-center text-lg shrink-0"><i class="fa-solid fa-wallet"></i></div>
                <div class="min-w-0">
                    <span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium">Omzet Hari Ini</span>
                    <span class="text-sm sm:text-base font-bold text-slate-900 dark:text-white truncate block"><?= $rupiah($total_hari_ini) ?></span>
                    <span class="text-[10px] text-slate-400 block"><?= (int)$total_transaksi ?> transaksi</span>
                </div>
            </div>
            <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover flex items-center space-x-3.5">
                <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-lg shrink-0"><i class="fa-solid fa-chart-column"></i></div>
                <div class="min-w-0">
                    <span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium">Omzet 7 Hari</span>
                    <span class="text-sm sm:text-base font-bold text-slate-900 dark:text-white truncate block"><?= $rupiah($total7) ?></span>
                    <span class="text-[10px] text-slate-400 block">semua cabang</span>
                </div>
            </div>
            <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover flex items-center space-x-3.5">
                <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950 text-amber-600 dark:text-amber-400 flex items-center justify-center text-lg shrink-0"><i class="fa-solid fa-award"></i></div>
                <div class="min-w-0">
                    <span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium">Cabang Terbaik Hari Ini</span>
                    <span class="text-xs sm:text-sm font-bold text-slate-900 dark:text-white truncate block"><?= $terbaik ? $h($terbaik['nama']) : '-' ?></span>
                    <span class="text-[10px] text-slate-400 block"><?= $terbaik ? $rupiah($terbaik['omzet']) : 'belum ada transaksi' ?></span>
                </div>
            </div>
        </div>

        <!-- Grafik omzet 7 hari (semua cabang) -->
        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-sm p-5 sm:p-6">
            <h3 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2"><i class="fa-solid fa-chart-column text-indigo-600"></i> Omzet 7 Hari Terakhir</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mb-4">Gabungan semua cabang, per hari.</p>
            <?php if ($maks_hari > 0): ?>
            <div class="flex items-end gap-2 sm:gap-4 h-44">
                <?php for ($lalu = 6; $lalu >= 0; $lalu--):
                    $nilai = $per_hari[$lalu];
                    $tinggi = (int)max(2, round($nilai / $maks_hari * 100));
                    $waktu = strtotime('-' . $lalu . ' day');
                ?>
                <div class="flex-1 min-w-0 h-full flex flex-col justify-end items-center gap-1.5">
                    <span class="text-[10px] font-semibold text-slate-500 dark:text-slate-400 truncate max-w-full"><?= $nilai > 0 ? $singkat($nilai) : '' ?></span>
                    <div class="w-full rounded-t-lg <?= $lalu === 0 ? 'bg-indigo-600' : 'bg-indigo-300 dark:bg-indigo-800' ?>" style="height: <?= $nilai > 0 ? $tinggi : 2 ?>%" title="<?= $h($rupiah($nilai)) ?>"></div>
                    <span class="text-[10px] text-slate-400 shrink-0"><?= $lalu === 0 ? 'Hari ini' : $nama_hari[(int)date('w', $waktu)] ?></span>
                </div>
                <?php endfor; ?>
            </div>
            <?php else: ?>
            <p class="text-sm text-slate-400 text-center py-10">Belum ada transaksi dalam 7 hari terakhir.</p>
            <?php endif; ?>
        </div>

        <!-- Perbandingan antar cabang -->
        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-sm p-5 sm:p-6 space-y-4">
            <div>
                <h3 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2"><i class="fa-solid fa-chart-simple text-indigo-600"></i> Performa Komparatif Cabang</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Stok tersedia = persentase bahan baku aktif yang stoknya masih di atas 0. Rating = rata-rata bintang feedback pelanggan.</p>
            </div>
            <div class="overflow-x-auto no-scrollbar">
                <table class="w-full text-left border-collapse min-w-[860px]">
                    <thead>
                        <tr class="border-b border-slate-100 dark:border-slate-800 text-[11px] uppercase tracking-wider text-slate-400 font-bold">
                            <th class="py-3 px-4">Cabang</th>
                            <th class="py-3 px-4">Omzet Hari Ini</th>
                            <th class="py-3 px-4">Transaksi</th>
                            <th class="py-3 px-4">Omzet 7 Hari</th>
                            <th class="py-3 px-4">Kontribusi</th>
                            <th class="py-3 px-4">Stok</th>
                            <th class="py-3 px-4">Rating</th>
                            <th class="py-3 px-4">Staf</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-xs sm:text-sm">
                        <?php if (!$baris): ?>
                        <tr><td colspan="10" class="py-8 px-4 text-center text-slate-400">Belum ada cabang.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($baris as $b):
                            $st = $status_label[$b['status_operasional']] ?? [ucfirst(str_replace('_', ' ', (string)$b['status_operasional'])), 'bg-slate-100 text-slate-500', 'bg-slate-400'];
                            $porsi = $total7 > 0 ? (int)round($b['omzet7'] / $total7 * 100) : 0;
                        ?>
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/40 transition">
                            <td class="py-3 px-4">
                                <div class="font-semibold text-slate-900 dark:text-white"><?= $h($b['nama_toko']) ?></div>
                                <div class="text-[11px] text-slate-400"><?= $b['tipe'] === 'utama' ? 'Toko Pusat' : 'Cabang' ?> · ID <?= (int)$b['id'] ?></div>
                            </td>
                            <td class="py-3 px-4 font-semibold text-slate-800 dark:text-slate-200 whitespace-nowrap"><?= $rupiah($b['omzet']) ?></td>
                            <td class="py-3 px-4 text-slate-600 dark:text-slate-300"><?= (int)$b['transaksi'] ?></td>
                            <td class="py-3 px-4 text-slate-800 dark:text-slate-200 whitespace-nowrap"><?= $rupiah($b['omzet7']) ?></td>
                            <td class="py-3 px-4">
                                <div class="flex items-center gap-2 min-w-[90px]">
                                    <span class="flex-1 h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden"><span class="block h-full rounded-full bg-indigo-500" style="width: <?= $porsi ?>%"></span></span>
                                    <span class="text-[11px] text-slate-500 tabular-nums w-8 text-right"><?= $porsi ?>%</span>
                                </div>
                            </td>
                            <td class="py-3 px-4 text-slate-600 dark:text-slate-300"><?= $b['stok_pct'] === null ? '-' : (int)$b['stok_pct'] . '%' ?></td>
                            <td class="py-3 px-4 text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                <?php if ($b['rating']): ?>
                                <i class="fa-solid fa-star text-amber-400 text-xs"></i> <?= $h(number_format($b['rating']['rata'], 1, ',', '.')) ?> <span class="text-[11px] text-slate-400">(<?= (int)$b['rating']['total'] ?>)</span>
                                <?php else: ?>-<?php endif; ?>
                            </td>
                            <td class="py-3 px-4 text-slate-600 dark:text-slate-300"><?= (int)$b['staf'] ?></td>
                            <td class="py-3 px-4"><span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium <?= $st[1] ?>"><span class="w-1.5 h-1.5 rounded-full <?= $st[2] ?>"></span><?= $h($st[0]) ?></span></td>
                            <td class="py-3 px-4 text-right">
                                <a href="<?= $h($base_toko . '/dashboard.php?toko_id=' . (int)$b['id']) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition">Kelola <i class="fa-solid fa-arrow-right text-[10px]"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
<?php
// Unduh laporan SEMUA cabang milik owner (Excel / PDF per topik, periode dipilih).
$laporan_mode = 'semua';
$laporan_toko_id = 0;
$laporan_toko_nama = '';
require __DIR__ . '/../../../include/halaman-owner/modal_laporan.php';
?>
<?php require_once __DIR__ . '/../../../include/halaman-owner/footer.php'; ?>
