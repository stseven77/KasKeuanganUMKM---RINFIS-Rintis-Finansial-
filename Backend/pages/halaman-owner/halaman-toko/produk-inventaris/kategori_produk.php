<?php
// pages/halaman-owner/kategori_produk.php

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../include/halaman-owner/halaman-toko/impor_inventaris.php';

// Verifikasi toko aktif terikat
if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!'); window.location.href='../dashboard.php';</script>";
    exit;
}

/*
|--------------------------------------------------------------------------
| Helper Warna
|--------------------------------------------------------------------------
| Database lama bisa menyimpan:
| - #4F46E5
| - orange
| - blue
| - green
| - amber
| - rose
| - indigo
|
| Data database TIDAK diubah.
| Fungsi ini hanya mengubahnya menjadi HEX saat ditampilkan.
|--------------------------------------------------------------------------
*/
function kategoriColorToHex($color)
{
    $color = trim((string)$color);

    if ($color === '') {
        return '#4F46E5';
    }

    // HEX 3 digit
    if (preg_match('/^#[0-9a-fA-F]{3}$/', $color)) {
        $color = strtoupper($color);

        return sprintf(
            '#%s%s%s%s%s%s',
            $color[1],
            $color[1],
            $color[2],
            $color[2],
            $color[3],
            $color[3]
        );
    }

    // HEX 6 digit
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        return strtoupper($color);
    }

    /*
     * Warna lama berdasarkan nama.
     * Nilai di database tetap nama aslinya.
     */
    $colors = [
        'indigo' => '#4F46E5',
        'blue'   => '#2563EB',
        'green'  => '#059669',
        'emerald'=> '#059669',
        'amber'  => '#D97706',
        'orange' => '#EA580C',
        'rose'   => '#E11D48',

        // Beberapa kemungkinan nama lama
        'red'    => '#DC2626',
        'yellow' => '#EAB308',
        'lime'   => '#65A30D',
        'teal'   => '#0D9488',
        'cyan'   => '#0891B2',
        'sky'    => '#0284C7',
        'violet' => '#7C3AED',
        'purple' => '#9333EA',
        'pink'   => '#DB2777',
        'slate'  => '#475569',
        'gray'   => '#6B7280',
        'grey'   => '#6B7280',
    ];

    $key = strtolower($color);

    return $colors[$key] ?? '#4F46E5';
}

/*
|--------------------------------------------------------------------------
| Normalisasi Ikon
|--------------------------------------------------------------------------
| Mendukung data lama seperti:
| fa-utensils
| utensils
| fa-solid fa-utensils
| fa-regular fa-heart
|--------------------------------------------------------------------------
*/
function kategoriNormalizeIcon($icon)
{
    $icon = trim((string)$icon);

    if ($icon === '') {
        return 'utensils';
    }

    // Hapus prefix style Font Awesome
    $icon = preg_replace(
        '/\bfa-(solid|regular|brands|light|thin|duotone)\b\s*/i',
        '',
        $icon
    );

    // Hapus prefix fa-
    $icon = preg_replace('/^fa-/i', '', $icon);

    $icon = trim($icon);

    return $icon !== '' ? $icon : 'utensils';
}

/*
|--------------------------------------------------------------------------
| Aksi tambah / edit / hapus diproses oleh process/produk-inventaris/kategori_process.php
| (KategoriController); hasilnya kembali ke halaman ini lewat ?status=success|error&msg=...
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| Fetch Kategori
|--------------------------------------------------------------------------
*/
$stmt_kategori = $pdo->prepare("
    SELECT
        k.*,
        COUNT(p.id) AS total_produk
    FROM kategori k
    LEFT JOIN produk p
        ON k.id = p.kategori_id
    WHERE k.toko_id = :toko_id
    GROUP BY k.id
    ORDER BY k.id DESC
");

$stmt_kategori->execute([
    ':toko_id' => $active_toko_id
]);

$kategori_list = $stmt_kategori->fetchAll(PDO::FETCH_ASSOC);

$totalKategori = count($kategori_list);

$totalProduk = 0;

foreach ($kategori_list as $kategoriItem) {
    $totalProduk += (int)$kategoriItem['total_produk'];
}

$status_msg = (string)($_GET['status'] ?? '');
$status_pesan = trim((string)($_GET['msg'] ?? ''));

?>

<!-- =========================================================
     MAIN CONTENT
========================================================= -->
<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">

    <!-- =====================================================
         STATUS MESSAGE
    ====================================================== -->

    <?php if ($status_msg === 'success' || $status_msg === 'error'): ?>

        <?php $status_error = ($status_msg === 'error'); ?>

        <div class="p-4 rounded-xl border text-sm flex items-center justify-between <?= $status_error
            ? 'bg-rose-50 dark:bg-rose-950/50 border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300'
            : 'bg-emerald-50 dark:bg-emerald-950/50 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300'
        ?>">

            <div class="flex items-center gap-2">
                <i class="fa-solid <?= $status_error ? 'fa-circle-exclamation' : 'fa-circle-check' ?> text-lg"></i>
                <span><?= htmlspecialchars($status_pesan !== ''
                    ? $status_pesan
                    : ($status_error ? 'Terjadi kesalahan.' : 'Operasi berhasil.'), ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <button
                type="button"
                onclick="this.parentElement.remove()"
                class="<?= $status_error ? 'text-rose-500 hover:text-rose-700' : 'text-emerald-500 hover:text-emerald-700' ?>"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

    <?php endif; ?>


    <!-- =====================================================
         HEADER DAFTAR KATEGORI
    ====================================================== -->

    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">

        <div>

            <div class="flex items-center gap-3 flex-wrap">

                <h2 class="text-lg font-bold text-slate-900 dark:text-white">
                    Daftar Kategori
                </h2>

                <span
                    id="category-summary"
                    class="px-3 py-1 bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 text-xs font-bold rounded-full border border-indigo-100 dark:border-indigo-900"
                >
                    <?= $totalKategori ?> Kategori · <?= $totalProduk ?> Produk
                </span>

            </div>

            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                Pusat pengelolaan kategori menu untuk menghubungkan produk jualan.
            </p>

        </div>

        <div class="flex items-center gap-2 shrink-0">
        <?= impor_inventaris_tombol('kategori') ?>
        <button
            type="button"
            onclick="openModal('modal-tambah-kategori')"
            class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl shadow-lg shadow-indigo-200 dark:shadow-none transition flex items-center gap-2 shrink-0"
        >
            <i class="fa-solid fa-plus"></i>
            Tambah Kategori
        </button>
        </div>

    </div>


    <!-- =====================================================
         SEARCH
    ====================================================== -->

    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4">

        <div class="relative w-full sm:w-80">

            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-slate-400">
                <i class="fa-solid fa-magnifying-glass text-xs"></i>
            </span>

            <input
                id="search-kategori"
                type="text"
                placeholder="Cari kategori..."
                autocomplete="off"
                class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl pl-10 pr-4 py-2.5 text-xs text-slate-900 dark:text-white placeholder-slate-400 outline-none focus:ring-2 focus:ring-indigo-500 shadow-sm transition"
            >

        </div>

        <div class="flex items-center justify-between sm:justify-end gap-3">

            <span
                id="showing-count"
                class="text-xs text-slate-500 dark:text-slate-400 font-medium"
            >
                Menampilkan <?= $totalKategori ?> kategori
            </span>

            <button
                id="reset-search"
                type="button"
                class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300 flex items-center gap-1.5 transition"
            >
                <i class="fa-solid fa-xmark text-xs"></i>
                Reset
            </button>

        </div>

    </div>


    <!-- =====================================================
         CATEGORY GRID
    ====================================================== -->

    <div class="max-h-[580px] overflow-y-auto pr-2 space-y-4 no-scrollbar">

        <div
            id="kategori-grid"
            class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6"
        >

            <?php if (empty($kategori_list)): ?>

                <div
                    id="empty-state"
                    class="col-span-full py-14 text-center bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800"
                >

                    <i class="fa-solid fa-tags text-4xl mb-3 text-slate-300 dark:text-slate-700"></i>

                    <p class="text-sm text-slate-500 dark:text-slate-400">
                        Belum ada kategori terdaftar pada toko ini.
                    </p>

                </div>

            <?php else: ?>

                <?php foreach ($kategori_list as $kat): ?>

                    <?php

                    /*
                     * Tabel kategori tidak lagi menyimpan warna dan ikon (normalisasi 02-12-2026):
                     * semua kartu memakai warna dan ikon bawaan yang sama.
                     */
                    $warnaHex = kategoriColorToHex('#4F46E5');
                    $ikon = 'tag';

                    /*
                     * Nama kategori untuk pencarian.
                     */
                    $namaKategoriSearch = strtolower(
                        trim((string)$kat['nama_kategori'])
                    );

                    /*
                     * Data untuk JavaScript edit.
                     */
                    $editData = [
                        'id' => (int)$kat['id'],
                        'nama_kategori' => (string)$kat['nama_kategori']
                    ];

                    ?>

                    <!-- =================================================
                         CARD KATEGORI
                    ================================================== -->

                    <div
                        class="kategori-card bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-6 flex flex-col justify-between transition group"
                        data-name="<?= htmlspecialchars($namaKategoriSearch, ENT_QUOTES, 'UTF-8') ?>"
                        style="--kategori-color: <?= htmlspecialchars($warnaHex, ENT_QUOTES, 'UTF-8') ?>;"
                    >

                        <div>

                            <div class="flex items-start justify-between mb-4">

                                <!-- ICON -->
                                <div
                                    class="icon-wrapper w-12 h-12 rounded-2xl flex items-center justify-center text-xl border shadow-sm"
                                    style="
                                        background-color: <?= htmlspecialchars($warnaHex, ENT_QUOTES, 'UTF-8') ?>18;
                                        color: <?= htmlspecialchars($warnaHex, ENT_QUOTES, 'UTF-8') ?>;
                                        border-color: <?= htmlspecialchars($warnaHex, ENT_QUOTES, 'UTF-8') ?>35;
                                    "
                                >

                                    <i class="fa-solid fa-<?= htmlspecialchars($ikon, ENT_QUOTES, 'UTF-8') ?>"></i>

                                </div>

                                <!-- STATUS -->
                                <span
                                    class="px-2.5 py-1 bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 rounded-full text-[10px] font-bold border border-emerald-100 dark:border-emerald-900"
                                >
                                    Aktif
                                </span>

                            </div>


                            <!-- NAME -->

                            <h3 class="text-base font-bold text-slate-900 dark:text-white mb-1">

                                <?= htmlspecialchars(
                                    $kat['nama_kategori'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>

                            </h3>


                            <!-- INFO -->

                            <p class="text-xs text-slate-500 dark:text-slate-400 mb-6">

                                Kategori produk · ID #<?= (int)$kat['id'] ?>

                            </p>

                        </div>


                        <!-- FOOTER CARD -->

                        <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">

                            <a
                                href="produk.php?kategori_id=<?= (int)$kat['id'] ?>"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300"
                            >

                                Lihat <?= (int)$kat['total_produk'] ?> Produk

                                <i class="fa-solid fa-arrow-right text-[10px]"></i>

                            </a>


                            <div class="flex items-center gap-2">

                                <!-- EDIT -->

                                <button
                                    type="button"
                                    onclick='openEditKategori(<?= json_encode(
                                        $editData,
                                        JSON_HEX_TAG |
                                        JSON_HEX_APOS |
                                        JSON_HEX_AMP |
                                        JSON_HEX_QUOT
                                    ) ?>)'
                                    class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-indigo-50 dark:hover:bg-indigo-950 text-slate-700 dark:text-slate-200 hover:text-indigo-600 rounded-lg text-xs font-semibold transition"
                                >
                                    Edit
                                </button>


                                <!-- HAPUS -->

                                <button
                                    type="button"
                                    onclick='confirmHapusKategori(
                                        <?= (int)$kat['id'] ?>,
                                        <?= json_encode(
                                            $kat['nama_kategori'],
                                            JSON_HEX_TAG |
                                            JSON_HEX_APOS |
                                            JSON_HEX_AMP |
                                            JSON_HEX_QUOT
                                        ) ?>
                                    )'
                                    class="p-2 bg-slate-100 dark:bg-slate-800 hover:bg-rose-50 dark:hover:bg-rose-950 text-slate-600 dark:text-slate-300 hover:text-rose-600 rounded-lg transition"
                                    title="Hapus"
                                >

                                    <i class="fa-solid fa-trash text-xs"></i>

                                </button>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>


        <!-- SEARCH EMPTY -->

        <div
            id="search-empty"
            class="hidden py-14 text-center bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800"
        >

            <i class="fa-solid fa-magnifying-glass text-4xl mb-3 text-slate-300 dark:text-slate-700"></i>

            <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">
                Kategori tidak ditemukan
            </p>

            <p class="text-xs text-slate-400 mt-1">
                Coba gunakan kata kunci lain.
            </p>

        </div>

    </div>

</main>


<!-- =========================================================
     MODAL TAMBAH
========================================================= -->

<div
    id="modal-tambah-kategori"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm opacity-0 pointer-events-none transition-all duration-300"
>

    <div
        id="modal-tambah-kategori-box"
        class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-lg overflow-hidden transform scale-95 transition-all duration-300"
    >

        <!-- HEADER -->

        <div class="flex items-center justify-between px-6 py-5 border-b border-slate-100 dark:border-slate-800">

            <div class="flex items-center space-x-3">

                <div class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold">

                    <i class="fa-solid fa-tag"></i>

                </div>

                <div>

                    <h3 class="text-base font-bold text-slate-900 dark:text-white">
                        Tambah Kategori Baru
                    </h3>

                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Buat kelompok menu baru untuk produk jualan.
                    </p>

                </div>

            </div>

            <button
                type="button"
                onclick="closeModal('modal-tambah-kategori')"
                class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-2"
            >
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>

        </div>


        <!-- FORM -->

        <form
            method="POST"
            action="../../../../process/produk-inventaris/kategori_process.php"
            class="p-6 space-y-4 max-h-[75vh] overflow-y-auto"
        >

            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">

            <input
                type="hidden"
                name="action_kategori"
                value="tambah"
            >


            <!-- NAMA -->

            <div class="space-y-1.5">

                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                    Nama Kategori *
                </label>

                <input
                    name="nama_kategori"
                    type="text"
                    placeholder="Contoh: Dessert, Kopi, dll."
                    required
                    class="w-full bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-4 py-2.5 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500 transition"
                >

            </div>


            <!-- FOOTER -->

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">

                <button
                    type="button"
                    onclick="closeModal('modal-tambah-kategori')"
                    class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-lg"
                >
                    Simpan Kategori
                </button>

            </div>

        </form>

    </div>

</div>


<!-- =========================================================
     MODAL EDIT
========================================================= -->

<div
    id="modal-edit-kategori"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm opacity-0 pointer-events-none transition-all duration-300"
>

    <div
        id="modal-edit-kategori-box"
        class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-lg overflow-hidden transform scale-95 transition-all duration-300"
    >

        <!-- HEADER -->

        <div class="flex items-center justify-between px-6 py-5 border-b border-slate-100 dark:border-slate-800">

            <div class="flex items-center space-x-3">

                <div class="w-9 h-9 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center font-bold">

                    <i class="fa-solid fa-pen-to-square"></i>

                </div>

                <div>

                    <h3 class="text-base font-bold text-slate-900 dark:text-white">
                        Edit Kategori
                    </h3>

                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Perbarui nama kategori.
                    </p>

                </div>

            </div>

            <button
                type="button"
                onclick="closeModal('modal-edit-kategori')"
                class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-2"
            >
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>

        </div>


        <!-- FORM -->

        <form
            method="POST"
            action="../../../../process/produk-inventaris/kategori_process.php"
            class="p-6 space-y-4 max-h-[75vh] overflow-y-auto"
        >

            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">

            <input
                type="hidden"
                name="action_kategori"
                value="edit"
            >

            <input
                type="hidden"
                name="kategori_id"
                id="edit-kategori-id"
            >


            <!-- NAMA -->

            <div class="space-y-1.5">

                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                    Nama Kategori *
                </label>

                <input
                    name="nama_kategori"
                    id="edit-nama-kategori"
                    type="text"
                    required
                    class="w-full bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-4 py-2.5 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500 transition"
                >

            </div>


            <!-- FOOTER -->

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">

                <button
                    type="button"
                    onclick="closeModal('modal-edit-kategori')"
                    class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-lg"
                >
                    Update Kategori
                </button>

            </div>

        </form>

    </div>

</div>


<!-- =========================================================
     FORM HAPUS
========================================================= -->

<form
    id="form-hapus-kategori"
    method="POST"
    action="../../../../process/produk-inventaris/kategori_process.php"
    class="hidden"
>

    <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">

    <input
        type="hidden"
        name="action_kategori"
        value="hapus"
    >

    <input
        type="hidden"
        name="kategori_id"
        id="hapus-kategori-id"
    >

</form>


<!-- =========================================================
     STYLE
========================================================= -->

<style>

/* Scrollbar disembunyikan */
.no-scrollbar::-webkit-scrollbar {
    display: none;
}

.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}


/*
|--------------------------------------------------------------------------
| PENTING:
| Hover card mengikuti warna kategori dari database.
|--------------------------------------------------------------------------
*/
.kategori-card {
    border-color: rgb(226 232 240);
}

.kategori-card:hover {
    border-color: var(--kategori-color) !important;
}


/*
|--------------------------------------------------------------------------
| Dark mode.
|--------------------------------------------------------------------------
*/
.dark .kategori-card {
    border-color: rgb(30 41 59);
}

.dark .kategori-card:hover {
    border-color: var(--kategori-color) !important;
}

</style>


<!-- =========================================================
     JAVASCRIPT
========================================================= -->

<script>

/*
|--------------------------------------------------------------------------
| OPEN MODAL
|--------------------------------------------------------------------------
*/
function openModal(id) {

    const modal = document.getElementById(id);
    const box = document.getElementById(id + '-box');

    if (!modal || !box) {
        return;
    }

    modal.classList.remove(
        'opacity-0',
        'pointer-events-none'
    );

    box.classList.remove('scale-95');
    box.classList.add('scale-100');
}


/*
|--------------------------------------------------------------------------
| CLOSE MODAL
|--------------------------------------------------------------------------
*/
function closeModal(id) {

    const modal = document.getElementById(id);
    const box = document.getElementById(id + '-box');

    if (!modal || !box) {
        return;
    }

    modal.classList.add(
        'opacity-0',
        'pointer-events-none'
    );

    box.classList.remove('scale-100');
    box.classList.add('scale-95');
}


/*
|--------------------------------------------------------------------------
| OPEN EDIT
|--------------------------------------------------------------------------
*/
function openEditKategori(data) {

    if (!data) {
        return;
    }


    /*
     * ID
     */
    const idInput = document.getElementById('edit-kategori-id');

    if (idInput) {
        idInput.value = data.id || '';
    }


    /*
     * NAMA
     */
    const namaInput = document.getElementById('edit-nama-kategori');

    if (namaInput) {
        namaInput.value = data.nama_kategori || '';
    }


    /*
     * Buka modal setelah semua data sudah dimasukkan.
     */
    openModal('modal-edit-kategori');

}


/*
|--------------------------------------------------------------------------
| KONFIRMASI HAPUS
|--------------------------------------------------------------------------
*/
function confirmHapusKategori(id, nama) {

    const pesan =
        'Apakah Anda yakin ingin menghapus kategori "' +
        nama +
        '"?\n\nProduk terkait akan menjadi Tanpa Kategori.';

    if (confirm(pesan)) {

        const idInput = document.getElementById(
            'hapus-kategori-id'
        );

        if (idInput) {
            idInput.value = id;
        }

        document
            .getElementById('form-hapus-kategori')
            .submit();
    }
}


/*
|--------------------------------------------------------------------------
| DOM READY
|--------------------------------------------------------------------------
*/
document.addEventListener('DOMContentLoaded', function() {

    /*
     * SEARCH
     */
    const search = document.getElementById(
        'search-kategori'
    );

    const cards = Array.from(
        document.querySelectorAll('.kategori-card')
    );

    const count = document.getElementById(
        'showing-count'
    );

    const empty = document.getElementById(
        'search-empty'
    );

    const reset = document.getElementById(
        'reset-search'
    );


    /*
     |--------------------------------------------------------------------------
     | FILTER
     |--------------------------------------------------------------------------
     */
    function filterKategori() {

        const query = (
            search ?
            search.value :
            ''
        )
        .trim()
        .toLowerCase();

        let visible = 0;


        cards.forEach(function(card) {

            const nama = (
                card.dataset.name || ''
            ).toLowerCase();

            const cocok = (
                query === '' ||
                nama.includes(query)
            );

            card.classList.toggle(
                'hidden',
                !cocok
            );

            if (cocok) {
                visible++;
            }

        });


        if (count) {

            count.textContent =
                'Menampilkan ' +
                visible +
                ' kategori';

        }


        if (empty) {

            empty.classList.toggle(
                'hidden',
                visible !== 0
            );

        }

    }


    /*
     * Event search
     */
    if (search) {

        search.addEventListener(
            'input',
            filterKategori
        );

    }


    /*
     * Reset
     */
    if (reset) {

        reset.addEventListener(
            'click',
            function() {

                if (search) {
                    search.value = '';
                }

                filterKategori();

                if (search) {
                    search.focus();
                }

            }
        );

    }


    /*
     |--------------------------------------------------------------------------
     | Klik area luar modal = tutup
     |--------------------------------------------------------------------------
     */
    document
        .querySelectorAll('[id^="modal-"]')
        .forEach(function(modal) {

            modal.addEventListener(
                'click',
                function(event) {

                    if (event.target === modal) {

                        closeModal(
                            modal.id
                        );

                    }

                }
            );

        });


    /*
     |--------------------------------------------------------------------------
     | Tombol ESC = tutup modal
     |--------------------------------------------------------------------------
     */
    document.addEventListener(
        'keydown',
        function(event) {

            if (event.key === 'Escape') {

                closeModal(
                    'modal-tambah-kategori'
                );

                closeModal(
                    'modal-edit-kategori'
                );

            }

        }
    );

});

</script>

<?php

/*
|--------------------------------------------------------------------------
| Footer
|--------------------------------------------------------------------------
*/
impor_inventaris_modal();

require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';

?>