<?php
// pages/halaman-owner/halaman-toko/produk-inventaris/konversi_bahan.php

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';

if (!$active_toko_id) {
    echo "<script>
        alert('Silakan pilih toko terlebih dahulu!');
        window.location.href='../dashboard.php';
    </script>";
    exit;
}

function konversi_h($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function konversi_num($value): string
{
    $value = (float)$value;

    return rtrim(
        rtrim(
            number_format(
                $value,
                4,
                '.',
                ''
            ),
            '0'
        ),
        '.'
    );
}

function konversi_label($satuan): string
{
    $map = [
        'gram'          => 'Gram',
        'g'             => 'Gram',
        'kg'            => 'Kilogram',
        'ml'            => 'Mililiter',
        'liter'         => 'Liter',
        'l'             => 'Liter',
        'pcs'           => 'Pcs',
        'butir'         => 'Butir',
        'buah'          => 'Buah',
        'lembar'        => 'Lembar',
        'batang'        => 'Batang',
        'ikat'           => 'Ikat',
        'potong'         => 'Potong',
        'iris'           => 'Iris',
        'sendok_teh'    => 'Sendok Teh',
        'sendok_makan'  => 'Sendok Makan',
        'sendok_nasi'   => 'Sendok Nasi',
        'sendok_sayur'  => 'Sendok Sayur',
        'gelas'         => 'Gelas',
        'cangkir'       => 'Cangkir',
        'pinch'         => 'Sejumput'
    ];

    $key = strtolower(trim((string)$satuan));

    return $map[$key] ?? ucwords(
        str_replace(
            '_',
            ' ',
            $key
        )
    );
}

$toko_id = (int)$active_toko_id;

/*
|--------------------------------------------------------------------------
| Aksi tambah / edit / hapus diproses oleh process/produk-inventaris/konversi_process.php
| (KonversiBahanController); hasilnya kembali ke halaman ini lewat ?status=success|error&msg=...
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| DATA BAHAN BAKU
|--------------------------------------------------------------------------
*/

$stmtBahanList = $pdo->prepare("
    SELECT
        id,
        nama_item,
        satuan,
        stok
    FROM bahan_baku
    WHERE toko_id = :toko_id
      AND aktif = 1
    ORDER BY nama_item ASC
");

$stmtBahanList->execute([
    ':toko_id' => $toko_id
]);

$bahan_list =
    $stmtBahanList->fetchAll(
        PDO::FETCH_ASSOC
    );

/*
|--------------------------------------------------------------------------
| DATA KONVERSI
|--------------------------------------------------------------------------
*/

$stmtKonversi = $pdo->prepare("
    SELECT
        bkc.id,
        bkc.bahan_baku_id,
        bkc.satuan_asal,
        bkc.satuan_tujuan,
        bkc.jumlah_asal,
        bkc.jumlah_tujuan,
        bb.nama_item,
        bb.satuan AS satuan_bahan
    FROM konversi_bahan_baku bkc
    INNER JOIN bahan_baku bb
        ON bb.id = bkc.bahan_baku_id
    WHERE bb.toko_id = :toko_id
    ORDER BY
        bb.nama_item ASC,
        bkc.satuan_tujuan ASC,
        bkc.id ASC
");

$stmtKonversi->execute([
    ':toko_id' => $toko_id
]);

$konversi_list =
    $stmtKonversi->fetchAll(
        PDO::FETCH_ASSOC
    );

/*
|--------------------------------------------------------------------------
| FLASH
|--------------------------------------------------------------------------
*/

$status =
    (string)($_GET['status'] ?? '');

$message =
    (string)($_GET['msg'] ?? '');

$flash = '';

if ($status === 'success') {
    $flash = $message !== ''
        ? $message
        : 'Operasi berhasil.';
}

if ($status === 'error') {
    $flash = $message !== ''
        ? $message
        : 'Terjadi kesalahan.';
}
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">

    <?php if ($flash !== ''): ?>

        <div
            class="<?= $status === 'error'
                ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-900/50 text-rose-700 dark:text-rose-300'
                : 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-900/50 text-emerald-700 dark:text-emerald-300'
            ?> border rounded-2xl px-4 py-3 text-xs font-semibold flex items-center justify-between gap-3"
        >

            <div class="flex items-center gap-2">
                <i
                    class="fa-solid <?= $status === 'error'
                        ? 'fa-circle-exclamation'
                        : 'fa-circle-check'
                    ?>"
                ></i>

                <span>
                    <?= konversi_h($flash) ?>
                </span>
            </div>

            <button
                type="button"
                onclick="this.parentElement.parentElement.remove()"
                class="opacity-70 hover:opacity-100"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

    <?php endif; ?>


    <section
        class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-sm overflow-hidden"
    >

        <div
            class="px-5 sm:px-6 py-5 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4"
        >

            <div>

                <div class="flex items-center gap-3">

                    <div
                        class="w-11 h-11 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center"
                    >
                        <i class="fa-solid fa-scale-balanced"></i>
                    </div>

                    <div>

                        <h1 class="text-lg sm:text-xl font-bold text-slate-800 dark:text-white">
                            Konversi Satuan
                        </h1>

                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Atur konversi satuan untuk setiap bahan baku.
                        </p>

                    </div>

                </div>

            </div>


            <button
                type="button"
                onclick="openModalTambahKonversi()"
                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition"
            >
                <i class="fa-solid fa-plus"></i>
                Tambah Konversi
            </button>

        </div>


        <div class="p-5 sm:p-6">

            <div
                class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6"
            >

                <div
                    class="rounded-2xl border border-slate-200 dark:border-slate-800 p-4"
                >

                    <div class="flex items-center justify-between">

                        <span class="text-xs font-semibold text-slate-500">
                            Total Konversi
                        </span>

                        <i class="fa-solid fa-list-check text-indigo-500"></i>

                    </div>

                    <div class="mt-2 text-2xl font-bold text-slate-800 dark:text-white">
                        <?= count($konversi_list) ?>
                    </div>

                </div>


                <div
                    class="rounded-2xl border border-slate-200 dark:border-slate-800 p-4"
                >

                    <div class="flex items-center justify-between">

                        <span class="text-xs font-semibold text-slate-500">
                            Bahan Baku
                        </span>

                        <i class="fa-solid fa-boxes-stacked text-amber-500"></i>

                    </div>

                    <div class="mt-2 text-2xl font-bold text-slate-800 dark:text-white">
                        <?= count($bahan_list) ?>
                    </div>

                </div>


                <div
                    class="rounded-2xl border border-slate-200 dark:border-slate-800 p-4"
                >

                    <div class="flex items-center justify-between">

                        <span class="text-xs font-semibold text-slate-500">
                            Satuan Tujuan
                        </span>

                        <i class="fa-solid fa-arrows-left-right text-emerald-500"></i>

                    </div>

                    <div class="mt-2 text-2xl font-bold text-slate-800 dark:text-white">
                        <?php
                        $tujuanUnik = [];

                        foreach ($konversi_list as $item) {
                            $tujuanUnik[] =
                                strtolower(
                                    trim(
                                        (string)$item['satuan_tujuan']
                                    )
                                );
                        }

                        echo count(
                            array_unique(
                                $tujuanUnik
                            )
                        );
                        ?>
                    </div>

                </div>

            </div>


            <?php if (empty($konversi_list)): ?>

                <div
                    class="py-14 text-center border border-dashed border-slate-300 dark:border-slate-700 rounded-2xl"
                >

                    <div
                        class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-400"
                    >
                        <i class="fa-solid fa-scale-balanced text-xl"></i>
                    </div>

                    <h3 class="mt-4 text-sm font-bold text-slate-700 dark:text-slate-200">
                        Belum ada konversi
                    </h3>

                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Tambahkan konversi untuk bahan baku yang ingin digunakan dalam resep.
                    </p>

                    <button
                        type="button"
                        onclick="openModalTambahKonversi()"
                        class="mt-5 inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold"
                    >
                        <i class="fa-solid fa-plus"></i>
                        Tambah Konversi
                    </button>

                </div>

            <?php else: ?>

                <div class="overflow-x-auto">

                    <table class="w-full text-left">

                        <thead>

                            <tr
                                class="border-b border-slate-200 dark:border-slate-800"
                            >

                                <th class="px-4 py-3 text-[10px] uppercase tracking-wider font-bold text-slate-500">
                                    Bahan Baku
                                </th>

                                <th class="px-4 py-3 text-[10px] uppercase tracking-wider font-bold text-slate-500 text-center">
                                    Asal
                                </th>

                                <th class="px-4 py-3 text-[10px] uppercase tracking-wider font-bold text-slate-500 text-center">
                                    Konversi
                                </th>

                                <th class="px-4 py-3 text-[10px] uppercase tracking-wider font-bold text-slate-500 text-center">
                                    Tujuan
                                </th>

                                <th class="px-4 py-3 text-[10px] uppercase tracking-wider font-bold text-slate-500 text-right">
                                    Aksi
                                </th>

                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($konversi_list as $item): ?>

                                <tr
                                    class="border-b border-slate-100 dark:border-slate-800/70 hover:bg-slate-50 dark:hover:bg-slate-800/40 transition"
                                >

                                    <td class="px-4 py-4">

                                        <div class="font-semibold text-xs text-slate-800 dark:text-white">
                                            <?= konversi_h($item['nama_item']) ?>
                                        </div>

                                        <div class="text-[10px] text-slate-500 mt-1">
                                            Satuan bahan:
                                            <?= konversi_h(
                                                konversi_label(
                                                    $item['satuan_bahan']
                                                )
                                            ) ?>
                                        </div>

                                    </td>


                                    <td class="px-4 py-4 text-center">

                                        <div class="font-bold text-xs text-slate-700 dark:text-slate-200">
                                            <?= konversi_num($item['jumlah_asal']) ?>
                                        </div>

                                        <div class="text-[10px] text-slate-500">
                                            <?= konversi_h(
                                                konversi_label(
                                                    $item['satuan_asal']
                                                )
                                            ) ?>
                                        </div>

                                    </td>


                                    <td class="px-4 py-4 text-center">

                                        <i class="fa-solid fa-arrow-right text-slate-400"></i>

                                    </td>


                                    <td class="px-4 py-4 text-center">

                                        <div class="font-bold text-xs text-indigo-600 dark:text-indigo-400">
                                            <?= konversi_num($item['jumlah_tujuan']) ?>
                                        </div>

                                        <div class="text-[10px] text-slate-500">
                                            <?= konversi_h(
                                                konversi_label(
                                                    $item['satuan_tujuan']
                                                )
                                            ) ?>
                                        </div>

                                    </td>


                                    <td class="px-4 py-4">

                                        <div class="flex items-center justify-end gap-2">

                                            <button
                                                type="button"
                                                onclick='editKonversi(<?= json_encode([
                                                    "id" => (int)$item["id"],
                                                    "nama_item" => $item["nama_item"],
                                                    "satuan_asal" => $item["satuan_asal"],
                                                    "satuan_tujuan" => $item["satuan_tujuan"],
                                                    "jumlah_asal" => $item["jumlah_asal"],
                                                    "jumlah_tujuan" => $item["jumlah_tujuan"]
                                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'
                                                class="w-9 h-9 rounded-xl bg-amber-50 dark:bg-amber-950/30 text-amber-600 hover:bg-amber-100 dark:hover:bg-amber-950/50 transition"
                                                title="Edit"
                                            >
                                                <i class="fa-solid fa-pen text-xs"></i>
                                            </button>


                                            <form
                                                method="POST"
                                                action="../../../../process/produk-inventaris/konversi_process.php"
                                                onsubmit="return confirm('Yakin ingin menghapus konversi <?= konversi_h($item['nama_item']) ?> <?= konversi_h(konversi_label($item['satuan_tujuan'])) ?>?')"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="toko_id"
                                                    value="<?= (int)$toko_id ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action_konversi"
                                                    value="hapus"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= (int)$item['id'] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="w-9 h-9 rounded-xl bg-rose-50 dark:bg-rose-950/30 text-rose-600 hover:bg-rose-100 dark:hover:bg-rose-950/50 transition"
                                                    title="Hapus"
                                                >
                                                    <i class="fa-solid fa-trash text-xs"></i>
                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </section>

</main>


<!-- MODAL TAMBAH -->

<div
    id="modal-tambah-konversi"
    class="fixed inset-0 z-[100] hidden bg-slate-950/60 backdrop-blur-sm p-4 overflow-y-auto"
>

    <div class="min-h-full flex items-center justify-center">

        <div
            class="w-full max-w-lg bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 overflow-hidden"
        >

            <div
                class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between"
            >

                <div>

                    <h2 class="text-base font-bold text-slate-800 dark:text-white">
                        Tambah Konversi
                    </h2>

                    <p class="text-[10px] text-slate-500 mt-1">
                        Tentukan hubungan satuan untuk bahan baku.
                    </p>

                </div>

                <button
                    type="button"
                    onclick="closeModalTambahKonversi()"
                    class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 hover:text-slate-700 dark:hover:text-slate-200"
                >
                    <i class="fa-solid fa-xmark"></i>
                </button>

            </div>


            <form
                method="POST"
                action="../../../../process/produk-inventaris/konversi_process.php"
                class="p-5 space-y-5"
            >

                <input
                    type="hidden"
                    name="toko_id"
                    value="<?= (int)$toko_id ?>"
                >

                <input
                    type="hidden"
                    name="action_konversi"
                    value="tambah"
                >


                <div>

                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                        Bahan Baku
                    </label>

                    <select
                        id="tambah-bahan-baku"
                        name="bahan_baku_id"
                        required
                        onchange="updateSatuanAsalTambah()"
                        class="w-full px-3.5 py-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-indigo-500"
                    >

                        <option value="">
                            -- Pilih Bahan Baku --
                        </option>

                        <?php foreach ($bahan_list as $bahan): ?>

                            <option
                                value="<?= (int)$bahan['id'] ?>"
                                data-satuan="<?= konversi_h($bahan['satuan']) ?>"
                            >
                                <?= konversi_h($bahan['nama_item']) ?>
                                (<?= konversi_h(
                                    konversi_label(
                                        $bahan['satuan']
                                    )
                                ) ?>)
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div
                    class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                >

                    <div>

                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                            Jumlah Asal
                        </label>

                        <input
                            type="number"
                            name="jumlah_asal"
                            id="tambah-jumlah-asal"
                            min="0.0001"
                            step="0.0001"
                            required
                            placeholder="Contoh: 100"
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs outline-none focus:ring-2 focus:ring-indigo-500"
                        >

                    </div>


                    <div>

                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                            Satuan Asal
                        </label>

                        <input
                            type="text"
                            id="tambah-satuan-asal"
                            readonly
                            placeholder="Otomatis"
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 text-xs text-slate-500 cursor-not-allowed"
                        >

                        <p class="text-[10px] text-slate-400 mt-1">
                            Mengikuti satuan bahan baku.
                        </p>

                    </div>

                </div>


                <div
                    class="rounded-2xl bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/40 p-4"
                >

                    <div class="flex items-start gap-3">

                        <div class="w-8 h-8 shrink-0 rounded-xl bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                            <i class="fa-solid fa-lightbulb text-xs"></i>
                        </div>

                        <div>

                            <div class="text-xs font-bold text-indigo-700 dark:text-indigo-300">
                                Contoh
                            </div>

                            <p class="text-[10px] leading-5 text-indigo-600 dark:text-indigo-400 mt-1">
                                Jika Garam menggunakan satuan gram,
                                kamu dapat membuat:
                                <strong>5 Gram = 1 Sendok Teh</strong>.
                            </p>

                        </div>

                    </div>

                </div>


                <div
                    class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                >

                    <div>

                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                            Jumlah Tujuan
                        </label>

                        <input
                            type="number"
                            name="jumlah_tujuan"
                            min="0.0001"
                            step="0.0001"
                            required
                            placeholder="Contoh: 1"
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs outline-none focus:ring-2 focus:ring-indigo-500"
                        >

                    </div>


                    <div>

                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                            Satuan Tujuan
                        </label>

                        <select
                            name="satuan_tujuan"
                            required
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-indigo-500"
                        >

                            <option value="">
                                -- Pilih Satuan --
                            </option>

                            <option value="gram">Gram</option>
                            <option value="kg">Kilogram</option>
                            <option value="ml">Mililiter</option>
                            <option value="liter">Liter</option>
                            <option value="pcs">Pcs</option>
                            <option value="butir">Butir</option>
                            <option value="buah">Buah</option>
                            <option value="lembar">Lembar</option>
                            <option value="batang">Batang</option>
                            <option value="ikat">Ikat</option>
                            <option value="potong">Potong</option>
                            <option value="iris">Iris</option>
                            <option value="sendok_teh">Sendok Teh</option>
                            <option value="sendok_makan">Sendok Makan</option>
                            <option value="sendok_nasi">Sendok Nasi</option>
                            <option value="sendok_sayur">Sendok Sayur</option>
                            <option value="gelas">Gelas</option>
                            <option value="cangkir">Cangkir</option>
                            <option value="pinch">Sejumput</option>

                        </select>

                    </div>

                </div>


                <div class="flex gap-2 pt-2">

                    <button
                        type="button"
                        onclick="closeModalTambahKonversi()"
                        class="flex-1 px-4 py-3 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold hover:bg-slate-200 dark:hover:bg-slate-700"
                    >
                        Batal
                    </button>

                    <button
                        type="submit"
                        class="flex-1 px-4 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold"
                    >
                        <i class="fa-solid fa-floppy-disk mr-1"></i>
                        Simpan Konversi
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- MODAL EDIT -->

<div
    id="modal-edit-konversi"
    class="fixed inset-0 z-[100] hidden bg-slate-950/60 backdrop-blur-sm p-4 overflow-y-auto"
>

    <div class="min-h-full flex items-center justify-center">

        <div
            class="w-full max-w-lg bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 overflow-hidden"
        >

            <div
                class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between"
            >

                <div>

                    <h2 class="text-base font-bold text-slate-800 dark:text-white">
                        Edit Konversi
                    </h2>

                    <p
                        id="edit-konversi-bahan-label"
                        class="text-[10px] text-slate-500 mt-1"
                    ></p>

                </div>

                <button
                    type="button"
                    onclick="closeModalEditKonversi()"
                    class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500"
                >
                    <i class="fa-solid fa-xmark"></i>
                </button>

            </div>


            <form
                method="POST"
                action="../../../../process/produk-inventaris/konversi_process.php"
                class="p-5 space-y-5"
            >

                <input
                    type="hidden"
                    name="toko_id"
                    value="<?= (int)$toko_id ?>"
                >

                <input
                    type="hidden"
                    name="action_konversi"
                    value="edit"
                >

                <input
                    type="hidden"
                    name="id"
                    id="edit-konversi-id"
                >


                <div
                    class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                >

                    <div>

                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                            Jumlah Asal
                        </label>

                        <input
                            type="number"
                            name="jumlah_asal"
                            id="edit-jumlah-asal"
                            min="0.0001"
                            step="0.0001"
                            required
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs outline-none focus:ring-2 focus:ring-indigo-500"
                        >

                    </div>


                    <div>

                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                            Satuan Asal
                        </label>

                        <input
                            type="text"
                            id="edit-satuan-asal"
                            readonly
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-800 text-xs text-slate-500 cursor-not-allowed"
                        >

                    </div>

                </div>


                <div
                    class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                >

                    <div>

                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                            Jumlah Tujuan
                        </label>

                        <input
                            type="number"
                            name="jumlah_tujuan"
                            id="edit-jumlah-tujuan"
                            min="0.0001"
                            step="0.0001"
                            required
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs outline-none focus:ring-2 focus:ring-indigo-500"
                        >

                    </div>


                    <div>

                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-2">
                            Satuan Tujuan
                        </label>

                        <select
                            name="satuan_tujuan"
                            id="edit-satuan-tujuan"
                            required
                            class="w-full px-3.5 py-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs outline-none focus:ring-2 focus:ring-indigo-500"
                        >

                            <option value="gram">Gram</option>
                            <option value="kg">Kilogram</option>
                            <option value="ml">Mililiter</option>
                            <option value="liter">Liter</option>
                            <option value="pcs">Pcs</option>
                            <option value="butir">Butir</option>
                            <option value="buah">Buah</option>
                            <option value="lembar">Lembar</option>
                            <option value="batang">Batang</option>
                            <option value="ikat">Ikat</option>
                            <option value="potong">Potong</option>
                            <option value="iris">Iris</option>
                            <option value="sendok_teh">Sendok Teh</option>
                            <option value="sendok_makan">Sendok Makan</option>
                            <option value="sendok_nasi">Sendok Nasi</option>
                            <option value="sendok_sayur">Sendok Sayur</option>
                            <option value="gelas">Gelas</option>
                            <option value="cangkir">Cangkir</option>
                            <option value="pinch">Sejumput</option>

                        </select>

                    </div>

                </div>


                <div class="flex gap-2 pt-2">

                    <button
                        type="button"
                        onclick="closeModalEditKonversi()"
                        class="flex-1 px-4 py-3 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs font-bold"
                    >
                        Batal
                    </button>

                    <button
                        type="submit"
                        class="flex-1 px-4 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold"
                    >
                        <i class="fa-solid fa-floppy-disk mr-1"></i>
                        Simpan Perubahan
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<script>

function openModalTambahKonversi() {
    const modal =
        document.getElementById(
            'modal-tambah-konversi'
        );

    if (modal) {
        modal.classList.remove('hidden');
    }
}

function closeModalTambahKonversi() {
    const modal =
        document.getElementById(
            'modal-tambah-konversi'
        );

    if (modal) {
        modal.classList.add('hidden');
    }
}

function openModalEditKonversi() {
    const modal =
        document.getElementById(
            'modal-edit-konversi'
        );

    if (modal) {
        modal.classList.remove('hidden');
    }
}

function closeModalEditKonversi() {
    const modal =
        document.getElementById(
            'modal-edit-konversi'
        );

    if (modal) {
        modal.classList.add('hidden');
    }
}

function updateSatuanAsalTambah() {

    const select =
        document.getElementById(
            'tambah-bahan-baku'
        );

    const input =
        document.getElementById(
            'tambah-satuan-asal'
        );

    if (!select || !input) {
        return;
    }

    const option =
        select.options[
            select.selectedIndex
        ];

    if (!option) {
        input.value = '';
        return;
    }

    const satuan =
        option.dataset.satuan || '';

    input.value =
        labelSatuanKonversi(satuan);
}

function labelSatuanKonversi(satuan) {

    const map = {
        gram: 'Gram',
        g: 'Gram',
        kg: 'Kilogram',
        ml: 'Mililiter',
        liter: 'Liter',
        l: 'Liter',
        pcs: 'Pcs',
        butir: 'Butir',
        buah: 'Buah',
        lembar: 'Lembar',
        batang: 'Batang',
        ikat: 'Ikat',
        potong: 'Potong',
        iris: 'Iris',
        sendok_teh: 'Sendok Teh',
        sendok_makan: 'Sendok Makan',
        sendok_nasi: 'Sendok Nasi',
        sendok_sayur: 'Sendok Sayur',
        gelas: 'Gelas',
        cangkir: 'Cangkir',
        pinch: 'Sejumput'
    };

    const key =
        String(satuan)
            .trim()
            .toLowerCase();

    return map[key] ||
        key.replace(
            /_/g,
            ' '
        );
}

function editKonversi(data) {

    if (!data) {
        return;
    }

    const id =
        document.getElementById(
            'edit-konversi-id'
        );

    const bahanLabel =
        document.getElementById(
            'edit-konversi-bahan-label'
        );

    const jumlahAsal =
        document.getElementById(
            'edit-jumlah-asal'
        );

    const satuanAsal =
        document.getElementById(
            'edit-satuan-asal'
        );

    const jumlahTujuan =
        document.getElementById(
            'edit-jumlah-tujuan'
        );

    const satuanTujuan =
        document.getElementById(
            'edit-satuan-tujuan'
        );

    if (id) {
        id.value =
            data.id || '';
    }

    if (bahanLabel) {

        bahanLabel.textContent =
            data.nama_item
                ? data.nama_item
                : '';
    }

    if (jumlahAsal) {

        jumlahAsal.value =
            data.jumlah_asal || '';
    }

    if (satuanAsal) {

        satuanAsal.value =
            labelSatuanKonversi(
                data.satuan_asal || ''
            );
    }

    if (jumlahTujuan) {

        jumlahTujuan.value =
            data.jumlah_tujuan || '';
    }

    if (satuanTujuan) {

        satuanTujuan.value =
            data.satuan_tujuan || '';
    }

    openModalEditKonversi();
}

document.addEventListener(
    'click',
    function(event) {

        const tambah =
            document.getElementById(
                'modal-tambah-konversi'
            );

        const edit =
            document.getElementById(
                'modal-edit-konversi'
            );

        if (
            event.target === tambah
        ) {
            closeModalTambahKonversi();
        }

        if (
            event.target === edit
        ) {
            closeModalEditKonversi();
        }
    }
);

document.addEventListener(
    'keydown',
    function(event) {

        if (
            event.key !== 'Escape'
        ) {
            return;
        }

        closeModalTambahKonversi();
        closeModalEditKonversi();
    }
);

</script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
?>