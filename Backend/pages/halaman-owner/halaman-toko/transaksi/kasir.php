<?php
ob_start();
require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!');window.location.href='../dashboard.php';</script>";
    exit;
}

function kasir_h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function kasir_rupiah($v): string {
    return 'Rp ' . number_format((float)$v, 0, ',', '.');
}

function kasir_redirect(string $url): never {
    header('Location: ' . $url, true, 303);
    exit;
}

if (empty($_SESSION['kasir_csrf_token'])) {
    $_SESSION['kasir_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['kasir_csrf_token'];

$flash_success = $_SESSION['kasir_flash_success'] ?? '';
$flash_error = $_SESSION['kasir_flash_error'] ?? '';

unset(
    $_SESSION['kasir_flash_success'],
    $_SESSION['kasir_flash_error']
);

/*
 * 06-11-2026: pembayaran TIDAK lagi diproses di halaman ini. Semua aksi kasir (bayar sekarang,
 * bayar nanti, bayar pesanan pelanggan, edit, batal) lewat process/transaksi/kasir_process.php (JSON,
 * dipanggil assets/js/halaman-owner/kasir.js), tanpa muat ulang halaman.
 */

$stmtProduk = $pdo->prepare("
    SELECT
        p.id,
        p.nama_produk,
        p.harga_jual,
        p.foto_produk,
        p.deskripsi,
        p.satuan,
        p.aktif,
        p.kategori_id,
        k.nama_kategori,
        p.stok,
        p.bahan_baku_id,
        p.mode_stok
    FROM produk p
    LEFT JOIN kategori k
        ON k.id = p.kategori_id
    WHERE p.toko_id = :toko_id
      AND p.aktif = 1
    ORDER BY
        k.nama_kategori ASC,
        p.nama_produk ASC
");

$stmtProduk->execute([
    ':toko_id' => $active_toko_id
]);

$produk_list = $stmtProduk->fetchAll(PDO::FETCH_ASSOC);

/*
 * Stok TAMPIL (06-11-2026): stok tersedia dikurangi porsi yang dipegang pesanan berstatus menunggu.
 * Stok asli baru berkurang saat dapur memproses pesanan. Diperbarui tanpa refresh oleh kasir.js.
 * Bila migrasi 06-11-2026 belum dijalankan, tabel baru belum ada: kasir tetap tampil dengan stok biasa
 * dan sebuah peringatan ditampilkan.
 */
$migrasi_belum = false;
$stok_tampil = [];
$hitungan_awal = ['belum_bayar' => 0, 'belum_bayar_qr' => 0];

try {
    $stok_tampil = (new \App\Services\Transaksi\ReservasiStokService($pdo))->hitung((int)$active_toko_id);
    $hitungan_awal = (new \App\Repositories\Transaksi\PemesananRepository($pdo))->hitungan((int)$active_toko_id);
} catch (Throwable $e) {
    error_log('kasir (stok tampil): ' . $e->getMessage());
    $migrasi_belum = true;

    $grafStokListing = (new \App\Services\ProdukInventaris\KetersediaanService($pdo))->muatGrafStok((int)$active_toko_id);

    foreach ($produk_list as $row) {
        $fisik = max(0.0, \App\Services\ProdukInventaris\KetersediaanService::stokProdukTersedia($grafStokListing, $row));
        $stok_tampil[(int)$row['id']] = ['stok' => $fisik, 'fisik' => $fisik, 'tertahan' => 0.0];
    }
}

foreach ($produk_list as $i => $row) {
    $st = $stok_tampil[(int)$row['id']] ?? ['stok' => 0.0, 'fisik' => 0.0, 'tertahan' => 0.0];
    $produk_list[$i]['stok_otomatis'] = $st['stok'];
    $produk_list[$i]['stok_fisik'] = $st['fisik'];
    $produk_list[$i]['tertahan'] = $st['tertahan'];
}

/*
 * QRIS (01-11-2026): foto_qris ikut diambil untuk ditampilkan di jendela pembayaran.
 * Bila migrasi foto_qris belum dijalankan, kasir tetap berjalan seperti biasa tanpa QRIS.
 */
$sql_akun = "
    SELECT
        id,
        nama_akun,
        nomor_rekening,
        nama_pemilik,
        jenis,
        utama%s
    FROM akun_pembayaran
    WHERE toko_id = :toko_id
    ORDER BY
        utama DESC,
        nama_akun ASC
";

try {
    $stmtAkun = $pdo->prepare(sprintf($sql_akun, ', foto_qris'));

    $stmtAkun->execute([
        ':toko_id' => $active_toko_id
    ]);
} catch (Throwable $e) {
    $stmtAkun = $pdo->prepare(sprintf($sql_akun, ''));

    $stmtAkun->execute([
        ':toko_id' => $active_toko_id
    ]);
}

$akun_list = $stmtAkun->fetchAll(PDO::FETCH_ASSOC);

$kategori_list = [];

foreach ($produk_list as $produk) {
    $kategori = trim(
        (string)($produk['nama_kategori'] ?? '')
    );

    if ($kategori !== '') {
        $kategori_list[strtolower($kategori)] = $kategori;
    }
}

natcasesort($kategori_list);

$default_akun_id = 0;

foreach ($akun_list as $akun) {
    if ($akun['utama'] === 'iya') {
        $default_akun_id = (int)$akun['id'];
        break;
    }
}

if ($default_akun_id <= 0 && !empty($akun_list)) {
    $default_akun_id = (int)$akun_list[0]['id'];
}

$produk_json = [];

foreach ($produk_list as $produk) {
    $produk_json[] = [
        'id' => (int)$produk['id'],
        'nama' => $produk['nama_produk'],
        'harga' => (float)$produk['harga_jual'],
        'foto' => $produk['foto_produk'],
        'deskripsi' => $produk['deskripsi'],
        'satuan' => $produk['satuan'],
        'kategori' => $produk['nama_kategori'] ?: 'Lainnya',
        'stok' => $produk['stok_otomatis'] !== null
            ? (float)$produk['stok_otomatis']
            : null,
        'fisik' => (float)($produk['stok_fisik'] ?? 0),
        'tertahan' => (float)($produk['tertahan'] ?? 0)
    ];
}

$last_transaction = null; // struk terakhir sekarang datang dari JSON (kasir.js), bukan dari sesi

// Info diskon yang BERLAKU saat ini untuk kartu produk dan spanduk promo (24-11-2026). Hanya informasi: harga yang dibayar tetap
// dihitung server (DiskonService) saat pesanan dibuat. Tanpa migrasi diskon / tanpa promo: kosong.
$diskon_tampil = (new \App\Services\Transaksi\DiskonService($pdo))->infoTampilan((int)$active_toko_id);
?>

<style>
.kasir-product-scroll{
    scrollbar-width:thin;
}
.kasir-product-scroll::-webkit-scrollbar{
    width:5px;
}
.kasir-product-scroll::-webkit-scrollbar-track{
    background:transparent;
}
.kasir-product-scroll::-webkit-scrollbar-thumb{
    border-radius:999px;
}
.kasir-product-card{
    -webkit-tap-highlight-color:transparent;
    user-select:none;
}
.kasir-product-card:active{
    transform:scale(.98);
}
.kasir-product-card.kasir-disabled{
    cursor:not-allowed;
}
.kasir-product-card.kasir-disabled:active{
    transform:none;
}
.kasir-cart-item{
    animation:kasirItemIn .18s ease-out;
}
@keyframes kasirItemIn{
    from{
        opacity:0;
        transform:translateY(5px);
    }
    to{
        opacity:1;
        transform:translateY(0);
    }
}
.kasir-no-scrollbar{
    scrollbar-width:none;
}
.kasir-no-scrollbar::-webkit-scrollbar{
    display:none;
}
/* Layar lebar (24-11-2026, disamakan dengan halaman pesan makanan): daftar produk mengalir mengikuti halaman, jadi SEMUA produk
   terlihat dengan menggulir halaman (sebelumnya panel berukuran tetap + overflow:hidden memotong produk di bawahnya); keranjang
   menempel di kanan layar dan hanya isinya yang menggulir. */
@media(min-width:1024px){
    .kasir-layout{
        align-items:start;
    }
    .kasir-cart-panel{
        position:sticky;
        top:6rem;
        max-height:calc(100vh - 7.5rem);
        overflow:hidden;
    }
    .kasir-cart-scroll{
        overflow-y:auto;
        min-height:0;
    }
}
@media(max-width:1023px){
    .kasir-cart-panel{
        position:fixed;
        left:0;
        right:0;
        bottom:0;
        z-index:60;
        border-radius:24px 24px 0 0;
        transform:translateY(calc(100% - 76px));
        transition:transform .3s ease;
        max-height:90vh;
    }
    .kasir-cart-panel.open{
        transform:translateY(0);
    }
    .kasir-cart-content{
        max-height:calc(90vh - 76px);
        overflow-y:auto;
    }
    body.kasir-lock{
        overflow:hidden;
    }
}
/* Tablet (768-1023px): sidebar permanen 16rem ikut tampil, jadi bar keranjang tidak boleh menimpanya. */
@media(min-width:768px) and (max-width:1023px){
    .kasir-cart-panel{
        left:16rem;
    }
}
@supports(padding-bottom:env(safe-area-inset-bottom)){
    .kasir-safe-bottom{
        padding-bottom:env(safe-area-inset-bottom);
    }
}
</style>

<main class="w-full max-w-[1600px] mx-auto px-3 sm:px-5 lg:px-6 py-3 sm:py-5 pb-28 lg:pb-5">

<?php if ($flash_success !== ''): ?>
<div class="mb-4 rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/30 px-4 py-3">
<div class="flex items-start gap-3">
<div class="w-9 h-9 rounded-xl bg-emerald-100 dark:bg-emerald-900/50 text-emerald-600 flex items-center justify-center shrink-0">
<i class="fa-solid fa-circle-check"></i>
</div>
<div>
<p class="text-sm font-bold text-emerald-800 dark:text-emerald-200">Pembayaran berhasil</p>
<p class="text-xs text-emerald-700 dark:text-emerald-300 mt-0.5"><?=kasir_h($flash_success)?></p>
</div>
</div>
</div>
<?php endif; ?>

<?php if ($flash_error !== ''): ?>
<div class="mb-4 rounded-2xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 px-4 py-3">
<div class="flex items-start gap-3">
<div class="w-9 h-9 rounded-xl bg-rose-100 dark:bg-rose-900/50 text-rose-600 flex items-center justify-center shrink-0">
<i class="fa-solid fa-circle-exclamation"></i>
</div>
<div>
<p class="text-sm font-bold text-rose-800 dark:text-rose-200">Pembayaran gagal</p>
<p class="text-xs text-rose-700 dark:text-rose-300 mt-0.5"><?=kasir_h($flash_error)?></p>
</div>
</div>
</div>
<?php endif; ?>

<?php if ($migrasi_belum): ?>
<div class="mb-4 rounded-2xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 px-4 py-3 text-xs text-rose-700 dark:text-rose-300">
<strong class="font-black">Migrasi database 06-11-2026 belum dijalankan.</strong>
Jalankan <code>database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql</code> di phpMyAdmin. Sebelum itu, pembayaran dan pesanan pelanggan belum bisa dipakai.
</div>
<?php endif; ?>

<section class="mb-4">
<div class="flex items-center justify-between gap-3">
<div class="min-w-0">
<div class="flex items-center gap-3">
<div class="w-11 h-11 sm:w-12 sm:h-12 rounded-2xl bg-indigo-600 text-white flex items-center justify-center shadow-lg shadow-indigo-500/20">
<i class="fa-solid fa-cash-register text-lg"></i>
</div>
<div class="min-w-0">
<h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white truncate">Kasir</h1>
<p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 truncate">Pilih produk dan proses pembayaran</p>
</div>
</div>
</div>

<div class="flex items-center gap-2 shrink-0">

<?php if ($nav_tampil('daftar_pesanan.php')): ?>
<!-- Pintasan ke Daftar Pesanan (papan dapur: proses, selesai, batal per pesanan / item) -->
<a href="daftar_pesanan.php" title="Buka Daftar Pesanan" class="h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 hover:border-indigo-300 hover:text-indigo-700 dark:hover:text-indigo-300 text-xs font-black transition flex items-center gap-2">
<i class="fa-solid fa-list-check"></i>
<span class="hidden sm:inline">Daftar Pesanan</span>
</a>
<?php endif; ?>

<button type="button" id="btnPesananPelanggan" class="relative h-10 px-3 rounded-xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 dark:hover:bg-indigo-950 text-xs font-black transition flex items-center gap-2">
<i class="fa-solid fa-bell-concierge"></i>
<span class="hidden sm:inline">Pesanan Pelanggan</span>
<span id="badgePesanan" class="hidden absolute -top-2 -right-2 min-w-[1.25rem] h-5 px-1 rounded-full bg-rose-600 text-white text-[10px] font-black flex items-center justify-center shadow">0</span>
</button>

<!-- Pesanan kasir yang sudah LUNAS: tunggu selesai, panggil pelanggan, lalu catat rating (opsional). Lencana = yang sudah selesai (siap dipanggil / dinilai). -->
<button type="button" id="btnRating" aria-label="Panggil dan rating" title="Pesanan lunas: menunggu dipanggil dan dinilai" class="relative h-10 px-3 rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-950 text-xs font-black transition flex items-center gap-2">
<i class="fa-solid fa-bullhorn"></i>
<span class="hidden sm:inline">Panggil &amp; Rating</span>
<span id="badgeRating" class="hidden absolute -top-2 -right-2 min-w-[1.25rem] h-5 px-1 rounded-full bg-amber-500 text-white text-[10px] font-black flex items-center justify-center shadow">0</span>
</button>

<button type="button" onclick="bukaModalInfoKasir()" class="w-10 h-10 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-500 hover:text-indigo-600 hover:border-indigo-300 transition shrink-0">
<i class="fa-solid fa-circle-info"></i>
</button>

</div>
</div>
</section>

<div class="kasir-layout grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_390px] gap-4">

<section class="kasir-product-panel bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-sm overflow-hidden">

<div class="p-3 sm:p-4 border-b border-slate-100 dark:border-slate-800">

<div class="relative">
<i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>

<input
type="search"
id="kasirSearch"
placeholder="Cari produk..."
autocomplete="off"
class="w-full h-12 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 pl-11 pr-12 text-sm font-medium text-slate-800 dark:text-white outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10">

<button type="button" id="clearKasirSearch" onclick="clearKasirSearch()" class="hidden absolute right-3 top-1/2 -translate-y-1/2 w-8 h-8 rounded-xl text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700">
<i class="fa-solid fa-xmark"></i>
</button>
</div>

<div class="flex gap-2 overflow-x-auto kasir-no-scrollbar mt-3 pb-1">

<button type="button" data-category="" class="category-btn active shrink-0 px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-xs font-bold">
Semua
</button>

<?php foreach ($kategori_list as $kategori): ?>

<button
type="button"
data-category="<?=kasir_h(strtolower($kategori))?>"
class="category-btn shrink-0 px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold">
<?=kasir_h($kategori)?>
</button>

<?php endforeach; ?>

</div>

<?php if (!empty($diskon_tampil['promo'])): ?>
<!-- Promo yang berlaku sekarang (diatur di halaman Diskon & Promo). Hanya informasi; potongan dihitung otomatis di keranjang. -->
<div id="kasirPromoBar" class="mt-3 flex items-center gap-2">
<span class="shrink-0 inline-flex items-center gap-1.5 text-[11px] font-black text-emerald-700 dark:text-emerald-300"><i class="fa-solid fa-percent"></i> Promo</span>
<div class="flex gap-2 overflow-x-auto kasir-no-scrollbar pb-0.5">
<?php foreach ($diskon_tampil['promo'] as $promo): ?>
<span class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-900 text-[11px] text-emerald-800 dark:text-emerald-200" title="<?=kasir_h($promo['nama'])?>">
<i class="fa-solid <?=kasir_h($promo['ikon'])?> text-[10px]"></i>
<b class="font-black"><?=kasir_h($promo['nama'])?></b>
<span class="font-medium"><?=kasir_h($promo['teks'])?></span>
<?php if ($promo['waktu'] !== ''): ?><span class="text-emerald-600/80 dark:text-emerald-400/80">&middot; <?=kasir_h($promo['waktu'])?></span><?php endif; ?>
</span>
<?php endforeach; ?>
</div>
</div>
<?php endif; ?>

</div>

<div id="produkGrid" class="p-3 sm:p-4 grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3">

<?php foreach ($produk_list as $produk): ?>

<?php
$produk_id = (int)$produk['id'];
$nama = $produk['nama_produk'];
$harga = (float)$produk['harga_jual'];

$foto = trim(
    (string)($produk['foto_produk'] ?? '')
);

$kategori = trim(
    (string)($produk['nama_kategori'] ?? '')
) ?: 'Lainnya';

$stok = $produk['stok_otomatis'] !== null
    ? (float)$produk['stok_otomatis']
    : null;

$stok_tersedia = $stok === null
    ? true
    : $stok > 0;

$stok_label = $stok === null
    ? 'Stok bebas'
    : 'Stok: ' . rtrim(
        rtrim(number_format($stok, 2, ',', '.'), '0'),
        ','
    );

$tertahan = (float)($produk['tertahan'] ?? 0);

if ($stok !== null && $tertahan > 0) {
    $stok_label .= ' · ' . rtrim(rtrim(number_format($tertahan, 2, ',', '.'), '0'), ',') . ' dipesan';
}

// Diskon yang berlaku untuk produk ini (potongan langsung, atau promo bersyarat: paket / minimal porsi)
$dk = $diskon_tampil['produk'][$produk_id] ?? null;
?>

<button
type="button"
class="kasir-product-card group text-left rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 hover:border-indigo-300 dark:hover:border-indigo-700 hover:shadow-md transition overflow-hidden <?=!$stok_tersedia ? 'kasir-disabled' : ''?>"
data-id="<?=$produk_id?>"
data-nama="<?=kasir_h(strtolower($nama))?>"
data-kategori="<?=kasir_h(strtolower($kategori))?>"
data-stok="<?=htmlspecialchars($stok === null ? '' : $stok)?>"
onclick="tambahProduk(<?=$produk_id?>)">

<div class="aspect-[4/3] bg-slate-100 dark:bg-slate-800 relative overflow-hidden">

<?php if ($foto !== ''): ?>

<img
src="../../../../upload-foto/foto-produk/<?=kasir_h($foto)?>"
alt="<?=kasir_h($nama)?>"
loading="lazy"
class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
onerror="this.style.display='none';this.nextElementSibling.classList.remove('hidden');">

<div class="hidden absolute inset-0 items-center justify-center text-slate-300 dark:text-slate-600">
<i class="fa-solid fa-utensils text-2xl"></i>
</div>

<?php else: ?>

<div class="w-full h-full flex items-center justify-center text-slate-300 dark:text-slate-600">
<i class="fa-solid fa-utensils text-2xl"></i>
</div>

<?php endif; ?>

<span data-plus class="<?=!$stok_tersedia ? 'hidden ' : ''?>absolute right-2 top-2 w-8 h-8 rounded-xl bg-white/95 dark:bg-slate-900/95 text-indigo-600 shadow-sm flex items-center justify-center opacity-0 group-hover:opacity-100 transition">
<i class="fa-solid fa-plus text-xs"></i>
</span>

<?php if ($dk !== null && $dk['label'] !== null): ?>
<span data-diskon-label class="absolute left-2 bottom-2 px-2 py-1 rounded-lg bg-emerald-600 text-white text-[10px] font-black shadow-md" title="<?=kasir_h($dk['nama_promo'])?>"><?=kasir_h($dk['label'])?></span>
<?php endif; ?>

<div data-habis class="<?=$stok_tersedia ? 'hidden ' : ''?>absolute inset-0 bg-slate-950/50 flex items-center justify-center">
<span class="px-2.5 py-1.5 rounded-lg bg-rose-600 text-white text-[10px] font-black">
HABIS
</span>
</div>

</div>

<div class="p-3">

<p class="text-[10px] font-semibold text-slate-400 truncate mb-1">
<?=kasir_h($kategori)?>
</p>

<p class="text-xs sm:text-sm font-bold text-slate-800 dark:text-white line-clamp-2 min-h-[32px]">
<?=kasir_h($nama)?>
</p>

<div class="flex items-end justify-between gap-2 mt-2">

<?php if ($dk !== null && $dk['harga_setelah'] !== null): ?>
<span class="leading-tight">
<span class="block text-[10px] font-semibold text-slate-400 line-through"><?=kasir_rupiah($harga)?></span>
<span class="block text-sm sm:text-base font-black text-emerald-600 dark:text-emerald-400"><?=kasir_rupiah((float)$dk['harga_setelah'])?></span>
</span>
<?php else: ?>
<span class="text-sm sm:text-base font-black text-indigo-600 dark:text-indigo-300">
<?=kasir_rupiah($harga)?>
</span>
<?php endif; ?>

<span data-stok-label class="text-[9px] font-bold text-right <?=($stok !== null && $stok <= 0) ? 'text-rose-500' : 'text-slate-400'?>"><?=kasir_h($stok_label)?></span>

</div>

<?php if ($dk !== null && $dk['syarat']): ?>
<!-- promo bersyarat (paket / minimal porsi): tidak mengubah harga kartu, hanya memberi tahu -->
<p data-diskon-syarat class="mt-1.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-400 leading-snug line-clamp-2"><i class="fa-solid fa-tag mr-1"></i><?=kasir_h(implode(' · ', $dk['syarat']))?></p>
<?php endif; ?>

</div>

</button>

<?php endforeach; ?>

<div id="produkEmpty" class="hidden col-span-full py-20 text-center">

<div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center">
<i class="fa-solid fa-magnifying-glass"></i>
</div>

<div class="mt-4 text-sm font-bold text-slate-700 dark:text-slate-200">
Produk tidak ditemukan
</div>

<div class="text-xs text-slate-400 mt-1">
Coba gunakan pencarian lain.
</div>

</div>

</div>
</section>

<aside id="cartPanel" class="kasir-cart-panel bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-xl flex flex-col">

<button type="button" onclick="toggleCart()" class="lg:hidden flex items-center justify-between gap-3 w-full px-4 py-4 border-b border-slate-100 dark:border-slate-800 text-left">

<div class="flex items-center gap-3">

<div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 flex items-center justify-center">
<i class="fa-solid fa-basket-shopping"></i>
</div>

<div>
<div class="text-sm font-black text-slate-800 dark:text-white">
Pesanan
</div>

<div id="mobileCount" class="text-[10px] text-slate-400">
0 item
</div>
</div>

</div>

<div class="flex items-center gap-3">

<span id="mobileTotal" class="text-sm font-black text-indigo-600">
Rp 0
</span>

<i id="cartArrow" class="fa-solid fa-chevron-up text-slate-400 transition"></i>

</div>

</button>

<div class="hidden lg:flex items-center justify-between p-4 border-b border-slate-100 dark:border-slate-800">

<div>
<div class="text-base font-black text-slate-900 dark:text-white">
Pesanan
</div>

<div id="desktopCount" class="text-xs text-slate-400">
0 item
</div>
</div>

<button type="button" onclick="clearCart()" class="text-xs font-bold text-rose-500 hover:text-rose-600">
Kosongkan
</button>

</div>

<div class="kasir-cart-content kasir-cart-scroll flex-1 p-3 sm:p-4">

<div id="cartEmpty" class="py-16 text-center">

<div class="w-16 h-16 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center">
<i class="fa-solid fa-basket-shopping text-xl"></i>
</div>

<div class="mt-4 text-sm font-black text-slate-700 dark:text-slate-200">
Belum ada pesanan
</div>

<div class="mt-1 text-xs text-slate-400">
Pilih produk untuk memasukkannya ke keranjang.
</div>

</div>

<div id="editBanner" class="hidden"></div>

<div id="cartItems" class="space-y-3"></div>

<div id="customerBox" class="hidden mt-5 pt-5 border-t border-slate-100 dark:border-slate-800">

<div class="text-xs font-black text-slate-800 dark:text-white mb-3">
Data Pelanggan
</div>

<div class="space-y-3">

<input
id="namaPelanggan"
type="text"
maxlength="255"
placeholder="Nama pelanggan"
value="Pelanggan Umum"
class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 text-sm outline-none focus:border-indigo-500">

<input
id="nomorTelepon"
type="text"
maxlength="20"
placeholder="Nomor telepon (opsional)"
class="w-full h-11 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 text-sm outline-none focus:border-indigo-500">

<!-- Status nomor (10-12-2026): member + poin + kode, pelanggan umum, atau belum terdaftar. Diisi oleh kasir.js. -->
<div id="statusPelanggan" class="hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-[12px] leading-snug" aria-live="polite"></div>

<button type="button" id="btnDaftarMember" class="hidden w-full h-10 rounded-xl border border-indigo-300 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-200 text-xs font-black hover:bg-indigo-100 dark:hover:bg-indigo-950/70">
Daftarkan sebagai member
</button>

</div>

</div>

</div>

<div class="p-3 sm:p-4 border-t border-slate-100 dark:border-slate-800 kasir-safe-bottom">

<div id="cartDiskonInfo" class="hidden mb-2 text-sm space-y-0.5"></div>

<div class="flex justify-between text-sm mb-2">

<span class="text-slate-500">
Total
</span>

<strong id="cartTotal" class="text-xl font-black text-slate-900 dark:text-white">
Rp 0
</strong>

</div>

<button
id="paymentButton"
type="button"
onclick="openPayment()"
disabled
class="w-full h-12 rounded-2xl bg-indigo-600 hover:bg-indigo-700 disabled:bg-slate-200 disabled:text-slate-400 dark:disabled:bg-slate-800 text-white font-black text-sm transition flex items-center justify-center gap-2">

<i class="fa-solid fa-credit-card"></i>
Bayar

</button>

</div>

</aside>

</div>
</main>

<div id="modalNote" class="fixed inset-0 z-[100] hidden opacity-0 pointer-events-none bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5 transition-opacity">

<div id="modalNoteBox" class="max-h-[92dvh] overflow-y-auto w-full max-w-md bg-white dark:bg-slate-900 rounded-3xl shadow-2xl p-5 scale-95 transition-transform">

<div class="flex items-center justify-between mb-4">

<div>
<div class="text-base font-black text-slate-900 dark:text-white">
Catatan Item
</div>

<div id="noteProductName" class="text-xs text-slate-400 mt-1"></div>
</div>

<button type="button" onclick="closeNote()" class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500">
<i class="fa-solid fa-xmark"></i>
</button>

</div>

<textarea
id="noteInput"
maxlength="500"
rows="4"
placeholder="Contoh: less pedas, tanpa bawang, tambah keju..."
class="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 p-3 text-sm outline-none resize-none focus:border-indigo-500"></textarea>

<div class="flex gap-2 mt-4">

<button type="button" onclick="closeNote()" class="flex-1 h-11 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-bold text-sm">
Batal
</button>

<button type="button" onclick="saveNote()" class="flex-1 h-11 rounded-xl bg-indigo-600 text-white font-black text-sm">
Simpan
</button>

</div>

</div>
</div>

<div id="modalPayment" class="fixed inset-0 z-[100] hidden opacity-0 pointer-events-none bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5 transition-opacity">

<div id="modalPaymentBox" class="w-full max-w-lg bg-white dark:bg-slate-900 rounded-3xl shadow-2xl p-5 scale-95 transition-transform max-h-[92vh] overflow-y-auto">

<div class="flex items-center justify-between mb-5">

<div>
<div class="text-lg font-black text-slate-900 dark:text-white">
Pembayaran
</div>

<div id="paymentSubtitle" class="text-xs text-slate-400 mt-1">
Pesanan akan masuk sebagai menunggu
</div>
</div>

<button type="button" onclick="closePayment()" class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500">
<i class="fa-solid fa-xmark"></i>
</button>

</div>

<div class="rounded-2xl bg-indigo-50 dark:bg-indigo-950/30 p-4 mb-4">

<div class="text-xs text-indigo-600 dark:text-indigo-300 font-bold">
Total pembayaran
</div>

<div id="paymentTotal" class="text-2xl font-black text-indigo-700 dark:text-indigo-200 mt-1">
Rp 0
</div>

</div>

<!-- Tukar poin member (07-12-2026): hanya Bayar Sekarang, dan hanya bila pelanggan member punya promo tukar poin yang berlaku.
     Isi kotak diatur kasir.js (perbaruiTukar). Poin dipotong server saat pembayaran lunas. -->
<div id="tukarBox" class="hidden mb-4 rounded-2xl border border-amber-200 dark:border-amber-800 bg-amber-50/60 dark:bg-amber-950/20 p-4 space-y-2">
<div class="text-xs font-black text-amber-800 dark:text-amber-200 flex items-center gap-2">
<i class="fa-solid fa-gift"></i>
Tukar poin member
</div>
<select id="tukarPilih" class="w-full h-10 px-3 rounded-xl border border-amber-200 dark:border-amber-800 bg-white dark:bg-slate-900 text-sm text-slate-800 dark:text-slate-100"></select>
<div id="tukarKeterangan" class="text-[11px] text-amber-700 dark:text-amber-300"></div>
</div>

<div id="modePembayaran" class="mb-4 grid grid-cols-3 gap-2">

<button type="button" data-mode="sekarang" class="h-11 rounded-2xl bg-indigo-600 text-white text-xs font-black transition">
<i class="fa-solid fa-bolt mr-1"></i> Bayar Sekarang
</button>

<button type="button" data-mode="nanti" class="h-11 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-black transition">
<i class="fa-regular fa-clock mr-1"></i> Bayar Nanti
</button>

<!-- 13-11-2026: pesanan dikerjakan, pelanggan belum membayar -> dicatat sebagai PIUTANG (halaman Tagihan) -->
<button type="button" data-mode="hutang" class="h-11 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-black transition">
<i class="fa-solid fa-hand-holding-dollar mr-1"></i> Berhutang
</button>

</div>

<!-- Formulir BERHUTANG: siapa yang berhutang (nama + nomor telepon wajib), tenggat, dan catatan -->
<div id="hutangBox" class="hidden mb-4 rounded-2xl border border-violet-200 dark:border-violet-900/50 bg-violet-50/60 dark:bg-violet-950/20 p-4 space-y-3">

<div class="text-xs font-black text-violet-800 dark:text-violet-300 flex items-center gap-2">
<i class="fa-solid fa-hand-holding-dollar"></i>
Pesanan dikerjakan, dibayar belakangan (piutang)
</div>

<p class="text-[11px] text-violet-700/80 dark:text-violet-300/80 leading-relaxed">
Tidak ada uang masuk sekarang dan tidak ada transaksi. Pesanan dicatat sebagai <b>piutang pelanggan</b> di halaman Tagihan; saat pelanggan membayar, terima di sana dan pilih akun pembayarannya.
</p>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

<div>
<label for="hutangNama" class="text-[11px] font-black text-slate-700 dark:text-slate-200">Nama pelanggan <span class="text-rose-500">*</span></label>
<input id="hutangNama" type="text" maxlength="100" autocomplete="off" placeholder="Siapa yang berhutang"
class="mt-1 w-full h-10 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-xs font-bold outline-none focus:border-violet-500">
</div>

<div>
<label for="hutangTelp" class="text-[11px] font-black text-slate-700 dark:text-slate-200">Nomor telepon <span class="text-rose-500">*</span></label>
<input id="hutangTelp" type="tel" inputmode="tel" maxlength="20" autocomplete="off" placeholder="08xxxxxxxxxx"
class="mt-1 w-full h-10 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-xs font-bold outline-none focus:border-violet-500">
</div>

<div>
<label for="hutangTenggat" class="text-[11px] font-black text-slate-700 dark:text-slate-200">Janji bayar (tenggat)</label>
<input id="hutangTenggat" type="date"
class="mt-1 w-full h-10 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-xs font-bold outline-none focus:border-violet-500">
</div>

<div>
<label for="hutangKet" class="text-[11px] font-black text-slate-700 dark:text-slate-200">Catatan (opsional)</label>
<input id="hutangKet" type="text" maxlength="200" autocomplete="off" placeholder="mis. teman kantor, bayar gajian"
class="mt-1 w-full h-10 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-xs font-bold outline-none focus:border-violet-500">
</div>

</div>

</div>

<div id="methodSection" class="mb-4">

<div class="text-xs font-black text-slate-700 dark:text-slate-200 mb-2">
Metode Pembayaran
</div>

<div id="paymentMethods" class="grid grid-cols-1 sm:grid-cols-2 gap-2">

<?php foreach ($akun_list as $akun): ?>

<button
type="button"
class="payment-method text-left p-3 rounded-2xl border <?=((int)$akun['id'] === $default_akun_id) ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-950/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800'?>"
data-id="<?=kasir_h($akun['id'])?>"
data-type="<?=kasir_h($akun['jenis'])?>"
data-qris="<?=kasir_h($akun['jenis'] !== 'tunai' ? ($akun['foto_qris'] ?? '') : '')?>"
data-nama="<?=kasir_h($akun['nama_akun'])?>"
data-pemilik="<?=kasir_h($akun['nama_pemilik'] ?? '')?>"
onclick="selectPayment(<?=kasir_h($akun['id'])?>)">

<div class="flex items-center gap-3">

<div class="w-10 h-10 rounded-xl bg-slate-100 dark:bg-slate-700 text-slate-500 flex items-center justify-center">

<i class="fa-solid <?=$akun['jenis'] === 'tunai' ? 'fa-money-bill-wave' : ($akun['jenis'] === 'bank' ? 'fa-building-columns' : 'fa-mobile-screen-button')?>"></i>

</div>

<div class="min-w-0">

<div class="text-xs font-black text-slate-800 dark:text-white truncate">
<?=kasir_h($akun['nama_akun'])?>
</div>

<div class="text-[10px] text-slate-400">
<?=kasir_h($akun['jenis'])?>
</div>

</div>

</div>

</button>

<?php endforeach; ?>

</div>

</div>

<div id="cashBox" class="hidden mb-4">

<label class="text-xs font-black text-slate-700 dark:text-slate-200">
Uang Diterima
</label>

<div class="relative mt-2">

<span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">
Rp
</span>

<input
id="jumlahBayar"
type="number"
min="0"
step="100"
inputmode="numeric"
class="w-full h-12 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 pl-10 pr-3 text-sm font-black outline-none focus:border-indigo-500" data-rupiah data-rupiah-tanpa-rp>

</div>

<div class="mt-3 grid grid-cols-4 gap-2">

<button type="button" onclick="setCash('exact')" class="h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-[10px] font-bold">
Pas
</button>

<button type="button" onclick="setCash(20000)" class="h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-[10px] font-bold">
20K
</button>

<button type="button" onclick="setCash(50000)" class="h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-[10px] font-bold">
50K
</button>

<button type="button" onclick="setCash(100000)" class="h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-[10px] font-bold">
100K
</button>

</div>

<div class="mt-3 flex justify-between text-sm">

<span class="text-slate-500">
Kembalian
</span>

<strong id="changeAmount" class="text-emerald-600">
Rp 0
</strong>

</div>

</div>

<div id="qrisBox" class="hidden mb-4 rounded-2xl border border-amber-200 dark:border-amber-900/50 bg-amber-50/60 dark:bg-amber-950/20 p-4">

<div class="flex items-center justify-between gap-2 mb-3">

<div class="text-xs font-black text-amber-800 dark:text-amber-300 flex items-center gap-2">
<i class="fa-solid fa-qrcode"></i>
Scan QRIS untuk membayar
</div>

<button type="button" onclick="openQrisZoom()" class="text-[10px] font-bold text-amber-700 dark:text-amber-300 hover:underline">
Perbesar
</button>

</div>

<button type="button" onclick="openQrisZoom()" class="block mx-auto w-44 h-44 sm:w-48 sm:h-48 rounded-2xl bg-white border border-amber-200 dark:border-amber-800 p-2 overflow-hidden">
<img id="qrisImg" src="" alt="QRIS" class="w-full h-full object-contain">
</button>

<div class="text-center mt-3">
<div id="qrisNama" class="text-xs font-black text-slate-800 dark:text-white"></div>
<div id="qrisPemilik" class="text-[10px] text-slate-500 dark:text-slate-400"></div>
</div>

</div>

<div class="rounded-2xl bg-slate-50 dark:bg-slate-800/60 p-3 mb-4">

<div class="text-[10px] text-slate-400">
Catatan
</div>

<div class="text-xs text-slate-500 dark:text-slate-300 mt-1">
Catatan tambahan disimpan pada masing-masing item produk.
</div>

</div>

<form id="paymentForm" method="post">

<input type="hidden" name="action_kasir" value="bayar">
<input type="hidden" name="csrf_token" value="<?=kasir_h($csrf)?>">
<input type="hidden" name="nama_pelanggan" id="formNamaPelanggan">
<input type="hidden" name="nomor_telepon" id="formNomorTelepon">
<input type="hidden" name="akun_pembayaran_id" id="formAkunPembayaran" value="<?=$default_akun_id?>">
<input type="hidden" name="jumlah_bayar" id="formJumlahBayar">

<div id="formItems"></div>

<button
type="submit"
id="submitPayment"
class="w-full h-12 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white font-black text-sm">
Konfirmasi Pembayaran
</button>

</form>

</div>
</div>

<div id="qrisZoom" onclick="closeQrisZoom()" class="fixed inset-0 z-[110] hidden bg-slate-950/80 backdrop-blur-sm flex items-center justify-center p-4 cursor-zoom-out">

<div class="bg-white rounded-3xl p-4 shadow-2xl max-w-sm w-full text-center" onclick="event.stopPropagation()">

<img id="qrisZoomImg" src="" alt="QRIS" class="w-full max-h-[70vh] object-contain">

<div class="mt-3 text-xs text-slate-500">
Ketuk di mana saja untuk menutup
</div>

</div>

</div>

<div id="modalInfo" class="fixed inset-0 z-[100] hidden opacity-0 pointer-events-none bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5 transition-opacity">

<div id="modalInfoBox" class="max-h-[92dvh] overflow-y-auto w-full max-w-md bg-white dark:bg-slate-900 rounded-3xl shadow-2xl p-5 scale-95 transition-transform">

<div class="flex items-center justify-between mb-4">

<div class="text-lg font-black text-slate-900 dark:text-white">
Kasir
</div>

<button type="button" onclick="closeInfo()" class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500">
<i class="fa-solid fa-xmark"></i>
</button>

</div>

<div class="space-y-3 text-sm text-slate-600 dark:text-slate-300">

<div class="flex gap-3">
<i class="fa-solid fa-check text-indigo-500 mt-1"></i>
<span>Pembayaran membuat pesanan baru dengan sumber kasir.</span>
</div>

<div class="flex gap-3">
<i class="fa-solid fa-check text-indigo-500 mt-1"></i>
<span>Status awal pesanan adalah menunggu.</span>
</div>

<div class="flex gap-3">
<i class="fa-solid fa-check text-indigo-500 mt-1"></i>
<span>Stok tersedia ditampilkan langsung pada kartu produk.</span>
</div>

<div class="flex gap-3">
<i class="fa-solid fa-check text-indigo-500 mt-1"></i>
<span>Jumlah pembelian tidak dapat melebihi stok tersedia.</span>
</div>

<div class="flex gap-3">
<i class="fa-solid fa-check text-indigo-500 mt-1"></i>
<span>Catatan tambahan disimpan per item produk.</span>
</div>

<div class="flex gap-3">
<i class="fa-solid fa-check text-indigo-500 mt-1"></i>
<span>Uang masuk dicatat sebagai mutasi kas.</span>
</div>

<div class="flex gap-3">
<i class="fa-solid fa-check text-indigo-500 mt-1"></i>
<span>Stok belum dikurangi di kasir: stok berkurang saat dapur memproses pesanan, tetapi porsinya sudah ditahan dan tampil berkurang di sini.</span>
</div>

</div>

</div>
</div>

<script>
const products = <?=json_encode($produk_json, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;
const defaultPayment = <?=json_encode($default_akun_id)?>;
const QRIS_BASE = '../../../../upload-foto/foto-qris/';
let lastTransaction = null;

let cart = [];
let selectedNoteIndex = -1;
let selectedPaymentId = Number(defaultPayment || 0);
let cartOpen = false;

function rupiah(value){
    return 'Rp ' + Number(value || 0).toLocaleString('id-ID');
}

function getProduct(id){
    return products.find(
        p => Number(p.id) === Number(id)
    );
}

function formatStock(value){
    if(value === null || value === undefined || value === ''){
        return 'Stok bebas';
    }

    return Number(value).toLocaleString(
        'id-ID',
        {
            maximumFractionDigits:2
        }
    );
}

function tambahProduk(id){
    const product = getProduct(id);

    if(!product){
        return;
    }

    // Pesanan menunggu / diproses boleh ditambah produk; pesanan selesai terkunci.
    if(window.KasirPesanan && KasirPesanan.mode() && !KasirPesanan.bolehTambah()){
        alert('Pesanan ini sudah selesai, isinya terkunci. Tutup pesanan ini dulu untuk membuat pesanan baru.');
        return;
    }

    if(
        product.stok !== null &&
        product.stok !== undefined &&
        Number(product.stok) <= 0
    ){
        alert('Stok produk ini habis.');
        return;
    }

    const existing = cart.find(
        item => Number(item.produk_id) === Number(id)
    );

    if(existing){

        if(
            product.stok !== null &&
            product.stok !== undefined &&
            Number(existing.jumlah) >= Number(product.stok)
        ){
            alert(
                'Stok ' +
                product.nama +
                ' tersedia ' +
                formatStock(product.stok) +
                '.'
            );
            return;
        }

        existing.jumlah++;

    }else{

        cart.push({
            produk_id:Number(id),
            jumlah:1,
            catatan_item:''
        });

    }

    renderCart();

    if(window.innerWidth < 1024){
        openCart();
    }
}

function changeQty(index,amount){
    if(!cart[index]){
        return;
    }

    const product = getProduct(
        cart[index].produk_id
    );

    if(!product){
        return;
    }

    const next = Number(cart[index].jumlah) + Number(amount);

    // Pesanan sedang diproses: porsi yang sudah dikerjakan dapur tidak boleh dikurangi, hanya ditambah.
    const min = window.KasirPesanan ? KasirPesanan.batasMin(cart[index].produk_id) : 0;

    if(min > 0 && next < min){
        alert('Pesanan sedang diproses: porsi yang sudah dikerjakan tidak bisa dikurangi, hanya bisa ditambah.');
        return;
    }

    if(next <= 0){
        cart.splice(index,1);
        renderCart();
        return;
    }

    if(
        product.stok !== null &&
        product.stok !== undefined &&
        next > Number(product.stok)
    ){
        alert(
            'Stok ' +
            product.nama +
            ' hanya tersedia ' +
            formatStock(product.stok) +
            '.'
        );
        return;
    }

    cart[index].jumlah = next;

    renderCart();
}

function removeItem(index){
    if(cart[index] && window.KasirPesanan && KasirPesanan.batasMin(cart[index].produk_id) > 0){
        alert('Pesanan sedang diproses: produk yang sudah dikerjakan tidak bisa dihapus, hanya bisa ditambah.');
        return;
    }

    cart.splice(index,1);
    renderCart();
}

function clearCart(){
    if(!cart.length){
        return;
    }

    if(confirm('Kosongkan semua pesanan?')){
        cart = [];
        renderCart();
    }
}

/* ---------------------------------------------------------------------------------------------------------
   DISKON (23-11-2026). Potongan dihitung SERVER (DiskonService, aksi diskon_pratinjau) dari isi keranjang dan
   dipakai untuk menampilkan total yang sama dengan yang nanti dibuat server. cartDiskon.tanda = isi keranjang
   saat dihitung; bila keranjang sudah berubah lagi, potongan lama tidak dipakai sampai hasil baru datang.
   Server tetap menghitung ulang saat pesanan dibuat, jadi angka di sini hanya tampilan.
   --------------------------------------------------------------------------------------------------------- */
let cartDiskon = { tanda:'', baris:{}, total:0, terpakai:[] };
// Tukar poin (07-12-2026): tukarDiskonId = promo yang dipilih kasir (0 = tidak). null = pesanan yang dimuat belum punya pilihan
// dari kasir, jadi server memakai tukar yang sudah tersimpan di pesanan itu. tukarInfo = hasil pratinjau terakhir (untuk kotak tukar).
let tukarDiskonId = 0;
let tukarInfo = null;
let diskonTimer = null;
let diskonSeq = 0;

function cartTanda(){
    // Isi keranjang + pilihan tukar + pesanan yang dimuat + nomor telepon (status member ikut mengubah potongan).
    const idPesanan = (window.KasirPesanan && KasirPesanan.mode()) ? KasirPesanan.mode().id : 0;
    const telepon = idPesanan ? '' : (document.getElementById('nomorTelepon').value || '').trim();

    return cart.map(
        (i)=> i.produk_id + ':' + i.jumlah
    ).sort().join('|')
        + '#t' + (tukarDiskonId === null ? 'x' : tukarDiskonId)
        + '#p' + idPesanan
        + '#n' + telepon;
}

function diskonCocok(){
    return cart.length > 0 &&
        cartDiskon.tanda === cartTanda();
}

function cartDiskonTotal(){
    return diskonCocok()
        ? Number(cartDiskon.total || 0)
        : 0;
}

function diskonBaris(produkId){
    return diskonCocok()
        ? (cartDiskon.baris[produkId] || null)
        : null;
}

function segarkanDiskon(){

    if(!cart.length){
        cartDiskon = { tanda:'', baris:{}, total:0, terpakai:[] };
        return Promise.resolve();
    }

    const tanda = cartTanda();
    const seq = ++diskonSeq;
    const cfg = window.KASIR_CFG || {};
    const fd = new FormData();

    fd.append('aksi','diskon_pratinjau');
    fd.append('toko_id', cfg.tokoId);
    fd.append('csrf_token', cfg.csrf);
    fd.append('items', JSON.stringify(
        cart.map((i)=>({
            produk_id: i.produk_id,
            jumlah: i.jumlah
        }))
    ));

    // Konteks member: dari pesanan yang dimuat (server membaca pelanggannya), atau dari nomor telepon di formulir.
    const idPesanan = (window.KasirPesanan && KasirPesanan.mode()) ? KasirPesanan.mode().id : 0;
    fd.append('pemesanan_id', idPesanan);

    if(!idPesanan){
        fd.append('nomor_telepon', (document.getElementById('nomorTelepon').value || '').trim());
    }

    if(tukarDiskonId !== null){
        fd.append('tukar_diskon_id', tukarDiskonId);
    }

    const tanpaDiskon = ()=>{
        if(seq !== diskonSeq){
            return;
        }

        tukarInfo = null;

        if(window.KasirTukar){
            KasirTukar.perbarui();
        }

        cartDiskon = { tanda:tanda, baris:{}, total:0, terpakai:[] };
        renderCart();
    };

    return fetch(
        cfg.endpoint,
        { method:'POST', body:fd, credentials:'same-origin' }
    ).then(
        (r)=> r.json()
    ).then((d)=>{

        if(seq !== diskonSeq){
            return;
        }

        if(!d || !d.ok){
            tanpaDiskon();
            return;
        }

        // Server menentukan tukar poin yang benar-benar berlaku (0 bila poin kurang / bukan member); layar mengikutinya.
        tukarInfo = {
            member: !!d.member,
            poin: Number(d.poin || 0),
            tukar: d.tukar || [],
            tukar_id: Number(d.tukar_id || 0)
        };
        tukarDiskonId = tukarInfo.tukar_id;

        cartDiskon = {
            tanda: tanda,
            baris: d.baris || {},
            total: Number(d.diskon_total || 0),
            terpakai: d.terpakai || []
        };

        renderCart();

        if(window.KasirTukar){
            KasirTukar.perbarui();
        }

    }).catch(tanpaDiskon);
}

function jadwalkanDiskon(){

    clearTimeout(diskonTimer);

    if(!cart.length){
        cartDiskon = { tanda:'', baris:{}, total:0, terpakai:[] };
        return;
    }

    if(diskonCocok()){
        return;
    }

    diskonTimer = setTimeout(segarkanDiskon, 250);
}

function cartSubtotalNormal(){
    return cart.reduce(
        (total,item)=>{
            const product = getProduct(
                item.produk_id
            );

            return total +
                (
                    product
                    ? Number(product.harga) *
                      Number(item.jumlah)
                    : 0
                );
        },
        0
    );
}

function cartTotal(){
    return Math.max(
        0,
        cartSubtotalNormal() - cartDiskonTotal()
    );
}

function cartCount(){
    return cart.reduce(
        (total,item)=>{
            return total + Number(item.jumlah);
        },
        0
    );
}

function renderCart(){

    const container =
        document.getElementById('cartItems');

    const empty =
        document.getElementById('cartEmpty');

    const customer =
        document.getElementById('customerBox');

    const button =
        document.getElementById('paymentButton');

    container.innerHTML = '';

    if(!cart.length){

        empty.classList.remove('hidden');
        customer.classList.add('hidden');
        button.disabled = true;

    }else{

        empty.classList.add('hidden');
        customer.classList.remove('hidden');
        button.disabled = false;

        cart.forEach(
            (item,index)=>{

                const product =
                    getProduct(item.produk_id);

                if(!product){
                    return;
                }

                const subtotal =
                    Number(product.harga) *
                    Number(item.jumlah);

                const dk = diskonBaris(item.produk_id);

                const stockText =
                    product.stok === null ||
                    product.stok === undefined
                    ? 'Stok bebas'
                    : 'Tersedia ' +
                      formatStock(product.stok);

                const row =
                    document.createElement('div');

                row.className =
                    'kasir-cart-item rounded-2xl border border-slate-200 dark:border-slate-800 p-3';

                row.innerHTML = `
                    <div class="flex gap-3">

                        <div class="w-12 h-12 rounded-xl bg-slate-100 dark:bg-slate-800 overflow-hidden shrink-0">

                            ${
                                product.foto
                                ? `
                                <img
                                src="../../../../upload-foto/foto-produk/${escapeHtml(product.foto)}"
                                class="w-full h-full object-cover"
                                onerror="this.style.display='none'">
                                `
                                :
                                `
                                <div class="w-full h-full flex items-center justify-center text-slate-400">
                                    <i class="fa-solid fa-utensils"></i>
                                </div>
                                `
                            }

                        </div>

                        <div class="min-w-0 flex-1">

                            <div class="text-xs font-black text-slate-800 dark:text-white truncate">
                                ${escapeHtml(product.nama)}
                            </div>

                            <div class="text-[10px] text-slate-400 mt-1">
                                ${rupiah(product.harga)}
                            </div>

                            <div class="text-[9px] text-slate-400 mt-1">
                                ${escapeHtml(stockText)}
                            </div>

                        </div>

                        <button
                        type="button"
                        onclick="removeItem(${index})"
                        class="w-8 h-8 rounded-lg text-slate-400 hover:text-rose-500">
                            <i class="fa-solid fa-trash text-xs"></i>
                        </button>

                    </div>

                    <div class="flex items-center justify-between gap-2 mt-3">

                        <div class="flex items-center rounded-xl bg-slate-100 dark:bg-slate-800 overflow-hidden">

                            <button
                            type="button"
                            onclick="changeQty(${index},-1)"
                            class="w-9 h-9 text-slate-500 font-black">
                                −
                            </button>

                            <span class="w-8 text-center text-xs font-black text-slate-800 dark:text-white">
                                ${item.jumlah}
                            </span>

                            <button
                            type="button"
                            onclick="changeQty(${index},1)"
                            class="w-9 h-9 text-indigo-600 font-black">
                                +
                            </button>

                        </div>

                        <div class="text-right">
                            ${
                                dk && Number(dk.diskon) > 0
                                ? `<div class="text-[11px] text-slate-400 line-through">${rupiah(subtotal)}</div>
                                   <div class="text-sm font-black text-emerald-600">${rupiah(subtotal - Number(dk.diskon))}</div>
                                   <div class="text-[10px] font-bold text-emerald-600">Diskon −${rupiah(Number(dk.diskon))}</div>`
                                : `<div class="text-sm font-black text-slate-900 dark:text-white">${rupiah(subtotal)}</div>`
                            }
                        </div>

                    </div>

                    <button
                    type="button"
                    onclick="openNote(${index})"
                    class="mt-3 w-full text-left rounded-xl border ${
                        item.catatan_item
                        ? 'border-indigo-300 bg-indigo-50 dark:bg-indigo-950/30'
                        : 'border-slate-200 dark:border-slate-700'
                    } px-3 py-2">

                        <div class="flex items-center gap-2">

                            <i class="fa-solid fa-note-sticky text-[11px] text-indigo-500"></i>

                            <span class="text-[10px] font-bold ${
                                item.catatan_item
                                ? 'text-indigo-700 dark:text-indigo-300'
                                : 'text-slate-400'
                            }">

                                ${
                                    item.catatan_item
                                    ? escapeHtml(item.catatan_item)
                                    : 'Tambah catatan item'
                                }

                            </span>

                        </div>

                    </button>
                `;

                container.appendChild(row);
            }
        );
    }

    const total = cartTotal();
    const count = cartCount();

    // Ringkasan diskon di atas Total: nama promo yang dipakai dan jumlah potongannya.
    const infoDiskon = document.getElementById('cartDiskonInfo');

    if(infoDiskon){
        const potong = cartDiskonTotal();

        if(potong > 0){
            infoDiskon.classList.remove('hidden');
            infoDiskon.innerHTML =
                '<div class="flex justify-between text-emerald-600 font-bold"><span>Diskon</span><span>−' +
                rupiah(potong) + '</span></div>' +
                '<div class="text-[11px] text-slate-500 dark:text-slate-400">' +
                (cartDiskon.terpakai || []).map(
                    (t)=> escapeHtml(t.nama || 'Promo')
                ).join(' · ') + '</div>';
        }else{
            infoDiskon.classList.add('hidden');
            infoDiskon.textContent = '';
        }
    }

    jadwalkanDiskon();

    document.getElementById(
        'cartTotal'
    ).textContent = rupiah(total);

    document.getElementById(
        'mobileTotal'
    ).textContent = rupiah(total);

    document.getElementById(
        'mobileCount'
    ).textContent = count + ' item';

    document.getElementById(
        'desktopCount'
    ).textContent = count + ' item';

    if(typeof kasirSetelahRender === 'function'){
        kasirSetelahRender();
    }
}

function openNote(index){

    selectedNoteIndex = index;

    const item = cart[index];

    if(!item){
        return;
    }

    const product =
        getProduct(item.produk_id);

    if(!product){
        return;
    }

    if(window.KasirPesanan && KasirPesanan.batasMin(item.produk_id) > 0){
        alert('Pesanan sedang diproses: catatan produk ini tidak bisa diubah. Tambahkan produk baru bila ada permintaan lain.');
        return;
    }

    document.getElementById(
        'noteProductName'
    ).textContent = product.nama;

    document.getElementById(
        'noteInput'
    ).value = item.catatan_item || '';

    showModal(
        'modalNote',
        'modalNoteBox'
    );

    setTimeout(
        ()=>{
            document.getElementById(
                'noteInput'
            ).focus();
        },
        100
    );
}

function saveNote(){

    if(
        selectedNoteIndex < 0 ||
        !cart[selectedNoteIndex]
    ){
        return;
    }

    cart[
        selectedNoteIndex
    ].catatan_item =
        document.getElementById(
            'noteInput'
        ).value
        .trim()
        .slice(0,500);

    closeNote();
    renderCart();
}

function closeNote(){
    hideModal(
        'modalNote',
        'modalNoteBox'
    );

    selectedNoteIndex = -1;
}

function openPayment(){

    if(!cart.length){
        return;
    }

    // Pastikan potongan sudah dihitung untuk isi keranjang sekarang, supaya Total dan kembalian sama dengan server.
    if(!diskonCocok()){
        clearTimeout(diskonTimer);
        segarkanDiskon().then(openPaymentInti, openPaymentInti);
        return;
    }

    openPaymentInti();
}

function openPaymentInti(){

    if(!cart.length){
        return;
    }

    if(window.KasirPesanan){
        KasirPesanan.siapkanBayar();
    }

    document.getElementById(
        'paymentTotal'
    ).textContent = rupiah(cartTotal());

    document.getElementById(
        'formNamaPelanggan'
    ).value =
        document.getElementById(
            'namaPelanggan'
        ).value || 'Pelanggan Umum';

    document.getElementById(
        'formNomorTelepon'
    ).value =
        document.getElementById(
            'nomorTelepon'
        ).value || '';

    buildFormItems();

    selectPayment(
        selectedPaymentId
    );

    showModal(
        'modalPayment',
        'modalPaymentBox'
    );
}

function closePayment(){
    hideModal(
        'modalPayment',
        'modalPaymentBox'
    );
}

function selectPayment(id){

    selectedPaymentId =
        Number(id);

    document.getElementById(
        'formAkunPembayaran'
    ).value =
        selectedPaymentId;

    document.querySelectorAll(
        '.payment-method'
    ).forEach(
        btn=>{

            const active =
                Number(btn.dataset.id) ===
                selectedPaymentId;

            if(active){

                btn.classList.remove(
                    'border-slate-200',
                    'dark:border-slate-700',
                    'bg-white',
                    'dark:bg-slate-800'
                );

                btn.classList.add(
                    'border-indigo-500',
                    'bg-indigo-50',
                    'dark:bg-indigo-950/30'
                );

            }else{

                btn.classList.remove(
                    'border-indigo-500',
                    'bg-indigo-50',
                    'dark:bg-indigo-950/30'
                );

                btn.classList.add(
                    'border-slate-200',
                    'dark:border-slate-700',
                    'bg-white',
                    'dark:bg-slate-800'
                );
            }
        }
    );

    const selected =
        document.querySelector(
            `.payment-method[data-id="${selectedPaymentId}"]`
        );

    const type =
        selected
        ? selected.dataset.type
        : '';

    document.getElementById(
        'cashBox'
    ).classList.toggle(
        'hidden',
        type !== 'tunai'
    );

    showQris(selected);

    if(type !== 'tunai'){

        document.getElementById(
            'jumlahBayar'
        ).value =
            cartTotal();

        document.getElementById(
            'formJumlahBayar'
        ).value =
            cartTotal();

    }else{

        updateChange();
    }

    if(window.KasirPesanan){
        KasirPesanan.terapkanMode();
    }
}

function showQris(selected){

    const box =
        document.getElementById(
            'qrisBox'
        );

    if(!box){
        return;
    }

    const file =
        selected
        ? (selected.dataset.qris || '')
        : '';

    if(!file){

        box.classList.add('hidden');

        return;
    }

    const url =
        QRIS_BASE +
        encodeURIComponent(file);

    document.getElementById(
        'qrisImg'
    ).src = url;

    document.getElementById(
        'qrisZoomImg'
    ).src = url;

    document.getElementById(
        'qrisNama'
    ).textContent =
        selected.dataset.nama || '';

    document.getElementById(
        'qrisPemilik'
    ).textContent =
        selected.dataset.pemilik
        ? 'a.n. ' + selected.dataset.pemilik
        : '';

    box.classList.remove('hidden');
}

function openQrisZoom(){

    document.getElementById(
        'qrisZoom'
    ).classList.remove('hidden');
}

function closeQrisZoom(){

    document.getElementById(
        'qrisZoom'
    ).classList.add('hidden');
}

function setCash(value){

    const total =
        cartTotal();

    if(value === 'exact'){

        document.getElementById(
            'jumlahBayar'
        ).value = total;

    }else{

        document.getElementById(
            'jumlahBayar'
        ).value = value;
    }

    updateChange();
}

function updateChange(){

    const input =
        document.getElementById(
            'jumlahBayar'
        );

    const bayar =
        Number(input.value || 0);

    const total =
        cartTotal();

    const change =
        Math.max(
            0,
            bayar - total
        );

    document.getElementById(
        'changeAmount'
    ).textContent =
        rupiah(change);

    document.getElementById(
        'formJumlahBayar'
    ).value =
        bayar;
}

function buildFormItems(){

    const container =
        document.getElementById(
            'formItems'
        );

    container.innerHTML = '';

    cart.forEach(
        (item,index)=>{

            addHidden(
                container,
                `items[${index}][produk_id]`,
                item.produk_id
            );

            addHidden(
                container,
                `items[${index}][jumlah]`,
                item.jumlah
            );

            addHidden(
                container,
                `items[${index}][catatan_item]`,
                item.catatan_item
            );
        }
    );
}

function addHidden(
    container,
    name,
    value
){
    const input =
        document.createElement(
            'input'
        );

    input.type = 'hidden';
    input.name = name;
    input.value =
        value ?? '';

    container.appendChild(input);
}

function showModal(
    id,
    boxId
){

    const modal =
        document.getElementById(id);

    const box =
        document.getElementById(boxId);

    modal.classList.remove(
        'hidden'
    );

    requestAnimationFrame(
        ()=>{
            modal.classList.remove(
                'opacity-0',
                'pointer-events-none'
            );

            box.classList.remove(
                'scale-95'
            );

            box.classList.add(
                'scale-100'
            );
        }
    );

    document.body.classList.add(
        'kasir-lock'
    );
}

function hideModal(
    id,
    boxId
){

    const modal =
        document.getElementById(id);

    const box =
        document.getElementById(boxId);

    box.classList.remove(
        'scale-100'
    );

    box.classList.add(
        'scale-95'
    );

    modal.classList.add(
        'opacity-0',
        'pointer-events-none'
    );

    setTimeout(
        ()=>{
            modal.classList.add(
                'hidden'
            );

            if(
                !document.querySelector(
                    '#modalNote:not(.hidden),' +
                    '#modalPayment:not(.hidden),' +
                    '#modalInfo:not(.hidden),' +
                    '#modalPesanan:not(.hidden)'
                )
            ){
                document.body.classList.remove(
                    'kasir-lock'
                );
            }
        },
        200
    );
}

function bukaModalInfoKasir(){
    showModal(
        'modalInfo',
        'modalInfoBox'
    );
}

function closeInfo(){
    hideModal(
        'modalInfo',
        'modalInfoBox'
    );
}

function toggleCart(){

    cartOpen =
        !cartOpen;

    document.getElementById(
        'cartPanel'
    ).classList.toggle(
        'open',
        cartOpen
    );

    document.getElementById(
        'cartArrow'
    ).classList.toggle(
        'rotate-180',
        cartOpen
    );

    document.body.classList.toggle(
        'kasir-lock',
        cartOpen
    );
}

function openCart(){

    cartOpen = true;

    document.getElementById(
        'cartPanel'
    ).classList.add(
        'open'
    );

    document.getElementById(
        'cartArrow'
    ).classList.add(
        'rotate-180'
    );
}

function escapeHtml(value){

    return String(value ?? '')
        .replace(
            /&/g,
            '&amp;'
        )
        .replace(
            /</g,
            '&lt;'
        )
        .replace(
            />/g,
            '&gt;'
        )
        .replace(
            /"/g,
            '&quot;'
        )
        .replace(
            /'/g,
            '&#039;'
        );
}

function filterProducts(){

    const query =
        document.getElementById(
            'kasirSearch'
        ).value
        .trim()
        .toLowerCase();

    const active =
        document.querySelector(
            '.category-btn.active'
        )?.dataset.category || '';

    let visible = 0;

    document.querySelectorAll(
        '.kasir-product-card'
    ).forEach(
        card=>{

            const name =
                card.dataset.nama || '';

            const category =
                card.dataset.kategori || '';

            const matchSearch =
                !query ||
                name.includes(query);

            const matchCategory =
                !active ||
                category === active;

            const show =
                matchSearch &&
                matchCategory;

            card.classList.toggle(
                'hidden',
                !show
            );

            if(show){
                visible++;
            }
        }
    );

    document.getElementById(
        'produkEmpty'
    ).classList.toggle(
        'hidden',
        visible !== 0
    );

    document.getElementById(
        'clearKasirSearch'
    ).classList.toggle(
        'hidden',
        !query
    );
}

function clearKasirSearch(){

    document.getElementById(
        'kasirSearch'
    ).value = '';

    filterProducts();

    document.getElementById(
        'kasirSearch'
    ).focus();
}

document.getElementById(
    'kasirSearch'
).addEventListener(
    'input',
    filterProducts
);

document.querySelectorAll(
    '.category-btn'
).forEach(
    btn=>{

        btn.addEventListener(
            'click',
            ()=>{

                document.querySelectorAll(
                    '.category-btn'
                ).forEach(
                    x=>{

                        x.classList.remove(
                            'active',
                            'bg-indigo-600',
                            'text-white'
                        );

                        x.classList.add(
                            'bg-slate-100',
                            'dark:bg-slate-800',
                            'text-slate-600',
                            'dark:text-slate-300'
                        );
                    }
                );

                btn.classList.add(
                    'active',
                    'bg-indigo-600',
                    'text-white'
                );

                btn.classList.remove(
                    'bg-slate-100',
                    'dark:bg-slate-800',
                    'text-slate-600',
                    'dark:text-slate-300'
                );

                filterProducts();
            }
        );
    }
);

document.getElementById(
    'jumlahBayar'
).addEventListener(
    'input',
    updateChange
);

/* submit pembayaran: kasir.js (fetch ke process/transaksi/kasir_process.php) */

[
    'modalNote',
    'modalPayment',
    'modalInfo'
].forEach(
    id=>{

        document.getElementById(
            id
        ).addEventListener(
            'click',
            function(e){

                if(e.target !== this){
                    return;
                }

                if(id === 'modalNote'){
                    closeNote();
                }

                if(id === 'modalPayment'){
                    closePayment();
                }

                if(id === 'modalInfo'){
                    closeInfo();
                }
            }
        );
    }
);

document.addEventListener(
    'keydown',
    e=>{

        if(e.key !== 'Escape'){
            return;
        }

        closeNote();
        closePayment();
        closeInfo();

        if(window.KasirPesanan){
            KasirPesanan.tutupDaftar();
        }
    }
);

window.addEventListener(
    'resize',
    ()=>{

        if(window.innerWidth >= 1024){

            cartOpen = false;

            document.getElementById(
                'cartPanel'
            ).classList.remove(
                'open'
            );

            document.getElementById(
                'cartArrow'
            ).classList.remove(
                'rotate-180'
            );

            document.body.classList.remove(
                'kasir-lock'
            );
        }
    }
);

function printLast(){

    if(!lastTransaction){
        return;
    }

    if(!RinfisStruk.cetak(lastTransaction)){
        alert(
            'Popup cetak diblokir browser. Silakan izinkan popup untuk halaman kasir.'
        );
    }
}

function closeSuccess(){

    const modal =
        document.getElementById(
            'modalSuccess'
        );

    if(!modal){
        return;
    }

    modal.classList.add(
        'opacity-0',
        'pointer-events-none'
    );

    setTimeout(
        ()=>{
            modal.classList.add(
                'hidden'
            );
        },
        200
    );
}

renderCart();
</script>

<div id="modalPesanan" class="fixed inset-0 z-[100] hidden opacity-0 pointer-events-none bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5 transition-opacity">

<div id="modalPesananBox" class="w-full max-w-lg bg-white dark:bg-slate-900 rounded-3xl shadow-2xl p-5 scale-95 transition-transform max-h-[90vh] flex flex-col">

<div class="flex items-center justify-between mb-4 shrink-0">

<div>
<div class="text-lg font-black text-slate-900 dark:text-white">Pesanan Pelanggan</div>
<div class="text-xs text-slate-400 mt-1">Pesanan QR Order dan bayar-nanti yang belum dibayar. Ketuk untuk memuat ke kasir.</div>
</div>

<button type="button" id="tutupPesanan" class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 shrink-0">
<i class="fa-solid fa-xmark"></i>
</button>

</div>

<div class="flex-1 min-h-0 overflow-y-auto space-y-2">

<div id="daftarPesananPelanggan" class="space-y-2"></div>

<div id="pesananKosong" class="hidden py-14 text-center">
<div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center">
<i class="fa-solid fa-bell-concierge"></i>
</div>
<div class="mt-4 text-sm font-bold text-slate-700 dark:text-slate-200">Tidak ada pesanan menunggu pembayaran</div>
<div class="text-xs text-slate-400 mt-1">Pesanan baru muncul di sini otomatis.</div>
</div>

</div>

</div>
</div>

<!-- Daftar "Lunas, Menunggu Dipanggil" (09-11-2026): pesanan KASIR yang sudah dibayar dan belum dinilai / ditutup -->
<div id="modalRating" class="fixed inset-0 z-[100] hidden opacity-0 pointer-events-none bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5 transition-opacity">

<div id="modalRatingBox" class="w-full max-w-lg bg-white dark:bg-slate-900 rounded-3xl shadow-2xl p-5 scale-95 transition-transform max-h-[90vh] flex flex-col">

<div class="flex items-start justify-between gap-3 mb-4 shrink-0">

<div class="min-w-0">
<div class="text-lg font-black text-slate-900 dark:text-white">Lunas, Menunggu Dipanggil</div>
<div class="text-xs text-slate-400 mt-1 leading-relaxed">Pesanan kasir yang sudah dibayar. Saat selesai, panggil pelanggan lalu catat rating-nya. Tidak mau menilai? Pilih "Tidak ada rating".</div>
</div>

<button type="button" id="tutupRating" aria-label="Tutup" class="w-10 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 hover:text-slate-800 shrink-0">
<i class="fa-solid fa-xmark"></i>
</button>

</div>

<div class="flex-1 min-h-0 overflow-y-auto space-y-2">

<div id="daftarRating" class="space-y-2"></div>

<div id="ratingKosong" class="hidden py-14 text-center">
<div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center">
<i class="fa-solid fa-bullhorn"></i>
</div>
<div class="mt-4 text-sm font-bold text-slate-700 dark:text-slate-200">Tidak ada pesanan yang menunggu dipanggil</div>
<div class="text-xs text-slate-400 mt-1">Pesanan kasir yang sudah lunas muncul di sini sampai dinilai atau ditutup.</div>
</div>

</div>

</div>
</div>

<div id="modalSuccess" class="fixed inset-0 z-[110] hidden opacity-0 pointer-events-none bg-slate-950/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-5 transition-opacity">

<div class="w-full max-w-md max-h-[92vh] overflow-y-auto bg-white dark:bg-slate-900 rounded-3xl shadow-2xl p-6 text-center">

<div class="w-16 h-16 mx-auto rounded-2xl bg-emerald-100 dark:bg-emerald-950/40 text-emerald-600 flex items-center justify-center">

<i id="successIcon" class="fa-solid fa-check text-2xl"></i>

</div>

<div id="successTitle" class="text-xl font-black text-slate-900 dark:text-white mt-4">
Pembayaran Berhasil
</div>

<div id="successInvoice" class="text-sm text-slate-500 mt-2"></div>

<div id="successQueue" class="text-3xl font-black text-indigo-600 mt-3"></div>

<!-- Petunjuk rating: kapan penilaian bisa diberikan untuk pesanan yang baru dibayar ini -->
<p id="successHint" class="hidden mt-3 text-[11px] leading-relaxed text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 rounded-xl px-3 py-2 text-left"></p>

<!-- Penilaian pelanggan (09-11-2026): dicatat kasir ke tabel feedback_pelanggan_usaha lewat kasir_process.php (aksi feedback) -->
<!-- Struk digital (07-12-2026): QR untuk pesanan KASIR yang sudah dibayar. Pelanggan memindai, lalu memilih unduh atau tidak
     (halaman-publik/struk.php). Diisi dan ditampilkan oleh tampilQrStruk() di kasir.js. -->
<div id="successQr" class="hidden mt-5 pt-5 border-t border-slate-100 dark:border-slate-800">
<div class="text-sm font-black text-slate-900 dark:text-white">Struk Digital</div>
<p class="text-[11px] text-slate-400 mt-0.5">Minta pelanggan memindai QR ini untuk melihat struk, lalu memilih mengunduh atau tidak.</p>
<div class="mt-3 inline-block p-3 bg-white rounded-2xl border border-slate-200 dark:border-slate-700">
<div id="successQrWadah" class="w-[180px] sm:w-[200px] mx-auto"></div>
</div>
<a id="successQrTautan" href="#" target="_blank" rel="noopener" class="block text-[11px] font-bold text-indigo-600 dark:text-indigo-400 mt-2">Buka tautan struk</a>
</div>

<div id="fbKasir" class="hidden mt-5 pt-5 border-t border-slate-100 dark:border-slate-800 text-left">

<div id="fbForm">

<div class="flex items-center justify-between gap-2">
<div class="text-sm font-black text-slate-900 dark:text-white">Penilaian Pelanggan</div>
<span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Opsional</span>
</div>

<p class="text-[11px] text-slate-400 mt-0.5">Tanyakan kepuasan pelanggan, lalu catat bintang dan komentarnya.</p>

<div id="fbBintang" role="radiogroup" aria-label="Jumlah bintang" class="flex items-center justify-center gap-1 mt-3">
<button type="button" data-bintang="1" role="radio" aria-checked="false" aria-label="1 bintang" class="fb-bintang w-11 h-11 rounded-xl text-2xl text-slate-300 dark:text-slate-600 hover:scale-110 active:scale-95 transition">
<i class="fa-solid fa-star"></i>
</button>
<button type="button" data-bintang="2" role="radio" aria-checked="false" aria-label="2 bintang" class="fb-bintang w-11 h-11 rounded-xl text-2xl text-slate-300 dark:text-slate-600 hover:scale-110 active:scale-95 transition">
<i class="fa-solid fa-star"></i>
</button>
<button type="button" data-bintang="3" role="radio" aria-checked="false" aria-label="3 bintang" class="fb-bintang w-11 h-11 rounded-xl text-2xl text-slate-300 dark:text-slate-600 hover:scale-110 active:scale-95 transition">
<i class="fa-solid fa-star"></i>
</button>
<button type="button" data-bintang="4" role="radio" aria-checked="false" aria-label="4 bintang" class="fb-bintang w-11 h-11 rounded-xl text-2xl text-slate-300 dark:text-slate-600 hover:scale-110 active:scale-95 transition">
<i class="fa-solid fa-star"></i>
</button>
<button type="button" data-bintang="5" role="radio" aria-checked="false" aria-label="5 bintang" class="fb-bintang w-11 h-11 rounded-xl text-2xl text-slate-300 dark:text-slate-600 hover:scale-110 active:scale-95 transition">
<i class="fa-solid fa-star"></i>
</button>
</div>

<div id="fbLabel" aria-live="polite" class="text-center text-xs font-bold text-slate-400 mt-1 h-4">Pilih bintang</div>

<textarea
id="fbKomentar"
rows="2"
maxlength="1000"
placeholder="Komentar pelanggan (opsional)"
class="mt-3 w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2.5 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-amber-400 resize-none"></textarea>

<div class="flex justify-end mt-1">
<span id="fbHitung" class="text-[10px] text-slate-400">0/1000</span>
</div>

<button
type="button"
id="fbKirim"
disabled
class="mt-2 w-full h-11 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-black text-sm disabled:opacity-40 disabled:cursor-not-allowed transition">
Kirim Penilaian
</button>

<button
type="button"
id="fbLewati"
class="mt-2 w-full h-10 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800 font-bold text-xs transition">
Tidak ada rating
</button>

</div>

<div id="fbTerima" class="hidden text-center py-1">

<div class="w-11 h-11 mx-auto rounded-2xl bg-amber-100 dark:bg-amber-950/40 text-amber-500 flex items-center justify-center">
<i class="fa-solid fa-heart"></i>
</div>

<div id="fbTerimaJudul" class="text-sm font-black text-slate-900 dark:text-white mt-2">Penilaian tersimpan</div>
<div id="fbTerimaBintang" class="text-xs text-slate-500 mt-1"></div>

</div>

</div>

<div class="grid grid-cols-2 gap-2 mt-5">

<button
id="btnCetakStruk"
type="button"
onclick="printLast()"
class="h-11 rounded-xl bg-slate-100 dark:bg-slate-800 font-bold text-sm">
Cetak Struk
</button>

<button
type="button"
onclick="closeSuccess()"
class="h-11 rounded-xl bg-indigo-600 text-white font-black text-sm col-span-2 sm:col-span-1">
Selesai
</button>

</div>

</div>
</div>

<script>
window.KASIR_CFG = {
    tokoId: <?=(int)$active_toko_id?>,
    csrf: <?=json_encode($csrf)?>,
    endpoint: <?=json_encode($base_proyek . '/process/transaksi/kasir_process.php')?>,
    strukPublik: <?=json_encode($base_proyek . '/pages/halaman-publik/struk.php')?>,
    hitungan: <?=json_encode($hitungan_awal)?>,
    interval: 5000
};
</script>
<script src="<?=kasir_h($base_proyek)?>/assets/js/umum/struk.js?v=<?=(int)(@filemtime(__DIR__ . '/../../../../assets/js/umum/struk.js') ?: 1)?>"></script>
<script src="<?=kasir_h($base_proyek)?>/assets/js/umum/qrcode-rinfis.js?v=<?=(int)(@filemtime(__DIR__ . '/../../../../assets/js/umum/qrcode-rinfis.js') ?: 1)?>"></script>
<script src="<?=kasir_h($base_proyek)?>/assets/js/halaman-owner/kasir.js?v=<?=(int)(@filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/kasir.js') ?: 1)?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
?>