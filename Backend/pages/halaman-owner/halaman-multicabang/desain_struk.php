<?php
// pages/halaman-owner/halaman-multicabang/desain_struk.php
//
// Desain Struk Cabang (03-12-2026), halaman Multi Cabang untuk owner utama / penjaga pusat: melihat desain struk tiap cabang dan
// MENERAPKAN satu desain ke beberapa cabang sekaligus (menimpa desain cabang itu), atau mengembalikan cabang ke desain bawaan.
//   - Kolom "Muat dari cabang" mengisi formulir dengan desain sebuah cabang, jadi "samakan semua cabang dengan pusat" cukup: muat pusat,
//     pilih cabang, terapkan.
//   - Pratinjau langsung, contoh gaya, dan logo ada di halaman Desain Struk tiap cabang (tautan "Buka di cabang"); logo diatur di
//     Perusahaan dan sama untuk semua cabang.
// Penyimpanan lewat process/multicabang/setup_process.php (SetupCabangController -> SetupCabangService -> PengaturanStrukService yang sama
// dengan halaman cabang, jadi batas panjang dan pilihan sah identik).
require_once __DIR__ . '/../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../include/halaman-owner/halaman-multicabang/setup_umum.php';

use App\Services\Transaksi\PengaturanStrukService;

$struk_per_toko = [];
$struk_siap = true;

try {
    $struk_siap = (new PengaturanStrukService($pdo))->skemaSiap();
    $struk_per_toko = $struk_siap ? (new \App\Services\Perusahaan\SetupCabangService($pdo))->daftarStruk($semua_id) : [];
} catch (\Throwable $e) {
    error_log('multicabang/desain_struk.php: ' . $e->getMessage());
    $galat = 'Desain struk gagal dimuat. Coba muat ulang halaman.';
}

$bawaan = PengaturanStrukService::BAWAAN;
$isi_struk = [
    'tampil_logo' => 'Logo perusahaan', 'tampil_nama_toko' => 'Nama toko', 'tampil_alamat' => 'Alamat toko', 'tampil_telepon' => 'Telepon toko',
    'tampil_pelanggan' => 'Nama pelanggan', 'tampil_antrian' => 'Nomor antrean', 'tampil_kasir' => 'Nama kasir', 'tampil_metode' => 'Metode pembayaran',
    'tampil_catatan' => 'Catatan item', 'tampil_hemat' => 'Jumlah hemat dari diskon',
];
$pilihan_label = [
    'lebar_kertas' => ['Lebar kertas', ['58' => '58 mm', '80' => '80 mm']],
    'ukuran_huruf' => ['Ukuran huruf', ['kecil' => 'Kecil', 'normal' => 'Normal', 'besar' => 'Besar']],
    'perataan' => ['Perataan teks', ['tengah' => 'Tengah', 'kiri' => 'Kiri']],
    'gaya_garis' => ['Gaya garis', ['putus' => 'Putus-putus', 'solid' => 'Solid', 'titik' => 'Titik']],
];
$tautan_struk = static fn (int $id): string => $base_owner . '/halaman-toko/transaksi/desain_struk.php?toko_id=' . $id;
?>
    <main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">
        <?php sc_pesan($status_msg, $status_pesan, $galat, $skema_pesan ?? null); ?>
        <?php sc_spanduk('Desain Struk Cabang', 'fa-receipt', 'Terapkan satu desain struk ke beberapa cabang, atau biarkan tiap cabang punya gayanya sendiri. Pratinjau langsung ada di halaman Desain Struk masing-masing cabang.', count($daftar_toko)); ?>

        <?php if (!$struk_siap): ?>
        <div class="p-4 rounded-2xl border border-amber-200 dark:border-amber-900 bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-200 text-sm">Tabel pengaturan_struk belum ada. Jalankan migrasi normalisasi 02-12-2026 di phpMyAdmin.</div>
        <?php else: ?>

        <section class="<?= $kelas_kartu ?> p-5 sm:p-6">
            <h3 class="font-extrabold text-sm text-slate-900 dark:text-white mb-3">Desain tiap cabang</h3>
            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                <table class="min-w-full text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="text-left font-bold px-3 py-2.5">Cabang</th><th class="text-left font-bold px-3 py-2.5">Judul</th>
                            <th class="text-left font-bold px-3 py-2.5">Kertas</th><th class="text-left font-bold px-3 py-2.5">Huruf / rata / garis</th>
                            <th class="text-left font-bold px-3 py-2.5">Teks bawah</th><th class="px-3 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <?php foreach ($daftar_toko as $t): $d = $struk_per_toko[(int)$t['id']] ?? $bawaan; ?>
                        <tr>
                            <td class="px-3 py-2 font-semibold text-slate-800 dark:text-slate-100 whitespace-nowrap"><?= $h($t['nama_toko']) ?></td>
                            <td class="px-3 py-2"><?= $h($d['judul']) ?></td>
                            <td class="px-3 py-2 whitespace-nowrap"><?= $h($d['lebar_kertas']) ?> mm</td>
                            <td class="px-3 py-2 whitespace-nowrap"><?= $h($d['ukuran_huruf']) ?> / <?= $h($d['perataan']) ?> / <?= $h($d['gaya_garis']) ?></td>
                            <td class="px-3 py-2 max-w-[14rem] truncate"><?= $h($d['teks_bawah']) ?></td>
                            <td class="px-3 py-2 text-right whitespace-nowrap"><a href="<?= $h($tautan_struk((int)$t['id'])) ?>" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Buka di cabang <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i></a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="<?= $kelas_kartu ?> p-5 sm:p-6">
            <h3 class="font-extrabold text-sm text-slate-900 dark:text-white mb-1">Terapkan desain ke cabang terpilih</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mb-4">Isi formulir (atau muat dari sebuah cabang), pilih cabang, lalu terapkan. Desain cabang yang dipilih akan <b>ditimpa</b>.</p>

            <form method="post" action="<?= $h($aksi_setup) ?>" id="sc-form-struk" class="space-y-4">
                <?php sc_hidden($csrf_akses, 'struk', 'terapkan'); ?>
                <div>
                    <label for="sc-struk-muat" class="text-xs font-bold text-slate-700 dark:text-slate-300">Muat desain dari cabang</label>
                    <select id="sc-struk-muat" class="<?= $kelas_input ?> mt-1 sm:max-w-sm">
                        <option value="">&mdash; pilih untuk mengisi formulir &mdash;</option>
                        <?php foreach ($daftar_toko as $t): ?><option value="<?= (int)$t['id'] ?>"><?= $h($t['nama_toko']) ?></option><?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-2">
                        <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Yang dicetak di struk</span>
                        <?php foreach ($isi_struk as $kunci => $label): ?>
                        <label class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300 cursor-pointer">
                            <input type="checkbox" name="<?= $kunci ?>" value="1" <?= !empty($bawaan[$kunci]) ? 'checked' : '' ?> class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"> <?= $h($label) ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="space-y-3">
                        <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300">Judul struk</label>
                            <input name="judul" maxlength="<?= PengaturanStrukService::MAKS_JUDUL ?>" value="<?= $h($bawaan['judul']) ?>" class="<?= $kelas_input ?> mt-1"></div>
                        <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300">Teks atas <span class="font-normal text-slate-400">(opsional)</span></label>
                            <textarea name="teks_atas" rows="2" maxlength="<?= PengaturanStrukService::MAKS_ATAS ?>" class="<?= $kelas_input ?> mt-1"></textarea></div>
                        <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300">Teks bawah <span class="font-normal text-slate-400">(opsional)</span></label>
                            <textarea name="teks_bawah" rows="2" maxlength="<?= PengaturanStrukService::MAKS_BAWAH ?>" class="<?= $kelas_input ?> mt-1"><?= $h($bawaan['teks_bawah']) ?></textarea></div>
                        <div class="grid grid-cols-2 gap-3">
                            <?php foreach ($pilihan_label as $kunci => [$label, $opsi]): ?>
                            <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300"><?= $h($label) ?></label>
                                <select name="<?= $kunci ?>" class="<?= $kelas_input ?> mt-1">
                                    <?php foreach ($opsi as $nilai => $nm): ?><option value="<?= $h($nilai) ?>" <?= (string)$bawaan[$kunci] === (string)$nilai ? 'selected' : '' ?>><?= $h($nm) ?></option><?php endforeach; ?>
                                </select></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <?php sc_cabang($daftar_toko, 'toko_terpilih[]', 'tidak', 'Terapkan ke cabang'); ?>

                <div class="flex flex-wrap gap-2 justify-end">
                    <button type="submit" formaction="<?= $h($aksi_setup) ?>" name="aksi" value="reset"
                        onclick="return confirm('Kembalikan desain struk cabang terpilih ke bawaan?');"
                        class="<?= $kelas_tombol_abu ?>"><i class="fa-solid fa-rotate-left"></i> Kembalikan ke Bawaan</button>
                    <button type="submit" class="<?= $kelas_tombol ?>"><i class="fa-solid fa-check"></i> Terapkan Desain</button>
                </div>
            </form>
        </section>
        <?php endif; ?>
    </main>

    <script>window.SC_DATA = <?= json_encode(['struk' => $struk_per_toko], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="<?= $h($base_proyek) ?>/assets/js/halaman-owner/setup_cabang.js?v=<?= (int)(@filemtime(__DIR__ . '/../../../assets/js/halaman-owner/setup_cabang.js') ?: 1) ?>"></script>
<?php
require_once __DIR__ . '/../../../include/halaman-owner/footer.php';
