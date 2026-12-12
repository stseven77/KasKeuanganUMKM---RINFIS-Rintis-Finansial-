<?php
/*
|--------------------------------------------------------------------------
| MODAL BAHAN BAKU (tambah / edit, resep opsional) - dipakai halaman Bahan Baku
|--------------------------------------------------------------------------
| Sejak 19-11-2026 hanya ada SATU jenis bahan baku. Satu-satunya pilihan: apakah bahan baku ini punya resep
| (dibuat sendiri dari bahan baku lain) atau tidak. Resep tidak wajib.
|
| Variabel dari halaman pemanggil: $active_toko_id
| Perilaku modal: assets/js/halaman-owner/bahan_baku_resep.js, memakai data JSON #bb-data.
| Form diproses oleh process/produk-inventaris/bahan_baku_process.php (action_bahan = tambah | edit)
| dan satu aksi JSON tambah_cepat (tombol "+ Bahan Baru" di baris resep).
|
| Kolom form resep (dibaca ResepService::siapkanBaris): punya_resep, hasil_per_produksi,
| resep_bahan_id[], resep_jumlah[], resep_satuan[].
*/
$input_cls = $input_cls ?? 'w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 outline-none dark:text-white';
?>
<!-- =========================================================
     MODAL TAMBAH / EDIT BAHAN BAKU
========================================================= -->
<div
    id="modal-bahan"
    class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[60] hidden flex items-center justify-center p-4"
>
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xl w-full max-w-xl max-h-[92dvh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 px-5 py-4 sticky top-0 bg-white dark:bg-slate-900 z-10">
            <h4 id="bb-judul" class="font-bold text-slate-900 dark:text-white text-sm">Tambah Bahan Baku</h4>
            <button type="button" onclick="tutupModalBahan()" class="text-slate-400 hover:text-slate-600" aria-label="Tutup">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form
            id="form-bahan"
            method="POST"
            action="../../../../process/produk-inventaris/bahan_baku_process.php"
            class="p-5 space-y-4"
            onsubmit="return periksaFormBahan(event)"
        >
            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
            <input type="hidden" name="action_bahan" id="bb-aksi" value="tambah">
            <input type="hidden" name="id" id="bb-id" value="0">

            <!-- RINGKASAN STOK (hanya baca, tampil saat edit bahan yang punya resep) -->
            <div id="bb-info" class="hidden p-3 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/40 space-y-1.5">
                <p class="text-[10px] font-bold text-indigo-600 dark:text-indigo-300 uppercase tracking-wide">
                    <i class="fa-solid fa-wand-magic-sparkles mr-1"></i>
                    Ringkasan Stok
                </p>
                <div id="bb-info-isi" class="text-[11px] text-slate-600 dark:text-slate-300 space-y-0.5"></div>
            </div>

            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Nama Bahan Baku *</label>
                <input type="text" name="nama_item" id="bb-nama" required maxlength="255" placeholder="Contoh: Tepung Terigu" class="<?= $input_cls ?> mt-1">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Satuan *</label>
                    <input type="text" name="satuan" id="bb-satuan" required maxlength="50" list="bb-satuan-daftar" placeholder="kg / ml / pcs" class="<?= $input_cls ?> mt-1">
                    <datalist id="bb-satuan-daftar">
                        <?php foreach (\App\Services\ProdukInventaris\SatuanService::satuanResepList() as $val => $label): ?>
                            <option value="<?= htmlspecialchars($val) ?>"><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </datalist>
                    <p id="bb-satuan-catatan" class="hidden text-[10px] text-slate-400 mt-1">Satuan tidak bisa diubah selama bahan ini punya resep.</p>
                </div>
                <div>
                    <label id="bb-stok-label" class="text-xs font-bold text-slate-700 dark:text-slate-300">Stok Awal</label>
                    <input type="number" name="stok" id="bb-stok" min="0" step="0.01" value="0" class="<?= $input_cls ?> mt-1">
                </div>
            </div>
            <p id="bb-stok-catatan" class="hidden text-[10px] text-slate-400 -mt-2">
                Mengubah stok dicatat sebagai penyesuaian di riwayat stok. Untuk menambah stok dari pembelian, catat lewat menu Transaksi Bahan Baku.
            </p>

            <!-- RESEP (opsional) -->
            <div class="p-4 rounded-2xl bg-amber-50/60 dark:bg-amber-950/20 border border-amber-100 dark:border-amber-900/40 space-y-3">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="punya_resep" id="bb-punya-resep" value="1" onchange="toggleResepBahan()" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>
                        <span class="text-xs font-bold text-slate-800 dark:text-slate-200 block">Bahan baku ini punya resep</span>
                        <span class="text-[10px] text-slate-500 dark:text-slate-400">
                            Dibuat sendiri dari bahan baku lain. Bila stok siap kurang saat bahan ini terpakai, sistem membuat batch dari komponennya otomatis.
                            Tidak dicentang = bahan dibeli langsung dan hanya memakai stok yang tercatat.
                        </span>
                    </span>
                </label>

                <div id="bb-resep-wrap" class="hidden space-y-3">
                    <div>
                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">
                            Hasil per 1 batch (<span id="bb-hasil-satuan">satuan</span>)
                        </label>
                        <input type="number" name="hasil_per_produksi" id="bb-hasil" step="0.01" min="0.01" placeholder="Contoh: 2000" class="<?= $input_cls ?> mt-1">
                    </div>

                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-indigo-900 dark:text-indigo-300">Bahan untuk 1 batch</span>
                        <div class="flex items-center gap-3">
                            <button type="button" onclick="bukaModalBahanBaru()" class="text-[11px] font-bold text-emerald-600 dark:text-emerald-400 hover:underline">
                                + Bahan Baru
                            </button>
                            <button type="button" onclick="tambahBarisResep()" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                                + Tambah Baris
                            </button>
                        </div>
                    </div>

                    <div id="bb-resep-container" class="space-y-2"></div>

                    <p class="text-[10px] text-slate-400">
                        Jumlah ditulis dalam satuan bahan yang dipilih (tampil di sebelah angka). Satu bahan hanya boleh muncul sekali,
                        dan resep tidak boleh melingkar (A memakai B, B memakai A).
                    </p>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="tutupModalBahan()" class="px-4 py-2.5 text-xs font-semibold text-slate-500">Batal</button>
                <button type="submit" id="bb-simpan" class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- =========================================================
     MODAL BAHAN BARU CEPAT (dari baris resep)
========================================================= -->
<div
    id="modal-bahan-baru"
    class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[70] hidden flex items-center justify-center p-4"
>
    <div class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xl w-full max-w-sm p-5 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
            <h4 class="font-bold text-slate-900 dark:text-white text-sm">Tambah Bahan Baku</h4>
            <button type="button" onclick="tutupModalBahanBaru()" class="text-slate-400 hover:text-slate-600" aria-label="Tutup">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form id="form-bahan-baru" onsubmit="submitBahanBaru(event)" class="space-y-3">
            <input type="hidden" name="action_bahan" value="tambah_cepat">
            <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
            <div>
                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Nama Bahan</label>
                <input type="text" name="nama_item" id="bbb-nama" required maxlength="255" placeholder="Contoh: Jahe Merah" class="<?= $input_cls ?> mt-1">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Satuan</label>
                    <select name="satuan" class="<?= $input_cls ?> mt-1">
                        <?php foreach (\App\Services\ProdukInventaris\SatuanService::satuanResepList() as $val => $label): ?>
                            <option value="<?= htmlspecialchars($val) ?>" <?= $val === 'gram' ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Stok Awal</label>
                    <input type="number" name="stok" min="0" step="0.01" value="0" class="<?= $input_cls ?> mt-1">
                </div>
            </div>
            <p class="text-[10px] text-slate-400">
                Bahan langsung tersimpan di daftar Bahan Baku (tanpa resep) dan bisa dipakai di resep mana pun.
                Stok bisa ditambah lewat menu Transaksi Bahan Baku.
            </p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="tutupModalBahanBaru()" class="px-4 py-2.5 text-xs font-semibold text-slate-500">Batal</button>
                <button type="submit" id="bbb-submit" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold rounded-xl">
                    Simpan &amp; Pakai
                </button>
            </div>
        </form>
    </div>
</div>
