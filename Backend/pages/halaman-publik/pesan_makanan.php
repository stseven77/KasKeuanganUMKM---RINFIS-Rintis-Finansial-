<?php
// pages/halaman-publik/pesan_makanan.php
//
// Halaman PUBLIK (tanpa login): daftar menu satu toko untuk pelanggan yang memindai QR Code.
// Alamat: pesan_makanan.php?toko_id=<id toko>[&meja=<id meja>] (QR per meja). Produk yang tampil = produk AKTIF milik toko itu
// (produk.toko_id = toko.id). Halaman ini tidak memakai sesi owner dan tidak mengubah data apa pun.
//
// Tahap sekarang: menu + keranjang tampilan (nama pelanggan, nomor telepon, catatan per produk).
// PENGIRIMAN PESANAN BELUM ADA; tombol kirim sengaja dinonaktifkan.
//
// 09-11-2026: penilaian pelanggan. Formulir bintang 1-5 + komentar TIDAK ada di markup halaman ini; ia digambar
// assets/js/halaman-publik/pesan_makanan.js di dalam kartu "Pesanan Saya" (#panelLacak) begitu pesanan berstatus
// selesai, dan dikirim ke process/halaman-publik/pesan_process.php (aksi feedback) -> tabel feedback_pelanggan_usaha.

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../app/autoload.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Robots-Tag: noindex, nofollow');

/*
|--------------------------------------------------------------------------
| Helper tampilan
|--------------------------------------------------------------------------
*/
function pub_h($nilai): string
{
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

function pub_rupiah($angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

/** 5.0 -> "5", 2.5 -> "2,5" */
function pub_angka($angka): string
{
    return rtrim(rtrim(number_format((float)$angka, 2, ',', '.'), '0'), ',');
}

/**
 * Alamat gambar produk. Nama berkas berasal dari database; segmen ".." atau awalan "/" ditolak
 * (jadi tanpa gambar) supaya nilai janggal tidak bisa menunjuk ke luar upload-foto/foto-produk/.
 */
function pub_url_foto(string $base_proyek, string $foto): string
{
    $foto = trim(str_replace('\\', '/', $foto));

    if ($foto === '' || $foto[0] === '/' || in_array('..', explode('/', $foto), true)) {
        return '';
    }

    return $base_proyek . '/upload-foto/foto-produk/' . implode('/', array_map('rawurlencode', explode('/', $foto)));
}

/* URL dasar proyek, dihitung dari URL halaman ini (sama dengan cara include/halaman-owner/header.php) */
$skrip_url = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$pos_publik = strpos($skrip_url, '/pages/halaman-publik/');
$base_proyek = $pos_publik !== false ? substr($skrip_url, 0, $pos_publik) : '';

/*
|--------------------------------------------------------------------------
| Muat menu toko
|--------------------------------------------------------------------------
*/
$toko_id = filter_input(INPUT_GET, 'toko_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$meja_id = filter_input(INPUT_GET, 'meja', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$menu = null;
$galat = false;

if ($toko_id) {
    try {
        $menu = (new \App\Services\HalamanPublik\MenuPublikService($pdo))->muat((int)$toko_id, $meja_id ? (int)$meja_id : null);
    } catch (Throwable $e) {
        // Pesan teknis hanya ke log server, tidak pernah ke pelanggan.
        error_log('pesan_makanan (halaman publik): ' . $e->getMessage());
        $galat = true;
    }
}

/* Toko tidak ada / tidak aktif / id tidak valid -> pesan yang sama (404), supaya tidak membocorkan id mana yang ada. */
if ($menu === null) {
    http_response_code($galat ? 500 : 404);

    $judul_galat = $galat ? 'Menu belum dapat dimuat' : 'Menu tidak tersedia';
    $pesan_galat = $galat
        ? 'Terjadi gangguan saat memuat menu. Silakan coba lagi beberapa saat lagi.'
        : 'Toko tidak ditemukan atau sedang tidak aktif. Periksa kembali QR Code yang Anda pindai.';
    ?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50 dark:bg-slate-950">
<head>
    <script>
        try { if (localStorage.getItem('rinfis_theme') === 'dark') document.documentElement.classList.add('dark'); } catch (e) {}
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= pub_h($judul_galat) ?> - Rinfis</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { darkMode: 'class' }</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/css/mobile.css?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/css/mobile.css') ?: 1) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="h-full flex items-center justify-center p-6 bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-100 antialiased">
    <div class="max-w-sm w-full text-center">
        <div class="w-16 h-16 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center text-2xl">
            <i class="fa-solid <?= $galat ? 'fa-triangle-exclamation' : 'fa-store-slash' ?>"></i>
        </div>
        <h1 class="mt-5 text-lg font-black text-slate-900 dark:text-white"><?= pub_h($judul_galat) ?></h1>
        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400 leading-relaxed"><?= pub_h($pesan_galat) ?></p>
    </div>
</body>
</html>
    <?php
    exit;
}

/*
|--------------------------------------------------------------------------
| Siapkan data tampilan
|--------------------------------------------------------------------------
*/
$toko = $menu['toko'];
$kategori_list = $menu['kategori'];
$produk = $menu['produk'];
$jumlah_produk = count($produk);
$jam_teks = \App\Services\HalamanPublik\MenuPublikService::ringkasJam($toko['jam_buka'], $toko['jam_tutup']);

/* Stok di bawah / sama dengan angka ini diberi label "Sisa N" pada kartu menu. */
const PUB_STOK_SEDIKIT = 5;

/* Data untuk JS: hanya yang dibutuhkan keranjang (tanpa resep, mode stok, dst.). */
$produk_js = [];

foreach ($produk as $p) {
    $produk_js[] = [
        'id' => $p['id'],
        'nama' => $p['nama'],
        'harga' => $p['harga'],
        'foto' => pub_url_foto($base_proyek, $p['foto']),
        'stok' => $p['stok']
    ];
}

/* Diskon yang BERLAKU saat ini (24-11-2026): lencana + harga coret di kartu menu dan spanduk promo. Hanya informasi; potongan yang dibayar
   dihitung server saat pesanan dibuat (pratinjau di keranjang: aksi diskon). Tanpa migrasi diskon / tanpa promo: kosong. */
$diskon_tampil = (new \App\Services\Transaksi\DiskonService($pdo))->infoTampilan((int)$toko_id);

$js_versi = @filemtime(__DIR__ . '/../../assets/js/halaman-publik/pesan_makanan.js') ?: 1;
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50 dark:bg-slate-950">
<head>
    <script>
        try { if (localStorage.getItem('rinfis_theme') === 'dark') document.documentElement.classList.add('dark'); } catch (e) {}
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Menu <?= pub_h($toko['nama']) ?> - Rinfis</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { darkMode: 'class' }</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/css/mobile.css?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/css/mobile.css') ?: 1) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        body.pub-kunci { overflow: hidden; }

        .pub-no-scrollbar { scrollbar-width: none; }
        .pub-no-scrollbar::-webkit-scrollbar { display: none; }

        .pub-card { -webkit-tap-highlight-color: transparent; user-select: none; }
        .pub-card:not(:disabled):active { transform: scale(.98); }

        .pub-item { animation: pubItemMasuk .18s ease-out; }
        @keyframes pubItemMasuk {
            from { opacity: 0; transform: translateY(5px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .pub-peek { height: 76px; }

        /* Ponsel / tablet: keranjang = lembar di bawah layar (seperti kasir.php) */
        @media (max-width: 1023px) {
            aside.pub-panel {
                position: fixed;
                left: 0; right: 0; bottom: 0;
                z-index: 60;
                border-radius: 24px 24px 0 0;
                transform: translateY(calc(100% - 76px));
                transition: transform .3s ease;
                max-height: 90vh;
            }
            aside.pub-panel.open { transform: translateY(0); }
            aside.pub-panel.pub-kosong { transform: translateY(100%); }
        }

        /* Layar lebar: keranjang = kolom kanan yang ikut menggulir */
        @media (min-width: 1024px) {
            aside.pub-panel {
                position: sticky;
                top: 6rem;
                max-height: calc(100vh - 7.5rem);
            }
        }

        @supports (padding-bottom: env(safe-area-inset-bottom)) {
            .pub-safe-bottom { padding-bottom: env(safe-area-inset-bottom); }
        }
    </style>
</head>
<body class="min-h-full flex flex-col bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-100 antialiased transition-colors duration-300">

    <!-- =====================================================
         HEADER: nama toko + status buka / tutup
    ====================================================== -->
    <header class="sticky top-0 z-40 bg-white/85 dark:bg-slate-900/85 backdrop-blur-md border-b border-slate-200 dark:border-slate-800 transition-colors duration-300">
        <div class="max-w-6xl mx-auto px-3 sm:px-5 h-16 sm:h-[4.5rem] flex items-center justify-between gap-3">

            <div class="flex items-center gap-3 min-w-0">
                <div class="w-11 h-11 rounded-2xl bg-indigo-600 text-white flex items-center justify-center shadow-lg shadow-indigo-500/20 shrink-0">
                    <i class="fa-solid fa-utensils"></i>
                </div>

                <div class="min-w-0">
                    <h1 class="text-sm sm:text-base font-black text-slate-900 dark:text-white truncate"><?= pub_h($toko['nama']) ?></h1>

                    <?php if (!empty($menu['meja'])): ?>
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 text-[10px] font-extrabold border border-indigo-500/20 mt-0.5">
                            <i class="fa-solid fa-chair"></i> <?= pub_h($menu['meja']['nama']) ?>
                        </span>
                    <?php elseif (!empty($menu['meja_diminta'])): ?>
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-amber-500/10 text-amber-700 dark:text-amber-300 text-[10px] font-extrabold border border-amber-500/20 mt-0.5">
                            <i class="fa-solid fa-triangle-exclamation"></i> Meja tidak dikenali, pesanan dianggap bawa pulang
                        </span>
                    <?php endif; ?>

                    <div class="flex items-center gap-2 mt-0.5 flex-wrap">
                        <?php if ($toko['buka'] === true): ?>
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 text-[10px] font-extrabold border border-emerald-500/20">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Buka
                            </span>
                        <?php elseif ($toko['buka'] === false): ?>
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-rose-500/10 text-rose-600 dark:text-rose-400 text-[10px] font-extrabold border border-rose-500/20">
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Tutup
                            </span>
                        <?php endif; ?>

                        <?php if ($jam_teks !== null): ?>
                            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400"><?= pub_h($jam_teks) ?> WIB</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <button type="button" id="tombolTema" aria-label="Ganti tema tampilan"
                class="w-10 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950 transition shrink-0">
                <i id="ikonTema" class="fa-solid fa-sun text-sm text-amber-500"></i>
            </button>
        </div>
    </header>

    <!-- =====================================================
         ISI
    ====================================================== -->
    <main class="flex-1 w-full max-w-6xl mx-auto px-3 sm:px-5 py-4 sm:py-6 pb-28 lg:pb-8 space-y-4">

        <!-- Pesanan saya: status real-time + struk digital (diisi JS; kode pesanan disimpan di browser ini) -->
        <section id="panelLacak" class="hidden space-y-3" aria-live="polite"></section>


        <?php if ($jumlah_produk === 0): ?>

            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-dashed border-slate-300 dark:border-slate-700 p-10 text-center">
                <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center text-2xl mb-4">
                    <i class="fa-solid fa-utensils"></i>
                </div>
                <h2 class="text-sm font-bold text-slate-800 dark:text-white">Menu belum tersedia</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Toko ini belum menampilkan produk. Silakan tanyakan langsung ke kasir.</p>
            </div>

        <?php else: ?>

        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_380px] gap-4 items-start">

            <!-- ===== DAFTAR MENU ===== -->
            <section class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-sm overflow-hidden">

                <div class="p-3 sm:p-4 border-b border-slate-100 dark:border-slate-800">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>

                        <input type="search" id="cariMenu" placeholder="Cari menu..." autocomplete="off"
                            class="w-full h-12 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 pl-11 pr-12 text-sm font-medium text-slate-800 dark:text-white outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10">

                        <button type="button" id="hapusCari" aria-label="Hapus pencarian"
                            class="hidden absolute right-3 top-1/2 -translate-y-1/2 w-8 h-8 rounded-xl text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <div class="flex gap-2 overflow-x-auto pub-no-scrollbar mt-3 pb-1">
                        <button type="button" data-kategori=""
                            class="pub-pill shrink-0 px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-xs font-bold">
                            Semua
                        </button>

                        <?php foreach ($kategori_list as $nama_kategori): ?>
                            <button type="button" data-kategori="<?= pub_h(mb_strtolower($nama_kategori)) ?>"
                                class="pub-pill shrink-0 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold">
                                <?= pub_h($nama_kategori) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <?php if (!empty($diskon_tampil['promo'])): ?>
                        <!-- Promo yang sedang berlaku di toko ini -->
                        <div id="promoMenu" class="mt-3 flex items-center gap-2">
                            <span class="shrink-0 inline-flex items-center gap-1.5 text-[11px] font-black text-emerald-700 dark:text-emerald-300"><i class="fa-solid fa-percent"></i> Promo</span>
                            <div class="flex gap-2 overflow-x-auto pub-no-scrollbar pb-0.5">
                                <?php foreach ($diskon_tampil['promo'] as $promo): ?>
                                    <span class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-900 text-[11px] text-emerald-800 dark:text-emerald-200">
                                        <i class="fa-solid <?= pub_h($promo['ikon']) ?> text-[10px]"></i>
                                        <b class="font-black"><?= pub_h($promo['nama']) ?></b>
                                        <span class="font-medium"><?= pub_h($promo['teks']) ?></span>
                                        <?php if ($promo['waktu'] !== ''): ?><span class="text-emerald-600/80 dark:text-emerald-400/80">&middot; <?= pub_h($promo['waktu']) ?></span><?php endif; ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="p-3 sm:p-4">
                    <div class="flex items-center justify-between mb-3 px-1">
                        <span class="text-xs font-black text-slate-700 dark:text-slate-200">Daftar Menu</span>
                        <span id="jumlahMenu" class="text-[11px] font-bold text-slate-400"><?= $jumlah_produk ?> menu</span>
                    </div>

                    <div id="gridMenu" class="grid grid-cols-2 sm:grid-cols-3 gap-3">

                        <?php foreach ($produk as $p): ?>
                            <?php
                            $habis = $p['stok'] <= 0;
                            $stok_sedikit = !$habis && $p['stok'] <= PUB_STOK_SEDIKIT;
                            $foto_url = pub_url_foto($base_proyek, $p['foto']);
                            $dk = $diskon_tampil['produk'][(int)$p['id']] ?? null;
                            ?>
                            <button type="button"
                                class="pub-card group relative text-left rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-indigo-300 dark:hover:border-indigo-700 hover:shadow-md transition overflow-hidden disabled:cursor-not-allowed"
                                data-id="<?= (int)$p['id'] ?>"
                                data-cari="<?= pub_h(mb_strtolower($p['nama'] . ' ' . $p['deskripsi'])) ?>"
                                data-kategori="<?= pub_h(mb_strtolower($p['kategori'])) ?>"
                                <?= $habis ? 'disabled aria-disabled="true"' : '' ?>>

                                <div class="aspect-[4/3] bg-slate-100 dark:bg-slate-800 relative overflow-hidden">

                                    <?php if ($foto_url !== ''): ?>
                                        <img src="<?= pub_h($foto_url) ?>" alt="<?= pub_h($p['nama']) ?>" loading="lazy"
                                            class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                                            onerror="this.style.display='none';var f=this.nextElementSibling;f.classList.remove('hidden');f.classList.add('flex');">
                                        <div class="hidden absolute inset-0 items-center justify-center text-slate-300 dark:text-slate-600">
                                            <i class="fa-solid fa-utensils text-2xl"></i>
                                        </div>
                                    <?php else: ?>
                                        <div class="w-full h-full flex items-center justify-center text-slate-300 dark:text-slate-600">
                                            <i class="fa-solid fa-utensils text-2xl"></i>
                                        </div>
                                    <?php endif; ?>

                                    <!-- jumlah di keranjang (diisi JS) -->
                                    <span class="pub-qty hidden absolute left-2 top-2 min-w-[1.75rem] h-7 px-2 rounded-xl bg-indigo-600 text-white text-xs font-black items-center justify-center shadow-md"></span>

                                    <!-- tombol + dan label HABIS selalu ada; JS menyembunyikan salah satunya sesuai stok terbaru -->
                                    <span data-plus class="<?= $habis ? 'hidden ' : '' ?>absolute right-2 top-2 w-8 h-8 rounded-xl bg-white/95 dark:bg-slate-900/95 text-indigo-600 shadow-sm flex items-center justify-center">
                                        <i class="fa-solid fa-plus text-xs"></i>
                                    </span>
                                    <div data-habis class="<?= $habis ? '' : 'hidden ' ?>absolute inset-0 bg-slate-950/50 flex items-center justify-center">
                                        <span class="px-2.5 py-1.5 rounded-lg bg-rose-600 text-white text-[10px] font-black">HABIS</span>
                                    </div>

                                    <?php if ($dk !== null && $dk['label'] !== null): ?>
                                        <span data-diskon-label class="absolute left-2 bottom-2 px-2 py-1 rounded-lg bg-emerald-600 text-white text-[10px] font-black shadow-md"><?= pub_h($dk['label']) ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="p-3">
                                    <p class="text-[10px] font-semibold text-slate-400 truncate mb-1"><?= pub_h($p['kategori']) ?></p>

                                    <p class="text-xs sm:text-sm font-bold text-slate-800 dark:text-white line-clamp-2 min-h-[32px]"><?= pub_h($p['nama']) ?></p>

                                    <?php if ($p['deskripsi'] !== ''): ?>
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2 mt-1 leading-relaxed"><?= pub_h($p['deskripsi']) ?></p>
                                    <?php endif; ?>

                                    <div class="flex items-end justify-between gap-2 mt-2">
                                        <?php if ($dk !== null && $dk['harga_setelah'] !== null): ?>
                                            <span class="leading-tight">
                                                <span class="block text-[10px] font-semibold text-slate-400 line-through"><?= pub_h(pub_rupiah($p['harga'])) ?></span>
                                                <span class="block text-sm sm:text-base font-black text-emerald-600 dark:text-emerald-400"><?= pub_h(pub_rupiah($dk['harga_setelah'])) ?></span>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-sm sm:text-base font-black text-indigo-600 dark:text-indigo-300"><?= pub_h(pub_rupiah($p['harga'])) ?></span>
                                        <?php endif; ?>

                                        <span data-sisa class="<?= $stok_sedikit ? '' : 'hidden ' ?>text-[9px] font-bold text-amber-600 dark:text-amber-400">Sisa <?= pub_h(pub_angka($p['stok'])) ?></span>
                                    </div>
                                </div>
                            </button>
                        <?php endforeach; ?>

                    </div>

                    <div id="menuKosong" class="hidden py-16 text-center">
                        <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </div>
                        <div class="mt-4 text-sm font-bold text-slate-700 dark:text-slate-200">Menu tidak ditemukan</div>
                        <div class="text-xs text-slate-400 mt-1">Coba kata kunci atau kategori lain.</div>
                    </div>
                </div>
            </section>

            <!-- ===== KERANJANG ===== -->
            <div id="panelBackdrop" class="hidden lg:hidden fixed inset-0 z-50 bg-slate-950/40"></div>

            <aside id="panelPesanan" class="pub-panel pub-kosong lg:self-start flex flex-col bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-xl">

                <!-- ponsel: bilah ringkas yang selalu terlihat -->
                <button type="button" id="tombolPanel" class="lg:hidden pub-peek flex items-center justify-between gap-3 w-full px-4 border-b border-slate-100 dark:border-slate-800 text-left shrink-0">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 flex items-center justify-center">
                            <i class="fa-solid fa-basket-shopping"></i>
                        </div>
                        <div>
                            <div class="text-sm font-black text-slate-800 dark:text-white">Pesanan</div>
                            <div id="jumlahMobile" class="text-[10px] text-slate-400">0 item</div>
                        </div>
                    </div>

                    <div class="flex items-center gap-3">
                        <span id="totalMobile" class="text-sm font-black text-indigo-600 dark:text-indigo-300">Rp 0</span>
                        <i id="panelPanah" class="fa-solid fa-chevron-up text-slate-400 transition"></i>
                    </div>
                </button>

                <!-- layar lebar: judul + kosongkan -->
                <div class="hidden lg:flex items-center justify-between p-4 border-b border-slate-100 dark:border-slate-800 shrink-0">
                    <div>
                        <div class="text-base font-black text-slate-900 dark:text-white">Pesanan Anda</div>
                        <div id="jumlahDesktop" class="text-xs text-slate-400">0 item</div>
                    </div>

                    <button type="button" id="kosongkanKeranjang" class="text-xs font-bold text-rose-500 hover:text-rose-600">Kosongkan</button>
                </div>

                <div class="flex-1 min-h-0 overflow-y-auto p-3 sm:p-4">

                    <div id="keranjangKosong" class="py-14 text-center">
                        <div class="w-16 h-16 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center text-xl">
                            <i class="fa-solid fa-basket-shopping"></i>
                        </div>
                        <div class="mt-4 text-sm font-black text-slate-700 dark:text-slate-200">Belum ada pesanan</div>
                        <div class="mt-1 text-xs text-slate-400">Ketuk menu untuk memasukkannya ke pesanan.</div>
                    </div>

                    <div id="daftarKeranjang" class="space-y-3"></div>

                    <div id="kotakPelanggan" class="hidden mt-5 pt-5 border-t border-slate-100 dark:border-slate-800">
                        <div class="text-xs font-black text-slate-800 dark:text-white mb-3">Data Pelanggan</div>

                        <div class="space-y-3">
                            <div>
                                <label for="namaPelanggan" class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">Nama pelanggan</label>
                                <input id="namaPelanggan" type="text" maxlength="255" autocomplete="name" placeholder="Nama Anda"
                                    class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 text-sm outline-none focus:border-indigo-500">
                                <p class="mt-1 text-[10px] text-slate-400">Dipakai kasir untuk memanggil Anda saat pesanan siap.</p>
                            </div>

 <div class="hidden" aria-hidden="true">
                                <label for="websiteJebakan">Website</label>
                                <input id="websiteJebakan" type="text" tabindex="-1" autocomplete="off">
                            </div>

                            <div>
                                <label for="nomorTelepon" class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">Nomor telepon (isi jika punya member)</label>
                                <input id="nomorTelepon" type="tel" inputmode="tel" maxlength="20" autocomplete="tel" placeholder="Contoh: 081234567890"
                                    class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 text-sm outline-none focus:border-indigo-500">
                                <p id="statusMember" class="hidden mt-1 text-[11px]" aria-live="polite"></p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-3 sm:p-4 border-t border-slate-100 dark:border-slate-800 pub-safe-bottom shrink-0">
                    <div id="diskonKeranjang" class="hidden mb-2 text-sm space-y-0.5"></div>
                    <div class="flex justify-between items-center text-sm mb-2">
                        <span class="text-slate-500">Total</span>
                        <strong id="totalKeranjang" class="text-xl font-black text-slate-900 dark:text-white">Rp 0</strong>
                    </div>

                    <button type="button" id="tombolKirim"
                        class="w-full h-12 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:bg-slate-200 dark:disabled:bg-slate-800 disabled:text-slate-400 disabled:cursor-not-allowed text-white font-black text-sm flex items-center justify-center gap-2 transition">
                        <i class="fa-solid fa-paper-plane"></i>
                        <span id="teksKirim">Kirim Pesanan</span>
                    </button>

                    <p class="mt-2 text-[10px] text-center text-slate-400">Pesanan dikirim ke dapur. Pembayaran dilakukan di kasir; status pesanan dan struk muncul di halaman ini.</p>
                </div>
            </aside>

        </div>

        <?php endif; ?>
    </main>

    <footer class="border-t border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 py-5 transition-colors duration-300">
        <div class="max-w-6xl mx-auto px-3 sm:px-5 flex items-center justify-center gap-2 text-xs text-slate-500 dark:text-slate-400">
            <div class="w-6 h-6 rounded-lg overflow-hidden bg-white dark:bg-slate-800 border border-slate-100 dark:border-slate-700 shrink-0">
                <img src="<?= pub_h($base_proyek) ?>/assets/img/logo/rinfisunguawal.png" alt="" class="w-full h-full object-cover">
            </div>
            <span>Menu digital oleh <strong class="font-extrabold text-slate-900 dark:text-white">RIN<span class="text-indigo-600 dark:text-indigo-400">FIS</span></strong></span>
        </div>
    </footer>

    <?php if ($jumlah_produk > 0): ?>
        <!-- MODAL: catatan per produk (sama dengan "Catatan Item" di kasir) -->
        <div id="modalCatatan" class="hidden opacity-0 pointer-events-none fixed inset-0 z-[100] bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5 transition-opacity">
            <div id="modalCatatanBox" class="max-h-[92dvh] overflow-y-auto w-full max-w-md bg-white dark:bg-slate-900 rounded-3xl shadow-2xl p-5 scale-95 transition-transform">
                <div class="flex items-center justify-between mb-4">
                    <div class="min-w-0">
                        <div class="text-base font-black text-slate-900 dark:text-white">Catatan Item</div>
                        <div id="namaProdukCatatan" class="text-xs text-slate-400 mt-1 truncate"></div>
                    </div>

                    <button type="button" id="tutupCatatanX" aria-label="Tutup" class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 shrink-0">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <textarea id="isiCatatan" maxlength="500" rows="4" placeholder="Contoh: less pedas, tanpa bawang, es batu dipisah..."
                    class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 p-3 text-sm outline-none resize-none focus:border-indigo-500"></textarea>

                <div class="flex gap-2 mt-4">
                    <button type="button" id="batalCatatan" class="flex-1 h-11 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-bold text-sm">Batal</button>
                    <button type="button" id="simpanCatatan" class="flex-1 h-11 rounded-xl bg-indigo-600 text-white font-black text-sm">Simpan</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Layar tunggu saat pesanan masuk antrean -->
    <div id="overlayAntri" class="hidden fixed inset-0 z-[120] bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-5" role="alert" aria-live="assertive">
        <div class="max-h-[92dvh] overflow-y-auto w-full max-w-xs bg-white dark:bg-slate-900 rounded-3xl shadow-2xl p-6 text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 flex items-center justify-center text-xl">
                <i class="fa-solid fa-spinner fa-spin"></i>
            </div>
            <div class="mt-4 text-sm font-black text-slate-900 dark:text-white">Memproses pesanan...</div>
            <div class="mt-1 text-xs text-slate-400">Pesanan Anda masuk antrean. Mohon tunggu sebentar.</div>
        </div>
    </div>

    <div id="toast" role="status" aria-live="polite"
        class="opacity-0 pointer-events-none fixed left-1/2 -translate-x-1/2 bottom-24 z-[110] max-w-[90vw] px-4 py-2.5 rounded-xl bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 text-xs font-bold shadow-xl transition-opacity duration-300"></div>

    <!-- Data & skrip: assets/js/halaman-publik/pesan_makanan.js -->
    <script>
    window.MENU_DATA = <?= json_encode(['produk' => $produk_js], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
    <script>
    window.PESAN_CFG = {
        tokoId: <?= (int)$toko_id ?>,
        mejaId: <?= $menu['meja'] ? (int)$menu['meja']['id'] : 0 ?>,
        endpoint: <?= json_encode($base_proyek . '/process/halaman-publik/pesan_process.php') ?>
    };
    </script>
    <script src="<?= pub_h($base_proyek) ?>/assets/js/umum/struk.js?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/js/umum/struk.js') ?: 1) ?>"></script>
    <script src="<?= pub_h($base_proyek) ?>/assets/js/halaman-publik/cek_member.js?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/js/halaman-publik/cek_member.js') ?: 1) ?>"></script>
    <script src="<?= pub_h($base_proyek) ?>/assets/js/halaman-publik/pesan_makanan.js?v=<?= (int)$js_versi ?>"></script>
</body>
</html>
