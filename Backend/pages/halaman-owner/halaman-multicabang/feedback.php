<?php
// pages/halaman-owner/halaman-multicabang/feedback.php
//
// Feedback pelanggan SEMUA CABANG: bintang 1-5 + komentar dari seluruh toko milik owner, dengan ringkasan gabungan,
// tabel perbandingan rating per cabang, dan filter cabang / bintang / kata kunci. Hanya MEMBACA.
// Versi satu toko (toko aktif) ada di pages/halaman-owner/halaman-toko/operasional/feedback.php.
//
// Isolasi: daftar toko_id DIAMBIL dari tabel toko milik owner yang login (toko.perusahaan_id = perusahaan owner yang login), dan filter cabang dari
// GET hanya diterima bila id-nya ada di daftar itu; feedback toko lain tidak pernah ikut terbaca.
require_once __DIR__ . '/../../../include/halaman-owner/header.php';

/* ------------------------------------------------------------------ helper tampilan */
function fbm_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/** Lima bintang terisi sampai $n (1-5). */
function fbm_bintang(int $n, string $ukuran = 'text-xs'): string
{
    $html = '<span class="inline-flex items-center gap-0.5 ' . $ukuran . '" role="img" aria-label="' . $n . ' dari 5 bintang">';

    for ($i = 1; $i <= 5; $i++) {
        $html .= '<i class="fa-solid fa-star ' . ($i <= $n ? 'text-amber-400' : 'text-slate-200 dark:text-slate-700') . '"></i>';
    }

    return $html . '</span>';
}

/** Bintang untuk rata-rata, dibulatkan ke setengah terdekat. */
function fbm_bintang_rata(float $rata, string $ukuran = 'text-base'): string
{
    $r = round($rata * 2) / 2;
    $html = '<span class="inline-flex items-center gap-0.5 ' . $ukuran . '" role="img" aria-label="Rata-rata ' . fbm_h(number_format($rata, 1, ',', '.')) . ' dari 5 bintang">';

    for ($i = 1; $i <= 5; $i++) {
        if ($r >= $i) {
            $html .= '<i class="fa-solid fa-star text-amber-400"></i>';
        } elseif ($r >= $i - 0.5) {
            $html .= '<i class="fa-solid fa-star-half-stroke text-amber-400"></i>';
        } else {
            $html .= '<i class="fa-solid fa-star text-slate-200 dark:text-slate-700"></i>';
        }
    }

    return $html . '</span>';
}

/** "9 Nov 2026, 14:05" dari timestamp database. */
function fbm_waktu($ts): string
{
    $t = $ts ? strtotime((string)$ts) : false;

    if ($t === false) {
        return '-';
    }

    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    return (int)date('j', $t) . ' ' . $bulan[(int)date('n', $t) - 1] . ' ' . date('Y, H:i', $t);
}

/** Huruf awal nama (maks. 2) untuk lingkaran avatar. */
function fbm_inisial(string $nama): string
{
    $kata = preg_split('/\s+/', trim($nama), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $ambil = static fn (string $s): string => function_exists('mb_substr') ? mb_substr($s, 0, 1, 'UTF-8') : substr($s, 0, 1);
    $huruf = $ambil($kata[0] ?? 'P');

    if (count($kata) > 1) {
        $huruf .= $ambil((string)end($kata));
    }

    return function_exists('mb_strtoupper') ? mb_strtoupper($huruf, 'UTF-8') : strtoupper($huruf);
}

/* ------------------------------------------------------------------ parameter & data */
$per_halaman = 10;

$q = trim((string)($_GET['q'] ?? ''));
$q = function_exists('mb_substr') ? mb_substr($q, 0, 100, 'UTF-8') : substr($q, 0, 100);

$f_bintang = (int)filter_input(INPUT_GET, 'bintang', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
$hal = max(1, (int)($_GET['hal'] ?? 1));

$galat = '';
$data = null;
$daftar_toko = [];
$per_toko = [];
$f_toko = 0;

try {
    $daftar_toko = (new \App\Repositories\Toko\TokoRepository($pdo))->milikPerusahaan((int)$perusahaan_id);
    $semua_id = array_map(static fn (array $t): int => (int)$t['id'], $daftar_toko);

    // Filter cabang hanya diterima bila milik owner ini.
    $f_toko = (int)($_GET['toko'] ?? 0);
    if (!in_array($f_toko, $semua_id, true)) {
        $f_toko = 0;
    }

    $servis = new \App\Services\Operasional\FeedbackService($pdo);
    $data = $servis->halamanSemuaToko(
        $f_toko > 0 ? [$f_toko] : $semua_id,
        ['q' => $q, 'bintang' => $f_bintang],
        $hal,
        $per_halaman
    );
    $per_toko = $servis->perToko($semua_id);
} catch (Throwable $e) {
    error_log('multicabang/feedback.php: ' . $e->getMessage());
    $galat = 'Feedback belum dapat dimuat. Pastikan tabel feedback_pelanggan_usaha tersedia di database, lalu muat ulang halaman.';
}

$ringkas = $data['ringkasan'] ?? ['total' => 0, 'rata' => 0.0, 'per_bintang' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0], 'dengan_komentar' => 0];
$baris = $data['baris'] ?? [];
$total_cocok = (int)($data['total'] ?? 0);
$hal = (int)($data['halaman'] ?? 1);
$jumlah_halaman = (int)($data['jumlah_halaman'] ?? 1);
$ada_filter = $q !== '' || $f_bintang > 0 || $f_toko > 0;

$nama_toko_pilihan = '';
foreach ($daftar_toko as $t) {
    if ((int)$t['id'] === $f_toko) $nama_toko_pilihan = $t['nama_toko'];
}

/** Alamat halaman ini dengan filter sekarang, sebagian diganti $ubah (nilai kosong / 0 dibuang). */
$fbm_url = static function (array $ubah) use ($q, $f_bintang, $f_toko, $hal): string {
    $param = array_merge(['q' => $q, 'bintang' => $f_bintang, 'toko' => $f_toko, 'hal' => $hal], $ubah);
    $param = array_filter($param, static fn ($v) => $v !== '' && $v !== 0 && $v !== null);

    if (isset($param['hal']) && (int)$param['hal'] <= 1) {
        unset($param['hal']);
    }

    return '?' . http_build_query($param);
};
?>
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">

        <?php if ($skema_pesan !== null): ?>
            <div class="flex items-start gap-3 p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm" role="alert">
                <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
                <span><?= fbm_h($skema_pesan) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($galat !== ''): ?>
            <div class="p-4 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 text-xs flex items-start gap-2">
                <i class="fa-solid fa-circle-exclamation text-base shrink-0 mt-0.5"></i>
                <span><?= fbm_h($galat) ?></span>
            </div>
        <?php endif; ?>

        <div>
            <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Feedback Semua Cabang</h2>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Penilaian pelanggan dari seluruh cabang Anda. Gunakan filter cabang untuk fokus ke satu toko.</p>
        </div>

        <!-- Cakupan yang sedang ditampilkan -->
        <div class="p-4 rounded-xl border border-indigo-100 dark:border-indigo-900/50 bg-indigo-50/60 dark:bg-indigo-950/30 text-indigo-800 dark:text-indigo-200 text-xs flex items-center gap-2">
            <i class="fa-solid fa-store shrink-0"></i>
            <span class="min-w-0">
                <?php if ($f_toko > 0): ?>
                    Menampilkan feedback cabang <b class="font-bold"><?= fbm_h($nama_toko_pilihan) ?></b>.
                    <a href="<?= fbm_h($fbm_url(['toko' => 0, 'hal' => 1])) ?>" class="font-bold underline underline-offset-2 hover:no-underline">Tampilkan semua cabang</a>
                <?php else: ?>
                    Menampilkan feedback <b class="font-bold">semua cabang</b> (<?= count($daftar_toko) ?> toko).
                <?php endif; ?>
            </span>
        </div>

        <!-- Ringkasan: rata-rata + sebaran bintang -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">

            <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <span class="text-xs text-slate-400 font-medium block">Rating Rata-rata</span>
                        <div class="mt-1 flex items-end gap-1.5">
                            <?php if ($ringkas['total'] > 0): ?>
                                <h3 class="text-3xl font-extrabold text-slate-900 dark:text-white leading-none"><?= fbm_h(number_format($ringkas['rata'], 1, ',', '.')) ?></h3>
                                <span class="text-sm font-semibold text-slate-400 pb-0.5">/ 5</span>
                            <?php else: ?>
                                <h3 class="text-3xl font-extrabold text-slate-300 dark:text-slate-700 leading-none">-</h3>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="w-12 h-12 rounded-xl bg-amber-50 dark:bg-amber-950/40 text-amber-500 flex items-center justify-center text-lg border border-amber-100 dark:border-amber-900/50 shrink-0">
                        <i class="fa-solid fa-star"></i>
                    </div>
                </div>

                <div class="mt-3"><?= fbm_bintang_rata((float)$ringkas['rata']) ?></div>

                <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 grid grid-cols-2 gap-3 text-xs">
                    <div>
                        <span class="text-slate-400 block">Total Feedback</span>
                        <b class="text-slate-900 dark:text-white text-sm"><?= (int)$ringkas['total'] ?></b>
                    </div>
                    <div>
                        <span class="text-slate-400 block">Dengan Komentar</span>
                        <b class="text-slate-900 dark:text-white text-sm"><?= (int)$ringkas['dengan_komentar'] ?></b>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-2 bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                <div class="flex items-center justify-between gap-3 mb-3">
                    <div>
                        <span class="text-xs text-slate-400 font-medium block">Sebaran Bintang</span>
                        <span class="text-[11px] text-slate-400">Ketuk satu baris untuk menyaring daftar di bawah.</span>
                    </div>
                    <?php if ($f_bintang > 0): ?>
                        <a href="<?= fbm_h($fbm_url(['bintang' => 0, 'hal' => 1])) ?>" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline shrink-0">Hapus filter</a>
                    <?php endif; ?>
                </div>

                <div class="space-y-1.5">
                    <?php for ($b = 5; $b >= 1; $b--):
                        $n = (int)($ringkas['per_bintang'][$b] ?? 0);
                        $persen = $ringkas['total'] > 0 ? (int)round($n / $ringkas['total'] * 100) : 0;
                        $aktif = $f_bintang === $b;
                    ?>
                        <a href="<?= fbm_h($fbm_url(['bintang' => $aktif ? 0 : $b, 'hal' => 1])) ?>"
                           class="flex items-center gap-3 px-2 py-1.5 rounded-lg text-xs transition <?= $aktif ? 'bg-amber-50 dark:bg-amber-950/30 ring-1 ring-amber-300 dark:ring-amber-800' : 'hover:bg-slate-50 dark:hover:bg-slate-800/60' ?>"
                           aria-label="<?= $b ?> bintang: <?= $n ?> feedback">
                            <span class="w-9 shrink-0 font-bold text-slate-600 dark:text-slate-300 flex items-center gap-1">
                                <?= $b ?> <i class="fa-solid fa-star text-amber-400 text-[10px]"></i>
                            </span>
                            <span class="flex-1 h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                <span class="block h-full rounded-full bg-amber-400" style="width: <?= $persen ?>%"></span>
                            </span>
                            <span class="w-16 shrink-0 text-right text-slate-500 dark:text-slate-400 tabular-nums"><?= $n ?> <span class="text-slate-300 dark:text-slate-600">(<?= $persen ?>%)</span></span>
                        </a>
                    <?php endfor; ?>
                </div>
            </div>
        </div>

        <!-- Rating per cabang -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white flex items-center gap-2"><i class="fa-solid fa-ranking-star text-indigo-600"></i> Rating per Cabang</h3>
                <p class="text-[11px] text-slate-400 mt-0.5">Ketuk nama cabang untuk menyaring daftar feedback di bawah. Penilaian rendah = 1-2 bintang.</p>
            </div>
            <div class="overflow-x-auto no-scrollbar">
                <table class="w-full text-left border-collapse min-w-[520px]">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-800/50 text-[11px] uppercase tracking-wider text-slate-400 font-bold">
                            <th class="py-3 px-5">Cabang</th>
                            <th class="py-3 px-5">Rata-rata</th>
                            <th class="py-3 px-5">Feedback</th>
                            <th class="py-3 px-5">Penilaian rendah</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-xs sm:text-sm">
                        <?php if (!$daftar_toko): ?>
                            <tr><td colspan="4" class="py-8 px-5 text-center text-slate-400">Belum ada cabang.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($daftar_toko as $t):
                            $r = $per_toko[(int)$t['id']] ?? null;
                            $dipilih = ((int)$t['id'] === $f_toko);
                        ?>
                            <tr class="<?= $dipilih ? 'bg-amber-50/50 dark:bg-amber-950/20' : 'hover:bg-slate-50/60 dark:hover:bg-slate-800/40' ?> transition">
                                <td class="py-3 px-5">
                                    <a href="<?= fbm_h($fbm_url(['toko' => $dipilih ? 0 : (int)$t['id'], 'hal' => 1])) ?>" class="font-semibold text-slate-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400"><?= fbm_h($t['nama_toko']) ?></a>
                                    <div class="text-[11px] text-slate-400"><?= $t['tipe'] === 'utama' ? 'Toko Pusat' : 'Cabang' ?></div>
                                </td>
                                <td class="py-3 px-5 whitespace-nowrap">
                                    <?php if ($r): ?>
                                        <span class="font-bold text-slate-900 dark:text-white"><?= fbm_h(number_format($r['rata'], 1, ',', '.')) ?></span>
                                        <?= fbm_bintang_rata($r['rata'], 'text-[10px] ml-1') ?>
                                    <?php else: ?><span class="text-slate-400">-</span><?php endif; ?>
                                </td>
                                <td class="py-3 px-5 text-slate-600 dark:text-slate-300"><?= $r ? (int)$r['total'] : 0 ?></td>
                                <td class="py-3 px-5 <?= ($r && $r['rendah'] > 0) ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-400' ?>"><?= $r ? (int)$r['rendah'] : 0 ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Daftar feedback -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">

            <!-- Cari & filter -->
            <form method="get" action="" class="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-1 min-w-0">
                    <div class="relative flex-1 sm:max-w-xs">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <i class="fa-solid fa-magnifying-glass text-xs"></i>
                        </span>
                        <input type="search" name="q" value="<?= fbm_h($q) ?>" maxlength="100" autocomplete="off" placeholder="Cari nama, komentar, atau invoice..." class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl pl-9 pr-3 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <select name="toko" onchange="this.form.submit()" aria-label="Filter cabang" class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="0">Semua Cabang</option>
                        <?php foreach ($daftar_toko as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= $f_toko === (int)$t['id'] ? 'selected' : '' ?>><?= fbm_h($t['nama_toko']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="bintang" onchange="this.form.submit()" aria-label="Filter bintang" class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="0">Semua Bintang</option>
                        <?php for ($b = 5; $b >= 1; $b--): ?>
                            <option value="<?= $b ?>" <?= $f_bintang === $b ? 'selected' : '' ?>><?= $b ?> Bintang</option>
                        <?php endfor; ?>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs shadow-sm transition shrink-0">Cari</button>
                </div>
                <div class="flex items-center justify-between lg:justify-end gap-3 text-[11px] text-slate-400">
                    <span><?= $total_cocok ?> feedback<?= $ada_filter ? ' cocok' : '' ?></span>
                    <?php if ($ada_filter): ?>
                        <a href="?" class="font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Reset</a>
                    <?php endif; ?>
                </div>
            </form>

            <?php if (!$baris): ?>
                <div class="py-16 px-6 text-center">
                    <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center text-xl">
                        <i class="fa-regular fa-comment-dots"></i>
                    </div>
                    <?php if ($ada_filter): ?>
                        <div class="mt-4 text-sm font-bold text-slate-700 dark:text-slate-200">Tidak ada feedback yang cocok</div>
                        <div class="text-xs text-slate-400 mt-1">Coba kata kunci, cabang, atau jumlah bintang yang lain.</div>
                        <a href="?" class="inline-block mt-4 px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800">Reset pencarian</a>
                    <?php else: ?>
                        <div class="mt-4 text-sm font-bold text-slate-700 dark:text-slate-200">Belum ada feedback</div>
                        <div class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">Penilaian muncul di sini setelah pelanggan menilai pesanannya di halaman pesan (QR Order) atau setelah kasir mencatatnya saat pembayaran.</div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    <?php foreach ($baris as $r):
                        $b = (int)$r['bintang'];
                        $warna_bintang = $b >= 4
                            ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border-emerald-100 dark:border-emerald-900/50'
                            : ($b === 3
                                ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 border-amber-100 dark:border-amber-900/50'
                                : 'bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 border-rose-100 dark:border-rose-900/50');
                        $komentar = trim((string)($r['komentar'] ?? ''));
                        $sumber = (string)($r['sumber_pesanan'] ?? '');
                    ?>
                        <li class="p-4 sm:p-5 flex gap-3 sm:gap-4">
                            <div class="w-10 h-10 rounded-full bg-indigo-100 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-xs border border-indigo-200 dark:border-indigo-800 shrink-0">
                                <?= fbm_h(fbm_inisial((string)$r['nama_pelanggan'])) ?>
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 min-w-0">
                                        <span class="text-sm font-bold text-slate-900 dark:text-white truncate max-w-[200px] sm:max-w-xs"><?= fbm_h($r['nama_pelanggan']) ?></span>
                                        <?= fbm_bintang($b) ?>
                                        <span class="px-1.5 py-0.5 rounded-md border text-[10px] font-bold <?= $warna_bintang ?>"><?= $b ?>/5</span>
                                    </div>
                                    <time class="text-[11px] text-slate-400 shrink-0"><?= fbm_h(fbm_waktu($r['dibuat_pada'] ?? null)) ?></time>
                                </div>

                                <?php if ($komentar !== ''): ?>
                                    <p class="mt-1.5 text-xs sm:text-[13px] leading-relaxed text-slate-600 dark:text-slate-300 whitespace-pre-line break-words"><?= fbm_h($komentar) ?></p>
                                <?php else: ?>
                                    <p class="mt-1.5 text-xs italic text-slate-400">Pelanggan tidak menulis komentar.</p>
                                <?php endif; ?>

                                <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[10px] font-semibold">
                                    <span class="px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400"><i class="fa-solid fa-store mr-1"></i><?= fbm_h($r['nama_toko']) ?></span>
                                    <?php if (!empty($r['nomor_antrian'])): ?>
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400">Antrean #<?= (int)$r['nomor_antrian'] ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($r['nomor_invoice'])): ?>
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 font-mono"><?= fbm_h($r['nomor_invoice']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($sumber === 'qr_order'): ?>
                                        <span class="px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400"><i class="fa-solid fa-qrcode mr-1"></i>QR Order</span>
                                    <?php elseif ($sumber === 'kasir'): ?>
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400"><i class="fa-solid fa-cash-register mr-1"></i>Kasir</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($jumlah_halaman > 1): ?>
                    <!-- Halaman -->
                    <nav class="p-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3" aria-label="Halaman feedback">
                        <div class="text-[11px] text-slate-400">
                            Menampilkan <?= ($hal - 1) * $per_halaman + 1 ?>&ndash;<?= ($hal - 1) * $per_halaman + count($baris) ?> dari <?= $total_cocok ?>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <?php if ($hal > 1): ?>
                                <a href="<?= fbm_h($fbm_url(['hal' => $hal - 1])) ?>" class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 flex items-center justify-center hover:bg-slate-50 dark:hover:bg-slate-800 transition" aria-label="Halaman sebelumnya"><i class="fa-solid fa-chevron-left text-xs"></i></a>
                            <?php else: ?>
                                <span class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 flex items-center justify-center opacity-40" aria-hidden="true"><i class="fa-solid fa-chevron-left text-xs"></i></span>
                            <?php endif; ?>

                            <span class="px-3 text-xs font-bold text-slate-600 dark:text-slate-300"><?= $hal ?> / <?= $jumlah_halaman ?></span>

                            <?php if ($hal < $jumlah_halaman): ?>
                                <a href="<?= fbm_h($fbm_url(['hal' => $hal + 1])) ?>" class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 flex items-center justify-center hover:bg-slate-50 dark:hover:bg-slate-800 transition" aria-label="Halaman berikutnya"><i class="fa-solid fa-chevron-right text-xs"></i></a>
                            <?php else: ?>
                                <span class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 flex items-center justify-center opacity-40" aria-hidden="true"><i class="fa-solid fa-chevron-right text-xs"></i></span>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>

    </main>
<?php require_once __DIR__ . '/../../../include/halaman-owner/footer.php'; ?>
