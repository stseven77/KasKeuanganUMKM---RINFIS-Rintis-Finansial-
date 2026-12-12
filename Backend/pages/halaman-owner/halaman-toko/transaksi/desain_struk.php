<?php
// pages/halaman-owner/halaman-toko/transaksi/desain_struk.php
//
// Desain Struk (26-11-2026). Setiap toko mengatur sendiri tampilan struk pembayarannya: apa yang dicetak (logo perusahaan, nama, alamat,
// telepon, pelanggan, nomor antrean, kasir, metode bayar, catatan item, "Anda hemat"), teks atas dan bawah (mis. slogan, jam buka, Wi-Fi,
// ucapan terima kasih), lebar kertas 58 / 80 mm, ukuran huruf, perataan, dan gaya garis. Pratinjau di sisi kanan memakai kode struk yang SAMA
// dengan yang dicetak (assets/js/umum/struk.js), jadi yang terlihat = yang tercetak. Tiga contoh gaya siap pakai (Ringkas, Standar, Lengkap) untuk
// yang belum tahu mulai dari mana.
//
// Logo berasal dari PERUSAHAAN (diunggah di halaman Perusahaan, paket Enterprise / Custom); toko tanpa logo perusahaan tidak mencetak logo.
// Penyimpanan lewat process/transaksi/desain_struk_process.php (DesainStrukController: CSRF + toko + hak halaman diperiksa server).
ob_start();
require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!');window.location.href='../dashboard.php';</script>";
    exit;
}

if (empty($_SESSION['kasir_csrf_token'])) {
    $_SESSION['kasir_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['kasir_csrf_token'];
$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$layanan = new \App\Services\Transaksi\PengaturanStrukService($pdo);
$siap = false;
$desain = \App\Services\Transaksi\PengaturanStrukService::BAWAAN;
$toko_struk = ['nama_toko' => '', 'alamat' => '', 'telepon' => '', 'perusahaan_id' => null];
$logo_nama = null;
$galat = null;

try {
    $siap = $layanan->skemaSiap();
    $desain = $layanan->untukToko((int)$active_toko_id);
    $toko_struk = (new \App\Repositories\Toko\TokoRepository($pdo))->untukStruk((int)$active_toko_id) ?? $toko_struk;
    $logo_nama = $layanan_perusahaan->logoTersedia(!empty($toko_struk['perusahaan_id']) ? (int)$toko_struk['perusahaan_id'] : null);
} catch (\Throwable $e) {
    error_log('desain_struk.php: ' . $e->getMessage());
    $galat = 'Pengaturan struk gagal dimuat. Coba muat ulang halaman.';
}

$bisa_atur_logo = ($role_user === 'owner' || $role_user === 'penjaga_pusat') && $nav_tampil('multicabang/perusahaan.php');
$tautan_perusahaan = $bisa_atur_logo ? $base_multi . '/perusahaan.php#detail' : null;
$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/desain_struk.js') ?: 1;
$struk_versi = @filemtime(__DIR__ . '/../../../../assets/js/umum/struk.js') ?: 1;

$kelas_input = 'w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500';
$kelas_kartu = 'bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-5';

// Pilihan isi struk: [kunci, label, keterangan]
$isi_struk = [
    ['tampil_logo', 'Logo perusahaan', $logo_nama !== null ? 'Logo dari halaman Perusahaan' : 'Belum ada logo perusahaan'],
    ['tampil_nama_toko', 'Nama toko', ''],
    ['tampil_alamat', 'Alamat toko', ''],
    ['tampil_telepon', 'Telepon toko', ''],
    ['tampil_pelanggan', 'Nama pelanggan', ''],
    ['tampil_antrian', 'Nomor antrean', 'Angka besar untuk memanggil pesanan'],
    ['tampil_kasir', 'Nama kasir', ''],
    ['tampil_metode', 'Metode pembayaran', ''],
    ['tampil_catatan', 'Catatan per item', 'Mis. "tidak pedas"'],
    ['tampil_hemat', 'Total hemat', 'Hanya muncul bila ada diskon'],
];
$cfg_js = [
    'tokoId' => (int)$active_toko_id,
    'csrf' => $csrf,
    'endpoint' => $base_proyek . '/process/transaksi/desain_struk_process.php',
    'toko' => ['nama' => (string)$toko_struk['nama_toko'], 'alamat' => trim((string)($toko_struk['alamat'] ?? '')), 'telepon' => trim((string)($toko_struk['telepon'] ?? ''))],
    'logo' => $logo_nama ?? '',
    'kasir' => (string)$nama_user,
    'desain' => $desain,
];
?>

<main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">

    <div class="min-w-0">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">Desain Struk</h1>
        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Atur tampilan struk pembayaran <b><?= $h($toko_struk['nama_toko']) ?></b>. Berlaku untuk struk yang dicetak di Kasir, Riwayat Transaksi, dan struk digital pelanggan. Pratinjau di kanan memakai tampilan cetak yang sama.</p>
    </div>

    <?php if ($galat): ?>
    <div class="p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm" role="alert"><?= $h($galat) ?></div>
    <?php endif; ?>

    <?php if (!$siap && !$galat): ?>
    <div class="p-4 rounded-2xl border border-amber-200 dark:border-amber-900 bg-amber-50 dark:bg-amber-950/30 text-amber-800 dark:text-amber-300 text-sm" role="alert">
        Desain struk belum siap disimpan: jalankan <code>database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql</code> di phpMyAdmin, lalu muat ulang halaman ini. Sementara itu struk memakai desain bawaan.
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-6 items-start">

        <!-- ============ FORMULIR ============ -->
        <form id="form-desain" class="space-y-5 min-w-0" autocomplete="off" novalidate>

            <!-- Gaya siap pakai -->
            <section class="<?= $kelas_kartu ?>">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Mulai dari gaya siap pakai</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mb-3">Pilih satu lalu sesuaikan. Belum disimpan sebelum menekan <b>Simpan Desain</b>.</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <button type="button" data-gaya="ringkas" class="gaya-tombol text-left p-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:border-indigo-400 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition">
                        <span class="block text-sm font-bold text-slate-900 dark:text-white"><i class="fa-solid fa-leaf text-emerald-500 mr-1"></i> Ringkas</span>
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Hemat kertas: kertas 58 mm, hanya nama, item, dan total.</span>
                    </button>
                    <button type="button" data-gaya="standar" class="gaya-tombol text-left p-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:border-indigo-400 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition">
                        <span class="block text-sm font-bold text-slate-900 dark:text-white"><i class="fa-solid fa-receipt text-indigo-500 mr-1"></i> Standar</span>
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Seimbang: logo, alamat, antrean, kasir, dan terima kasih.</span>
                    </button>
                    <button type="button" data-gaya="lengkap" class="gaya-tombol text-left p-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:border-indigo-400 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition">
                        <span class="block text-sm font-bold text-slate-900 dark:text-white"><i class="fa-solid fa-star text-amber-500 mr-1"></i> Lengkap</span>
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Semua keterangan dan huruf lebih besar, nyaman dibaca.</span>
                    </button>
                </div>
            </section>

            <!-- Isi struk -->
            <section class="<?= $kelas_kartu ?>">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3">Isi struk</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <?php foreach ($isi_struk as [$kunci, $label, $ket]):
                        $mati = $kunci === 'tampil_logo' && $logo_nama === null;
                    ?>
                    <label class="flex items-start gap-3 p-3 rounded-xl border border-slate-200 dark:border-slate-700 <?= $mati ? 'opacity-60' : 'cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50' ?> transition">
                        <input type="checkbox" name="<?= $h($kunci) ?>" value="1" <?= !empty($desain[$kunci]) ? 'checked' : '' ?> <?= $mati ? 'disabled' : '' ?> class="mt-0.5 w-4 h-4 accent-indigo-600 shrink-0 isi-cek">
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-slate-800 dark:text-slate-100"><?= $h($label) ?></span>
                            <?php if ($ket !== ''): ?><span class="block text-[11px] text-slate-500 dark:text-slate-400"><?= $h($ket) ?></span><?php endif; ?>
                        </span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php if ($logo_nama === null): ?>
                <p class="mt-3 text-[11px] text-slate-500 dark:text-slate-400"><i class="fa-regular fa-image mr-1"></i>
                    Untuk mencetak logo, unggah logo perusahaan
                    <?php if ($tautan_perusahaan !== null): ?>di <a href="<?= $h($tautan_perusahaan) ?>" class="text-indigo-600 dark:text-indigo-400 font-semibold hover:underline">halaman Perusahaan</a>
                    <?php else: ?>(diatur owner di halaman Perusahaan, paket Enterprise / Custom)<?php endif; ?>.</p>
                <?php endif; ?>
            </section>

            <!-- Teks -->
            <section class="<?= $kelas_kartu ?> space-y-4">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Teks pada struk</h2>
                <div class="space-y-1">
                    <label for="ds-judul" class="text-xs font-bold text-slate-700 dark:text-slate-300">Judul <span class="font-normal text-slate-400">(di bawah nama toko; kosongkan bila tidak perlu)</span></label>
                    <input type="text" id="ds-judul" name="judul" maxlength="60" value="<?= $h($desain['judul']) ?>" placeholder="Struk Pembayaran" class="<?= $kelas_input ?>">
                </div>
                <div class="space-y-1">
                    <label for="ds-atas" class="text-xs font-bold text-slate-700 dark:text-slate-300">Teks atas <span class="font-normal text-slate-400">(slogan, jam buka, akun media sosial; satu baris per kalimat)</span></label>
                    <textarea id="ds-atas" name="teks_atas" rows="2" maxlength="150" placeholder="Kopi &amp; roti sejak 2020&#10;Buka setiap hari 08.00 - 22.00" class="<?= $kelas_input ?>"><?= $h($desain['teks_atas']) ?></textarea>
                </div>
                <div class="space-y-1">
                    <label for="ds-bawah" class="text-xs font-bold text-slate-700 dark:text-slate-300">Teks bawah <span class="font-normal text-slate-400">(ucapan terima kasih, Wi-Fi, kebijakan tukar barang)</span></label>
                    <textarea id="ds-bawah" name="teks_bawah" rows="3" maxlength="300" placeholder="Terima kasih sudah berkunjung!&#10;Wi-Fi: kopiku / pass: 12345678" class="<?= $kelas_input ?>"><?= $h($desain['teks_bawah']) ?></textarea>
                </div>
            </section>

            <!-- Tampilan -->
            <section class="<?= $kelas_kartu ?> space-y-4">
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tampilan</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1">
                        <label for="ds-lebar" class="text-xs font-bold text-slate-700 dark:text-slate-300">Lebar kertas</label>
                        <select id="ds-lebar" name="lebar_kertas" class="<?= $kelas_input ?>">
                            <option value="58" <?= $desain['lebar_kertas'] === '58' ? 'selected' : '' ?>>58 mm (printer kecil / portabel)</option>
                            <option value="80" <?= $desain['lebar_kertas'] === '80' ? 'selected' : '' ?>>80 mm (printer kasir standar)</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="ds-huruf" class="text-xs font-bold text-slate-700 dark:text-slate-300">Ukuran huruf</label>
                        <select id="ds-huruf" name="ukuran_huruf" class="<?= $kelas_input ?>">
                            <option value="kecil" <?= $desain['ukuran_huruf'] === 'kecil' ? 'selected' : '' ?>>Kecil (muat lebih banyak)</option>
                            <option value="normal" <?= $desain['ukuran_huruf'] === 'normal' ? 'selected' : '' ?>>Normal</option>
                            <option value="besar" <?= $desain['ukuran_huruf'] === 'besar' ? 'selected' : '' ?>>Besar (mudah dibaca)</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="ds-rata" class="text-xs font-bold text-slate-700 dark:text-slate-300">Perataan kepala dan penutup</label>
                        <select id="ds-rata" name="perataan" class="<?= $kelas_input ?>">
                            <option value="tengah" <?= $desain['perataan'] === 'tengah' ? 'selected' : '' ?>>Di tengah</option>
                            <option value="kiri" <?= $desain['perataan'] === 'kiri' ? 'selected' : '' ?>>Rata kiri</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="ds-garis" class="text-xs font-bold text-slate-700 dark:text-slate-300">Garis pemisah</label>
                        <select id="ds-garis" name="gaya_garis" class="<?= $kelas_input ?>">
                            <option value="putus" <?= $desain['gaya_garis'] === 'putus' ? 'selected' : '' ?>>Putus-putus</option>
                            <option value="titik" <?= $desain['gaya_garis'] === 'titik' ? 'selected' : '' ?>>Titik-titik</option>
                            <option value="solid" <?= $desain['gaya_garis'] === 'solid' ? 'selected' : '' ?>>Garis penuh</option>
                        </select>
                    </div>
                </div>
            </section>

            <!-- Tombol -->
            <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3">
                <button type="button" id="ds-reset" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 transition"><i class="fa-solid fa-rotate-left mr-1"></i> Kembalikan ke bawaan</button>
                <div class="flex items-center gap-3">
                    <span id="ds-status" class="text-xs font-semibold text-slate-400" role="status"></span>
                    <button type="submit" id="ds-simpan" <?= $siap ? '' : 'disabled' ?> class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-bold shadow-md transition"><i class="fa-solid fa-floppy-disk mr-1"></i> Simpan Desain</button>
                </div>
            </div>
        </form>

        <!-- ============ PRATINJAU ============ -->
        <aside class="lg:sticky lg:top-24 space-y-3 min-w-0">
            <div class="<?= $kelas_kartu ?> !p-4">
                <div class="flex items-center justify-between gap-2 mb-3">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white"><i class="fa-regular fa-eye mr-1 text-indigo-500"></i> Pratinjau</h2>
                    <span id="ds-ukuran" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-500"></span>
                </div>
                <div class="rounded-xl bg-slate-100 dark:bg-slate-800 p-3 overflow-auto max-h-[70vh]">
                    <iframe id="ds-pratinjau" title="Pratinjau struk" sandbox="allow-same-origin" class="block mx-auto bg-white shadow-md border-0 w-[80mm] max-w-full" style="min-height:24rem"></iframe>
                </div>
                <div class="grid grid-cols-2 gap-2 mt-3">
                    <button type="button" id="ds-cetak" class="px-3 py-2.5 rounded-xl bg-slate-900 dark:bg-white text-white dark:text-slate-900 text-xs font-bold hover:opacity-90 transition"><i class="fa-solid fa-print mr-1"></i> Cetak contoh</button>
                    <button type="button" id="ds-png" class="px-3 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold hover:bg-slate-50 dark:hover:bg-slate-800 transition"><i class="fa-solid fa-image mr-1"></i> Unduh PNG</button>
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-2">Data pada contoh hanya untuk pratinjau, bukan transaksi sungguhan.</p>
            </div>
        </aside>
    </div>
</main>

<div id="dsToast" role="status" aria-live="polite"
     class="fixed top-5 right-5 z-[130] max-w-[90vw] bg-slate-900 text-white px-4 py-3 rounded-xl shadow-xl text-xs font-medium transform -translate-y-[200%] transition-transform duration-300 flex items-center gap-2">
    <i id="dsToastIkon" class="fa-solid fa-circle-check text-emerald-400"></i><span id="dsToastPesan">Notifikasi</span>
</div>

<script>window.DESAIN_STRUK_CFG = <?= json_encode($cfg_js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="<?= $h($base_proyek) ?>/assets/js/umum/struk.js?v=<?= (int)$struk_versi ?>"></script>
<script src="<?= $h($base_proyek) ?>/assets/js/halaman-owner/desain_struk.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
