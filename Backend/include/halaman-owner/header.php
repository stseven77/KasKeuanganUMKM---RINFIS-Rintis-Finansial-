<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$skrip_url   = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$pos_owner   = strpos($skrip_url, '/pages/halaman-owner/');
$base_proyek = $pos_owner !== false ? substr($skrip_url, 0, $pos_owner) : '';
$base_owner  = $base_proyek . '/pages/halaman-owner';
$base_multi  = $base_owner . '/halaman-multicabang';
$base_toko   = $base_owner . '/halaman-toko';

$root_path = dirname(__DIR__, 2);
require_once $root_path . '/config/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . $base_proyek . '/pages/halaman-autentifikasi/login.php');
    exit;
}

require_once $root_path . '/app/autoload.php';

$user_id = (int)$_SESSION['user_id'];
$user_data = (new \App\Repositories\Autentifikasi\UserRepository($pdo))->profilAkses($user_id);

if (!$user_data || $user_data['status_akun'] === 'nonaktif') {
    session_destroy();
    header('Location: ' . $base_proyek . '/pages/halaman-autentifikasi/login.php');
    exit;
}

$akses = new \App\Services\Akses\HalamanService($pdo, $root_path);

if ($user_data['role'] === 'super_admin') {
    header('Location: ' . $base_proyek . '/pages/' . \App\Services\Akses\HalamanService::PATH_ADMIN);
    exit;
}

$nama_user = $user_data['nama'];
$role_user = $user_data['role'];
$toko_id_user = $user_data['toko_id'];

// PERUSAHAAN (23-11-2026): entitas yang menaungi owner, semua toko, dan semua stafnya. Owner lama yang belum punya
// dibuatkan otomatis (isi '-'). Gagal membaca tidak boleh merusak halaman: perusahaan_id jatuh ke nilai dari profil.
$perusahaan_id = $user_data['perusahaan_id'] ?? null;
$layanan_perusahaan = new \App\Services\Perusahaan\PerusahaanService($pdo);
try {
    $perusahaan_id = $layanan_perusahaan->pastikanUntuk($user_data);
    $user_data['perusahaan_id'] = $perusahaan_id;
} catch (\Throwable $e) {
    error_log('header perusahaan: ' . $e->getMessage());
}

$paket_info = $akses->paketBerlaku($user_data);   // paket OWNER toko ini (staf ikut paket owner)
$paket_user = $paket_info['paket'];
$maks_toko = $paket_info['maks_toko'];
$role_asli_admin = ($user_data['role_asli'] === 'super_admin');   // admin yang sedang menguji sebagai owner
$csrf_akses = \App\Http\Sesi::tokenAkses();

$role_label_map = [
    'super_admin'=>'Super Admin',
    'owner'=>'Owner Utama',
    'owner_cabang'=>'Owner Cabang',
    'penjaga_pusat'=>'Penjaga Pusat',
    'karyawan'=>'Staf Karyawan'
];
$role_label = $role_label_map[$role_user] ?? 'Karyawan';

$words = preg_split('/\s+/', trim($nama_user));
$initials = strtoupper(substr($words[0] ?? 'P',0,1));
if (count($words)>1) $initials .= strtoupper(substr(end($words),0,1));

// Peran yang boleh mengelola akun pembayaran / mutasi kas manual / data toko (penjaga pusat: "edit semua", 23-11-2026).
$role_pemilik = ['owner','owner_cabang','penjaga_pusat'];

$is_multicabang_aktif = ($role_user === 'owner' && $maks_toko > 1);

if ($role_user === 'karyawan' || $role_user === 'owner_cabang') {
    $stmt_toko = $pdo->prepare('SELECT id,nama_toko,tipe,status_operasional,alamat,jam_buka,jam_tutup,telepon FROM toko WHERE id=:toko_id ORDER BY id ASC');
    $stmt_toko->execute([':toko_id'=>$toko_id_user]);
} else {
    // owner utama dan penjaga pusat: semua toko perusahaannya (sebelum 23-11-2026: toko.pengguna_id = id owner)
    $stmt_toko = $pdo->prepare('SELECT id,nama_toko,tipe,status_operasional,alamat,jam_buka,jam_tutup,telepon FROM toko WHERE perusahaan_id=:perusahaan_id ORDER BY tipe ASC,id ASC');
    $stmt_toko->execute([':perusahaan_id'=>(int)$perusahaan_id]);
}
$toko_list = $stmt_toko->fetchAll();

// Penjaga pusat berpindah toko seperti owner tetapi tidak menambah / menghapus cabang: modal pilih toko tanpa tab "Tambah Toko".
$boleh_pilih_toko = in_array($role_user, ['owner', 'penjaga_pusat'], true);
$modal_toko_baca_saja = ($role_user === 'penjaga_pusat');

// Modal "isi data perusahaan" (owner paket Enterprise / Custom yang namanya masih '-'; sekali per login).
$perlu_modal_perusahaan = $layanan_perusahaan->perluModalIsi($user_data, $paket_user);

$boleh_tambah_toko = $is_multicabang_aktif && count($toko_list) < $maks_toko;
$pesan_tambah_toko = $is_multicabang_aktif
    ? 'Batas toko paket ' . $paket_info['label'] . ' (' . $maks_toko . ' toko) sudah tercapai.'
    : 'Fitur tambah cabang hanya tersedia untuk paket Bisnis, Enterprise, atau Custom!';

$request_toko_id = filter_input(INPUT_GET,'toko_id',FILTER_VALIDATE_INT);
$allowed_ids = array_map(fn($t)=>(int)$t['id'],$toko_list);
$active_toko_id = null;
if ($request_toko_id && in_array($request_toko_id,$allowed_ids,true)) {
    $active_toko_id = $request_toko_id;
} elseif (!empty($_SESSION['active_toko_id']) && in_array((int)$_SESSION['active_toko_id'],$allowed_ids,true)) {
    $active_toko_id = (int)$_SESSION['active_toko_id'];
} elseif (!empty($toko_list)) {
    $active_toko_id = (int)$toko_list[0]['id'];
}
if ($active_toko_id !== null) $_SESSION['active_toko_id'] = $active_toko_id;

$active_toko = null;
foreach ($toko_list as $t) if ((int)$t['id']===$active_toko_id) { $active_toko=$t; break; }

$nama_toko_aktif = $active_toko['nama_toko'] ?? 'Toko Utama';
if (($active_toko['tipe'] ?? '') === 'utama') $nama_toko_aktif .= ' (Pusat)';

$current_page = basename($_SERVER['PHP_SELF']);

$halaman_rel = ltrim((string)($pos_owner !== false
    ? substr($skrip_url, $pos_owner + strlen('/pages/halaman-owner/'))
    : $current_page), '/');
$halaman_path = 'halaman-owner/' . $halaman_rel; 

$kunci_halaman = \App\Services\Akses\HalamanService::kunciDariPath($halaman_path);   
$mode_halaman = \App\Services\Akses\HalamanService::modeDariPath($halaman_path);     

$nav_tampil = static function (string $kunci) use ($akses, $user_data): bool {
    $ada_di_daftar = array_key_exists($kunci, \App\Services\Akses\HalamanService::KATALOG)
        || array_key_exists($kunci, \App\Services\Akses\HalamanService::PATH_UMUM);

    return $akses->boleh($user_data, $kunci) && (!$ada_di_daftar || $akses->berkasAda($kunci));
};
$ada_salah_satu = static function (array $daftar) use ($nav_tampil): bool {
    foreach ($daftar as $b) { if ($nav_tampil($b)) return true; }
    return false;
};

$kunci_gerbang = $kunci_halaman ?? $current_page;
$halaman_diizinkan = $akses->boleh($user_data, $kunci_gerbang)
    && ($mode_halaman !== 'multicabang' || in_array($role_user, ['owner', 'penjaga_pusat'], true));

if (!$halaman_diizinkan) {
    $tujuan_utama = $akses->beranda($user_data);

    if ($tujuan_utama !== null && $tujuan_utama !== $halaman_path) {
        header('Location: ' . $base_proyek . '/pages/' . $tujuan_utama);
        exit;
    }

    http_response_code(403);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Akses ditolak</title></head><body style="font-family:sans-serif;text-align:center;padding:3rem 1rem;">'
        . '<h1>Akses ditolak</h1><p>Akun Anda belum punya halaman yang bisa dibuka. Hubungi owner toko Anda.</p>'
        . '<p><a href="' . htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') . '/process/autentifikasi/logout.php">Keluar</a></p></body></html>';
    exit;
}

// Pengecualian setup toko: hanya OWNER (toko_id owner = tanda setup selesai). Penjaga pusat memang tanpa toko_id.
if ($mode_halaman === 'multicabang' && $role_user === 'owner' && empty($user_data['toko_id'])) {
    header('Location: ' . $base_proyek . '/pages/halaman-autentifikasi/setup.php');
    exit;
}

$tujuan_multi = null;
// Owner utama dan penjaga pusat (26-11-2026) dapat memakai mode Multi Cabang bila paket / hak aksesnya memuat halamannya.
if (in_array($role_user, ['owner', 'penjaga_pusat'], true)) {
    if ($nav_tampil('multicabang/dashboard.php')) {
        $tujuan_multi = $base_multi . '/dashboard.php';
    } elseif ($nav_tampil('multicabang.php')) {
        $tujuan_multi = $base_multi . '/multicabang.php';
    }
}
$tampil_multi = ($tujuan_multi !== null);

/*
| MODE SIDEBAR. Halaman di folder multi cabang / toko menentukan modenya sendiri dan mengingatnya di sesi; halaman umum
| (bantuan, profil, feedback) memakai mode yang diingat itu. Belum ada ingatan: owner yang boleh Multi Cabang mulai dari
| mode Multi Cabang (sama dengan tujuan setelah login), selain itu mode Toko.
*/
if ($mode_halaman === 'multicabang' || $mode_halaman === 'toko') {
    $mode_sidebar = $mode_halaman;
    $_SESSION['mode_owner'] = $mode_sidebar;
} else {
    $mode_sidebar = (string)($_SESSION['mode_owner'] ?? ($tampil_multi ? 'multicabang' : 'toko'));
}
if ($mode_sidebar !== 'multicabang' && $mode_sidebar !== 'toko') $mode_sidebar = 'toko';
if ($mode_sidebar === 'multicabang' && !$tampil_multi) $mode_sidebar = 'toko';

// Peringatan skema (migrasi multi cabang belum dijalankan) untuk halaman Multi Cabang.
$skema_pesan = null;
if ($mode_halaman === 'multicabang') {
    $skema_pesan = (new \App\Services\Akses\SkemaAksesService($pdo))->pesanKurang();
}

// Pemakaian batas transaksi harian (hanya paket yang dibatasi, mis. Free 200 / hari), untuk kartu paket di sidebar.
// Angka ini milik toko aktif, jadi hanya relevan di mode Toko.
$batas_trx = $paket_info['batas_transaksi'];
$trx_hari_ini = ($batas_trx !== null && $active_toko_id !== null && $mode_sidebar === 'toko')
    ? (new \App\Services\Akses\BatasPaketService($pdo))->transaksiHariIni((int)$active_toko_id)
    : null;

// Navigasi bawah (ponsel, di footer.php) disembunyikan di Kasir: panel keranjang Kasir menempel di dasar layar.
$tampilkan_nav_bawah = !in_array($halaman_rel, ['halaman-toko/transaksi/kasir.php'], true);

// ============================================================
// PEMBANTU MENU SIDEBAR (dipakai halaman-multicabang/menu.php, halaman-toko/menu.php, dan menu bawah)
// ============================================================
$nav_e = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

/** Satu tautan menu. $kecil = isi dropdown / menu bawah. $redup = kelompok yang sedang tidak aktif (tetap bisa diklik). */
$nav_link = static function (string $kunci, string $href, string $ikon, string $label, bool $kecil = false, bool $redup = false) use ($kunci_halaman, $nav_e): string {
    $aktif = ($kunci === $kunci_halaman);
    $dasar = $kecil
        ? 'flex items-center space-x-3 px-3 py-2 rounded-lg text-xs'
        : 'flex items-center space-x-3 px-4 py-3 rounded-xl text-sm';

    if ($aktif) {
        $warna = 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 font-semibold';
    } elseif ($redup) {
        $warna = 'text-slate-400 dark:text-slate-500 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-indigo-600 dark:hover:text-indigo-400 font-medium';
    } else {
        $warna = 'text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-indigo-600 dark:hover:text-indigo-400 font-medium';
    }

    return '<a href="' . $nav_e($href) . '" class="' . $dasar . ' ' . $warna . ' transition"' . ($aktif ? ' aria-current="page"' : '') . '>'
        . '<i class="fa-solid ' . $nav_e($ikon) . ($kecil ? ' w-4' : ' w-5') . ' shrink-0"></i>'
        . '<span class="truncate">' . $nav_e($label) . '</span></a>';
};

/** Menu yang dinonaktifkan (mode lain sedang aktif): abu-abu, tidak bisa diklik, ada ikon gembok. */
$nav_mati = static function (string $ikon, string $label, string $alasan, bool $kecil = false) use ($nav_e): string {
    $dasar = $kecil
        ? 'flex items-center space-x-3 px-3 py-2 rounded-lg text-xs'
        : 'flex items-center justify-between px-4 py-3 rounded-xl text-sm';

    return '<div class="' . $dasar . ' text-slate-300 dark:text-slate-600 font-medium cursor-not-allowed select-none" aria-disabled="true" title="' . $nav_e($alasan) . '">'
        . '<div class="flex items-center space-x-3 truncate"><i class="fa-solid ' . $nav_e($ikon) . ($kecil ? ' w-4' : ' w-5') . ' shrink-0"></i>'
        . '<span class="truncate">' . $nav_e($label) . '</span></div>'
        . ($kecil ? '' : '<i class="fa-solid fa-lock text-[10px] shrink-0"></i>') . '</div>';
};

/**
 * Kelompok menu berisi dropdown. $item = daftar [kunci, href, ikon, label] yang SUDAH disaring hak aksesnya.
 * $hidup false = mode ini tidak aktif: tampil terkunci, tanpa dropdown. Dropdown yang memuat halaman terbuka ikut terbuka.
 */
$nav_grup = static function (string $id, string $ikon, string $label, array $item, bool $hidup, string $alasan) use ($kunci_halaman, $nav_e, $nav_link, $nav_mati): string {
    if (!$item) {
        return '';
    }

    if (!$hidup) {
        return $nav_mati($ikon, $label, $alasan);
    }

    $buka = false;
    foreach ($item as $i) {
        if ($i[0] === $kunci_halaman) { $buka = true; break; }
    }

    $html = '<div class="space-y-1">'
        . '<button type="button" onclick="toggleSidebarDropdown(\'' . $id . '-menu\', \'' . $id . '-arrow\')" class="w-full flex items-center justify-between px-4 py-3 rounded-xl '
        . ($buka ? 'text-indigo-600 dark:text-indigo-400 font-semibold' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-indigo-600 dark:hover:text-indigo-400 font-medium')
        . ' text-sm transition">'
        . '<div class="flex items-center space-x-3 truncate"><i class="fa-solid ' . $nav_e($ikon) . ' w-5 shrink-0"></i><span class="truncate">' . $nav_e($label) . '</span></div>'
        . '<i id="' . $id . '-arrow" class="fa-solid fa-chevron-down text-xs transition-transform duration-200' . ($buka ? ' rotate-180' : '') . '"></i>'
        . '</button>'
        . '<div id="' . $id . '-menu" class="' . ($buka ? '' : 'hidden ') . 'pl-4 space-y-1 border-l-2 border-slate-100 dark:border-slate-800 ml-4 my-1">';

    foreach ($item as $i) {
        $html .= $nav_link($i[0], $i[1], $i[2], $i[3], true);
    }

    return $html . '</div></div>';
};

// ============================================================
// JUDUL HALAMAN DINAMIS (dicari lewat kunci katalog; nama berkas yang sama di folder berbeda tidak lagi bentrok)
// ============================================================
$page_titles = [
    // Multi Cabang
    'multicabang/dashboard.php' => ['title' => 'Dashboard Cabang',      'section' => 'Multi Cabang'],
    'multicabang.php'           => ['title' => 'Daftar Cabang',         'section' => 'Multi Cabang'],
    'multicabang/staf.php'      => ['title' => 'Staf Semua Cabang',     'section' => 'Multi Cabang'],
    'multicabang/feedback.php'  => ['title' => 'Feedback Semua Cabang', 'section' => 'Multi Cabang'],
    'multicabang/perusahaan.php' => ['title' => 'Perusahaan', 'section' => 'Multi Cabang'],
    'multicabang/produk.php'    => ['title' => 'Produk & Inventaris Cabang', 'section' => 'Multi Cabang'],
    'multicabang/akun_pembayaran.php' => ['title' => 'Akun Pembayaran Cabang', 'section' => 'Multi Cabang'],
    'multicabang/diskon.php'    => ['title' => 'Diskon Cabang', 'section' => 'Multi Cabang'],
    'multicabang/desain_struk.php' => ['title' => 'Desain Struk Cabang', 'section' => 'Multi Cabang'],

    'dashboard.php'          => ['title' => 'Dashboard', 'section' => 'Dashboard'],

    // Produk & Inventaris
    'produk.php'             => ['title' => 'Produk',          'section' => 'Produk & Inventaris'],
    'kategori_produk.php'    => ['title' => 'Kategori Produk', 'section' => 'Produk & Inventaris'],
    'bahan_baku.php'         => ['title' => 'Bahan Baku',      'section' => 'Produk & Inventaris'],
    'resep_produk.php'       => ['title' => 'Resep Produk',    'section' => 'Produk & Inventaris'],
    'riwayat_stok.php'       => ['title' => 'Riwayat Stok',    'section' => 'Produk & Inventaris'],
    'konversi_bahan.php'     => ['title' => 'Konversi Satuan', 'section' => 'Produk & Inventaris'],

    // Operasional
    'staf.php'               => ['title' => 'Staf',               'section' => 'Operasional'],
    'feedback.php'           => ['title' => 'Feedback Pelanggan', 'section' => 'Operasional'],
    'toko.php'               => ['title' => 'Pengaturan Toko', 'section' => 'Operasional'],

    // Transaksi
    'kasir.php'              => ['title' => 'Kasir',             'section' => 'Transaksi'],
    'riwayat_transaksi.php'  => ['title' => 'Riwayat Transaksi', 'section' => 'Transaksi'],
    'qr_order.php'           => ['title' => 'QR Order',          'section' => 'Transaksi'],
    'daftar_pesanan.php'     => ['title' => 'Daftar Pesanan',    'section' => 'Transaksi'],
    'diskon.php'             => ['title' => 'Diskon & Promo',    'section' => 'Transaksi'],
    'desain_struk.php'       => ['title' => 'Desain Struk',      'section' => 'Transaksi'],

    // Keuangan
    'akun_pembayaran.php'    => ['title' => 'Akun Pembayaran', 'section' => 'Keuangan'],
    'mutasi_kas.php'         => ['title' => 'Mutasi Kas',      'section' => 'Keuangan'],
    'tagihan.php'            => ['title' => 'Tagihan',         'section' => 'Keuangan'],

    // Umum (sejajar dengan folder halaman-multicabang dan halaman-toko)
    'bantuan.php'            => ['title' => 'Bantuan',          'section' => 'Bantuan'],
    'feedback_website.php'   => ['title' => 'Feedback Website', 'section' => 'Feedback'],
    'profil.php'             => ['title' => 'Profil',           'section' => 'Profil'],
    'paket.php'              => ['title' => 'Paket Langganan',  'section' => 'Paket']
];

// Halaman di luar katalog: nama berkas dijadikan judul.
if ($kunci_halaman !== null && isset($page_titles[$kunci_halaman])) {
    $page_title = $page_titles[$kunci_halaman]['title'];
    $page_section = $page_titles[$kunci_halaman]['section'];
} else {
    $page_title = ucwords(str_replace(['.php', '_', '-'], ['', ' ', ' '], $current_page));
    $page_section = 'Halaman';
}
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50 dark:bg-slate-950" data-halaman="owner" data-mode="<?= htmlspecialchars($mode_sidebar, ENT_QUOTES, 'UTF-8') ?>">
<head>
    <script>
        if (localStorage.getItem('rinfis_theme') === 'dark') {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= htmlspecialchars($page_title) ?> - Rinfis POS Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { darkMode: 'class' }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Perbaikan HP bersama (dvh, area ketuk, touch-action); lihat assets/css/mobile.css -->
    <link rel="stylesheet" href="<?= htmlspecialchars($base_proyek, ENT_QUOTES, 'UTF-8') ?>/assets/css/mobile.css?v=<?= (int)(@filemtime(__DIR__ . '/../../assets/css/mobile.css') ?: 1) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <link rel="stylesheet" href="<?= $base_proyek ?>/assets/css/halaman-owner/dashboard.css">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        .premium-hover {
            transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.25s cubic-bezier(0.16, 1, 0.3, 1), border-color 0.25s ease;
        }
        .premium-hover:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 24px -8px rgba(79, 70, 229, 0.12);
        }
    </style>
</head>
<body class="h-full bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-100 antialiased transition-colors duration-300">

    <!-- Lapisan HP: nav bawah z-40, panel keranjang Kasir z-60, modal halaman z-100+. Overlay + sidebar harus di atas nav dan keranjang (z-90 / z-95); di desktop sidebar tetap z-50 agar modal tetap menggelapkannya. -->
    <div id="sidebar-overlay" onclick="toggleSidebar()" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[90] hidden md:hidden transition-opacity"></div>

    <!-- SIDEBAR: dua kelompok menu (Semua Cabang / Toko); satu aktif sesuai $mode_sidebar, lihat header.php -->
<aside id="mobile-sidebar" class="w-64 max-w-[85vw] bg-white dark:bg-slate-900 border-r border-slate-200 dark:border-slate-800 fixed inset-y-0 left-0 z-[95] md:z-50 flex flex-col justify-between -translate-x-full md:translate-x-0 transition-transform duration-300">
        
        <!-- BAGIAN ATAS (FIXED): Logo & Nama Aplikasi -->
        <div class="shrink-0">
            <div class="h-20 flex items-center justify-between px-6 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-xl overflow-hidden shadow-md shadow-indigo-200 dark:shadow-none bg-white dark:bg-slate-800 flex items-center justify-center border border-slate-100 dark:border-slate-700 shrink-0">
                        <img src="<?= $base_proyek ?>/assets/img/logo/rinfisunguawal.png" alt="Logo Rinfis" class="w-full h-full object-cover">
                    </div>
                    <span class="text-xl font-bold tracking-tight text-slate-900 dark:text-white truncate">RIN<span class="text-indigo-600 dark:text-indigo-400">FIS</span></span>
                </div>
                <button onclick="toggleSidebar()" class="md:hidden text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-2 shrink-0">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>
        </div>

        <!-- BAGIAN TENGAH (SCROLL): Menu Navigasi. Hanya menu mode aktif yang dirender (Multi Cabang hanya untuk owner utama berpaket Bisnis / Enterprise / Custom). -->
        <div class="flex-1 overflow-y-auto no-scrollbar p-4 space-y-6">
            <nav class="space-y-1.5" aria-label="Menu utama">
                <?php
                if ($mode_sidebar === 'multicabang') {
                    require __DIR__ . '/halaman-multicabang/menu.php';
                } else {
                    require __DIR__ . '/halaman-toko/menu.php';
                }
                ?>
            </nav>
        </div>

        <!-- BAGIAN BAWAH (FIXED): Paket, Bantuan, Feedback Website, Profil, & Logout -->
        <div class="shrink-0 p-4 border-t border-slate-100 dark:border-slate-800 bg-white dark:bg-slate-900 space-y-2">
            <!-- Kartu paket (dinamis: nama paket owner, pemakaian batas transaksi, tombol upgrade) -->
            <?php if ($role_user === 'owner'): ?>
            <div class="bg-indigo-50/70 dark:bg-indigo-950/40 p-2.5 rounded-xl border border-indigo-100 dark:border-indigo-900/50 text-center">
                <div class="text-[11px] font-bold text-indigo-900 dark:text-indigo-300 mb-0.5 flex items-center justify-center gap-1 truncate">
                    <i class="fa-solid fa-crown text-yellow-500 shrink-0"></i> <span class="truncate">Paket <?= htmlspecialchars($paket_info['label']) ?></span>
                </div>
                <?php if ($trx_hari_ini !== null): ?>
                <div class="text-[10px] font-medium <?= $trx_hari_ini >= $batas_trx ? 'text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400' ?>">
                    <?= (int)$trx_hari_ini ?> / <?= (int)$batas_trx ?> transaksi hari ini
                </div>
                <?php endif; ?>
                <?php if (in_array($paket_user, ['free', 'starter', 'premium', 'bisnis'], true)): ?>
                <a href="<?= $base_owner ?>/paket.php" class="block w-full py-1 mt-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[10px] font-semibold shadow-sm transition truncate">Upgrade Paket</a>
                <?php else: ?>
                <a href="<?= $base_owner ?>/paket.php" class="block w-full py-1 mt-1 rounded-lg bg-indigo-100 dark:bg-indigo-900/50 hover:bg-indigo-200 dark:hover:bg-indigo-900 text-indigo-700 dark:text-indigo-300 text-[10px] font-semibold transition truncate">Lihat Paket</a>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="bg-slate-50 dark:bg-slate-800/60 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-center">
                <div class="text-[11px] font-bold text-slate-700 dark:text-slate-300 flex items-center justify-center gap-1 truncate">
                    <i class="fa-solid fa-id-badge text-indigo-500 shrink-0"></i> <span class="truncate"><?= htmlspecialchars($role_label) ?></span>
                </div>
            </div>
            <?php endif; ?>

            <!-- Menu umum (sejajar dengan folder halaman-multicabang dan halaman-toko), tetap sama di kedua mode -->
            <div class="space-y-1">
                <?php if ($nav_tampil('bantuan.php')): ?>
                <?= $nav_link('bantuan.php', $base_owner . '/bantuan.php', 'fa-circle-question', 'Bantuan', true) ?>
                <?php endif; ?>
                <?php if ($nav_tampil('feedback_website.php')): ?>
                <?= $nav_link('feedback_website.php', $base_owner . '/feedback.php', 'fa-comment-dots', 'Feedback', true) ?>
                <?php endif; ?>
                <?php if ($nav_tampil('profil.php')): ?>
                <?= $nav_link('profil.php', $base_owner . '/profil.php', 'fa-user', 'Profil', true) ?>
                <?php endif; ?>
                <a href="<?= $base_proyek ?>/process/autentifikasi/logout.php" class="flex items-center space-x-3 px-3 py-2 rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 text-xs font-medium transition">
                    <i class="fa-solid fa-power-off w-4 shrink-0"></i>
                    <span class="truncate">Logout</span>
                </a>
            </div>
        </div>

    </aside>

    <div class="min-h-full flex flex-col md:flex-row bg-slate-50 dark:bg-slate-950">
        <div class="hidden md:block w-64 shrink-0"></div>

        <div class="flex-1 flex flex-col min-w-0 <?= $tampilkan_nav_bawah ? 'pb-20 md:pb-0' : '' ?>">

            <!-- HEADER UTAMA -->
            <header class="bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 sticky top-0 z-30 transition-colors duration-300">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 sm:h-20 flex items-center justify-between gap-2">

                    <div class="flex items-center space-x-3 min-w-0 flex-1">

                        <!-- Tombol Sidebar Mobile -->
                        <button
                            onclick="toggleSidebar()"
                            class="md:hidden w-10 h-10 flex items-center justify-center rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950 hover:text-indigo-600 transition shrink-0"
                            aria-label="Buka menu"
                        >
                            <i class="fa-solid fa-bars text-base"></i>
                        </button>

                        <!-- Judul halaman di HP (di sm ke atas dipakai blok breadcrumb di bawah). Tanpa ini pengguna HP tidak tahu sedang di halaman mana. -->
                        <h1 class="sm:hidden min-w-0 truncate text-sm font-bold text-slate-900 dark:text-white"><?= htmlspecialchars($page_title) ?></h1>

                        <!-- JUDUL HALAMAN -->
                        <div class="hidden sm:flex flex-col min-w-0">

                            <!-- Breadcrumb -->
                            <div class="flex items-center gap-1.5 text-[10px] sm:text-[11px] font-medium text-slate-400 dark:text-slate-500 leading-none mb-1">
                                <span class="truncate">
                                    <?= htmlspecialchars($page_section) ?>
                                </span>

                                <?php if ($page_section !== $page_title): ?>
                                    <i class="fa-solid fa-chevron-right text-[8px] text-slate-300 dark:text-slate-700"></i>

                                    <span class="text-indigo-500 dark:text-indigo-400 truncate">
                                        <?= htmlspecialchars($page_title) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Nama Halaman -->
                            <h1 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white truncate leading-tight">
                                <?= htmlspecialchars($page_title) ?>
                            </h1>

                        </div>

                    </div>

                    <div class="flex items-center space-x-2 sm:space-x-4 shrink-0">
                        <?php if ($role_asli_admin): ?>
                        <!-- Admin yang sedang menguji sebagai owner: satu tombol untuk kembali menjadi admin (butuh PIN). -->
                        <button type="button" onclick="bukaModalKembaliAdmin()" class="flex items-center gap-1.5 px-3 py-1.5 sm:px-4 sm:py-2 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 text-amber-700 dark:text-amber-300 text-xs sm:text-sm font-bold shadow-sm hover:bg-amber-100 dark:hover:bg-amber-900/50 transition shrink-0" title="Akun ini sedang menguji sebagai owner Enterprise. Klik untuk kembali menjadi admin.">
                            <i class="fa-solid fa-user-shield text-xs sm:text-base"></i>
                            <span class="hidden sm:inline">Kembali ke Admin</span>
                        </button>
                        <?php endif; ?>

                        <?php
                        // Penanda toko aktif di bilah atas: hanya mode Toko. Mode Multi Cabang tidak punya penanda (tidak ada toko aktif).
                        if ($mode_sidebar === 'toko') {
                            require __DIR__ . '/halaman-toko/bilah_atas.php';
                        }
                        ?>

                        <button onclick="toggleDarkMode()" class="min-w-[40px] min-h-[40px] flex items-center justify-center p-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950 hover:text-indigo-600 transition shrink-0">
                            <i id="dark-mode-icon" class="fa-solid fa-sun text-sm sm:text-base text-amber-500"></i>
                        </button>

                        <!-- User Info Dinamis -->
                        <div class="flex items-center space-x-2 border-l border-slate-200 dark:border-slate-800 pl-2.5 sm:pl-4">
                            <div class="hidden sm:block text-right">
                                <div class="text-sm font-semibold text-slate-900 dark:text-white truncate max-w-[120px]"><?= htmlspecialchars($nama_user) ?></div>
                                <div class="text-xs text-indigo-600 dark:text-indigo-400 font-medium truncate"><?= htmlspecialchars($role_label) ?></div>
                            </div>
                        </div>
                        
                    </div>

                </div>
            </header>

            <?php
            // Modal pilih / tambah / edit toko: hanya mode Toko; owner utama (penuh) dan penjaga pusat (hanya memilih toko).
            if ($mode_sidebar === 'toko' && $boleh_pilih_toko) {
                require __DIR__ . '/halaman-toko/modal_pilih_toko.php';
            }

            // Modal isi data perusahaan (owner Enterprise / Custom, tampil sekali per login selama nama masih '-').
            if ($perlu_modal_perusahaan) {
                require __DIR__ . '/modal_perusahaan.php';
            }
            ?>

<?php if ($role_asli_admin): ?>
            <!-- MODAL: kembali menjadi admin (PIN admin) -->
            <div id="modal-kembali-admin" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[110] hidden flex items-center justify-center p-4">
                <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-sm p-6 space-y-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center"><i class="fa-solid fa-user-shield"></i></div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Kembali menjadi Admin</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Peran dikembalikan ke Super Admin dan paket dikosongkan.</p>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <label for="pin-kembali-admin" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">PIN admin</label>
                        <input type="password" id="pin-kembali-admin" inputmode="numeric" autocomplete="off" maxlength="8" class="w-full px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-sm tracking-widest focus:outline-none focus:ring-2 focus:ring-amber-500" onkeydown="if(event.key==='Enter'){kirimKembaliAdmin();}">
                        <p id="pesan-kembali-admin" class="text-xs text-red-600 dark:text-red-400 min-h-[1rem]"></p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" onclick="tutupModalKembaliAdmin()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition">Batal</button>
                        <button type="button" id="tombol-kembali-admin" onclick="kirimKembaliAdmin()" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition">Kembali ke Admin</button>
                    </div>
                </div>
            </div>
            <script>
                function bukaModalKembaliAdmin() {
                    document.getElementById('modal-kembali-admin').classList.remove('hidden');
                    document.getElementById('pesan-kembali-admin').textContent = '';
                    const pin = document.getElementById('pin-kembali-admin');
                    pin.value = '';
                    setTimeout(() => pin.focus(), 50);
                }
                function tutupModalKembaliAdmin() {
                    document.getElementById('modal-kembali-admin').classList.add('hidden');
                }
                async function kirimKembaliAdmin() {
                    const pesan = document.getElementById('pesan-kembali-admin');
                    const tombol = document.getElementById('tombol-kembali-admin');
                    const pin = document.getElementById('pin-kembali-admin').value.trim();
                    if (!pin) { pesan.textContent = 'Isi PIN admin.'; return; }
                    tombol.disabled = true;
                    pesan.textContent = '';
                    try {
                        const fd = new FormData();
                        fd.append('aksi', 'kembali_admin');
                        fd.append('pin', pin);
                        fd.append('csrf', <?= json_encode($csrf_akses) ?>);
                        const res = await fetch(<?= json_encode($base_proyek . '/process/admin/admin_process.php') ?>, { method: 'POST', body: fd, credentials: 'same-origin' });
                        const data = await res.json();
                        if (data.success) { window.location.href = data.redirect; return; }
                        pesan.textContent = data.message || 'Gagal kembali ke admin.';
                    } catch (e) {
                        pesan.textContent = 'Tidak dapat menghubungi server.';
                    }
                    tombol.disabled = false;
                }
            </script>
            <?php endif; ?>

            <script>
                // Sama dengan dashboard.js (dimuat belakangan dan yang akhirnya dipakai; pendengar Esc / layar melebar ada di sana).
                function toggleSidebar(paksaTutup) {
                    const sidebar = document.getElementById('mobile-sidebar');
                    const overlay = document.getElementById('sidebar-overlay');
                    if (!sidebar || !overlay) return;
                    const buka = paksaTutup === true ? false : sidebar.classList.contains('-translate-x-full');
                    sidebar.classList.toggle('-translate-x-full', !buka);
                    overlay.classList.toggle('hidden', !buka);
                    document.body.classList.toggle('overflow-hidden', buka);
                }

                function toggleSidebarDropdown(menuId, arrowId) {
                    const menu = document.getElementById(menuId);
                    const arrow = document.getElementById(arrowId);
                    if (menu) menu.classList.toggle('hidden');
                    if (arrow) arrow.classList.toggle('rotate-180');
                }

                function toggleDarkMode() {
                    const isDark = document.documentElement.classList.toggle('dark');
                    localStorage.setItem('rinfis_theme', isDark ? 'dark' : 'light');
                }
            </script>
