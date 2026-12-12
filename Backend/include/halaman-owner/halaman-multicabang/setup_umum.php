<?php
    // Fragmen ini hanya boleh dimuat oleh halaman lain, bukan dibuka langsung lewat alamat.
if (count(get_included_files()) === 1) {
    $skrip = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $akar = preg_replace('#/(include|process|pages|app|config)/.*$#', '', $skrip);
    header('Location: ' . $akar . '/pages/halaman-autentifikasi/login.php');
    exit;
}
// include/halaman-owner/halaman-multicabang/setup_umum.php
//
// Kerangka bersama empat halaman SETUP Multi Cabang (03-12-2026): produk.php, akun_pembayaran.php, diskon.php, desain_struk.php.
// Dipakai SETELAH header.php. Menyiapkan: daftar cabang perusahaan, pembantu tampilan, pesan hasil (?status=&msg=), alamat proses
// (process/multicabang/setup_process.php) dan fungsi-fungsi kecil pembuat markup yang dipakai berulang.
// Transaksi dan mutasi kas sengaja tidak ada di halaman-halaman ini (data harian tiap toko).

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$rp = static fn ($n): string => 'Rp ' . number_format((float)$n, 0, ',', '.');

$daftar_toko = [];
$semua_id = [];
$galat = null;

try {
    $daftar_toko = (new \App\Repositories\Toko\TokoRepository($pdo))->milikPerusahaan((int)$perusahaan_id);
    $semua_id = array_map(static fn (array $t): int => (int)$t['id'], $daftar_toko);
} catch (\Throwable $e) {
    error_log('setup multicabang: ' . $e->getMessage());
    $galat = 'Daftar cabang gagal dimuat. Coba muat ulang halaman.';
}

$nama_toko_peta = [];

foreach ($daftar_toko as $t) {
    $nama_toko_peta[(int)$t['id']] = (string)$t['nama_toko'];
}

$status_msg = (string)($_GET['status'] ?? '');
$status_pesan = trim((string)($_GET['msg'] ?? ''));
$aksi_setup = $base_proyek . '/process/multicabang/setup_process.php';
$kelas_input = 'w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500';
$kelas_tombol = 'px-4 h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition inline-flex items-center gap-2 shrink-0';
$kelas_tombol_abu = 'px-4 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition inline-flex items-center gap-2 shrink-0';
$kelas_kartu = 'bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm min-w-0';

/** Spanduk judul halaman + tab antar halaman setup (hanya yang boleh dibuka akun ini). */
function sc_spanduk(string $judul, string $ikon, string $deskripsi, int $jumlah_cabang): void
{
    global $nav_tampil, $base_multi;

    $tab = [
        ['multicabang/produk.php', 'produk.php', 'fa-boxes-stacked', 'Produk & Inventaris'],
        ['multicabang/akun_pembayaran.php', 'akun_pembayaran.php', 'fa-wallet', 'Akun Pembayaran'],
        ['multicabang/diskon.php', 'diskon.php', 'fa-tags', 'Diskon'],
        ['multicabang/desain_struk.php', 'desain_struk.php', 'fa-receipt', 'Desain Struk'],
    ];
    $sekarang = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    ?>
    <nav class="flex gap-1 p-1 rounded-xl bg-slate-100 dark:bg-slate-800 w-fit max-w-full overflow-x-auto" aria-label="Setup cabang">
        <?php foreach ($tab as [$kunci, $berkas, $ikon_tab, $nama_tab]):
            if (isset($nav_tampil) && !$nav_tampil($kunci)) { continue; } ?>
        <a href="<?= htmlspecialchars((string)$base_multi . '/' . $berkas) ?>" class="px-3 h-9 inline-flex items-center gap-2 rounded-lg text-xs font-bold whitespace-nowrap <?= $sekarang === $berkas ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 shadow-sm' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700' ?>">
            <i class="fa-solid <?= $ikon_tab ?>"></i> <?= htmlspecialchars($nama_tab) ?>
        </a>
        <?php endforeach; ?>
    </nav>

    <section class="bg-gradient-to-r from-indigo-900 to-indigo-800 rounded-3xl p-6 sm:p-8 text-white shadow-xl relative overflow-hidden">
        <div class="absolute -right-8 -bottom-10 opacity-10 text-9xl pointer-events-none"><i class="fa-solid <?= htmlspecialchars($ikon) ?>"></i></div>
        <div class="relative z-10 min-w-0">
            <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-white/15 border border-white/20">Multi Cabang &middot; <?= (int)$jumlah_cabang ?> cabang</span>
            <h2 class="text-xl sm:text-3xl font-extrabold tracking-tight mt-2"><?= htmlspecialchars($judul) ?></h2>
            <p class="text-indigo-100 text-xs sm:text-sm mt-1 max-w-3xl"><?= htmlspecialchars($deskripsi) ?></p>
        </div>
    </section>
    <?php
}

/** Pesan hasil operasi (dari ?status=&msg=) dan galat muat. */
function sc_pesan(string $status, string $pesan, ?string $galat, ?string $skema): void
{
    foreach ([[$skema, 'error'], [$galat, 'error'], [($status === 'success' || $status === 'error') ? ($pesan !== '' ? $pesan : ($status === 'error' ? 'Terjadi kesalahan.' : 'Berhasil.')) : null, $status]] as [$teks, $jenis]) {
        if ($teks === null || $teks === '') {
            continue;
        }

        $merah = $jenis === 'error';
        ?>
        <div class="flex items-start gap-3 p-4 rounded-2xl border text-sm <?= $merah
            ? 'border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300'
            : 'border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' ?>" role="alert">
            <i class="fa-solid <?= $merah ? 'fa-circle-exclamation' : 'fa-circle-check' ?> mt-0.5"></i><span class="min-w-0 break-words"><?= htmlspecialchars($teks) ?></span>
        </div>
        <?php
    }
}

/** Kotak centang cabang (name = toko_terpilih[]). $dipilih: 'semua' | 'tidak' | id toko tertentu. */
function sc_cabang(array $daftar_toko, string $nama = 'toko_terpilih[]', $dipilih = 'semua', string $judul = 'Cabang tujuan'): void
{
    ?>
    <div class="space-y-1">
        <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-700 dark:text-slate-300"><?= htmlspecialchars($judul) ?></span>
            <span class="flex gap-2 text-[11px]">
                <button type="button" data-sc-semua="1" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Semua</button>
                <button type="button" data-sc-semua="0" class="font-semibold text-slate-500 hover:underline">Kosongkan</button>
            </span>
        </div>
        <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-2 space-y-1 max-h-36 overflow-y-auto text-xs" data-sc-cabang>
            <?php foreach ($daftar_toko as $t): ?>
            <label class="flex items-center gap-2 cursor-pointer min-w-0">
                <input type="checkbox" name="<?= htmlspecialchars($nama) ?>" value="<?= (int)$t['id'] ?>" <?= ($dipilih === 'semua' || (int)$dipilih === (int)$t['id']) ? 'checked' : '' ?> class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                <span class="truncate text-slate-700 dark:text-slate-200"><?= htmlspecialchars((string)$t['nama_toko']) ?></span>
                <span class="text-[10px] text-slate-400"><?= $t['tipe'] === 'utama' ? 'pusat' : 'cabang' ?></span>
            </label>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

/** Pembuka dan penutup modal standar (isi di antaranya berupa form). */
function sc_modal_awal(string $id, string $judul, string $lebar = 'max-w-md'): void
{
    ?>
    <div id="<?= htmlspecialchars($id) ?>" class="hidden fixed inset-0 z-[90] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm" role="dialog" aria-modal="true">
        <div class="w-full <?= $lebar ?> max-h-[92dvh] flex flex-col bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl">
            <div class="flex items-center justify-between gap-3 p-5 pb-3 border-b border-slate-100 dark:border-slate-800">
                <h4 class="font-extrabold text-slate-900 dark:text-white text-sm sm:text-base"><?= htmlspecialchars($judul) ?></h4>
                <button type="button" data-sc-tutup class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" aria-label="Tutup"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <div class="p-5 overflow-y-auto">
    <?php
}

function sc_modal_akhir(): void
{
    ?>
            </div>
        </div>
    </div>
    <?php
}

/** Tombol kirim + batal untuk bagian bawah form dalam modal. */
function sc_tombol_form(string $label): void
{
    ?>
    <div class="flex justify-end gap-2 pt-2">
        <button type="button" data-sc-tutup class="px-4 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold">Batal</button>
        <button type="submit" class="px-5 h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold"><?= htmlspecialchars($label) ?></button>
    </div>
    <?php
}

/** Kolom tersembunyi umum setiap form: token + modul + aksi. */
function sc_hidden(string $csrf, string $modul, string $aksi): void
{
    ?>
    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
    <input type="hidden" name="modul" value="<?= htmlspecialchars($modul) ?>">
    <input type="hidden" name="aksi" value="<?= htmlspecialchars($aksi) ?>">
    <?php
}
