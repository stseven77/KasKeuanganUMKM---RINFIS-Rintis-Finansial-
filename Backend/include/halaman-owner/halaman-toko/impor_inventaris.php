<?php
// include/halaman-owner/halaman-toko/impor_inventaris.php
//
// Tombol + modal "Impor dari toko lain" untuk halaman Produk, Kategori Produk, dan Bahan Baku (03-12-2026).
// Menyalin kategori / bahan baku / produk (beserta resep) dari toko lain MILIK PERUSAHAAN YANG SAMA ke toko yang sedang dibuka,
// dengan STOK NOL. Logika: assets/js/halaman-owner/impor_inventaris.js; proses: process/produk-inventaris/impor_process.php
// (ImporInventarisController -> SalinInventarisService).
//
// Cara pakai di halaman: (1) require_once file ini SETELAH header.php (menghitung daftar toko sumber dan mendefinisikan fungsi);
// (2) panggil echo impor_inventaris_tombol('produk'|'kategori'|'bahan_baku') di tempat tombol (HTML kosong bila impor tidak berlaku:
// bukan owner / penjaga pusat / owner cabang, atau perusahaan hanya punya satu toko); (3) panggil impor_inventaris_modal() sebelum footer.
// Prasyarat dari header.php: $pdo, $active_toko_id, $perusahaan_id, $role_user, $csrf_akses, $base_proyek.

$impor_toko = [];

if (in_array((string)($role_user ?? ''), ['owner', 'penjaga_pusat', 'owner_cabang'], true) && !empty($perusahaan_id) && !empty($active_toko_id)) {
    try {
        foreach ((new \App\Repositories\Toko\TokoRepository($pdo))->milikPerusahaan((int)$perusahaan_id) as $t) {
            if ((int)$t['id'] !== (int)$active_toko_id) {
                $impor_toko[] = $t;
            }
        }
    } catch (\Throwable $e) {
        error_log('impor_inventaris: ' . $e->getMessage());
    }
}

/** HTML tombol pembuka modal impor ('' bila tidak berlaku). $fokus = jenis yang dibuka lebih dulu. */
function impor_inventaris_tombol(string $fokus): string
{
    global $impor_toko;

    if (!$impor_toko) {
        return '';
    }

    return '<button type="button" data-impor-buka="' . htmlspecialchars($fokus, ENT_QUOTES, 'UTF-8') . '" '
        . 'title="Salin dari toko lain milik perusahaan yang sama (stok 0)" '
        . 'class="px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold shrink-0 transition flex items-center gap-2">'
        . '<i class="fa-solid fa-file-import"></i> <span>Impor dari Toko Lain</span></button>';
}

/** Modal + skrip impor; dipanggil sekali sebelum footer. Tidak mencetak apa pun bila impor tidak berlaku. */
function impor_inventaris_modal(): void
{
    global $impor_toko, $active_toko_id, $csrf_akses, $base_proyek;

    if (!$impor_toko) {
        return;
    }

    $im_h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
    <!-- MODAL IMPOR DARI TOKO LAIN -->
    <div id="modal-impor" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[60] hidden flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="impor-judul">
        <div class="max-h-[92dvh] flex flex-col bg-white dark:bg-slate-900 rounded-2xl max-w-lg w-full border border-slate-200 dark:border-slate-800 shadow-2xl">
            <div class="flex items-start justify-between gap-3 p-6 pb-3 border-b border-slate-100 dark:border-slate-800">
                <div class="min-w-0">
                    <h3 id="impor-judul" class="text-base font-bold text-slate-900 dark:text-white">Impor dari Toko Lain</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Yang dicentang disalin ke toko ini dengan <b>stok 0</b>. Yang namanya sudah ada dilewati. Foto tidak ikut disalin.</p>
                </div>
                <button type="button" data-impor-tutup class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 shrink-0" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>

            <div class="p-6 pt-4 space-y-3 overflow-y-auto">
                <div>
                    <label for="impor-sumber" class="text-xs font-bold text-slate-700 dark:text-slate-300">Salin dari toko</label>
                    <select id="impor-sumber" class="mt-1 w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">Pilih toko sumber...</option>
                        <?php foreach ($impor_toko as $t): ?>
                        <option value="<?= (int)$t['id'] ?>"><?= $im_h($t['nama_toko']) ?><?= $t['tipe'] === 'utama' ? ' (pusat)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="impor-isi" class="hidden space-y-3">
                    <input type="search" id="impor-cari" placeholder="Cari nama..." autocomplete="off" class="w-full px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <div class="flex gap-3 text-[11px]">
                        <button type="button" id="impor-pilih-baru" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Pilih semua yang belum ada</button>
                        <button type="button" id="impor-kosongkan" class="font-semibold text-slate-500 hover:underline">Kosongkan</button>
                    </div>
                    <?php foreach (['produk' => ['Produk', 'fa-bowl-food'], 'kategori' => ['Kategori', 'fa-tags'], 'bahan_baku' => ['Bahan Baku', 'fa-boxes-stacked']] as $jns => $inf): ?>
                    <div data-impor-grup="<?= $jns ?>">
                        <div class="text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1"><i class="fa-solid <?= $inf[1] ?> mr-1"></i> <?= $inf[0] ?></div>
                        <div id="impor-daftar-<?= $jns ?>" class="max-h-40 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 p-2 space-y-1 text-xs"></div>
                    </div>
                    <?php endforeach; ?>
                    <label class="flex items-start gap-2 text-xs text-slate-600 dark:text-slate-300">
                        <input type="checkbox" id="impor-perbarui" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Samakan juga produk yang <b>sudah ada</b> (kategori, satuan, resep; nama dan harga tidak diubah). Stok tidak diubah.</span>
                    </label>
                    <p class="text-[11px] text-slate-400">Produk yang dicentang otomatis membawa kategori, bahan baku, dan resepnya (bahan baku baru dibuat dengan stok 0).</p>
                </div>

                <p id="impor-pesan" class="hidden text-xs font-semibold"></p>
            </div>

            <div class="p-6 pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2">
                <button type="button" data-impor-tutup class="px-4 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold">Batal</button>
                <button type="button" id="impor-kirim" disabled class="px-5 h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-bold">Impor</button>
            </div>
        </div>
    </div>
    <script>
    window.IMPOR_CFG = {
        endpoint: <?= json_encode($base_proyek . '/process/produk-inventaris/impor_process.php') ?>,
        tokoId: <?= (int)$active_toko_id ?>,
        csrf: <?= json_encode((string)$csrf_akses) ?>
    };
    </script>
    <script src="<?= $im_h($base_proyek) ?>/assets/js/halaman-owner/impor_inventaris.js?v=<?= (int)(@filemtime(__DIR__ . '/../../../assets/js/halaman-owner/impor_inventaris.js') ?: 1) ?>"></script>
<?php
}
