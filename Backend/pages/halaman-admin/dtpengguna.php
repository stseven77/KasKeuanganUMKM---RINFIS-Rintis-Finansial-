<?php
// pages/halaman-admin/dtpengguna.php
// Data Pengguna: daftar semua akun. Yang bisa diubah admin HANYA paket owner (dan, untuk paket Custom,
// jumlah toko + daftar halaman yang boleh dibuka). Nama, email, kata sandi, dan peran tidak bisa diubah
// di sini. Setiap perubahan meminta PIN admin; prosesnya di process/admin/admin_process.php.
$halaman_admin = 'dtpengguna.php';
$judul_admin = 'Data Pengguna';

require_once __DIR__ . '/../../include/halaman-admin/header.php';

use App\Services\Akses\PaketService;

$q = trim((string)($_GET['q'] ?? ''));
$filter_peran = trim((string)($_GET['peran'] ?? ''));
$filter_paket = trim((string)($_GET['paket'] ?? ''));
$halaman = max(1, (int)($_GET['hal'] ?? 1));
$per_halaman = 15;

$peran_sah = ['super_admin' => 'Super Admin', 'owner' => 'Owner Utama', 'penjaga_pusat' => 'Penjaga Pusat', 'owner_cabang' => 'Owner Cabang', 'karyawan' => 'Karyawan'];
if (!isset($peran_sah[$filter_peran])) $filter_peran = '';
if (!PaketService::sah($filter_paket)) $filter_paket = '';
$q = mb_substr($q, 0, 100);

$hasil = ['baris' => [], 'total' => 0];
$katalog = [];
$halaman_per_user = [];
$statistik = ['per_role' => [], 'pengguna_total' => 0];
$galat = null;
$ada_periode = true; // periode_paket kini selalu ada (milik perusahaan)

if ($skema_pesan === null) {
    try {
        $repo_admin = new \App\Repositories\Admin\AdminRepository($pdo);
        $repo_akses = new \App\Repositories\Akses\AksesRepository($pdo);

        $hasil = $repo_admin->daftarPengguna($q, $filter_peran, $filter_paket, $halaman, $per_halaman);
        $statistik = $repo_admin->statistik();
        $katalog = $repo_akses->katalogAktif();

        $id_custom = [];
        foreach ($hasil['baris'] as $r) {
            if ($r['role'] === 'owner' && PaketService::normalisasi($r['paket']) === 'custom') $id_custom[] = (int)$r['id'];
        }
        $halaman_per_user = $repo_akses->idHalamanBanyakUser($id_custom);
    } catch (\Throwable $e) {
        error_log('dtpengguna: ' . $e->getMessage());
        $galat = 'Data pengguna gagal dimuat. Coba muat ulang halaman.';
    }
}

$total_halaman = max(1, (int)ceil($hasil['total'] / $per_halaman));
if ($halaman > $total_halaman) $halaman = $total_halaman;

$katalog_per_kategori = [];
foreach ($katalog as $h) $katalog_per_kategori[$h['kategori']][] = $h;

$badge_peran = [
    'super_admin'  => 'bg-primary-50 dark:bg-primary-950/40 text-primary-600 dark:text-primary-300',
    'owner'        => 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300',
    'penjaga_pusat' => 'bg-violet-50 dark:bg-violet-950/40 text-violet-700 dark:text-violet-300',
    'owner_cabang' => 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300',
    'karyawan'     => 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300',
];
$badge_paket = [
    'free' => 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300',
    'starter' => 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300',
    'premium' => 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300',
    'bisnis' => 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300',
    'enterprise' => 'bg-primary-50 dark:bg-primary-950/40 text-primary-600 dark:text-primary-300',
    'custom' => 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300',
];

/** Alamat halaman ini dengan filter yang sama, hanya nomor halaman yang diganti. */
$url_hal = static function (int $h) use ($q, $filter_peran, $filter_paket): string {
    return '?' . http_build_query(array_filter(['q' => $q, 'peran' => $filter_peran, 'paket' => $filter_paket, 'hal' => $h > 1 ? $h : null]));
};

// Ringkasan paket untuk petunjuk di modal.
$info_paket = [];
foreach (PaketService::pilihan() as $nama => $label) {
    $info_paket[$nama] = [
        'label' => $label,
        'harga' => PaketService::harga($nama),
        'toko' => $nama === 'custom' ? null : PaketService::maksToko($nama),
        'trx' => PaketService::batasTransaksiHarian($nama),
        'qr' => PaketService::punyaFitur($nama, PaketService::FITUR_QR_ORDER),
        'staf' => PaketService::punyaFitur($nama, PaketService::FITUR_MULTI_KASIR),
        'gabungan' => PaketService::punyaFitur($nama, PaketService::FITUR_DASHBOARD_GABUNGAN),
    ];
}
?>
            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50 dark:bg-gray-900 p-4 sm:p-8">
                <div class="mb-6 sm:mb-8">
                    <h2 class="text-2xl font-bold text-gray-800 dark:text-white tracking-tight">Data Pengguna Terdaftar</h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Lihat semua akun dan ubah paket serta periode langganan owner. Nama, email, kata sandi, dan peran tidak bisa diubah dari sini.</p>
                </div>

                <?php if ($galat !== null): ?>
                <div class="mb-6 p-4 rounded-xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm"><?= htmlspecialchars($galat) ?></div>
                <?php endif; ?>

                <!-- Ringkasan -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-6 mb-6 sm:mb-8">
                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 flex items-center gap-4">
                        <div class="p-3 bg-primary-50 dark:bg-gray-700/60 text-primary-600 dark:text-primary-400 rounded-xl"><i class="fa-solid fa-users text-xl"></i></div>
                        <div>
                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Total Pengguna</span>
                            <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= (int)$statistik['pengguna_total'] ?> Orang</h3>
                        </div>
                    </div>
                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 flex items-center gap-4">
                        <div class="p-3 bg-green-50 dark:bg-gray-700/60 text-green-600 dark:text-green-400 rounded-xl"><i class="fa-solid fa-user-shield text-xl"></i></div>
                        <div>
                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Administrator</span>
                            <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= (int)($statistik['per_role']['super_admin'] ?? 0) ?> Orang</h3>
                        </div>
                    </div>
                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 flex items-center gap-4">
                        <div class="p-3 bg-amber-50 dark:bg-gray-700/60 text-amber-600 dark:text-amber-400 rounded-xl"><i class="fa-solid fa-user-tie text-xl"></i></div>
                        <div>
                            <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Owner / Staf</span>
                            <h3 class="text-2xl font-bold text-gray-800 dark:text-white mt-1"><?= (int)($statistik['per_role']['owner'] ?? 0) ?> / <?= (int)(($statistik['per_role']['owner_cabang'] ?? 0) + ($statistik['per_role']['karyawan'] ?? 0)) ?></h3>
                        </div>
                    </div>
                </div>

                <!-- Tabel -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700/80 overflow-hidden">
                    <form method="get" class="p-4 sm:p-6 border-b border-gray-100 dark:border-gray-700/80 flex flex-col lg:flex-row lg:items-center gap-3">
                        <h3 class="font-bold text-gray-800 dark:text-white text-base lg:mr-auto">Daftar Akun Sistem</h3>
                        <div class="relative w-full lg:w-72">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-gray-400"><i class="fa-solid fa-search text-xs"></i></span>
                            <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" maxlength="100" placeholder="Cari nama atau email..." class="w-full pl-10 pr-4 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200">
                        </div>
                        <select name="peran" class="px-3 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl text-gray-700 dark:text-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Semua peran</option>
                            <?php foreach ($peran_sah as $k => $v): ?>
                            <option value="<?= $k ?>" <?= $filter_peran === $k ? 'selected' : '' ?>><?= $v ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="paket" class="px-3 py-2 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl text-gray-700 dark:text-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <option value="">Semua paket owner</option>
                            <?php foreach (PaketService::pilihan() as $k => $v): ?>
                            <option value="<?= $k ?>" <?= $filter_paket === $k ? 'selected' : '' ?>><?= htmlspecialchars($v) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-sm font-semibold transition">Terapkan</button>
                        <?php if ($q !== '' || $filter_peran !== '' || $filter_paket !== ''): ?>
                        <a href="?" class="text-sm font-semibold text-primary-600 dark:text-primary-400 hover:underline text-center">Reset</a>
                        <?php endif; ?>
                    </form>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse min-w-[760px]">
                            <thead>
                                <tr class="bg-gray-50/70 dark:bg-gray-700/40 text-gray-500 dark:text-gray-400 text-xs uppercase tracking-wider font-semibold">
                                    <th class="py-4 px-6">No</th>
                                    <th class="py-4 px-6">Nama Lengkap</th>
                                    <th class="py-4 px-6">Email</th>
                                    <th class="py-4 px-6">Peran</th>
                                    <th class="py-4 px-6">Paket</th>
                                    <th class="py-4 px-6">Status</th>
                                    <th class="py-4 px-6 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 text-sm">
                                <?php if (!$hasil['baris']): ?>
                                <tr><td colspan="7" class="py-10 px-6 text-center text-gray-400"><?= $skema_pesan !== null ? 'Jalankan migrasi database dulu (lihat peringatan di atas).' : 'Tidak ada pengguna yang cocok.' ?></td></tr>
                                <?php endif; ?>
                                <?php foreach ($hasil['baris'] as $i => $r):
                                    $adalah_owner = ($r['role'] === 'owner');
                                    $paket_r = PaketService::normalisasi($r['paket']);
                                    $diri_sendiri = ((int)$r['id'] === (int)$user_data['id']);
                                    $nonaktif = ($r['status_akun'] === 'nonaktif');
                                    $id_halaman_r = $halaman_per_user[(int)$r['id']] ?? [];
                                ?>
                                <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30 transition-colors">
                                    <td class="py-4 px-6 font-medium text-gray-500"><?= ($halaman - 1) * $per_halaman + $i + 1 ?></td>
                                    <td class="py-4 px-6">
                                        <div class="font-semibold text-gray-800 dark:text-gray-200"><?= htmlspecialchars($r['nama']) ?><?= $diri_sendiri ? ' <span class="text-xs font-normal text-gray-400">(Anda)</span>' : '' ?></div>
                                        <div class="text-xs text-gray-400">
                                            <?php if ($adalah_owner): ?>
                                                <?= (int)$r['jumlah_toko'] ?> toko
                                            <?php elseif ($r['toko_tugas']): ?>
                                                Toko: <?= htmlspecialchars($r['toko_tugas']) ?>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6 text-gray-600 dark:text-gray-300 break-all"><?= htmlspecialchars($r['email']) ?></td>
                                    <td class="py-4 px-6"><span class="px-3 py-1 text-xs font-semibold rounded-full <?= $badge_peran[$r['role']] ?? $badge_peran['karyawan'] ?>"><?= htmlspecialchars($peran_sah[$r['role']] ?? $r['role']) ?></span></td>
                                    <td class="py-4 px-6">
                                        <?php if ($adalah_owner): ?>
                                        <span class="px-3 py-1 text-xs font-semibold rounded-full <?= $badge_paket[$paket_r] ?>"><?= htmlspecialchars(PaketService::label($paket_r)) ?></span>
                                        <?php if ($ada_periode && PaketService::ditagih($paket_r)): ?><div class="text-[11px] text-gray-400 mt-1"><?= htmlspecialchars(PaketService::labelPeriode($r['periode_paket'] ?? null)) ?></div><?php endif; ?>
                                        <?php if ($paket_r === 'custom'): ?><div class="text-[11px] text-gray-400 mt-1">maks. <?= PaketService::maksToko('custom', $r['batas_toko'] !== null ? (int)$r['batas_toko'] : null) ?> toko · <?= count($id_halaman_r) ?> halaman</div><?php endif; ?>
                                        <?php else: ?>
                                        <span class="text-gray-400">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span class="px-3 py-1 text-xs font-semibold rounded-full <?= $nonaktif ? 'bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-300' : 'bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300' ?>"><?= $nonaktif ? 'Nonaktif' : 'Aktif' ?></span>
                                    </td>
                                    <td class="py-4 px-6 text-center">
                                        <?php if ($adalah_owner && !$diri_sendiri): ?>
                                        <button type="button" onclick="bukaUbahPaket(this)"
                                            data-id="<?= (int)$r['id'] ?>"
                                            data-nama="<?= htmlspecialchars($r['nama'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-email="<?= htmlspecialchars($r['email'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-paket="<?= $paket_r ?>"
                                            data-periode="<?= htmlspecialchars(PaketService::normalisasiPeriode($r['periode_paket'] ?? null), ENT_QUOTES, 'UTF-8') ?>"
                                            data-batas="<?= $r['batas_toko'] !== null ? (int)$r['batas_toko'] : 1 ?>"
                                            data-toko="<?= (int)$r['jumlah_toko'] ?>"
                                            data-halaman="<?= htmlspecialchars(json_encode($id_halaman_r), ENT_QUOTES, 'UTF-8') ?>"
                                            class="px-3 py-1.5 bg-primary-50 dark:bg-gray-700 text-primary-600 dark:text-primary-400 hover:bg-primary-100 rounded-lg text-xs font-semibold transition-colors" title="Ubah paket">
                                            <i class="fa-solid fa-pen-to-square mr-1"></i> Ubah Paket
                                        </button>
                                        <?php else: ?>
                                        <span class="text-gray-300 dark:text-gray-600">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($hasil['total'] > 0): ?>
                    <div class="px-4 sm:px-6 py-4 border-t border-gray-100 dark:border-gray-700/80 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-gray-500 dark:text-gray-400">
                        <span>Menampilkan <?= count($hasil['baris']) ?> dari <?= (int)$hasil['total'] ?> pengguna</span>
                        <?php if ($total_halaman > 1): ?>
                        <div class="flex items-center gap-2">
                            <?php if ($halaman > 1): ?><a href="<?= htmlspecialchars($url_hal($halaman - 1), ENT_QUOTES, 'UTF-8') ?>" class="px-3 py-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 font-semibold hover:bg-gray-200 dark:hover:bg-gray-600 transition">&laquo; Sebelumnya</a><?php endif; ?>
                            <span class="font-semibold">Halaman <?= $halaman ?> / <?= $total_halaman ?></span>
                            <?php if ($halaman < $total_halaman): ?><a href="<?= htmlspecialchars($url_hal($halaman + 1), ENT_QUOTES, 'UTF-8') ?>" class="px-3 py-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 font-semibold hover:bg-gray-200 dark:hover:bg-gray-600 transition">Berikutnya &raquo;</a><?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </main>

    <!-- Modal Ubah Paket -->
    <div id="modal-ubah-paket" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-lg overflow-hidden border border-gray-100 dark:border-gray-700 max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between px-6 pt-6 pb-2">
                <h3 class="text-lg font-bold text-gray-800 dark:text-white">Ubah Paket</h3>
                <button type="button" onclick="tutupUbahPaket()" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 transition-colors" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>

            <div class="p-6 space-y-4 overflow-y-auto flex-1">
                <input type="hidden" id="ubah-id">
                <!-- Identitas: hanya baca -->
                <div class="rounded-xl bg-gray-50 dark:bg-gray-900/60 border border-gray-200 dark:border-gray-700/80 px-4 py-3">
                    <div id="ubah-nama" class="font-semibold text-gray-800 dark:text-gray-100 text-sm"></div>
                    <div id="ubah-email" class="text-xs text-gray-500 dark:text-gray-400 break-all"></div>
                    <div class="text-[11px] text-gray-400 mt-1">Nama, email, kata sandi, dan peran tidak dapat diubah dari sini.</div>
                </div>

                <div>
                    <label for="ubah-paket" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">Paket</label>
                    <select id="ubah-paket" onchange="segarkanBlokPaket()" class="w-full px-4 py-2.5 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200">
                        <?php foreach (PaketService::pilihan() as $k => $v): ?>
                        <option value="<?= $k ?>"><?= htmlspecialchars($v) ?><?= $k === 'custom' ? ' (nego harga)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p id="ubah-info" class="text-[11px] text-gray-400 mt-1.5"></p>
                </div>

                <?php if ($ada_periode): ?>
                <!-- Periode langganan (perusahaan.periode_paket). Bawaan: per bulan. Mengatur nominal & frekuensi tagihan paket di Tagihan Admin. -->
                <div id="blok-periode">
                    <label for="ubah-periode" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">Periode langganan</label>
                    <select id="ubah-periode" onchange="segarkanBlokPaket()" class="w-full px-4 py-2.5 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200">
                        <?php foreach (PaketService::pilihanPeriode() as $k => $v): ?>
                        <option value="<?= $k ?>"><?= htmlspecialchars($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p id="ubah-info-periode" class="text-[11px] text-gray-400 mt-1.5"></p>
                </div>
                <?php endif; ?>

                <!-- Khusus paket Custom -->
                <div id="blok-custom" class="hidden space-y-4">
                    <div>
                        <label for="ubah-batas" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">Batas jumlah toko</label>
                        <input type="number" id="ubah-batas" min="1" max="<?= \App\Services\Admin\AdminService::BATAS_TOKO_CUSTOM_MAKS ?>" value="1" class="w-full px-4 py-2.5 text-sm bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200">
                        <p class="text-[11px] text-gray-400 mt-1">Lebih dari 1 + halaman "Multi Cabang" dicentang = owner masuk lewat dashboard multi cabang.</p>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">Halaman yang boleh dibuka</span>
                            <span class="text-[11px] space-x-2">
                                <button type="button" onclick="centangSemua(true)" class="font-semibold text-primary-600 dark:text-primary-400 hover:underline">Semua</button>
                                <button type="button" onclick="centangSemua(false)" class="font-semibold text-gray-500 hover:underline">Kosongkan</button>
                            </span>
                        </div>
                        <div class="space-y-3 bg-gray-50 dark:bg-gray-900/60 p-4 rounded-xl border border-gray-200 dark:border-gray-700/80 max-h-60 overflow-y-auto">
                            <?php if (!$katalog_per_kategori): ?>
                            <p class="text-xs text-gray-400">Katalog halaman kosong. Jalankan migrasi database.</p>
                            <?php endif; ?>
                            <?php foreach ($katalog_per_kategori as $kategori => $daftar): ?>
                            <div>
                                <div class="text-[11px] font-bold text-gray-400 dark:text-gray-500 mb-1.5"><?= htmlspecialchars($kategori) ?></div>
                                <div class="space-y-2">
                                    <?php foreach ($daftar as $h): ?>
                                    <label class="flex items-center space-x-3 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">
                                        <input type="checkbox" class="cek-halaman w-4 h-4 text-primary-600 rounded border-gray-300 focus:ring-primary-500" value="<?= (int)$h['id'] ?>">
                                        <span><?= htmlspecialchars($h['nama_fitur']) ?> <span class="text-[11px] text-gray-400"><?= htmlspecialchars($h['path_berkas']) ?></span></span>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="text-[11px] text-gray-400 mt-1">Halaman yang tidak dicentang tidak muncul di menu dan tidak bisa dibuka (dikembalikan ke halaman utama). Staf owner ini hanya mendapat halaman yang dicentang di sini.</p>
                    </div>
                </div>

                <div>
                    <label for="ubah-pin" class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">PIN admin</label>
                    <input type="password" id="ubah-pin" inputmode="numeric" autocomplete="off" maxlength="8" class="w-full px-4 py-2.5 text-sm tracking-widest bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-primary-500 text-gray-800 dark:text-gray-200" onkeydown="if(event.key==='Enter'){simpanPaket();}">
                    <p id="ubah-pesan" class="text-xs min-h-[1rem] mt-1.5"></p>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 px-6 py-4 bg-gray-50 dark:bg-gray-900/50 border-t border-gray-100 dark:border-gray-700">
                <button type="button" onclick="tutupUbahPaket()" class="px-4 py-2 text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-200/60 dark:hover:bg-gray-700 rounded-xl transition-colors">Batal</button>
                <button type="button" id="tombol-simpan-paket" onclick="simpanPaket()" class="px-4 py-2 text-sm font-semibold text-white bg-primary-600 hover:bg-primary-700 rounded-xl shadow-md shadow-primary-500/20 transition-all">Simpan Paket</button>
            </div>
        </div>
    </div>

    <script>
        const INFO_PAKET = <?= json_encode($info_paket, JSON_UNESCAPED_UNICODE) ?>;
        const modalPaket = document.getElementById('modal-ubah-paket');

        function ringkasPaket(kode) {
            const p = INFO_PAKET[kode];
            if (!p) return '';
            if (kode === 'custom') return 'Harga hasil negosiasi. Toko dan halaman diatur di bawah.';
            const harga = p.harga === 0 ? 'Gratis' : 'Rp' + p.harga.toLocaleString('id-ID') + '/bln';
            const fitur = [];
            if (p.qr) fitur.push('QR Order');
            if (p.staf) fitur.push('Multi kasir & staf');
            if (p.gabungan) fitur.push('Dashboard gabungan');
            return harga + ' · ' + p.toko + ' toko · ' + (p.trx === null ? 'transaksi tanpa batas' : p.trx + ' transaksi/hari') + (fitur.length ? ' · ' + fitur.join(', ') : '');
        }

        function segarkanBlokPaket() {
            const kode = document.getElementById('ubah-paket').value;
            document.getElementById('blok-custom').classList.toggle('hidden', kode !== 'custom');
            document.getElementById('ubah-info').textContent = ringkasPaket(kode);

            const selPeriode = document.getElementById('ubah-periode');
            if (selPeriode) {
                const info = INFO_PAKET[kode] || {};
                const bulan = { bulanan: 1, enam_bulan: 6, tahunan: 12 }[selPeriode.value] || 1;
                const ket = document.getElementById('ubah-info-periode');
                ket.textContent = info.harga > 0
                    ? 'Tagihan satu periode: Rp ' + (info.harga * bulan).toLocaleString('id-ID') + ' (' + bulan + ' bulan x Rp ' + info.harga.toLocaleString('id-ID') + '). Tagihan dibuat otomatis di Tagihan Admin.'
                    : 'Paket ini tidak ditagih otomatis (Free / Custom).';
            }
        }

        function centangSemua(nilai) {
            document.querySelectorAll('.cek-halaman').forEach(c => { c.checked = nilai; });
        }

        function bukaUbahPaket(tombol) {
            const d = tombol.dataset;
            document.getElementById('ubah-id').value = d.id;
            document.getElementById('ubah-nama').textContent = d.nama;
            document.getElementById('ubah-email').textContent = d.email;
            document.getElementById('ubah-paket').value = d.paket;
            const selPeriode = document.getElementById('ubah-periode');
            if (selPeriode) selPeriode.value = d.periode || 'bulanan';
            document.getElementById('ubah-batas').value = Math.max(1, parseInt(d.batas, 10) || 1);
            let terpilih = [];
            try { terpilih = JSON.parse(d.halaman || '[]'); } catch (e) {}
            document.querySelectorAll('.cek-halaman').forEach(c => { c.checked = terpilih.includes(parseInt(c.value, 10)); });
            document.getElementById('ubah-pin').value = '';
            const pesan = document.getElementById('ubah-pesan');
            pesan.textContent = '';
            pesan.className = 'text-xs min-h-[1rem] mt-1.5';
            segarkanBlokPaket();
            modalPaket.classList.remove('hidden'); modalPaket.classList.add('flex');
        }

        function tutupUbahPaket() {
            modalPaket.classList.add('hidden'); modalPaket.classList.remove('flex');
        }

        async function simpanPaket() {
            const pesan = document.getElementById('ubah-pesan');
            const tombol = document.getElementById('tombol-simpan-paket');
            const paket = document.getElementById('ubah-paket').value;
            const pin = document.getElementById('ubah-pin').value.trim();
            const galat = (t) => { pesan.className = 'text-xs min-h-[1rem] mt-1.5 text-red-600 dark:text-red-400'; pesan.textContent = t; };

            if (!pin) { galat('Isi PIN admin.'); return; }

            const data = { aksi: 'ubah_paket', user_id: document.getElementById('ubah-id').value, paket: paket, pin: pin };
            const selPeriode = document.getElementById('ubah-periode');
            if (selPeriode) data.periode = selPeriode.value;
            if (paket === 'custom') {
                data.batas_toko = document.getElementById('ubah-batas').value;
                data.halaman = Array.from(document.querySelectorAll('.cek-halaman:checked')).map(c => c.value);
                if (!data.halaman.length) { galat('Pilih minimal satu halaman untuk paket Custom.'); return; }
            }

            tombol.disabled = true;
            pesan.textContent = '';
            try {
                const res = await kirimAdmin(data);
                if (res.success) {
                    pesan.className = 'text-xs min-h-[1rem] mt-1.5 text-green-600 dark:text-green-400';
                    pesan.textContent = res.message;
                    setTimeout(() => window.location.reload(), 700);
                    return;
                }
                galat(res.message || 'Gagal menyimpan paket.');
            } catch (e) {
                galat('Tidak dapat menghubungi server.');
            }
            tombol.disabled = false;
        }

        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') tutupUbahPaket(); });
    </script>
<?php require_once __DIR__ . '/../../include/halaman-admin/footer.php'; ?>
