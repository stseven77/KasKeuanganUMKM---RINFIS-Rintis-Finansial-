<?php
// pages/halaman-owner/produk.php

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../include/halaman-owner/halaman-toko/impor_inventaris.php';
require_once __DIR__ . '/../../../../app/autoload.php';

// Pastikan toko aktif sudah terpilih
if (!$active_toko_id) {
    echo "<script>
        alert('Silakan pilih toko terlebih dahulu!');
        window.location.href='../dashboard.php';
    </script>";
    exit;
}

/*
|--------------------------------------------------------------------------
| 1. AMBIL DATA KATEGORI
|--------------------------------------------------------------------------
*/
$stmt_kategori = $pdo->prepare("
    SELECT *
    FROM kategori
    WHERE toko_id = :toko_id
    ORDER BY nama_kategori ASC
");

$stmt_kategori->execute([
    ':toko_id' => $active_toko_id
]);

$kategori_list = $stmt_kategori->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| 2. AMBIL DATA BAHAN BAKU
|--------------------------------------------------------------------------
*/
$stmt_bahan = $pdo->prepare("
    SELECT *
    FROM bahan_baku
    WHERE toko_id = :toko_id
      AND aktif = 1
    ORDER BY nama_item ASC
");

$stmt_bahan->execute([
    ':toko_id' => $active_toko_id
]);

$bahan_baku_list = $stmt_bahan->fetchAll(PDO::FETCH_ASSOC);

/*
| Hanya ada satu jenis bahan baku (19-11-2026). Semua bahan baku aktif boleh:
|   - DIJUAL LANGSUNG (cara stok "Produk Jadi"), dan
|   - dipakai sebagai komponen RESEP produk.
| Bahan yang punya resep sendiri diberi tanda "beresep" (stoknya dibuat otomatis dari komponennya).
*/
$bahan_jual_list = $bahan_baku_list;
$bahan_resep_list = $bahan_baku_list;

$stmt_beresep = $pdo->prepare("
    SELECT r.bahan_baku_id
    FROM resep r
    JOIN item_resep ri
        ON ri.resep_id = r.id
    JOIN bahan_baku bb
        ON bb.id = r.bahan_baku_id
    WHERE bb.toko_id = :toko_id
    GROUP BY r.bahan_baku_id
");
$stmt_beresep->execute([':toko_id' => $active_toko_id]);
$bahan_beresep_ids = array_flip(array_map('intval', $stmt_beresep->fetchAll(PDO::FETCH_COLUMN)));

$konversi_bahan_map = [];
$stmt_konversi_bahan = $pdo->prepare("
    SELECT id, bahan_baku_id, satuan_asal, satuan_tujuan, jumlah_asal, jumlah_tujuan
    FROM konversi_bahan_baku
    ORDER BY id ASC
");
try {
    $stmt_konversi_bahan->execute();
    foreach ($stmt_konversi_bahan->fetchAll(PDO::FETCH_ASSOC) as $konv) {
        $konversi_bahan_map[(int)$konv['bahan_baku_id']][] = $konv;
    }
} catch (Throwable $e) {
    $konversi_bahan_map = [];
}


/*
|--------------------------------------------------------------------------
| 3. AMBIL DATA PRODUK
|
| STOK:
|
| A. Kalau punya resep:
|    MIN(stok bahan / jumlah pakai)
|
| B. Kalau punya bahan_baku_id (Produk Jadi):
|    langsung ambil stok bahan_baku tersebut
|
| C. Kalau tidak keduanya:
|    gunakan produk.stok
|--------------------------------------------------------------------------
*/
$query_produk = "
    SELECT
        p.*,
        k.nama_kategori

    FROM produk p

    LEFT JOIN kategori k
        ON p.kategori_id = k.id

    WHERE p.toko_id = :toko_id

    ORDER BY p.id DESC
";

$stmt_produk = $pdo->prepare($query_produk);

$stmt_produk->execute([
    ':toko_id' => $active_toko_id
]);

$produk_list = $stmt_produk->fetchAll(PDO::FETCH_ASSOC);

/*
| STOK TERSEDIA dihitung App\Services\ProdukInventaris\KetersediaanService:
|   mode catat_sendiri        -> produk.stok
|   Resep                      -> dari stok komponen (bahan beresep ikut dihitung otomatis)
|   Produk Jadi                -> stok bahan baku yang dijual
|   lainnya                    -> produk.stok
*/
$graf_stok = (new \App\Services\ProdukInventaris\KetersediaanService($pdo))->muatGrafStok((int)$active_toko_id);

foreach ($produk_list as $i => $row) {
    $produk_list[$i]['stok_otomatis'] = \App\Services\ProdukInventaris\KetersediaanService::stokProdukTersedia($graf_stok, $row);
}


/*
|--------------------------------------------------------------------------
| 4. AMBIL SEMUA RESEP
|--------------------------------------------------------------------------
*/
$stmt_all_resep = $pdo->prepare("
    SELECT
        ri.id,
        rs.produk_id,
        ri.bahan_baku_id,
        ri.jumlah_pakai,
        bb.nama_item,
        bb.satuan

    FROM resep rs

    JOIN item_resep ri
        ON ri.resep_id = rs.id

    JOIN bahan_baku bb
        ON ri.bahan_baku_id = bb.id

    JOIN produk p
        ON rs.produk_id = p.id

    WHERE p.toko_id = :toko_id

    ORDER BY ri.id ASC
");

$stmt_all_resep->execute([
    ':toko_id' => $active_toko_id
]);

$all_resep = $stmt_all_resep->fetchAll(PDO::FETCH_ASSOC);

/* Catatan konversi pemakaian (sendok, siung, dst.) per komponen resep */
$pemakaian_by_item = [];

try {
    $stmt_pemakaian = $pdo->prepare("
        SELECT k.resep_item_id, k.bahan_baku_konversi_id, k.jumlah_konversi,
               kb.satuan_tujuan AS satuan_konversi, ri.jumlah_pakai AS jumlah_dasar, bb.satuan AS satuan_dasar
        FROM konversi_pemakaian_resep k
        JOIN item_resep ri
            ON ri.id = k.resep_item_id
        JOIN bahan_baku bb
            ON bb.id = ri.bahan_baku_id
        JOIN konversi_bahan_baku kb
            ON kb.id = k.bahan_baku_konversi_id
        JOIN resep rs
            ON rs.id = ri.resep_id
        JOIN produk pp
            ON pp.id = rs.produk_id
        WHERE pp.toko_id = :toko_id
        ORDER BY k.id ASC
    ");
    $stmt_pemakaian->execute([':toko_id' => $active_toko_id]);

    foreach ($stmt_pemakaian->fetchAll(PDO::FETCH_ASSOC) as $pk) {
        $pemakaian_by_item[(int)$pk['resep_item_id']] = $pk;
    }
} catch (Throwable $e) {
    $pemakaian_by_item = [];
}

$resep_by_produk = [];

foreach ($all_resep as $r) {
    if (isset($pemakaian_by_item[(int)$r['id']])) {
        $r = array_merge($r, $pemakaian_by_item[(int)$r['id']]);
    }

    $resep_by_produk[$r['produk_id']][] = $r;
}


/*
|--------------------------------------------------------------------------
| FLASH MESSAGE
|--------------------------------------------------------------------------
*/
$status_msg = $_GET['status'] ?? '';
$error_msg  = $_GET['msg'] ?? '';
?>

<!-- =========================================================
     CONTENT AREA
========================================================= -->

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">

    <!-- FLASH ALERT -->
    <?php if ($status_msg === 'success'): ?>

        <div class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-sm flex items-center justify-between">

            <div class="flex items-center gap-2">
                <i class="fa-solid fa-circle-check text-lg"></i>

                <span>
                    <?= htmlspecialchars($error_msg ?: 'Operasi data produk berhasil disimpan!') ?>
                </span>
            </div>

            <button
                type="button"
                onclick="this.parentElement.remove()"
                class="text-emerald-500 hover:text-emerald-700"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

    <?php elseif ($status_msg === 'error'): ?>

        <div class="p-4 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-sm flex items-center justify-between">

            <div class="flex items-center gap-2">
                <i class="fa-solid fa-circle-exclamation text-lg"></i>

                <span>
                    Gagal melakukan aksi:
                    <?= htmlspecialchars($error_msg) ?>
                </span>
            </div>

            <button
                type="button"
                onclick="this.parentElement.remove()"
                class="text-rose-500 hover:text-rose-700"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

    <?php endif; ?>


    <!-- =====================================================
         ACTION BAR
    ====================================================== -->

    <div class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3 bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">

        <div class="relative flex-1">

            <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-slate-400">
                <i class="fa-solid fa-magnifying-glass text-sm"></i>
            </span>

            <input
                type="text"
                id="search-produk"
                oninput="filterProdukDinamis()"
                placeholder="Cari nama produk atau kategori..."
                class="w-full pl-11 pr-4 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:text-white transition"
            >

        </div>


        <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1 md:pb-0">

            <a
                href="kategori_produk.php"
                class="px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold shrink-0 transition flex items-center gap-2"
            >
                <i class="fa-solid fa-tags"></i>
                Kategori
            </a>

            <?= impor_inventaris_tombol('produk') ?>

            <button
                type="button"
                onclick="openModalTambahProduk()"
                class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl shadow-md shadow-indigo-200 dark:shadow-none transition flex items-center gap-2 shrink-0 cursor-pointer"
            >
                <i class="fa-solid fa-plus"></i>
                Tambah Produk
            </button>

        </div>

    </div>


    <!-- =====================================================
         FILTER KATEGORI DINAMIS DARI DATABASE
    ====================================================== -->

    <div
        id="filter-produk-container"
        class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1"
    >

        <span class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mr-1 shrink-0">
            Filter:
        </span>


        <!-- SEMUA -->
        <button
            type="button"
            onclick="setFilter('semua', this)"
            class="filter-btn category-filter-btn px-3.5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold shrink-0 transition"
            data-filter-type="category"
            data-filter-value="semua"
        >
            Semua
        </button>


        <!-- KATEGORI DARI DATABASE -->
        <?php foreach ($kategori_list as $kat): ?>

            <button
                type="button"
                onclick="setFilter('kategori-<?= (int)$kat['id'] ?>', this)"
                class="filter-btn category-filter-btn px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700 text-xs font-semibold shrink-0 transition"
                data-filter-type="category"
                data-filter-value="kategori-<?= (int)$kat['id'] ?>"
            >
                <?= htmlspecialchars($kat['nama_kategori']) ?>
            </button>

        <?php endforeach; ?>


        <span class="text-slate-300 dark:text-slate-700 mx-1">
            |
        </span>


        <!-- STATUS -->
        <button
            type="button"
            onclick="setFilter('aktif', this)"
            class="filter-btn status-filter-btn px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-emerald-600 dark:text-emerald-400 hover:bg-slate-200 dark:hover:bg-slate-700 text-xs font-semibold shrink-0 transition"
            data-filter-type="status"
        >
            Aktif
        </button>


        <button
            type="button"
            onclick="setFilter('nonaktif', this)"
            class="filter-btn status-filter-btn px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-red-600 dark:text-red-400 hover:bg-slate-200 dark:hover:bg-slate-700 text-xs font-semibold shrink-0 transition"
            data-filter-type="status"
        >
            Nonaktif
        </button>

    </div>


    <!-- =====================================================
         GRID PRODUK
    ====================================================== -->

    <div
        id="product-grid"
        class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6 pt-2"
    >

        <?php if (empty($produk_list)): ?>

            <div class="col-span-full py-12 text-center text-slate-400 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800">

                <i class="fa-solid fa-box-open text-4xl mb-3 text-slate-300 dark:text-slate-700"></i>

                <p class="text-sm">
                    Belum ada produk yang ditambahkan.
                </p>

            </div>

        <?php else: ?>


            <?php foreach ($produk_list as $prod): ?>

                <?php

                $stok_real = (float)($prod['stok_otomatis'] ?? 0);

                $foto = !empty($prod['foto_produk'])
                    ? '../../../../upload-foto/foto-produk/' . $prod['foto_produk']
                    : '';

                $resep_json = htmlspecialchars(
                    json_encode(
                        $resep_by_produk[$prod['id']] ?? [],
                        JSON_HEX_TAG |
                        JSON_HEX_APOS |
                        JSON_HEX_AMP |
                        JSON_HEX_QUOT
                    ),
                    ENT_QUOTES,
                    'UTF-8'
                );

                $produk_json = htmlspecialchars(
                    json_encode(
                        $prod,
                        JSON_HEX_TAG |
                        JSON_HEX_APOS |
                        JSON_HEX_AMP |
                        JSON_HEX_QUOT
                    ),
                    ENT_QUOTES,
                    'UTF-8'
                );

                $mode_produk = $prod['mode_stok'] ?? 'otomatis';
                $stok_manual = $mode_produk === 'catat_sendiri';

                // Data untuk modal "Catat Stok" (hanya dipakai produk Catat Manual)
                $catat_json = htmlspecialchars(
                    json_encode(
                        [
                            'id' => (int)$prod['id'],
                            'nama' => $prod['nama_produk'],
                            'stok' => (float)$prod['stok'],
                            'satuan' => $prod['satuan']
                        ],
                        JSON_HEX_TAG |
                        JSON_HEX_APOS |
                        JSON_HEX_AMP |
                        JSON_HEX_QUOT
                    ),
                    ENT_QUOTES,
                    'UTF-8'
                );

                $kategori_nama = strtolower(
                    trim($prod['nama_kategori'] ?? '')
                );

                /*
                 * Warna kartu tetap berdasarkan kategori.
                 * Filter sekarang TIDAK lagi bergantung pada
                 * nama kategori.
                 */

                if (
                    str_contains($kategori_nama, 'minum')
                ) {

                    $badgeClass = 'bg-blue-50 dark:bg-blue-950/80 text-blue-600 dark:text-blue-400 border-blue-200/50 dark:border-blue-900/50';

                    $gradientClass = 'bg-gradient-to-br from-blue-500/10 to-cyan-500/10 dark:from-blue-950/30 dark:to-cyan-950/30';

                    $iconClass = 'text-blue-500';

                    $icon = 'fa-mug-hot';

                } elseif (
                    str_contains($kategori_nama, 'snack')
                ) {

                    $badgeClass = 'bg-purple-50 dark:bg-purple-950/80 text-purple-600 dark:text-purple-400 border-purple-200/50 dark:border-purple-900/50';

                    $gradientClass = 'bg-gradient-to-br from-purple-500/10 to-pink-500/10 dark:from-purple-950/30 dark:to-pink-950/30';

                    $iconClass = 'text-purple-500';

                    $icon = 'fa-cookie-bite';

                } elseif (
                    str_contains($kategori_nama, 'makan')
                ) {

                    $badgeClass = 'bg-amber-50 dark:bg-amber-950/80 text-amber-600 dark:text-amber-400 border-amber-200/50 dark:border-amber-900/50';

                    $gradientClass = 'bg-gradient-to-br from-amber-500/10 to-orange-500/10 dark:from-amber-950/30 dark:to-orange-950/30';

                    $iconClass = 'text-amber-500';

                    $icon = 'fa-utensils';

                } else {

                    $badgeClass = 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700';

                    $gradientClass = 'bg-gradient-to-br from-slate-500/10 to-slate-700/10 dark:from-slate-800/50 dark:to-slate-900/50';

                    $iconClass = 'text-slate-500';

                    $icon = 'fa-box';
                }


                $status_key =
                    ((int)$prod['aktif'] === 1)
                    ? 'aktif'
                    : 'nonaktif';


                $status_badge =
                    ((int)$prod['aktif'] === 1)
                    ? 'bg-emerald-50 dark:bg-emerald-950/80 text-emerald-600 dark:text-emerald-400'
                    : 'bg-red-50 dark:bg-red-950/80 text-red-600 dark:text-red-400';


                $stok_label =
                    $stok_real <= 0
                    ? '🔴 Habis'
                    : (
                        $stok_real <= 5
                        ? '🟠 Menipis'
                        : '🟢 Aman'
                    );


                $stok_color =
                    $stok_real <= 0
                    ? 'text-red-500'
                    : (
                        $stok_real <= 5
                        ? 'text-amber-500'
                        : 'text-indigo-600 dark:text-indigo-400'
                    );

                ?>

                <!-- =================================================
                     PRODUCT CARD
                ================================================== -->

                <div
                    class="product-card bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden flex flex-col justify-between premium-hover group"
                    data-category-id="<?= (int)($prod['kategori_id'] ?? 0) ?>"
                    data-category-name="<?= htmlspecialchars(strtolower($prod['nama_kategori'] ?? '')) ?>"
                    data-status="<?= $status_key ?>"
                    data-name="<?= htmlspecialchars(strtolower($prod['nama_produk'])) ?>"
                >

                    <div>

                        <!-- FOTO -->
                        <div
                            class="h-36 sm:h-40 <?= $gradientClass ?> relative flex items-center justify-center border-b border-slate-100 dark:border-slate-800 overflow-hidden"
                        >

                            <!-- KATEGORI -->
                            <span
                                class="absolute top-3 left-3 z-10 px-2.5 py-1 <?= $badgeClass ?> text-[10px] font-bold rounded-lg uppercase tracking-wider border"
                            >
                                <?= htmlspecialchars($prod['nama_kategori'] ?? 'Tanpa Kategori') ?>
                            </span>


                            <!-- STATUS -->
                            <span
                                class="absolute top-3 right-3 z-10 px-2.5 py-1 <?= $status_badge ?> text-[10px] font-bold rounded-full"
                            >
                                <?= ((int)$prod['aktif'] === 1) ? 'AKTIF' : 'NONAKTIF' ?>
                            </span>


                            <div class="w-full h-full flex items-center justify-center relative">

                                <?php if ($foto): ?>

                                    <img
                                        src="<?= htmlspecialchars($foto) ?>"
                                        alt="<?= htmlspecialchars($prod['nama_produk']) ?>"
                                        class="w-full h-full object-cover"
                                    >

                                <?php else: ?>

                                    <div
                                        class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-white dark:bg-slate-800 shadow-md flex items-center justify-center <?= $iconClass ?> text-xl sm:text-2xl group-hover:scale-110 transition duration-300"
                                    >
                                        <i class="fa-solid <?= $icon ?>"></i>
                                    </div>

                                <?php endif; ?>

                            </div>

                        </div>


                        <!-- DETAIL -->
                        <div class="p-4 sm:p-5 space-y-1">

                            <h3 class="font-bold text-slate-900 dark:text-white text-sm sm:text-base">
                                <?= htmlspecialchars($prod['nama_produk']) ?>
                            </h3>

                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                <?= htmlspecialchars(
                                    $prod['deskripsi'] ?: 'Tidak ada deskripsi.'
                                ) ?>
                            </p>

                            <?php if ($stok_manual): ?>
                                <span class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 text-[10px] font-bold">
                                    <i class="fa-solid fa-pen-to-square"></i> Catat Manual
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-300 text-[10px] font-bold">
                                    <i class="fa-solid fa-wand-magic-sparkles"></i> Otomatisasi
                                </span>
                            <?php endif; ?>

                        </div>

                    </div>


                    <!-- =================================================
                         FOOTER CARD
                    ================================================== -->

                    <div
                        class="p-4 sm:p-5 pt-0 flex items-end justify-between gap-3 border-t border-slate-100 dark:border-slate-800/60 mt-4"
                    >

                        <!-- HARGA -->
                        <div class="min-w-0">

                            <span class="text-[10px] text-slate-400 uppercase tracking-wider block">
                                Harga Jual
                            </span>

                            <span class="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white">
                                Rp <?= number_format($prod['harga_jual'], 0, ',', '.') ?>
                            </span>

                        </div>


                        <!-- STOK -->
                        <div class="text-right min-w-0">

                            <span class="text-[10px] text-slate-400 uppercase tracking-wider block">
                                Stok Tersedia
                            </span>

                            <span class="text-xs font-bold <?= $stok_color ?>">

                                <?= rtrim(
                                    rtrim(
                                        number_format(
                                            $stok_real,
                                            2,
                                            ',',
                                            '.'
                                        ),
                                        '0'
                                    ),
                                    ','
                                ) ?>

                                <?= htmlspecialchars($prod['satuan']) ?>

                                ·

                                <span
                                    class="<?= $stok_real <= 0
                                        ? 'text-red-500'
                                        : (
                                            $stok_real <= 5
                                            ? 'text-amber-500'
                                            : 'text-emerald-600 dark:text-emerald-400'
                                        )
                                    ?>"
                                >
                                    <?= $stok_label ?>
                                </span>

                            </span>

                        </div>


                        <!-- ACTION -->
                        <div class="flex items-center gap-1 shrink-0">

                            <?php if ($stok_manual): ?>
                                <!-- CATAT STOK (produk Catat Manual) -->
                                <button
                                    type="button"
                                    onclick="openModalCatatStok(<?= $catat_json ?>)"
                                    class="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 hover:bg-emerald-100 dark:hover:bg-emerald-950 text-emerald-600 dark:text-emerald-400 transition"
                                    title="Catat Stok"
                                >
                                    <i class="fa-solid fa-clipboard-list text-xs"></i>
                                </button>
                            <?php endif; ?>

                            <!-- EDIT -->
                            <button
                                type="button"
                                onclick="openModalEditProduk(<?= $produk_json ?>, <?= $resep_json ?>)"
                                class="p-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-950 text-slate-600 dark:text-slate-300 hover:text-indigo-600 transition"
                                title="Edit Produk"
                            >
                                <i class="fa-solid fa-pen text-xs"></i>
                            </button>


                            <!-- HAPUS -->
                            <form
                                action="../../../../process/produk-inventaris/produk_process.php"
                                method="POST"
                                onsubmit="return confirmHapusProduk('<?= htmlspecialchars(addslashes($prod['nama_produk'])) ?>')"
                            >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="hapus_produk"
                                >

                                <input
                                    type="hidden"
                                    name="produk_id"
                                    value="<?= (int)$prod['id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="toko_id"
                                    value="<?= (int)$active_toko_id ?>"
                                >

                                <button
                                    type="submit"
                                    class="p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/30 hover:bg-rose-100 dark:hover:bg-rose-950/60 text-rose-500 hover:text-rose-700 transition"
                                    title="Hapus Produk"
                                >
                                    <i class="fa-solid fa-trash text-xs"></i>
                                </button>

                            </form>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>


    <!-- HASIL FILTER KOSONG -->
    <div
        id="empty-filter-result"
        class="hidden py-12 text-center text-slate-400 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800"
    >

        <i class="fa-solid fa-magnifying-glass text-4xl mb-3 text-slate-300 dark:text-slate-700"></i>

        <p class="text-sm">
            Produk yang dicari tidak ditemukan.
        </p>

    </div>

</main>


<!-- =========================================================
     MODAL TAMBAH PRODUK
========================================================= -->

<div
    id="modal-tambah-produk"
    class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 overflow-y-auto"
>

    <div
        class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden my-auto"
    >

        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">

            <h3 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">

                <i class="fa-solid fa-box-open text-indigo-600 dark:text-indigo-400"></i>

                Form Tambah Produk Baru

            </h3>

            <button
                type="button"
                onclick="closeModalTambahProduk()"
                class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1"
            >
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>

        </div>


        <form
            action="../../../../process/produk-inventaris/produk_process.php"
            method="POST"
            enctype="multipart/form-data"
            class="flex-1 overflow-y-auto p-6 space-y-4 no-scrollbar"
        >

            <input type="hidden" name="action" value="tambah_produk">

            <input
                type="hidden"
                name="toko_id"
                value="<?= (int)$active_toko_id ?>"
            >


            <!-- NAMA + FOTO -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">

                <div class="sm:col-span-2 space-y-1">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Nama Produk
                        <span class="text-rose-500">*</span>
                    </label>

                    <input
                        type="text"
                        name="nama_produk"
                        required
                        placeholder="Contoh: Nasi Goreng Spesial"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none"
                    >

                </div>


                <div class="space-y-1">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Foto Produk
                    </label>

                    <input
                        type="file"
                        name="foto_produk"
                        accept="image/*"
                        class="w-full text-xs text-slate-500 file:mr-2 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 dark:file:bg-indigo-950 dark:file:text-indigo-400 hover:file:bg-indigo-100"
                    >

                </div>

            </div>


            <!-- KATEGORI -->
            <div class="space-y-1">

                <div class="flex items-center justify-between">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Kategori
                    </label>

                    <button
                        type="button"
                        onclick="openModalTambahKategori()"
                        class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline flex items-center gap-1"
                    >
                        <i class="fa-solid fa-circle-plus"></i>
                        Tambah Kategori Baru
                    </button>

                </div>


                <select
                    name="kategori_id"
                    id="select-kategori"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none"
                >

                    <option value="">
                        -- Pilih Kategori --
                    </option>

                    <?php foreach ($kategori_list as $kat): ?>

                        <option value="<?= (int)$kat['id'] ?>">
                            <?= htmlspecialchars($kat['nama_kategori']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- HARGA + SATUAN -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                <div class="space-y-1">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Harga Jual (Rp)
                        <span class="text-rose-500">*</span>
                    </label>

                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        name="harga_jual"
                        required
                        placeholder="0"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none" data-rupiah="desimal">

                </div>


                <div class="space-y-1">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Satuan Jual
                        <span class="text-rose-500">*</span>
                    </label>

                    <input type="text" name="satuan" required maxlength="50" list="daftar-satuan-produk" value="piring" autocomplete="off" placeholder="piring, gelas, pcs, botol..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none">

                </div>

            </div>


            <!-- DESKRIPSI -->
            <div class="space-y-1">

                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                    Deskripsi Ringkas
                </label>

                <textarea
                    name="deskripsi"
                    rows="2"
                    placeholder="Tulis catatan atau rincian menu..."
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none"
                ></textarea>

            </div>


            <!-- CARA STOK (dipilih paling awal) -->
            <div class="p-4 rounded-2xl bg-indigo-50/50 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/40 space-y-3">

                <label class="text-xs font-bold text-indigo-900 dark:text-indigo-300 block">
                    Cara Stok Produk
                </label>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                    <label class="flex items-start gap-2 p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">
                        <input type="radio" name="mode_stok" value="otomatis" checked onclick="toggleCaraStok('otomatis')" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                        <span>
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-100 block">Otomatisasi</span>
                            <span class="text-[10px] text-slate-500 dark:text-slate-400">Terhubung ke bahan baku yang dijual (Produk Kelontong / Jadi) atau ke resep. Stok dihitung dan berkurang otomatis saat terjual.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2 p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">
                        <input type="radio" name="mode_stok" value="catat_sendiri" onclick="toggleCaraStok('catat_sendiri')" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                        <span>
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-100 block">Catat Manual</span>
                            <span class="text-[10px] text-slate-500 dark:text-slate-400">Tidak terhubung ke apa pun (tanpa bahan baku dan resep). Stok dicatat sendiri.</span>
                        </span>
                    </label>

                </div>

                <!-- CATAT MANUAL -->
                <div id="section-stok-manual" class="hidden space-y-2 pt-1">

        <label class="text-xs font-semibold text-slate-600 dark:text-slate-400">
            Stok Awal
        </label>
        <input type="number" name="stok_awal" min="0" step="1" value="0" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none">

                    <p class="text-[10px] text-slate-400">
                        Tanpa relasi ke bahan mana pun, jadi stok tidak berkurang kecuali saat produk terjual atau kamu mencatatnya.
                    </p>
                </div>

                <!-- OTOMATISASI -->
                <div id="section-otomatis" class="space-y-3">

                <label class="text-xs font-bold text-indigo-900 dark:text-indigo-300 block">
                    Stok otomatis dari
                </label>


                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                    <label class="flex items-center gap-2 p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">

                        <input
                            type="radio"
                            name="pakai_resep"
                            value="tidak"
                            checked
                            onclick="toggleSectionStok('tidak')"
                            class="text-indigo-600 focus:ring-indigo-500"
                        >

                        <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">
                            Produk Kelontong / Jadi (jual bahan baku langsung, tanpa resep)
                        </span>

                    </label>


                    <label class="flex items-center gap-2 p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">

                        <input
                            type="radio"
                            name="pakai_resep"
                            value="ya"
                            onclick="toggleSectionStok('ya')"
                            class="text-indigo-600 focus:ring-indigo-500"
                        >

                        <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">
                            Resep (campuran bahan baku)
                        </span>

                    </label>

                </div>


                <!-- PRODUK JADI (jual bahan baku langsung) -->
                <div
                    id="section-barang-jadi"
                    class="space-y-2 pt-2"
                >

                    <div class="flex items-center justify-between">

                        <label class="text-xs font-semibold text-slate-600 dark:text-slate-400">
                            Pilih Bahan Baku yang Dijual
                        </label>

                        <button
                            type="button"
                            onclick="openModalTambahBahan('jual')"
                            class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline"
                        >
                            + Bahan Baku Baru
                        </button>

                    </div>


                    <select
                        name="bahan_baku_id"
                        id="select-barang-jadi"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none"
                    >

                        <option value="">
                            -- Pilih Bahan Baku --
                        </option>

                        <?php foreach ($bahan_jual_list as $bj): ?>

                            <option value="<?= (int)$bj['id'] ?>">
                                <?= htmlspecialchars($bj['nama_item']) ?>
                                (Tersedia:
                                <?= (float)\App\Services\ProdukInventaris\KetersediaanService::stokBahanTersedia($graf_stok, (int)$bj['id']) ?>
                                <?= htmlspecialchars($bj['satuan']) ?><?= isset($bahan_beresep_ids[(int)$bj['id']]) ? ', beresep' : '' ?>)
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <p class="text-[10px] text-slate-400">
                        Stok produk mengikuti stok bahan baku ini secara otomatis (bahan yang punya resep ikut dibuat otomatis bila kurang).
                    </p>

                </div>


                <!-- RESEP -->
                <div
                    id="section-resep"
                    class="hidden space-y-3 pt-2"
                >

                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">

                        <span class="text-xs font-bold text-slate-700 dark:text-slate-300">
                            Komposisi Bahan Baku (Resep)
                        </span>

                        <button
                            type="button"
                            onclick="openModalTambahBahan('resep')"
                            class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline"
                        >
                            + Bahan Baku Baru
                        </button>
                    </div>


                    <div
                        id="resep-items-container"
                        class="space-y-2"
                    >

                        <div class="resep-row border border-slate-200 dark:border-slate-700 rounded-2xl p-3 sm:p-4 space-y-3">

                            <!-- Tata letak ramah HP (26-11-2026): sama dengan baris tambahan yang dibuat JS (createResepRow di assets/js/halaman-owner/produk.php) -->
                            <div class="flex items-end gap-2">

                                <div class="flex-1 min-w-0">

                                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">
                                        Bahan Baku
                                    </label>

                                    <select
                                        name="resep_bahan_id[]"
                                        onchange="handleBahanChange(this)"
                                        class="w-full min-w-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs text-slate-700 dark:text-slate-200 select-bahan-mentah"
                                    >

                                        <option value="">
                                            -- Pilih Bahan Baku --
                                        </option>

                                        <?php foreach ($bahan_resep_list as $bm): ?>

                                        <?php
                                        $bmKonversi = $konversi_bahan_map[(int)$bm['id']] ?? [];
                                        ?>

                                        <option
                                            value="<?= (int)$bm['id'] ?>"
                                            data-satuan-stok="<?= htmlspecialchars($bm['satuan'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-konversi="<?= htmlspecialchars(
                                                json_encode(
                                                    $bmKonversi,
                                                    JSON_UNESCAPED_UNICODE |
                                                    JSON_HEX_TAG |
                                                    JSON_HEX_APOS |
                                                    JSON_HEX_AMP |
                                                    JSON_HEX_QUOT
                                                ),
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>"
                                        >
                                            <?= htmlspecialchars($bm['nama_item'], ENT_QUOTES, 'UTF-8') ?>
                                            (<?= htmlspecialchars($bm['satuan'], ENT_QUOTES, 'UTF-8') ?><?= isset($bahan_beresep_ids[(int)$bm['id']]) ? ', beresep' : '' ?>)
                                        </option>

                                    <?php endforeach; ?>

                                    </select>

                                </div>

                                <button
                                    type="button"
                                    onclick="removeResepRow(this)"
                                    class="shrink-0 w-10 h-10 flex items-center justify-center text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-xl transition"
                                    title="Hapus bahan"
                                    aria-label="Hapus bahan"
                                >
                                    <i class="fa-solid fa-trash text-xs"></i>
                                </button>

                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                                <div class="min-w-0">

                                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">
                                        Jumlah Dasar
                                    </label>

                                    <div class="flex gap-2">

                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            inputmode="decimal"
                                            name="resep_jumlah[]"
                                            placeholder="Jumlah"
                                            class="flex-1 min-w-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs resep-jumlah-dasar"
                                        >

                                        <input
                                            type="text"
                                            name="resep_satuan[]"
                                            readonly
                                            placeholder="Satuan"
                                            class="w-20 shrink-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 text-xs resep-satuan-dasar"
                                        >

                                    </div>

                                </div>

                                <div class="min-w-0">

                                    <span class="block text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">
                                        Konversi
                                    </span>

                                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 min-h-[2.5rem]">

                                        <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer">

                                            <input
                                                type="hidden"
                                                name="resep_konversi_aktif[]"
                                                value="0"
                                                class="resep-konversi-hidden"
                                            >

                                            <input
                                                type="checkbox"
                                                value="1"
                                                class="resep-konversi-check rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                                onchange="toggleKonversiRow(this)"
                                            >

                                            Gunakan Konversi

                                        </label>

                                        <button
                                            type="button"
                                            onclick="openModalKonversiBahan(this)"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-indigo-50 dark:bg-indigo-950/30 text-indigo-600 dark:text-indigo-400 hover:bg-indigo-100 dark:hover:bg-indigo-950/50 text-[10px] font-bold whitespace-nowrap transition"
                                            title="Tambah / atur konversi bahan"
                                        >
                                            <i class="fa-solid fa-scale-balanced"></i> Atur Konversi
                                        </button>

                                    </div>

                                </div>

                            </div>

                            <div class="resep-konversi-area hidden grid grid-cols-2 gap-2">

                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    inputmode="decimal"
                                    name="resep_konversi_jumlah[]"
                                    placeholder="Jumlah konversi"
                                    class="w-full min-w-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs resep-konversi-jumlah"
                                    oninput="hitungJumlahDasarDariKonversi(this)"
                                >

                                <select
                                    name="resep_konversi_satuan[]"
                                    class="w-full min-w-0 px-3 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs resep-konversi-satuan"
                                    onchange="hitungJumlahDasarDariKonversi(this)"
                                >

                                    <option value="">
                                        -- Pilih Satuan --
                                    </option>

                                </select>

                            </div>

                        </div>

                    </div>


                    <button
                        type="button"
                        onclick="addResepRow()"
                        class="w-full py-2 border-2 border-dashed border-indigo-200 dark:border-indigo-900 rounded-xl text-indigo-600 dark:text-indigo-400 text-xs font-bold hover:bg-indigo-50/50 transition"
                    >
                        + Tambah Baris Bahan
                    </button>

                </div>

                </div>

            </div>


            <!-- BUTTON -->
            <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-3">

                <button
                    type="button"
                    onclick="closeModalTambahProduk()"
                    class="px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold hover:bg-slate-100 transition"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md transition"
                >
                    Simpan Produk
                </button>

            </div>

        </form>

    </div>

</div>


<!-- =========================================================
     MODAL EDIT PRODUK
========================================================= -->

<div
    id="modal-edit-produk"
    class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4 overflow-y-auto"
>

    <div
        class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden my-auto"
    >

        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">

            <h3 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">

                <i class="fa-solid fa-pen-to-square text-indigo-600 dark:text-indigo-400"></i>

                Edit Isian Produk

            </h3>

            <button
                type="button"
                onclick="closeModalEditProduk()"
                class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1"
            >
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>

        </div>


        <form
            action="../../../../process/produk-inventaris/produk_process.php"
            method="POST"
            enctype="multipart/form-data"
            class="flex-1 overflow-y-auto p-6 space-y-4 no-scrollbar"
        >

            <input type="hidden" name="action" value="edit_produk">

            <input
                type="hidden"
                name="toko_id"
                value="<?= (int)$active_toko_id ?>"
            >

            <input
                type="hidden"
                name="produk_id"
                id="edit-produk-id"
            >


            <!-- NAMA + FOTO -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">

                <div class="sm:col-span-2 space-y-1">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Nama Produk
                    </label>

                    <!-- K9: nama tidak bisa diubah setelah produk dibuat (teks saja, tidak dikirim). -->
                    <div id="edit-nama-produk" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-800/60 text-xs sm:text-sm font-semibold text-slate-700 dark:text-slate-200 break-words"></div>

                </div>


                <div class="space-y-1">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Ganti Foto (Opsional)
                    </label>

                    <input
                        type="file"
                        name="foto_produk"
                        accept="image/*"
                        class="w-full text-xs text-slate-500 file:mr-2 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 dark:file:bg-indigo-950 dark:file:text-indigo-400 hover:file:bg-indigo-100"
                    >

                </div>

            </div>


            <!-- KATEGORI + STATUS -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                <div class="space-y-1">

                    <div class="flex items-center justify-between gap-2">

                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                            Kategori
                        </label>

                        <button
                            type="button"
                            onclick="openModalTambahKategori()"
                            class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline flex items-center gap-1"
                        >
                            <i class="fa-solid fa-circle-plus"></i>
                            Tambah Kategori Baru
                        </button>

                    </div>

                    <select
                        name="kategori_id"
                        id="edit-kategori-id"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none"
                    >

                        <option value="">
                            -- Pilih Kategori --
                        </option>

                        <?php foreach ($kategori_list as $kat): ?>

                            <option value="<?= (int)$kat['id'] ?>">
                                <?= htmlspecialchars($kat['nama_kategori']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="space-y-1">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Status Produk
                    </label>

                    <select
                        name="aktif"
                        id="edit-aktif"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none"
                    >

                        <option value="1">
                            Aktif (Tampil)
                        </option>

                        <option value="0">
                            Nonaktif (Sembunyikan)
                        </option>

                    </select>

                </div>

            </div>


            <!-- HARGA + SATUAN -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                <div class="space-y-1">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Harga Jual
                    </label>

                    <!-- K9: harga tidak bisa diubah setelah produk dibuat (teks saja, tidak dikirim). -->
                    <div id="edit-harga-jual" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-800/60 text-xs sm:text-sm font-semibold text-slate-700 dark:text-slate-200"></div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Nama dan harga produk tidak dapat diubah setelah dibuat.</p>

                </div>


                <div class="space-y-1">

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Satuan Jual
                        <span class="text-rose-500">*</span>
                    </label>

                    <input type="text" name="satuan" id="edit-satuan" required maxlength="50" list="daftar-satuan-produk" value="" autocomplete="off" placeholder="piring, gelas, pcs, botol..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none">

                </div>

            </div>


            <!-- DESKRIPSI -->
            <div class="space-y-1">

                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                    Deskripsi Ringkas
                </label>

                <textarea
                    name="deskripsi"
                    id="edit-deskripsi"
                    rows="2"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none"
                ></textarea>

            </div>


            <!-- CARA STOK (dipilih paling awal) -->
            <div class="p-4 rounded-2xl bg-indigo-50/50 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/40 space-y-3">

                <label class="text-xs font-bold text-indigo-900 dark:text-indigo-300 block">
                    Cara Stok Produk
                </label>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                    <label class="flex items-start gap-2 p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">
                        <input type="radio" name="mode_stok" value="otomatis" id="edit-mode-stok-otomatis" checked onclick="toggleEditCaraStok('otomatis')" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                        <span>
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-100 block">Otomatisasi</span>
                            <span class="text-[10px] text-slate-500 dark:text-slate-400">Terhubung ke bahan baku yang dijual (Produk Kelontong / Jadi) atau ke resep. Stok dihitung dan berkurang otomatis saat terjual.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2 p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">
                        <input type="radio" name="mode_stok" value="catat_sendiri" id="edit-mode-stok-catat" onclick="toggleEditCaraStok('catat_sendiri')" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                        <span>
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-100 block">Catat Manual</span>
                            <span class="text-[10px] text-slate-500 dark:text-slate-400">Tidak terhubung ke apa pun (tanpa bahan baku dan resep). Stok dicatat sendiri.</span>
                        </span>
                    </label>

                </div>

                <!-- CATAT MANUAL -->
                <div id="edit-section-stok-manual" class="hidden space-y-2 pt-1">

        <!-- mode manual: stok awal hanya diminta saat PINDAH dari otomatis -->
        <div id="edit-stok-manual-ubah" class="hidden space-y-1">
            <label class="text-xs font-semibold text-slate-600 dark:text-slate-400">
                Stok Awal (setelah pindah ke Catat Manual)
            </label>
            <input type="number" name="stok_awal" min="0" step="1" value="0" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none">
        </div>

        <p id="edit-stok-manual-info" class="hidden text-[11px] text-slate-500 dark:text-slate-400">
            Stok saat ini: <b id="edit-stok-manual-angka" class="text-slate-800 dark:text-slate-100">0</b>.
            Ubah stok lewat tombol <b>Catat Stok</b> pada kartu produk (tercatat di riwayat).
        </p>

                    <p class="text-[10px] text-slate-400">
                        Tanpa relasi ke bahan mana pun, jadi stok tidak berkurang kecuali saat produk terjual atau kamu mencatatnya.
                    </p>
                </div>

                <!-- OTOMATISASI -->
                <div id="edit-section-otomatis" class="space-y-3">

                <label class="text-xs font-bold text-indigo-900 dark:text-indigo-300 block">
                    Stok otomatis dari
                </label>


                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                    <label class="flex items-center gap-2 p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">

                        <input
                            type="radio"
                            name="pakai_resep"
                            id="edit-resep-tidak"
                            value="tidak"
                            onclick="toggleEditSectionStok('tidak')"
                            class="text-indigo-600 focus:ring-indigo-500"
                        >

                        <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">
                            Produk Kelontong / Jadi (jual bahan baku langsung, tanpa resep)
                        </span>

                    </label>


                    <label class="flex items-center gap-2 p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">

                        <input
                            type="radio"
                            name="pakai_resep"
                            id="edit-resep-ya"
                            value="ya"
                            onclick="toggleEditSectionStok('ya')"
                            class="text-indigo-600 focus:ring-indigo-500"
                        >

                        <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">
                            Resep (campuran bahan baku)
                        </span>

                    </label>

                </div>


                <!-- EDIT PRODUK JADI -->
                <div
                    id="edit-section-barang-jadi"
                    class="space-y-2 pt-2"
                >

                    <div class="flex items-center justify-between gap-2">

                        <label class="text-xs font-semibold text-slate-600 dark:text-slate-400">
                            Pilih Bahan Baku yang Dijual
                        </label>

                        <button
                            type="button"
                            onclick="openModalTambahBahan('jual')"
                            class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline"
                        >
                            + Bahan Baku Baru
                        </button>

                    </div>


                    <select
                        name="bahan_baku_id"
                        id="edit-select-barang-jadi"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none"
                    >

                        <option value="">
                            -- Pilih Bahan Baku --
                        </option>

                        <?php foreach ($bahan_jual_list as $bj): ?>

                            <option value="<?= (int)$bj['id'] ?>">
                                <?= htmlspecialchars($bj['nama_item']) ?>
                                (Tersedia:
                                <?= (float)\App\Services\ProdukInventaris\KetersediaanService::stokBahanTersedia($graf_stok, (int)$bj['id']) ?>
                                <?= htmlspecialchars($bj['satuan']) ?><?= isset($bahan_beresep_ids[(int)$bj['id']]) ? ', beresep' : '' ?>)
                            </option>

                        <?php endforeach; ?>

                    </select>


                    <p class="text-[10px] text-slate-400">
                        Stok produk mengikuti stok bahan baku ini secara otomatis (bahan yang punya resep ikut dibuat otomatis bila kurang).
                    </p>

                </div>


                <!-- EDIT RESEP -->
                <div
                    id="edit-section-resep"
                    class="hidden space-y-3 pt-2"
                >

                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">

                        <span class="text-xs font-bold text-slate-700 dark:text-slate-300">
                            Komposisi Bahan Baku (Resep)
                        </span>

                        <button
                            type="button"
                            onclick="openModalTambahBahan('resep')"
                            class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline"
                        >
                            + Bahan Baku Baru
                        </button>

                    </div>


                    <div
                        id="edit-resep-items-container"
                        class="space-y-2"
                    ></div>


                    <button
                        type="button"
                        onclick="addEditResepRow()"
                        class="w-full py-2 border-2 border-dashed border-indigo-200 dark:border-indigo-900 rounded-xl text-indigo-600 dark:text-indigo-400 text-xs font-bold hover:bg-indigo-50/50 transition"
                    >
                        + Tambah Baris Bahan
                    </button>

                </div>

                </div>

            </div>


            <!-- BUTTON -->
            <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-3">

                <button
                    type="button"
                    onclick="closeModalEditProduk()"
                    class="px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold hover:bg-slate-100 transition"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md transition"
                >
                    Update Perubahan
                </button>

            </div>

        </form>

    </div>

</div>


<!-- =========================================================
     MODAL TAMBAH KATEGORI
========================================================= -->

<div
    id="modal-tambah-kategori"
    class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[60] hidden flex items-center justify-center p-4"
>

    <div
        class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xl w-full max-w-md p-5 space-y-4"
    >

        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">

            <h4 class="font-bold text-slate-900 dark:text-white text-sm">
                Tambah Kategori Baru
            </h4>

            <button
                type="button"
                onclick="closeModalTambahKategori()"
                class="text-slate-400"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>


        <form
            id="form-quick-kategori"
            onsubmit="submitQuickKategori(event)"
            class="space-y-3"
        >

            <input
                type="hidden"
                name="action"
                value="tambah_kategori_quick"
            >

            <input
                type="hidden"
                name="toko_id"
                value="<?= (int)$active_toko_id ?>"
            >


            <div>

                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                    Nama Kategori
                </label>

                <input
                    type="text"
                    name="nama_kategori"
                    required
                    placeholder="Contoh: Makanan Utama, Minuman"
                    class="w-full px-3 py-2 mt-1 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs focus:ring-2 focus:ring-indigo-500 outline-none"
                >

            </div>


            <div class="flex justify-end gap-2 pt-2">

                <button
                    type="button"
                    onclick="closeModalTambahKategori()"
                    class="px-3 py-2 text-xs font-semibold text-slate-500"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    class="px-4 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl"
                >
                    Simpan
                </button>

            </div>

        </form>

    </div>

</div>


<!-- =========================================================
     MODAL TAMBAH BAHAN
========================================================= -->

<div
    id="modal-tambah-bahan"
    class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[70] hidden flex items-center justify-center p-4"
>

    <div
        class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xl w-full max-w-md p-5 space-y-4"
    >

        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">

            <h4
                class="font-bold text-slate-900 dark:text-white text-sm"
                id="title-modal-bahan"
            >
                Tambah Bahan Baku
            </h4>

            <button
                type="button"
                onclick="closeModalTambahBahan()"
                class="text-slate-400"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>


        <form
            id="form-quick-bahan"
            onsubmit="submitQuickBahan(event)"
            class="space-y-3"
        >

            <input
                type="hidden"
                name="action"
                value="tambah_bahan_quick"
            >

            <input
                type="hidden"
                name="toko_id"
                value="<?= (int)$active_toko_id ?>"
            >


            <div>

                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                    Nama Item
                </label>

                <input
                    type="text"
                    name="nama_item"
                    required
                    placeholder="Contoh: Beras, Telur, Kerupuk"
                    class="w-full px-3 py-2 mt-1 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs focus:ring-2 focus:ring-indigo-500 outline-none"
                >

            </div>


            <div class="grid grid-cols-2 gap-2">

                <div>

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Stok Awal
                    </label>

                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        name="stok"
                        required
                        value="0"
                        class="w-full px-3 py-2 mt-1 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs focus:ring-2 focus:ring-indigo-500 outline-none"
                    >

                </div>


                <div>

                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                        Satuan
                    </label>

                    <!-- Satuan dipilih dari daftar (sama dengan halaman Bahan Baku), bukan diketik -->
                    <select
                        name="satuan"
                        class="w-full px-3 py-2 mt-1 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs focus:ring-2 focus:ring-indigo-500 outline-none"
                    >
                        <?php foreach (\App\Services\ProdukInventaris\SatuanService::satuanResepList() as $val => $label): ?>
                            <option value="<?= htmlspecialchars($val) ?>" <?= $val === 'gram' ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                </div>

            </div>


            <!-- PUNYA RESEP? Ya = setelah bahan tersimpan, modal resep dibuka untuk mengisi komponennya -->
            <div class="p-3 rounded-2xl bg-amber-50/60 dark:bg-amber-950/20 border border-amber-100 dark:border-amber-900/40 space-y-2">

                <p class="text-xs font-bold text-slate-700 dark:text-slate-300">
                    Apakah bahan baku ini punya resep?
                </p>

                <div class="grid grid-cols-2 gap-2">

                    <label class="flex items-center gap-2 p-2.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">
                        <input type="radio" name="punya_resep" value="ya" onchange="perbaruiTombolBahanQuick()" class="text-indigo-600 focus:ring-indigo-500">
                        <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">Ya, punya resep</span>
                    </label>

                    <label class="flex items-center gap-2 p-2.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer">
                        <input type="radio" name="punya_resep" value="tidak" checked onchange="perbaruiTombolBahanQuick()" class="text-indigo-600 focus:ring-indigo-500">
                        <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">Tidak</span>
                    </label>

                </div>

                <p class="text-[10px] text-slate-500 dark:text-slate-400">
                    Ya: setelah bahan tersimpan, form resep terbuka untuk mengisi komponen dan takarannya.
                </p>

            </div>


            <div class="flex justify-end gap-2 pt-2">

                <button
                    type="button"
                    onclick="closeModalTambahBahan()"
                    class="px-3 py-2 text-xs font-semibold text-slate-500"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    class="px-4 py-2 bg-indigo-600 text-white text-xs font-bold rounded-xl"
                >
                    <span id="teks-simpan-bahan-quick">Simpan Item</span>
                </button>

            </div>

        </form>

    </div>

</div>


<!-- =========================================================
     MODAL RESEP BAHAN BAKU BARU (modal kedua)
     Dibuka setelah bahan baru tersimpan dan dijawab "punya resep". Logika: assets/js/halaman-owner/produk.php.
     Daftar komponen disalin dari #sumber-komponen-resep (semua bahan aktif, termasuk bahan baru).
========================================================= -->

<select id="sumber-komponen-resep" class="hidden" tabindex="-1" aria-hidden="true">
    <option value="">-- Pilih Bahan --</option>

    <?php foreach ($bahan_resep_list as $bm): ?>

        <option value="<?= (int)$bm['id'] ?>" data-satuan="<?= htmlspecialchars($bm['satuan'], ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars($bm['nama_item'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($bm['satuan'], ENT_QUOTES, 'UTF-8') ?>)
        </option>

    <?php endforeach; ?>
</select>

<div
    id="modal-resep-bahan"
    class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[65] hidden flex items-center justify-center p-4"
>

    <div class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xl w-full max-w-lg p-5 space-y-4">

        <div class="flex items-center justify-between gap-3 border-b border-slate-100 dark:border-slate-800 pb-3">

            <div class="min-w-0">

                <h4 class="font-bold text-slate-900 dark:text-white text-sm">
                    Isi Resep Bahan Baku
                </h4>

                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                    Untuk: <b id="resep-nama-bahan" class="text-slate-700 dark:text-slate-200"></b>
                </p>

            </div>

            <button
                type="button"
                onclick="lewatiResepBahan()"
                class="text-slate-400 hover:text-slate-600 p-1 shrink-0"
                aria-label="Tutup"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>


        <form
            id="form-resep-bahan"
            onsubmit="submitResepBahan(event)"
            class="space-y-4"
        >

            <input type="hidden" name="action" value="simpan_resep_bahan">

            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">

            <input type="hidden" name="id" id="resep-bahan-id" value="0">


            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                Bahan baku sudah tersimpan. Isi komponen yang dipakai untuk 1 batch. Bila stok bahan ini kurang saat terjual, sistem membuat batch dari komponennya otomatis.
            </p>


            <div>

                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                    Hasil per 1 batch (<span id="resep-hasil-satuan">satuan</span>)
                </label>

                <input
                    type="number"
                    name="hasil_per_produksi"
                    id="resep-hasil"
                    step="0.01"
                    min="0.01"
                    required
                    placeholder="Contoh: 2000"
                    class="w-full px-3 py-2 mt-1 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none"
                >

            </div>


            <div class="space-y-2">

                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">

                    <span class="text-xs font-bold text-indigo-900 dark:text-indigo-300">
                        Bahan untuk 1 batch
                    </span>

                    <div class="flex items-center gap-3">

                        <button
                            type="button"
                            onclick="openModalTambahBahan('komponen')"
                            class="text-[11px] font-bold text-emerald-600 dark:text-emerald-400 hover:underline"
                        >
                            + Bahan Baku Baru
                        </button>

                        <button
                            type="button"
                            onclick="buatBarisKomponen()"
                            class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline"
                        >
                            + Tambah Baris
                        </button>

                    </div>

                </div>


                <div
                    id="resep-komponen-container"
                    class="space-y-2"
                ></div>


                <p class="text-[10px] text-slate-400">
                    Jumlah ditulis dalam satuan bahan (tampil di sebelah angka). Satu bahan hanya boleh muncul sekali, dan resep tidak boleh melingkar.
                </p>

            </div>


            <div class="flex flex-wrap justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">

                <button
                    type="button"
                    onclick="lewatiResepBahan()"
                    class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 transition"
                >
                    Lewati (tanpa resep)
                </button>

                <button
                    type="submit"
                    id="btn-simpan-resep-bahan"
                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md transition"
                >
                    Simpan Resep
                </button>

            </div>

        </form>

    </div>

</div>


<!-- MODAL KONVERSI BAHAN -->
<div id="modal-konversi-bahan" class="hidden fixed inset-0 z-[80] bg-black/50 p-4 flex items-center justify-center">
    <div class="max-h-[92dvh] overflow-y-auto w-full max-w-md bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-800 p-5">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white">Buat Konversi Bahan</h3>
                <p id="konversi-bahan-nama" class="text-xs text-slate-500 mt-1"></p>
            </div>
            <button type="button" onclick="closeModalKonversiBahan()" class="p-2 text-slate-400 hover:text-slate-700">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form id="form-konversi-bahan" onsubmit="submitKonversiBahan(event)">
            <input type="hidden" name="action" value="simpan_konversi_bahan">
            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
            <input type="hidden" name="bahan_baku_id" id="konversi-bahan-id" value="">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="text-[10px] font-bold text-slate-500">Jumlah Dasar</label>
                    <input type="number" name="jumlah_asal" step="0.0001" min="0.0001" required class="w-full px-3 py-2 rounded-xl border bg-white dark:bg-slate-800 text-xs" placeholder="5">
                </div>
                <div>
                    <label class="text-[10px] font-bold text-slate-500">Satuan Dasar</label>
                    <input type="text" name="satuan_asal" id="konversi-satuan-asal" readonly class="w-full px-3 py-2 rounded-xl border bg-slate-100 dark:bg-slate-700 text-xs">
                </div>
                <div>
                    <label class="text-[10px] font-bold text-slate-500">Jumlah Tujuan</label>
                    <input type="number" name="jumlah_tujuan" value="1" step="0.0001" min="0.0001" required class="w-full px-3 py-2 rounded-xl border bg-white dark:bg-slate-800 text-xs">
                </div>
                <div>
                    <label class="text-[10px] font-bold text-slate-500">Satuan Tujuan</label>
                    <select name="satuan_tujuan" id="konversi-satuan-tujuan" required class="w-full px-3 py-2 rounded-xl border bg-white dark:bg-slate-800 text-xs"></select>
                </div>
            </div>
            <p class="mt-3 text-[10px] text-slate-400">Contoh: 5 gram = 1 sendok teh.</p>
            <div class="flex justify-end gap-2 mt-5">
                <button type="button" onclick="closeModalKonversiBahan()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-500">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold">Simpan Konversi</button>
            </div>
        </form>
    </div>
</div>

<!-- =========================================================
     MODAL CATAT STOK (produk "Catat Manual")
========================================================= -->

<div
    id="modal-catat-stok-produk"
    class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[60] hidden flex items-center justify-center p-4"
>
    <div class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xl w-full max-w-md p-5 space-y-4">

        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
            <h4 id="cs-judul" class="font-bold text-slate-900 dark:text-white text-sm">Catat Stok</h4>
            <button type="button" onclick="closeModalCatatStok()" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form action="../../../../process/produk-inventaris/produk_process.php" method="POST" class="space-y-4">

            <input type="hidden" name="action" value="catat_stok_produk">
            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
            <input type="hidden" name="produk_id" id="cs-produk-id" value="0">

            <div class="grid grid-cols-3 gap-2">
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer text-xs font-semibold text-slate-700 dark:text-slate-200">
                    <input type="radio" name="jenis" value="masuk" checked onclick="hitungCatatStok()" class="text-emerald-600 focus:ring-emerald-500">
                    Tambah
                </label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer text-xs font-semibold text-slate-700 dark:text-slate-200">
                    <input type="radio" name="jenis" value="keluar" onclick="hitungCatatStok()" class="text-emerald-600 focus:ring-emerald-500">
                    Kurangi
                </label>
                <label class="flex items-center gap-2 p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer text-xs font-semibold text-slate-700 dark:text-slate-200">
                    <input type="radio" name="jenis" value="atur" onclick="hitungCatatStok()" class="text-emerald-600 focus:ring-emerald-500">
                    Atur
                </label>
            </div>

            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                    Jumlah (<span id="cs-satuan">porsi</span>)
                </label>
                <input
                    type="number"
                    name="jumlah"
                    id="cs-jumlah"
                    min="0"
                    step="1"
                    value="1"
                    required
                    oninput="hitungCatatStok()"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none dark:text-white mt-1"
                >
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                    Stok sekarang: <b id="cs-stok-lama">0</b>
                    &rarr; menjadi <b id="cs-stok-baru" class="text-emerald-600 dark:text-emerald-400">0</b>
                </p>
                <p id="cs-peringatan" class="hidden text-[11px] text-rose-600 dark:text-rose-400 font-semibold mt-1"></p>
            </div>

            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Keterangan (opsional)</label>
                <input
                    type="text"
                    name="keterangan"
                    maxlength="150"
                    placeholder="Contoh: hasil masak pagi"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none dark:text-white mt-1"
                >
            </div>

            <p class="text-[10px] text-slate-400">
                Tambah / Kurangi mengubah stok sebesar jumlah. Atur menetapkan stok menjadi jumlah itu. Semua tercatat di riwayat stok.
            </p>

            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeModalCatatStok()" class="px-4 py-2.5 text-xs font-semibold text-slate-500">Batal</button>
                <button type="submit" id="cs-submit" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold rounded-xl">
                    Catat Stok
                </button>
            </div>

        </form>
    </div>
</div>


<!-- JS -->
<script src="../../../../assets/js/halaman-owner/produk.php"></script>


<datalist id="daftar-satuan-produk">
<?php foreach (['piring', 'gelas', 'mangkok', 'porsi', 'pcs', 'botol', 'bungkus', 'bks', 'kaleng', 'dus', 'kg', 'liter'] as $sat_saran): ?><option value="<?= htmlspecialchars($sat_saran) ?>"><?php endforeach; ?>
</datalist>
<?php impor_inventaris_modal(); ?>
<?php require_once __DIR__ . '/../../../../include/halaman-owner/footer.php'; ?>