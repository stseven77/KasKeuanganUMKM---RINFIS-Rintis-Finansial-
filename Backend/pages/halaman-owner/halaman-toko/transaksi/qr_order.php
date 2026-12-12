<?php
// pages/halaman-owner/halaman-toko/transaksi/qr_order.php
//
// QR Order (sisi owner): tombol menuju pembuat QR Code untuk halaman menu publik toko aktif
// (pages/halaman-publik/pesan_makanan.php?toko_id=<id>) dan, sejak 03-12-2026, QR PER MEJA
// (...?toko_id=<id>&meja=<id meja>): pesanan dari QR meja otomatis membawa nomor meja (pemesanan.meja_id).
// Meja dikelola di bagian "QR per Meja" halaman ini (tabel meja; proses: process/toko/meja_process.php).
//
// QR Code TIDAK dibuat di Rinfis. Tombol "Buat QR Code" adalah tautan biasa ("Cara 2" pada
// dokumentasi konverterQR Khresmupu): saat diklik, situs konverterQR terbuka di TAB BARU dengan
// form (link, judul, subjudul, catatan bawah) sudah terisi lewat parameter setelah tanda #, dan
// di sana pengguna mengedit lalu mengunduh PNG / mencetak PDF. Sengaja tanpa skrip embed.js:
// tombolnya pasti tampil, dan tidak ada skrip pihak ketiga yang berjalan di halaman owner yang
// sedang login. Satu-satunya data yang ditulis dari halaman ini adalah tabel meja (lewat meja_process.php).

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

// Toko yang diproses = toko aktif dari header ($active_toko_id, diganti lewat tombol toko di header).
if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!'); window.location.href='../dashboard.php';</script>";
    exit;
}

function qr_h($nilai): string
{
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| Alamat situs publik (tujuan QR)
|--------------------------------------------------------------------------
| Sengaja tetap (bukan dari $_SERVER['HTTP_HOST']) agar QR yang dicetak selalu menuju situs
| produksi, apa pun alamat yang dipakai saat halaman ini dibuka. Ubah di sini bila domain pindah.
*/
$url_situs = 'https://rinfis.infinityfreeapp.com';

/*
| Nama untuk QR: nama toko apa adanya. Jangan pakai $nama_toko_aktif dari header, karena
| header menambahkan " (Pusat)" pada toko utama (itu label untuk owner, bukan nama toko).
*/
$nama_toko_qr = trim((string)($active_toko['nama_toko'] ?? ''));

if ($nama_toko_qr === '') {
    $nama_toko_qr = 'Toko';
}

// data-title (judul kartu QR) dibatasi konverterQR maksimal 80 karakter; dipotong di sini agar
// hasilnya pasti utuh dan tidak bergantung pada cara skrip itu menangani teks yang kepanjangan.
$judul_qr = mb_substr($nama_toko_qr, 0, 80);

$toko_aktif = (($active_toko['status_operasional'] ?? 'aktif') === 'aktif');

$url_menu = \App\Services\HalamanPublik\MenuPublikService::tautanMenu($url_situs, (int)$active_toko_id);

$jam_qr = \App\Services\HalamanPublik\MenuPublikService::ringkasJam(
    isset($active_toko['jam_buka']) ? (string)$active_toko['jam_buka'] : null,
    isset($active_toko['jam_tutup']) ? (string)$active_toko['jam_tutup'] : null
);

// Jam belum diisi / tidak valid -> data-footer tidak dikirim sama sekali.
$footer_qr = $jam_qr !== null ? 'Buka ' . $jam_qr . ' WIB' : '';

/*
| Tautan ke konverterQR. Parameter ada SETELAH tanda # (tidak ikut dikirim ke server mana pun dan
| tidak hilang saat hosting melakukan redirect). RFC 3986 -> spasi menjadi %20, sesuai contoh
| pada dokumentasi konverterQR. Batas mereka: judul 80, subjudul 120, catatan bawah 120 karakter.
*/
$param_konverter = [
    'data' => $url_menu,
    'title' => $judul_qr,
    'subtitle' => 'Scan untuk lihat menu'
];

if ($footer_qr !== '') {
    $param_konverter['footer'] = $footer_qr;
}

$tautan_konverter = 'https://konverterqr-khresmupu.wuaze.com/tools.html#'
    . http_build_query($param_konverter, '', '&', PHP_QUERY_RFC3986);

/*
| QR per meja: tiap meja punya tautan sendiri (?meja=<id>) dan tautan konverterQR sendiri, dengan judul
| "<nama toko> - <nama meja>" supaya kartu QR yang dicetak langsung menyebut mejanya.
*/
$layanan_meja = new \App\Services\Toko\MejaService($pdo);
$meja_siap = $layanan_meja->skemaSiap();
$meja_list = $meja_siap ? $layanan_meja->daftar((int)$active_toko_id) : [];

foreach ($meja_list as $i => $mj) {
    $url_meja = \App\Services\HalamanPublik\MenuPublikService::tautanMenu($url_situs, (int)$active_toko_id, (int)$mj['id']);
    $param_meja = [
        'data' => $url_meja,
        'title' => mb_substr($nama_toko_qr . ' - ' . $mj['nama_meja'], 0, 80),
        'subtitle' => 'Scan untuk pesan dari meja ini'
    ];

    if ($footer_qr !== '') {
        $param_meja['footer'] = $footer_qr;
    }

    $meja_list[$i]['url'] = $url_meja;
    $meja_list[$i]['konverter'] = 'https://konverterqr-khresmupu.wuaze.com/tools.html#'
        . http_build_query($param_meja, '', '&', PHP_QUERY_RFC3986);
}

$status_msg = (string)($_GET['status'] ?? '');
$status_pesan = trim((string)($_GET['msg'] ?? ''));
$aksi_meja = '../../../../process/toko/meja_process.php';
?>

<!-- =========================================================
     MAIN CONTENT
========================================================= -->
<main class="flex-1 max-w-5xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-6">
    <?php if ($status_msg === 'success' || $status_msg === 'error'): ?>
        <div class="p-4 rounded-xl border text-sm flex items-center gap-2 <?= $status_msg === 'error'
            ? 'bg-rose-50 dark:bg-rose-950/50 border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300'
            : 'bg-emerald-50 dark:bg-emerald-950/50 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300' ?>">
            <i class="fa-solid <?= $status_msg === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?> text-lg"></i>
            <span><?= qr_h($status_pesan !== '' ? $status_pesan : ($status_msg === 'error' ? 'Terjadi kesalahan.' : 'Operasi berhasil.')) ?></span>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-xl overflow-hidden">

        <!-- Banner / Hero Section -->
        <div class="bg-gradient-to-r from-indigo-600 to-violet-600 p-8 sm:p-12 text-white relative overflow-hidden">
            <div class="absolute -right-10 -bottom-10 opacity-10 text-9xl">
                <i class="fa-solid fa-qrcode"></i>
            </div>
            <div class="relative z-10 max-w-2xl space-y-3">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/20 backdrop-blur-md text-xs font-semibold">
                    <i class="fa-solid fa-sparkles"></i> Fitur Unggulan Rinfis POS
                </span>
                <h2 class="text-2xl sm:text-4xl font-extrabold tracking-tight">Tingkatkan Penjualan dengan QR Order Mandiri!</h2>
                <p class="text-indigo-100 text-xs sm:text-sm leading-relaxed">
                    Pelanggan Anda kini dapat langsung melihat menu, memesan, dan melakukan pembayaran secara mandiri hanya dengan memindai QR Code di meja mereka. Bebas antre, lebih efisien!
                </p>
            </div>
        </div>

        <!-- Body Content / Detail Keuntungan & Aktivasi -->
        <div class="p-6 sm:p-10 space-y-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

                <div class="bg-slate-50 dark:bg-slate-800/50 p-5 rounded-2xl border border-slate-100 dark:border-slate-800 space-y-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-100 dark:bg-indigo-950/80 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-base">
                        <i class="fa-solid fa-bolt"></i>
                    </div>
                    <h4 class="text-sm font-bold text-slate-900 dark:text-white">Pemesanan Instan</h4>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                        Pesanan langsung masuk ke sistem Daftar Pesanan secara <i>real-time</i> tanpa perlu staf mencatat manual ke meja.
                    </p>
                </div>

                <div class="bg-slate-50 dark:bg-slate-800/50 p-5 rounded-2xl border border-slate-100 dark:border-slate-800 space-y-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-100 dark:bg-indigo-950/80 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-base">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>
                    <h4 class="text-sm font-bold text-slate-900 dark:text-white">Minim Kesalahan</h4>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                        Mengurangi risiko salah catat menu atau salah hitung meja karena pelanggan memilih menunya sendiri lewat <i>smartphone</i>.
                    </p>
                </div>

                <div class="bg-slate-50 dark:bg-slate-800/50 p-5 rounded-2xl border border-slate-100 dark:border-slate-800 space-y-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-100 dark:bg-indigo-950/80 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-base">
                        <i class="fa-solid fa-print"></i>
                    </div>
                    <h4 class="text-sm font-bold text-slate-900 dark:text-white">Cetak QR Code Toko</h4>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                        Buat QR Code menu toko Anda lewat konverterQR (terbuka di tab baru), unduh PNG atau cetak PDF, lalu tempel di meja atau dekat kasir.
                    </p>
                </div>
            </div>

            <!-- Status tahap pengerjaan -->
            <div class="p-4 rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 text-xs flex items-start gap-3">
                <i class="fa-solid fa-circle-info text-base shrink-0 mt-0.5"></i>
                <p class="leading-relaxed">
                    Pelanggan yang memindai QR dapat melihat menu dan memesan sendiri; pesanannya masuk ke <b>Daftar Pesanan</b>.
                    Pakai <b>QR per Meja</b> di bawah bila pesanan perlu tahu mejanya (nama meja tampil di Daftar Pesanan).
                </p>
            </div>

            <?php if (!$toko_aktif): ?>
                <div class="p-4 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 text-xs flex items-start gap-3">
                    <i class="fa-solid fa-triangle-exclamation text-base shrink-0 mt-0.5"></i>
                    <p class="leading-relaxed">
                        Status toko ini <strong class="font-extrabold">nonaktif</strong>. Pelanggan yang memindai QR akan melihat pesan
                        &ldquo;Menu tidak tersedia&rdquo; sampai toko diaktifkan kembali.
                    </p>
                </div>
            <?php endif; ?>

            <!-- Aktivasi: tombol tautan ke konverterQR (QR dibuat dan diunduh di situs itu) -->
            <div class="bg-indigo-50/60 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/50 p-6 rounded-2xl space-y-5">

                <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="flex items-center space-x-4 min-w-0">
                        <div class="w-12 h-12 rounded-2xl bg-indigo-600 text-white flex items-center justify-center text-xl shrink-0 shadow-md">
                            <i class="fa-solid fa-qrcode"></i>
                        </div>
                        <div class="min-w-0">
                            <h4 class="text-sm font-bold text-slate-900 dark:text-white">Siap Mengaktifkan QR Order di Toko Anda?</h4>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                Tombol <strong class="font-bold">Buat QR Code</strong> membuka situs konverterQR di tab baru, sudah terisi menu
                                <span class="font-semibold text-indigo-700 dark:text-indigo-300"><?= qr_h($nama_toko_qr) ?></span>.
                                Di sana Anda bisa mengubah judul lalu mengunduh PNG atau mencetak PDF.
                                Ganti toko lewat tombol toko di header.
                            </p>
                        </div>
                    </div>

                    <a href="<?= qr_h($tautan_konverter) ?>" target="_blank" rel="noopener"
                        class="inline-flex items-center justify-center gap-2 w-full sm:w-auto shrink-0 px-5 h-11 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold shadow-md shadow-indigo-500/20 transition">
                        <i class="fa-solid fa-qrcode"></i>
                        Buat QR Code
                        <i class="fa-solid fa-arrow-up-right-from-square text-[10px] opacity-80"></i>
                    </a>
                </div>

                <p class="text-[11px] text-slate-400 leading-relaxed">
                    Yang diteruskan ke situs konverterQR hanya tautan menu, nama toko, dan jam buka (semuanya informasi publik).
                    QR Code dibuat dan diunduh di sana, bukan di Rinfis.
                </p>

                <!-- Tautan menu pelanggan (untuk dicoba langsung tanpa memindai) -->
                <div class="pt-5 border-t border-indigo-100 dark:border-indigo-900/50">
                    <label for="url-menu" class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1.5">Tautan menu pelanggan</label>

                    <div class="flex flex-col sm:flex-row gap-2">
                        <input id="url-menu" type="text" readonly value="<?= qr_h($url_menu) ?>"
                            class="flex-1 min-w-0 h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-xs font-medium text-slate-700 dark:text-slate-200 outline-none">

                        <div class="flex gap-2">
                            <button type="button" id="tombol-salin" onclick="qrSalinTautan()"
                                class="flex-1 sm:flex-none px-4 h-11 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:border-indigo-300 text-slate-700 dark:text-slate-200 text-xs font-bold transition flex items-center justify-center gap-2">
                                <i class="fa-regular fa-copy"></i> <span id="teks-salin">Salin</span>
                            </button>

                            <a href="<?= qr_h($url_menu) ?>" target="_blank" rel="noopener"
                                class="flex-1 sm:flex-none px-4 h-11 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-arrow-up-right-from-square"></i> Buka
                            </a>
                        </div>
                    </div>

                    <p class="mt-2 text-[11px] text-slate-400 leading-relaxed">
                        Halaman ini dapat dibuka siapa saja tanpa login. Produk yang tampil hanya produk aktif milik toko di atas.
                    </p>
                </div>
            </div>
        </div>

    </div>

    <!-- =========================================================
         QR PER MEJA
    ========================================================== -->
    <section class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-xl overflow-hidden" id="qr-meja">
        <div class="p-6 sm:p-8 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="min-w-0">
                <h3 class="text-base font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                    <i class="fa-solid fa-chair text-indigo-600"></i> QR per Meja
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                    Satu QR untuk satu meja. Pelanggan yang memindainya langsung memesan <b>atas nama meja itu</b>: nomor meja ikut tercatat di pesanan,
                    tampil di Daftar Pesanan, dan membantu kasir mengantar. Pesanan tanpa meja dianggap bawa pulang.
                </p>
            </div>
            <?php if ($meja_siap): ?>
            <div class="flex gap-2 shrink-0">
                <button type="button" onclick="qrBukaMeja('mdl-meja-banyak')" class="px-4 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition flex items-center gap-2">
                    <i class="fa-solid fa-layer-group"></i> Buat Banyak
                </button>
                <button type="button" onclick="qrBukaMeja('mdl-meja-tambah')" class="px-4 h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Tambah Meja
                </button>
            </div>
            <?php endif; ?>
        </div>

        <div class="p-6 sm:p-8">
            <?php if (!$meja_siap): ?>
                <p class="text-sm text-amber-700 dark:text-amber-300">Tabel meja belum ada. Jalankan <code>database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.</p>
            <?php elseif (!$meja_list): ?>
                <div class="text-center py-8 text-slate-400">
                    <i class="fa-solid fa-chair text-3xl mb-3 block opacity-40"></i>
                    <p class="text-sm font-semibold text-slate-500 dark:text-slate-400">Belum ada meja.</p>
                    <p class="text-xs mt-1">Tekan <b>Buat Banyak</b> untuk membuat Meja 01, Meja 02, ... sekaligus.</p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($meja_list as $mj): ?>
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-800 p-4 space-y-3 <?= $mj['aktif'] ? '' : 'opacity-60' ?>">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-bold text-sm text-slate-900 dark:text-white truncate"><?= qr_h($mj['nama_meja']) ?></div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                    <?= $mj['kapasitas'] !== null ? (int)$mj['kapasitas'] . ' kursi · ' : '' ?>
                                    <?= (int)$mj['jumlah_pesanan'] ?> pesanan
                                    <?= $mj['aktif'] ? '' : ' · <span class="font-bold text-rose-500">nonaktif</span>' ?>
                                </div>
                            </div>
                            <div class="flex gap-1 shrink-0">
                                <button type="button" title="Ubah meja"
                                    data-meja="<?= qr_h(json_encode(['id' => (int)$mj['id'], 'nama' => $mj['nama_meja'], 'kapasitas' => $mj['kapasitas'], 'aktif' => (int)$mj['aktif']], JSON_UNESCAPED_UNICODE)) ?>"
                                    onclick="qrUbahMeja(this)"
                                    class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 text-xs transition"><i class="fa-solid fa-pen"></i></button>
                                <form method="post" action="<?= qr_h($aksi_meja) ?>" onsubmit="return confirm('Hapus <?= qr_h(addslashes($mj['nama_meja'])) ?>? QR meja ini tidak akan berlaku lagi. Pesanan lama tetap tersimpan.');" class="inline">
                                    <input type="hidden" name="csrf" value="<?= qr_h($csrf_akses) ?>">
                                    <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
                                    <input type="hidden" name="aksi_meja" value="hapus">
                                    <input type="hidden" name="id" value="<?= (int)$mj['id'] ?>">
                                    <button type="submit" title="Hapus meja" class="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-950/70 text-rose-600 text-xs transition"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </div>
                        </div>
                        <div class="flex gap-2">
                            <a href="<?= qr_h($mj['konverter']) ?>" target="_blank" rel="noopener"
                                class="flex-1 px-3 h-9 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-qrcode"></i> Buat QR Meja
                            </a>
                            <button type="button" data-url="<?= qr_h($mj['url']) ?>" onclick="qrSalinMeja(this)"
                                class="px-3 h-9 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:border-indigo-300 text-slate-700 dark:text-slate-200 text-xs font-bold transition flex items-center gap-2">
                                <i class="fa-regular fa-copy"></i> <span>Salin</span>
                            </button>
                            <a href="<?= qr_h($mj['url']) ?>" target="_blank" rel="noopener" title="Coba tautan"
                                class="px-3 h-9 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:border-indigo-300 text-slate-700 dark:text-slate-200 text-xs transition flex items-center"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($meja_siap): ?>
    <!-- Modal: tambah satu meja -->
    <div id="mdl-meja-tambah" class="hidden fixed inset-0 z-[90] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <form method="post" action="<?= qr_h($aksi_meja) ?>" class="w-full max-w-sm bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl p-6 space-y-4">
            <h4 class="font-extrabold text-slate-900 dark:text-white">Tambah Meja</h4>
            <input type="hidden" name="csrf" value="<?= qr_h($csrf_akses) ?>">
            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
            <input type="hidden" name="aksi_meja" value="tambah">
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" for="mj-t-nama">Nama / nomor meja</label>
                <input id="mj-t-nama" name="nama_meja" maxlength="50" required placeholder="Contoh: Meja 01" class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" for="mj-t-kap">Kapasitas (kursi, opsional)</label>
                <input id="mj-t-kap" name="kapasitas" inputmode="numeric" pattern="[0-9]*" maxlength="3" class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="qrTutupMeja('mdl-meja-tambah')" class="px-4 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold">Batal</button>
                <button type="submit" class="px-5 h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">Simpan</button>
            </div>
        </form>
    </div>

    <!-- Modal: buat banyak meja -->
    <div id="mdl-meja-banyak" class="hidden fixed inset-0 z-[90] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <form method="post" action="<?= qr_h($aksi_meja) ?>" class="w-full max-w-sm bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl p-6 space-y-4">
            <h4 class="font-extrabold text-slate-900 dark:text-white">Buat Banyak Meja</h4>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Contoh: awalan <b>Meja</b>, nomor 1 sampai 10 membuat Meja 01 ... Meja 10. Nama yang sudah ada dilewati.</p>
            <input type="hidden" name="csrf" value="<?= qr_h($csrf_akses) ?>">
            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
            <input type="hidden" name="aksi_meja" value="tambah_banyak">
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" for="mj-b-awalan">Awalan nama</label>
                <input id="mj-b-awalan" name="awalan" maxlength="40" value="Meja" required class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" for="mj-b-dari">Dari nomor</label>
                    <input id="mj-b-dari" name="dari" type="number" min="1" max="999" value="1" required class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" for="mj-b-sampai">Sampai nomor</label>
                    <input id="mj-b-sampai" name="sampai" type="number" min="1" max="999" value="10" required class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" for="mj-b-kap">Kapasitas tiap meja (opsional)</label>
                <input id="mj-b-kap" name="kapasitas" inputmode="numeric" pattern="[0-9]*" maxlength="3" class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="qrTutupMeja('mdl-meja-banyak')" class="px-4 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold">Batal</button>
                <button type="submit" class="px-5 h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">Buat</button>
            </div>
        </form>
    </div>

    <!-- Modal: ubah meja -->
    <div id="mdl-meja-ubah" class="hidden fixed inset-0 z-[90] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <form method="post" action="<?= qr_h($aksi_meja) ?>" class="w-full max-w-sm bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl p-6 space-y-4">
            <h4 class="font-extrabold text-slate-900 dark:text-white">Ubah Meja</h4>
            <input type="hidden" name="csrf" value="<?= qr_h($csrf_akses) ?>">
            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
            <input type="hidden" name="aksi_meja" value="ubah">
            <input type="hidden" name="id" id="mj-u-id" value="">
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" for="mj-u-nama">Nama / nomor meja</label>
                <input id="mj-u-nama" name="nama_meja" maxlength="50" required class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1" for="mj-u-kap">Kapasitas (kursi, opsional)</label>
                <input id="mj-u-kap" name="kapasitas" inputmode="numeric" pattern="[0-9]*" maxlength="3" class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-sm outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <label class="flex items-start gap-2 text-xs text-slate-600 dark:text-slate-300">
                <input type="checkbox" name="aktif" value="1" id="mj-u-aktif" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                <span>Aktif. Meja nonaktif tidak bisa dipakai memesan lewat QR-nya (pelanggan diberi catatan, pesanan dianggap bawa pulang).</span>
            </label>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="qrTutupMeja('mdl-meja-ubah')" class="px-4 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold">Batal</button>
                <button type="submit" class="px-5 h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">Simpan</button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</main>

<script>
/* QR per meja: buka / tutup modal, isi modal ubah, salin tautan meja */
function qrBukaMeja(id) {
    document.getElementById(id).classList.remove('hidden');
    var f = document.querySelector('#' + id + ' input:not([type=hidden])');
    if (f) { f.focus(); }
}
function qrTutupMeja(id) { document.getElementById(id).classList.add('hidden'); }
function qrUbahMeja(tombol) {
    var d = {};
    try { d = JSON.parse(tombol.getAttribute('data-meja') || '{}'); } catch (e) { return; }
    document.getElementById('mj-u-id').value = d.id || '';
    document.getElementById('mj-u-nama').value = d.nama || '';
    document.getElementById('mj-u-kap').value = d.kapasitas === null || d.kapasitas === undefined ? '' : d.kapasitas;
    document.getElementById('mj-u-aktif').checked = !!d.aktif;
    qrBukaMeja('mdl-meja-ubah');
}
function qrSalinMeja(tombol) {
    var url = tombol.getAttribute('data-url') || '';
    var teks = tombol.querySelector('span');
    function berhasil() { teks.textContent = 'Tersalin'; setTimeout(function () { teks.textContent = 'Salin'; }, 1800); }
    function cadangan() {
        var t = document.createElement('textarea');
        t.value = url; t.style.position = 'fixed'; t.style.opacity = '0';
        document.body.appendChild(t); t.select();
        try { if (document.execCommand('copy')) { berhasil(); } } catch (e) { /* salin manual */ }
        document.body.removeChild(t);
    }
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(url).then(berhasil, cadangan); } else { cadangan(); }
}
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('[id^="mdl-meja-"]').forEach(function (m) { m.classList.add('hidden'); });
    }
});

/* Salin tautan menu pelanggan ke papan klip */
function qrSalinTautan() {
    var input = document.getElementById('url-menu');
    var teks = document.getElementById('teks-salin');

    function berhasil() {
        teks.textContent = 'Tersalin';
        setTimeout(function () { teks.textContent = 'Salin'; }, 1800);
    }

    function cadangan() {
        input.focus();
        input.select();
        input.setSelectionRange(0, input.value.length);

        try {
            if (document.execCommand('copy')) {
                berhasil();
            }
        } catch (e) { /* biarkan: pengguna bisa menyalin manual dari kolom */ }
    }

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(input.value).then(berhasil, cadangan);
    } else {
        cadangan();
    }
}
</script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
