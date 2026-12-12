<?php
// include/halaman-admin/header.php
//
// Kerangka area admin (pages/halaman-admin/): gerbang login + peran, sidebar, bilah atas, tombol uji
// "jadi owner Enterprise", dan banner migrasi. Terpisah dari header halaman owner (include/halaman-owner/).
//
// Halaman yang memuatnya mengisi dulu:
//   $halaman_admin = 'dashboard_admin.php' | 'dtpengguna.php' | 'tagihan_admin.php' | 'mutasi_kas_admin.php' | 'feedback_admin.php' | 'pengumuman_admin.php';   // menu aktif
//   $judul_admin   = 'Dashboard Admin';                          // <title>
// lalu membuka <main> sendiri dan menutup dengan include/halaman-admin/footer.php.
//
// Variabel untuk halaman: $pdo, $user_data (profilAkses), $base_proyek, $csrf_akses, $skema_pesan (null = migrasi siap).
if (session_status() === PHP_SESSION_NONE) session_start();

$skrip_url   = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$pos_admin   = strpos($skrip_url, '/pages/halaman-admin/');
$base_proyek = $pos_admin !== false ? substr($skrip_url, 0, $pos_admin) : '';
$base_admin  = $base_proyek . '/pages/halaman-admin';

$root_path = dirname(__DIR__, 2);
require_once $root_path . '/config/koneksi.php';
require_once $root_path . '/app/autoload.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . $base_proyek . '/pages/halaman-autentifikasi/login.php');
    exit;
}

// Peran dibaca dari database (bukan sesi): admin yang baru saja menguji sebagai owner tidak boleh masuk lewat sesi lama.
$user_data = (new \App\Repositories\Autentifikasi\UserRepository($pdo))->profilAkses((int)$_SESSION['user_id']);

if (!$user_data || $user_data['status_akun'] === 'nonaktif') {
    session_destroy();
    header('Location: ' . $base_proyek . '/pages/halaman-autentifikasi/login.php');
    exit;
}

if ($user_data['role'] !== 'super_admin') {
    // Bukan admin: kembalikan ke halaman utamanya sendiri.
    $tujuan = (new \App\Services\Akses\HalamanService($pdo, $root_path))->beranda($user_data);
    header('Location: ' . $base_proyek . '/pages/' . ($tujuan ?? 'halaman-autentifikasi/login.php'));
    exit;
}

$csrf_akses = \App\Http\Sesi::tokenAkses();
$skema_pesan = (new \App\Services\Akses\SkemaAksesService($pdo))->pesanKurang();
$admin_perlu_pin = ($skema_pesan === null && !$user_data['punya_pin']);

$words = preg_split('/\s+/', trim($user_data['nama']));
$initials = strtoupper(substr($words[0] ?? 'A', 0, 1));
if (count($words) > 1) $initials .= strtoupper(substr(end($words), 0, 1));

$halaman_admin = $halaman_admin ?? '';
$judul_admin = $judul_admin ?? 'Admin';

// Menu admin. Menu 'Verifikasi Kas' (verifikasi.php, untuk tabel pembayaran_paket) dibuang 30-11-2026: tabelnya dilepas,
// pembayaran paket kini dicatat sebagai piutang di Tagihan Admin.
$menu_admin = array_values(array_filter([
    ['file' => 'dashboard_admin.php', 'label' => 'Dashboard Admin', 'ikon' => 'fa-chart-line'],
    ['file' => 'dtpengguna.php',      'label' => 'Data Pengguna',   'ikon' => 'fa-users'],
    ['file' => 'tagihan_admin.php',   'label' => 'Tagihan Admin',   'ikon' => 'fa-file-invoice-dollar'],
    ['file' => 'mutasi_kas_admin.php', 'label' => 'Mutasi Kas Admin', 'ikon' => 'fa-money-bill-transfer'],
    ['file' => 'feedback_admin.php',  'label' => 'Feedback Website', 'ikon' => 'fa-comments'],
    ['file' => 'pengumuman_admin.php', 'label' => 'Kirim Pengumuman', 'ikon' => 'fa-bullhorn'],
], static fn (array $m): bool => is_file(__DIR__ . '/../../pages/halaman-admin/' . $m['file'])));
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-gray-50 dark:bg-gray-900" data-halaman="admin">
<head>
    <script>
        if (localStorage.getItem('rinfis_theme') === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($judul_admin) ?> - Rinfis Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#f5f3ff',
                            100: '#ede9fe',
                            500: '#8b5cf6',
                            600: '#7c3aed',
                            700: '#6d28d9',
                        }
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Perbaikan HP bersama (input 16px agar tidak diperbesar iOS, dvh, area ketuk); lihat assets/css/mobile.css -->
    <link rel="stylesheet" href="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/css/mobile.css?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/css/mobile.css')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="h-full bg-gray-50 dark:bg-gray-900 text-gray-800 dark:text-gray-100 antialiased transition-colors duration-300">

    <div class="flex h-full overflow-hidden">
        <!-- Sidebar Admin -->
        <aside class="hidden md:flex flex-col w-64 shrink-0 bg-white dark:bg-gray-800 border-r border-gray-200/80 dark:border-gray-700/80 shadow-sm">
            <div class="flex items-center space-x-3.5 h-20 px-6 border-b border-gray-100 dark:border-gray-700/60 bg-gradient-to-b from-transparent to-primary-50/20 dark:to-gray-800/40">
                <div class="w-10 h-10 rounded-xl overflow-hidden shadow-md shadow-indigo-200 dark:shadow-none bg-white flex items-center justify-center border border-indigo-100 dark:border-slate-700 flex-shrink-0">
                    <img src="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/img/logo/rinfisunguawal.png" alt="Logo RINFIS" class="w-full h-full object-cover">
                </div>
                <div class="flex flex-col justify-center">
                    <span class="text-xl font-bold tracking-tight text-slate-900 dark:text-white leading-tight">
                        RIN<span class="text-indigo-600 dark:text-indigo-400">FIS</span>
                    </span>
                    <span class="text-[10px] font-semibold text-gray-400 dark:text-gray-400 uppercase tracking-widest leading-none mt-0.5">Admin Panel</span>
                </div>
            </div>

            <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto no-scrollbar">
                <?php foreach ($menu_admin as $m): $aktif = ($m['file'] === $halaman_admin); ?>
                <a href="<?= htmlspecialchars($base_admin . '/' . $m['file'], ENT_QUOTES, 'UTF-8') ?>"
                   class="flex items-center px-4 py-3 text-sm font-medium rounded-xl transition-all <?= $aktif
                        ? 'bg-primary-600 text-white shadow-md shadow-primary-500/20'
                        : 'text-gray-600 dark:text-gray-300 hover:bg-primary-50 dark:hover:bg-gray-700/60 hover:text-primary-600' ?>"
                   <?= $aktif ? 'aria-current="page"' : '' ?>>
                    <i class="fa-solid <?= $m['ikon'] ?> mr-3 text-base"></i> <?= htmlspecialchars($m['label']) ?>
                </a>
                <?php endforeach; ?>
            </nav>

            <div class="p-4 border-t border-gray-100 dark:border-gray-700/60">
                <a href="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/process/autentifikasi/logout.php" class="w-full flex items-center justify-center px-4 py-2.5 text-sm font-medium text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-gray-700/60 rounded-xl transition-all">
                    <i class="fa-solid fa-right-from-bracket mr-2"></i> Keluar Admin
                </a>
            </div>
        </aside>

        <!-- Area utama -->
        <div class="flex flex-col flex-1 min-w-0 h-full overflow-hidden">
            <header class="shrink-0 bg-white/80 dark:bg-gray-800/80 backdrop-blur-md border-b border-gray-200/80 dark:border-gray-700/80 z-10">
                <div class="flex items-center justify-between h-16 sm:h-20 px-4 sm:px-8 gap-3">
                    <div class="flex items-center min-w-0">
                        <span class="text-lg font-semibold md:hidden text-primary-600 truncate">Admin Panel</span>
                        <span class="hidden md:inline text-sm text-gray-500 dark:text-gray-400 truncate">Selamat datang, <strong class="text-gray-800 dark:text-gray-200 font-semibold"><?= htmlspecialchars($user_data['nama']) ?></strong></span>
                    </div>
                    <div class="flex items-center space-x-2 sm:space-x-4 shrink-0">
                        <!-- Uji coba: jadi owner utama berpaket Enterprise (kembali lewat tombol di header halaman owner) -->
                        <button type="button" onclick="bukaModalUji()" class="flex items-center gap-1.5 px-3 py-2 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 text-amber-700 dark:text-amber-300 text-xs sm:text-sm font-bold hover:bg-amber-100 dark:hover:bg-amber-900/50 transition" title="Ubah akun ini menjadi owner utama paket Enterprise untuk menguji tampilan owner">
                            <i class="fa-solid fa-flask"></i>
                            <span class="hidden sm:inline">Uji sebagai Owner</span>
                        </button>
                        <button id="theme-toggle" type="button" onclick="toggleDarkAdmin()" class="p-2.5 text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700/60 rounded-full focus:outline-none transition-colors" aria-label="Ganti tema">
                            <i id="theme-icon" class="fa-solid fa-sun text-lg"></i>
                        </button>
                        <div class="w-9 h-9 rounded-full bg-gradient-to-tr from-primary-600 to-primary-500 text-white flex items-center justify-center font-bold text-xs shadow-sm" title="<?= htmlspecialchars($user_data['email']) ?>"><?= htmlspecialchars($initials) ?></div>
                        <a href="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/process/autentifikasi/logout.php" class="md:hidden p-2 rounded-xl text-gray-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30 transition" title="Keluar"><i class="fa-solid fa-power-off"></i></a>
                    </div>
                </div>

                <!-- Menu untuk layar kecil (sidebar disembunyikan di bawah md) -->
                <nav class="md:hidden flex gap-1 overflow-x-auto no-scrollbar px-4 pb-2">
                    <?php foreach ($menu_admin as $m): $aktif = ($m['file'] === $halaman_admin); ?>
                    <a href="<?= htmlspecialchars($base_admin . '/' . $m['file'], ENT_QUOTES, 'UTF-8') ?>" class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-semibold <?= $aktif ? 'bg-primary-600 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' ?>"><?= htmlspecialchars($m['label']) ?></a>
                    <?php endforeach; ?>
                </nav>
            </header>

            <?php if ($skema_pesan !== null): ?>
            <div class="shrink-0 mx-4 sm:mx-8 mt-4 p-4 rounded-xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm flex items-start gap-3" role="alert">
                <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
                <span><?= htmlspecialchars($skema_pesan) ?></span>
            </div>
            <?php endif; ?>
