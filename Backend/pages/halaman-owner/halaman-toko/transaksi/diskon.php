<?php
// pages/halaman-owner/halaman-toko/transaksi/diskon.php
//
// Diskon & Promo (23-11-2026). Satu halaman untuk membuat dan mengelola promo SATU TOKO (toko yang sedang dibuka). Tiga jenis:
//   1. Paket Harga          beberapa produk digabung jadi satu harga pas            (Nasi Goreng + Es Teh = Rp 35.000)
//   2. Potongan Produk      nominal / persen / harga pas untuk produk tertentu       (Voucher 20% Ayam Bakar)
//   3. Bahan Baku Hampir Habis  semua menu yang resepnya memakai bahan tertentu     (Susu Segar potong Rp 5.000)
// Promo dapat dibatasi periode dan hari, dimatikan / dinyalakan, dan tidak dihapus bila sudah pernah dipakai (cukup dimatikan).
// Diskon DITERAPKAN otomatis di Kasir dan pesanan pelanggan (QR Order): lihat DiskonService / DiskonMesin. Halaman ini hanya mengatur aturannya;
// semua simpan lewat process/transaksi/diskon_process.php (DiskonController: CSRF + toko + hak halaman diperiksa server).
ob_start();
require_once __DIR__ . '/../../../../include/halaman-owner/header.php';
require_once __DIR__ . '/../../../../app/autoload.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!');window.location.href='../dashboard.php';</script>";
    exit;
}

// Token CSRF halaman Transaksi (sama dengan kasir.php)
if (empty($_SESSION['kasir_csrf_token'])) {
    $_SESSION['kasir_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['kasir_csrf_token'];
$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$rp = static fn (float $n): string => 'Rp ' . number_format($n, 0, ',', '.');

$layanan = new \App\Services\Transaksi\DiskonService($pdo);
$siap = false;
$daftar = [];
$opsi = ['produk' => [], 'bahan' => []];
$galat = null;

try {
    $siap = $layanan->skemaSiap();

    if ($siap) {
        $daftar = $layanan->daftarTampil((int)$active_toko_id);
        $opsi = $layanan->opsiFormulir((int)$active_toko_id);
    }
} catch (\Throwable $e) {
    error_log('diskon.php: ' . $e->getMessage());
    $galat = 'Data diskon gagal dimuat. Coba muat ulang halaman.';
}

$jumlah_berlaku = 0;
$total_potongan = 0.0;

foreach ($daftar as $d) {
    $jumlah_berlaku += $d['status'] === 'berlaku' ? 1 : 0;
    $total_potongan += $d['total_potongan'];
}

$nama_hari = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
$status_tampil = [
    'berlaku' => ['Berlaku sekarang', 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900'],
    'terjadwal' => ['Terjadwal', 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-900'],
    'hari_lain' => ['Hari ini tidak berlaku', 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-900'],
    'berakhir' => ['Sudah berakhir', 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'],
    'nonaktif' => ['Dimatikan', 'bg-slate-100 text-slate-500 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700']
];
$jenis_kartu = [
    'paket_harga' => ['fa-box-open', 'Paket Harga', 'Gabungkan beberapa produk jadi satu harga pas.', 'Nasi Goreng + Es Teh = Rp 35.000'],
    'potongan_produk' => ['fa-tags', 'Potongan Produk', 'Potongan nominal atau persen untuk produk tertentu.', 'Voucher 20% khusus Ayam Bakar'],
    'bahan_baku_kritis' => ['fa-hourglass-half', 'Bahan Baku Hampir Habis', 'Habiskan bahan: semua menu yang memakainya otomatis dapat potongan.', 'Susu Segar: semua menu berisi susu Rp 5.000']
];
$js_versi = @filemtime(__DIR__ . '/../../../../assets/js/halaman-owner/diskon.js') ?: 1;
$kelas_input = 'w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500';
?>

<main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">

    <div class="min-w-0">
        <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">Diskon &amp; Promo</h1>
        <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Atur promo sekali, lalu diterapkan <b>otomatis</b> di Kasir dan pesanan pelanggan (QR Order). Harga dan potongan selalu dihitung oleh sistem, bukan dari browser.</p>
    </div>

    <?php if ($galat): ?>
    <div class="p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 text-sm" role="alert"><?= $h($galat) ?></div>
    <?php endif; ?>

    <?php if (!$siap && !$galat): ?>
    <div class="p-4 rounded-2xl border border-amber-200 dark:border-amber-900 bg-amber-50 dark:bg-amber-950/30 text-amber-800 dark:text-amber-300 text-sm" role="alert">
        Fitur diskon belum siap: jalankan <code>database/migrations/normalisasi/migrasi_normalisasi_02-12-2026.sql</code> di phpMyAdmin, lalu muat ulang halaman ini.
    </div>
    <?php else: ?>

    <!-- Ringkasan -->
    <section class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4">
            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Berlaku sekarang</p>
            <p class="text-2xl font-black text-emerald-600 mt-1"><?= (int)$jumlah_berlaku ?></p>
        </div>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4">
            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Seluruh promo</p>
            <p class="text-2xl font-black text-slate-900 dark:text-white mt-1"><?= count($daftar) ?></p>
        </div>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4">
            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Total potongan yang sudah diberikan</p>
            <p class="text-2xl font-black text-indigo-600 mt-1"><?= $h($rp($total_potongan)) ?></p>
        </div>
    </section>

    <!-- Pilih jenis promo (juga panduan untuk yang baru mulai) -->
    <section class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-5 sm:p-6">
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Buat promo baru</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mb-4">Pilih jenis yang paling sesuai. Satu porsi hanya mendapat <b>satu</b> diskon (yang paling menghemat untuk pelanggan), jadi promo yang bersamaan tidak bertumpuk.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <?php foreach ($jenis_kartu as $kode => $k): ?>
            <button type="button" onclick="bukaDiskon('<?= $h($kode) ?>', null)"
                    class="text-left p-4 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/40 hover:border-indigo-400 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20 transition group">
                <span class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 flex items-center justify-center mb-2"><i class="fa-solid <?= $h($k[0]) ?>"></i></span>
                <span class="block text-sm font-bold text-slate-900 dark:text-white"><?= $h($k[1]) ?></span>
                <span class="block text-[11px] text-slate-500 dark:text-slate-400 mt-0.5"><?= $h($k[2]) ?></span>
                <span class="block text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 mt-2">Contoh: <?= $h($k[3]) ?></span>
            </button>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Daftar promo -->
    <section class="space-y-3">
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Promo toko ini</h2>
        <?php if (!$daftar): ?>
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 p-8 text-center text-sm text-slate-500 dark:text-slate-400">
            <i class="fa-solid fa-percent text-3xl text-slate-300 dark:text-slate-600 mb-2"></i>
            <p>Belum ada promo. Pilih salah satu jenis di atas untuk memulai.</p>
        </div>
        <?php endif; ?>

        <?php foreach ($daftar as $d):
            $st = $status_tampil[$d['status']] ?? $status_tampil['nonaktif'];
            $ikon = $jenis_kartu[$d['tipe_diskon']][0] ?? 'fa-percent';
            $edit = [
                'id' => (int)$d['id'], 'nama' => $d['nama_diskon'], 'tipe' => $d['tipe_diskon'], 'jenis' => $d['jenis_potongan'],
                'nilai' => (float)$d['nilai_potongan'],
                'mulai' => $d['waktu_mulai'] ? str_replace(' ', 'T', substr((string)$d['waktu_mulai'], 0, 16)) : '',
                'selesai' => $d['waktu_selesai'] ? str_replace(' ', 'T', substr((string)$d['waktu_selesai'], 0, 16)) : '',
                'hari' => $d['hari'],
                'khusus' => (int)($d['khusus_member'] ?? 0) === 1,
                'poin_tukar' => (int)($d['poin_tukar'] ?? 0),
                'item' => array_map(static fn (array $i): array => ['id' => $i['id'], 'qty' => $i['qty']], $d['item'])
            ];
            $t = $d['terdampak'];
        ?>
        <article class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-4 sm:p-5 min-w-0 <?= $d['status'] === 'nonaktif' || $d['status'] === 'berakhir' ? 'opacity-80' : '' ?>">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0">
                    <span class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 flex items-center justify-center shrink-0"><i class="fa-solid <?= $h($ikon) ?>"></i></span>
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white truncate"><?= $h($d['nama_diskon']) ?></h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400"><?= $h($d['label_tipe']) ?> &middot; <b class="text-slate-700 dark:text-slate-200"><?= $h($d['label_potongan']) ?></b></p>
                    </div>
                </div>
                <span class="shrink-0 text-[10px] font-bold px-2.5 py-1 rounded-full border <?= $st[1] ?>"><?= $h($st[0]) ?></span>
            </div>

            <div class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-3 text-xs text-slate-600 dark:text-slate-300">
                <div class="space-y-1 min-w-0">
                    <p><i class="fa-regular fa-clock w-4 text-slate-400"></i>
                        <?php if ($d['waktu_mulai'] || $d['waktu_selesai']): ?>
                            <?= $d['waktu_mulai'] ? $h(date('j M Y H:i', strtotime((string)$d['waktu_mulai']))) : 'Sejak awal' ?> &ndash; <?= $d['waktu_selesai'] ? $h(date('j M Y H:i', strtotime((string)$d['waktu_selesai']))) : 'tanpa batas akhir' ?>
                        <?php else: ?>Tanpa batas waktu<?php endif; ?></p>
                    <p><i class="fa-regular fa-calendar w-4 text-slate-400"></i>
                        <?= $d['hari'] ? $h(implode(', ', array_map(static fn (int $n): string => $nama_hari[$n], $d['hari']))) : 'Setiap hari' ?></p>
                    <p><i class="fa-solid fa-receipt w-4 text-slate-400"></i>
                        Dipakai di <b><?= (int)$d['dipakai_baris'] ?></b> baris pesanan, total potongan <b><?= $h($rp($d['total_potongan'])) ?></b></p>
                </div>
                <div class="min-w-0">
                    <?php if ($d['tipe_diskon'] === 'paket_harga'): ?>
                        <p class="font-semibold text-slate-700 dark:text-slate-200 mb-1">Isi paket</p>
                        <ul class="space-y-0.5">
                            <?php foreach ($t['daftar'] as $p): ?>
                            <li class="truncate"><?= (int)$p['porsi'] ?> &times; <?= $h($p['nama']) ?> <span class="text-slate-400">(<?= $h($rp($p['harga'])) ?>)</span></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($t['normal'] !== null): ?>
                        <p class="mt-1">Normal <s class="text-slate-400"><?= $h($rp($t['normal'])) ?></s> &rarr; <b class="text-emerald-600"><?= $h($rp((float)$d['nilai_potongan'])) ?></b></p>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="font-semibold text-slate-700 dark:text-slate-200 mb-1">Berlaku untuk <?= (int)$t['jumlah'] ?> produk</p>
                        <?php if (!$t['daftar']): ?>
                            <p class="text-amber-600">Belum ada produk aktif yang cocok.</p>
                        <?php endif; ?>
                        <ul class="space-y-0.5">
                            <?php foreach ($t['daftar'] as $p): ?>
                            <li class="truncate"><?= $h($p['nama']) ?>
                                <span class="text-slate-400"><s><?= $h($rp($p['harga'])) ?></s></span> <b class="text-emerald-600"><?= $h($rp((float)$p['setelah'])) ?></b>
                                <?= $p['porsi'] > 1 ? '<span class="text-slate-400">(min. ' . (int)$p['porsi'] . ' porsi)</span>' : '' ?></li>
                            <?php endforeach; ?>
                            <?php if ($t['jumlah'] > count($t['daftar'])): ?><li class="text-slate-400">dan <?= (int)($t['jumlah'] - count($t['daftar'])) ?> produk lain</li><?php endif; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap gap-2 justify-end">
                <button type="button" onclick="aktifkanDiskon(<?= (int)$d['id'] ?>, <?= (int)$d['aktif'] === 1 ? 0 : 1 ?>)"
                        class="px-3 py-1.5 rounded-lg border text-[11px] font-semibold transition <?= (int)$d['aktif'] === 1 ? 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50 dark:border-emerald-900 dark:text-emerald-300 dark:hover:bg-emerald-950/30' ?>">
                    <i class="fa-solid <?= (int)$d['aktif'] === 1 ? 'fa-toggle-off' : 'fa-toggle-on' ?> mr-1"></i><?= (int)$d['aktif'] === 1 ? 'Matikan' : 'Nyalakan' ?></button>
                <button type="button" data-diskon="<?= $h(json_encode($edit, JSON_UNESCAPED_UNICODE)) ?>" onclick="bukaDiskon(null, JSON.parse(this.dataset.diskon))"
                        class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 transition"><i class="fa-solid fa-pen mr-1"></i> Ubah</button>
                <button type="button" onclick="hapusDiskon(<?= (int)$d['id'] ?>, <?= $h(json_encode($d['nama_diskon'], JSON_UNESCAPED_UNICODE)) ?>)"
                        class="px-3 py-1.5 rounded-lg border border-red-200 dark:border-red-900/60 text-[11px] font-semibold text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30 transition"><i class="fa-solid fa-trash mr-1"></i> Hapus</button>
            </div>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>
</main>

<!-- MODAL FORM PROMO -->
<div id="modal-diskon" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[60] hidden items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="dk-judul">
    <div class="max-h-[92dvh] overflow-y-auto bg-white dark:bg-slate-900 rounded-2xl max-w-2xl w-full p-5 sm:p-6 border border-slate-200 dark:border-slate-800 shadow-2xl">
        <div class="flex items-start justify-between gap-3 pb-3 mb-4 border-b border-slate-100 dark:border-slate-800">
            <div class="min-w-0">
                <h3 id="dk-judul" class="text-base font-bold text-slate-900 dark:text-white">Promo baru</h3>
                <p id="dk-bantuan" class="text-xs text-slate-500 dark:text-slate-400"></p>
            </div>
            <button type="button" onclick="tutupDiskon()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 shrink-0" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>

        <form id="form-diskon" class="space-y-4" autocomplete="off" novalidate>
            <input type="hidden" id="dk-id" value="">
            <input type="hidden" id="dk-tipe" value="">

            <div class="space-y-1">
                <label for="dk-nama" class="text-xs font-bold text-slate-700 dark:text-slate-300">Nama promo</label>
                <input type="text" id="dk-nama" maxlength="255" required placeholder="Contoh: Paket Hemat Makan Siang" class="<?= $kelas_input ?>">
            </div>

            <!-- Khusus member dan tukar poin (07-12-2026). Tukar poin selalu khusus member. -->
            <div class="space-y-3 p-3 rounded-xl bg-amber-50/60 dark:bg-amber-950/20 border border-amber-100 dark:border-amber-900/40">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" id="dk-khusus" class="mt-0.5 rounded text-indigo-600 focus:ring-indigo-500">
                    <span class="text-xs">
                        <b class="text-slate-700 dark:text-slate-200">Khusus member</b><br>
                        <span class="text-slate-500 dark:text-slate-400">Hanya pelanggan member yang bisa memakai promo ini.</span>
                    </span>
                </label>
                <div class="space-y-1">
                    <label for="dk-poin-tukar" class="text-xs font-bold text-slate-700 dark:text-slate-300">Tukar poin <span class="font-normal text-slate-500">(0 = tidak pakai poin)</span></label>
                    <input type="number" id="dk-poin-tukar" min="0" max="1000000" step="1" value="0" class="<?= $kelas_input ?>">
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Bila diisi, member bisa memilih promo ini dengan menukar sejumlah poin. Poin dipotong saat pesanan dibayar.</p>
                </div>
            </div>

            <!-- Target (isi dibangun skrip menurut jenis promo) -->
            <div class="space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <label id="dk-target-label" class="text-xs font-bold text-slate-700 dark:text-slate-300">Target</label>
                    <input type="search" id="dk-cari" placeholder="Cari..." class="w-40 px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div id="dk-target" class="max-h-52 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 divide-y divide-slate-100 dark:divide-slate-800"></div>
                <p id="dk-target-info" class="text-[11px] text-slate-500 dark:text-slate-400"></p>
            </div>

            <div id="dk-blok-nilai" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div id="dk-blok-jenis" class="space-y-1">
                    <label for="dk-jenis" class="text-xs font-bold text-slate-700 dark:text-slate-300">Cara potongan</label>
                    <select id="dk-jenis" class="<?= $kelas_input ?>">
                        <option value="persen">Persen (%)</option>
                        <option value="nominal">Nominal (Rp per porsi)</option>
                        <option value="harga_pas">Harga pas (Rp per porsi)</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label id="dk-nilai-label" for="dk-nilai" class="text-xs font-bold text-slate-700 dark:text-slate-300">Nilai</label>
                    <input type="text" inputmode="decimal" id="dk-nilai" placeholder="0" class="<?= $kelas_input ?>" data-rupiah>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label for="dk-mulai" class="text-xs font-bold text-slate-700 dark:text-slate-300">Mulai <span class="font-normal text-slate-400">(kosong = langsung)</span></label>
                    <input type="datetime-local" id="dk-mulai" class="<?= $kelas_input ?>">
                </div>
                <div class="space-y-1">
                    <label for="dk-selesai" class="text-xs font-bold text-slate-700 dark:text-slate-300">Selesai <span class="font-normal text-slate-400">(kosong = tanpa batas)</span></label>
                    <input type="datetime-local" id="dk-selesai" class="<?= $kelas_input ?>">
                </div>
            </div>

            <div class="space-y-1">
                <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Hari berlaku <span class="font-normal text-slate-400">(tidak ada yang dipilih = setiap hari)</span></span>
                <div id="dk-hari" class="flex flex-wrap gap-1.5">
                    <?php foreach ($nama_hari as $n => $lbl): ?>
                    <label class="cursor-pointer"><input type="checkbox" value="<?= (int)$n ?>" class="peer sr-only dk-hari-cek"><span class="inline-block px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-600 dark:text-slate-300 peer-checked:bg-indigo-600 peer-checked:text-white peer-checked:border-indigo-600 transition"><?= $h($lbl) ?></span></label>
                    <?php endforeach; ?>
                </div>
                <div class="flex gap-2 text-[11px]">
                    <button type="button" onclick="pilihHari([6,7])" class="text-indigo-600 dark:text-indigo-400 font-semibold hover:underline">Akhir pekan</button>
                    <button type="button" onclick="pilihHari([1,2,3,4,5])" class="text-indigo-600 dark:text-indigo-400 font-semibold hover:underline">Hari kerja</button>
                    <button type="button" onclick="pilihHari([])" class="text-slate-500 hover:underline">Setiap hari</button>
                </div>
            </div>

            <div id="dk-contoh" class="hidden p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900 text-xs text-indigo-800 dark:text-indigo-200"></div>
            <p id="dk-pesan" class="hidden text-xs font-semibold rounded-lg px-3 py-2" role="alert"></p>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="tutupDiskon()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 transition">Batal</button>
                <button type="submit" id="dk-simpan" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md transition disabled:opacity-60">Simpan Promo</button>
            </div>
        </form>
    </div>
</div>

<div id="dkToast" role="status" aria-live="polite"
     class="fixed top-5 right-5 z-[130] max-w-[90vw] bg-slate-900 text-white px-4 py-3 rounded-xl shadow-xl text-xs font-medium transform -translate-y-[200%] transition-transform duration-300 flex items-center gap-2">
    <i id="dkToastIkon" class="fa-solid fa-circle-check text-emerald-400"></i><span id="dkToastPesan">Notifikasi</span>
</div>

<script>
window.DISKON_CFG = {
    tokoId: <?= (int)$active_toko_id ?>,
    csrf: <?= json_encode($csrf) ?>,
    endpoint: <?= json_encode($base_proyek . '/process/transaksi/diskon_process.php') ?>,
    opsi: <?= json_encode($opsi, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
    jenis: <?= json_encode(array_map(static fn (array $k): array => ['judul' => $k[1], 'contoh' => $k[3]], $jenis_kartu), JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="<?= $h($base_proyek) ?>/assets/js/halaman-owner/diskon.js?v=<?= (int)$js_versi ?>"></script>

<?php
require_once __DIR__ . '/../../../../include/halaman-owner/footer.php';
