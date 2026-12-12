<?php
// include/bersama/staf_panel.php
//
// Isi halaman Manajemen Staf yang dipakai DUA halaman:
//   pages/halaman-owner/halaman-toko/operasional/staf.php   staf yang ditugaskan di TOKO AKTIF saja (di dalam dashboard toko)
//   pages/halaman-owner/halaman-multicabang/staf.php         staf SEMUA toko owner (dengan filter dan pilihan cabang)
// Halaman pemanggil memuat header-nya sendiri, mengisi $staf_cfg, memuat berkas ini, lalu footer-nya.
//
// $staf_cfg:
//   daftar           array   baris staf (StafService::daftar)
//   toko_opsi        array   toko yang bisa dipilih untuk penugasan (id, nama_toko)
//   toko_tetap       int|null  diisi = halaman terkunci pada satu toko: tanpa filter / kolom / pilihan cabang,
//                              staf baru otomatis ditugaskan di toko itu, staf tidak dipindah dari sini
//   nama_toko_tetap  string  nama toko terkunci (untuk keterangan)
//   tautan_semua     string|null  tautan "Lihat staf semua cabang" (hanya bila owner boleh membuka halamannya)
//   judul, deskripsi string
//   skema            string|null  pesan migrasi belum dijalankan (SkemaAksesService::pesanKurang)
//   galat            string|null  pesan galat memuat data
// Variabel dari header halaman: $base_proyek, $csrf_akses.
// Tambah / ubah dikirim lewat AJAX ke process/staf/staf_process.php (StafController).
//   peran_opsi       array   [peran => label] peran yang boleh dikelola pelaku (StafService::BISA_DIKELOLA; 23-11-2026):
//                              owner -> penjaga_pusat + owner_cabang + karyawan (di halaman semua cabang), penjaga_pusat -> owner_cabang +
//                              karyawan, owner_cabang -> karyawan. Penjaga pusat tidak ditugaskan di satu toko, jadi pilihan cabangnya disembunyikan.
// Login staf memakai EMAIL (users.email). Email tidak bisa diubah setelah dibuat.
// 13-11-2026: AKSES HALAMAN per staf. Owner memilih "Bawaan peran" atau "Atur sendiri" (centang halaman, seperti paket custom);
// Multi Cabang tidak pernah bisa diberikan, Staf tidak untuk karyawan. Daftar centang = halaman yang boleh dibuka owner ini
// (HalamanService::berkasBisaDiberikan), dikelompokkan menurut kategori katalog. Dikirim ke StafController
// sebagai akses_mode (bawaan | kustom) + akses_halaman (JSON daftar berkas).
// Fragmen ini hanya boleh dimuat oleh halaman lain, bukan dibuka langsung lewat alamat.
if (count(get_included_files()) === 1) {
    $skrip = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $akar = preg_replace('#/(include|process|pages|app|config)/.*$#', '', $skrip);
    header('Location: ' . $akar . '/pages/halaman-autentifikasi/login.php');
    exit;
}
$staf_cfg = $staf_cfg ?? [];
$daftar_staf = $staf_cfg['daftar'] ?? [];
$toko_opsi = $staf_cfg['toko_opsi'] ?? [];
$toko_tetap = isset($staf_cfg['toko_tetap']) ? (int)$staf_cfg['toko_tetap'] : null;
$nama_toko_tetap = (string)($staf_cfg['nama_toko_tetap'] ?? '');
$tautan_semua = $staf_cfg['tautan_semua'] ?? null;
$judul_staf = (string)($staf_cfg['judul'] ?? 'Manajemen Staf');
$deskripsi_staf = (string)($staf_cfg['deskripsi'] ?? '');
$skema_staf = $staf_cfg['skema'] ?? null;
$galat_staf = $staf_cfg['galat'] ?? null;
$peran_opsi = $staf_cfg['peran_opsi'] ?? ['karyawan' => 'Karyawan', 'owner_cabang' => 'Owner Cabang'];
$peran_awal = isset($peran_opsi['karyawan']) ? 'karyawan' : (string)array_key_first($peran_opsi);

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

// Halaman yang bisa dicentang untuk staf, dikelompokkan menurut kategori (urut seperti katalog).
$opsi_halaman = [];
$semua_berkas_opsi = [];

if (isset($akses, $user_data)) {
    try {
        // Owner mendapat daftar lengkap termasuk halaman Multi Cabang (hanya bisa dicentang untuk penjaga pusat; formulir mengunci untuk peran lain).
        foreach ($akses->berkasBisaDiberikan($user_data, 'penjaga_pusat') as $berkas_opsi) {
            $info_opsi = \App\Services\Akses\HalamanService::KATALOG[$berkas_opsi];
            $opsi_halaman[$info_opsi[1]][] = ['berkas' => $berkas_opsi, 'nama' => $info_opsi[0]];
            $semua_berkas_opsi[] = $berkas_opsi;
        }
    } catch (\Throwable $e) {
        error_log('staf_panel opsi halaman: ' . $e->getMessage());
    }
}

$bawaan_karyawan = array_values(array_intersect(\App\Services\Akses\HalamanService::HALAMAN_KARYAWAN, $semua_berkas_opsi));
$bawaan_penjaga_pusat = array_values(array_intersect(\App\Services\Akses\HalamanService::bawaanPenjagaPusat(), $semua_berkas_opsi));

$total_staf = count($daftar_staf);
$staf_aktif = 0;
$jumlah_owner_cabang = 0;
foreach ($daftar_staf as $s) {
    if ($s['status_akun'] === 'aktif') $staf_aktif++;
    if ($s['role'] === 'owner_cabang') $jumlah_owner_cabang++;
}

$label_peran = ['penjaga_pusat' => 'Penjaga Pusat', 'owner_cabang' => 'Owner Cabang', 'karyawan' => 'Karyawan'];
$badge_peran = [
    'penjaga_pusat' => 'bg-violet-50 dark:bg-violet-950/40 text-violet-700 dark:text-violet-300 border border-violet-200 dark:border-violet-900',
    'owner_cabang' => 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-900',
    'karyawan' => 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-900',
];
$kelas_input = 'w-full px-3.5 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';

/** Isi <option> peran dari $peran_opsi ($pilih = nilai terpilih). */
$opsi_peran = static function (string $pilih = '') use ($peran_opsi, $h): string {
    $html = '';

    foreach ($peran_opsi as $kode => $label) {
        $html .= '<option value="' . $h($kode) . '"' . ($kode === $pilih ? ' selected' : '') . '>' . $h($label) . '</option>';
    }

    return $html;
};

/** Bagian "Akses Halaman" di modal tambah ($awal = 't') dan ubah ($awal = 'e'). */
$blok_akses = static function (string $awal) use ($opsi_halaman, $h): string {
    ob_start();
    ?>
            <div class="space-y-2 pt-1">
                <span class="block font-bold text-slate-700 dark:text-slate-300">Akses Halaman</span>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <label class="flex items-start gap-2 p-3 rounded-xl border border-slate-200 dark:border-slate-700 cursor-pointer">
                        <input type="radio" name="<?= $awal ?>-akses-mode" value="bawaan" checked onchange="aturModeAkses('<?= $awal ?>')" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                        <span><span class="block font-bold text-slate-800 dark:text-slate-200">Bawaan peran</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400">Karyawan: Kasir, Bahan Baku, Resep Produk, Daftar Pesanan, Mutasi Kas, Tagihan. Owner Cabang: semua halaman toko. Penjaga Pusat: Staf, Feedback, Pengaturan Toko, Bahan Baku, Resep, Riwayat Stok, Riwayat Transaksi, Mutasi Kas, Tagihan, dan semua halaman Multi Cabang.</span></span>
                    </label>
                    <label class="flex items-start gap-2 p-3 rounded-xl border border-slate-200 dark:border-slate-700 cursor-pointer">
                        <input type="radio" name="<?= $awal ?>-akses-mode" value="kustom" onchange="aturModeAkses('<?= $awal ?>')" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                        <span><span class="block font-bold text-slate-800 dark:text-slate-200">Atur sendiri</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400">Centang halaman yang boleh dibuka staf ini (seperti paket custom).</span></span>
                    </label>
                </div>

                <div id="<?= $awal ?>-akses-daftar" class="hidden space-y-3 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700">
                    <?php if (!$opsi_halaman): ?>
                    <p class="text-[11px] text-slate-400">Belum ada halaman yang bisa dipilih.</p>
                    <?php endif; ?>
                    <?php foreach ($opsi_halaman as $kategori => $halaman_kat): ?>
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400"><?= $h($kategori) ?></span>
                            <button type="button" onclick="pilihKategoriAkses('<?= $awal ?>', '<?= $h(addslashes($kategori)) ?>')" class="text-[10px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Pilih / kosongkan</button>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                            <?php foreach ($halaman_kat as $hk): ?>
                            <label class="flex items-center gap-2 text-[12px] text-slate-700 dark:text-slate-200 cursor-pointer">
                                <input type="checkbox" class="akses-cek rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" data-awal="<?= $awal ?>" data-kategori="<?= $h($kategori) ?>" data-multi="<?= in_array($hk['berkas'], \App\Services\Akses\HalamanService::HALAMAN_MULTI, true) ? '1' : '0' ?>" value="<?= $h($hk['berkas']) ?>">
                                <?= $h($hk['nama']) ?>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <p class="text-[10px] text-slate-400">Halaman Multi Cabang hanya untuk penjaga pusat, dan halaman Staf tidak untuk karyawan. Halaman yang tidak termasuk paket atau hak akses Anda tidak muncul di sini.</p>
                </div>
            </div>
    <?php
    return (string)ob_get_clean();
};
?>
<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">

    <?php if ($skema_staf !== null): ?>
    <div class="flex items-start gap-3 p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm" role="alert">
        <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
        <span><?= $h($skema_staf) ?></span>
    </div>
    <?php endif; ?>
    <?php if ($galat_staf !== null): ?>
    <div class="p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm"><?= $h($galat_staf) ?></div>
    <?php endif; ?>

    <?php if ($toko_tetap !== null): ?>
    <!-- Halaman di dalam dashboard toko: hanya staf yang ditugaskan di toko aktif -->
    <div class="p-4 rounded-xl border border-indigo-100 dark:border-indigo-900/50 bg-indigo-50/60 dark:bg-indigo-950/30 text-indigo-800 dark:text-indigo-200 text-xs flex flex-wrap items-center gap-x-2 gap-y-1">
        <i class="fa-solid fa-store shrink-0"></i>
        <span class="min-w-0">Menampilkan staf yang ditugaskan di toko <b class="font-bold"><?= $h($nama_toko_tetap) ?></b>.</span>
        <?php if ($tautan_semua !== null): ?>
        <a href="<?= $h($tautan_semua) ?>" class="font-bold underline underline-offset-2 hover:no-underline">Lihat staf semua cabang</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Judul + tombol tambah -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white"><?= $h($judul_staf) ?></h2>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1"><?= $h($deskripsi_staf) ?></p>
        </div>
        <button type="button" onclick="bukaTambahStaf()" <?= ($skema_staf !== null || !$toko_opsi) ? 'disabled' : '' ?> class="w-full sm:w-auto px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:bg-slate-200 dark:disabled:bg-slate-800 disabled:text-slate-400 disabled:cursor-not-allowed text-white text-xs font-bold shadow-md shadow-indigo-200 dark:shadow-none transition flex items-center justify-center gap-2">
            <i class="fa-solid fa-user-plus"></i> Tambah Staf
        </button>
    </div>

    <!-- Ringkasan -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center gap-3.5">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-lg shrink-0"><i class="fa-solid fa-users"></i></div>
            <div><span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium">Total Staf</span><span class="text-lg font-bold text-slate-900 dark:text-white"><?= (int)$total_staf ?> Orang</span></div>
        </div>
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center gap-3.5">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-lg shrink-0"><i class="fa-solid fa-user-check"></i></div>
            <div><span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium">Akun Aktif</span><span class="text-lg font-bold text-slate-900 dark:text-white"><?= (int)$staf_aktif ?> Orang</span></div>
        </div>
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm flex items-center gap-3.5">
            <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950 text-amber-600 dark:text-amber-400 flex items-center justify-center text-lg shrink-0"><i class="fa-solid fa-user-tie"></i></div>
            <div><span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium">Owner Cabang</span><span class="text-lg font-bold text-slate-900 dark:text-white"><?= (int)$jumlah_owner_cabang ?> Orang</span></div>
        </div>
    </div>

    <!-- Cari + filter -->
    <div class="grid grid-cols-1 <?= $toko_tetap === null ? 'md:grid-cols-4' : 'md:grid-cols-3' ?> gap-3 bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
        <div class="relative md:col-span-1">
            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400"><i class="fa-solid fa-magnifying-glass text-sm"></i></span>
            <input type="text" id="cari-staf" oninput="filterStaf()" placeholder="Cari nama atau email..." class="<?= $kelas_input ?> pl-10">
        </div>
        <?php if ($toko_tetap === null): ?>
        <select id="filter-cabang" onchange="filterStaf()" class="<?= $kelas_input ?>">
            <option value="">Semua cabang</option>
            <?php foreach ($toko_opsi as $t): ?>
            <option value="<?= (int)$t['id'] ?>"><?= $h($t['nama_toko']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <select id="filter-peran" onchange="filterStaf()" class="<?= $kelas_input ?>">
            <option value="">Semua peran</option>
            <?= $opsi_peran() ?>
        </select>
        <select id="filter-status" onchange="filterStaf()" class="<?= $kelas_input ?>">
            <option value="">Semua status</option>
            <option value="aktif">Aktif</option>
            <option value="nonaktif">Nonaktif</option>
        </select>
    </div>

    <!-- Tabel staf -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
        <div class="overflow-x-auto no-scrollbar">
            <table class="w-full text-left border-collapse <?= $toko_tetap === null ? 'min-w-[720px]' : 'min-w-[600px]' ?>">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-800/50 border-b border-slate-100 dark:border-slate-800 text-[11px] uppercase tracking-wider text-slate-400 font-bold">
                        <th class="py-3.5 px-5">Staf</th>
                        <th class="py-3.5 px-5">Email (login)</th>
                        <th class="py-3.5 px-5">Peran</th>
                        <?php if ($toko_tetap === null): ?><th class="py-3.5 px-5">Cabang</th><?php endif; ?>
                        <th class="py-3.5 px-5">Status</th>
                        <th class="py-3.5 px-5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody id="tabel-staf" class="divide-y divide-slate-100 dark:divide-slate-800 text-xs sm:text-sm">
                    <?php foreach ($daftar_staf as $s):
                        $aktif = ($s['status_akun'] === 'aktif');
                        $kata = explode(' ', trim($s['nama']));
                        $inisial = strtoupper(substr($kata[0] ?? 'S', 0, 1) . (count($kata) > 1 ? substr(end($kata), 0, 1) : ''));
                        $data_staf = [
                            'id' => (int)$s['id'], 'nama' => $s['nama'], 'email' => $s['email'], 'telepon' => (string)$s['no_telepon'],
                            'role' => $s['role'], 'toko_id' => (int)$s['toko_id'], 'status' => $s['status_akun'],
                            'akses' => array_values($s['akses_berkas'] ?? []),
                        ];
                        $jumlah_akses_khusus = count($s['akses_berkas'] ?? []);
                    ?>
                    <tr class="baris-staf hover:bg-slate-50/60 dark:hover:bg-slate-800/40 transition"
                        data-cari="<?= $h(mb_strtolower($s['nama'] . ' ' . $s['email'])) ?>" data-cabang="<?= (int)$s['toko_id'] ?>"
                        data-peran="<?= $h($s['role']) ?>" data-status="<?= $h($s['status_akun']) ?>">
                        <td class="py-3.5 px-5">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-full bg-indigo-100 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold text-xs border border-indigo-200 dark:border-indigo-900 shrink-0"><?= $h($inisial) ?></div>
                                <div class="min-w-0">
                                    <div class="font-semibold text-slate-900 dark:text-white truncate"><?= $h($s['nama']) ?></div>
                                    <?php if (!empty($s['no_telepon'])): ?><div class="text-[11px] text-slate-400"><?= $h($s['no_telepon']) ?></div><?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td class="py-3.5 px-5 text-slate-600 dark:text-slate-300 break-all"><?= $h($s['email']) ?></td>
                        <td class="py-3.5 px-5"><span class="inline-block px-2.5 py-1 rounded-full text-[11px] font-semibold <?= $badge_peran[$s['role']] ?? '' ?>"><?= $h($label_peran[$s['role']] ?? $s['role']) ?></span>
                            <?php if ($jumlah_akses_khusus > 0): ?>
                            <div class="mt-1 text-[10px] font-bold text-indigo-600 dark:text-indigo-400"><i class="fa-solid fa-key mr-1"></i>Akses diatur sendiri (<?= (int)$jumlah_akses_khusus ?> halaman)</div>
                            <?php endif; ?></td>
                        <?php if ($toko_tetap === null): ?><td class="py-3.5 px-5 text-slate-600 dark:text-slate-300"><?= $s['role'] === 'penjaga_pusat' ? '<span class="text-slate-400">Semua cabang</span>' : $h($s['nama_toko']) ?></td><?php endif; ?>
                        <td class="py-3.5 px-5">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-medium <?= $aktif ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400' ?>">
                                <span class="w-1.5 h-1.5 rounded-full <?= $aktif ? 'bg-emerald-500' : 'bg-slate-400' ?>"></span><?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                            </span>
                        </td>
                        <td class="py-3.5 px-5 text-center">
                            <button type="button" onclick="bukaEditStaf(this)" data-staf="<?= $h(json_encode($data_staf, JSON_UNESCAPED_UNICODE)) ?>" class="px-3 py-1.5 rounded-lg bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 text-xs font-semibold transition" title="Ubah staf"><i class="fa-solid fa-pen-to-square mr-1"></i> Ubah</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p id="staf-kosong" class="<?= $daftar_staf ? 'hidden' : '' ?> text-center text-sm text-slate-400 py-10"><?= $daftar_staf
            ? 'Tidak ada staf yang cocok dengan filter.'
            : ($toko_tetap === null ? 'Belum ada staf.' : 'Belum ada staf di toko ini.') . ' Klik "Tambah Staf" untuk membuat akun pertama.' ?></p>
    </div>

    <!-- Keterangan hak akses -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs text-slate-600 dark:text-slate-300">
        <div class="p-4 rounded-2xl bg-sky-50/70 dark:bg-sky-950/20 border border-sky-100 dark:border-sky-900/50"><b class="text-sky-700 dark:text-sky-300">Karyawan</b>: langsung masuk ke Kasir. Bawaannya hanya Kasir, Bahan Baku, Resep Produk, Daftar Pesanan, Mutasi Kas, dan Tagihan di toko penugasannya. Halaman bisa diganti lewat <b>Akses Halaman &gt; Atur sendiri</b>.</div>
        <div class="p-4 rounded-2xl bg-amber-50/70 dark:bg-amber-950/20 border border-amber-100 dark:border-amber-900/50"><b class="text-amber-700 dark:text-amber-300">Owner Cabang</b>: langsung masuk ke dashboard toko penugasannya, tanpa tombol pindah toko, tanpa Multi Cabang, dan tanpa halaman Staf. Bisa dibatasi lewat <b>Atur sendiri</b>.</div>
    </div>
</main>

<!-- Modal Tambah Staf -->
<div id="modal-tambah-staf" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[100] hidden items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white dark:bg-slate-900 rounded-t-3xl sm:rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-lg max-h-[92vh] overflow-y-auto p-5 sm:p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Staf Baru</h3>
            <button type="button" onclick="tutupModalStaf('modal-tambah-staf')" class="text-slate-400 hover:text-slate-600 p-1" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div class="space-y-3 text-xs">
            <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="t-nama">Nama Lengkap</label>
                <input type="text" id="t-nama" maxlength="255" class="<?= $kelas_input ?>" placeholder="Contoh: Budi Santoso"></div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="t-email">Email (untuk login)</label>
                    <input type="email" id="t-email" maxlength="255" class="<?= $kelas_input ?>" placeholder="budi@contoh.com" autocomplete="off"></div>
                <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="t-telepon">No. Telepon (opsional)</label>
                    <input type="text" id="t-telepon" maxlength="20" class="<?= $kelas_input ?>" placeholder="08123456789"></div>
            </div>
            <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="t-sandi">Kata Sandi (minimal 8 karakter)</label>
                <input type="password" id="t-sandi" class="<?= $kelas_input ?>" autocomplete="new-password"></div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="t-role">Peran</label>
                    <select id="t-role" onchange="aturPeranForm('t')" class="<?= $kelas_input ?>"><?= $opsi_peran($peran_awal) ?></select></div>
                <?php if ($toko_tetap === null): ?>
                <div id="t-toko-wrap" class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="t-toko">Ditugaskan di cabang</label>
                    <select id="t-toko" class="<?= $kelas_input ?>">
                        <?php foreach ($toko_opsi as $t): ?><option value="<?= (int)$t['id'] ?>"><?= $h($t['nama_toko']) ?></option><?php endforeach; ?>
                    </select></div>
                <?php else: ?>
                <div class="space-y-1"><span class="block font-bold text-slate-700 dark:text-slate-300">Ditugaskan di</span>
                    <div class="px-3.5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-sm text-slate-600 dark:text-slate-300 truncate"><?= $h($nama_toko_tetap) ?></div>
                    <input type="hidden" id="t-toko" value="<?= (int)$toko_tetap ?>"></div>
                <?php endif; ?>
            </div>
            <?= $blok_akses('t') ?>
            <p id="t-pesan" class="text-xs text-red-600 dark:text-red-400 min-h-[1rem]"></p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="tutupModalStaf('modal-tambah-staf')" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 transition">Batal</button>
                <button type="button" id="t-simpan" onclick="simpanStaf('tambah')" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold shadow-md transition"><i class="fa-solid fa-save mr-1"></i> Simpan Staf</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Ubah Staf -->
<div id="modal-edit-staf" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[100] hidden items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white dark:bg-slate-900 rounded-t-3xl sm:rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-lg max-h-[92vh] overflow-y-auto p-5 sm:p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Ubah Data Staf</h3>
            <button type="button" onclick="tutupModalStaf('modal-edit-staf')" class="text-slate-400 hover:text-slate-600 p-1" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div class="space-y-3 text-xs">
            <input type="hidden" id="e-id">
            <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="e-nama">Nama Lengkap</label>
                <input type="text" id="e-nama" maxlength="255" class="<?= $kelas_input ?>"></div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="e-email">Email (tidak dapat diubah)</label>
                    <input type="email" id="e-email" readonly class="<?= $kelas_input ?> opacity-70 cursor-not-allowed"></div>
                <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="e-telepon">No. Telepon</label>
                    <input type="text" id="e-telepon" maxlength="20" class="<?= $kelas_input ?>"></div>
            </div>
            <div class="grid grid-cols-1 <?= $toko_tetap === null ? 'sm:grid-cols-3' : 'sm:grid-cols-2' ?> gap-3">
                <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="e-role">Peran</label>
                    <select id="e-role" onchange="aturPeranForm('e')" class="<?= $kelas_input ?>"><?= $opsi_peran($peran_awal) ?></select></div>
                <?php if ($toko_tetap === null): ?>
                <div id="e-toko-wrap" class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="e-toko">Cabang</label>
                    <select id="e-toko" class="<?= $kelas_input ?>">
                        <?php foreach ($toko_opsi as $t): ?><option value="<?= (int)$t['id'] ?>"><?= $h($t['nama_toko']) ?></option><?php endforeach; ?>
                    </select></div>
                <?php else: ?>
                <!-- Halaman satu toko: staf tidak dipindah dari sini (pindah cabang lewat Staf Semua Cabang) -->
                <input type="hidden" id="e-toko" value="<?= (int)$toko_tetap ?>">
                <?php endif; ?>
                <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="e-status">Status Akun</label>
                    <select id="e-status" class="<?= $kelas_input ?>"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></div>
            </div>
            <div class="space-y-1"><label class="font-bold text-slate-700 dark:text-slate-300" for="e-sandi">Kata sandi baru (kosongkan bila tidak diganti)</label>
                <input type="password" id="e-sandi" class="<?= $kelas_input ?>" autocomplete="new-password" placeholder="Minimal 8 karakter"></div>
            <?= $blok_akses('e') ?>
            <p class="text-[11px] text-slate-400">Akun nonaktif tidak bisa login, tetapi riwayat transaksinya tetap tersimpan.</p>
            <p id="e-pesan" class="text-xs text-red-600 dark:text-red-400 min-h-[1rem]"></p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="tutupModalStaf('modal-edit-staf')" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 transition">Batal</button>
                <button type="button" id="e-simpan" onclick="simpanStaf('ubah')" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-md transition"><i class="fa-solid fa-check mr-1"></i> Simpan Perubahan</button>
            </div>
        </div>
    </div>
</div>

<script>
    const STAF_ENDPOINT = <?= json_encode($base_proyek . '/process/staf/staf_process.php') ?>;
    const STAF_CSRF = <?= json_encode($csrf_akses) ?>;
    // Halaman yang dicentang awal saat memilih "Atur sendiri" (sebagai titik mulai; owner bebas mengubahnya).
    const STAF_AWAL_AKSES = {
        karyawan: <?= json_encode($bawaan_karyawan) ?>,
        penjaga_pusat: <?= json_encode($bawaan_penjaga_pusat) ?>,
        owner_cabang: <?= json_encode($semua_berkas_opsi) ?>
    };
    const STAF_PERAN_AWAL = <?= json_encode($peran_awal) ?>;
    // Halaman yang tidak pernah boleh diberikan ke karyawan (karyawan tidak mengelola staf).
    const STAF_TIDAK_UNTUK_KARYAWAN = <?= json_encode(\App\Services\Akses\HalamanService::TIDAK_UNTUK_KARYAWAN) ?>;

    // Menyesuaikan formulir dengan peran terpilih: penjaga pusat tanpa pilihan cabang (melayani semua cabang), dan halaman Staf
    // tidak bisa dicentang untuk karyawan.
    function aturPeranForm(awal) {
        const peran = document.getElementById(awal + '-role').value;
        const wrap = document.getElementById(awal + '-toko-wrap');
        if (wrap) wrap.classList.toggle('hidden', peran === 'penjaga_pusat');

        document.querySelectorAll('.akses-cek[data-awal="' + awal + '"]').forEach(c => {
            // Staf tidak untuk karyawan; halaman Multi Cabang hanya untuk penjaga pusat.
            const kunci = (STAF_TIDAK_UNTUK_KARYAWAN.indexOf(c.value) !== -1 && peran === 'karyawan')
                || (c.dataset.multi === '1' && peran !== 'penjaga_pusat');
            if (kunci) c.checked = false;
            c.disabled = kunci;
            if (c.parentElement) c.parentElement.classList.toggle('opacity-40', kunci);
        });
    }

    function modeAkses(awal) {
        const r = document.querySelector('input[name="' + awal + '-akses-mode"]:checked');
        return r ? r.value : 'bawaan';
    }

    function aturModeAkses(awal) {
        const kustom = modeAkses(awal) === 'kustom';
        document.getElementById(awal + '-akses-daftar').classList.toggle('hidden', !kustom);

        // Pertama kali memilih "Atur sendiri" tanpa centang apa pun: mulai dari halaman bawaan perannya.
        if (kustom && !document.querySelector('.akses-cek[data-awal="' + awal + '"]:checked')) {
            const peran = document.getElementById(awal + '-role').value;
            isiAkses(awal, STAF_AWAL_AKSES[peran] || []);
            aturPeranForm(awal);
        }
    }

    function isiAkses(awal, daftar) {
        document.querySelectorAll('.akses-cek[data-awal="' + awal + '"]').forEach(c => { c.checked = daftar.indexOf(c.value) !== -1; });
    }

    function aturAksesForm(awal, mode, daftar) {
        document.querySelectorAll('input[name="' + awal + '-akses-mode"]').forEach(r => { r.checked = (r.value === mode); });
        isiAkses(awal, mode === 'kustom' ? daftar : []);
        document.getElementById(awal + '-akses-daftar').classList.toggle('hidden', mode !== 'kustom');
    }

    function pilihKategoriAkses(awal, kategori) {
        const cek = Array.from(document.querySelectorAll('.akses-cek[data-awal="' + awal + '"]')).filter(c => c.dataset.kategori === kategori);
        const semua = cek.every(c => c.checked);
        cek.forEach(c => { c.checked = !semua; });
    }

    function daftarAkses(awal) {
        return Array.from(document.querySelectorAll('.akses-cek[data-awal="' + awal + '"]:checked')).map(c => c.value);
    }

    function bukaModalStaf(id) { const m = document.getElementById(id); m.classList.remove('hidden'); m.classList.add('flex'); }
    function tutupModalStaf(id) { const m = document.getElementById(id); m.classList.add('hidden'); m.classList.remove('flex'); }

    function bukaTambahStaf() {
        ['t-nama', 't-email', 't-telepon', 't-sandi'].forEach(i => { document.getElementById(i).value = ''; });
        document.getElementById('t-role').value = STAF_PERAN_AWAL;
        document.getElementById('t-pesan').textContent = '';
        aturAksesForm('t', 'bawaan', []);
        aturPeranForm('t');
        bukaModalStaf('modal-tambah-staf');
    }

    function bukaEditStaf(tombol) {
        let d = {};
        try { d = JSON.parse(tombol.dataset.staf || '{}'); } catch (e) { return; }
        document.getElementById('e-id').value = d.id;
        document.getElementById('e-nama').value = d.nama || '';
        document.getElementById('e-email').value = d.email || '';
        document.getElementById('e-telepon').value = d.telepon || '';
        document.getElementById('e-role').value = d.role || STAF_PERAN_AWAL;
        document.getElementById('e-toko').value = String(d.toko_id || '');
        document.getElementById('e-status').value = d.status || 'aktif';
        document.getElementById('e-sandi').value = '';
        document.getElementById('e-pesan').textContent = '';
        const akses = Array.isArray(d.akses) ? d.akses : [];
        aturAksesForm('e', akses.length ? 'kustom' : 'bawaan', akses);
        aturPeranForm('e');
        bukaModalStaf('modal-edit-staf');
    }

    async function simpanStaf(mode) {
        const awal = mode === 'tambah' ? 't' : 'e';
        const pesan = document.getElementById(awal + '-pesan');
        const tombol = document.getElementById(awal + '-simpan');
        const nilai = (id) => document.getElementById(awal + '-' + id).value.trim();

        const fd = new FormData();
        fd.append('csrf', STAF_CSRF);
        fd.append('aksi', mode);
        fd.append('nama', nilai('nama'));
        fd.append('no_telepon', nilai('telepon'));
        fd.append('role', nilai('role'));
        fd.append('toko_id', nilai('toko'));
        fd.append('akses_mode', modeAkses(awal));
        fd.append('akses_halaman', JSON.stringify(modeAkses(awal) === 'kustom' ? daftarAkses(awal) : []));
        if (mode === 'tambah') {
            fd.append('email', nilai('email'));
            fd.append('password', document.getElementById('t-sandi').value);
        } else {
            fd.append('id', document.getElementById('e-id').value);
            fd.append('status', nilai('status'));
            fd.append('password', document.getElementById('e-sandi').value);
        }

        tombol.disabled = true;
        pesan.textContent = '';
        try {
            const res = await fetch(STAF_ENDPOINT, { method: 'POST', body: fd, credentials: 'same-origin' });
            const data = await res.json();
            if (data.success) { window.location.reload(); return; }
            pesan.textContent = data.message || 'Gagal menyimpan.';
        } catch (e) {
            pesan.textContent = 'Tidak dapat menghubungi server.';
        }
        tombol.disabled = false;
    }

    function filterStaf() {
        const kata = document.getElementById('cari-staf').value.trim().toLowerCase();
        const elCabang = document.getElementById('filter-cabang');
        const cabang = elCabang ? elCabang.value : '';
        const peran = document.getElementById('filter-peran').value;
        const status = document.getElementById('filter-status').value;
        let tampil = 0;
        document.querySelectorAll('.baris-staf').forEach(b => {
            const d = b.dataset;
            const cocok = (!kata || d.cari.includes(kata)) && (!cabang || d.cabang === cabang)
                && (!peran || d.peran === peran) && (!status || d.status === status);
            b.classList.toggle('hidden', !cocok);
            if (cocok) tampil++;
        });
        const kosong = document.getElementById('staf-kosong');
        if (document.querySelectorAll('.baris-staf').length > 0) {
            kosong.textContent = 'Tidak ada staf yang cocok dengan filter.';
            kosong.classList.toggle('hidden', tampil > 0);
        }
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { tutupModalStaf('modal-tambah-staf'); tutupModalStaf('modal-edit-staf'); }
    });
</script>

