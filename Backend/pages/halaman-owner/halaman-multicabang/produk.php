<?php
// pages/halaman-owner/halaman-multicabang/produk.php
//
// Produk & Inventaris Cabang (03-12-2026), halaman Multi Cabang untuk owner utama / penjaga pusat: melihat dan menyamakan KATEGORI,
// BAHAN BAKU, dan PRODUK semua cabang dalam satu matriks (nama x cabang):
//   - Samakan / salin antar cabang: pilih cabang sumber, pilih item, pilih cabang tujuan. Yang namanya sudah ada dilewati (atau, untuk produk,
//     disamakan bila "perbarui" dicentang). Stok hasil salinan SELALU nol; foto tidak ikut. Produk membawa resepnya, bahan baku ikut dibuat otomatis.
//   - Tambah untuk cabang terpilih: kategori / bahan baku / produk baru ke beberapa cabang sekaligus, termasuk PRODUK KELONTONG (dijual
//     langsung dari bahan baku, tanpa resep).
//   - Ubah status aktif sebuah produk di satu cabang langsung dari matriks. Ubahan lain (resep, foto, kategori) lewat "Buka di cabang"
//     yang membuka halaman Produk cabang itu.
// Penyimpanan lewat process/multicabang/setup_process.php (SetupCabangController: csrf, peran, hak halaman, kepemilikan cabang).
// Transaksi dan stok harian TIDAK diatur di sini.
require_once __DIR__ . '/../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../include/halaman-owner/halaman-multicabang/setup_umum.php';

use App\Services\Perusahaan\SalinInventarisService;

$tab = (string)($_GET['tab'] ?? 'produk');
$tab = in_array($tab, SalinInventarisService::JENIS, true) ? $tab : 'produk';
$label_tab = ['produk' => ['Produk', 'fa-bowl-food'], 'kategori' => ['Kategori', 'fa-tags'], 'bahan_baku' => ['Bahan Baku', 'fa-boxes-stacked']];

$matriks = [];
$katalog = [];

try {
    $layanan = new SalinInventarisService($pdo);
    $matriks = $layanan->matriks($semua_id, $tab);

    foreach ($semua_id as $id) {
        $katalog[$id] = $layanan->katalog($id);
    }
} catch (\Throwable $e) {
    error_log('multicabang/produk.php: ' . $e->getMessage());
    $galat = 'Data produk dan inventaris gagal dimuat. Coba muat ulang halaman.';
}

$tautan_cabang = static fn (int $id, string $berkas): string => $base_owner . '/halaman-toko/produk-inventaris/' . $berkas . '?toko_id=' . $id;
$berkas_tab = ['produk' => 'produk.php', 'kategori' => 'kategori_produk.php', 'bahan_baku' => 'bahan_baku.php'];
$satuan_saran = ['pcs', 'botol', 'bungkus', 'kg', 'gram', 'liter', 'ml', 'gelas', 'piring', 'porsi'];
?>
    <main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">
        <?php sc_pesan($status_msg, $status_pesan, $galat, $skema_pesan ?? null); ?>
        <?php sc_spanduk('Produk & Inventaris Cabang', 'fa-boxes-stacked', 'Samakan kategori, bahan baku, dan produk antar cabang, atau tambah yang baru ke cabang pilihan Anda. Stok tidak pernah ikut disalin: tiap cabang mengisi stoknya sendiri.', count($daftar_toko)); ?>

        <section class="<?= $kelas_kartu ?> p-5 sm:p-6 space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex gap-1 p-1 rounded-xl bg-slate-100 dark:bg-slate-800 w-fit max-w-full overflow-x-auto">
                    <?php foreach ($label_tab as $kunci => [$nama, $ikon]): ?>
                    <a href="?tab=<?= $kunci ?>" class="px-3 h-9 inline-flex items-center gap-2 rounded-lg text-xs font-bold whitespace-nowrap <?= $tab === $kunci ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 shadow-sm' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700' ?>">
                        <i class="fa-solid <?= $ikon ?>"></i> <?= $nama ?>
                    </a>
                    <?php endforeach; ?>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" data-sc-buka="sc-modal-salin" class="<?= $kelas_tombol_abu ?>"><i class="fa-solid fa-copy"></i> Samakan / Salin Antar Cabang</button>
                    <button type="button" data-sc-buka="sc-modal-tambah" class="<?= $kelas_tombol ?>"><i class="fa-solid fa-plus"></i> Tambah ke Cabang</button>
                </div>
            </div>

            <input type="search" id="sc-cari-matriks" placeholder="Cari nama <?= strtolower($label_tab[$tab][0]) ?>..." autocomplete="off" class="<?= $kelas_input ?> sm:max-w-sm">

            <?php if (!$matriks): ?>
                <p class="text-sm text-slate-500 dark:text-slate-400 py-6 text-center">Belum ada <?= strtolower($label_tab[$tab][0]) ?> di cabang mana pun.</p>
            <?php else: ?>
            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                <table class="min-w-full text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="text-left font-bold px-3 py-2.5 sticky left-0 bg-slate-50 dark:bg-slate-800 z-10 min-w-[11rem]"><?= $label_tab[$tab][0] ?></th>
                            <?php foreach ($daftar_toko as $t): ?>
                            <th class="text-left font-bold px-3 py-2.5 whitespace-nowrap min-w-[8.5rem]">
                                <?= $h($t['nama_toko']) ?>
                                <a href="<?= $h($tautan_cabang((int)$t['id'], $berkas_tab[$tab])) ?>" title="Buka halaman <?= $h($label_tab[$tab][0]) ?> cabang ini" class="ml-1 text-indigo-500 hover:text-indigo-700"><i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i></a>
                            </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <?php foreach (array_slice($matriks, 0, 400) as $baris): ?>
                        <tr data-nama="<?= $h(mb_strtolower($baris['nama'])) ?>">
                            <td class="px-3 py-2 font-semibold text-slate-800 dark:text-slate-100 sticky left-0 bg-white dark:bg-slate-900 z-10"><?= $h($baris['nama']) ?></td>
                            <?php foreach ($daftar_toko as $t): $sel = $baris['per_toko'][(int)$t['id']] ?? null; ?>
                            <td class="px-3 py-2 whitespace-nowrap align-top">
                                <?php if ($sel === null): ?>
                                    <span class="text-slate-300 dark:text-slate-600">&mdash;</span>
                                <?php elseif ($tab === 'produk'): ?>
                                    <button type="button" data-sc-buka="sc-modal-ubah-produk"
                                        data-sc-isi="<?= $h(json_encode(['toko_id' => (int)$t['id'], 'produk_id' => (int)$sel['id'], 'aktif' => (int)$sel['aktif'], 'info' => $baris['nama'] . ' @ ' . $t['nama_toko']], JSON_UNESCAPED_UNICODE)) ?>"
                                        class="text-left hover:text-indigo-700 dark:hover:text-indigo-300" title="Ubah status aktif">
                                        <span class="font-bold text-slate-700 dark:text-slate-200"><?= $rp($sel['harga']) ?></span>
                                        <span class="block text-[10px] text-slate-400"><?= $h($sel['satuan']) ?> &middot; stok <?= $h(rtrim(rtrim(number_format((float)$sel['stok'], 2, ',', '.'), '0'), ',')) ?><?= (int)$sel['aktif'] ? '' : ' &middot; <b class="text-rose-500">nonaktif</b>' ?></span>
                                    </button>
                                <?php elseif ($tab === 'bahan_baku'): ?>
                                    <span class="text-slate-700 dark:text-slate-200"><?= $h($sel['satuan']) ?></span>
                                    <span class="block text-[10px] text-slate-400">stok <?= $h(rtrim(rtrim(number_format((float)$sel['stok'], 2, ',', '.'), '0'), ',')) ?><?= (int)$sel['aktif'] ? '' : ' &middot; nonaktif' ?></span>
                                <?php else: ?>
                                    <i class="fa-solid fa-check text-emerald-500"></i>
                                <?php endif; ?>
                            </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($matriks) > 400): ?><p class="text-[11px] text-slate-400">Menampilkan 400 dari <?= count($matriks) ?> baris; gunakan pencarian atau halaman cabang untuk sisanya.</p><?php endif; ?>
            <p class="text-[11px] text-slate-400">&mdash; = belum ada di cabang itu. Harga hanya ditampilkan: nama dan harga produk tidak dapat diubah setelah dibuat. Klik harga sebuah produk untuk mengubah status aktif di cabang tersebut. Pencocokan antar cabang memakai <b>nama</b> (huruf besar / kecil diabaikan).</p>
            <?php endif; ?>
        </section>
    </main>

    <!-- Samakan / salin antar cabang -->
    <?php sc_modal_awal('sc-modal-salin', 'Samakan / Salin Antar Cabang', 'max-w-xl'); ?>
        <form method="post" action="<?= $h($aksi_setup) ?>" class="space-y-3">
            <?php sc_hidden($csrf_akses, 'produk', 'salin'); ?>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Yang dicentang disalin dari cabang sumber ke cabang tujuan dengan <b>stok 0</b>. Yang namanya sudah ada di tujuan dilewati. Produk membawa kategori, bahan baku, dan resepnya (dibuat otomatis bila belum ada). Foto tidak ikut.</p>
            <div>
                <label for="sc-salin-sumber" class="text-xs font-bold text-slate-700 dark:text-slate-300">Cabang sumber</label>
                <select id="sc-salin-sumber" name="sumber_id" class="<?= $kelas_input ?> mt-1">
                    <?php foreach ($daftar_toko as $t): ?><option value="<?= (int)$t['id'] ?>"><?= $h($t['nama_toko']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <input type="search" data-sc-cari="sc-salin-isi" placeholder="Cari nama..." autocomplete="off" class="<?= $kelas_input ?>">
            <button type="button" id="sc-salin-pilih-semua" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Centang semua yang tampil di bawah</button>
            <div id="sc-salin-isi" class="space-y-2">
                <?php foreach ($label_tab as $j => [$nama, $ikon]): ?>
                <div>
                    <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1"><i class="fa-solid <?= $ikon ?> mr-1"></i> <?= $nama ?></div>
                    <div id="sc-salin-<?= $j ?>" class="max-h-36 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 p-2 space-y-1 text-xs"></div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php sc_cabang($daftar_toko, 'toko_terpilih[]', 'tidak', 'Salin ke cabang'); ?>
            <label class="flex items-start gap-2 text-xs text-slate-600 dark:text-slate-300">
                <input type="checkbox" name="perbarui" value="1" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                <span>Samakan juga produk yang <b>sudah ada</b> di tujuan (kategori, satuan, resep; nama dan harga tidak diubah). Stok tidak diubah.</span>
            </label>
            <?php sc_tombol_form('Salin'); ?>
        </form>
    <?php sc_modal_akhir(); ?>

    <!-- Tambah ke cabang terpilih -->
    <?php sc_modal_awal('sc-modal-tambah', 'Tambah ke Cabang Terpilih'); ?>
        <form method="post" action="<?= $h($aksi_setup) ?>" class="space-y-3">
            <?php sc_hidden($csrf_akses, 'produk', 'tambah'); ?>
            <div>
                <label for="sc-t-jenis" class="text-xs font-bold text-slate-700 dark:text-slate-300">Yang ditambahkan</label>
                <select id="sc-t-jenis" name="jenis" class="<?= $kelas_input ?> mt-1">
                    <option value="produk" <?= $tab === 'produk' ? 'selected' : '' ?>>Produk</option>
                    <option value="kategori" <?= $tab === 'kategori' ? 'selected' : '' ?>>Kategori</option>
                    <option value="bahan_baku" <?= $tab === 'bahan_baku' ? 'selected' : '' ?>>Bahan baku</option>
                </select>
            </div>
            <div>
                <label for="sc-t-nama" class="text-xs font-bold text-slate-700 dark:text-slate-300">Nama</label>
                <input id="sc-t-nama" name="nama" maxlength="255" required class="<?= $kelas_input ?> mt-1">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="sc-t-satuan" class="text-xs font-bold text-slate-700 dark:text-slate-300">Satuan <span class="font-normal text-slate-400">(produk / bahan)</span></label>
                    <input id="sc-t-satuan" name="satuan" maxlength="50" list="sc-satuan-saran" placeholder="pcs, botol, gelas..." class="<?= $kelas_input ?> mt-1">
                    <datalist id="sc-satuan-saran"><?php foreach ($satuan_saran as $s): ?><option value="<?= $h($s) ?>"><?php endforeach; ?></datalist>
                </div>
                <div>
                    <label for="sc-t-harga" class="text-xs font-bold text-slate-700 dark:text-slate-300">Harga jual <span class="font-normal text-slate-400">(produk)</span></label>
                    <input id="sc-t-harga" name="harga" inputmode="numeric" placeholder="0" class="<?= $kelas_input ?> mt-1">
                </div>
            </div>
            <div>
                <label for="sc-t-kategori" class="text-xs font-bold text-slate-700 dark:text-slate-300">Kategori produk <span class="font-normal text-slate-400">(opsional; dibuat bila belum ada)</span></label>
                <input id="sc-t-kategori" name="kategori" maxlength="100" class="<?= $kelas_input ?> mt-1">
            </div>
            <div>
                <label for="sc-t-stok" class="text-xs font-bold text-slate-700 dark:text-slate-300">Stok produk dikelola</label>
                <select id="sc-t-stok" name="jenis_stok" class="<?= $kelas_input ?> mt-1">
                    <option value="catat_sendiri">Dicatat sendiri (isi stok manual)</option>
                    <option value="kelontong">Kelontong: stok dari bahan baku bernama sama, tanpa resep</option>
                </select>
                <p class="text-[11px] text-slate-400 mt-1">Kelontong cocok untuk barang yang dijual apa adanya (air mineral, rokok, snack): dibuatkan bahan baku bernama sama, dan stoknya berkurang otomatis saat terjual.</p>
            </div>
            <?php sc_cabang($daftar_toko, 'toko_terpilih[]', 'semua', 'Tambahkan ke cabang'); ?>
            <p class="text-[11px] text-slate-400">Stok awal 0. Yang namanya sudah ada di sebuah cabang dilewati.</p>
            <?php sc_tombol_form('Tambahkan'); ?>
        </form>
    <?php sc_modal_akhir(); ?>

    <!-- Ubah status aktif produk di satu cabang (nama dan harga tidak bisa diubah: K9) -->
    <?php sc_modal_awal('sc-modal-ubah-produk', 'Ubah Produk di Cabang', 'max-w-sm'); ?>
        <form method="post" action="<?= $h($aksi_setup) ?>" class="space-y-3">
            <?php sc_hidden($csrf_akses, 'produk', 'ubah_produk'); ?>
            <input type="hidden" name="toko_id" value="">
            <input type="hidden" name="produk_id" value="">
            <input type="hidden" name="aktif_set" value="1">
            <input type="text" name="info" readonly class="<?= $kelas_input ?> font-bold">
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Nama dan harga produk tidak dapat diubah setelah dibuat.</p>
            <label class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                <input type="checkbox" name="aktif" value="1" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"> Aktif (tampil di kasir dan menu pelanggan)
            </label>
            <?php sc_tombol_form('Simpan'); ?>
        </form>
    <?php sc_modal_akhir(); ?>

    <script>window.SC_DATA = <?= json_encode(['katalog' => $katalog], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="<?= $h($base_proyek) ?>/assets/js/halaman-owner/setup_cabang.js?v=<?= (int)(@filemtime(__DIR__ . '/../../../assets/js/halaman-owner/setup_cabang.js') ?: 1) ?>"></script>
    <script>
    (function () {
        var c = document.getElementById('sc-cari-matriks');
        if (!c) return;
        c.addEventListener('input', function () {
            var q = c.value.trim().toLowerCase();
            document.querySelectorAll('tr[data-nama]').forEach(function (tr) {
                tr.classList.toggle('hidden', q !== '' && tr.getAttribute('data-nama').indexOf(q) === -1);
            });
        });
    })();
    </script>
<?php
require_once __DIR__ . '/../../../include/halaman-owner/footer.php';
