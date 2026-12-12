<?php
// pages/halaman-owner/halaman-multicabang/perusahaan.php
//
// Perusahaan (23-11-2026), halaman Multi Cabang untuk owner utama paket Bisnis / Enterprise / Custom:
//   DETAIL PERUSAHAAN (hanya paket Enterprise dan Custom): nama, alamat pusat, telepon, email bisnis, dan logo struk. Data ini
//   juga diminta lewat modal saat owner Enterprise / Custom pertama kali masuk (include/halaman-owner/modal_perusahaan.php).
//   Paket Bisnis melihat kartu keterangan saja.
//
// Isolasi: perusahaan dan daftar cabang dibaca dari akun yang login ($perusahaan_id dari header.php); penyimpanan lewat
// process/perusahaan/perusahaan_process.php (PerusahaanController: gerbang berlapis).
require_once __DIR__ . '/../../../include/halaman-owner/header.php';

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$punya_data_perusahaan = \App\Services\Akses\PaketService::punyaDataPerusahaan($paket_user);
$perusahaan = null;
$daftar_toko = [];
$galat = null;

try {
    $perusahaan = $perusahaan_id ? $layanan_perusahaan->ambil((int)$perusahaan_id) : null;
    $daftar_toko = (new \App\Repositories\Toko\TokoRepository($pdo))->milikPerusahaan((int)$perusahaan_id);
} catch (\Throwable $e) {
    error_log('perusahaan.php: ' . $e->getMessage());
    $galat = 'Data perusahaan gagal dimuat. Coba muat ulang halaman.';
}

$kelas_input = 'w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500';

// Logo perusahaan (26-11-2026): tampil di struk pembayaran semua toko perusahaan ini. Berkas di upload-foto/foto-logo/.
$logo_nama = null;
try {
    $logo_nama = $layanan_perusahaan->logoTersedia($perusahaan_id ? (int)$perusahaan_id : null);
} catch (\Throwable $e) {
    error_log('perusahaan.php logo: ' . $e->getMessage());
}
$logo_url = $logo_nama !== null ? $base_proyek . '/upload-foto/foto-logo/' . rawurlencode($logo_nama) : null;

$nama_perusahaan_tampil = $perusahaan ? \App\Services\Perusahaan\PerusahaanService::tampil($perusahaan['nama_perusahaan']) : '';
$jumlah_cabang = count($daftar_toko);
$cfg_js = [
    'endpoint' => $base_proyek . '/process/perusahaan/perusahaan_process.php',
    'csrf' => $csrf_akses,
    'jumlahCabang' => $jumlah_cabang,
];
?>
    <main class="flex-1 max-w-5xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">

        <?php if ($skema_pesan !== null): ?>
        <div class="flex items-start gap-3 p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm" role="alert">
            <i class="fa-solid fa-triangle-exclamation mt-0.5"></i><span class="min-w-0"><?= $h($skema_pesan) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($galat): ?>
        <div class="flex items-start gap-3 p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm" role="alert">
            <i class="fa-solid fa-circle-exclamation mt-0.5"></i><span class="min-w-0"><?= $h($galat) ?></span>
        </div>
        <?php endif; ?>

        <!-- Ringkasan -->
        <section class="bg-gradient-to-r from-indigo-900 to-indigo-800 rounded-3xl p-6 sm:p-8 text-white shadow-xl flex flex-col md:flex-row md:items-center justify-between gap-5 relative overflow-hidden">
            <div class="absolute -right-8 -bottom-10 opacity-10 text-9xl pointer-events-none"><i class="fa-solid fa-building"></i></div>
            <div class="relative z-10 min-w-0">
                <?php if ($logo_url !== null): ?>
                <span class="inline-flex w-14 h-14 rounded-2xl bg-white items-center justify-center overflow-hidden mb-2 p-1.5"><img src="<?= $h($logo_url) ?>" alt="Logo perusahaan" class="max-w-full max-h-full object-contain"></span><br>
                <?php endif; ?>
                <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-white/15 border border-white/20">Pusat</span>
                <h2 class="text-xl sm:text-3xl font-extrabold tracking-tight truncate mt-2"><?= $nama_perusahaan_tampil !== '' ? $h($nama_perusahaan_tampil) : 'Perusahaan Anda' ?></h2>
                <p class="text-indigo-100 text-xs sm:text-sm mt-1"><?= (int)$jumlah_cabang ?> cabang &middot; <?= $punya_data_perusahaan ? 'lengkapi data dan logo perusahaan' : 'data perusahaan tersedia di paket Enterprise dan Custom' ?>.</p>
            </div>
        </section>

        <!-- 1. DETAIL PERUSAHAAN -->
        <section id="detail" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-5 sm:p-6 min-w-0">
            <div class="mb-4">
                <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2"><i class="fa-solid fa-building text-indigo-600"></i> Detail Perusahaan</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Identitas perusahaan yang menaungi semua cabang Anda.</p>
            </div>

            <?php if (!$punya_data_perusahaan): ?>
            <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300 flex items-start gap-2">
                <i class="fa-solid fa-lock mt-0.5 text-slate-400"></i>
                <span>Data perusahaan (nama, alamat pusat, telepon, email bisnis) tersedia untuk paket <b>Enterprise</b> dan <b>Custom</b>. Paket Anda saat ini: <b><?= $h($paket_info['label']) ?></b>.</span>
            </div>
            <?php else: ?>
            <form id="form-perusahaan" class="grid grid-cols-1 md:grid-cols-2 gap-4 min-w-0" autocomplete="off" novalidate>
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="csrf" value="<?= $h($csrf_akses) ?>">
                <div class="space-y-1 md:col-span-2">
                    <label for="p-nama" class="text-xs font-bold text-slate-700 dark:text-slate-300">Nama Perusahaan <span class="text-rose-500">*</span></label>
                    <input type="text" id="p-nama" name="nama_perusahaan" value="<?= $h($nama_perusahaan_tampil) ?>" maxlength="255" required placeholder="mis. PT Kopi Nusantara" class="<?= $kelas_input ?>">
                </div>
                <div class="space-y-1 md:col-span-2">
                    <label for="p-alamat" class="text-xs font-bold text-slate-700 dark:text-slate-300">Alamat Pusat</label>
                    <textarea id="p-alamat" name="alamat_pusat" rows="2" maxlength="1000" class="<?= $kelas_input ?>"><?= $h($perusahaan ? \App\Services\Perusahaan\PerusahaanService::tampil($perusahaan['alamat_pusat']) : '') ?></textarea>
                </div>
                <div class="space-y-1">
                    <label for="p-telepon" class="text-xs font-bold text-slate-700 dark:text-slate-300">Telepon</label>
                    <input type="tel" id="p-telepon" name="telepon" value="<?= $h($perusahaan ? \App\Services\Perusahaan\PerusahaanService::tampil($perusahaan['telepon']) : '') ?>" maxlength="20" class="<?= $kelas_input ?>">
                </div>
                <div class="space-y-1">
                    <label for="p-email" class="text-xs font-bold text-slate-700 dark:text-slate-300">Email Bisnis</label>
                    <input type="email" id="p-email" name="email_bisnis" value="<?= $h($perusahaan ? \App\Services\Perusahaan\PerusahaanService::tampil($perusahaan['email_bisnis']) : '') ?>" maxlength="255" class="<?= $kelas_input ?>">
                </div>
                <!-- Logo perusahaan (26-11-2026): tampil di struk pembayaran; atur tampilannya di Desain Struk -->
                <div class="md:col-span-2 space-y-1.5">
                    <label for="p-logo" class="text-xs font-bold text-slate-700 dark:text-slate-300">Logo Perusahaan <span class="font-normal text-slate-400">(tampil di struk &middot; JPG, PNG, atau WebP, maks 2 MB)</span></label>
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="w-16 h-16 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 flex items-center justify-center overflow-hidden shrink-0">
                            <img id="p-logo-pratinjau" src="<?= $h($logo_url ?? '') ?>" alt="Pratinjau logo" class="max-w-full max-h-full object-contain <?= $logo_url === null ? 'hidden' : '' ?>">
                            <i id="p-logo-ikon" class="fa-regular fa-image text-xl text-slate-300 dark:text-slate-600 <?= $logo_url !== null ? 'hidden' : '' ?>"></i>
                        </span>
                        <div class="min-w-0 space-y-1.5">
                            <input type="file" name="logo" id="p-logo" accept="image/jpeg,image/png,image/webp"
                                   class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:text-xs file:font-bold hover:file:bg-indigo-100 dark:file:bg-indigo-950/40 dark:file:text-indigo-300">
                            <?php if ($logo_url !== null): ?>
                            <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 cursor-pointer">
                                <input type="checkbox" name="hapus_logo" value="1" id="p-hapus-logo" class="rounded border-slate-300 text-rose-600"> Hapus logo saat ini
                            </label>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="md:col-span-2 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <p id="p-pesan" class="hidden text-xs font-semibold rounded-lg px-3 py-2" role="alert"></p>
                    <button type="submit" id="p-simpan" class="sm:ml-auto px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md transition active:scale-95 disabled:opacity-60"><i class="fa-solid fa-floppy-disk mr-1"></i> Simpan Data Perusahaan</button>
                </div>
            </form>
            <?php endif; ?>
        </section>
    </main>

    <script>window.PERUSAHAAN_CFG = <?= json_encode($cfg_js, JSON_UNESCAPED_SLASHES) ?>;</script>
    <script src="<?= $h($base_proyek) ?>/assets/js/halaman-owner/perusahaan.js?v=<?= (int)(@filemtime(__DIR__ . '/../../../assets/js/halaman-owner/perusahaan.js') ?: 1) ?>"></script>
<?php
require_once __DIR__ . '/../../../include/halaman-owner/footer.php';
