<?php
// pages/halaman-owner/halaman-multicabang/akun_pembayaran.php
//
// Akun Pembayaran Cabang (03-12-2026), halaman Multi Cabang untuk owner utama / penjaga pusat: membuat, mengubah, menghapus, dan
// menjadikan utama akun pembayaran (tunai, bank, e-wallet) semua cabang dari satu tempat. Akun yang sama bisa dibuat di beberapa cabang
// sekaligus, atau disalin dari satu cabang ke cabang lain.
//   - Saldo awal akun baru SELALU 0 dan saldo tidak bisa diubah dari sini: saldo bergerak lewat mutasi kas tiap toko.
//   - Foto QRIS diunggah di halaman Akun Pembayaran cabang itu (tautan "Buka di cabang").
//   - Mutasi kas dan transaksi TIDAK ada di halaman ini (data harian tiap toko).
// Penyimpanan lewat process/multicabang/setup_process.php (SetupCabangController -> SetupCabangService -> AkunPembayaranService yang sama
// dengan halaman akun cabang, jadi aturannya identik).
require_once __DIR__ . '/../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../include/halaman-owner/halaman-multicabang/setup_umum.php';

$akun_per_toko = [];

try {
    $akun_per_toko = (new \App\Services\Perusahaan\SetupCabangService($pdo))->daftarAkun($semua_id);
} catch (\Throwable $e) {
    error_log('multicabang/akun_pembayaran.php: ' . $e->getMessage());
    $galat = 'Akun pembayaran gagal dimuat. Coba muat ulang halaman.';
}

$jenis_label = ['tunai' => ['Tunai', 'fa-money-bill-wave'], 'bank' => ['Bank', 'fa-building-columns'], 'ewallet' => ['E-Wallet / QRIS', 'fa-qrcode']];
$tautan_akun = static fn (int $id): string => $base_owner . '/halaman-toko/keuangan/akun_pembayaran.php?toko_id=' . $id;
?>
    <main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">
        <?php sc_pesan($status_msg, $status_pesan, $galat, $skema_pesan ?? null); ?>
        <?php sc_spanduk('Akun Pembayaran Cabang', 'fa-wallet', 'Buat dan atur akun kas tiap cabang dari satu tempat. Saldo awal selalu 0; saldo hanya bergerak lewat mutasi kas masing-masing cabang.', count($daftar_toko)); ?>

        <div class="flex flex-wrap gap-2">
            <button type="button" data-sc-buka="sc-modal-akun-tambah" class="<?= $kelas_tombol ?>"><i class="fa-solid fa-plus"></i> Tambah Akun ke Cabang</button>
            <button type="button" data-sc-buka="sc-modal-akun-salin" class="<?= $kelas_tombol_abu ?>"><i class="fa-solid fa-copy"></i> Salin Akun dari Cabang</button>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <?php foreach ($daftar_toko as $t): $akun = $akun_per_toko[(int)$t['id']] ?? []; ?>
            <section class="<?= $kelas_kartu ?> p-5 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="font-extrabold text-sm text-slate-900 dark:text-white truncate"><?= $h($t['nama_toko']) ?></h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400"><?= $t['tipe'] === 'utama' ? 'Pusat' : 'Cabang' ?> &middot; <?= count($akun) ?> akun &middot; total saldo <?= $rp(array_sum(array_map(static fn (array $a): float => (float)$a['saldo'], $akun))) ?></p>
                    </div>
                    <a href="<?= $h($tautan_akun((int)$t['id'])) ?>" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:underline shrink-0">Buka di cabang <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i></a>
                </div>

                <?php if (!$akun): ?>
                    <p class="text-xs text-slate-400 py-3">Belum ada akun pembayaran.</p>
                <?php endif; ?>

                <div class="space-y-2">
                    <?php foreach ($akun as $a): $ij = $jenis_label[$a['jenis']] ?? [$a['jenis'], 'fa-wallet']; ?>
                    <div class="rounded-xl border border-slate-200 dark:border-slate-800 p-3 flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-bold text-xs text-slate-800 dark:text-slate-100 flex items-center gap-2 flex-wrap">
                                <i class="fa-solid <?= $ij[1] ?> text-indigo-500"></i><span class="truncate"><?= $h($a['nama_akun']) ?></span>
                                <?php if ($a['utama'] === 'iya'): ?><span class="px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-[10px] font-extrabold">UTAMA</span><?php endif; ?>
                            </div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                <?= $h($ij[0]) ?><?= $a['nomor_rekening'] ? ' &middot; ' . $h($a['nomor_rekening']) : '' ?><?= $a['nama_pemilik'] ? ' &middot; a.n. ' . $h($a['nama_pemilik']) : '' ?>
                            </div>
                            <div class="text-[11px] font-bold text-slate-700 dark:text-slate-200 mt-0.5">Saldo <?= $rp($a['saldo']) ?></div>
                        </div>
                        <div class="flex gap-1 shrink-0">
                            <?php if ($a['utama'] !== 'iya'): ?>
                            <form method="post" action="<?= $h($aksi_setup) ?>" class="inline">
                                <?php sc_hidden($csrf_akses, 'akun', 'utama'); ?>
                                <input type="hidden" name="toko_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="akun_id" value="<?= (int)$a['id'] ?>">
                                <button type="submit" title="Jadikan akun utama" class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 text-xs"><i class="fa-regular fa-star"></i></button>
                            </form>
                            <?php endif; ?>
                            <button type="button" title="Ubah akun" data-sc-buka="sc-modal-akun-ubah"
                                data-sc-isi="<?= $h(json_encode(['toko_id' => (int)$t['id'], 'akun_id' => (int)$a['id'], 'nama_akun' => $a['nama_akun'], 'jenis' => $a['jenis'], 'nomor_rekening' => $a['nomor_rekening'], 'nama_pemilik' => $a['nama_pemilik']], JSON_UNESCAPED_UNICODE)) ?>"
                                class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 text-xs"><i class="fa-solid fa-pen"></i></button>
                            <form method="post" action="<?= $h($aksi_setup) ?>" class="inline" data-sc-konfirmasi="Hapus akun <?= $h($a['nama_akun']) ?> dari <?= $h($t['nama_toko']) ?>? Akun yang sudah punya transaksi atau mutasi tidak bisa dihapus.">
                                <?php sc_hidden($csrf_akses, 'akun', 'hapus'); ?>
                                <input type="hidden" name="toko_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="akun_id" value="<?= (int)$a['id'] ?>">
                                <button type="submit" title="Hapus akun" class="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 text-rose-600 text-xs"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endforeach; ?>
        </div>
    </main>

    <!-- Tambah akun ke cabang terpilih -->
    <?php sc_modal_awal('sc-modal-akun-tambah', 'Tambah Akun ke Cabang Terpilih'); ?>
        <form method="post" action="<?= $h($aksi_setup) ?>" class="space-y-3">
            <?php sc_hidden($csrf_akses, 'akun', 'tambah'); ?>
            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-a-nama">Nama akun</label>
                <input id="sc-a-nama" name="nama_akun" maxlength="100" required placeholder="mis. Kas Laci, BCA Utama" class="<?= $kelas_input ?> mt-1">
            </div>
            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-a-jenis">Jenis</label>
                <select id="sc-a-jenis" name="jenis" class="<?= $kelas_input ?> mt-1">
                    <?php foreach ($jenis_label as $k => [$nm]): ?><option value="<?= $k ?>"><?= $nm ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-a-rek">No. rekening</label>
                    <input id="sc-a-rek" name="nomor_rekening" maxlength="100" class="<?= $kelas_input ?> mt-1"></div>
                <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-a-pemilik">Atas nama</label>
                    <input id="sc-a-pemilik" name="nama_pemilik" maxlength="100" class="<?= $kelas_input ?> mt-1"></div>
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                <input type="checkbox" name="utama" value="iya" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"> Jadikan akun utama di cabang terpilih
            </label>
            <?php sc_cabang($daftar_toko, 'toko_terpilih[]', 'semua', 'Tambahkan ke cabang'); ?>
            <p class="text-[11px] text-slate-400">Saldo awal 0. Foto QRIS diunggah di halaman akun cabang itu. Cabang yang sudah punya akun bernama sama akan melaporkan galat tanpa membatalkan cabang lain.</p>
            <?php sc_tombol_form('Tambahkan'); ?>
        </form>
    <?php sc_modal_akhir(); ?>

    <!-- Ubah akun -->
    <?php sc_modal_awal('sc-modal-akun-ubah', 'Ubah Akun Pembayaran'); ?>
        <form method="post" action="<?= $h($aksi_setup) ?>" class="space-y-3">
            <?php sc_hidden($csrf_akses, 'akun', 'ubah'); ?>
            <input type="hidden" name="toko_id" value=""><input type="hidden" name="akun_id" value="">
            <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300">Nama akun</label>
                <input name="nama_akun" maxlength="100" required class="<?= $kelas_input ?> mt-1"></div>
            <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300">Jenis</label>
                <select name="jenis" class="<?= $kelas_input ?> mt-1"><?php foreach ($jenis_label as $k => [$nm]): ?><option value="<?= $k ?>"><?= $nm ?></option><?php endforeach; ?></select></div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300">No. rekening</label><input name="nomor_rekening" maxlength="100" class="<?= $kelas_input ?> mt-1"></div>
                <div><label class="text-xs font-bold text-slate-700 dark:text-slate-300">Atas nama</label><input name="nama_pemilik" maxlength="100" class="<?= $kelas_input ?> mt-1"></div>
            </div>
            <p class="text-[11px] text-slate-400">Saldo dan foto QRIS tidak diubah dari sini.</p>
            <?php sc_tombol_form('Simpan'); ?>
        </form>
    <?php sc_modal_akhir(); ?>

    <!-- Salin akun dari cabang -->
    <?php sc_modal_awal('sc-modal-akun-salin', 'Salin Akun dari Cabang'); ?>
        <form method="post" action="<?= $h($aksi_setup) ?>" class="space-y-3">
            <?php sc_hidden($csrf_akses, 'akun', 'salin'); ?>
            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300" for="sc-as-sumber">Cabang sumber</label>
                <select id="sc-as-sumber" name="sumber_id" class="<?= $kelas_input ?> mt-1">
                    <?php foreach ($daftar_toko as $t): ?><option value="<?= (int)$t['id'] ?>"><?= $h($t['nama_toko']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <?php sc_cabang($daftar_toko, 'toko_terpilih[]', 'tidak', 'Salin ke cabang'); ?>
            <p class="text-[11px] text-slate-400">Semua akun cabang sumber disalin (yang namanya sudah ada dilewati) dengan saldo 0. Foto QRIS tidak ikut. Akun pertama di cabang yang masih kosong menjadi akun utama.</p>
            <?php sc_tombol_form('Salin'); ?>
        </form>
    <?php sc_modal_akhir(); ?>

    <script>window.SC_DATA = {};</script>
    <script src="<?= $h($base_proyek) ?>/assets/js/halaman-owner/setup_cabang.js?v=<?= (int)(@filemtime(__DIR__ . '/../../../assets/js/halaman-owner/setup_cabang.js') ?: 1) ?>"></script>
<?php
require_once __DIR__ . '/../../../include/halaman-owner/footer.php';
