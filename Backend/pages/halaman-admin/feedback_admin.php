<?php
// pages/halaman-admin/feedback_admin.php
//
// Kotak masuk Feedback Website untuk admin (18-11-2026): masukan pengguna Rinfis dari halaman
// pages/halaman-owner/feedback.php, dipisah menjadi "Perlu diperbaiki" (saran fitur, bug, performa, lainnya) dan "Pujian".
// Admin bisa menyaring (kelompok, kategori, status, bintang, kata kunci) dan menandai masukan baru / dibaca / selesai.
// Hanya membaca selain penandaan status; status diubah lewat process/pengguna/feedback_website_process.php (hanya super_admin).
// Kerangka (sidebar, bilah atas, gerbang admin) ada di include/halaman-admin/header.php + footer.php.
$halaman_admin = 'feedback_admin.php';
$judul_admin = 'Feedback Website';

require_once __DIR__ . '/../../include/halaman-admin/header.php';

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$kat_label = \App\Services\Pengguna\FeedbackWebsiteService::LABEL_KATEGORI;
$sts_label = \App\Services\Pengguna\FeedbackWebsiteService::LABEL_STATUS;

/** Nilai GET berupa teks atau '' (nilai array / tidak ada dianggap kosong). */
$get_teks = static function (string $kunci): string {
    $v = $_GET[$kunci] ?? '';

    return is_string($v) ? trim($v) : '';
};

$bintang_get = (int)$get_teks('bintang');
$filter = [
    'kelompok' => in_array($get_teks('kelompok'), ['perbaikan', 'pujian'], true) ? $get_teks('kelompok') : '',
    'kategori' => array_key_exists($get_teks('kategori'), $kat_label) ? $get_teks('kategori') : '',
    'status' => array_key_exists($get_teks('status'), $sts_label) ? $get_teks('status') : '',
    'bintang' => ($bintang_get >= 1 && $bintang_get <= 5) ? $bintang_get : '',
    'q' => mb_substr($get_teks('q'), 0, 100, 'UTF-8')
];
$halaman_ke = max(1, (int)$get_teks('halaman'));

$skema_fb = false;
$data = null;
$galat_data = null;

try {
    $service_fb = new \App\Services\Pengguna\FeedbackWebsiteService($pdo);
    $skema_fb = $service_fb->skemaSiap();

    if ($skema_fb) {
        $data = $service_fb->kotakMasuk($filter, $halaman_ke);
    }
} catch (\Throwable $e) {
    error_log('feedback_admin: ' . $e->getMessage());
    $galat_data = 'Data feedback gagal dimuat. Coba muat ulang halaman.';
}

$ringkas = $data['ringkasan'] ?? ['total' => 0, 'rata' => 0, 'baru' => 0, 'pujian' => 0, 'perbaikan' => 0, 'perbaikan_terbuka' => 0, 'per_bintang' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0], 'per_kategori' => []];
$baris = $data['baris'] ?? [];
$total_hasil = (int)($data['total'] ?? 0);
$halaman_aktif = (int)($data['halaman'] ?? 1);
$jumlah_halaman = (int)($data['jumlah_halaman'] ?? 1);

/** URL halaman ini dengan filter saat ini, sebagian diganti $ubah. Nilai kosong dibuang dari query. */
$buat_url = static function (array $ubah) use ($filter, $base_admin): string {
    $q = array_filter(array_merge($filter, $ubah), static fn ($v): bool => $v !== '' && $v !== null);

    return $base_admin . '/feedback_admin.php' . ($q ? '?' . http_build_query($q) : '');
};

$warna_kat = [
    'saran_fitur' => 'bg-primary-50 dark:bg-primary-600/20 text-primary-700 dark:text-primary-100',
    'laporan_bug' => 'bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300',
    'performa' => 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300',
    'pujian' => 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300',
    'lainnya' => 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'
];
$warna_sts = [
    'baru' => 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300',
    'dibaca' => 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300',
    'selesai' => 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300'
];
$label_role = ['owner' => 'Owner Utama', 'owner_cabang' => 'Owner Cabang', 'penjaga_pusat' => 'Penjaga Pusat', 'karyawan' => 'Karyawan', 'super_admin' => 'Admin'];

$ada_filter = ($filter['kategori'] !== '' || $filter['status'] !== '' || $filter['bintang'] !== '' || $filter['q'] !== '');
$cfg_admin_fb = [
    'endpoint' => $base_proyek . '/process/pengguna/feedback_website_process.php',
    'csrf' => $csrf_akses
];
$maks_bintang = max(1, ...array_values($ringkas['per_bintang']));
?>
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50 dark:bg-gray-900 p-4 sm:p-8">
                <div class="mb-6 sm:mb-8">
                    <h2 class="text-2xl font-bold text-gray-800 dark:text-white tracking-tight">Feedback Website</h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Masukan pengguna untuk website Rinfis: apa yang perlu diperbaiki dan apa yang sudah disukai.</p>
                </div>

                <?php if (!$skema_fb && $galat_data === null): ?>
                <div class="mb-6 p-4 rounded-xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm flex items-start gap-3" role="alert">
                    <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
                    <span><?= $h(\App\Services\Pengguna\FeedbackWebsiteService::PESAN_SKEMA) ?></span>
                </div>
                <?php endif; ?>

                <?php if ($galat_data !== null): ?>
                <div class="mb-6 p-4 rounded-xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm"><?= $h($galat_data) ?></div>
                <?php endif; ?>

                <!-- Ringkasan -->
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 sm:gap-6 mb-6 sm:mb-8">
                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Masukan</p>
                                <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= number_format((int)$ringkas['total'], 0, ',', '.') ?></h3>
                            </div>
                            <div class="p-3 bg-primary-50 dark:bg-gray-700/60 text-primary-600 dark:text-primary-100 rounded-xl"><i class="fa-solid fa-comments text-xl"></i></div>
                        </div>
                        <span class="text-xs text-gray-500 dark:text-gray-400 font-semibold mt-4 inline-flex items-center gap-1.5"><i class="fa-solid fa-star text-amber-400"></i> Rata-rata <?= $h(number_format((float)$ringkas['rata'], 1, ',', '.')) ?> dari 5</span>
                    </div>

                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Perlu Diperbaiki</p>
                                <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= number_format((int)$ringkas['perbaikan_terbuka'], 0, ',', '.') ?></h3>
                            </div>
                            <div class="p-3 bg-amber-50 dark:bg-gray-700/60 text-amber-600 dark:text-amber-400 rounded-xl"><i class="fa-solid fa-screwdriver-wrench text-xl"></i></div>
                        </div>
                        <span class="text-xs text-gray-500 dark:text-gray-400 font-semibold mt-4 inline-flex items-center gap-1.5"><i class="fa-solid fa-circle-info"></i> Belum selesai, dari <?= number_format((int)$ringkas['perbaikan'], 0, ',', '.') ?> masukan perbaikan</span>
                    </div>

                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Pujian</p>
                                <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= number_format((int)$ringkas['pujian'], 0, ',', '.') ?></h3>
                            </div>
                            <div class="p-3 bg-emerald-50 dark:bg-gray-700/60 text-emerald-600 dark:text-emerald-400 rounded-xl"><i class="fa-solid fa-heart text-xl"></i></div>
                        </div>
                        <span class="text-xs text-gray-500 dark:text-gray-400 font-semibold mt-4 inline-flex items-center gap-1.5"><i class="fa-solid fa-circle-info"></i> Apresiasi dari pengguna</span>
                    </div>

                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Belum Dibaca</p>
                                <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= number_format((int)$ringkas['baru'], 0, ',', '.') ?></h3>
                            </div>
                            <div class="p-3 bg-sky-50 dark:bg-gray-700/60 text-sky-600 dark:text-sky-400 rounded-xl"><i class="fa-solid fa-envelope text-xl"></i></div>
                        </div>
                        <span class="text-xs text-gray-500 dark:text-gray-400 font-semibold mt-4 inline-flex items-center gap-1.5"><i class="fa-solid fa-circle-info"></i> Status masih "Baru"</span>
                    </div>
                </div>

                <!-- Sebaran bintang + kategori -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 mb-6 sm:mb-8">
                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80">
                        <h3 class="text-sm font-bold text-gray-800 dark:text-white mb-4">Sebaran Penilaian</h3>
                        <div class="space-y-2.5">
                            <?php for ($b = 5; $b >= 1; $b--):
                                $n = (int)($ringkas['per_bintang'][$b] ?? 0);
                                $persen = $maks_bintang > 0 ? (int)round($n / $maks_bintang * 100) : 0;
                            ?>
                            <a href="<?= $h($buat_url(['bintang' => $b, 'halaman' => ''])) ?>" class="flex items-center gap-3 text-xs group">
                                <span class="w-8 shrink-0 font-semibold text-gray-600 dark:text-gray-300 inline-flex items-center gap-1"><?= $b ?> <i class="fa-solid fa-star text-amber-400 text-[10px]"></i></span>
                                <span class="flex-1 h-2.5 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden"><span class="block h-full rounded-full bg-amber-400 group-hover:bg-amber-500 transition-all" style="width: <?= $persen ?>%"></span></span>
                                <span class="w-8 shrink-0 text-right font-semibold text-gray-500 dark:text-gray-400"><?= $n ?></span>
                            </a>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80">
                        <h3 class="text-sm font-bold text-gray-800 dark:text-white mb-4">Berdasarkan Kategori</h3>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach ($kat_label as $nilai => $teks): ?>
                            <a href="<?= $h($buat_url(['kategori' => $nilai, 'kelompok' => '', 'halaman' => ''])) ?>" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-semibold <?= $warna_kat[$nilai] ?> hover:opacity-80 transition">
                                <?= $h($teks) ?>
                                <span class="px-1.5 py-0.5 rounded-md bg-white/70 dark:bg-gray-900/40 text-[11px]"><?= (int)($ringkas['per_kategori'][$nilai] ?? 0) ?></span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Tab kelompok -->
                <div class="flex flex-wrap items-center gap-2 mb-4">
                    <?php
                    $tab = [
                        '' => ['Semua', (int)$ringkas['total'], 'fa-inbox'],
                        'perbaikan' => ['Perlu Diperbaiki', (int)$ringkas['perbaikan'], 'fa-screwdriver-wrench'],
                        'pujian' => ['Pujian', (int)$ringkas['pujian'], 'fa-heart']
                    ];
                    foreach ($tab as $nilai => $info):
                        $aktif = ($filter['kelompok'] === (string)$nilai);
                    ?>
                    <a href="<?= $h($buat_url(['kelompok' => (string)$nilai, 'kategori' => '', 'halaman' => ''])) ?>" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold transition <?= $aktif ? 'bg-primary-600 text-white shadow-md shadow-primary-500/20' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-100 dark:border-gray-700/80 hover:bg-primary-50 dark:hover:bg-gray-700/60' ?>"<?= $aktif ? ' aria-current="true"' : '' ?>>
                        <i class="fa-solid <?= $info[2] ?> text-xs"></i> <?= $h($info[0]) ?>
                        <span class="px-1.5 py-0.5 rounded-md text-[11px] <?= $aktif ? 'bg-white/20' : 'bg-gray-100 dark:bg-gray-700' ?>"><?= $info[1] ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>

                <!-- Filter -->
                <form method="get" action="<?= $h($base_admin . '/feedback_admin.php') ?>" class="mb-5 p-4 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-[1fr_auto_auto_auto_auto] gap-3 items-end">
                    <input type="hidden" name="kelompok" value="<?= $h($filter['kelompok']) ?>">
                    <div>
                        <label for="fb-q" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Cari pesan, nama, atau email</label>
                        <input id="fb-q" type="search" name="q" value="<?= $h($filter['q']) ?>" maxlength="100" placeholder="Kata kunci..." class="w-full bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-3 py-2.5 text-sm text-gray-800 dark:text-white outline-none focus:ring-2 focus:ring-primary-500">
                    </div>
                    <div>
                        <label for="fb-kategori" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Kategori</label>
                        <select id="fb-kategori" name="kategori" class="w-full bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-3 py-2.5 text-sm text-gray-800 dark:text-white outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Semua kategori</option>
                            <?php foreach ($kat_label as $nilai => $teks): ?>
                            <option value="<?= $h($nilai) ?>"<?= $filter['kategori'] === $nilai ? ' selected' : '' ?>><?= $h($teks) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="fb-status" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Status</label>
                        <select id="fb-status" name="status" class="w-full bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-3 py-2.5 text-sm text-gray-800 dark:text-white outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Semua status</option>
                            <?php foreach ($sts_label as $nilai => $teks): ?>
                            <option value="<?= $h($nilai) ?>"<?= $filter['status'] === $nilai ? ' selected' : '' ?>><?= $h($teks) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="fb-bintang" class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1">Bintang</label>
                        <select id="fb-bintang" name="bintang" class="w-full bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-3 py-2.5 text-sm text-gray-800 dark:text-white outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Semua</option>
                            <?php for ($b = 5; $b >= 1; $b--): ?>
                            <option value="<?= $b ?>"<?= $filter['bintang'] === $b ? ' selected' : '' ?>><?= $b ?> bintang</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-sm font-semibold transition"><i class="fa-solid fa-magnifying-glass mr-1.5"></i>Terapkan</button>
                        <?php if ($ada_filter): ?>
                        <a href="<?= $h($base_admin . '/feedback_admin.php' . ($filter['kelompok'] !== '' ? '?kelompok=' . rawurlencode($filter['kelompok']) : '')) ?>" class="px-4 py-2.5 rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 text-sm font-semibold hover:bg-gray-200 dark:hover:bg-gray-600 transition">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>

                <!-- Daftar masukan -->
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-3"><?= number_format($total_hasil, 0, ',', '.') ?> masukan<?= $ada_filter || $filter['kelompok'] !== '' ? ' sesuai filter' : '' ?>.</p>

                <?php if (!$baris): ?>
                <div class="p-10 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 text-center">
                    <div class="w-14 h-14 mx-auto mb-3 rounded-2xl bg-gray-100 dark:bg-gray-700 text-gray-400 flex items-center justify-center"><i class="fa-solid fa-inbox text-2xl"></i></div>
                    <p class="text-sm font-semibold text-gray-700 dark:text-gray-200">Belum ada masukan<?= $ada_filter || $filter['kelompok'] !== '' ? ' yang cocok dengan filter' : '' ?>.</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Masukan dari pengguna akan muncul di sini.</p>
                </div>
                <?php endif; ?>

                <div class="space-y-3">
                    <?php foreach ($baris as $r):
                        $kat = (string)$r['kategori'];
                        $sts = (string)$r['status'];
                        $bintang = max(1, min(5, (int)$r['bintang']));
                        $pujian = ($kat === 'pujian');
                        $nama = trim((string)($r['nama'] ?? '')) !== '' ? (string)$r['nama'] : 'Pengguna dihapus';
                        $kata = preg_split('/\s+/', $nama) ?: [$nama];
                        $inisial = strtoupper(mb_substr($kata[0], 0, 1, 'UTF-8')) . (count($kata) > 1 ? strtoupper(mb_substr(end($kata), 0, 1, 'UTF-8')) : '');
                    ?>
                    <article class="p-5 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 border-l-4 <?= $pujian ? 'border-l-emerald-400' : 'border-l-amber-400' ?>" data-feedback-id="<?= (int)$r['id'] ?>">
                        <div class="flex flex-wrap items-start gap-3">
                            <div class="w-10 h-10 rounded-full bg-gradient-to-tr from-primary-600 to-primary-500 text-white flex items-center justify-center font-bold text-xs shrink-0"><?= $h($inisial) ?></div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="text-sm font-bold text-gray-800 dark:text-white truncate"><?= $h($nama) ?></span>
                                    <span class="text-[11px] text-gray-400 dark:text-gray-500"><?= $h($label_role[$r['role'] ?? ''] ?? '') ?><?= !empty($r['paket']) ? ' · Paket ' . $h(ucfirst((string)$r['paket'])) : '' ?></span>
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400 truncate"><?= $h($r['email'] ?? '') ?></p>
                            </div>
                            <span class="text-[11px] text-gray-400 dark:text-gray-500 whitespace-nowrap"><?= $h(date('d M Y, H:i', strtotime((string)$r['dibuat_pada']))) ?></span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 mt-3">
                            <span class="px-2.5 py-1 rounded-lg text-[11px] font-semibold <?= $warna_kat[$kat] ?? $warna_kat['lainnya'] ?>"><?= $h($kat_label[$kat] ?? $kat) ?></span>
                            <span class="inline-flex items-center gap-0.5 text-xs" role="img" aria-label="<?= $bintang ?> dari 5 bintang">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="fa-solid fa-star <?= $i <= $bintang ? 'text-amber-400' : 'text-gray-200 dark:text-gray-700' ?>"></i>
                                <?php endfor; ?>
                            </span>
                            <span class="fb-status px-2.5 py-1 rounded-lg text-[11px] font-semibold <?= $warna_sts[$sts] ?? $warna_sts['baru'] ?>"><?= $h($sts_label[$sts] ?? $sts) ?></span>
                            <?php if (!empty($r['ditinjau_pada']) && $sts !== 'baru'): ?>
                            <span class="text-[11px] text-gray-400 dark:text-gray-500">ditinjau <?= $h(date('d M Y', strtotime((string)$r['ditinjau_pada']))) ?></span>
                            <?php endif; ?>
                        </div>

                        <p class="mt-3 text-sm text-gray-700 dark:text-gray-200 whitespace-pre-line break-words"><?= $h($r['komentar']) ?></p>

                        <div class="mt-4 flex flex-wrap items-center gap-2">
                            <?php if ($sts !== 'dibaca'): ?>
                            <button type="button" data-ubah-status="dibaca" data-id="<?= (int)$r['id'] ?>" class="px-3 py-1.5 rounded-lg bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 text-xs font-semibold hover:bg-sky-100 dark:hover:bg-sky-900/50 transition"><i class="fa-solid fa-eye mr-1.5"></i>Tandai Dibaca</button>
                            <?php endif; ?>
                            <?php if ($sts !== 'selesai'): ?>
                            <button type="button" data-ubah-status="selesai" data-id="<?= (int)$r['id'] ?>" class="px-3 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 text-xs font-semibold hover:bg-emerald-100 dark:hover:bg-emerald-900/50 transition"><i class="fa-solid fa-circle-check mr-1.5"></i>Tandai Selesai</button>
                            <?php endif; ?>
                            <?php if ($sts !== 'baru'): ?>
                            <button type="button" data-ubah-status="baru" data-id="<?= (int)$r['id'] ?>" class="px-3 py-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 text-xs font-semibold hover:bg-gray-200 dark:hover:bg-gray-600 transition"><i class="fa-solid fa-rotate-left mr-1.5"></i>Buka Lagi</button>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>

                <?php if ($jumlah_halaman > 1): ?>
                <nav class="mt-6 flex items-center justify-between gap-3 text-sm" aria-label="Halaman">
                    <?php if ($halaman_aktif > 1): ?>
                    <a href="<?= $h($buat_url(['halaman' => (string)($halaman_aktif - 1)])) ?>" class="px-4 py-2 rounded-xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700/80 text-gray-600 dark:text-gray-300 font-semibold hover:bg-primary-50 dark:hover:bg-gray-700/60 transition"><i class="fa-solid fa-chevron-left mr-1.5 text-xs"></i>Sebelumnya</a>
                    <?php else: ?><span></span><?php endif; ?>
                    <span class="text-xs text-gray-500 dark:text-gray-400">Halaman <?= $halaman_aktif ?> dari <?= $jumlah_halaman ?></span>
                    <?php if ($halaman_aktif < $jumlah_halaman): ?>
                    <a href="<?= $h($buat_url(['halaman' => (string)($halaman_aktif + 1)])) ?>" class="px-4 py-2 rounded-xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700/80 text-gray-600 dark:text-gray-300 font-semibold hover:bg-primary-50 dark:hover:bg-gray-700/60 transition">Berikutnya<i class="fa-solid fa-chevron-right ml-1.5 text-xs"></i></a>
                    <?php else: ?><span></span><?php endif; ?>
                </nav>
                <?php endif; ?>
            </main>

<div id="toast-fb-admin" class="fixed top-5 right-5 z-[60] bg-gray-900 text-white px-4 py-3 rounded-xl shadow-xl text-xs font-medium transform translate-y-[-150%] transition-transform duration-300 flex items-center gap-2" role="status" aria-live="polite">
    <i id="toast-fb-admin-ikon" class="fa-solid fa-circle-check text-emerald-400"></i>
    <span id="toast-fb-admin-pesan"></span>
</div>

<script>
    // Tandai masukan: baru / dibaca / selesai. Endpoint memeriksa peran super_admin dari database.
    (function () {
        const cfg = <?= json_encode($cfg_admin_fb, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        const toast = document.getElementById('toast-fb-admin');
        const pesan = document.getElementById('toast-fb-admin-pesan');
        const ikon = document.getElementById('toast-fb-admin-ikon');
        let tunda = 0;

        function tampil(teks, sukses) {
            pesan.textContent = teks;
            ikon.className = sukses ? 'fa-solid fa-circle-check text-emerald-400' : 'fa-solid fa-circle-exclamation text-red-400';
            toast.classList.remove('translate-y-[-150%]');
            clearTimeout(tunda);
            tunda = setTimeout(() => toast.classList.add('translate-y-[-150%]'), 3000);
        }

        document.querySelectorAll('[data-ubah-status]').forEach((tombol) => {
            tombol.addEventListener('click', async () => {
                tombol.disabled = true;
                try {
                    const fd = new FormData();
                    fd.append('aksi', 'ubah_status');
                    fd.append('csrf', cfg.csrf);
                    fd.append('id', tombol.dataset.id);
                    fd.append('status', tombol.dataset.ubahStatus);

                    const res = await fetch(cfg.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
                    const data = await res.json();

                    if (data.success) {
                        tampil(data.message || 'Status diperbarui.', true);
                        setTimeout(() => window.location.reload(), 700);
                        return;
                    }
                    tampil(data.message || 'Gagal mengubah status.', false);
                } catch (e) {
                    tampil('Tidak dapat menghubungi server.', false);
                }
                tombol.disabled = false;
            });
        });
    })();
</script>
<?php require_once __DIR__ . '/../../include/halaman-admin/footer.php'; ?>
