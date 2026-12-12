<?php
// pages/halaman-publik/struk.php
//
// Halaman PUBLIK (tanpa login) untuk struk pesanan KASIR yang sudah dibayar. Dibuka pelanggan dengan memindai QR yang tampil
// di layar kasir setelah pembayaran: struk.php?kode=<32 heksa>. Data diambil dari process/halaman-publik/pesan_process.php
// (aksi=struk_kasir), hanya untuk pesanan sumber 'kasir'. Pelanggan memilih mengunduh struk (PNG) atau tidak.
// Halaman ini hanya membaca; tidak mengubah data apa pun.

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Robots-Tag: noindex, nofollow');

function struk_h($nilai): string
{
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

/* URL dasar proyek, dihitung dari URL halaman ini (sama dengan pesan_makanan.php) */
$skrip_url = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$pos_publik = strpos($skrip_url, '/pages/halaman-publik/');
$base_proyek = $pos_publik !== false ? substr($skrip_url, 0, $pos_publik) : '';

// Kode hanya diteruskan bila bentuknya benar; pemeriksaan sebenarnya tetap di server.
$kode = (string)($_GET['kode'] ?? '');
$kode = preg_match('/^[a-f0-9]{32}$/', $kode) ? $kode : '';

$versi_js = (int)(@filemtime(__DIR__ . '/../../assets/js/halaman-publik/struk_kasir.js') ?: 1);
$versi_struk = (int)(@filemtime(__DIR__ . '/../../assets/js/umum/struk.js') ?: 1);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script>
        try { if (localStorage.getItem('rinfis_theme') === 'dark') document.documentElement.classList.add('dark'); } catch (e) {}
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Struk Pembayaran</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { darkMode: 'class' }</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= struk_h($base_proyek) ?>/assets/css/mobile.css?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/css/mobile.css') ?: 1) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .struk-kanvas { display: block; width: 100%; max-width: 360px; height: auto; margin: 0 auto; border-radius: 14px; background: #fff; box-shadow: 0 1px 3px rgba(15, 23, 42, .12); }
        /* Keadaan tampil/sembunyi tidak bergantung pada Tailwind (CDN): tetap berfungsi bila CDN gagal dimuat. */
        .hidden { display: none !important; }
    </style>
</head>
<body class="min-h-full bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-100 antialiased">

<main class="mx-auto w-full max-w-md px-4 py-6 sm:py-10">

    <header class="text-center mb-5">
        <div class="w-12 h-12 mx-auto rounded-2xl bg-emerald-100 dark:bg-emerald-950/40 text-emerald-600 flex items-center justify-center">
            <i class="fa-solid fa-receipt"></i>
        </div>
        <h1 id="judulToko" class="text-lg font-black text-slate-900 dark:text-white mt-3">Struk Pembayaran</h1>
        <p id="subJudul" class="text-xs text-slate-500 mt-1">Memuat struk...</p>
    </header>

    <!-- Keadaan galat (kode salah, struk belum ada, atau gangguan jaringan) -->
    <section id="galat" class="hidden rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 text-center">
        <i class="fa-solid fa-circle-exclamation text-2xl text-amber-500"></i>
        <p id="galatPesan" class="text-sm text-slate-600 dark:text-slate-300 mt-3 leading-relaxed"></p>
    </section>

    <!-- Keadaan normal: pratinjau struk dan pilihan unduh -->
    <section id="isi" class="hidden">

        <div id="pratinjau" class="rounded-2xl bg-slate-100 dark:bg-slate-900 p-3 sm:p-4 overflow-hidden"></div>

        <div id="pilihan" class="mt-5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4">
            <p class="text-sm font-bold text-slate-900 dark:text-white">Mau unduh struk ini?</p>
            <p class="text-xs text-slate-500 mt-1">Struk berupa gambar PNG. Anda juga bisa melewatinya.</p>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mt-4">
                <button type="button" id="btnUnduh"
                        class="h-12 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm transition active:scale-[.99]">
                    <i class="fa-solid fa-download mr-1.5"></i> Unduh struk
                </button>
                <button type="button" id="btnLewati"
                        class="h-12 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-bold text-sm transition hover:bg-slate-50 dark:hover:bg-slate-800">
                    Tidak, terima kasih
                </button>
            </div>
        </div>

        <!-- Hasil pilihan: tampil setelah tombol ditekan -->
        <div id="hasilPilihan" class="hidden mt-5 rounded-2xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 p-4 text-center">
            <i id="hasilIkon" class="fa-solid fa-circle-check text-2xl text-emerald-600"></i>
            <p id="hasilPesan" class="text-sm font-semibold text-emerald-800 dark:text-emerald-200 mt-2"></p>
        </div>

    </section>

    <p class="text-center text-[11px] text-slate-400 mt-6">Struk ini dibuat oleh sistem kasir Rinfis.</p>

</main>

<script>
    window.STRUK_CFG = {
        kode: <?= json_encode($kode) ?>,
        endpoint: <?= json_encode($base_proyek . '/process/halaman-publik/pesan_process.php') ?>
    };
</script>
<script src="<?= struk_h($base_proyek) ?>/assets/js/umum/struk.js?v=<?= $versi_struk ?>"></script>
<script src="<?= struk_h($base_proyek) ?>/assets/js/halaman-publik/struk_kasir.js?v=<?= $versi_js ?>"></script>
</body>
</html>
