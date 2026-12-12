<?php
// pages/halaman-owner/halaman-toko/keuangan/akun_pembayaran.php

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

// Toko yang diproses = toko aktif dari header ($active_toko_id, dipilih lewat tombol toko di header).
if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!'); window.location.href='../dashboard.php';</script>";
    exit;
}

/*
|--------------------------------------------------------------------------
| Helper tampilan
|--------------------------------------------------------------------------
*/
function akun_h($nilai): string
{
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

function akun_rupiah($angka): string
{
    $angka = (float)$angka;

    return 'Rp ' . number_format($angka, floor($angka) == $angka ? 0 : 2, ',', '.');
}

/* Jenis akun (enum akun_pembayaran.jenis) -> label dan ikon */
$jenis_meta = [
    'bank' => ['label' => 'Transfer Bank', 'ikon' => 'fa-building-columns', 'no' => 'No. Rekening'],
    'e-wallet' => ['label' => 'Dompet Digital', 'ikon' => 'fa-wallet', 'no' => 'No. HP / ID'],
    'tunai' => ['label' => 'Kas Tunai', 'ikon' => 'fa-cash-register', 'no' => 'Nomor']
];

/* Foto QRIS disimpan di upload-foto/foto-qris/ (sejajar dengan assets/ dan include/) */
$url_qris = '../../../../upload-foto/foto-qris/';

/*
|--------------------------------------------------------------------------
| Hak ubah: hanya pemilik. Karyawan hanya melihat (server menegakkan aturan yang sama
| di AksesService::alasanKelolaKeuanganDitolak).
|--------------------------------------------------------------------------
*/
$boleh_kelola = in_array($role_user, $role_pemilik, true);

/*
|--------------------------------------------------------------------------
| Ambil akun milik toko aktif
|--------------------------------------------------------------------------
*/
$akun_list = [];
$galat_data = '';

try {
    $akun_list = (new \App\Repositories\Toko\AkunPembayaranRepository($pdo))->daftarByToko((int)$active_toko_id);
} catch (Throwable $e) {
    error_log('akun_pembayaran (halaman): ' . $e->getMessage());

    $galat_data = str_contains($e->getMessage(), 'foto_qris')
        ? 'Kolom foto_qris belum ada di database. Jalankan database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql, lalu muat ulang halaman ini.'
        : 'Data akun pembayaran tidak dapat dimuat. Silakan coba lagi.';
}

$total_akun = count($akun_list);
$total_saldo = 0.0;
$total_qris = 0;
$akun_js = [];

foreach ($akun_list as $a) {
    $total_saldo += (float)$a['saldo'];

    $foto = trim((string)($a['foto_qris'] ?? ''));
    $boleh_qris = in_array($a['jenis'], ['bank', 'e-wallet'], true);

    if ($foto !== '' && $boleh_qris) {
        $total_qris++;
    }

    $akun_js[(int)$a['id']] = [
        'id' => (int)$a['id'],
        'nama' => (string)$a['nama_akun'],
        'jenis' => (string)$a['jenis'],
        'nomor' => (string)($a['nomor_rekening'] ?? ''),
        'pemilik' => (string)($a['nama_pemilik'] ?? ''),
        'saldo' => (float)$a['saldo'],
        'utama' => $a['utama'] === 'iya',
        'qris' => ($foto !== '' && $boleh_qris) ? $url_qris . rawurlencode(basename($foto)) : ''
    ];
}

$status_msg = (string)($_GET['status'] ?? '');
$status_pesan = trim((string)($_GET['msg'] ?? ''));

$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/akun_pembayaran.js') ?: 1;
?>

<!-- =========================================================
     MAIN CONTENT
========================================================= -->
<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">

    <!-- PESAN HASIL (dari process/keuangan/akun_pembayaran_process.php) -->
    <?php if ($status_msg === 'success' || $status_msg === 'error'): ?>
        <?php $status_error = ($status_msg === 'error'); ?>

        <div class="p-4 rounded-xl border text-sm flex items-center justify-between gap-3 <?= $status_error
            ? 'bg-rose-50 dark:bg-rose-950/50 border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300'
            : 'bg-emerald-50 dark:bg-emerald-950/50 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300' ?>">

            <div class="flex items-center gap-2 min-w-0">
                <i class="fa-solid <?= $status_error ? 'fa-circle-exclamation' : 'fa-circle-check' ?> text-lg shrink-0"></i>
                <span><?= akun_h($status_pesan !== ''
                    ? $status_pesan
                    : ($status_error ? 'Terjadi kesalahan.' : 'Operasi berhasil.')) ?></span>
            </div>

            <button type="button" onclick="this.parentElement.remove()" aria-label="Tutup pesan"
                class="shrink-0 <?= $status_error ? 'text-rose-500 hover:text-rose-700' : 'text-emerald-500 hover:text-emerald-700' ?>">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    <?php endif; ?>

    <?php if ($galat_data !== ''): ?>
        <div class="p-4 rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 text-sm flex items-start gap-2">
            <i class="fa-solid fa-triangle-exclamation text-lg shrink-0 mt-0.5"></i>
            <span><?= akun_h($galat_data) ?></span>
        </div>
    <?php endif; ?>

    <!-- =====================================================
         HEADER AKSI + TOKO YANG DIPROSES
    ====================================================== -->
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 p-5 sm:p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
        <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Daftar Rekening &amp; E-Wallet</h2>

                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-100 dark:border-indigo-900 text-indigo-700 dark:text-indigo-300 text-[11px] font-bold max-w-full"
                    title="Toko yang sedang diproses (ganti lewat tombol toko di header)">
                    <i class="fa-solid fa-store text-[10px] shrink-0"></i>
                    <span class="truncate"><?= akun_h($nama_toko_aktif) ?></span>
                </span>
            </div>

            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                Akun di bawah ini hanya berlaku untuk toko di atas dan muncul sebagai pilihan metode pembayaran di Kasir.
                Foto QRIS (opsional) tampil otomatis saat akun itu dipilih untuk membayar.
            </p>
        </div>

        <?php if ($boleh_kelola): ?>
            <button type="button" onclick="akunBukaTambah()"
                class="w-full sm:w-auto px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs flex items-center justify-center gap-2 shadow-md shadow-indigo-200 dark:shadow-none transition shrink-0">
                <i class="fa-solid fa-plus text-xs"></i> Tambah Akun Pembayaran
            </button>
        <?php endif; ?>
    </div>

    <?php if (!$boleh_kelola): ?>
        <div class="p-4 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-100/60 dark:bg-slate-900 text-slate-600 dark:text-slate-300 text-xs flex items-center gap-2">
            <i class="fa-solid fa-lock text-slate-400"></i>
            Anda dapat melihat akun pembayaran dan menampilkan QRIS. Hanya owner yang dapat menambah, mengubah, atau menghapus akun.
        </div>
    <?php endif; ?>

    <!-- =====================================================
         RINGKASAN
    ====================================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">

        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 flex items-center gap-3 shadow-sm">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-credit-card"></i>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide">Total Akun</div>
                <div class="text-lg font-extrabold text-slate-900 dark:text-white"><?= $total_akun ?></div>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 flex items-center gap-3 shadow-sm">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-wallet"></i>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide">Total Saldo Semua Akun</div>
                <div class="text-lg font-extrabold text-slate-900 dark:text-white truncate"><?= akun_h(akun_rupiah($total_saldo)) ?></div>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 flex items-center gap-3 shadow-sm">
            <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-qrcode"></i>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide">Akun dengan QRIS</div>
                <div class="text-lg font-extrabold text-slate-900 dark:text-white"><?= $total_qris ?> <span class="text-xs font-semibold text-slate-400">dari <?= $total_akun ?></span></div>
            </div>
        </div>

    </div>

    <!-- =====================================================
         DAFTAR AKUN
    ====================================================== -->
    <?php if ($total_akun === 0): ?>

        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center text-2xl mb-4">
                <i class="fa-solid fa-credit-card"></i>
            </div>
            <h3 class="text-sm font-bold text-slate-800 dark:text-white">Belum ada akun pembayaran</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-sm mx-auto">
                Tambahkan kas tunai, rekening bank, atau e-wallet agar bisa dipilih sebagai metode pembayaran di Kasir.
            </p>
            <?php if ($boleh_kelola): ?>
                <button type="button" onclick="akunBukaTambah()"
                    class="mt-5 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs inline-flex items-center gap-2 shadow-md shadow-indigo-200 dark:shadow-none transition">
                    <i class="fa-solid fa-plus text-xs"></i> Tambah Akun Pertama
                </button>
            <?php endif; ?>
        </div>

    <?php else: ?>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6" id="accountGrid">

            <?php foreach ($akun_list as $a): ?>
                <?php
                $id = (int)$a['id'];
                $meta = $jenis_meta[$a['jenis']] ?? $jenis_meta['tunai'];
                $utama = ($a['utama'] === 'iya');
                $boleh_qris = in_array($a['jenis'], ['bank', 'e-wallet'], true);
                $nomor = trim((string)($a['nomor_rekening'] ?? ''));
                $pemilik = trim((string)($a['nama_pemilik'] ?? ''));
                $url_foto = $akun_js[$id]['qris'];
                ?>

                <div class="bg-white dark:bg-slate-900 rounded-2xl border <?= $utama
                    ? 'border-indigo-300 dark:border-indigo-700 ring-1 ring-indigo-100 dark:ring-indigo-950'
                    : 'border-slate-200 dark:border-slate-800' ?> p-5 shadow-sm flex flex-col justify-between space-y-4 premium-hover">

                    <div>
                        <!-- Judul kartu -->
                        <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-100 dark:border-slate-800">
                            <div class="flex items-center space-x-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-sm border border-indigo-100 dark:border-indigo-900/50 shrink-0">
                                    <i class="fa-solid <?= akun_h($meta['ikon']) ?>"></i>
                                </div>
                                <div class="min-w-0">
                                    <h4 class="font-bold text-slate-900 dark:text-white text-sm truncate" title="<?= akun_h($a['nama_akun']) ?>"><?= akun_h($a['nama_akun']) ?></h4>
                                    <span class="text-[10px] text-slate-400"><?= akun_h($meta['label']) ?></span>
                                </div>
                            </div>

                            <?php if ($utama): ?>
                                <span class="px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 text-[10px] font-bold border border-indigo-200 dark:border-indigo-800 shrink-0">
                                    <i class="fa-solid fa-star text-[8px]"></i> Utama
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- Detail -->
                        <div class="py-3 space-y-1.5 text-xs text-slate-600 dark:text-slate-300">
                            <?php if ($nomor !== ''): ?>
                                <div class="flex justify-between gap-3">
                                    <span class="text-slate-400 shrink-0"><?= akun_h($meta['no']) ?>:</span>
                                    <span class="font-mono font-semibold truncate" title="<?= akun_h($nomor) ?>"><?= akun_h($nomor) ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($pemilik !== ''): ?>
                                <div class="flex justify-between gap-3">
                                    <span class="text-slate-400 shrink-0">Atas Nama:</span>
                                    <span class="font-medium truncate max-w-[180px]" title="<?= akun_h($pemilik) ?>"><?= akun_h($pemilik) ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($nomor === '' && $pemilik === ''): ?>
                                <div class="text-slate-400 italic">Tidak ada detail rekening.</div>
                            <?php endif; ?>
                        </div>

                        <!-- QRIS (hanya bank / e-wallet) -->
                        <?php if ($boleh_qris): ?>
                            <?php if ($url_foto !== ''): ?>
                                <div class="flex items-center gap-3 p-2.5 rounded-xl bg-amber-50/70 dark:bg-amber-950/20 border border-amber-100 dark:border-amber-900/40">
                                    <button type="button" onclick="akunTampilQris(<?= $id ?>)" aria-label="Tampilkan QRIS <?= akun_h($a['nama_akun']) ?>"
                                        class="w-11 h-11 rounded-lg overflow-hidden bg-white border border-amber-200 dark:border-amber-800 shrink-0 hover:ring-2 hover:ring-amber-400 transition">
                                        <img src="<?= akun_h($url_foto) ?>" alt="" loading="lazy" class="w-full h-full object-cover" onerror="this.style.display='none'">
                                    </button>
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[11px] font-bold text-amber-800 dark:text-amber-300 flex items-center gap-1">
                                            <i class="fa-solid fa-qrcode text-[10px]"></i> QRIS aktif
                                        </div>
                                        <div class="text-[10px] text-amber-700/80 dark:text-amber-400/70 truncate">Tampil di Kasir saat akun ini dipilih</div>
                                    </div>
                                    <button type="button" onclick="akunTampilQris(<?= $id ?>)"
                                        class="px-2.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-[10px] font-bold transition shrink-0">
                                        Tampilkan
                                    </button>
                                </div>
                            <?php else: ?>
                                <div class="flex items-center justify-between gap-3 p-2.5 rounded-xl border border-dashed border-slate-200 dark:border-slate-700">
                                    <div class="flex items-center gap-2 min-w-0 text-[11px] text-slate-400">
                                        <i class="fa-solid fa-qrcode shrink-0"></i>
                                        <span class="truncate">Belum ada foto QRIS</span>
                                    </div>
                                    <?php if ($boleh_kelola): ?>
                                        <button type="button" onclick="akunBukaUbah(<?= $id ?>, true)"
                                            class="text-[10px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline shrink-0">
                                            + Unggah
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Saldo + aksi -->
                    <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="text-[10px] text-slate-400 block">Saldo Akun</span>
                            <span class="text-xs font-extrabold text-indigo-600 dark:text-indigo-400 block truncate"><?= akun_h(akun_rupiah($a['saldo'])) ?></span>
                        </div>

                        <?php if ($boleh_kelola): ?>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <?php if (!$utama): ?>
                                    <button type="button" onclick="akunJadikanUtama(<?= $id ?>)" title="Jadikan akun utama kasir"
                                        class="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-amber-50 dark:hover:bg-amber-950/40 hover:text-amber-600 transition">
                                        <i class="fa-regular fa-star text-xs"></i>
                                    </button>
                                <?php endif; ?>

                                <button type="button" onclick="akunBukaUbah(<?= $id ?>)" title="Edit akun"
                                    class="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 hover:text-indigo-600 transition">
                                    <i class="fa-solid fa-pen text-xs"></i>
                                </button>

                                <button type="button" onclick="akunKonfirmasiHapus(<?= $id ?>)" title="Hapus akun"
                                    class="p-2 rounded-xl bg-red-50 dark:bg-red-950/40 text-red-600 hover:bg-red-100 dark:hover:bg-red-950/70 transition">
                                    <i class="fa-solid fa-trash text-xs"></i>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>

                </div>
            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</main>


<?php if ($boleh_kelola): ?>

<!-- =========================================================
     MODAL TAMBAH / UBAH AKUN
========================================================= -->
<div id="modal-akun"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm opacity-0 pointer-events-none transition-all duration-300">

    <div id="modal-akun-box"
        class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-md max-h-[92vh] flex flex-col overflow-hidden transform scale-95 transition-all duration-300">

        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-slate-800 shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-credit-card"></i>
                </div>
                <div class="min-w-0">
                    <h3 id="modal-akun-judul" class="font-bold text-sm sm:text-base text-slate-900 dark:text-white truncate">Tambah Akun Pembayaran</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Toko: <?= akun_h($nama_toko_aktif) ?></p>
                </div>
            </div>
            <button type="button" onclick="akunTutupModal('modal-akun')" aria-label="Tutup"
                class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-500 hover:text-slate-700 dark:hover:text-slate-200 shrink-0">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="form-akun" method="POST" enctype="multipart/form-data"
            action="../../../../process/keuangan/akun_pembayaran_process.php"
            class="flex-1 overflow-y-auto px-6 py-5 space-y-4 text-xs">

            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
            <input type="hidden" name="action_akun" id="akun-aksi" value="tambah">
            <input type="hidden" name="akun_id" id="akun-id" value="">

            <!-- JENIS -->
            <div>
                <label for="akun-jenis" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tipe Pembayaran</label>
                <select name="jenis" id="akun-jenis" onchange="akunGantiJenis()"
                    class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="bank">Transfer Bank</option>
                    <option value="e-wallet">Dompet Digital (E-Wallet)</option>
                    <option value="tunai">Kas Tunai (Laci Toko)</option>
                </select>
            </div>

            <!-- NAMA -->
            <div>
                <label for="akun-nama" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Akun <span class="text-rose-500">*</span></label>
                <input type="text" name="nama_akun" id="akun-nama" required maxlength="100"
                    placeholder="Contoh: BCA Toko, GoPay Merchant, Kas Laci"
                    class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                <p class="text-[10px] text-slate-400 mt-1">Nama ini yang muncul sebagai pilihan di Kasir.</p>
            </div>

            <!-- NOMOR -->
            <div id="akun-grup-nomor">
                <label for="akun-nomor" id="akun-label-nomor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Rekening <span class="text-slate-400 font-normal">(opsional)</span></label>
                <input type="text" name="nomor_rekening" id="akun-nomor" maxlength="100"
                    placeholder="Contoh: 1234567890"
                    class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
            </div>

            <!-- PEMILIK -->
            <div>
                <label for="akun-pemilik" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Atas Nama Pemilik / Merchant <span class="text-slate-400 font-normal">(opsional)</span></label>
                <input type="text" name="nama_pemilik" id="akun-pemilik" maxlength="100"
                    placeholder="Contoh: Budi Santoso"
                    class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
            </div>

            <!-- SALDO -->
            <div>
                <label for="akun-saldo" id="akun-label-saldo" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Saldo Awal (Rp)</label>
                <input type="number" name="saldo" id="akun-saldo" min="0" max="9999999999999.99" step="0.01" inputmode="decimal" value="0"
                    class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500" data-rupiah="desimal">
            </div>

            <!-- FOTO QRIS (opsional; hanya bank / e-wallet) -->
            <div id="akun-grup-qris" class="rounded-2xl border border-amber-200 dark:border-amber-900/50 bg-amber-50/50 dark:bg-amber-950/10 p-4 space-y-3">

                <div class="flex items-start gap-3">
                    <div class="w-9 h-9 rounded-xl bg-amber-100 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-qrcode"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="font-bold text-slate-800 dark:text-slate-100">Foto QRIS <span class="text-slate-400 font-normal">(opsional)</span></div>
                        <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5">
                            Akan ditampilkan di Kasir saat akun ini dipilih untuk membayar, supaya pelanggan bisa langsung memindainya.
                        </p>
                    </div>
                </div>

                <!-- Foto yang tersimpan (mode ubah) -->
                <div id="akun-qris-sekarang" class="hidden flex items-center gap-3 p-2.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700">
                    <img id="akun-qris-sekarang-img" src="" alt="QRIS saat ini" class="w-14 h-14 rounded-lg object-cover border border-slate-200 dark:border-slate-700 bg-white shrink-0">
                    <div class="min-w-0 flex-1">
                        <div class="text-[11px] font-semibold text-slate-700 dark:text-slate-200">QRIS saat ini</div>
                        <label class="mt-1 flex items-center gap-2 text-[11px] text-rose-600 dark:text-rose-400 cursor-pointer">
                            <input type="checkbox" name="hapus_foto_qris" id="akun-hapus-qris" value="1" class="w-3.5 h-3.5 rounded border-slate-300 accent-rose-600">
                            Hapus foto QRIS ini
                        </label>
                    </div>
                </div>

                <!-- Pilih berkas baru -->
                <label for="akun-foto-qris" id="akun-dropzone"
                    class="flex flex-col items-center justify-center gap-1 px-3 py-4 rounded-xl border-2 border-dashed border-amber-300 dark:border-amber-800 bg-white/70 dark:bg-slate-800/60 text-center cursor-pointer hover:border-amber-400 hover:bg-white dark:hover:bg-slate-800 transition">
                    <i class="fa-solid fa-cloud-arrow-up text-amber-500 text-lg"></i>
                    <span id="akun-dropzone-teks" class="text-[11px] font-semibold text-slate-700 dark:text-slate-200">Pilih foto QRIS</span>
                    <span class="text-[10px] text-slate-400">JPG, PNG, atau WebP &middot; maks. 2 MB</span>
                </label>
                <input type="file" name="foto_qris" id="akun-foto-qris" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="akunPilihFoto(this)">

                <!-- Pratinjau berkas yang baru dipilih -->
                <div id="akun-qris-baru" class="hidden flex items-center gap-3 p-2.5 rounded-xl bg-white dark:bg-slate-800 border border-emerald-200 dark:border-emerald-900">
                    <img id="akun-qris-baru-img" src="" alt="Pratinjau QRIS baru" class="w-14 h-14 rounded-lg object-cover border border-slate-200 dark:border-slate-700 bg-white shrink-0">
                    <div class="min-w-0 flex-1">
                        <div class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">Foto baru dipilih</div>
                        <div id="akun-qris-baru-nama" class="text-[10px] text-slate-500 dark:text-slate-400 truncate"></div>
                    </div>
                    <button type="button" onclick="akunBatalFoto()" aria-label="Batalkan pilihan foto"
                        class="w-7 h-7 rounded-full bg-slate-100 dark:bg-slate-700 text-slate-500 hover:text-rose-600 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                </div>

                <p id="akun-qris-galat" class="hidden text-[11px] font-semibold text-rose-600 dark:text-rose-400"></p>
            </div>

            <!-- UTAMA -->
            <div>
                <label class="flex items-center gap-2 pt-1 cursor-pointer">
                    <input type="checkbox" name="utama" id="akun-utama" value="1" class="w-4 h-4 rounded border-slate-300 accent-indigo-600">
                    <span class="font-medium text-slate-700 dark:text-slate-300">Jadikan akun utama Kasir</span>
                </label>
                <p id="akun-utama-info" class="hidden text-[10px] text-slate-400 mt-1 ml-6"></p>
            </div>

            <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                <button type="button" onclick="akunTutupModal('modal-akun')"
                    class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">
                    Batal
                </button>
                <button type="submit" id="akun-simpan"
                    class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 disabled:cursor-not-allowed text-white font-semibold shadow-md">
                    Simpan Akun
                </button>
            </div>
        </form>
    </div>
</div>


<!-- =========================================================
     MODAL KONFIRMASI HAPUS
========================================================= -->
<div id="modal-hapus-akun"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm opacity-0 pointer-events-none transition-all duration-300">

    <div id="modal-hapus-akun-box"
        class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-sm p-6 text-center transform scale-95 transition-all duration-300">

        <div class="w-12 h-12 mx-auto rounded-2xl bg-rose-50 dark:bg-rose-950/50 text-rose-600 flex items-center justify-center text-xl mb-3">
            <i class="fa-solid fa-trash"></i>
        </div>

        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Hapus akun pembayaran?</h3>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5">
            Akun <strong id="hapus-akun-nama" class="text-slate-800 dark:text-slate-100"></strong> akan dihapus dari toko ini.
            Akun yang sudah punya riwayat transaksi tidak bisa dihapus.
        </p>

        <form method="POST" action="../../../../process/keuangan/akun_pembayaran_process.php" class="mt-5 flex justify-center gap-2">
            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
            <input type="hidden" name="action_akun" value="hapus">
            <input type="hidden" name="akun_id" id="hapus-akun-id" value="">

            <button type="button" onclick="akunTutupModal('modal-hapus-akun')"
                class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-800">
                Batal
            </button>
            <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-md">
                Ya, Hapus
            </button>
        </form>
    </div>
</div>


<!-- FORM JADIKAN UTAMA (dikirim dari tombol bintang di kartu) -->
<form id="form-utama" method="POST" action="../../../../process/keuangan/akun_pembayaran_process.php" class="hidden">
    <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
    <input type="hidden" name="action_akun" value="jadikan_utama">
    <input type="hidden" name="akun_id" id="utama-akun-id" value="">
</form>

<?php endif; ?>


<!-- =========================================================
     MODAL TAMPILKAN QRIS (tampilan untuk pelanggan saat membayar)
     Dibuka dari tombol "Tampilkan" di kartu akun (semua peran).
     Di Kasir, QRIS yang sama muncul otomatis pada jendela pembayaran.
========================================================= -->
<div id="modal-qris"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm opacity-0 pointer-events-none transition-all duration-300">

    <div id="modal-qris-box"
        class="bg-white dark:bg-slate-900 rounded-3xl shadow-2xl w-full max-w-sm overflow-hidden transform scale-95 transition-all duration-300 flex flex-col max-h-[94vh]">

        <div class="bg-gradient-to-br from-indigo-600 to-indigo-700 px-6 pt-5 pb-4 text-center text-white shrink-0 relative">
            <button type="button" onclick="akunTutupModal('modal-qris')" aria-label="Tutup"
                class="absolute top-3 right-3 w-8 h-8 rounded-full bg-white/15 hover:bg-white/25 flex items-center justify-center transition">
                <i class="fa-solid fa-xmark"></i>
            </button>

            <div class="text-[10px] font-semibold tracking-widest uppercase text-indigo-200">Scan untuk membayar</div>
            <div id="qris-judul" class="text-lg font-extrabold mt-1 truncate"></div>
            <div id="qris-pemilik" class="text-xs text-indigo-100 truncate"></div>
        </div>

        <div class="p-5 flex-1 overflow-y-auto flex flex-col items-center">
            <div class="w-full rounded-2xl border-2 border-dashed border-slate-200 dark:border-slate-700 bg-white p-3 flex items-center justify-center">
                <img id="qris-gambar" src="" alt="QRIS" class="max-h-[52vh] w-auto max-w-full object-contain">
            </div>

            <div class="mt-3 text-center">
                <div class="text-[11px] font-semibold text-slate-700 dark:text-slate-200"><?= akun_h($nama_toko_aktif) ?></div>
                <div class="text-[10px] text-slate-400 mt-0.5">Pastikan nama penerima sesuai sebelum membayar.</div>
            </div>
        </div>

        <div class="px-5 pb-5 flex gap-2 shrink-0">
            <button type="button" id="qris-layar-penuh" onclick="akunQrisLayarPenuh()"
                class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 flex items-center justify-center gap-2">
                <i class="fa-solid fa-expand text-[11px]"></i> Layar Penuh
            </button>
            <button type="button" onclick="akunTutupModal('modal-qris')"
                class="flex-1 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md">
                Tutup
            </button>
        </div>
    </div>
</div>


<style>
/* Mode layar penuh pada tampilan QRIS: gambar dibesarkan agar mudah dipindai dari jauh */
#modal-qris-box:fullscreen { border-radius: 0; max-width: none; justify-content: center; }
#modal-qris-box:fullscreen #qris-gambar { max-height: 68vh; }
#modal-qris-box:-webkit-full-screen { border-radius: 0; max-width: none; justify-content: center; }
#modal-qris-box:-webkit-full-screen #qris-gambar { max-height: 68vh; }
</style>

<!-- Data & pengaturan untuk assets/js/halaman-owner/akun_pembayaran.js -->
<script>
window.AKUN_DATA = <?= json_encode($akun_js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
window.AKUN_CFG = {
    jumlahAkun: <?= (int)$total_akun ?>,
    maksByte: 2097152
};
</script>
<script src="<?= akun_h($base_proyek) ?>/assets/js/halaman-owner/akun_pembayaran.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
