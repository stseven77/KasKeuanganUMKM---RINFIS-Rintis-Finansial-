<?php
// include/halaman-owner/halaman-toko/modal_pilih_toko.php
//
// Modal "Pengelolaan & Pemilihan Toko" (pilih toko aktif, tambah toko, edit toko aktif). Hanya dimuat header.php
// bila sidebar sedang dalam MODE TOKO dan pengguna adalah owner utama. Di mode Multi Cabang pengelolaan cabang ada di
// halaman Daftar Cabang (halaman-multicabang/multicabang.php), jadi modal ini tidak ikut.
//
// Variabel dari header.php: $base_proyek, $toko_list, $active_toko, $active_toko_id, $is_multicabang_aktif, $maks_toko,
// $boleh_tambah_toko, $pesan_tambah_toko.
?>
            <!-- MODAL FORM SELEKSI & PENGELOLAAN TOKO INTEGRATED -->
            <div id="modal-pilih-toko" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden flex items-end sm:items-center justify-center p-0 sm:p-4 transition-opacity duration-300">
    
                <!-- Container Modal: Fullscreen di Mobile (rounded atas saja), Boxed Center di Desktop -->
                <div class="bg-white dark:bg-slate-900 rounded-t-3xl sm:rounded-3xl border-t sm:border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-4xl h-[90vh] sm:h-auto sm:max-h-[90vh] flex flex-col overflow-hidden">
                    
                    <!-- Header Modal & Tabs Navigation -->
                    <div class="p-4 sm:p-6 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50 flex flex-col gap-3">
                        
                        <!-- Handle Drag Visual (Khusus Tampilan Mobile) -->
                        <div class="w-12 h-1.5 bg-slate-300 dark:bg-slate-700 rounded-full self-center sm:hidden mb-1"></div>

                        <div class="flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl sm:rounded-2xl bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-base sm:text-lg font-bold shrink-0">
                                    <i class="fa-solid fa-shop"></i>
                                </div>
                                <div>
                                    <h3 class="text-sm sm:text-lg font-bold text-slate-900 dark:text-white leading-tight">Pengelolaan & Pemilihan Toko</h3>
                                    <p class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 hidden sm:block">Atur toko aktif atau buat cabang baru langsung di sini.</p>
                                </div>
                            </div>
                            
                            <!-- Tombol Close Silang Khusus Mobile (Mudah dijangkau jempol) -->
                            <button onclick="closeModalPilihToko()" class="sm:hidden text-slate-400 hover:text-slate-600 p-1">
                                <i class="fa-solid fa-xmark text-lg"></i>
                            </button>
                        </div>
                                            <!-- Footer Modal -->
                        <div class="p-3.5 sm:p-4 border-t border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/50 flex items-center justify-between">
                            <span class="text-[11px] sm:text-xs text-slate-400 font-medium">Total Toko: <?= count($toko_list) ?><?= $is_multicabang_aktif ? ' dari maks. ' . (int)$maks_toko : '' ?> Cabang</span>
                            <button onclick="closeModalPilihToko()" class="px-4 py-2 rounded-xl bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-semibold hover:bg-slate-300 transition">
                                Tutup
                            </button>
                        </div>

                        <!-- Tab Options (Scrollable X jika di HP agar tidak terpotong) -->
                        <div class="flex bg-slate-200/60 dark:bg-slate-800 p-1 rounded-xl text-xs font-bold overflow-x-auto no-scrollbar whitespace-nowrap gap-1">
                            <button id="tab-btn-pilih" onclick="switchModalTab('pilih')" class="flex-1 min-w-max px-3 py-2 sm:py-1.5 rounded-lg transition bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-sm text-center">
                                <i class="fa-solid fa-list-check mr-1"></i> Pilih Toko
                            </button>

                            <?php if (!empty($modal_toko_baca_saja)): ?>
                                <!-- Penjaga pusat: hanya memilih toko, tanpa tambah cabang -->
                            <?php elseif (!empty($boleh_tambah_toko)): ?>
                                <!-- Jika Fitur Aktif: Bisa diklik normal -->
                                <button id="tab-btn-tambah" onclick="switchModalTab('tambah')" class="flex-1 min-w-max px-3 py-2 sm:py-1.5 rounded-lg transition text-slate-600 dark:text-slate-400 hover:text-slate-900 text-center">
                                    <i class="fa-solid fa-plus mr-1"></i> Tambah Toko
                                </button>
                            <?php else: ?>
                                <!-- Jika Fitur Mati: Tombol dikunci (Disabled) -->
                                <button type="button" onclick="alert(<?= htmlspecialchars(json_encode($pesan_tambah_toko, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)" class="flex-1 min-w-max px-3 py-2 sm:py-1.5 rounded-lg transition text-slate-400 dark:text-slate-600 opacity-60 cursor-not-allowed text-center">
                                    <i class="fa-solid fa-lock mr-1"></i> Tambah Toko
                                </button>
                            <?php endif; ?>

                        </div>
                    </div>

                    <!-- Modal Content Container -->
                    <div class="flex-1 overflow-y-auto p-4 sm:p-6 no-scrollbar">

                        <!-- TAB 1: PILIH TOKO -->
                        <div id="modal-tab-pilih" class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 sm:gap-4">
                                <?php if (!empty($toko_list)): ?>
                                    <?php foreach ($toko_list as $toko): 
                                        $is_active = ((int)$toko['id'] === (int)$active_toko_id);
                                        $is_utama = ($toko['tipe'] === 'utama');
                                    ?>
                                    <div class="bg-white dark:bg-slate-900 rounded-xl sm:rounded-2xl border p-4 sm:p-5 transition-all duration-200 flex flex-col justify-between space-y-3 sm:space-y-4 premium-hover <?= $is_active ? 'border-indigo-600 dark:border-indigo-500 shadow-md sm:shadow-lg shadow-indigo-100 dark:shadow-none ring-2 ring-indigo-500/20' : 'border-slate-200 dark:border-slate-800' ?>">
                                        <div class="space-y-2.5 sm:space-y-3">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="flex items-center space-x-2.5 sm:space-x-3">
                                                    <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-lg sm:rounded-xl <?= $is_utama ? 'bg-indigo-100 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' ?> flex items-center justify-center font-bold shrink-0 text-sm sm:text-base">
                                                        <i class="fa-solid <?= $is_utama ? 'fa-building-columns' : 'fa-shop' ?>"></i>
                                                    </div>
                                                    <div>
                                                        <h4 class="font-bold text-slate-900 dark:text-white text-sm sm:text-base leading-snug">
                                                            <?= htmlspecialchars($toko['nama_toko']) ?>
                                                        </h4>
                                                        <span class="inline-block px-2 py-0.5 mt-0.5 sm:mt-1 rounded-md text-[9px] sm:text-[10px] font-bold uppercase tracking-wider <?= $is_utama ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-900' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400' ?>">
                                                            <?= $is_utama ? 'Toko Pusat' : 'Cabang' ?>
                                                        </span>
                                                    </div>
                                                </div>

                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-full text-[10px] sm:text-[11px] font-medium shrink-0 <?= ($toko['status_operasional'] === 'aktif') ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400' : 'bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400' ?>">
                                                    <span class="w-1.5 h-1.5 rounded-full <?= ($toko['status_operasional'] === 'aktif') ? 'bg-emerald-500' : 'bg-amber-500' ?>"></span>
                                                    <?= ucfirst(str_replace('_', ' ', $toko['status_operasional'])) ?>
                                                </span>
                                            </div>

                                            <div class="text-[11px] sm:text-xs space-y-1 sm:space-y-1.5 text-slate-500 dark:text-slate-400 pt-2 border-t border-slate-100 dark:border-slate-800">
                                                <div class="flex items-center gap-2">
                                                    <i class="fa-solid fa-location-dot w-3.5 text-slate-400"></i>
                                                    <span class="truncate"><?= htmlspecialchars($toko['alamat'] ?? 'Alamat belum disetting') ?></span>
                                                </div>
                                                <div class="flex items-center gap-2">
                                                    <i class="fa-solid fa-clock w-3.5 text-slate-400"></i>
                                                    <span><?= htmlspecialchars(($toko['jam_buka'] ?? '08:00') . ' - ' . ($toko['jam_tutup'] ?? '22:00')) ?></span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="pt-1 sm:pt-2">
                                            <?php if ($is_active): ?>
                                                <button disabled class="w-full py-2 sm:py-2.5 px-3 sm:px-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-900/50 text-xs font-bold flex items-center justify-center gap-2 cursor-default">
                                                    <i class="fa-solid fa-check-circle"></i> Sedang Aktif
                                                </button>
                                                <?php if ($nav_tampil('toko.php')): ?>
                                                <a href="<?= htmlspecialchars($base_toko . '/operasional/toko.php', ENT_QUOTES, 'UTF-8') ?>" class="mt-2 w-full py-2 sm:py-2.5 px-3 sm:px-4 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 text-xs font-bold flex items-center justify-center gap-1.5 transition">
                                                    <i class="fa-solid fa-sliders"></i> Pengaturan Toko
                                                </a>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <button onclick="pilihTokoAktif('<?= $toko['id'] ?>')" class="w-full py-2 sm:py-2.5 px-3 sm:px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-200 dark:shadow-none transition flex items-center justify-center gap-2 active:scale-95">
                                                    <i class="fa-solid fa-arrow-right-to-bracket"></i> Kelola Toko Ini
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
						 
                        <!-- TAB 2: FORM TAMBAH TOKO (tidak untuk penjaga pusat) -->
                        <?php if (empty($modal_toko_baca_saja)): ?>
                        <div id="modal-tab-tambah" class="hidden">
                            <form method="POST" action="<?= $base_proyek ?>/process/toko/toko_process.php" class="space-y-3 sm:space-y-4">
                                <input type="hidden" name="action_toko" value="tambah_toko">
                                <input type="hidden" name="kembali" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 sm:gap-4">
                                    <div class="space-y-1 md:col-span-2">
                                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Nama Toko / Cabang</label>
                                        <input type="text" name="nama_toko" required placeholder="Contoh: Rinfis Store Cabang Bandung" class="w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Nomor Telepon</label>
                                        <input type="text" name="telepon" placeholder="08123456789" class="w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Tipe Toko</label>
                                        <select name="tipe" class="w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                            <option value="cabang">Cabang</option>
                                            <option value="utama">Toko Utama (Pusat)</option>
                                        </select>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2 md:contents">
                                        <div class="space-y-1">
                                            <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Jam Buka</label>
                                            <input type="time" name="jam_buka" value="08:00" class="w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:outline-none">
                                        </div>
                                        <div class="space-y-1">
                                            <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Jam Tutup</label>
                                            <input type="time" name="jam_tutup" value="22:00" class="w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:outline-none">
                                        </div>
                                    </div>
                                    <div class="space-y-1 md:col-span-2">
                                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Alamat Lengkap</label>
                                        <textarea name="alamat" rows="2" placeholder="Jl. Raya Utama No. 123..." class="w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm focus:outline-none"></textarea>
                                    </div>
                                </div>
                                <div class="pt-2 sm:pt-3 flex justify-end">
                                    <button type="submit" class="w-full sm:w-auto px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-md transition active:scale-95">
                                        <i class="fa-solid fa-save mr-1"></i> Simpan Toko Baru
                                    </button>
                                </div>
                            </form>
                        </div>
                        <?php endif; ?>

                    </div>



                </div>
            </div>

<script>
                // Modal Tab Switching Logic
                function switchModalTab(tabName) {
                    // 1. Daftar semua ID tab dan button
                    const tabs = ['pilih', 'tambah'];

                    tabs.forEach(tab => {
                        const contentEl = document.getElementById(`modal-tab-${tab}`);
                        const btnEl = document.getElementById(`tab-btn-${tab}`);

                        // Sembunyikan konten jika elemennya ada di HTML
                        if (contentEl) {
                            contentEl.classList.add('hidden');
                        }

                        // Reset style button jika elemennya ada di HTML
                        if (btnEl) {
                            btnEl.classList.remove('bg-white', 'dark:bg-slate-900', 'text-indigo-600', 'dark:text-indigo-400', 'shadow-sm');
                            btnEl.classList.add('text-slate-600', 'dark:text-slate-400');
                        }
                    });

                    // 2. Tampilkan tab yang dipilih (jika elemennya ada)
                    const activeContent = document.getElementById(`modal-tab-${tabName}`);
                    const activeBtn = document.getElementById(`tab-btn-${tabName}`);

                    if (activeContent) {
                        activeContent.classList.remove('hidden');
                    }

                    if (activeBtn) {
                        activeBtn.classList.remove('text-slate-600', 'dark:text-slate-400');
                        activeBtn.classList.add('bg-white', 'dark:bg-slate-900', 'text-indigo-600', 'dark:text-indigo-400', 'shadow-sm');
                    }
                }

                function openModalPilihToko(defaultTab = 'pilih') {
                    switchModalTab(defaultTab);
                    document.getElementById('modal-pilih-toko').classList.remove('hidden');
                }

                function closeModalPilihToko() {
                    document.getElementById('modal-pilih-toko').classList.add('hidden');
                }

                function pilihTokoAktif(tokoId) {
                    if (!tokoId) return;
                    const url = new URL(window.location.href);
                    url.searchParams.set('toko_id', tokoId);
                    window.location.href = url.toString();
                }
</script>
