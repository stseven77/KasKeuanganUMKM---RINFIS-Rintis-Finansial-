<?php
// pages/halaman-owner/halaman-multicabang/diskon.php
//
// Diskon Cabang (03-12-2026), halaman Multi Cabang untuk owner utama / penjaga pusat: membuat diskon yang sama di beberapa cabang sekaligus,
// menyalin diskon dari satu cabang ke cabang lain, menyalakan / mematikan, dan menghapus diskon tiap cabang.
//   - Sasaran diskon (produk / bahan baku) dipilih lewat NAMA karena id berbeda di tiap cabang. Cabang yang tidak punya salah satu
//     sasaran dilewati dengan catatan (diskon dengan sasaran tidak lengkap bisa berubah arti, terutama paket harga).
//   - Aturan diskon sama persis dengan halaman Diskon cabang (DiskonService): tipe promo, cara potongan, periode, hari berlaku.
//   - Diskon yang sudah pernah dipakai di pesanan tidak bisa dihapus (matikan saja), sama seperti di halaman cabang.
// Penyimpanan lewat process/multicabang/setup_process.php (SetupCabangController -> SetupCabangService -> DiskonService).
require_once __DIR__ . '/../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../include/halaman-owner/halaman-multicabang/setup_umum.php';

$diskon_per_toko = [];
$opsi_sasaran = ['produk' => [], 'bahan_baku' => []];
$data_diskon = [];

try {
    $setup = new \App\Services\Perusahaan\SetupCabangService($pdo);
    $diskon_per_toko = $setup->daftarDiskon($semua_id);
    $opsi_sasaran = $setup->opsiSasaran($semua_id);

    // Data ringkas untuk daftar centang pada modal "Salin diskon".
    foreach ($diskon_per_toko as $tokoId => $daftar) {
        foreach ($daftar as $d) {
            $data_diskon[$tokoId][] = [
                'id' => (int)$d['id'],
                'nama' => (string)$d['nama_diskon'],
                'sasaran' => implode(', ', array_map(static fn (array $s): string => (string)$s['nama'], array_slice($d['sasaran'], 0, 4))),
            ];
        }
    }
} catch (\Throwable $e) {
    error_log('multicabang/diskon.php: ' . $e->getMessage());
    $galat = 'Diskon gagal dimuat. Coba muat ulang halaman.';
}

$tipe_label = ['paket_harga' => 'Paket harga', 'potongan_produk' => 'Potongan produk', 'bahan_baku_kritis' => 'Bahan baku kritis'];
$jenis_label = ['nominal' => 'Nominal (Rp)', 'persen' => 'Persen (%)', 'harga_pas' => 'Harga pas (Rp)'];
$hari_label = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
$tautan_diskon = static fn (int $id): string => $base_owner . '/halaman-toko/transaksi/diskon.php?toko_id=' . $id;

$nilai_tampil = static function (array $d) use ($rp): string {
    if ($d['jenis_potongan'] === 'persen') {
        return rtrim(rtrim(number_format((float)$d['nilai_potongan'], 2, ',', '.'), '0'), ',') . '%';
    }

    return $rp($d['nilai_potongan']) . ($d['jenis_potongan'] === 'harga_pas' ? ' (harga pas)' : '');
};
?>
    <main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">
        <?php sc_pesan($status_msg, $status_pesan, $galat, $skema_pesan ?? null); ?>
        <?php sc_spanduk('Diskon Cabang', 'fa-tags', 'Buat promo yang sama di beberapa cabang, salin dari satu cabang ke cabang lain, atau atur promo tiap cabang. Sasaran dicocokkan lewat nama produk atau bahan baku.', count($daftar_toko)); ?>

        <div class="flex flex-wrap gap-2">
            <button type="button" data-sc-buka="sc-modal-diskon-buat" class="<?= $kelas_tombol ?>"><i class="fa-solid fa-plus"></i> Buat Diskon di Cabang</button>
            <button type="button" data-sc-buka="sc-modal-diskon-salin" class="<?= $kelas_tombol_abu ?>"><i class="fa-solid fa-copy"></i> Salin Diskon dari Cabang</button>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <?php foreach ($daftar_toko as $t): $daftar = $diskon_per_toko[(int)$t['id']] ?? []; ?>
            <section class="<?= $kelas_kartu ?> p-5 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="font-extrabold text-sm text-slate-900 dark:text-white truncate"><?= $h($t['nama_toko']) ?></h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400"><?= $t['tipe'] === 'utama' ? 'Pusat' : 'Cabang' ?> &middot; <?= count($daftar) ?> diskon</p>
                    </div>
                    <a href="<?= $h($tautan_diskon((int)$t['id'])) ?>" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline shrink-0">Buka di cabang <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i></a>
                </div>
                <?php if (!$daftar): ?><p class="text-xs text-slate-400 py-3">Belum ada diskon.</p><?php endif; ?>
                <div class="space-y-2">
                    <?php foreach ($daftar as $d): ?>
                    <div class="rounded-xl border border-slate-200 dark:border-slate-800 p-3 flex items-start justify-between gap-3 <?= (int)$d['aktif'] ? '' : 'opacity-60' ?>">
                        <div class="min-w-0">
                            <div class="font-bold text-xs text-slate-800 dark:text-slate-100 truncate"><?= $h($d['nama_diskon']) ?></div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400"><?= $h($tipe_label[$d['tipe_diskon']] ?? $d['tipe_diskon']) ?> &middot; <b><?= $h($nilai_tampil($d)) ?></b></div>
                            <?php if ($d['sasaran']): ?>
                            <div class="text-[11px] text-slate-400 truncate"><i class="fa-solid fa-crosshairs mr-1"></i><?= $h(implode(', ', array_map(static fn (array $s): string => $s['nama'] . ($s['jumlah'] > 1 ? ' ×' . $s['jumlah'] : ''), array_slice($d['sasaran'], 0, 4)))) ?><?= count($d['sasaran']) > 4 ? ' +' . (count($d['sasaran']) - 4) : '' ?></div>
                            <?php endif; ?>
                            <?php if ($d['waktu_mulai'] || $d['waktu_selesai']): ?>
                            <div class="text-[11px] text-slate-400"><?= $d['waktu_mulai'] ? $h(date('d/m/Y H:i', strtotime((string)$d['waktu_mulai']))) : '...' ?> &ndash; <?= $d['waktu_selesai'] ? $h(date('d/m/Y H:i', strtotime((string)$d['waktu_selesai']))) : '...' ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="flex gap-1 shrink-0">
                            <form method="post" action="<?= $h($aksi_setup) ?>" class="inline">
                                <?php sc_hidden($csrf_akses, 'diskon', 'aktif'); ?>
                                <input type="hidden" name="toko_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="diskon_id" value="<?= (int)$d['id'] ?>">
                                <?php if (!(int)$d['aktif']): ?><input type="hidden" name="aktif" value="1"><?php endif; ?>
                                <button type="submit" title="<?= (int)$d['aktif'] ? 'Matikan' : 'Nyalakan' ?>" class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 <?= (int)$d['aktif'] ? 'text-emerald-600' : 'text-slate-500' ?> text-xs"><i class="fa-solid fa-power-off"></i></button>
                            </form>
                            <form method="post" action="<?= $h($aksi_setup) ?>" class="inline" data-sc-konfirmasi="Hapus diskon <?= $h($d['nama_diskon']) ?> dari <?= $h($t['nama_toko']) ?>?">
                                <?php sc_hidden($csrf_akses, 'diskon', 'hapus'); ?>
                                <input type="hidden" name="toko_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="diskon_id" value="<?= (int)$d['id'] ?>">
                                <button type="submit" title="Hapus diskon" class="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 text-rose-600 text-xs"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endforeach; ?>
        </div>
    </main>

    <!-- Buat diskon di cabang terpilih -->
    <?php sc_modal_awal('sc-modal-diskon-buat', 'Buat Diskon di Cabang Terpilih', 'max-w-xl'); ?>
        <form method="post" action="<?= $h($aksi_setup) ?>" class="space-y-3">
            <?php sc_hidden($csrf_akses, 'diskon', 'buat'); ?>
            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-d-nama">Nama promo</label>
                <input id="sc-d-nama" name="nama_diskon" maxlength="120" required class="<?= $kelas_input ?> mt-1">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-diskon-tipe">Jenis promo</label>
                    <select id="sc-diskon-tipe" name="tipe_diskon" class="<?= $kelas_input ?> mt-1">
                        <?php foreach ($tipe_label as $k => $nm): ?><option value="<?= $k ?>"><?= $nm ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div id="sc-diskon-jenis-wrap">
                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-diskon-jenis">Cara potongan</label>
                    <select id="sc-diskon-jenis" name="jenis_potongan" class="<?= $kelas_input ?> mt-1">
                        <?php foreach ($jenis_label as $k => $nm): ?><option value="<?= $k ?>"><?= $nm ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-d-nilai">Nilai (Rp, atau % bila persen; paket harga = harga paket)</label>
                <input id="sc-d-nilai" name="nilai_potongan" inputmode="decimal" required class="<?= $kelas_input ?> mt-1">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300">Mulai <span class="font-normal text-slate-400">(opsional)</span></label>
                    <input type="datetime-local" name="waktu_mulai" class="<?= $kelas_input ?> mt-1"></div>
                <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300">Selesai <span class="font-normal text-slate-400">(opsional)</span></label>
                    <input type="datetime-local" name="waktu_selesai" class="<?= $kelas_input ?> mt-1"></div>
            </div>
            <div>
                <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Hari berlaku <span class="font-normal text-slate-400">(kosong = setiap hari)</span></span>
                <div class="flex flex-wrap gap-2 mt-1">
                    <?php foreach ($hari_label as $n => $nm): ?>
                    <label class="inline-flex items-center gap-1 text-xs text-slate-600 dark:text-slate-300 cursor-pointer"><input type="checkbox" name="hari[]" value="<?= $n ?>" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"> <?= $nm ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="space-y-1">
                <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Sasaran promo <span class="font-normal text-slate-400">(dicocokkan lewat nama; Produk untuk paket / potongan produk, Bahan Baku untuk bahan baku kritis; isi jumlah syarat bila perlu)</span></span>
                <input type="search" data-sc-cari="sc-d-sasaran" placeholder="Cari nama..." autocomplete="off" class="<?= $kelas_input ?>">
                <div id="sc-d-sasaran" class="space-y-2">
                    <?php foreach (['produk' => ['Produk', 'fa-bowl-food'], 'bahan_baku' => ['Bahan Baku', 'fa-boxes-stacked']] as $jns => $inf): ?>
                    <div>
                        <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1"><i class="fa-solid <?= $inf[1] ?> mr-1"></i> <?= $inf[0] ?></div>
                        <div class="max-h-28 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 p-2 space-y-1 text-xs">
                            <?php if (!$opsi_sasaran[$jns]): ?><p class="text-slate-400">Belum ada.</p><?php endif; ?>
                            <?php foreach ($opsi_sasaran[$jns] as $nm): $nilai = $jns . ':' . $nm; ?>
                            <label class="flex items-center gap-2 cursor-pointer min-w-0" data-nama="<?= $h(mb_strtolower($nm)) ?>">
                                <input type="checkbox" name="sasaran[]" value="<?= $h($nilai) ?>" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="truncate text-slate-700 dark:text-slate-200 flex-1"><?= $h($nm) ?></span>
                                <input type="number" min="1" max="99" value="1" name="jumlah[<?= $h($nilai) ?>]" title="Jumlah syarat" class="w-14 px-1.5 py-0.5 rounded border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-[11px]">
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php sc_cabang($daftar_toko, 'toko_terpilih[]', 'semua', 'Buat di cabang'); ?>
            <?php sc_tombol_form('Buat Diskon'); ?>
        </form>
    <?php sc_modal_akhir(); ?>

    <!-- Salin diskon dari cabang -->
    <?php sc_modal_awal('sc-modal-diskon-salin', 'Salin Diskon dari Cabang'); ?>
        <form method="post" action="<?= $h($aksi_setup) ?>" class="space-y-3">
            <?php sc_hidden($csrf_akses, 'diskon', 'salin'); ?>
            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-diskon-sumber">Cabang sumber</label>
                <select id="sc-diskon-sumber" name="sumber_id" class="<?= $kelas_input ?> mt-1">
                    <?php foreach ($daftar_toko as $t): ?><option value="<?= (int)$t['id'] ?>"><?= $h($t['nama_toko']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div id="sc-diskon-daftar" class="max-h-44 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 p-2 space-y-1 text-xs"></div>
            <?php sc_cabang($daftar_toko, 'toko_terpilih[]', 'tidak', 'Salin ke cabang'); ?>
            <p class="text-[11px] text-slate-400">Diskon yang namanya sudah ada di cabang tujuan, atau yang sasarannya tidak lengkap di sana, dilewati dengan catatan.</p>
            <?php sc_tombol_form('Salin'); ?>
        </form>
    <?php sc_modal_akhir(); ?>

    <script>window.SC_DATA = <?= json_encode(['diskon' => $data_diskon], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="<?= $h($base_proyek) ?>/assets/js/halaman-owner/setup_cabang.js?v=<?= (int)(@filemtime(__DIR__ . '/../../../assets/js/halaman-owner/setup_cabang.js') ?: 1) ?>"></script>
<?php
require_once __DIR__ . '/../../../include/halaman-owner/footer.php';
