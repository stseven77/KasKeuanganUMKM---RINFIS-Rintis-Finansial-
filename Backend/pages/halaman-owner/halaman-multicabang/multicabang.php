<?php
// pages/halaman-owner/halaman-multicabang/multicabang.php
// Daftar & kelola cabang untuk owner utama berpaket Bisnis (5 toko) / Enterprise (10 toko) / Custom (tab "Daftar Cabang").
// Owner melihat semua tokonya, memilih toko yang mau dikelola ("Kelola Toko Ini" -> dashboard toko itu),
// menambah cabang (sampai batas paket), mengubah data toko, dan mengaktifkan / menonaktifkan cabang.
// Perbandingan antar cabang ada di dashboard.php, staf semua cabang di staf.php, feedback semua cabang di feedback.php
// (folder yang sama; tab di header). Tambah / ubah toko diproses process/toko/toko_process.php (TokoController),
// sama dengan modal header owner.
// Kerangka (bilah atas, tab, gerbang akses) ada di include/halaman-owner/header.php + footer.php.
require_once __DIR__ . '/../../../include/halaman-owner/header.php';

$daftar_toko = [];
$galat_data = null;

try {
    $repo_toko = new \App\Repositories\Toko\TokoRepository($pdo);
    $daftar_toko = $repo_toko->milikPerusahaan((int)$perusahaan_id);
    $semua_id = array_map(static fn (array $t): int => (int)$t['id'], $daftar_toko);
    $omzet_toko = $repo_toko->omzetHariIni($semua_id);
    $staf_toko = $repo_toko->jumlahStaf($semua_id);
} catch (\Throwable $e) {
    error_log('multicabang: ' . $e->getMessage());
    $galat_data = 'Data cabang gagal dimuat. Coba muat ulang halaman.';
    $omzet_toko = $staf_toko = [];
}

$rupiah = static fn (float $n): string => 'Rp ' . number_format($n, 0, ',', '.');
$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

// Jam operasional dari database bisa kosong / berformat lain; formulir butuh HH:MM.
$jam_ok = static function ($v, string $bawaan): string {
    $v = trim((string)$v);
    return preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $v) ? substr($v, 0, 5) : $bawaan;
};

$status_label = [
    'aktif'           => ['Aktif', 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400', 'bg-emerald-500'],
    'tutup_sementara' => ['Tutup Sementara', 'bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400', 'bg-amber-500'],
    'maintanence'     => ['Maintenance', 'bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400', 'bg-amber-500'],
    'tidak_aktif'     => ['Tidak Aktif', 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400', 'bg-slate-400'],
];

// Satu baris data per toko (angka sudah digabung) untuk kartu.
$baris = [];

foreach ($daftar_toko as $t) {
    $id = (int)$t['id'];
    $o = $omzet_toko[$id] ?? ['omzet' => 0.0, 'transaksi' => 0];
    $f = $staf_toko[$id] ?? ['karyawan' => 0, 'owner_cabang' => 0];

    $baris[] = $t + [
        'omzet' => $o['omzet'],
        'transaksi' => $o['transaksi'],
        'karyawan' => $f['karyawan'],
        'owner_cabang' => $f['owner_cabang'],
    ];
}

$jumlah_toko = count($baris);
// Tambah cabang hanya OWNER (menyangkut batas toko paket); penjaga pusat melihat dan mengubah data cabang, tanpa tombol tambah (26-11-2026).
$pemilik_akun = ($role_user === 'owner');
$bisa_tambah = $pemilik_akun && $jumlah_toko < $maks_toko && $skema_pesan === null;
$persen_kuota = $maks_toko > 0 ? min(100, (int)round($jumlah_toko / $maks_toko * 100)) : 100;

// Pesan hasil dari toko_process.php (?status=success|error&msg=...).
$flash_status = in_array($_GET['status'] ?? '', ['success', 'error'], true) ? $_GET['status'] : '';
$flash_pesan = $flash_status !== '' ? mb_substr(trim((string)($_GET['msg'] ?? '')), 0, 200) : '';

$aksi_toko = $base_proyek . '/process/toko/toko_process.php';
$kembali = (string)($_SERVER['REQUEST_URI'] ?? '');
?>
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">

        <?php if ($flash_pesan !== ''): ?>
        <div id="flash" class="flex items-start gap-3 p-4 rounded-2xl border text-sm <?= $flash_status === 'success'
            ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-900 text-emerald-700 dark:text-emerald-300'
            : 'bg-red-50 dark:bg-red-950/40 border-red-200 dark:border-red-900 text-red-700 dark:text-red-300' ?>" role="status">
            <i class="fa-solid <?= $flash_status === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?> mt-0.5"></i>
            <span class="flex-1"><?= $h($flash_pesan) ?></span>
            <button type="button" onclick="document.getElementById('flash').remove()" class="text-current opacity-60 hover:opacity-100" aria-label="Tutup"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <?php endif; ?>

        <?php if ($skema_pesan !== null): ?>
        <div class="flex items-start gap-3 p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm" role="alert">
            <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
            <span><?= $h($skema_pesan) ?></span>
        </div>
        <?php endif; ?>

        <?php if ($galat_data !== null): ?>
        <div class="p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm"><?= $h($galat_data) ?></div>
        <?php endif; ?>

        <!-- Sapaan -->
        <div class="bg-gradient-to-r from-indigo-900 to-indigo-800 rounded-3xl p-6 sm:p-8 text-white shadow-xl flex flex-col md:flex-row md:items-center justify-between gap-5">
            <div class="min-w-0">
                <span class="inline-block bg-indigo-700/60 text-indigo-200 text-xs font-bold uppercase tracking-wider px-3.5 py-1.5 rounded-full mb-3 border border-indigo-500/30">
                    <i class="fa-solid fa-layer-group mr-1.5 text-xs"></i> Paket <?= $h($paket_info['label']) ?>
                </span>
                <h2 class="text-xl sm:text-3xl font-extrabold tracking-tight mb-1.5">Halo, <?= $h(explode(' ', trim($user_data['nama']))[0]) ?>. Pilih toko yang mau dikelola.</h2>
                <p class="text-indigo-100 text-xs sm:text-base leading-relaxed">Pilih "Kelola Toko Ini" untuk masuk ke dashboard satu toko. Perbandingan antar cabang, staf, dan feedback semua cabang ada di tab di atas.</p>
            </div>
            <div class="shrink-0 w-full md:w-56">
                <div class="flex items-center justify-between text-xs font-semibold text-indigo-200 mb-1.5">
                    <span>Kuota toko</span>
                    <span><?= (int)$jumlah_toko ?> / <?= (int)$maks_toko ?></span>
                </div>
                <div class="h-2 rounded-full bg-white/15 overflow-hidden"><div class="h-full rounded-full <?= $persen_kuota >= 100 ? 'bg-amber-400' : 'bg-emerald-400' ?>" style="width: <?= $persen_kuota ?>%"></div></div>
            </div>
        </div>

        <!-- Kontrol -->
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 p-5 sm:p-6 rounded-2xl sm:rounded-3xl border border-slate-200 dark:border-slate-800 shadow-sm">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white">Daftar Outlet Aktif &amp; Nonaktif</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Total terdaftar: <span class="font-bold text-indigo-600 dark:text-indigo-400"><?= (int)$jumlah_toko ?></span> dari maksimal <?= (int)$maks_toko ?> toko (paket <?= $h($paket_info['label']) ?>). Cabang yang dinonaktifkan tetap dihitung ke kuota.</p>
            </div>
            <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
            <button type="button" onclick="bukaModalLaporan('xlsx')" class="w-full sm:w-auto text-center px-4 py-3 sm:py-2.5 bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 dark:hover:bg-emerald-950/30 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-xl transition flex items-center justify-center gap-2">
                <i class="fa-solid fa-file-excel text-emerald-500"></i> Unduh Laporan Semua Cabang
            </button>
            <?php if ($bisa_tambah): ?>
            <button type="button" onclick="bukaModal('modal-tambah')" class="w-full sm:w-auto text-center px-4 py-3 sm:py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl shadow-md shadow-indigo-200 dark:shadow-none transition flex items-center justify-center gap-2">
                <i class="fa-solid fa-plus"></i> Tambah Cabang Baru
            </button>
            <?php elseif ($pemilik_akun): ?>
            <button type="button" disabled title="<?= $h($skema_pesan !== null ? 'Jalankan migrasi database dulu.' : 'Batas toko paket ' . $paket_info['label'] . ' (' . $maks_toko . ' toko) sudah tercapai.') ?>" class="w-full sm:w-auto text-center px-4 py-3 sm:py-2.5 bg-slate-200 dark:bg-slate-800 text-slate-400 dark:text-slate-500 text-xs font-bold rounded-xl cursor-not-allowed flex items-center justify-center gap-2">
                <i class="fa-solid fa-lock"></i> <?= $skema_pesan !== null ? 'Tambah Cabang' : 'Batas Toko Tercapai' ?>
            </button>
            <?php endif; ?>
            </div>
        </div>

        <!-- Cari + filter -->
        <div class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3 bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
            <div class="relative flex-1">
                <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-slate-400"><i class="fa-solid fa-magnifying-glass text-sm"></i></span>
                <input type="text" id="input-search" oninput="terapkanFilter()" placeholder="Cari nama cabang atau alamat..." class="w-full pl-11 pr-4 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1 md:pb-0">
                <?php foreach (['semua' => 'Semua', 'pusat' => 'Pusat', 'cabang' => 'Cabang', 'aktif' => 'Aktif', 'arsip' => 'Nonaktif'] as $kode => $label): ?>
                <button type="button" data-filter="<?= $kode ?>" onclick="setFilter('<?= $kode ?>')" class="filter-btn px-3.5 py-2 rounded-xl text-xs font-semibold shrink-0 transition <?= $kode === 'semua' ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200 dark:hover:bg-slate-700' ?>"><?= $label ?></button>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Kartu cabang -->
        <div id="grid-toko" class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6">
            <?php foreach ($baris as $b):
                $st = $status_label[$b['status_operasional']] ?? [ucfirst(str_replace('_', ' ', (string)$b['status_operasional'])), 'bg-slate-100 text-slate-500', 'bg-slate-400'];
                $utama = ($b['tipe'] === 'utama');
                $aktif = ($b['status_operasional'] === 'aktif');
                $buka = $jam_ok($b['jam_buka'], '08:00');
                $tutup = $jam_ok($b['jam_tutup'], '22:00');
                $data_edit = [
                    'id' => (int)$b['id'], 'nama' => $b['nama_toko'], 'telepon' => (string)$b['telepon'], 'alamat' => (string)$b['alamat'],
                    'buka' => $buka, 'tutup' => $tutup, 'status' => $b['status_operasional'],
                ];
            ?>
            <div class="kartu-toko bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm premium-hover p-5 flex flex-col justify-between gap-4"
                 data-tipe="<?= $utama ? 'pusat' : 'cabang' ?>" data-status="<?= $h($b['status_operasional']) ?>"
                 data-cari="<?= $h(mb_strtolower($b['nama_toko'] . ' ' . ($b['alamat'] ?? ''))) ?>">
                <div class="space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center space-x-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl <?= $utama ? 'bg-indigo-100 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' ?> flex items-center justify-center shrink-0">
                                <i class="fa-solid <?= $utama ? 'fa-building-columns' : 'fa-shop' ?>"></i>
                            </div>
                            <div class="min-w-0">
                                <h4 class="font-bold text-slate-900 dark:text-white text-sm sm:text-base leading-snug truncate"><?= $h($b['nama_toko']) ?></h4>
                                <span class="inline-block px-2 py-0.5 mt-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider <?= $utama ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-900' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400' ?>"><?= $utama ? 'Toko Pusat' : 'Cabang' ?></span>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-medium shrink-0 <?= $st[1] ?>"><span class="w-1.5 h-1.5 rounded-full <?= $st[2] ?>"></span><?= $h($st[0]) ?></span>
                    </div>

                    <div class="grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 px-2 py-2.5">
                            <div class="text-[10px] text-slate-400 font-medium">Omzet hari ini</div>
                            <div class="text-xs sm:text-sm font-bold text-slate-900 dark:text-white truncate"><?= $rupiah($b['omzet']) ?></div>
                        </div>
                        <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 px-2 py-2.5">
                            <div class="text-[10px] text-slate-400 font-medium">Transaksi</div>
                            <div class="text-xs sm:text-sm font-bold text-slate-900 dark:text-white"><?= (int)$b['transaksi'] ?></div>
                        </div>
                        <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 px-2 py-2.5">
                            <div class="text-[10px] text-slate-400 font-medium">Staf</div>
                            <div class="text-xs sm:text-sm font-bold text-slate-900 dark:text-white"><?= (int)($b['karyawan'] + $b['owner_cabang']) ?></div>
                        </div>
                    </div>

                    <div class="text-[11px] sm:text-xs space-y-1.5 text-slate-500 dark:text-slate-400 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <div class="flex items-start gap-2"><i class="fa-solid fa-location-dot w-3.5 mt-0.5 text-slate-400"></i><span class="min-w-0 break-words"><?= $h(($b['alamat'] ?? '') !== '' ? $b['alamat'] : 'Alamat belum diisi') ?></span></div>
                        <div class="flex items-center gap-2"><i class="fa-solid fa-clock w-3.5 text-slate-400"></i><span><?= $h($buka . ' - ' . $tutup) ?></span></div>
                        <?php if (($b['telepon'] ?? '') !== ''): ?>
                        <div class="flex items-center gap-2"><i class="fa-solid fa-phone w-3.5 text-slate-400"></i><span><?= $h($b['telepon']) ?></span></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <a href="<?= $h($base_toko . '/dashboard.php?toko_id=' . (int)$b['id']) ?>" class="flex-1 py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-200 dark:shadow-none transition flex items-center justify-center gap-2 active:scale-95">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i> Kelola Toko Ini
                    </a>
                    <button type="button" onclick="bukaEdit(this)" data-toko="<?= $h(json_encode($data_edit, JSON_UNESCAPED_UNICODE)) ?>" class="py-2.5 px-3.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold transition" title="Ubah data toko"><i class="fa-solid fa-pen-to-square"></i></button>
                    <form method="post" action="<?= $h($aksi_toko) ?>" onsubmit="return confirm('<?= $aktif ? 'Nonaktifkan' : 'Aktifkan kembali' ?> cabang ini? Data transaksi tetap tersimpan.');">
                        <input type="hidden" name="action_toko" value="edit_toko">
                        <input type="hidden" name="kembali" value="<?= $h($kembali) ?>">
                        <input type="hidden" name="toko_id" value="<?= (int)$b['id'] ?>">
                        <input type="hidden" name="nama_toko" value="<?= $h($b['nama_toko']) ?>">
                        <input type="hidden" name="telepon" value="<?= $h($b['telepon'] ?? '') ?>">
                        <input type="hidden" name="alamat" value="<?= $h($b['alamat'] ?? '') ?>">
                        <input type="hidden" name="jam_buka" value="<?= $h($buka) ?>">
                        <input type="hidden" name="jam_tutup" value="<?= $h($tutup) ?>">
                        <input type="hidden" name="status_operasional" value="<?= $aktif ? 'tidak_aktif' : 'aktif' ?>">
                        <button type="submit" class="py-2.5 px-3.5 rounded-xl text-xs font-semibold transition <?= $aktif ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-900/50' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/50' ?>" title="<?= $aktif ? 'Nonaktifkan cabang' : 'Aktifkan cabang' ?>"><i class="fa-solid <?= $aktif ? 'fa-box-archive' : 'fa-rotate-left' ?>"></i></button>
                    </form>
                </div>
                <div class="grid grid-cols-1 gap-2 -mt-2">
                    <button type="button" onclick="bukaModalLaporan('xlsx', {mode: 'toko', tokoId: <?= (int)$b['id'] ?>, tokoNama: <?= $h(json_encode($b['nama_toko'], JSON_UNESCAPED_UNICODE)) ?>})" class="py-2 px-3 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold transition flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-download"></i> Laporan
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <p id="kosong-filter" class="hidden text-center text-sm text-slate-400 py-6">Tidak ada cabang yang cocok dengan pencarian / filter.</p>
    </main>

    <!-- Modal Tambah Cabang -->
    <div id="modal-tambah" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="bg-white dark:bg-slate-900 rounded-t-3xl sm:rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-lg max-h-[92vh] overflow-y-auto p-5 sm:p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Cabang Baru</h3>
                <button type="button" onclick="tutupModal('modal-tambah')" class="text-slate-400 hover:text-slate-600 p-1" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="post" action="<?= $h($aksi_toko) ?>" class="space-y-3 text-xs">
                <input type="hidden" name="action_toko" value="tambah_toko">
                <input type="hidden" name="kembali" value="<?= $h($kembali) ?>">
                <input type="hidden" name="tipe" value="cabang">
                <div class="space-y-1">
                    <label class="font-bold text-slate-700 dark:text-slate-300" for="tambah-nama">Nama Cabang</label>
                    <input type="text" id="tambah-nama" name="nama_toko" required maxlength="255" placeholder="Cth: Rinfis Dago" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="font-bold text-slate-700 dark:text-slate-300" for="tambah-telepon">Nomor Telepon</label>
                        <input type="text" id="tambah-telepon" name="telepon" placeholder="08123456789" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div class="space-y-1">
                            <label class="font-bold text-slate-700 dark:text-slate-300" for="tambah-buka">Jam Buka</label>
                            <input type="time" id="tambah-buka" name="jam_buka" value="08:00" class="w-full px-3 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                        <div class="space-y-1">
                            <label class="font-bold text-slate-700 dark:text-slate-300" for="tambah-tutup">Jam Tutup</label>
                            <input type="time" id="tambah-tutup" name="jam_tutup" value="22:00" class="w-full px-3 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>
                </div>
                <div class="space-y-1">
                    <label class="font-bold text-slate-700 dark:text-slate-300" for="tambah-alamat">Alamat Lengkap</label>
                    <textarea id="tambah-alamat" name="alamat" rows="2" placeholder="Jl. Ir. H. Juanda No. 120..." class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
                </div>
                <p class="text-[11px] text-slate-400">Setelah cabang dibuat, tambahkan akun owner cabang / kasirnya di halaman Staf (di dalam dashboard toko).</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="tutupModal('modal-tambah')" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 transition">Batal</button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold shadow-md transition"><i class="fa-solid fa-save mr-1"></i> Simpan Cabang</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Ubah Toko -->
    <div id="modal-edit" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 hidden items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="bg-white dark:bg-slate-900 rounded-t-3xl sm:rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-lg max-h-[92vh] overflow-y-auto p-5 sm:p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Ubah Data Toko</h3>
                <button type="button" onclick="tutupModal('modal-edit')" class="text-slate-400 hover:text-slate-600 p-1" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <form method="post" action="<?= $h($aksi_toko) ?>" class="space-y-3 text-xs">
                <input type="hidden" name="action_toko" value="edit_toko">
                <input type="hidden" name="kembali" value="<?= $h($kembali) ?>">
                <input type="hidden" name="toko_id" id="edit-id">
                <div class="space-y-1">
                    <label class="font-bold text-slate-700 dark:text-slate-300" for="edit-nama">Nama Toko</label>
                    <input type="text" id="edit-nama" name="nama_toko" required maxlength="255" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="font-bold text-slate-700 dark:text-slate-300" for="edit-telepon">Telepon</label>
                        <input type="text" id="edit-telepon" name="telepon" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div class="space-y-1">
                        <label class="font-bold text-slate-700 dark:text-slate-300" for="edit-status">Status Operasional</label>
                        <select id="edit-status" name="status_operasional" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <option value="aktif">Aktif</option>
                            <option value="tutup_sementara">Tutup Sementara</option>
                            <option value="maintanence">Maintenance</option>
                            <option value="tidak_aktif">Tidak Aktif</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="font-bold text-slate-700 dark:text-slate-300" for="edit-buka">Jam Buka</label>
                        <input type="time" id="edit-buka" name="jam_buka" class="w-full px-3 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div class="space-y-1">
                        <label class="font-bold text-slate-700 dark:text-slate-300" for="edit-tutup">Jam Tutup</label>
                        <input type="time" id="edit-tutup" name="jam_tutup" class="w-full px-3 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                </div>
                <div class="space-y-1">
                    <label class="font-bold text-slate-700 dark:text-slate-300" for="edit-alamat">Alamat</label>
                    <textarea id="edit-alamat" name="alamat" rows="2" class="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="tutupModal('modal-edit')" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 transition">Batal</button>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-md transition"><i class="fa-solid fa-check mr-1"></i> Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

<?php
$laporan_mode = 'semua';
$laporan_toko_id = 0;
$laporan_toko_nama = '';
require __DIR__ . '/../../../include/halaman-owner/modal_laporan.php';
?>
    <script>
        function bukaModal(id) { const m = document.getElementById(id); m.classList.remove('hidden'); m.classList.add('flex'); }
        function tutupModal(id) { const m = document.getElementById(id); m.classList.add('hidden'); m.classList.remove('flex'); }

        function bukaEdit(tombol) {
            let d = {};
            try { d = JSON.parse(tombol.dataset.toko || '{}'); } catch (e) { return; }
            document.getElementById('edit-id').value = d.id;
            document.getElementById('edit-nama').value = d.nama || '';
            document.getElementById('edit-telepon').value = d.telepon || '';
            document.getElementById('edit-alamat').value = d.alamat || '';
            document.getElementById('edit-buka').value = d.buka || '08:00';
            document.getElementById('edit-tutup').value = d.tutup || '22:00';
            document.getElementById('edit-status').value = d.status || 'aktif';
            bukaModal('modal-edit');
        }

        // ---- Cari + filter (di sisi browser; jumlah cabang paling banyak 10 untuk paket standar)
        let filterAktif = 'semua';
        function setFilter(kode) {
            filterAktif = kode;
            document.querySelectorAll('.filter-btn').forEach(b => {
                const on = b.dataset.filter === kode;
                b.classList.toggle('bg-indigo-600', on);
                b.classList.toggle('text-white', on);
                b.classList.toggle('bg-slate-100', !on);
                b.classList.toggle('dark:bg-slate-800', !on);
                b.classList.toggle('text-slate-600', !on);
                b.classList.toggle('dark:text-slate-400', !on);
            });
            terapkanFilter();
        }
        function terapkanFilter() {
            const kata = document.getElementById('input-search').value.trim().toLowerCase();
            let tampil = 0;
            document.querySelectorAll('.kartu-toko').forEach(k => {
                const d = k.dataset;
                let cocok = true;
                if (filterAktif === 'pusat') cocok = d.tipe === 'pusat';
                else if (filterAktif === 'cabang') cocok = d.tipe === 'cabang';
                else if (filterAktif === 'aktif') cocok = d.status === 'aktif';
                else if (filterAktif === 'arsip') cocok = d.status === 'tidak_aktif';
                if (cocok && kata) cocok = d.cari.includes(kata);
                k.classList.toggle('hidden', !cocok);
                if (cocok) tampil++;
            });
            document.getElementById('kosong-filter').classList.toggle('hidden', tampil > 0);
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { tutupModal('modal-tambah'); tutupModal('modal-edit'); }
        });

        // Buang ?status=&msg= dari alamat supaya pesan tidak muncul lagi saat halaman dimuat ulang.
        if (window.history.replaceState && /[?&](status|msg)=/.test(window.location.search)) {
            const u = new URL(window.location.href);
            u.searchParams.delete('status'); u.searchParams.delete('msg');
            window.history.replaceState({}, '', u.pathname + (u.search || ''));
        }
    </script>
<?php require_once __DIR__ . '/../../../include/halaman-owner/footer.php'; ?>
