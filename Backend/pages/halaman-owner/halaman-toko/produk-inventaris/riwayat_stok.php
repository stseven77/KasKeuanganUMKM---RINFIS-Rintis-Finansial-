<?php
// pages/halaman-owner/riwayat_stok.php
require_once __DIR__ . '/../../../../include/halaman-owner/header.php';

if (!$active_toko_id) {
    echo "<script>
        alert('Silakan pilih toko terlebih dahulu!');
        window.location.href='../dashboard.php';
    </script>";
    exit;
}

/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/
function rs_h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rs_number($value): string
{
    $value = (float)$value;

    return rtrim(
        rtrim(
            number_format($value, 2, ',', '.'),
            '0'
        ),
        ','
    );
}

function rs_jenis_label(string $jenis): string
{
    switch ($jenis) {
        case 'masuk':
            return 'Stok Masuk';

        case 'keluar':
            return 'Stok Keluar';

        case 'penyesuaian':
            return 'Penyesuaian';

        case 'retur':
            return 'Retur';

        default:
            return ucfirst($jenis);
    }
}

function rs_jenis_badge(string $jenis): array
{
    switch ($jenis) {
        case 'masuk':
            return [
                'bg-emerald-50 dark:bg-emerald-950/40',
                'text-emerald-600 dark:text-emerald-400',
                'border-emerald-200 dark:border-emerald-800/50',
                'Stok Masuk'
            ];

        case 'keluar':
            return [
                'bg-rose-50 dark:bg-rose-950/40',
                'text-rose-600 dark:text-rose-400',
                'border-rose-200 dark:border-rose-800/50',
                'Stok Keluar'
            ];

        case 'penyesuaian':
            return [
                'bg-amber-50 dark:bg-amber-950/40',
                'text-amber-600 dark:text-amber-400',
                'border-amber-200 dark:border-amber-800/50',
                'Penyesuaian'
            ];

        case 'retur':
            return [
                'bg-violet-50 dark:bg-violet-950/40',
                'text-violet-600 dark:text-violet-400',
                'border-violet-200 dark:border-violet-800/50',
                'Retur'
            ];

        default:
            return [
                'bg-slate-100 dark:bg-slate-800',
                'text-slate-600 dark:text-slate-400',
                'border-slate-200 dark:border-slate-700',
                ucfirst($jenis)
            ];
    }
}

/*
|--------------------------------------------------------------------------
| AMBIL RIWAYAT STOK
|--------------------------------------------------------------------------
|
| Hanya mengambil data milik toko aktif.
| JOIN bahan_baku menentukan toko pemilik baris riwayat (riwayat_stok tidak punya toko_id).
|
*/
$toko_id = (int)$active_toko_id;

/*
 * riwayat_stok tidak punya toko_id: tokonya = toko bahan bakunya (JOIN bahan_baku). Baris riwayat PRODUK sudah tidak ada
 * (diarsipkan ke riwayat_stok_produk_lama pada normalisasi 02-12-2026). Pelaku = riwayat_stok.pengguna_id.
 */
$stmt = $pdo->prepare("
    SELECT
        rs.id,
        rs.bahan_baku_id,
        rs.jenis_pergerakan,
        rs.jumlah,
        rs.stok_sebelum,
        rs.stok_sesudah,
        rs.keterangan,
        rs.dibuat_pada,

        bb.nama_item AS nama_item,
        bb.satuan AS satuan,
        bb.aktif AS bahan_aktif,
        us.nama AS pelaku_nama

    FROM riwayat_stok rs

    JOIN bahan_baku bb
        ON bb.id = rs.bahan_baku_id

    LEFT JOIN pengguna us
        ON us.id = rs.pengguna_id

    WHERE bb.toko_id = :toko_id

    ORDER BY rs.dibuat_pada DESC, rs.id DESC
");

$stmt->execute([
    ':toko_id' => $toko_id
]);

$riwayat_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| STATISTIK
|--------------------------------------------------------------------------
*/
$total_mutasi = count($riwayat_list);

$total_masuk = 0;
$total_keluar = 0;
$total_penyesuaian = 0;

foreach ($riwayat_list as $r) {

    $jenis = strtolower((string)$r['jenis_pergerakan']);
    $jumlah = (float)$r['jumlah'];

    if ($jenis === 'masuk') {
        $total_masuk += abs($jumlah);
    }

    if ($jenis === 'keluar') {
        $total_keluar += abs($jumlah);
    }

    if ($jenis === 'penyesuaian') {
        $total_penyesuaian++;
    }
}

/*
|--------------------------------------------------------------------------
| FILTER BAHAN
|--------------------------------------------------------------------------
*/
$bahan_filter = [];

foreach ($riwayat_list as $r) {

    $nama = trim((string)($r['nama_item'] ?? ''));

    if ($nama !== '') {
        $bahan_filter[$nama] = $nama;
    }
}

natcasesort($bahan_filter);
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6">

    <!-- =========================================================
         STATISTIK
    ========================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">

        <!-- Total Mutasi -->
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">

            <div>
                <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                    Total Mutasi
                </div>

                <div id="statTotalMutasi"
                     class="text-2xl font-bold text-slate-900 dark:text-white mt-1">
                    <?= number_format($total_mutasi, 0, ',', '.') ?>
                </div>
            </div>

            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-lg">
                <i class="fa-solid fa-arrows-rotate"></i>
            </div>

        </div>


        <!-- Stok Masuk -->
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">

            <div>
                <div class="text-[11px] font-bold text-emerald-500 uppercase tracking-wider">
                    Stok Masuk
                </div>

                <div id="statStokMasuk"
                     class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1">
                    +<?= rs_number($total_masuk) ?>
                </div>
            </div>

            <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-lg">
                <i class="fa-solid fa-arrow-down-long"></i>
            </div>

        </div>


        <!-- Stok Keluar -->
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">

            <div>
                <div class="text-[11px] font-bold text-rose-500 uppercase tracking-wider">
                    Stok Keluar
                </div>

                <div id="statStokKeluar"
                     class="text-2xl font-bold text-rose-600 dark:text-rose-400 mt-1">
                    -<?= rs_number($total_keluar) ?>
                </div>
            </div>

            <div class="w-10 h-10 rounded-xl bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 flex items-center justify-center text-lg">
                <i class="fa-solid fa-arrow-up-long"></i>
            </div>

        </div>


        <!-- Penyesuaian -->
        <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center justify-between">

            <div>
                <div class="text-[11px] font-bold text-amber-500 uppercase tracking-wider">
                    Penyesuaian
                </div>

                <div id="statPenyesuaian"
                     class="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1">
                    <?= number_format($total_penyesuaian, 0, ',', '.') ?>
                </div>
            </div>

            <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center text-lg">
                <i class="fa-solid fa-sliders"></i>
            </div>

        </div>

    </div>


    <!-- =========================================================
         TABEL RIWAYAT
    ========================================================== -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">

        <!-- HEADER + FILTER -->
        <div class="p-6 border-b border-slate-200 dark:border-slate-800 space-y-4">

            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">

                <div>
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">
                        Log Pergerakan Persediaan
                    </h2>

                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Catatan historis pergerakan stok bahan baku.
                    </p>
                </div>

                <!--
                    TIDAK ADA TOMBOL TAMBAH MUTASI.
                    Mutasi dibuat otomatis oleh proses stok.
                -->
                <div class="px-3 py-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900/50 text-indigo-600 dark:text-indigo-400 text-[11px] font-semibold flex items-center gap-2">
                    <i class="fa-solid fa-lock"></i>
                    <span>Riwayat Otomatis</span>
                </div>

            </div>


            <!-- FILTER -->
            <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3 pt-2">

                <div class="flex flex-col md:flex-row items-stretch md:items-center gap-3 flex-1">

                    <!-- SEARCH -->
                    <div class="relative w-full md:w-80 shrink-0">

                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-slate-400">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </span>

                        <input
                            type="text"
                            id="searchInput"
                            oninput="filterLogStok()"
                            placeholder="Cari bahan, produk, atau keterangan..."
                            class="w-full bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl pl-10 pr-4 py-2 text-xs text-slate-900 dark:text-white placeholder-slate-400 outline-none focus:ring-2 focus:ring-indigo-500 transition"
                        >

                    </div>


                    <!-- SELECT FILTER -->
                    <div class="grid grid-cols-1 md:flex items-center gap-2 flex-1">

                        <!-- JENIS -->
                        <select
                            id="filterJenis"
                            onchange="filterLogStok()"
                            class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs rounded-xl px-3 py-2 outline-none focus:ring-2 focus:ring-indigo-500 transition w-full md:w-auto"
                        >
                            <option value="">Semua Jenis</option>
                            <option value="masuk">Stok Masuk</option>
                            <option value="keluar">Stok Keluar</option>
                            <option value="penyesuaian">Penyesuaian</option>
                            <option value="retur">Retur</option>
                        </select>


                        <!-- BAHAN -->
                        <select
                            id="filterBahan"
                            onchange="filterLogStok()"
                            class="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs rounded-xl px-3 py-2 outline-none focus:ring-2 focus:ring-indigo-500 transition w-full md:w-auto"
                        >

                            <option value="">
                                Semua Bahan &amp; Produk
                            </option>

                            <?php foreach ($bahan_filter as $nama_bahan): ?>

                                <option value="<?= rs_h($nama_bahan) ?>">
                                    <?= rs_h($nama_bahan) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>


                <!-- COUNTER -->
                <div class="flex items-center justify-between lg:justify-end gap-4 shrink-0 pt-1 lg:pt-0">

                    <span
                        id="counterLog"
                        class="text-xs text-slate-500 dark:text-slate-400 font-medium"
                    >
                        Menampilkan <?= number_format($total_mutasi, 0, ',', '.') ?> mutasi
                    </span>

                    <button
                        id="resetFilterBtn"
                        onclick="resetFilters()"
                        class="hidden text-xs font-semibold text-rose-600 hover:text-rose-700 dark:hover:text-rose-400 items-center gap-1.5 transition"
                    >
                        <i class="fa-solid fa-xmark text-xs"></i>
                        Reset Filter
                    </button>

                </div>

            </div>

        </div>


        <!-- =====================================================
             TABEL
        ====================================================== -->
        <!-- Kotak tabel setinggi 6 baris data (gulir vertikal + horizontal bila perlu; tabel_gulir.js, 26-11-2026) -->
        <div class="tabel-gulir" data-tabel-gulir="6" data-lebar-min="52rem">

            <table class="w-full text-left border-collapse">

                <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 uppercase text-[10px] font-bold tracking-wider">

                    <tr>

                        <th class="px-6 py-4">
                            Tanggal & Waktu
                        </th>

                        <th class="px-4 py-4">
                            Bahan / Produk
                        </th>

                        <th class="px-4 py-4">
                            Jenis Mutasi
                        </th>

                        <th class="px-4 py-4 text-right">
                            Jumlah
                        </th>

                        <th class="px-4 py-4 text-right">
                            Stok Akhir
                        </th>

                        <th class="px-4 py-4">
                            Oleh
                        </th>

                        <th class="px-6 py-4">
                            Keterangan
                        </th>

                    </tr>

                </thead>


                <tbody
                    id="tabelLogBody"
                    class="divide-y divide-slate-100 dark:divide-slate-800 text-xs"
                >

                    <?php if (!$riwayat_list): ?>

                        <tr>

                            <td
                                colspan="7"
                                class="px-6 py-12 text-center"
                            >

                                <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                    <i class="fa-solid fa-clock-rotate-left"></i>
                                </div>

                                <div class="font-semibold text-slate-700 dark:text-slate-300">
                                    Belum ada riwayat stok
                                </div>

                                <div class="text-xs text-slate-400 mt-1">
                                    Riwayat akan muncul otomatis ketika terjadi pergerakan stok.
                                </div>

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($riwayat_list as $r): ?>

                            <?php
                            $id = (int)$r['id'];

                            $jenis = strtolower(
                                (string)$r['jenis_pergerakan']
                            );

                            $nama_bahan = trim(
                                (string)($r['nama_item'] ?? '')
                            );

                            if ($nama_bahan === '') {
                                $nama_bahan = 'Bahan telah dihapus';
                            }

                            $satuan = trim(
                                (string)($r['satuan'] ?? '')
                            );

                            if ($satuan === '') {
                                $satuan = '-';
                            }

                            $jumlah_db = (float)$r['jumlah'];
                            $sebelum = (float)$r['stok_sebelum'];
                            $sesudah = (float)$r['stok_sesudah'];

                            /*
                             * Tampilan jumlah:
                             *
                             * masuk         +
                             * keluar        -
                             * penyesuaian   bisa + / -
                             * retur         +
                             */
                            if ($jenis === 'keluar') {
                                $jumlah_tampil = -abs($jumlah_db);
                            } elseif ($jenis === 'penyesuaian') {
                                /*
                                 * Pada penyesuaian, jumlah idealnya adalah
                                 * selisih stok sesudah - stok sebelum.
                                 */
                                $jumlah_tampil = $sesudah - $sebelum;
                            } else {
                                $jumlah_tampil = abs($jumlah_db);
                            }

                            [$badge_bg, $badge_text, $badge_border, $badge_label]
                                = rs_jenis_badge($jenis);

                            $jumlah_class =
                                $jumlah_tampil >= 0
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : 'text-rose-600 dark:text-rose-400';

                            $created_timestamp = strtotime(
                                (string)$r['dibuat_pada']
                            );

                            $tanggal = $created_timestamp
                                ? date('d M Y', $created_timestamp)
                                : '-';

                            $waktu = $created_timestamp
                                ? date('H:i', $created_timestamp)
                                : '-';

                            /*
                             * Format tanggal Indonesia.
                             */
                            $bulan_id = [
                                'Jan' => 'Jan',
                                'Feb' => 'Feb',
                                'Mar' => 'Mar',
                                'Apr' => 'Apr',
                                'May' => 'Mei',
                                'Jun' => 'Jun',
                                'Jul' => 'Jul',
                                'Aug' => 'Agu',
                                'Sep' => 'Sep',
                                'Oct' => 'Okt',
                                'Nov' => 'Nov',
                                'Dec' => 'Des'
                            ];

                            $tanggal_parts = explode(' ', $tanggal);

                            if (count($tanggal_parts) === 3) {
                                $tanggal_parts[1] =
                                    $bulan_id[$tanggal_parts[1]]
                                    ?? $tanggal_parts[1];

                                $tanggal = implode(
                                    ' ',
                                    $tanggal_parts
                                );
                            }

                            $keterangan = trim(
                                (string)($r['keterangan'] ?? '')
                            );

                            if ($keterangan === '') {
                                $keterangan = '-';
                            }

                            /*
                             * Data detail disimpan aman di data attribute.
                             * Tidak menggunakan onclick dengan JSON panjang,
                             * sehingga lebih aman dari masalah quote/karakter.
                             */
                            ?>

                            <tr
                                class="riwayat-row hover:bg-slate-50/70 dark:hover:bg-slate-800/50 cursor-pointer transition"
                                data-id="<?= $id ?>"
                                data-bahan="<?= rs_h($nama_bahan) ?>"
                                data-waktu="<?= rs_h($tanggal . ', ' . $waktu) ?>"
                                data-jenis="<?= rs_h($badge_label) ?>"
                                data-jenis-db="<?= rs_h($jenis) ?>"
                                data-jumlah="<?= rs_h((string)$jumlah_tampil) ?>"
                                data-satuan="<?= rs_h($satuan) ?>"
                                data-sebelum="<?= rs_h((string)$sebelum) ?>"
                                data-sesudah="<?= rs_h((string)$sesudah) ?>"
                                data-keterangan="<?= rs_h($keterangan) ?>"
                                data-oleh="<?= rs_h(trim((string)($r['pelaku_nama'] ?? '')) !== '' ? (string)$r['pelaku_nama'] : '-') ?>"
                            >

                                <!-- TANGGAL -->
                                <td class="px-6 py-4 font-medium text-slate-600 dark:text-slate-300">

                                    <div>
                                        <?= rs_h($tanggal) ?>
                                    </div>

                                    <div class="text-[10px] text-slate-400">
                                        <?= rs_h($waktu) ?>
                                    </div>

                                </td>


                                <!-- BAHAN -->
                                <td class="px-4 py-4 font-bold text-slate-900 dark:text-white">

                                    <?= rs_h($nama_bahan) ?>

                                </td>


                                <!-- JENIS -->
                                <td class="px-4 py-4">

                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold border
                                        <?= $badge_bg ?>
                                        <?= $badge_text ?>
                                        <?= $badge_border ?>"
                                    >

                                        <?= rs_h($badge_label) ?>

                                    </span>

                                </td>


                                <!-- JUMLAH -->
                                <td class="px-4 py-4 text-right font-bold <?= $jumlah_class ?>">

                                    <?php if ($jumlah_tampil > 0): ?>
                                        +
                                    <?php endif; ?>

                                    <?= rs_number($jumlah_tampil) ?>
                                    <?= rs_h($satuan) ?>

                                </td>


                                <!-- STOK AKHIR -->
                                <td class="px-4 py-4 text-right font-semibold text-slate-700 dark:text-slate-300">

                                    <?= rs_number($sesudah) ?>
                                    <?= rs_h($satuan) ?>

                                </td>


                                <!-- OLEH (pelaku) -->
                                <td class="px-4 py-4 whitespace-nowrap text-slate-600 dark:text-slate-300">
                                    <?php if (trim((string)($r['pelaku_nama'] ?? '')) !== ''): ?>
                                        <i class="fa-regular fa-user text-[10px] text-slate-400 mr-1"></i><?= rs_h($r['pelaku_nama']) ?>
                                    <?php else: ?>
                                        <span class="text-slate-300 dark:text-slate-600">-</span>
                                    <?php endif; ?>
                                </td>
                                <!-- KETERANGAN -->
                                <td class="px-6 py-4 text-slate-500 dark:text-slate-400 truncate max-w-xs">

                                    <?= rs_h($keterangan) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</main>


<!-- =============================================================
     MODAL DETAIL MUTASI
============================================================== -->
<div
    id="modal-detail-mutasi"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm opacity-0 pointer-events-none transition-all duration-300"
>

    <div
        id="modal-detail-mutasi-box"
        class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-sm overflow-hidden transform scale-95 transition-all duration-300"
    >

        <!-- HEADER -->
        <div class="flex items-center justify-between px-6 py-5 border-b border-slate-100 dark:border-slate-800">

            <div class="flex items-center space-x-2.5">

                <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-xs">

                    <i class="fa-solid fa-circle-info"></i>

                </div>

                <h3 class="text-sm font-bold text-slate-900 dark:text-white">
                    Detail Mutasi Stok
                </h3>

            </div>


            <button
                type="button"
                onclick="closeModal('modal-detail-mutasi')"
                class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-2 transition"
            >
                <i class="fa-solid fa-xmark text-base"></i>
            </button>

        </div>


        <!-- BODY -->
        <div class="p-6 space-y-3.5 text-xs">

            <!-- BAHAN -->
            <div class="flex justify-between pb-2 border-b border-slate-100 dark:border-slate-800">

                <span class="text-slate-500 dark:text-slate-400">
                    Bahan / Produk
                </span>

                <span
                    id="detailBahan"
                    class="font-bold text-slate-900 dark:text-white text-right ml-4"
                >
                    -
                </span>

            </div>


            <!-- WAKTU -->
            <div class="flex justify-between pb-2 border-b border-slate-100 dark:border-slate-800">

                <span class="text-slate-500 dark:text-slate-400">
                    Waktu Transaksi
                </span>

                <span
                    id="detailWaktu"
                    class="font-medium text-slate-700 dark:text-slate-300 text-right ml-4"
                >
                    -
                </span>

            </div>


            <!-- JENIS -->
            <div class="flex justify-between pb-2 border-b border-slate-100 dark:border-slate-800">

                <span class="text-slate-500 dark:text-slate-400">
                    Jenis Mutasi
                </span>

                <span
                    id="detailJenis"
                    class="font-semibold text-right ml-4"
                >
                    -
                </span>

            </div>


            <!-- JUMLAH -->
            <div class="flex justify-between pb-2 border-b border-slate-100 dark:border-slate-800">

                <span class="text-slate-500 dark:text-slate-400">
                    Jumlah Perubahan
                </span>

                <span
                    id="detailJumlah"
                    class="font-bold text-right ml-4"
                >
                    -
                </span>

            </div>


            <!-- STOK SEBELUM -->
            <div class="flex justify-between pb-2 border-b border-slate-100 dark:border-slate-800">

                <span class="text-slate-500 dark:text-slate-400">
                    Stok Sebelum
                </span>

                <span
                    id="detailStokSebelum"
                    class="font-medium text-slate-700 dark:text-slate-300 text-right ml-4"
                >
                    -
                </span>

            </div>


            <!-- STOK SESUDAH -->
            <div class="flex justify-between pb-2 border-b border-slate-100 dark:border-slate-800">

                <span class="text-slate-500 dark:text-slate-400">
                    Stok Sesudah
                </span>

                <span
                    id="detailStokSesudah"
                    class="font-bold text-slate-900 dark:text-white text-right ml-4"
                >
                    -
                </span>

            </div>


            <!-- DICATAT OLEH -->
            <div class="flex justify-between pb-2 border-b border-slate-100 dark:border-slate-800">

                <span class="text-slate-500 dark:text-slate-400">
                    Dicatat oleh
                </span>

                <span
                    id="detailOleh"
                    class="font-bold text-slate-900 dark:text-white text-right ml-4"
                >
                    -
                </span>

            </div>

            <!-- KETERANGAN -->
            <div class="space-y-1 pt-1">

                <span class="text-slate-500 dark:text-slate-400 block">
                    Keterangan / Catatan:
                </span>

                <p
                    id="detailKeterangan"
                    class="p-2.5 bg-slate-50 dark:bg-slate-800/60 rounded-xl text-slate-700 dark:text-slate-300 font-medium italic break-words"
                >
                    -
                </p>

            </div>


            <!-- CLOSE -->
            <div class="pt-2">

                <button
                    type="button"
                    onclick="closeModal('modal-detail-mutasi')"
                    class="w-full py-2.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 font-semibold rounded-xl transition"
                >
                    Tutup
                </button>

            </div>

        </div>

    </div>

</div>


<script>
/*
|--------------------------------------------------------------------------
| FORMAT ANGKA
|--------------------------------------------------------------------------
*/
function formatNumber(value) {
    const number = Number(value) || 0;

    return new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2
    }).format(number);
}


/*
|--------------------------------------------------------------------------
| MODAL
|--------------------------------------------------------------------------
*/
function openModal(modalId) {

    const modal = document.getElementById(modalId);
    const box = document.getElementById(modalId + '-box');

    if (!modal || !box) {
        return;
    }

    modal.classList.remove(
        'opacity-0',
        'pointer-events-none'
    );

    box.classList.remove('scale-95');
    box.classList.add('scale-100');

    document.body.classList.add('overflow-hidden');
}


function closeModal(modalId) {

    const modal = document.getElementById(modalId);
    const box = document.getElementById(modalId + '-box');

    if (!modal || !box) {
        return;
    }

    modal.classList.add(
        'opacity-0',
        'pointer-events-none'
    );

    box.classList.remove('scale-100');
    box.classList.add('scale-95');

    document.body.classList.remove('overflow-hidden');
}


/*
|--------------------------------------------------------------------------
| DETAIL MUTASI
|--------------------------------------------------------------------------
*/
function openDetailMutasi(row) {

    if (!row) {
        return;
    }

    const bahan = row.dataset.bahan || '-';
    const waktu = row.dataset.waktu || '-';
    const jenis = row.dataset.jenis || '-';
    const jumlah = Number(row.dataset.jumlah || 0);
    const satuan = row.dataset.satuan || '';
    const sebelum = Number(row.dataset.sebelum || 0);
    const sesudah = Number(row.dataset.sesudah || 0);
    const keterangan = row.dataset.keterangan || '-';

    document.getElementById('detailBahan').textContent = bahan;

    document.getElementById('detailWaktu').textContent = waktu;

    document.getElementById('detailJenis').textContent = jenis;

    const jumlahEl =
        document.getElementById('detailJumlah');

    const jumlahPrefix =
        jumlah > 0
            ? '+'
            : '';

    jumlahEl.textContent =
        jumlahPrefix +
        formatNumber(jumlah) +
        ' ' +
        satuan;

    if (jumlah > 0) {

        jumlahEl.className =
            'font-bold text-emerald-600 dark:text-emerald-400 text-right ml-4';

    } else if (jumlah < 0) {

        jumlahEl.className =
            'font-bold text-rose-600 dark:text-rose-400 text-right ml-4';

    } else {

        jumlahEl.className =
            'font-bold text-slate-600 dark:text-slate-300 text-right ml-4';

    }

    document.getElementById('detailStokSebelum').textContent =
        formatNumber(sebelum) +
        ' ' +
        satuan;

    document.getElementById('detailStokSesudah').textContent =
        formatNumber(sesudah) +
        ' ' +
        satuan;

    document.getElementById('detailKeterangan').textContent =
        keterangan;

    document.getElementById('detailOleh').textContent =
        row.dataset.oleh || '-';

    openModal('modal-detail-mutasi');
}


/*
|--------------------------------------------------------------------------
| FILTER
|--------------------------------------------------------------------------
*/
function filterLogStok() {

    const keyword =
        document
            .getElementById('searchInput')
            .value
            .trim()
            .toLowerCase();

    const jenis =
        document
            .getElementById('filterJenis')
            .value;

    const bahan =
        document
            .getElementById('filterBahan')
            .value;

    const rows =
        document.querySelectorAll('.riwayat-row');

    let visible = 0;

    rows.forEach(function(row) {

        const nama =
            (row.dataset.bahan || '')
                .toLowerCase();

        const keterangan =
            (row.dataset.keterangan || '')
                .toLowerCase();

        const rowJenis =
            row.dataset.jenisDb || '';

        const rowBahan =
            row.dataset.bahan || '';

        const matchKeyword =
            keyword === '' ||
            nama.includes(keyword) ||
            keterangan.includes(keyword);

        const matchJenis =
            jenis === '' ||
            rowJenis === jenis;

        const matchBahan =
            bahan === '' ||
            rowBahan === bahan;

        const show =
            matchKeyword &&
            matchJenis &&
            matchBahan;

        row.classList.toggle(
            'hidden',
            !show
        );

        if (show) {
            visible++;
        }

    });


    /*
     * Empty filtered state
     */
    let emptyRow =
        document.getElementById(
            'emptyFilterRow'
        );

    if (emptyRow) {
        emptyRow.remove();
    }


    if (rows.length > 0 && visible === 0) {

        emptyRow =
            document.createElement('tr');

        emptyRow.id =
            'emptyFilterRow';

        emptyRow.innerHTML = `
            <td colspan="6" class="px-6 py-12 text-center">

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
            .getElementById('tabelLogBody')
            .appendChild(emptyRow);
    }


    document.getElementById(
        'counterLog'
    ).textContent =
        `Menampilkan ${visible} mutasi`;


    /*
     * Tombol reset
     */
    const resetBtn =
        document.getElementById(
            'resetFilterBtn'
        );

    if (
        keyword ||
        jenis ||
        bahan
    ) {

        resetBtn.classList.remove(
            'hidden'
        );

        resetBtn.classList.add(
            'flex'
        );

    } else {

        resetBtn.classList.add(
            'hidden'
        );

        resetBtn.classList.remove(
            'flex'
        );

    }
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
        'filterJenis'
    ).value = '';

    document.getElementById(
        'filterBahan'
    ).value = '';

    filterLogStok();
}


/*
|--------------------------------------------------------------------------
| CLICK ROW
|--------------------------------------------------------------------------
*/
document.addEventListener(
    'DOMContentLoaded',
    function() {

        document
            .querySelectorAll('.riwayat-row')
            .forEach(function(row) {

                row.addEventListener(
                    'click',
                    function() {

                        openDetailMutasi(
                            this
                        );

                    }
                );

            });


        /*
         * ESC untuk menutup modal
         */
        document.addEventListener(
            'keydown',
            function(event) {

                if (
                    event.key === 'Escape'
                ) {

                    closeModal(
                        'modal-detail-mutasi'
                    );

                }

            }
        );


        /*
         * Klik area gelap modal
         */
        const modal =
            document.getElementById(
                'modal-detail-mutasi'
            );

        if (modal) {

            modal.addEventListener(
                'click',
                function(event) {

                    if (
                        event.target === modal
                    ) {

                        closeModal(
                            'modal-detail-mutasi'
                        );

                    }

                }
            );

        }

    }
);
</script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
?>