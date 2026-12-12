
<?php

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';


if (!$active_toko_id) {
    echo "<script>
        alert('Silakan pilih toko terlebih dahulu!');
        window.location.href='../dashboard.php';
    </script>";
    exit;
}


function resep_h($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


$resep_by_produk = [];
$load_error = '';

try {

    $stmt = $pdo->prepare("
        SELECT
            p.id AS produk_id,
            p.nama_produk,
            p.foto_produk,
            p.aktif AS produk_aktif,
            p.mode_stok AS produk_mode_stok,

            k.nama_kategori,

            ri.id AS resep_id,
            ri.bahan_baku_id,
            ri.jumlah_pakai,

            bb.nama_item,
            bb.satuan,
            bb.stok AS stok_bahan,
            bb.aktif AS bahan_aktif

        FROM produk p

        INNER JOIN resep rs
            ON rs.produk_id = p.id

        INNER JOIN item_resep ri
            ON ri.resep_id = rs.id

        INNER JOIN bahan_baku bb
            ON bb.id = ri.bahan_baku_id

        LEFT JOIN kategori k
            ON k.id = p.kategori_id

        WHERE p.toko_id = :toko_id

        ORDER BY
            p.nama_produk ASC,
            ri.id ASC
    ");

    $stmt->execute([
        ':toko_id' => $active_toko_id
    ]);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    /*
    |--------------------------------------------------------------------------
    | KONVERSI YANG BENAR-BENAR DIPAKAI TIAP BARIS RESEP
    |--------------------------------------------------------------------------
    | Sumber: konversi_pemakaian_resep (dibuat saat resep disimpan dengan
    | opsi konversi), terhubung ke komponen resep lewat resep_item_id dan lewat FK bahan_baku_konversi_id ke
    | konversi_bahan_baku milik bahan resep tersebut.
    |
    | Baris resep yang tidak memakai konversi tidak mendapat data apa pun,
    | sehingga konversi bahan lain / definisi konversi yang tidak dipilih
    | resep ini tidak ikut tampil.
    */
    $pemakaian_by_resep = [];

    $resep_ids = array_values(array_unique(array_map(
        'intval',
        array_column($rows, 'resep_id')
    )));

    if (!empty($resep_ids)) {
        $placeholders = implode(',', array_fill(0, count($resep_ids), '?'));

        $stmtPemakaian = $pdo->prepare("
            SELECT
                rkp.resep_item_id,
                rkp.bahan_baku_konversi_id,
                rkp.jumlah_konversi,
                bk.satuan_tujuan AS satuan_konversi,
                ri.jumlah_pakai AS jumlah_dasar,
                bb.satuan AS satuan_dasar
            FROM konversi_pemakaian_resep rkp
            INNER JOIN item_resep ri
                ON ri.id = rkp.resep_item_id
            INNER JOIN bahan_baku bb
                ON bb.id = ri.bahan_baku_id
            LEFT JOIN konversi_bahan_baku bk
                ON bk.id = rkp.bahan_baku_konversi_id
               AND bk.bahan_baku_id = ri.bahan_baku_id
            WHERE rkp.resep_item_id IN ($placeholders)
            ORDER BY rkp.id ASC
        ");
        $stmtPemakaian->execute($resep_ids);

        foreach ($stmtPemakaian->fetchAll(PDO::FETCH_ASSOC) as $pk) {
            $pemakaian_by_resep[(int)$pk['resep_item_id']] = [
                'jumlah_konversi' => (float)$pk['jumlah_konversi'],
                'satuan_konversi' => $pk['satuan_konversi'],
                'jumlah_dasar'    => (float)$pk['jumlah_dasar'],
                'satuan_dasar'    => $pk['satuan_dasar']
            ];
        }
    }


    // Graf stok: untuk menurunkan resep bahan baku beresep (termasuk yang bersarang)
    $graf_stok = (new \App\Services\ProdukInventaris\KetersediaanService($pdo))->muatGrafStok((int)$active_toko_id);

    foreach ($rows as $row) {

        $produk_id = (int)$row['produk_id'];

        if (!isset($resep_by_produk[$produk_id])) {

            $resep_by_produk[$produk_id] = [
                'produk_id' => $produk_id,
                'nama_produk' => $row['nama_produk'],
                'foto_produk' => $row['foto_produk'],
                'nama_kategori' => $row['nama_kategori'],
                'produk_aktif' => (int)$row['produk_aktif'],
                'mode_stok' => $row['produk_mode_stok'] ?? 'otomatis',
                'bahan' => []
            ];
        }

        $resep_by_produk[$produk_id]['bahan'][] = [

            'resep_id' =>
                (int)$row['resep_id'],

            'bahan_baku_id' =>
                (int)$row['bahan_baku_id'],

            'nama_item' =>
                $row['nama_item'],

            'jumlah_pakai' =>
                (float)$row['jumlah_pakai'],

            'satuan' =>
                $row['satuan'],

            'stok_bahan' =>
                (float)$row['stok_bahan'],

            'bahan_aktif' =>
                (int)$row['bahan_aktif'],

            'konversi_dipakai' =>
                $pemakaian_by_resep[(int)$row['resep_id']] ?? null,

            // Resep bahan baku ini sendiri (komposisi per batch & setara takaran produk ini); null bila tanpa resep
            'resep_bahan' =>
                \App\Services\ProdukInventaris\KetersediaanService::susunDetailResepBahan(
                    $graf_stok,
                    (int)$row['bahan_baku_id'],
                    (float)$row['jumlah_pakai']
                )
        ];
    }


} catch (Throwable $e) {

    $load_error =
        'Gagal mengambil data resep. ' .
        $e->getMessage();
}


$total_produk_resep =
    count($resep_by_produk);

$total_komposisi =
    0;

$total_bahan_tidak_aktif =
    0;

$total_produk_aktif =
    0;


foreach (
    $resep_by_produk as $produk
) {

    $total_komposisi +=
        count($produk['bahan']);


    if (
        $produk['produk_aktif'] == 1
    ) {

        $total_produk_aktif++;

    }


    foreach (
        $produk['bahan'] as $bahan
    ) {

        if (
            $bahan['bahan_aktif'] != 1
        ) {

            $total_bahan_tidak_aktif++;

        }
    }
}


$resep_json = [];

foreach (
    $resep_by_produk as $produk
) {

    $bahan_json = [];

    foreach (
        $produk['bahan'] as $bahan
    ) {

        $bahan_json[] = [

            'nama' =>
                $bahan['nama_item'],

            'jumlah' =>
                $bahan['jumlah_pakai'],

            'satuan' =>
                $bahan['satuan'],

            'konversi_dipakai' =>
                $bahan['konversi_dipakai'],

            'stok' =>
                $bahan['stok_bahan'],

            'aktif' =>
                $bahan['bahan_aktif'],

            'resep_bahan' =>
                $bahan['resep_bahan']
        ];
    }


    $resep_json[] = [

        'id' =>
            $produk['produk_id'],

        'nama' =>
            $produk['nama_produk'],

        'kategori' =>
            $produk['nama_kategori'] ?: '-',

        'foto' =>
            $produk['foto_produk'],

        'aktif' =>
            $produk['produk_aktif'],

        'mode_stok' =>
            $produk['mode_stok'],

        'jumlah_bahan' =>
            count($produk['bahan']),

        'bahan' =>
            $bahan_json
    ];
}


$kategori_list = [];

foreach (
    $resep_by_produk as $produk
) {

    $kategori =
        trim(
            (string)$produk['nama_kategori']
        );

    if ($kategori !== '') {

        $kategori_list[
            strtolower($kategori)
        ] = $kategori;

    }
}

natcasesort($kategori_list);

?>


<main
    class="flex-1
           max-w-7xl
           w-full
           mx-auto
           px-4 sm:px-6 lg:px-8
           py-6 sm:py-8
           space-y-6"
>


    

    <section>

        <div
            class="flex
                   flex-col
                   sm:flex-row
                   sm:items-center
                   sm:justify-between
                   gap-4"
        >

            <div>

                <div
                    class="flex
                           items-center
                           gap-3"
                >

                    <div
                        class="w-11 h-11
                               rounded-2xl
                               bg-indigo-50
                               dark:bg-indigo-950/40
                               text-indigo-600
                               flex
                               items-center
                               justify-center"
                    >

                        <i
                            class="fa-solid
                                   fa-book-open
                                   text-lg"
                        ></i>

                    </div>


                    <div>

                        <h1
                            class="text-xl sm:text-2xl
                                   font-bold
                                   text-slate-900
                                   dark:text-white"
                        >
                            Resep Produk
                        </h1>

                        <p
                            class="text-sm
                                   text-slate-500
                                   dark:text-slate-400
                                   mt-0.5"
                        >
                            Lihat komposisi bahan yang
                            digunakan pada setiap produk.
                        </p>

                    </div>

                </div>

            </div>

        </div>

    </section>


    

    <?php if ($load_error !== ''): ?>

        <div
            class="rounded-2xl
                   border
                   border-rose-200
                   dark:border-rose-800
                   bg-rose-50
                   dark:bg-rose-950/30
                   p-4"
        >

            <div
                class="flex
                       items-start
                       gap-3
                       text-rose-700
                       dark:text-rose-300"
            >

                <i
                    class="fa-solid
                           fa-circle-exclamation
                           mt-0.5"
                ></i>

                <div>

                    <p
                        class="text-sm
                               font-bold"
                    >
                        Terjadi kesalahan
                    </p>

                    <p
                        class="text-xs
                               mt-1"
                    >
                        <?= resep_h($load_error) ?>
                    </p>

                </div>

            </div>

        </div>

    <?php endif; ?>


    

    <section
        class="grid
               grid-cols-1
               sm:grid-cols-2
               lg:grid-cols-3
               gap-4"
    >


        

        <div
            class="bg-white
                   dark:bg-slate-900
                   border
                   border-slate-200
                   dark:border-slate-800
                   rounded-2xl
                   p-5
                   shadow-sm"
        >

            <div
                class="flex
                       items-center
                       justify-between"
            >

                <div>

                    <p
                        class="text-xs
                               font-semibold
                               text-slate-500
                               dark:text-slate-400"
                    >
                        Produk Dengan Resep
                    </p>

                    <p
                        id="statProduk"
                        class="text-2xl
                               font-bold
                               text-slate-900
                               dark:text-white
                               mt-1"
                    >
                        <?= number_format(
                            $total_produk_resep
                        ) ?>
                    </p>

                </div>


                <div
                    class="w-10 h-10
                           rounded-xl
                           bg-indigo-50
                           dark:bg-indigo-950/40
                           text-indigo-600
                           flex
                           items-center
                           justify-center"
                >

                    <i
                        class="fa-solid fa-utensils"
                    ></i>

                </div>

            </div>

        </div>


        

        <div
            class="bg-white
                   dark:bg-slate-900
                   border
                   border-slate-200
                   dark:border-slate-800
                   rounded-2xl
                   p-5
                   shadow-sm"
        >

            <div
                class="flex
                       items-center
                       justify-between"
            >

                <div>

                    <p
                        class="text-xs
                               font-semibold
                               text-slate-500
                               dark:text-slate-400"
                    >
                        Total Komposisi
                    </p>

                    <p
                        id="statKomposisi"
                        class="text-2xl
                               font-bold
                               text-slate-900
                               dark:text-white
                               mt-1"
                    >
                        <?= number_format(
                            $total_komposisi
                        ) ?>
                    </p>

                </div>


                <div
                    class="w-10 h-10
                           rounded-xl
                           bg-emerald-50
                           dark:bg-emerald-950/40
                           text-emerald-600
                           flex
                           items-center
                           justify-center"
                >

                    <i
                        class="fa-solid
                               fa-layer-group"
                    ></i>

                </div>

            </div>

        </div>


        

        <div
            class="bg-white
                   dark:bg-slate-900
                   border
                   border-slate-200
                   dark:border-slate-800
                   rounded-2xl
                   p-5
                   shadow-sm"
        >

            <div
                class="flex
                       items-center
                       justify-between"
            >

                <div>

                    <p
                        class="text-xs
                               font-semibold
                               text-slate-500
                               dark:text-slate-400"
                    >
                        Bahan Tidak Aktif
                    </p>

                    <p
                        id="statWarning"
                        class="text-2xl
                               font-bold
                               text-slate-900
                               dark:text-white
                               mt-1"
                    >
                        <?= number_format(
                            $total_bahan_tidak_aktif
                        ) ?>
                    </p>

                </div>


                <div
                    class="w-10 h-10
                           rounded-xl
                           bg-amber-50
                           dark:bg-amber-950/40
                           text-amber-600
                           flex
                           items-center
                           justify-center"
                >

                    <i
                        class="fa-solid
                               fa-triangle-exclamation"
                    ></i>

                </div>

            </div>

        </div>

    </section>


    

    <section
        class="bg-white
               dark:bg-slate-900
               border
               border-slate-200
               dark:border-slate-800
               rounded-2xl
               shadow-sm
               overflow-hidden"
    >


        

        <div
            class="p-4 sm:p-5
                   border-b
                   border-slate-100
                   dark:border-slate-800"
        >

            <div
                class="flex
                       flex-col
                       lg:flex-row
                       gap-3"
            >


                

                <div
                    class="relative
                           flex-1"
                >

                    <i
                        class="fa-solid
                               fa-magnifying-glass
                               absolute
                               left-4
                               top-1/2
                               -translate-y-1/2
                               text-slate-400"
                    ></i>


                    <input
                        type="text"
                        id="searchResep"
                        autocomplete="off"
                        placeholder="Cari produk atau bahan..."
                        class="w-full
                               pl-11
                               pr-4
                               py-3
                               rounded-xl
                               border
                               border-slate-200
                               dark:border-slate-700
                               bg-slate-50
                               dark:bg-slate-800
                               text-sm
                               text-slate-800
                               dark:text-white
                               outline-none
                               focus:border-indigo-500
                               focus:ring-2
                               focus:ring-indigo-500/20
                               transition"
                    >

                </div>


                

                <select
                    id="filterKategori"
                    class="w-full
                           lg:w-56
                           px-4
                           py-3
                           rounded-xl
                           border
                           border-slate-200
                           dark:border-slate-700
                           bg-slate-50
                           dark:bg-slate-800
                           text-sm
                           text-slate-700
                           dark:text-slate-200
                           outline-none
                           focus:border-indigo-500
                           focus:ring-2
                           focus:ring-indigo-500/20"
                >

                    <option value="">
                        Semua Kategori
                    </option>


                    <?php foreach (
                        $kategori_list
                        as $kategori
                    ): ?>

                        <option
                            value="<?= resep_h(
                                strtolower(
                                    $kategori
                                )
                            ) ?>"
                        >
                            <?= resep_h(
                                $kategori
                            ) ?>
                        </option>

                    <?php endforeach; ?>

                </select>


                

                <select
                    id="filterStatus"
                    class="w-full
                           lg:w-48
                           px-4
                           py-3
                           rounded-xl
                           border
                           border-slate-200
                           dark:border-slate-700
                           bg-slate-50
                           dark:bg-slate-800
                           text-sm
                           text-slate-700
                           dark:text-slate-200
                           outline-none
                           focus:border-indigo-500
                           focus:ring-2
                           focus:ring-indigo-500/20"
                >

                    <option value="">
                        Semua Status
                    </option>

                    <option value="aktif">
                        Produk Aktif
                    </option>

                    <option value="nonaktif">
                        Produk Nonaktif
                    </option>

                </select>


                

                <button
                    type="button"
                    onclick="resetFilterResep()"
                    class="px-4
                           py-3
                           rounded-xl
                           border
                           border-slate-200
                           dark:border-slate-700
                           text-slate-600
                           dark:text-slate-300
                           hover:bg-slate-50
                           dark:hover:bg-slate-800
                           text-xs
                           font-bold
                           transition
                           whitespace-nowrap"
                >

                    <i
                        class="fa-solid
                               fa-rotate-left
                               mr-1"
                    ></i>

                    Reset

                </button>

            </div>

        </div>


        

        <div
            class="px-4 sm:px-5
                   py-3
                   bg-slate-50/70
                   dark:bg-slate-800/30
                   border-b
                   border-slate-100
                   dark:border-slate-800"
        >

            <p
                id="resultInfo"
                class="text-xs
                       text-slate-500
                       dark:text-slate-400"
            >
                Menampilkan
                <?= number_format(
                    $total_produk_resep
                ) ?>
                produk
            </p>

        </div>


        

        <div
            class="overflow-x-auto"
        >

            <table
                class="w-full
                       text-left"
            >

                <thead
                    class="bg-slate-50
                           dark:bg-slate-800/70"
                >

                    <tr>

                        <th
                            class="px-5 sm:px-6
                                   py-4
                                   text-[10px]
                                   uppercase
                                   tracking-wider
                                   font-bold
                                   text-slate-500
                                   dark:text-slate-400"
                        >
                            Produk
                        </th>


                        <th
                            class="px-4
                                   py-4
                                   text-[10px]
                                   uppercase
                                   tracking-wider
                                   font-bold
                                   text-slate-500
                                   dark:text-slate-400"
                        >
                            Kategori
                        </th>


                        <th
                            class="px-4
                                   py-4
                                   text-center
                                   text-[10px]
                                   uppercase
                                   tracking-wider
                                   font-bold
                                   text-slate-500
                                   dark:text-slate-400"
                        >
                            Komposisi
                        </th>


                        <th
                            class="px-4
                                   py-4
                                   text-[10px]
                                   uppercase
                                   tracking-wider
                                   font-bold
                                   text-slate-500
                                   dark:text-slate-400"
                        >
                            Status
                        </th>


                        <th
                            class="px-5 sm:px-6
                                   py-4
                                   text-right
                                   text-[10px]
                                   uppercase
                                   tracking-wider
                                   font-bold
                                   text-slate-500
                                   dark:text-slate-400"
                        >
                            Detail
                        </th>

                    </tr>

                </thead>


                <tbody
                    id="resepTableBody"
                    class="divide-y
                           divide-slate-100
                           dark:divide-slate-800"
                >


                    <?php if (
                        empty(
                            $resep_by_produk
                        )
                    ): ?>

                        <tr>

                            <td
                                colspan="5"
                                class="px-6
                                       py-16
                                       text-center"
                            >

                                <div
                                    class="flex
                                           flex-col
                                           items-center"
                                >

                                    <div
                                        class="w-14 h-14
                                               rounded-2xl
                                               bg-slate-100
                                               dark:bg-slate-800
                                               text-slate-400
                                               flex
                                               items-center
                                               justify-center
                                               mb-4"
                                    >

                                        <i
                                            class="fa-solid
                                                   fa-book-open
                                                   text-xl"
                                        ></i>

                                    </div>


                                    <h3
                                        class="font-bold
                                               text-slate-700
                                               dark:text-slate-200"
                                    >
                                        Belum ada resep
                                    </h3>


                                    <p
                                        class="text-xs
                                               text-slate-400
                                               mt-1"
                                    >
                                        Produk yang memiliki
                                        komposisi bahan akan
                                        muncul di halaman ini.
                                    </p>

                                </div>

                            </td>

                        </tr>

                    <?php else: ?>


                        <?php foreach (
                            $resep_by_produk
                            as $produk
                        ): ?>

                            <?php

                            $produk_id =
                                (int)
                                $produk['produk_id'];

                            $nama_produk =
                                $produk['nama_produk'];

                            $kategori =
                                $produk['nama_kategori']
                                ?: '-';

                            $jumlah_bahan =
                                count(
                                    $produk['bahan']
                                );


                            

                            $search_text =
                                strtolower(
                                    $nama_produk .
                                    ' ' .
                                    $kategori
                                );


                            foreach (
                                $produk['bahan']
                                as $bahan
                            ) {

                                $search_text .=
                                    ' ' .
                                    strtolower(
                                        $bahan['nama_item']
                                    );
                            }

                            ?>

                            <tr
                                class="resep-row
                                       hover:bg-slate-50
                                       dark:hover:bg-slate-800/40
                                       transition"
                                data-produk-id="<?= $produk_id ?>"
                                data-kategori="<?= resep_h(
                                    strtolower(
                                        $kategori
                                    )
                                ) ?>"
                                data-status="<?= $produk['produk_aktif']
                                    ? 'aktif'
                                    : 'nonaktif' ?>"
                                data-search="<?= resep_h(
                                    $search_text
                                ) ?>"
                            >


                                

                                <td
                                    class="px-5 sm:px-6
                                           py-4"
                                >

                                    <div
                                        class="flex
                                               items-center
                                               gap-3"
                                    >


                                        <?php if (
                                            !empty(
                                                $produk[
                                                    'foto_produk'
                                                ]
                                            )
                                        ): ?>

                                            <img
                                                src="../../../../upload-foto/foto-produk/<?= resep_h(
                                                    $produk[
                                                        'foto_produk'
                                                    ]
                                                ) ?>"
                                                alt="<?= resep_h(
                                                    $nama_produk
                                                ) ?>"
                                                class="w-11 h-11
                                                       rounded-xl
                                                       object-cover
                                                       border
                                                       border-slate-200
                                                       dark:border-slate-700"
                                                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                            >

                                            <div
                                                style="display:none"
                                                class="w-11 h-11
                                                       rounded-xl
                                                       bg-indigo-50
                                                       dark:bg-indigo-950/40
                                                       text-indigo-600
                                                       items-center
                                                       justify-center"
                                            >

                                                <i
                                                    class="fa-solid
                                                           fa-utensils"
                                                ></i>

                                            </div>

                                        <?php else: ?>

                                            <div
                                                class="w-11 h-11
                                                       rounded-xl
                                                       bg-indigo-50
                                                       dark:bg-indigo-950/40
                                                       text-indigo-600
                                                       flex
                                                       items-center
                                                       justify-center"
                                            >

                                                <i
                                                    class="fa-solid
                                                           fa-utensils"
                                                ></i>

                                            </div>

                                        <?php endif; ?>


                                        <div
                                            class="min-w-0"
                                        >

                                            <p
                                                class="text-sm
                                                       font-bold
                                                       text-slate-800
                                                       dark:text-white
                                                       truncate
                                                       max-w-[260px]"
                                            >
                                                <?= resep_h(
                                                    $nama_produk
                                                ) ?>
                                            </p>


                                            <p
                                                class="text-[10px]
                                                       text-slate-400
                                                       mt-0.5"
                                            >
                                                Produk #<?= $produk_id ?>
                                            </p>

                                        </div>

                                    </div>

                                </td>


                                

                                <td
                                    class="px-4
                                           py-4"
                                >

                                    <span
                                        class="inline-flex
                                               px-2.5
                                               py-1
                                               rounded-lg
                                               bg-slate-100
                                               dark:bg-slate-800
                                               text-slate-600
                                               dark:text-slate-300
                                               text-[11px]
                                               font-semibold"
                                    >
                                        <?= resep_h(
                                            $kategori
                                        ) ?>
                                    </span>

                                </td>


                                

                                <td
                                    class="px-4
                                           py-4
                                           text-center"
                                >

                                    <button
                                        type="button"
                                        onclick="lihatDetailResep(<?= $produk_id ?>)"
                                        class="inline-flex
                                               items-center
                                               gap-1.5
                                               px-3
                                               py-2
                                               rounded-xl
                                               bg-indigo-50
                                               dark:bg-indigo-950/40
                                               text-indigo-600
                                               dark:text-indigo-300
                                               hover:bg-indigo-100
                                               dark:hover:bg-indigo-900/50
                                               text-[11px]
                                               font-bold
                                               transition"
                                    >

                                        <i
                                            class="fa-solid
                                                   fa-list"
                                        ></i>

                                        <?= $jumlah_bahan ?>

                                        bahan

                                    </button>

                                </td>


                                

                                <td
                                    class="px-4
                                           py-4"
                                >

                                    <?php if (
                                        $produk[
                                            'produk_aktif'
                                        ]
                                    ): ?>

                                        <span
                                            class="inline-flex
                                                   items-center
                                                   gap-1.5
                                                   px-2.5
                                                   py-1
                                                   rounded-full
                                                   bg-emerald-50
                                                   dark:bg-emerald-950/40
                                                   text-emerald-700
                                                   dark:text-emerald-300
                                                   text-[10px]
                                                   font-bold"
                                        >

                                            <span
                                                class="w-1.5 h-1.5
                                                       rounded-full
                                                       bg-emerald-500"
                                            ></span>

                                            Aktif

                                        </span>

                                    <?php else: ?>

                                        <span
                                            class="inline-flex
                                                   items-center
                                                   gap-1.5
                                                   px-2.5
                                                   py-1
                                                   rounded-full
                                                   bg-slate-100
                                                   dark:bg-slate-800
                                                   text-slate-500
                                                   dark:text-slate-400
                                                   text-[10px]
                                                   font-bold"
                                        >

                                            <span
                                                class="w-1.5 h-1.5
                                                       rounded-full
                                                       bg-slate-400"
                                            ></span>

                                            Nonaktif

                                        </span>

                                    <?php endif; ?>

                                </td>


                                

                                <td
                                    class="px-5 sm:px-6
                                           py-4
                                           text-right"
                                >

                                    <button
                                        type="button"
                                        onclick="lihatDetailResep(<?= $produk_id ?>)"
                                        class="inline-flex
                                               items-center
                                               gap-2
                                               px-3
                                               py-2
                                               rounded-xl
                                               border
                                               border-slate-200
                                               dark:border-slate-700
                                               text-slate-600
                                               dark:text-slate-300
                                               hover:bg-slate-50
                                               dark:hover:bg-slate-800
                                               text-[11px]
                                               font-bold
                                               transition"
                                    >

                                        <i
                                            class="fa-solid
                                                   fa-eye"
                                        ></i>

                                        Lihat

                                    </button>

                                </td>

                            </tr>

                        <?php endforeach; ?>


                        

                        <tr
                            id="emptySearchRow"
                            class="hidden"
                        >

                            <td
                                colspan="5"
                                class="px-6
                                       py-16
                                       text-center"
                            >

                                <div
                                    class="flex
                                           flex-col
                                           items-center"
                                >

                                    <div
                                        class="w-14 h-14
                                               rounded-2xl
                                               bg-slate-100
                                               dark:bg-slate-800
                                               text-slate-400
                                               flex
                                               items-center
                                               justify-center
                                               mb-4"
                                    >

                                        <i
                                            class="fa-solid
                                                   fa-magnifying-glass
                                                   text-xl"
                                        ></i>

                                    </div>


                                    <h3
                                        class="font-bold
                                               text-slate-700
                                               dark:text-slate-200"
                                    >
                                        Resep tidak ditemukan
                                    </h3>


                                    <p
                                        class="text-xs
                                               text-slate-400
                                               mt-1"
                                    >
                                        Coba ubah kata pencarian
                                        atau filter.
                                    </p>

                                </div>

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>


<div
    id="modalDetailResep"
    class="fixed
           inset-0
           z-50
           flex
           items-center
           justify-center
           p-4
           bg-slate-950/60
           backdrop-blur-sm
           opacity-0
           pointer-events-none
           transition-all
           duration-300"
>

    <div
        id="modalDetailBox"
        class="w-full
               max-w-2xl
               max-h-[90vh]
               bg-white
               dark:bg-slate-900
               rounded-2xl
               border
               border-slate-200
               dark:border-slate-800
               shadow-2xl
               overflow-hidden
               transform
               scale-95
               transition-all
               duration-300"
    >


        

        <div
            class="flex
                   items-center
                   justify-between
                   px-5 sm:px-6
                   py-4
                   border-b
                   border-slate-100
                   dark:border-slate-800"
        >

            <div
                class="flex
                       items-center
                       gap-3"
            >

                <div
                    class="w-10 h-10
                           rounded-xl
                           bg-indigo-50
                           dark:bg-indigo-950/40
                           text-indigo-600
                           flex
                           items-center
                           justify-center"
                >

                    <i
                        class="fa-solid fa-utensils"
                    ></i>

                </div>


                <div>

                    <h3
                        id="detailNamaProduk"
                        class="font-bold
                               text-base
                               text-slate-900
                               dark:text-white"
                    >
                        Detail Resep
                    </h3>


                    <p
                        id="detailKategori"
                        class="text-xs
                               text-slate-400
                               mt-0.5"
                    >
                        -
                    </p>

                </div>

            </div>


            <button
                type="button"
                onclick="tutupDetailResep()"
                class="w-9 h-9
                       rounded-xl
                       text-slate-400
                       hover:text-slate-700
                       dark:hover:text-white
                       hover:bg-slate-100
                       dark:hover:bg-slate-800
                       transition"
            >

                <i
                    class="fa-solid fa-xmark"
                ></i>

            </button>

        </div>


        

        <div
            class="p-5 sm:p-6
                   overflow-y-auto
                   max-h-[65vh]"
        >

            <div
                class="flex
                       items-center
                       justify-between
                       mb-4"
            >

                <div>

                    <p
                        class="text-sm
                               font-bold
                               text-slate-800
                               dark:text-white"
                    >
                        Komposisi Bahan
                    </p>


                    <p
                        id="detailJumlahBahan"
                        class="text-xs
                               text-slate-400
                               mt-0.5"
                    >
                        -
                    </p>

                </div>


                <span
                    id="detailStatus"
                ></span>

            </div>


            <div
                id="detailBahanList"
                class="space-y-2"
            ></div>


            

            <div
                id="detailWarning"
                class="hidden
                       mt-4
                       p-3
                       rounded-xl
                       bg-amber-50
                       dark:bg-amber-950/30
                       border
                       border-amber-200
                       dark:border-amber-800
                       text-amber-700
                       dark:text-amber-300"
            >

                <div
                    class="flex
                           items-start
                           gap-2"
                >

                    <i
                        class="fa-solid
                               fa-triangle-exclamation
                               mt-0.5"
                    ></i>


                    <div>

                        <p
                            class="text-xs
                                   font-bold"
                        >
                            Perhatian
                        </p>


                        <p
                            class="text-[11px]
                                   mt-0.5"
                        >
                            Ada bahan dalam resep yang
                            sedang tidak aktif.
                        </p>

                    </div>

                </div>

            </div>

        </div>


        

        <div
            class="flex
                   justify-end
                   px-5 sm:px-6
                   py-4
                   border-t
                   border-slate-100
                   dark:border-slate-800
                   bg-slate-50/60
                   dark:bg-slate-800/30"
        >

            <button
                type="button"
                onclick="tutupDetailResep()"
                class="px-5
                       py-2.5
                       rounded-xl
                       bg-slate-800
                       hover:bg-slate-900
                       dark:bg-slate-700
                       dark:hover:bg-slate-600
                       text-white
                       text-xs
                       font-bold
                       transition"
            >

                Tutup

            </button>

        </div>

    </div>

</div>


<script>


const DATA_RESEP =
    <?= json_encode(
        $resep_json,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ) ?>;


const searchInput =
    document.getElementById(
        'searchResep'
    );

const filterKategori =
    document.getElementById(
        'filterKategori'
    );

const filterStatus =
    document.getElementById(
        'filterStatus'
    );

const resultInfo =
    document.getElementById(
        'resultInfo'
    );

const emptySearchRow =
    document.getElementById(
        'emptySearchRow'
    );


function filterResep()
{

    const keyword =
        (
            searchInput?.value ||
            ''
        )
        .trim()
        .toLowerCase();


    const kategori =
        (
            filterKategori?.value ||
            ''
        )
        .trim()
        .toLowerCase();


    const status =
        (
            filterStatus?.value ||
            ''
        )
        .trim()
        .toLowerCase();


    const rows =
        document.querySelectorAll(
            '.resep-row'
        );


    let visible =
        0;


    rows.forEach(
        row => {

            const searchText =
                (
                    row.dataset.search ||
                    ''
                )
                .toLowerCase();


            const rowKategori =
                (
                    row.dataset.kategori ||
                    ''
                )
                .toLowerCase();


            const rowStatus =
                (
                    row.dataset.status ||
                    ''
                )
                .toLowerCase();


            const cocokKeyword =
                !keyword ||
                searchText.includes(
                    keyword
                );


            const cocokKategori =
                !kategori ||
                rowKategori === kategori;


            const cocokStatus =
                !status ||
                rowStatus === status;


            const tampil =
                cocokKeyword &&
                cocokKategori &&
                cocokStatus;


            if (tampil) {

                row.classList.remove(
                    'hidden'
                );

                visible++;

            } else {

                row.classList.add(
                    'hidden'
                );

            }

        }
    );


    if (emptySearchRow) {

        if (visible === 0) {

            emptySearchRow
                .classList
                .remove('hidden');

        } else {

            emptySearchRow
                .classList
                .add('hidden');

        }

    }


    if (resultInfo) {

        resultInfo.textContent =
            `Menampilkan ${visible} produk`;

    }

}


function resetFilterResep()
{

    if (searchInput) {
        searchInput.value = '';
    }


    if (filterKategori) {
        filterKategori.value = '';
    }


    if (filterStatus) {
        filterStatus.value = '';
    }


    filterResep();

}


function getResepById(
    produkId
)
{

    return DATA_RESEP.find(
        item =>
            Number(item.id) ===
            Number(produkId)
    );

}


function formatJumlah(
    value
)
{

    const number =
        Number(value);


    if (
        !Number.isFinite(number)
    ) {

        return '0';

    }


    return number.toLocaleString(
        'id-ID',
        {
            maximumFractionDigits: 2
        }
    );

}


function escapeHtml(
    value
)
{

    const div =
        document.createElement(
            'div'
        );


    div.textContent =
        String(
            value ?? ''
        );


    return div.innerHTML;

}


function formatSatuan(value)
{
    const map = {
        gram: 'gram',
        g: 'gram',
        kg: 'kg',
        ml: 'ml',
        liter: 'liter',
        l: 'liter',
        pcs: 'pcs',
        butir: 'butir',
        buah: 'buah',
        lembar: 'lembar',
        batang: 'batang',
        ikat: 'ikat',
        potong: 'potong',
        iris: 'iris',
        sendok_teh: 'sendok teh',
        sendok_makan: 'sendok makan',
        sendok_nasi: 'sendok nasi',
        sendok_sayur: 'sendok sayur',
        gelas: 'gelas',
        cangkir: 'cangkir',
        pinch: 'sejumput'
    };

    const key = String(value ?? '').trim().toLowerCase();
    return map[key] || key.replace(/_/g, ' ');
}

function hitungKonversiDetail(bahan)
{
    // Hanya tampil bila baris resep ini memang disimpan memakai konversi.
    const konversi = bahan.konversi_dipakai;

    if (!konversi) {
        return '';
    }

    const jumlahKonversi = Number(konversi.jumlah_konversi);
    const jumlahNormal = Number(bahan.jumlah);
    const satuanNormal = String(bahan.satuan || '').trim();

    if (
        !Number.isFinite(jumlahKonversi) || jumlahKonversi <= 0 ||
        !Number.isFinite(jumlahNormal) || jumlahNormal <= 0 ||
        !konversi.satuan_konversi || !satuanNormal
    ) {
        return '';
    }

    return `${formatJumlah(jumlahKonversi)} ${formatSatuan(konversi.satuan_konversi)} / ${formatJumlah(jumlahNormal)} ${formatSatuan(satuanNormal)}`;
}

/*
 * Rincian resep sebuah bahan baku beresep di dalam detail resep produk.
 * Menampilkan komposisi per batch dan takaran setara untuk produk ini;
 * bahan baku beresep yang bersarang ditampilkan menjorok ke dalam.
 */
function buatDetailResepBahan(detail, tingkat)
{
    const wrap = document.createElement('div');

    wrap.className =
        'rounded-xl border border-amber-200 dark:border-amber-900/50 ' +
        'bg-amber-50/50 dark:bg-amber-950/20 p-3 space-y-2 ' +
        (tingkat > 0 ? 'ml-4' : 'ml-4 sm:ml-11');

    let html = `
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-[11px] font-bold text-amber-800 dark:text-amber-300">
                <i class="fa-solid fa-blender mr-1"></i>
                Resep ${escapeHtml(detail.nama)}
            </p>
            <span class="text-[10px] text-amber-700 dark:text-amber-400">
                1 batch = ${formatJumlah(detail.hasil_per_produksi)} ${escapeHtml(formatSatuan(detail.satuan))}
            </span>
        </div>

        <p class="text-[10px] text-slate-500 dark:text-slate-400">
            Untuk ${formatJumlah(detail.takaran)} ${escapeHtml(formatSatuan(detail.satuan))}
            yang dipakai produk ini:
        </p>

        <div class="space-y-1">
    `;

    detail.komponen.forEach(k => {
        html += `
            <div class="flex items-center justify-between gap-3 text-[11px]">
                <span class="text-slate-700 dark:text-slate-200 truncate">
                    ${escapeHtml(k.nama)}
                    ${k.anak
                        ? '<em class="text-amber-600">(beresep)</em>'
                        : ''}
                </span>
                <span class="shrink-0 text-right">
                    <b class="text-indigo-600 dark:text-indigo-300">
                        ${formatJumlah(k.per_takaran)} ${escapeHtml(formatSatuan(k.satuan))}
                    </b>
                    <span class="text-slate-400">
                        (${formatJumlah(k.per_batch)} / batch)
                    </span>
                </span>
            </div>
        `;
    });

    html += '</div>';

    wrap.innerHTML = html;

    detail.komponen.forEach(k => {
        if (k.anak) {
            wrap.appendChild(
                buatDetailResepBahan(k.anak, tingkat + 1)
            );
        }
    });

    return wrap;
}

function lihatDetailResep(
    produkId
)
{

    const resep =
        getResepById(
            produkId
        );


    if (!resep) {

        alert(
            'Data resep tidak ditemukan.'
        );

        return;

    }


    const modal =
        document.getElementById(
            'modalDetailResep'
        );

    const box =
        document.getElementById(
            'modalDetailBox'
        );


    const nama =
        document.getElementById(
            'detailNamaProduk'
        );

    const kategori =
        document.getElementById(
            'detailKategori'
        );

    const jumlah =
        document.getElementById(
            'detailJumlahBahan'
        );

    const status =
        document.getElementById(
            'detailStatus'
        );

    const list =
        document.getElementById(
            'detailBahanList'
        );

    const warning =
        document.getElementById(
            'detailWarning'
        );


    

    nama.textContent =
        resep.nama;


    kategori.textContent =
        resep.kategori;


    jumlah.textContent =
        `${resep.jumlah_bahan} bahan digunakan · Stok ` +
        (resep.mode_stok === 'catat_sendiri' ? 'catat sendiri' : 'otomatis');


    

    if (resep.aktif) {

        status.textContent =
            'Produk Aktif';

        status.className =
            'inline-flex items-center px-2.5 py-1 ' +
            'rounded-full bg-emerald-50 ' +
            'dark:bg-emerald-950/40 ' +
            'text-emerald-700 dark:text-emerald-300 ' +
            'text-[10px] font-bold';

    } else {

        status.textContent =
            'Produk Nonaktif';

        status.className =
            'inline-flex items-center px-2.5 py-1 ' +
            'rounded-full bg-slate-100 ' +
            'dark:bg-slate-800 ' +
            'text-slate-500 dark:text-slate-400 ' +
            'text-[10px] font-bold';

    }


    

    list.innerHTML = '';


    let adaBahanTidakAktif =
        false;


    

    resep.bahan.forEach(
        (bahan, index) => {

            const div =
                document.createElement(
                    'div'
                );


            const bahanTidakAktif =
                Number(
                    bahan.aktif
                ) !== 1;


            if (
                bahanTidakAktif
            ) {

                adaBahanTidakAktif =
                    true;

            }


            div.className =
                'flex items-center justify-between gap-4 ' +
                'p-3 rounded-xl border ' +
                (
                    bahanTidakAktif

                    ? 'border-amber-200 dark:border-amber-800 ' +
                      'bg-amber-50/50 dark:bg-amber-950/20'

                    : 'border-slate-100 dark:border-slate-800 ' +
                      'bg-slate-50/60 dark:bg-slate-800/30'
                );


            div.innerHTML = `

                <div
                    class="flex items-center gap-3 min-w-0"
                >

                    <div
                        class="w-8 h-8
                               rounded-lg
                               bg-white
                               dark:bg-slate-900
                               border
                               border-slate-200
                               dark:border-slate-700
                               flex
                               items-center
                               justify-center
                               text-[10px]
                               font-bold
                               text-slate-400
                               shrink-0"
                    >
                        ${index + 1}
                    </div>


                    <div
                        class="min-w-0"
                    >

                        <p
                            class="text-xs
                                   font-bold
                                   text-slate-800
                                   dark:text-white
                                   truncate"
                        >
                            ${escapeHtml(
                                bahan.nama
                            )}
                        </p>


                        ${
                            bahanTidakAktif

                            ? `
                                <p
                                    class="text-[10px]
                                           text-amber-600
                                           dark:text-amber-400
                                           mt-0.5"
                                >
                                    Bahan tidak aktif
                                </p>
                              `

                            : `
                                <p
                                    class="text-[10px]
                                           text-slate-400
                                           mt-0.5"
                                >
                                    Stok tersedia:
                                    ${formatJumlah(
                                        bahan.stok
                                    )}
                                    ${escapeHtml(
                                        bahan.satuan || ''
                                    )}
                                </p>
                              `
                        }

                    </div>

                </div>


                <div
                    class="text-right
                           shrink-0"
                >

                    <p
                        class="text-sm
                               font-bold
                               text-indigo-600
                               dark:text-indigo-300"
                    >
                        ${escapeHtml(
                            hitungKonversiDetail(bahan) ||
                            `${formatJumlah(bahan.jumlah)} ${formatSatuan(bahan.satuan)}`
                        )}
                    </p>

                    ${
                        hitungKonversiDetail(bahan)
                            ? `<p class="text-[10px] text-slate-400">Jumlah normal awal</p>`
                            : ''
                    }

                </div>

            `;


            list.appendChild(
                div
            );

            // Resep bahan baku ini sendiri (bila bahan ini punya resep)
            if (bahan.resep_bahan) {
                list.appendChild(
                    buatDetailResepBahan(
                        bahan.resep_bahan,
                        0
                    )
                );
            }

        }
    );


    

    if (
        adaBahanTidakAktif
    ) {

        warning
            .classList
            .remove(
                'hidden'
            );

    } else {

        warning
            .classList
            .add(
                'hidden'
            );

    }


    

    modal
        .classList
        .remove(
            'opacity-0',
            'pointer-events-none'
        );


    box
        .classList
        .remove(
            'scale-95'
        );


    box
        .classList
        .add(
            'scale-100'
        );


    document.body.classList.add(
        'overflow-hidden'
    );

}


function tutupDetailResep()
{

    const modal =
        document.getElementById(
            'modalDetailResep'
        );

    const box =
        document.getElementById(
            'modalDetailBox'
        );


    box
        .classList
        .remove(
            'scale-100'
        );


    box
        .classList
        .add(
            'scale-95'
        );


    modal
        .classList
        .add(
            'opacity-0',
            'pointer-events-none'
        );


    document.body.classList.remove(
        'overflow-hidden'
    );

}


document
    .getElementById(
        'modalDetailResep'
    )
    ?.addEventListener(
        'click',
        function (event) {

            if (
                event.target === this
            ) {

                tutupDetailResep();

            }

        }
    );


document.addEventListener(
    'keydown',
    function (event) {

        if (
            event.key === 'Escape'
        ) {

            tutupDetailResep();

        }

    }
);


searchInput?.addEventListener(
    'input',
    filterResep
);

filterKategori?.addEventListener(
    'change',
    filterResep
);

filterStatus?.addEventListener(
    'change',
    filterResep
);


filterResep();

</script>


<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
?>

