<?php
// pages/halaman-admin/dashboard_admin.php
// Dashboard admin: ringkasan platform (toko, kas, piutang langganan paket yang belum lunas, pengguna).
// 30-11-2026: tidak lagi membaca tabel pembayaran_paket; kartu paket memakai tagihan_admin (Tagihan Admin).
// Kerangka (sidebar, bilah atas, PIN, tombol uji) ada di include/halaman-admin/header.php + footer.php.
$halaman_admin = 'dashboard_admin.php';
$judul_admin = 'Dashboard Admin';

require_once __DIR__ . '/../../include/halaman-admin/header.php';

$statistik = null;
$paket_tagihan = null; // null = migrasi 30-11-2026 belum jalan
$toko_terbaru = [];
$galat_data = null;

try {
    $repo_admin = new \App\Repositories\Admin\AdminRepository($pdo);
    $statistik = $repo_admin->statistik();
    $toko_terbaru = $repo_admin->tokoTerbaru(8);
} catch (\Throwable $e) {
    error_log('dashboard_admin: ' . $e->getMessage());
    $galat_data = 'Data platform gagal dimuat. Coba muat ulang halaman.';
}

try {
    if ((new \App\Services\Admin\SkemaKeuanganAdminService($pdo))->siap()) {
        $paket_tagihan = (new \App\Services\Admin\TagihanAdminService($pdo))->ringkasDashboard();
    }
} catch (\Throwable $e) {
    error_log('dashboard_admin tagihan: ' . $e->getMessage());
}

$rupiah = static fn (float $n): string => 'Rp ' . number_format($n, 0, ',', '.');

$jumlah_owner = $statistik['per_role']['owner'] ?? 0;
$jumlah_staf = ($statistik['per_role']['penjaga_pusat'] ?? 0) + ($statistik['per_role']['owner_cabang'] ?? 0) + ($statistik['per_role']['karyawan'] ?? 0);
$menunggu = $paket_tagihan['jumlah'] ?? 0;

$badge_status = [
    'aktif'           => ['Aktif', 'bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300'],
    'tutup_sementara' => ['Tutup Sementara', 'bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300'],
    'maintanence'     => ['Maintenance', 'bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300'],
    'tidak_aktif'     => ['Tidak Aktif', 'bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-300'],
];
?>
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50 dark:bg-gray-900 p-4 sm:p-8">
                <div class="mb-6 sm:mb-8">
                    <h2 class="text-2xl font-bold text-gray-800 dark:text-white tracking-tight">Statistik Platform UMKM</h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Monitoring menyeluruh aktivitas kas dan toko terdaftar.</p>
                </div>

                <?php if ($galat_data !== null): ?>
                <div class="mb-6 p-4 rounded-xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm"><?= htmlspecialchars($galat_data) ?></div>
                <?php endif; ?>

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 sm:gap-6 mb-6 sm:mb-8">
                    <!-- Total toko aktif -->
                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Toko Aktif</p>
                                <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= number_format($statistik['toko_aktif'] ?? 0, 0, ',', '.') ?></h3>
                            </div>
                            <div class="p-3 bg-primary-50 dark:bg-gray-700/60 text-primary-600 dark:text-primary-400 rounded-xl">
                                <i class="fa-solid fa-store text-xl"></i>
                            </div>
                        </div>
                        <span class="text-xs text-green-600 dark:text-green-400 font-semibold mt-4 inline-flex items-center"><i class="fa-solid fa-arrow-trend-up mr-1.5"></i> +<?= (int)($statistik['toko_baru_bulan_ini'] ?? 0) ?> toko baru bulan ini (dari <?= (int)($statistik['toko_total'] ?? 0) ?> toko terdaftar)</span>
                    </div>

                    <!-- Akumulasi kas -->
                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Akumulasi Kas UMKM</p>
                                <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1 truncate"><?= $rupiah((float)($statistik['kas_total'] ?? 0)) ?></h3>
                            </div>
                            <div class="p-3 bg-green-50 dark:bg-gray-700/60 text-green-600 dark:text-green-400 rounded-xl shrink-0">
                                <i class="fa-solid fa-wallet text-xl"></i>
                            </div>
                        </div>
                        <span class="text-xs text-gray-500 dark:text-gray-400 font-semibold mt-4 inline-flex items-center"><i class="fa-solid fa-circle-info mr-1.5"></i> Jumlah saldo seluruh akun pembayaran toko</span>
                    </div>

                    <!-- Piutang langganan paket -->
                    <a href="<?= htmlspecialchars($base_admin . '/tagihan_admin.php', ENT_QUOTES, 'UTF-8') ?>" class="block p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Tagihan Paket Belum Lunas</p>
                                <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= $paket_tagihan === null ? '-' : (int)$menunggu . ' Tagihan' ?></h3>
                            </div>
                            <div class="p-3 bg-amber-50 dark:bg-gray-700/60 text-amber-600 dark:text-amber-400 rounded-xl">
                                <i class="fa-solid fa-clock-rotate-left text-xl"></i>
                            </div>
                        </div>
                        <?php if ($paket_tagihan === null): ?>
                        <span class="text-xs text-gray-500 dark:text-gray-400 font-semibold mt-4 inline-flex items-center"><i class="fa-solid fa-circle-info mr-1.5"></i> Migrasi 30-11-2026 belum dijalankan</span>
                        <?php elseif ($menunggu > 0): ?>
                        <span class="text-xs text-amber-600 dark:text-amber-400 font-semibold mt-4 inline-flex items-center"><i class="fa-solid fa-triangle-exclamation mr-1.5"></i> Sisa <?= $rupiah((float)$paket_tagihan['sisa']) ?><?= $paket_tagihan['lewat'] > 0 ? ' · ' . (int)$paket_tagihan['lewat'] . ' lewat tenggat' : '' ?></span>
                        <?php else: ?>
                        <span class="text-xs text-green-600 dark:text-green-400 font-semibold mt-4 inline-flex items-center"><i class="fa-solid fa-circle-check mr-1.5"></i> Tidak ada tagihan tertunggak</span>
                        <?php endif; ?>
                    </a>

                    <!-- Total pengguna -->
                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Pengguna</p>
                                <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= number_format($statistik['pengguna_total'] ?? 0, 0, ',', '.') ?> Akun</h3>
                            </div>
                            <div class="p-3 bg-sky-50 dark:bg-gray-700/60 text-sky-600 dark:text-sky-400 rounded-xl">
                                <i class="fa-solid fa-users text-xl"></i>
                            </div>
                        </div>
                        <span class="text-xs text-gray-500 dark:text-gray-400 font-semibold mt-4 inline-flex items-center"><i class="fa-solid fa-user-tie mr-1.5"></i> <?= (int)$jumlah_owner ?> owner · <?= (int)$jumlah_staf ?> staf</span>
                    </div>
                </div>

                <!-- Sebaran paket owner -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 p-6 mb-6 sm:mb-8">
                    <h3 class="font-bold text-gray-800 dark:text-white text-base mb-4">Sebaran Paket Owner</h3>
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                        <?php foreach (\App\Services\Akses\PaketService::pilihan() as $nama_paket => $label_paket): ?>
                        <div class="rounded-xl bg-gray-50 dark:bg-gray-900/60 border border-gray-100 dark:border-gray-700/80 px-4 py-3">
                            <div class="text-xs font-medium text-gray-500 dark:text-gray-400"><?= htmlspecialchars($label_paket) ?></div>
                            <div class="text-xl font-bold text-gray-800 dark:text-white mt-0.5"><?= (int)($statistik['owner_per_paket'][$nama_paket] ?? 0) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Toko terbaru -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 overflow-hidden">
                    <div class="p-6 border-b border-gray-100 dark:border-gray-700/80 flex justify-between items-center gap-3">
                        <h3 class="font-bold text-gray-800 dark:text-white text-base">Daftar Toko UMKM Terbaru</h3>
                        <a href="<?= htmlspecialchars($base_admin . '/dtpengguna.php', ENT_QUOTES, 'UTF-8') ?>" class="text-sm font-semibold text-primary-600 dark:text-primary-400 hover:underline shrink-0">Kelola Pengguna</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse min-w-[560px]">
                            <thead>
                                <tr class="bg-gray-50/70 dark:bg-gray-700/40 text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider font-semibold">
                                    <th class="py-4 px-6">Nama Toko</th>
                                    <th class="py-4 px-6">Pemilik</th>
                                    <th class="py-4 px-6">Tipe</th>
                                    <th class="py-4 px-6">Status</th>
                                    <th class="py-4 px-6">Dibuat</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 text-sm">
                                <?php if (!$toko_terbaru): ?>
                                <tr><td colspan="5" class="py-8 px-6 text-center text-gray-400">Belum ada toko terdaftar.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($toko_terbaru as $t):
                                    $b = $badge_status[$t['status_operasional']] ?? [ucfirst(str_replace('_', ' ', (string)$t['status_operasional'])), 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300'];
                                ?>
                                <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30 transition-colors">
                                    <td class="py-4 px-6 font-semibold text-gray-800 dark:text-gray-200"><?= htmlspecialchars($t['nama_toko']) ?></td>
                                    <td class="py-4 px-6 text-gray-600 dark:text-gray-300"><?= htmlspecialchars($t['pemilik'] ?? '-') ?></td>
                                    <td class="py-4 px-6 text-gray-500 dark:text-gray-400"><?= $t['tipe'] === 'utama' ? 'Toko Pusat' : 'Cabang' ?></td>
                                    <td class="py-4 px-6"><span class="px-3 py-1 text-xs font-semibold rounded-full <?= $b[1] ?>"><?= htmlspecialchars($b[0]) ?></span></td>
                                    <td class="py-4 px-6 text-gray-500 dark:text-gray-400 whitespace-nowrap"><?= $t['dibuat_pada'] ? htmlspecialchars(date('d M Y', strtotime($t['dibuat_pada']))) : '-' ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
<?php require_once __DIR__ . '/../../include/halaman-admin/footer.php'; ?>
