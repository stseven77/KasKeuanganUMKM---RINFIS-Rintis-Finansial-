<?php
// pages/halaman-admin/mutasi_kas_admin.php
//
// Mutasi Kas Admin (30-11-2026): riwayat uang masuk / keluar kas admin (tabel mutasi_kas_admin, hanya merujuk tabel users).
// Saldo kas = jumlah uang masuk - jumlah uang keluar. Admin dapat mencatat / mengubah mutasi MANUAL di sini; mutasi yang berasal
// dari Tagihan Admin tampil terkunci (koreksi lewat Tagihan Admin). Uang keluar tidak boleh membuat saldo negatif.
// Setiap aksi tulis wajib PIN admin. Logika halaman: assets/js/halaman-admin/mutasi_kas_admin.js,
// endpoint: process/admin/mutasi_kas_admin_process.php (aturan: App\Services\Admin\MutasiKasAdminService).
// Kerangka (sidebar, bilah atas, gerbang admin) ada di include/halaman-admin/header.php + footer.php.
$halaman_admin = 'mutasi_kas_admin.php';
$judul_admin = 'Mutasi Kas Admin';

require_once __DIR__ . '/../../include/halaman-admin/header.php';

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$pesan_migrasi = null;

try {
    $pesan_migrasi = (new \App\Services\Admin\SkemaKeuanganAdminService($pdo))->pesanKurang();
} catch (\Throwable $e) {
    error_log('mutasi_kas_admin: ' . $e->getMessage());
}

$cfg = [
    'endpoint' => $base_proyek . '/process/admin/mutasi_kas_admin_process.php',
    'csrf' => $csrf_akses,
    'siap' => $pesan_migrasi === null
];

$kelas_input = 'w-full px-3 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200';
$kelas_label = 'block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5';
$kelas_kartu = 'p-5 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80';
?>
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50 dark:bg-gray-900 p-4 sm:p-8">
                <div class="mb-6 sm:mb-8 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800 dark:text-white tracking-tight">Mutasi Kas Admin</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Riwayat uang masuk dan keluar kas admin. Mutasi dari <a href="<?= $h($base_admin) ?>/tagihan_admin.php" class="text-primary-600 dark:text-primary-400 hover:underline">Tagihan Admin</a> tampil terkunci.</p>
                    </div>
                    <?php if ($pesan_migrasi === null): ?>
                    <button type="button" id="tombol-tambah" class="px-4 py-2 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-xl shadow-md shadow-primary-500/20 transition-all"><i class="fa-solid fa-plus mr-1.5"></i> Catat Mutasi</button>
                    <?php endif; ?>
                </div>

                <?php if ($pesan_migrasi !== null): ?>
                <div class="mb-6 p-4 rounded-xl border border-amber-200 dark:border-amber-900 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 text-sm"><?= $h($pesan_migrasi) ?></div>
                <?php else: ?>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                    <div class="<?= $kelas_kartu ?>">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Saldo Kas Admin</p>
                        <p id="kartu-saldo" class="text-xl font-bold text-gray-800 dark:text-white mt-1 truncate">-</p>
                    </div>
                    <div class="<?= $kelas_kartu ?>">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Uang Masuk Hari Ini</p>
                        <p id="kartu-masuk" class="text-xl font-bold text-green-600 dark:text-green-400 mt-1 truncate">-</p>
                    </div>
                    <div class="<?= $kelas_kartu ?>">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Uang Keluar Hari Ini</p>
                        <p id="kartu-keluar" class="text-xl font-bold text-red-600 dark:text-red-400 mt-1 truncate">-</p>
                    </div>
                </div>

                <div class="<?= $kelas_kartu ?> mb-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <select id="filter-jenis" class="px-3 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl text-gray-700 dark:text-gray-300">
                            <option value="">Semua mutasi</option>
                            <option value="masuk">Uang masuk</option>
                            <option value="keluar">Uang keluar</option>
                        </select>
                        <input type="search" id="filter-q" placeholder="Cari keterangan, tagihan, pencatat, kode..." class="flex-1 min-w-[10rem] px-3 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200">
                    </div>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="py-3 px-4">Waktu</th>
                                    <th class="py-3 px-4">Keterangan</th>
                                    <th class="py-3 px-4">Oleh</th>
                                    <th class="py-3 px-4 text-right">Masuk</th>
                                    <th class="py-3 px-4 text-right">Keluar</th>
                                    <th class="py-3 px-4 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="isi-tabel" class="divide-y divide-gray-100 dark:divide-gray-700/70">
                                <tr><td colspan="6" class="py-10 text-center text-gray-400">Memuat...</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="flex items-center justify-between gap-3 px-4 py-3 border-t border-gray-100 dark:border-gray-700/70 text-xs text-gray-500 dark:text-gray-400">
                        <span id="info-halaman"></span>
                        <div class="flex gap-1.5">
                            <button type="button" id="hal-sebelum" class="px-3 py-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 font-semibold disabled:opacity-40">Sebelumnya</button>
                            <button type="button" id="hal-sesudah" class="px-3 py-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 font-semibold disabled:opacity-40">Berikutnya</button>
                        </div>
                    </div>
                </div>

                <!-- Modal catat / ubah -->
                <div id="modal-form" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-md max-h-[92vh] overflow-y-auto">
                        <div class="flex items-center justify-between p-5 border-b border-gray-100 dark:border-gray-700">
                            <h3 id="form-judul" class="text-lg font-bold text-gray-800 dark:text-white">Catat Mutasi</h3>
                            <button type="button" id="tutup-form" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
                        </div>
                        <div class="p-5 space-y-4">
                            <input type="hidden" id="f-id" value="0">
                            <div>
                                <label for="f-jenis" class="<?= $kelas_label ?>">Jenis</label>
                                <select id="f-jenis" class="<?= $kelas_input ?>">
                                    <option value="masuk">Uang masuk</option>
                                    <option value="keluar">Uang keluar</option>
                                </select>
                            </div>
                            <div>
                                <label for="f-nominal" class="<?= $kelas_label ?>">Nominal (Rp)</label>
                                <input type="text" id="f-nominal" inputmode="decimal" class="<?= $kelas_input ?>">
                            </div>
                            <div>
                                <label for="f-keterangan" class="<?= $kelas_label ?>">Keterangan</label>
                                <input type="text" id="f-keterangan" maxlength="255" class="<?= $kelas_input ?>">
                            </div>
                            <p id="f-saldo" class="text-[11px] text-gray-400"></p>
                            <div>
                                <label for="f-pin" class="<?= $kelas_label ?>">PIN admin</label>
                                <input type="password" id="f-pin" inputmode="numeric" autocomplete="off" maxlength="8" class="<?= $kelas_input ?> tracking-widest">
                            </div>
                            <p id="f-pesan" class="text-xs min-h-[1rem]"></p>
                        </div>
                        <div class="flex justify-end gap-2 p-5 border-t border-gray-100 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30 rounded-b-2xl">
                            <button type="button" id="batal-form" class="px-4 py-2 text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-200/60 dark:hover:bg-gray-700 rounded-xl">Batal</button>
                            <button type="button" id="f-simpan" class="px-4 py-2 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-xl shadow-md shadow-primary-500/20">Simpan</button>
                        </div>
                    </div>
                </div>

                <div id="toast" class="fixed bottom-5 right-5 z-[60] hidden max-w-sm px-4 py-3 rounded-xl shadow-lg text-sm font-medium"></div>
                <?php endif; ?>
            </main>
    <script>window.KEUADM_CFG = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
    <?php if ($pesan_migrasi === null): ?>
    <script src="<?= $h($base_proyek) ?>/assets/js/halaman-admin/mutasi_kas_admin.js?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/js/halaman-admin/mutasi_kas_admin.js') ?: 1) ?>"></script>
    <?php endif; ?>
<?php require_once __DIR__ . '/../../include/halaman-admin/footer.php'; ?>
