<?php

?>
                        <?php if (!empty($boleh_pilih_toko)): ?>
                        <button onclick="openModalPilihToko('pilih')" class="flex items-center space-x-1.5 px-3 py-1.5 sm:px-4 sm:py-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-200 dark:border-indigo-900 text-indigo-700 dark:text-indigo-300 text-xs sm:text-sm font-bold shadow-sm hover:bg-indigo-100 dark:hover:bg-indigo-900 transition shrink-0" title="<?= htmlspecialchars($nama_toko_aktif) ?>">
                            <i class="fa-solid fa-store text-indigo-600 dark:text-indigo-400 text-xs sm:text-base"></i>
                            <span class="max-w-[70px] min-[390px]:max-w-[100px] sm:max-w-xs truncate"><?= htmlspecialchars($nama_toko_aktif) ?></span>
                            <i class="fa-solid fa-gear text-[10px] sm:text-xs"></i>
                        </button>
                        <?php else: ?>
                        <!-- Owner cabang & karyawan: hanya satu toko, tanpa tombol ubah / pindah toko (owner utama dan penjaga pusat memilih toko lewat tombol di atas) -->
                        <div class="flex items-center space-x-1.5 px-3 py-1.5 sm:px-4 sm:py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs sm:text-sm font-bold shrink-0 cursor-default" title="<?= htmlspecialchars($nama_toko_aktif) ?>">
                            <i class="fa-solid fa-store text-indigo-600 dark:text-indigo-400 text-xs sm:text-base"></i>
                            <span class="max-w-[70px] min-[390px]:max-w-[100px] sm:max-w-xs truncate"><?= htmlspecialchars($nama_toko_aktif) ?></span>
                        </div>
                        <?php endif; ?>
