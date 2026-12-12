<?php
// pages/halaman-owner/halaman-toko/operasional/toko.php
//
// Pengaturan Toko (21-11-2026) untuk toko aktif:
//   1. Detail toko (nama, telepon, status operasional, jam buka / tutup, alamat). Dipindah ke sini dari tab "Edit Active" di
//      modal pilih toko. Yang boleh mengubah: owner, owner cabang, dan penjaga pusat (aturan server: AksesService::alasanUbahTokoDitolak,
//      dipakai TokoController); akun lain yang diberi halaman ini hanya melihat.
//   2. Unduh laporan toko (Excel / PDF) lewat modal bersama.
//
// Isolasi toko: semua data memakai toko aktif $active_toko_id yang sudah divalidasi header.php.

require_once __DIR__ . '/../../../../include/halaman-owner/header.php';

if (!$active_toko_id) {
    echo "<script>alert('Silakan pilih toko terlebih dahulu!'); window.location.href='../dashboard.php';</script>";
    exit;
}

$h = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$flash_status = in_array($_GET['status'] ?? '', ['success', 'error'], true) ? $_GET['status'] : '';
$flash_pesan = $flash_status !== '' ? mb_substr(trim((string)($_GET['msg'] ?? '')), 0, 200) : '';

$boleh_ubah_detail = in_array($role_user, ['owner', 'owner_cabang', 'penjaga_pusat'], true);
$aksi_toko = $base_proyek . '/process/toko/toko_process.php';
$kembali = (string)($_SERVER['REQUEST_URI'] ?? '');

$label_status = ['aktif' => 'Aktif', 'tutup_sementara' => 'Tutup Sementara', 'maintanence' => 'Maintenance', 'tidak_aktif' => 'Tidak Aktif'];
$warna_status = [
    'aktif' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300',
    'tutup_sementara' => 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300',
    'maintanence' => 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300',
    'tidak_aktif' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
];
$status_toko = (string)($active_toko['status_operasional'] ?? 'aktif');
$jam_buka = substr((string)($active_toko['jam_buka'] ?? '08:00'), 0, 5);
$jam_tutup = substr((string)($active_toko['jam_tutup'] ?? '22:00'), 0, 5);

$kelas_input = 'w-full px-3.5 py-2 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-xs sm:text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:opacity-70';
?>
    <main class="flex-1 max-w-5xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6 min-w-0">

        <?php if ($flash_pesan !== ''): ?>
        <div id="flash" class="flex items-start gap-3 p-4 rounded-2xl border text-sm <?= $flash_status === 'success'
            ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-900 text-emerald-700 dark:text-emerald-300'
            : 'bg-red-50 dark:bg-red-950/40 border-red-200 dark:border-red-900 text-red-700 dark:text-red-300' ?>" role="status">
            <i class="fa-solid <?= $flash_status === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?> mt-0.5"></i>
            <span class="flex-1"><?= $h($flash_pesan) ?></span>
            <button type="button" onclick="document.getElementById('flash').remove()" class="text-current opacity-60 hover:opacity-100" aria-label="Tutup"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <?php endif; ?>

        <!-- Ringkasan toko + unduh laporan -->
        <section class="bg-gradient-to-r from-indigo-900 to-indigo-800 rounded-3xl p-6 sm:p-8 text-white shadow-xl flex flex-col md:flex-row md:items-center justify-between gap-5 relative overflow-hidden">
            <div class="absolute -right-8 -bottom-10 opacity-10 text-9xl pointer-events-none"><i class="fa-solid fa-sliders"></i></div>
            <div class="relative z-10 min-w-0">
                <div class="flex flex-wrap items-center gap-2 mb-2">
                    <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-white/15 border border-white/20"><?= ($active_toko['tipe'] ?? '') === 'utama' ? 'Toko Utama' : 'Cabang' ?></span>
                    <span class="text-[10px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full <?= $warna_status[$status_toko] ?? $warna_status['aktif'] ?>"><?= $h($label_status[$status_toko] ?? $status_toko) ?></span>
                </div>
                <h2 class="text-xl sm:text-3xl font-extrabold tracking-tight truncate"><?= $h($nama_toko_aktif) ?></h2>
                <p class="text-indigo-100 text-xs sm:text-sm mt-1">Atur detail toko dan unduh laporan toko ini.</p>
            </div>
            <div class="relative z-10 flex flex-wrap gap-2 shrink-0">
                <button type="button" onclick="bukaModalLaporan('xlsx')" class="px-4 py-2.5 bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs font-semibold rounded-xl backdrop-blur-md transition flex items-center gap-2">
                    <i class="fa-solid fa-file-excel text-emerald-400"></i> Unduh Excel
                </button>
                <button type="button" onclick="bukaModalLaporan('pdf')" class="px-4 py-2.5 bg-white text-indigo-900 hover:bg-indigo-50 text-xs font-bold rounded-xl shadow-lg transition flex items-center gap-2">
                    <i class="fa-solid fa-file-pdf text-red-500"></i> Cetak PDF
                </button>
            </div>
        </section>

        <!-- 1. DETAIL TOKO -->
        <section id="detail" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-5 sm:p-6 min-w-0">
            <div class="flex items-start justify-between gap-3 mb-4">
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2"><i class="fa-solid fa-store text-indigo-600"></i> Detail Toko</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Nama, kontak, jam operasional, dan status toko yang sedang aktif.</p>
                </div>
            </div>

            <?php if (!$boleh_ubah_detail): ?>
            <div class="mb-4 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300">
                <i class="fa-solid fa-lock mr-1.5 text-slate-400"></i> Hanya owner, owner cabang, dan penjaga pusat yang dapat mengubah detail toko. Anda dapat melihatnya dan mengatur target di bawah.
            </div>
            <?php endif; ?>

            <form method="POST" action="<?= $h($aksi_toko) ?>" class="space-y-4">
                <input type="hidden" name="action_toko" value="edit_toko">
                <input type="hidden" name="kembali" value="<?= $h($kembali) ?>">
                <input type="hidden" name="toko_id" value="<?= (int)$active_toko_id ?>">
                <fieldset <?= $boleh_ubah_detail ? '' : 'disabled' ?> class="grid grid-cols-1 md:grid-cols-2 gap-4 min-w-0">
                    <div class="space-y-1 md:col-span-2">
                        <label for="toko-nama" class="text-xs font-bold text-slate-700 dark:text-slate-300">Nama Toko</label>
                        <input type="text" id="toko-nama" name="nama_toko" value="<?= $h($active_toko['nama_toko'] ?? '') ?>" maxlength="255" required class="<?= $kelas_input ?>">
                    </div>
                    <div class="space-y-1">
                        <label for="toko-telepon" class="text-xs font-bold text-slate-700 dark:text-slate-300">Telepon</label>
                        <input type="text" id="toko-telepon" name="telepon" value="<?= $h($active_toko['telepon'] ?? '') ?>" maxlength="20" class="<?= $kelas_input ?>">
                    </div>
                    <div class="space-y-1">
                        <label for="toko-status" class="text-xs font-bold text-slate-700 dark:text-slate-300">Status Operasional</label>
                        <select id="toko-status" name="status_operasional" class="<?= $kelas_input ?>">
                            <?php foreach ($label_status as $nilai => $label): ?>
                            <option value="<?= $h($nilai) ?>" <?= $status_toko === $nilai ? 'selected' : '' ?>><?= $h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="toko-buka" class="text-xs font-bold text-slate-700 dark:text-slate-300">Jam Buka</label>
                        <input type="time" id="toko-buka" name="jam_buka" value="<?= $h($jam_buka) ?>" class="<?= $kelas_input ?>">
                    </div>
                    <div class="space-y-1">
                        <label for="toko-tutup" class="text-xs font-bold text-slate-700 dark:text-slate-300">Jam Tutup</label>
                        <input type="time" id="toko-tutup" name="jam_tutup" value="<?= $h($jam_tutup) ?>" class="<?= $kelas_input ?>">
                    </div>
                    <div class="space-y-1 md:col-span-2">
                        <label for="toko-alamat" class="text-xs font-bold text-slate-700 dark:text-slate-300">Alamat</label>
                        <textarea id="toko-alamat" name="alamat" rows="2" class="<?= $kelas_input ?>"><?= $h($active_toko['alamat'] ?? '') ?></textarea>
                    </div>
                </fieldset>
                <?php if ($boleh_ubah_detail): ?>
                <div class="flex justify-end">
                    <button type="submit" class="w-full sm:w-auto px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md transition active:scale-95">
                        <i class="fa-solid fa-check mr-1"></i> Simpan Detail Toko
                    </button>
                </div>
                <?php endif; ?>
            </form>
        </section>


    </main>

<?php
$laporan_mode = 'toko';
$laporan_toko_id = (int)$active_toko_id;
$laporan_toko_nama = $nama_toko_aktif;
require __DIR__ . '/../../../../include/halaman-owner/modal_laporan.php';
?>
    <script>
        // Buang ?status=&msg= dari alamat supaya pesan tidak muncul lagi saat halaman dimuat ulang.
        if (window.history.replaceState && /[?&](status|msg)=/.test(window.location.search)) {
            const u = new URL(window.location.href);
            u.searchParams.delete('status'); u.searchParams.delete('msg');
            window.history.replaceState({}, '', u.pathname + (u.search || '') + (u.hash || ''));
        }
    </script>
<?php require_once __DIR__ . '/../../../../include/halaman-owner/footer.php'; ?>
