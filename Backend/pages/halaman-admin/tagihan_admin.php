<?php
// pages/halaman-admin/tagihan_admin.php
//
// Tagihan Admin (30-11-2026): hutang, piutang, dan biaya operasional milik admin, ditambah piutang LANGGANAN PAKET owner.
// Fiturnya mirip Tagihan toko (jenis, bunga, tenggat, berulang, cicilan, riwayat), tanpa toko / akun pembayaran / transaksi.
// Uang yang bergerak dicatat di Mutasi Kas Admin (halaman mutasi_kas_admin.php).
//
// Tagihan langganan paket dibuat OTOMATIS dari data pengguna (paket + periode di Data Pengguna) dan TIDAK bisa diubah /
// dihapus di sini; hanya "Terima" (pembayaran) dan "Detail". Aturan lengkap: App\Services\Admin\TagihanAdminService.
// Setiap aksi tulis wajib PIN admin. Logika halaman: assets/js/halaman-admin/tagihan_admin.js,
// endpoint: process/admin/tagihan_admin_process.php.
// Kerangka (sidebar, bilah atas, gerbang admin) ada di include/halaman-admin/header.php + footer.php.
$halaman_admin = 'tagihan_admin.php';
$judul_admin = 'Tagihan Admin';

require_once __DIR__ . '/../../include/halaman-admin/header.php';

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$pesan_migrasi = null;

try {
    $pesan_migrasi = (new \App\Services\Admin\SkemaKeuanganAdminService($pdo))->pesanKurang();
} catch (\Throwable $e) {
    error_log('tagihan_admin: ' . $e->getMessage());
}

$cfg = [
    'endpoint' => $base_proyek . '/process/admin/tagihan_admin_process.php',
    'csrf' => $csrf_akses,
    'siap' => $pesan_migrasi === null,
    'tenggang' => \App\Services\Admin\TagihanAdminService::TENGGANG_HARI
];

$kelas_input = 'w-full px-3 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200';
$kelas_label = 'block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5';
$kelas_modal = 'fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4';
$kelas_kartu = 'p-5 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80';
?>
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50 dark:bg-gray-900 p-4 sm:p-8">
                <div class="mb-6 sm:mb-8 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800 dark:text-white tracking-tight">Tagihan Admin</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Hutang, piutang, dan biaya operasional admin, serta tagihan langganan paket owner. Uang yang bergerak tercatat di <a href="<?= $h($base_admin) ?>/mutasi_kas_admin.php" class="text-primary-600 dark:text-primary-400 hover:underline">Mutasi Kas Admin</a>.</p>
                    </div>
                    <?php if ($pesan_migrasi === null): ?>
                    <button type="button" id="tombol-tambah" class="px-4 py-2 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-xl shadow-md shadow-primary-500/20 transition-all"><i class="fa-solid fa-plus mr-1.5"></i> Tambah Tagihan</button>
                    <?php endif; ?>
                </div>

                <?php if ($pesan_migrasi !== null): ?>
                <div class="mb-6 p-4 rounded-xl border border-amber-200 dark:border-amber-900 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 text-sm"><?= $h($pesan_migrasi) ?></div>
                <?php else: ?>

                <div class="grid grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
                    <div class="<?= $kelas_kartu ?>">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Sisa Hutang</p>
                        <p id="kartu-hutang" class="text-xl font-bold text-red-600 dark:text-red-400 mt-1 truncate">-</p>
                        <p id="kartu-hutang-n" class="text-[11px] text-gray-400 mt-1">&nbsp;</p>
                    </div>
                    <div class="<?= $kelas_kartu ?>">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Sisa Piutang</p>
                        <p id="kartu-piutang" class="text-xl font-bold text-green-600 dark:text-green-400 mt-1 truncate">-</p>
                        <p id="kartu-piutang-n" class="text-[11px] text-gray-400 mt-1">&nbsp;</p>
                    </div>
                    <div class="<?= $kelas_kartu ?>">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Sisa Biaya Operasional</p>
                        <p id="kartu-biaya" class="text-xl font-bold text-amber-600 dark:text-amber-400 mt-1 truncate">-</p>
                        <p id="kartu-biaya-n" class="text-[11px] text-gray-400 mt-1">&nbsp;</p>
                    </div>
                    <button type="button" id="kartu-lewat-tombol" class="<?= $kelas_kartu ?> text-left hover:shadow-md transition-shadow">
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Lewat Tenggat</p>
                        <p id="kartu-lewat" class="text-xl font-bold text-gray-800 dark:text-white mt-1">-</p>
                        <p class="text-[11px] text-gray-400 mt-1">Klik untuk menyaring</p>
                    </button>
                </div>

                <div class="<?= $kelas_kartu ?> mb-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="flex flex-wrap gap-1.5" id="filter-jenis">
                            <button type="button" data-jenis="" class="chip-jenis px-3 py-1.5 text-xs font-semibold rounded-lg">Semua</button>
                            <button type="button" data-jenis="hutang" class="chip-jenis px-3 py-1.5 text-xs font-semibold rounded-lg">Hutang</button>
                            <button type="button" data-jenis="piutang" class="chip-jenis px-3 py-1.5 text-xs font-semibold rounded-lg">Piutang</button>
                            <button type="button" data-jenis="operasional" class="chip-jenis px-3 py-1.5 text-xs font-semibold rounded-lg">Biaya</button>
                        </div>
                        <select id="filter-status" class="px-3 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl text-gray-700 dark:text-gray-300">
                            <option value="aktif">Belum lunas</option>
                            <option value="">Semua status</option>
                            <option value="lunas">Lunas</option>
                        </select>
                        <select id="filter-sumber" class="px-3 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl text-gray-700 dark:text-gray-300">
                            <option value="">Semua sumber</option>
                            <option value="paket">Langganan paket</option>
                            <option value="manual">Catatan manual</option>
                        </select>
                        <input type="search" id="filter-q" placeholder="Cari nama, pihak, email..." class="flex-1 min-w-[10rem] px-3 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200">
                    </div>
                </div>

                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="py-3 px-4">Tagihan</th>
                                    <th class="py-3 px-4">Jenis</th>
                                    <th class="py-3 px-4 text-right">Total</th>
                                    <th class="py-3 px-4 text-right">Sisa</th>
                                    <th class="py-3 px-4">Tenggat</th>
                                    <th class="py-3 px-4">Status</th>
                                    <th class="py-3 px-4 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="isi-tabel" class="divide-y divide-gray-100 dark:divide-gray-700/70">
                                <tr><td colspan="7" class="py-10 text-center text-gray-400">Memuat...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p class="text-[11px] text-gray-400 mt-3">Tagihan langganan paket dibuat otomatis dari paket dan periode owner (tenggat <?= (int)$cfg['tenggang'] ?> hari setelah awal periode). Ubah paket / periode di Data Pengguna.</p>

                <!-- Modal tambah / ubah -->
                <div id="modal-form" class="<?= $kelas_modal ?>">
                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-lg max-h-[92vh] overflow-y-auto">
                        <div class="flex items-center justify-between p-5 border-b border-gray-100 dark:border-gray-700">
                            <h3 id="form-judul" class="text-lg font-bold text-gray-800 dark:text-white">Tambah Tagihan</h3>
                            <button type="button" data-tutup="modal-form" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
                        </div>
                        <div class="p-5 space-y-4">
                            <input type="hidden" id="f-id" value="0">
                            <div id="f-blok-jenis">
                                <label for="f-jenis" class="<?= $kelas_label ?>">Jenis</label>
                                <select id="f-jenis" class="<?= $kelas_input ?>">
                                    <option value="hutang">Hutang (saya berutang)</option>
                                    <option value="piutang">Piutang (orang berutang ke saya)</option>
                                    <option value="operasional">Biaya operasional</option>
                                </select>
                            </div>
                            <div>
                                <label for="f-nama" class="<?= $kelas_label ?>">Nama tagihan</label>
                                <input type="text" id="f-nama" maxlength="255" class="<?= $kelas_input ?>">
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="f-pihak" class="<?= $kelas_label ?>">Pihak</label>
                                    <input type="text" id="f-pihak" maxlength="255" class="<?= $kelas_input ?>">
                                </div>
                                <div>
                                    <label for="f-telepon" class="<?= $kelas_label ?>">Telepon</label>
                                    <input type="text" id="f-telepon" maxlength="20" class="<?= $kelas_input ?>">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="f-pokok" class="<?= $kelas_label ?>">Nominal (Rp)</label>
                                    <input type="text" id="f-pokok" inputmode="decimal" class="<?= $kelas_input ?>">
                                </div>
                                <div>
                                    <label for="f-bunga" class="<?= $kelas_label ?>">Bunga (%)</label>
                                    <input type="text" id="f-bunga" inputmode="decimal" value="0" class="<?= $kelas_input ?>">
                                </div>
                            </div>
                            <p id="f-total" class="text-[11px] text-gray-400 -mt-2"></p>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="f-tenggat" class="<?= $kelas_label ?>">Tenggat</label>
                                    <input type="date" id="f-tenggat" class="<?= $kelas_input ?>">
                                </div>
                                <div>
                                    <label for="f-frekuensi" class="<?= $kelas_label ?>">Berulang</label>
                                    <select id="f-frekuensi" class="<?= $kelas_input ?>">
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
                                <label for="f-keterangan" class="<?= $kelas_label ?>">Keterangan</label>
                                <textarea id="f-keterangan" rows="2" maxlength="500" class="<?= $kelas_input ?>"></textarea>
                            </div>
                            <label id="f-blok-kas" class="flex items-start gap-2 text-sm text-gray-600 dark:text-gray-300">
                                <input type="checkbox" id="f-catat-kas" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                <span id="f-catat-kas-teks">Catat ke kas</span>
                            </label>
                            <p id="f-catatan-ubah" class="hidden text-[11px] text-amber-600 dark:text-amber-400"></p>
                            <div>
                                <label for="f-pin" class="<?= $kelas_label ?>">PIN admin</label>
                                <input type="password" id="f-pin" inputmode="numeric" autocomplete="off" maxlength="8" class="<?= $kelas_input ?> tracking-widest">
                            </div>
                            <p id="f-pesan" class="text-xs min-h-[1rem]"></p>
                        </div>
                        <div class="flex justify-end gap-2 p-5 border-t border-gray-100 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30 rounded-b-2xl">
                            <button type="button" data-tutup="modal-form" class="px-4 py-2 text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-200/60 dark:hover:bg-gray-700 rounded-xl">Batal</button>
                            <button type="button" id="f-simpan" class="px-4 py-2 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-xl shadow-md shadow-primary-500/20">Simpan</button>
                        </div>
                    </div>
                </div>

                <!-- Modal bayar / terima -->
                <div id="modal-bayar" class="<?= $kelas_modal ?>">
                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-md max-h-[92vh] overflow-y-auto">
                        <div class="flex items-center justify-between p-5 border-b border-gray-100 dark:border-gray-700">
                            <h3 id="b-judul" class="text-lg font-bold text-gray-800 dark:text-white">Bayar</h3>
                            <button type="button" data-tutup="modal-bayar" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
                        </div>
                        <div class="p-5 space-y-4">
                            <input type="hidden" id="b-id" value="0">
                            <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900/50 text-sm">
                                <div id="b-nama" class="font-semibold text-gray-800 dark:text-gray-100"></div>
                                <div id="b-sisa" class="text-gray-500 dark:text-gray-400 text-xs mt-0.5"></div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="b-nominal" class="<?= $kelas_label ?>">Nominal (Rp)</label>
                                    <input type="text" id="b-nominal" inputmode="decimal" class="<?= $kelas_input ?>">
                                </div>
                                <div>
                                    <label for="b-tanggal" class="<?= $kelas_label ?>">Tanggal</label>
                                    <input type="date" id="b-tanggal" class="<?= $kelas_input ?>">
                                </div>
                            </div>
                            <button type="button" id="b-lunas" class="text-xs font-semibold text-primary-600 dark:text-primary-400 hover:underline">Isi sebesar sisa tagihan</button>
                            <div>
                                <label for="b-keterangan" class="<?= $kelas_label ?>">Keterangan</label>
                                <input type="text" id="b-keterangan" maxlength="255" class="<?= $kelas_input ?>">
                            </div>
                            <p id="b-catat-kas-teks" class="text-[11px] text-gray-500 dark:text-gray-400"></p>
                            <p id="b-saldo" class="text-[11px] text-gray-400"></p>
                            <div>
                                <label for="b-pin" class="<?= $kelas_label ?>">PIN admin</label>
                                <input type="password" id="b-pin" inputmode="numeric" autocomplete="off" maxlength="8" class="<?= $kelas_input ?> tracking-widest">
                            </div>
                            <p id="b-pesan" class="text-xs min-h-[1rem]"></p>
                        </div>
                        <div class="flex justify-end gap-2 p-5 border-t border-gray-100 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30 rounded-b-2xl">
                            <button type="button" data-tutup="modal-bayar" class="px-4 py-2 text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-200/60 dark:hover:bg-gray-700 rounded-xl">Batal</button>
                            <button type="button" id="b-simpan" class="px-4 py-2 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-xl shadow-md shadow-primary-500/20">Catat</button>
                        </div>
                    </div>
                </div>

                <!-- Modal detail -->
                <div id="modal-detail" class="<?= $kelas_modal ?>">
                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-lg max-h-[92vh] overflow-y-auto">
                        <div class="flex items-center justify-between p-5 border-b border-gray-100 dark:border-gray-700">
                            <h3 class="text-lg font-bold text-gray-800 dark:text-white">Detail Tagihan</h3>
                            <button type="button" data-tutup="modal-detail" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
                        </div>
                        <div id="d-isi" class="p-5 text-sm text-gray-700 dark:text-gray-300 space-y-3"></div>
                    </div>
                </div>

                <!-- Modal hapus -->
                <div id="modal-hapus" class="<?= $kelas_modal ?>">
                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-sm">
                        <div class="p-5 space-y-4">
                            <h3 class="text-lg font-bold text-gray-800 dark:text-white">Hapus tagihan?</h3>
                            <p id="h-nama" class="text-sm text-gray-600 dark:text-gray-300"></p>
                            <input type="hidden" id="h-id" value="0">
                            <div>
                                <label for="h-pin" class="<?= $kelas_label ?>">PIN admin</label>
                                <input type="password" id="h-pin" inputmode="numeric" autocomplete="off" maxlength="8" class="<?= $kelas_input ?> tracking-widest">
                            </div>
                            <p id="h-pesan" class="text-xs min-h-[1rem]"></p>
                        </div>
                        <div class="flex justify-end gap-2 p-5 border-t border-gray-100 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/30 rounded-b-2xl">
                            <button type="button" data-tutup="modal-hapus" class="px-4 py-2 text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-200/60 dark:hover:bg-gray-700 rounded-xl">Batal</button>
                            <button type="button" id="h-simpan" class="px-4 py-2 text-sm font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl">Hapus</button>
                        </div>
                    </div>
                </div>

                <div id="toast" class="fixed bottom-5 right-5 z-[60] hidden max-w-sm px-4 py-3 rounded-xl shadow-lg text-sm font-medium"></div>
                <?php endif; ?>
            </main>
    <script>window.KEUADM_CFG = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
    <?php if ($pesan_migrasi === null): ?>
    <script src="<?= $h($base_proyek) ?>/assets/js/halaman-admin/tagihan_admin.js?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/js/halaman-admin/tagihan_admin.js') ?: 1) ?>"></script>
    <?php endif; ?>
<?php require_once __DIR__ . '/../../include/halaman-admin/footer.php'; ?>
