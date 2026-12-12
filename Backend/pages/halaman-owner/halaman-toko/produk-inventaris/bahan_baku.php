<?php
// pages/halaman-owner/bahan_baku.php

/*
|--------------------------------------------------------------------------
| OUTPUT BUFFER
|--------------------------------------------------------------------------
| Menahan keluaran header.php supaya bisa dibuang (ob_end_clean) bila toko
| belum dipilih; dilepas di akhir halaman. Aksi form diproses oleh
| process/produk-inventaris/bahan_baku_process.php (BahanBakuController).
*/

ob_start();

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../include/halaman-owner/halaman-toko/impor_inventaris.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    ob_end_clean();
    echo "<script>alert('Silakan pilih toko terlebih dahulu!'); window.location.href='../dashboard.php';</script>";
    exit;
}

function bb_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function bb_number($value): string
{
    return rtrim(
        rtrim(
            number_format((float)$value, 2, ',', '.'),
            '0'
        ),
        ','
    );
}

function bb_status($stok): array
{
    $stok = (float)$stok;

    if ($stok <= 0) {
        return ['Habis', 'rose'];
    }

    return ['Tersedia', 'emerald'];
}

/*
|--------------------------------------------------------------------------
| FLASH
|--------------------------------------------------------------------------
*/
$flash = '';
$flash_type = 'success';

/*
|--------------------------------------------------------------------------
| FLASH DARI REDIRECT
|--------------------------------------------------------------------------
| Format baku ?status=success|error&msg=..., dikirim oleh BahanBakuController
| (modal Tambah / Edit Bahan Baku, Hapus). Stok bertambah lewat Transaksi Bahan Baku.
*/
$status_get = (string)($_GET['status'] ?? '');

if (in_array($status_get, ['success', 'error'], true)) {

    $flash = trim((string)($_GET['msg'] ?? ''));
    $flash_type = $status_get === 'error' ? 'error' : 'success';
}

/*
|--------------------------------------------------------------------------
| AMBIL BAHAN AKTIF SAJA
|--------------------------------------------------------------------------
|
| Item yang sudah "dihapus" / aktif=0 tidak ditampilkan lagi.
|--------------------------------------------------------------------------
*/
$stmt_bahan = $pdo->prepare("
    SELECT
        id,
        nama_item,
        stok,
        satuan,
        aktif
    FROM bahan_baku
    WHERE toko_id = :toko_id
      AND aktif = 1
    ORDER BY
        nama_item ASC,
        id ASC
");

$stmt_bahan->execute([
    ':toko_id' => (int)$active_toko_id
]);

$bahan_list = $stmt_bahan->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| BAHAN BERESEP (diproduksi otomatis)
|--------------------------------------------------------------------------
| Hanya ada satu jenis bahan baku. Bahan yang punya resep tersedia = stok siap + yang bisa dibuat
| dari komponennya. Dihitung langsung dengan mesin stok yang sama dengan kasir, jadi status
| Habis/Tersedia dan statistik mengikuti angka yang benar. Kolom "Stok" menampilkan angka tersedia,
| dan baris kecil di bawahnya merinci stok siap + yang bisa dibuat.
*/
$graf_stok = (new \App\Services\ProdukInventaris\KetersediaanService($pdo))->muatGrafStok((int)$active_toko_id);

// Data untuk modal Tambah / Edit Bahan Baku (komponen resep yang boleh dipilih + ringkasan per bahan)
$data_modal = \App\Services\ProdukInventaris\ResepService::dataModalBahan($graf_stok);

foreach ($bahan_list as $i => $b) {
    $oto = \App\Services\ProdukInventaris\KetersediaanService::ringkasanResepBahan($graf_stok, (int)$b['id']);
    $punya = $oto !== null && $oto['punya_resep'];

    $bahan_list[$i]['oto'] = $punya ? $oto : null;
    $bahan_list[$i]['punya_resep'] = $punya;
    $bahan_list[$i]['stok_tersedia'] = $punya
        ? (float)$oto['tersedia']
        : (float)$b['stok'];
}

$total_bahan = count($bahan_list);

$total_menipis = 0;

$total_habis = 0;

foreach ($bahan_list as $b) {

    if ((float)$b['stok_tersedia'] <= 0) {
        $total_habis++;
    }
}

$total_tersedia = $total_bahan - $total_habis;

?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">


<?php if ($flash !== ''): ?>

    <div class="<?= $flash_type === 'error'
        ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-900/50 text-rose-700 dark:text-rose-300'
        : 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-900/50 text-emerald-700 dark:text-emerald-300' ?>
        border rounded-2xl px-4 py-3 text-xs font-semibold flex items-center gap-2">

        <i class="fa-solid <?= $flash_type === 'error'
            ? 'fa-circle-exclamation'
            : 'fa-circle-check' ?>"></i>

        <span><?= bb_h($flash) ?></span>

    </div>

<?php endif; ?>


<!-- STATISTIK -->

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">

    <!-- TOTAL -->

    <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">

        <div>

            <div class="text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                Total Bahan
            </div>

            <div id="statTotal"
                 class="text-2xl font-bold text-slate-900 dark:text-white mt-1">
                <?= $total_bahan ?>
            </div>

        </div>

        <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-lg">

            <i class="fa-solid fa-boxes-stacked"></i>

        </div>

    </div>


    <!-- TERSEDIA -->

    <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">

        <div>

            <div class="text-xs font-medium text-amber-600 dark:text-amber-400 uppercase tracking-wider">
                Stok Tersedia
            </div>

            <div id="statTersedia"
                 class="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1">
                <?= $total_tersedia ?>
            </div>

        </div>

        <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center text-lg">

            <i class="fa-solid fa-box-open"></i>

        </div>

    </div>


    <!-- HABIS -->

    <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">

        <div>

            <div class="text-xs font-medium text-rose-600 dark:text-rose-400 uppercase tracking-wider">
                Stok Habis
            </div>

            <div id="statHabis"
                 class="text-2xl font-bold text-rose-600 dark:text-rose-400 mt-1">
                <?= $total_habis ?>
            </div>

        </div>

        <div class="w-10 h-10 rounded-xl bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 flex items-center justify-center text-lg">

            <i class="fa-solid fa-circle-xmark"></i>

        </div>

    </div>

</div>


<!-- TABEL -->

<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">

    <div class="p-6 border-b border-slate-200 dark:border-slate-800 space-y-4">

        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">

            <div>

                <div class="flex items-center gap-2">

                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">
                        Daftar Bahan Baku
                    </h2>

                    <span id="badgeTotal"
                          class="px-2.5 py-0.5 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 text-xs font-semibold rounded-full">
                        <?= $total_bahan ?> bahan
                    </span>

                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Kelola bahan baku. Bahan yang punya resep dibuat otomatis dari komponennya saat stok siap kurang. Item dengan stok 0 tetap ditampilkan.
                </p>

            </div>


            <?= impor_inventaris_tombol('bahan_baku') ?>

            <button type="button"
                    onclick="bukaModalBahan(0)"
                    class="h-10 px-4 inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold whitespace-nowrap shadow-sm transition w-full sm:w-auto shrink-0">

                <i class="fa-solid fa-plus"></i>

                <span class="sm:hidden">Bahan Baku</span>
                <span class="hidden sm:inline">Tambah Bahan Baku</span>

            </button>

        </div>

        <!-- FILTER -->

        <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3 pt-2">

            <div class="flex flex-col md:flex-row items-stretch md:items-center gap-3 flex-1">

                <div class="relative w-full md:w-80 shrink-0">

                    <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-slate-400">

                        <i class="fa-solid fa-magnifying-glass text-xs"></i>

                    </span>

                    <input
                        type="text"
                        id="searchInput"
                        placeholder="Cari bahan baku..."
                        class="w-full bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl pl-10 pr-4 py-2 text-xs text-slate-900 dark:text-white placeholder-slate-400 outline-none focus:ring-2 focus:ring-indigo-500 transition"
                    >

                </div>


                <div class="grid grid-cols-2 md:flex items-center gap-2 flex-1">

                    <select
                        id="statusFilter"
                        class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs rounded-xl px-3 py-2 outline-none focus:ring-2 focus:ring-indigo-500 transition w-full md:w-auto"
                    >

                        <option value="">
                            Status: Semua
                        </option>

                        <option value="Tersedia">
                            Tersedia
                        </option>

                        <option value="Habis">
                            Habis
                        </option>

                    </select>


                    <select
                        id="unitFilter"
                        class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs rounded-xl px-3 py-2 outline-none focus:ring-2 focus:ring-indigo-500 transition w-full md:w-auto"
                    >

                        <option value="">
                            Satuan: Semua
                        </option>

                        <?php

                        $units = [];

                        foreach ($bahan_list as $b) {
                            $units[] = strtolower(
                                trim($b['satuan'])
                            );
                        }

                        $units = array_values(
                            array_unique(
                                array_filter($units)
                            )
                        );

                        sort($units);

                        foreach ($units as $u):

                        ?>

                            <option value="<?= bb_h($u) ?>">
                                <?= bb_h(strtoupper($u)) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>


                    <select
                        id="resepFilter"
                        class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs rounded-xl px-3 py-2 outline-none focus:ring-2 focus:ring-indigo-500 transition w-full md:w-auto"
                    >
                        <option value="">
                            Resep: Semua
                        </option>
                        <option value="resep">
                            Punya Resep
                        </option>
                        <option value="tanpa_resep">
                            Tanpa Resep
                        </option>
                    </select>

                </div>

            </div>


            <div class="flex items-center justify-between lg:justify-end gap-4 shrink-0 pt-1 lg:pt-0">

                <span
                    id="resultInfo"
                    class="text-xs text-slate-500 dark:text-slate-400 font-medium"
                >
                    Menampilkan <?= $total_bahan ?> dari <?= $total_bahan ?> bahan
                </span>

                <button
                    id="resetFilterBtn"
                    type="button"
                    onclick="resetFilters()"
                    class="hidden text-xs font-semibold text-rose-600 hover:text-rose-700 dark:hover:text-rose-400 items-center gap-1.5 transition"
                >

                    <i class="fa-solid fa-xmark text-xs"></i>

                    Reset Filter

                </button>

            </div>

        </div>

    </div>


    <!-- TABLE -->

    <div class="overflow-x-auto">

        <table class="w-full text-left border-collapse">

            <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 uppercase text-[10px] font-bold tracking-wider">

                <tr>

                    <th class="px-6 py-4">
                        Bahan Baku
                    </th>

                    <th class="px-4 py-4 text-center">
                        Resep
                    </th>

                    <th class="px-4 py-4 text-center">
                        Satuan
                    </th>

                    <th class="px-4 py-4 text-center">
                        Stok
                    </th>

                    <th class="px-4 py-4 text-center">
                        Status
                    </th>

                    <th class="px-6 py-4 text-right">
                        Aksi
                    </th>

                </tr>

            </thead>


            <tbody
                id="bahanTableBody"
                class="divide-y divide-slate-100 dark:divide-slate-800 text-sm"
            >

                <?php if (!$bahan_list): ?>

                    <tr id="emptyRow">

                        <td
                            colspan="6"
                            class="px-6 py-12 text-center"
                        >

                            <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto mb-3">

                                <i class="fa-solid fa-box-open"></i>

                            </div>

                            <div class="font-semibold text-slate-700 dark:text-slate-300">
                                Belum ada bahan baku
                            </div>

                            <div class="text-xs text-slate-400 mt-1">
                                Tambahkan bahan pertama untuk toko ini.
                            </div>

                        </td>

                    </tr>

                <?php endif; ?>


                <?php foreach ($bahan_list as $b): ?>

                    <?php

                    [$status_stok, $status_color] =
                        bb_status($b['stok_tersedia']);

                    $status_final = $status_stok;

                    ?>

                    <tr
                        class="bahan-row hover:bg-slate-50/50 dark:hover:bg-slate-800/50 transition"
                        data-nama="<?= bb_h(strtolower($b['nama_item'])) ?>"
                        data-satuan="<?= bb_h(strtolower($b['satuan'])) ?>"
                        data-resep="<?= $b['punya_resep'] ? 'resep' : 'tanpa_resep' ?>"
                        data-status="<?= bb_h($status_final) ?>"
                    >

                        <td class="px-6 py-4">

                            <div class="font-semibold text-slate-900 dark:text-white">
                                <?= bb_h($b['nama_item']) ?>
                            </div>

                            <div class="text-[10px] text-slate-400 mt-0.5">
                                ID #<?= (int)$b['id'] ?>
                            </div>

                        </td>


                        <td class="px-4 py-4 text-center">

                            <?php if ($b['punya_resep']): ?>
                                <span class="inline-flex px-2.5 py-1 rounded-full text-[10px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 border border-amber-200 dark:border-amber-800/50"
                                      title="Dibuat otomatis dari komponennya bila stok siap kurang">
                                    Punya Resep
                                </span>
                                <div class="text-[10px] text-slate-400 mt-1">
                                    <?= bb_number($b['oto']['hasil_per_produksi']) ?> <?= bb_h($b['satuan']) ?>/batch
                                </div>
                            <?php else: ?>
                                <span class="inline-flex px-2.5 py-1 rounded-full text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                    Tanpa Resep
                                </span>
                            <?php endif; ?>

                        </td>


                        <td class="px-4 py-4 text-slate-600 dark:text-slate-400 text-xs text-center">

                            <?= bb_h($b['satuan']) ?>

                        </td>


                        <td class="px-4 py-4 font-bold text-slate-900 dark:text-white text-center">

                            <?= bb_number($b['stok_tersedia']) ?>

                            <?php if ($b['punya_resep']): ?>
                                <div class="text-[10px] font-normal text-slate-400 mt-0.5">
                                    siap <?= bb_number($b['oto']['stok_siap']) ?> + bisa dibuat <?= bb_number($b['oto']['jumlah_kapasitas']) ?>
                                </div>
                            <?php endif; ?>

                        </td>


                        <td class="px-4 py-4 text-center">

                            <?php if ($status_final === 'Habis'): ?>

                                <span class="inline-flex items-center justify-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-800/50">

                                    Habis

                                </span>

                            <?php else: ?>

                                <span class="inline-flex items-center justify-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/50">

                                    Tersedia

                                </span>

                            <?php endif; ?>

                        </td>


                        <td class="px-6 py-4 text-right">

                            <div class="flex items-center justify-end gap-1.5">

                                <!-- EDIT -->
                                <button
                                    type="button"
                                    onclick="bukaModalBahan(<?= (int)$b['id'] ?>)"
                                    class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-lg text-xs font-semibold transition inline-flex items-center gap-1.5"
                                >
                                    <i class="fa-solid fa-pen text-[10px]"></i>
                                    Edit
                                </button>

                                <!-- HAPUS -->

                                <form
                                    method="POST"
                                    action="../../../../process/produk-inventaris/bahan_baku_process.php"
                                    class="inline"
                                    onsubmit="return confirmDelete(<?= json_encode(
                                        $b['nama_item'],
                                        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
                                    ) ?>);"
                                >

                                    <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">

                                    <input
                                        type="hidden"
                                        name="action_bahan"
                                        value="hapus"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$b['id'] ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 dark:hover:bg-rose-950/70 text-rose-600 dark:text-rose-400 rounded-lg text-xs font-semibold transition inline-flex items-center gap-1.5"
                                    >

                                        <i class="fa-solid fa-trash text-[10px]"></i>

                                        Hapus

                                    </button>

                                </form>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</div>


</main>

<?php
/*
|--------------------------------------------------------------------------
| MODAL TAMBAH / EDIT BAHAN BAKU (resep opsional) + modal bahan baru cepat
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../../../../include/halaman-owner/halaman-toko/modal_bahan_baku.php';
?>

<script type="application/json" id="bb-data"><?= json_encode([
    'komponen_opsi' => $data_modal['komponen_opsi'],
    'items' => (object)$data_modal['items'],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<script src="../../../../assets/js/halaman-owner/bahan_baku_resep.js?v=<?= (int)(@filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/bahan_baku_resep.js') ?: time()) ?>"></script>
<script>

/*
|--------------------------------------------------------------------------
| MODAL
|--------------------------------------------------------------------------
*/

function openModal(id) {

    const modal = document.getElementById(id);

    const box = document.getElementById(
        id + '-box'
    );

    if (!modal || !box) {
        return;
    }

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


function closeModal(id) {

    const modal = document.getElementById(id);

    const box = document.getElementById(
        id + '-box'
    );

    if (!modal || !box) {
        return;
    }

    modal.classList.add(
        'opacity-0',
        'pointer-events-none'
    );

    box.classList.remove(
        'scale-100'
    );

    box.classList.add(
        'scale-95'
    );
}


/*
|--------------------------------------------------------------------------
| DELETE CONFIRM
|--------------------------------------------------------------------------
*/

function confirmDelete(nama) {

    return confirm(
        'Hapus bahan "' +
        nama +
        '"?\n\n' +

        'Bahan akan dihapus dari daftar aktif. ' +
        'Riwayat stok tetap dipertahankan agar histori tidak hilang.'
    );
}


/*
|--------------------------------------------------------------------------
| FILTER
|--------------------------------------------------------------------------
*/

function checkFilterState() {

    const search =
        document.getElementById(
            'searchInput'
        ).value.trim();

    const status =
        document.getElementById(
            'statusFilter'
        ).value;

    const unit =
        document.getElementById(
            'unitFilter'
        ).value;

    const type =
        document.getElementById(
            'resepFilter'
        ).value;

    const btn =
        document.getElementById(
            'resetFilterBtn'
        );

    if (
        search ||
        status ||
        unit ||
        type
    ) {

        btn.classList.remove(
            'hidden'
        );

        btn.classList.add(
            'flex'
        );

    } else {

        btn.classList.add(
            'hidden'
        );

        btn.classList.remove(
            'flex'
        );
    }
}


function applyFilters() {

    const search =
        document.getElementById(
            'searchInput'
        ).value
        .trim()
        .toLowerCase();

    const status =
        document.getElementById(
            'statusFilter'
        ).value;

    const unit =
        document.getElementById(
            'unitFilter'
        ).value
        .toLowerCase();

    const type =
        document.getElementById(
            'resepFilter'
        ).value;

    const rows =
        document.querySelectorAll(
            '.bahan-row'
        );

    let visible = 0;

    rows.forEach(
        function(row) {

            const matchSearch =
                !search ||
                (
                    row.dataset.nama ||
                    ''
                ).includes(search);

            const matchStatus =
                !status ||
                row.dataset.status === status;

            const matchUnit =
                !unit ||
                row.dataset.satuan === unit;

            const matchType =
                !type ||
                row.dataset.resep === type;

            const show =
                matchSearch &&
                matchStatus &&
                matchUnit &&
                matchType;

            row.classList.toggle(
                'hidden',
                !show
            );

            if (show) {
                visible++;
            }
        }
    );


    const total =
        rows.length;

    document.getElementById(
        'resultInfo'
    ).textContent =
        `Menampilkan ${visible} dari ${total} bahan`;

    document.getElementById(
        'badgeTotal'
    ).textContent =
        `${total} bahan`;


    const empty =
        document.getElementById(
            'emptyFilterRow'
        );

    if (empty) {
        empty.remove();
    }


    if (
        total > 0 &&
        visible === 0
    ) {

        const tr =
            document.createElement(
                'tr'
            );

        tr.id =
            'emptyFilterRow';

        tr.innerHTML = `

            <td
                colspan="6"
                class="px-6 py-12 text-center"
            >

                <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto mb-3">

                    <i class="fa-solid fa-magnifying-glass"></i>

                </div>

                <div class="font-semibold text-slate-700 dark:text-slate-300">

                    Data tidak ditemukan

                </div>

                <div class="text-xs text-slate-400 mt-1">

                    Coba ubah kata pencarian atau filter.

                </div>

            </td>

        `;

        document
            .getElementById(
                'bahanTableBody'
            )
            .appendChild(tr);
    }

    checkFilterState();
}


/*
|--------------------------------------------------------------------------
| RESET FILTER
|--------------------------------------------------------------------------
*/

function resetFilters() {

    document.getElementById(
        'searchInput'
    ).value = '';

    document.getElementById(
        'statusFilter'
    ).value = '';

    document.getElementById(
        'unitFilter'
    ).value = '';

    document.getElementById(
        'resepFilter'
    ).value = '';

    applyFilters();
}


/*
|--------------------------------------------------------------------------
| FILTER EVENTS
|--------------------------------------------------------------------------
*/

document.addEventListener(
    'DOMContentLoaded',
    function() {

        const filterIds = [
            'searchInput',
            'statusFilter',
            'unitFilter',
            'resepFilter'
        ];

        filterIds.forEach(
            function(id) {

                const el =
                    document.getElementById(
                        id
                    );

                if (!el) {
                    return;
                }

                el.addEventListener(
                    id === 'searchInput'
                        ? 'input'
                        : 'change',
                    applyFilters
                );
            }
        );
    }
);

</script>

<?php

/*
|--------------------------------------------------------------------------
| FOOTER
|--------------------------------------------------------------------------
*/

impor_inventaris_modal();

require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';

/*
|--------------------------------------------------------------------------
| FLUSH OUTPUT BUFFER
|--------------------------------------------------------------------------
*/

if (ob_get_level() > 0) {
    ob_end_flush();
}

?>
