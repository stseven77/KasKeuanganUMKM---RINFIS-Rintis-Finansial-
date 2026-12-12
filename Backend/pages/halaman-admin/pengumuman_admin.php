<?php
// pages/halaman-admin/pengumuman_admin.php
//
// Kirim Pengumuman (24-11-2026, disambungkan 10-12-2026): admin menulis satu pesan lalu mengirimnya lewat email ke
// pengguna RINFIS: SEMUA pengguna aktif, atau per PERAN, dan opsional hanya satu perusahaan. Hanya akun AKTIF
// (status_akun = 'aktif') yang beralamat email. Jumlah penerima tampil sebelum kirim.
// Alur: pilih penerima -> tulis pesan -> (opsional) kirim uji ke email admin sendiri -> Kirim + konfirmasi + PIN admin ->
// pengiriman bertahap (per penerima) dengan bilah progres. Aturan dan batasnya ada di
// app/Services/Admin/PengumumanService.php; skrip halaman di assets/js/halaman-admin/pengumuman.js; endpoint
// process/admin/admin_process.php (aksi hitung_penerima, kirim_uji, mulai_pengumuman, kirim_batch, batal_pengumuman).
// Akses: hanya super_admin (gerbang di include/halaman-admin/header.php); menu "Kirim Pengumuman".
// Kerangka (sidebar, bilah atas, gerbang admin) ada di include/halaman-admin/header.php + footer.php.
$halaman_admin = 'pengumuman_admin.php';
$judul_admin = 'Kirim Pengumuman';

require_once __DIR__ . '/../../include/halaman-admin/header.php';

use App\Services\Admin\AdminService;
use App\Services\Admin\PengumumanService;

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$ringkasan = ['per_peran' => [], 'perusahaan' => [], 'token' => '', 'maks_penerima' => PengumumanService::BAWAAN_MAKS_PENERIMA, 'belum_siap' => null];
$berjalan = null;
$galat = null;

if ($skema_pesan === null) {
    try {
        $layanan = new PengumumanService($pdo, new AdminService($pdo, $root_path));
        $ringkasan = $layanan->ringkasan();
        $berjalan = $layanan->berjalan((int)$user_data['id']);
    } catch (\Throwable $e) {
        error_log('pengumuman_admin: ' . $e->getMessage());
        $galat = 'Data pengumuman gagal dimuat. Coba muat ulang halaman.';
    }
}

$siap = ($skema_pesan === null && $galat === null && $ringkasan['belum_siap'] === null);

$cfg = [
    'jumlah' => array_map(static fn (array $p): int => (int)$p['jumlah'], $ringkasan['per_peran']),
    'label' => array_map(static fn (array $p): string => (string)$p['label'], $ringkasan['per_peran']),
    'maks' => (int)$ringkasan['maks_penerima'],
    'maksSubjek' => PengumumanService::MAKS_SUBJEK,
    'maksIsi' => PengumumanService::MAKS_ISI,
    'siap' => $siap,
    'token' => (string)$ringkasan['token'],
    'berjalan' => $berjalan
];

$kelas_input = 'w-full px-4 py-2.5 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200 disabled:opacity-60';
$kelas_kartu = 'bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 p-5 sm:p-6';
$kelas_judul = 'text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400';
?>
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50 dark:bg-gray-900 p-4 sm:p-8">
                <div class="mb-6 sm:mb-8">
                    <h2 class="text-2xl font-bold text-gray-800 dark:text-white tracking-tight">Kirim Pengumuman Email</h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Kirim satu pesan ke pengguna RINFIS lewat email. Pilih semua pengguna aktif atau per peran (opsional satu perusahaan); hanya akun aktif yang dikirimi.</p>
                </div>

                <?php if ($galat !== null): ?>
                <div class="mb-6 p-4 rounded-xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm"><?= $h($galat) ?></div>
                <?php endif; ?>

                <?php if ($skema_pesan === null && $ringkasan['belum_siap'] !== null): ?>
                <div class="mb-6 p-4 rounded-xl border border-amber-200 dark:border-amber-900 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 text-sm flex items-start gap-3" role="alert">
                    <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
                    <span><?= $h($ringkasan['belum_siap']) ?> Tombol kirim dinonaktifkan sampai ini diperbaiki.</span>
                </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 xl:grid-cols-5 gap-6">
                    <div class="xl:col-span-3 space-y-6">
                        <!-- 1. Penerima -->
                        <section class="<?= $kelas_kartu ?>">
                            <div class="flex items-center justify-between gap-3 mb-4">
                                <h3 class="<?= $kelas_judul ?>">1. Penerima</h3>
                                <span class="text-[11px] space-x-2">
                                    <button type="button" id="pilih-semua" class="aksi-peran font-semibold text-primary-600 dark:text-primary-400 hover:underline">Pilih semua peran</button>
                                    <button type="button" id="kosongkan" class="aksi-peran font-semibold text-gray-500 hover:underline">Kosongkan</button>
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-x-6 gap-y-2 mb-4 text-sm text-gray-700 dark:text-gray-200">
                                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="mode-penerima" id="mode-semua" value="semua" class="text-primary-600 focus:ring-primary-500"> Semua pengguna aktif</label>
                                <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="mode-penerima" id="mode-peran" value="peran" checked class="text-primary-600 focus:ring-primary-500"> Per peran</label>
                            </div>
                            <div class="mb-4">
                                <label for="pilih-perusahaan" class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1.5">Perusahaan (opsional)</label>
                                <select id="pilih-perusahaan" class="<?= $kelas_input ?>">
                                    <option value="0">Semua perusahaan</option>
                                    <?php foreach ($ringkasan['perusahaan'] as $pr): ?>
                                    <option value="<?= (int)$pr['id'] ?>"><?= $h($pr['nama']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <?php foreach ($ringkasan['per_peran'] as $kode => $p): ?>
                                <label class="flex items-center justify-between gap-3 p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/60 cursor-pointer hover:border-primary-500 transition">
                                    <span class="flex items-center gap-3 min-w-0">
                                        <input type="checkbox" class="cek-peran w-4 h-4 text-primary-600 rounded border-gray-300 focus:ring-primary-500" value="<?= $h($kode) ?>">
                                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200 truncate"><?= $h($p['label']) ?></span>
                                    </span>
                                    <span class="shrink-0 text-xs font-semibold text-gray-500 dark:text-gray-400"><span class="jml-peran" data-peran="<?= $h($kode) ?>"><?= (int)$p['jumlah'] ?></span> akun</span>
                                </label>
                                <?php endforeach; ?>
                            </div>
                            <p id="ringkas-penerima" class="text-sm font-semibold text-gray-700 dark:text-gray-200 mt-4" aria-live="polite">Belum ada peran dipilih.</p>
                            <p id="peringatan-batas" class="hidden text-sm text-amber-600 dark:text-amber-400 mt-1"></p>
                            <p class="text-[11px] text-gray-400 mt-2">Jumlah memuat akun yang <strong>aktif</strong> dan beralamat email. Akun nonaktif tidak dikirimi. Akun staf kadang memakai email yang tidak nyata; email ke alamat seperti itu bisa gagal atau memantul.</p>
                        </section>

                        <!-- 2. Pesan -->
                        <section class="<?= $kelas_kartu ?>">
                            <h3 class="<?= $kelas_judul ?> mb-4">2. Tulis pesan</h3>
                            <div class="space-y-4">
                                <div>
                                    <div class="flex items-center justify-between mb-1.5">
                                        <label for="subjek" class="block text-xs font-semibold text-gray-600 dark:text-gray-300">Judul (subjek email)</label>
                                        <span id="cnt-subjek" class="text-[11px] text-gray-400">0/<?= PengumumanService::MAKS_SUBJEK ?></span>
                                    </div>
                                    <input type="text" id="subjek" maxlength="<?= PengumumanService::MAKS_SUBJEK ?>" autocomplete="off" placeholder="Contoh: Pemeliharaan sistem Sabtu malam" class="<?= $kelas_input ?>">
                                </div>
                                <div>
                                    <div class="flex items-center justify-between mb-1.5">
                                        <label for="isi" class="block text-xs font-semibold text-gray-600 dark:text-gray-300">Isi pesan</label>
                                        <span id="cnt-isi" class="text-[11px] text-gray-400">0/<?= PengumumanService::MAKS_ISI ?></span>
                                    </div>
                                    <textarea id="isi" rows="10" maxlength="<?= PengumumanService::MAKS_ISI ?>" placeholder="Tulis pengumuman di sini. Baris kosong memisahkan paragraf." class="<?= $kelas_input ?> resize-y"></textarea>
                                    <p class="text-[11px] text-gray-400 mt-1">Teks biasa. Setiap email diawali sapaan "Halo, [nama penerima]." Tag HTML tidak dijalankan (tampil apa adanya).</p>
                                </div>
                            </div>
                        </section>

                        <!-- 3. Kirim -->
                        <section class="<?= $kelas_kartu ?>">
                            <h3 class="<?= $kelas_judul ?> mb-4">3. Kirim</h3>
                            <div class="flex flex-col sm:flex-row gap-3">
                                <button type="button" id="tombol-uji-email" disabled class="flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-semibold rounded-xl border border-primary-500 text-primary-600 dark:text-primary-400 hover:bg-primary-50 dark:hover:bg-gray-700/60 transition disabled:opacity-50 disabled:cursor-not-allowed">
                                    <i class="fa-solid fa-flask"></i> Kirim uji ke email saya
                                </button>
                                <button type="button" id="tombol-kirim" disabled class="flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-xl shadow-md shadow-primary-500/20 transition disabled:opacity-50 disabled:cursor-not-allowed">
                                    <i class="fa-solid fa-paper-plane"></i> Kirim pengumuman
                                </button>
                            </div>
                            <p id="pesan-aksi" class="text-sm min-h-[1.25rem] mt-3"></p>
                            <p class="text-[11px] text-gray-400 mt-1">Kirim uji dulu untuk melihat tampilan email (hanya ke email admin yang login; subjek diberi awalan [UJI]). Kirim pengumuman meminta konfirmasi dan PIN admin.</p>
                        </section>
                    </div>

                    <div class="xl:col-span-2 space-y-6">
                        <!-- Pratinjau -->
                        <section class="<?= $kelas_kartu ?>">
                            <h3 class="<?= $kelas_judul ?> mb-4">Pratinjau</h3>
                            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/60 p-4">
                                <div class="text-indigo-600 dark:text-indigo-400 font-bold text-lg">RINFIS</div>
                                <div id="pv-subjek" class="font-semibold text-gray-800 dark:text-gray-100 mt-1 mb-3 break-words"></div>
                                <div id="pv-isi" class="text-sm text-gray-700 dark:text-gray-300 whitespace-pre-wrap break-words leading-relaxed"></div>
                                <div class="text-[11px] text-gray-400 mt-4 pt-3 border-t border-gray-100 dark:border-gray-700">Email ini dikirim oleh administrator RINFIS kepada pengguna terdaftar.</div>
                            </div>
                        </section>

                        <!-- Progres -->
                        <section id="panel-progres" class="hidden <?= $kelas_kartu ?>">
                            <h3 class="<?= $kelas_judul ?> mb-4">Progres pengiriman</h3>
                            <div class="w-full h-3 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
                                <div id="bar-progres" class="h-full bg-primary-600 transition-all duration-300" style="width:0%"></div>
                            </div>
                            <p id="teks-progres" class="text-sm font-medium text-gray-700 dark:text-gray-200 mt-2">Diproses 0 dari 0 (0%)</p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4 text-center">
                                <div class="p-3 rounded-xl bg-green-50 dark:bg-green-950/30"><div id="hitung-terkirim" class="text-lg font-bold text-green-700 dark:text-green-300">0</div><div class="text-[11px] text-gray-500 dark:text-gray-400">Terkirim</div></div>
                                <div class="p-3 rounded-xl bg-red-50 dark:bg-red-950/30"><div id="hitung-gagal" class="text-lg font-bold text-red-700 dark:text-red-300">0</div><div class="text-[11px] text-gray-500 dark:text-gray-400">Gagal</div></div>
                                <div class="p-3 rounded-xl bg-gray-100 dark:bg-gray-700/50"><div id="hitung-dilewati" class="text-lg font-bold text-gray-700 dark:text-gray-200">0</div><div class="text-[11px] text-gray-500 dark:text-gray-400">Dilewati</div></div>
                            </div>
                            <p id="pesan-progres" class="text-sm min-h-[1.25rem] mt-4"></p>
                            <div id="daftar-gagal" class="hidden mt-3 text-xs text-gray-600 dark:text-gray-300 bg-gray-50 dark:bg-gray-900/60 border border-gray-200 dark:border-gray-700 rounded-xl p-3 max-h-48 overflow-y-auto"></div>
                            <div class="flex gap-2 mt-4">
                                <button type="button" id="tombol-lanjut" class="hidden px-4 py-2 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-xl transition">Lanjutkan</button>
                                <button type="button" id="tombol-batal" class="hidden px-4 py-2 text-sm font-semibold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 rounded-xl transition">Batalkan</button>
                            </div>
                        </section>

                        <!-- Catatan -->
                        <section class="<?= $kelas_kartu ?>">
                            <h3 class="<?= $kelas_judul ?> mb-3">Perlu diketahui</h3>
                            <ul class="text-xs text-gray-500 dark:text-gray-400 space-y-2 list-disc pl-4 leading-relaxed">
                                <li>Setiap penerima mendapat emailnya sendiri; alamat penerima lain tidak terlihat.</li>
                                <li>Batas <?= (int)$ringkasan['maks_penerima'] ?> penerima per pengumuman. Akun Gmail gratis hanya sekitar 500 email per 24 jam, dan kuota itu dipakai bersama kode OTP lupa sandi dan email pemberitahuan paket. Belum ada pencatatan "sudah berapa terkirim hari ini", jadi pantau sendiri bila sering mengirim.</li>
                                <li>Pengiriman bertahap: biarkan halaman terbuka sampai selesai. Bila halaman tertutup di tengah jalan, buka halaman ini lagi untuk melanjutkan atau membatalkan (berlaku 2 jam).</li>
                                <li>Email yang sudah terkirim tidak bisa ditarik kembali.</li>
                            </ul>
                        </section>
                    </div>
                </div>
            </main>

    <!-- Konfirmasi kirim + PIN admin -->
    <div id="modal-kirim" class="fixed inset-0 z-[110] hidden items-center justify-center p-4 bg-gray-900/60 backdrop-blur-sm">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-sm max-h-[90dvh] overflow-y-auto p-6 space-y-4 border border-gray-100 dark:border-gray-700">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary-50 dark:bg-gray-700 text-primary-600 dark:text-primary-400 flex items-center justify-center"><i class="fa-solid fa-paper-plane"></i></div>
                <h3 class="text-base font-bold text-gray-800 dark:text-white">Kirim pengumuman?</h3>
            </div>
            <p id="konfirmasi-ringkas" class="text-sm text-gray-600 dark:text-gray-300 break-words"></p>
            <div>
                <label for="pin-kirim" class="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">PIN admin</label>
                <input type="password" id="pin-kirim" inputmode="numeric" autocomplete="off" maxlength="8" class="w-full px-4 py-2.5 text-sm tracking-widest bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500">
                <p id="pesan-modal" class="text-xs min-h-[1rem] mt-1.5"></p>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" id="tombol-batal-modal" class="px-4 py-2 rounded-xl text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition">Batal</button>
                <button type="button" id="tombol-konfirmasi" class="px-4 py-2 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-sm font-semibold transition disabled:opacity-60">Kirim</button>
            </div>
        </div>
    </div>

    <script>window.PENGUMUMAN_CFG = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
    <script src="<?= $h($base_proyek) ?>/assets/js/halaman-admin/pengumuman.js?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/js/halaman-admin/pengumuman.js') ?: 1) ?>"></script>
<?php require_once __DIR__ . '/../../include/halaman-admin/footer.php'; ?>
