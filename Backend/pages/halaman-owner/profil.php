<?php
// pages/halaman-owner/profil.php
//
// Profil pengguna (semua peran toko: owner, owner cabang, karyawan; terbuka lewat HalamanService::UMUM).
// Menampilkan data akun, mengubah nama + nomor telepon, dan mengganti kata sandi dengan kode OTP yang dikirim ke
// email akun saat tombol "Kirim OTP" ditekan. Semua perubahan lewat process/pengguna/profil_process.php (JSON, token CSRF).
//
// Email tidak bisa diubah di sini: email adalah identitas login dan tujuan kode OTP.
// Variabel dari header.php: $pdo, $user_id, $user_data, $nama_user, $role_user, $role_label, $initials, $paket_info,
// $toko_list, $nama_toko_aktif, $csrf_akses, $base_proyek.

require_once __DIR__ . '/../../include/halaman-owner/header.php';

$h = static fn ($teks): string => htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');

$profil = null;

try {
    $profil = (new \App\Services\Pengguna\ProfilService($pdo))->ambil($user_id);
} catch (\Throwable $e) {
    error_log('profil: ' . $e->getMessage());
}

$email_profil = (string)($profil['email'] ?? $user_data['email'] ?? '');
$telepon_profil = (string)($profil['no_telepon'] ?? $user_data['no_telepon'] ?? '');
$email_tersamar = $email_profil !== '' ? \App\Services\Autentifikasi\LupaSandiService::samarEmail($email_profil) : '';

$bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$bergabung = '';
$waktu_daftar = !empty($profil['dibuat_pada']) ? strtotime((string)$profil['dibuat_pada']) : false;

if ($waktu_daftar) {
    $bergabung = $bulan[(int)date('n', $waktu_daftar)] . ' ' . date('Y', $waktu_daftar);
}

$ringkas = [];

if ($email_profil !== '') {
    $ringkas[] = $email_profil;
}
if ($telepon_profil !== '') {
    $ringkas[] = $telepon_profil;
}

$info_bergabung = [];

if ($bergabung !== '') {
    $info_bergabung[] = 'Bergabung sejak ' . $bergabung;
}
if ($role_user === 'owner') {
    $info_bergabung[] = 'Mengelola ' . count($toko_list) . ' toko';
} elseif ($nama_toko_aktif !== '') {
    $info_bergabung[] = 'Bertugas di ' . $nama_toko_aktif;
}

$kelas_isian = 'w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3.5 py-3 text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500';
$kelas_terkunci = 'w-full bg-slate-100 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-xl px-3.5 py-3 text-slate-500 dark:text-slate-400 outline-none cursor-not-allowed';
$json_aman = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<main class="flex-1 max-w-5xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10 space-y-8">

    <!-- Kartu profil singkat -->
    <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-sm p-6 sm:p-8 flex flex-col sm:flex-row items-center gap-6">
        <div class="relative">
            <div id="profil-inisial" class="w-24 h-24 sm:w-28 sm:h-28 rounded-full bg-gradient-to-tr from-indigo-600 to-violet-600 text-white flex items-center justify-center font-bold text-3xl sm:text-4xl shadow-xl border-4 border-white dark:border-slate-800">
                <?= $h($initials) ?>
            </div>
            <span class="absolute bottom-1 right-1 w-6 h-6 rounded-full bg-emerald-500 border-2 border-white dark:border-slate-900 flex items-center justify-center text-[10px] text-white" title="Akun Aktif">
                <i class="fa-solid fa-check"></i>
            </span>
        </div>
        <div class="flex-1 min-w-0 text-center sm:text-left space-y-1.5">
            <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                <h2 id="profil-nama-tampil" class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white truncate"><?= $h($nama_user) ?></h2>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-900 mx-auto sm:mx-0">
                    <?php if ($role_user === 'owner'): ?><i class="fa-solid fa-crown mr-1 text-yellow-500"></i><?php else: ?><i class="fa-solid fa-id-badge mr-1"></i><?php endif; ?>
                    <?= $h($role_label) ?>
                </span>
            </div>
            <?php if ($ringkas): ?>
                <p class="text-xs text-slate-500 dark:text-slate-400 break-words"><?= $h(implode(' • ', $ringkas)) ?></p>
            <?php endif; ?>
            <?php if ($info_bergabung): ?>
                <p class="text-xs text-slate-600 dark:text-slate-300 pt-1"><?= $h(implode(' • ', $info_bergabung)) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-8">

        <!-- Form informasi akun -->
        <div class="md:col-span-2 bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-sm p-6 sm:p-8 space-y-6">
            <div class="pb-4 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Informasi Akun</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Perbarui nama dan nomor telepon Anda.</p>
            </div>

            <form id="profil-form" onsubmit="profilSimpan(event)" class="space-y-4 text-xs">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="profilNama" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Nama Lengkap</label>
                        <input type="text" id="profilNama" maxlength="255" value="<?= $h($profil['nama'] ?? $nama_user) ?>" required class="<?= $kelas_isian ?>">
                    </div>
                    <div>
                        <label for="profilEmail" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Alamat Email</label>
                        <input type="email" id="profilEmail" value="<?= $h($email_profil) ?>" readonly tabindex="-1" class="<?= $kelas_terkunci ?>">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="profilPhone" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Nomor Telepon / WhatsApp</label>
                        <input type="text" id="profilPhone" inputmode="tel" maxlength="20" value="<?= $h($telepon_profil) ?>" placeholder="0812-3456-7890" class="<?= $kelas_isian ?>">
                    </div>
                    <div>
                        <label for="profilToko" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Toko Aktif</label>
                        <input type="text" id="profilToko" value="<?= $h($nama_toko_aktif) ?>" readonly tabindex="-1" class="<?= $kelas_terkunci ?>">
                    </div>
                </div>

                <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">
                    Email dipakai untuk masuk dan menerima kode OTP, jadi tidak bisa diubah di sini. Nama dan pengaturan toko diubah lewat menu toko.
                </p>

                <div id="profil-pesan" class="hidden p-3 rounded-xl text-xs font-semibold"></div>

                <div class="pt-2 flex justify-end">
                    <button type="submit" id="profil-simpan-btn" class="px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-md transition flex items-center gap-2 disabled:opacity-70">
                        <i class="fa-solid fa-floppy-disk text-xs"></i> <span>Simpan Perubahan</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Panel kanan -->
        <div class="space-y-6">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-sm p-6 space-y-4">
                <div class="pb-3 border-b border-slate-100 dark:border-slate-800">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Keamanan & Sandi</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Kelola autentikasi sandi akun Anda.</p>
                </div>

                <div class="space-y-2 text-xs">
                    <p class="text-slate-600 dark:text-slate-400 leading-relaxed">
                        Demi keamanan, mengganti sandi memerlukan kode OTP yang dikirim ke email terdaftar<?= $email_tersamar !== '' ? ' (' . $h($email_tersamar) . ')' : '' ?>.
                    </p>
                    <button type="button" onclick="profilModal(true)" class="w-full py-3 rounded-xl bg-slate-900 dark:bg-slate-800 hover:bg-slate-800 dark:hover:bg-slate-700 text-white font-semibold transition shadow-sm mt-2 flex items-center justify-center gap-2">
                        <i class="fa-solid fa-key text-xs"></i> Ganti Sandi Akun
                    </button>
                </div>
            </div>

            <div class="bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900/50 rounded-3xl p-6 space-y-3">
                <div class="flex items-center space-x-3">
                    <div class="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center text-sm shrink-0 shadow-sm">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>
                    <div class="min-w-0">
                        <h4 class="text-xs font-bold text-slate-900 dark:text-white">Paket & Peran</h4>
                        <p class="text-[11px] text-slate-600 dark:text-slate-400 truncate">Paket <?= $h($paket_info['label'] ?? ucfirst((string)$paket_user)) ?> • <?= $h($role_label) ?></p>
                    </div>
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">
                    Peran dan paket diatur oleh owner toko atau admin RINFIS.
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Modal ganti sandi + OTP -->
<div id="passwordModal" class="fixed inset-0 z-[110] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm hidden" role="dialog" aria-modal="true" aria-labelledby="modal-judul">
    <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 sm:p-8 w-full max-w-md max-h-[92vh] overflow-y-auto shadow-2xl border border-slate-200 dark:border-slate-800 space-y-6">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-4">
            <div>
                <h3 id="modal-judul" class="text-base font-bold text-slate-900 dark:text-white">Ganti Kata Sandi</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Masukkan sandi baru beserta kode OTP verifikasi.</p>
            </div>
            <button type="button" onclick="profilModal(false)" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1" aria-label="Tutup">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <form id="sandi-form" onsubmit="profilGantiSandi(event)" class="space-y-4 text-xs">
            <div>
                <label for="modalOldPassword" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Kata Sandi Lama</label>
                <input type="password" id="modalOldPassword" required autocomplete="current-password" maxlength="72" placeholder="••••••••" class="<?= $kelas_isian ?>">
            </div>
            <div>
                <label for="modalNewPassword" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Kata Sandi Baru</label>
                <input type="password" id="modalNewPassword" required minlength="6" maxlength="72" autocomplete="new-password" placeholder="Minimal 6 karakter" class="<?= $kelas_isian ?>">
            </div>
            <div>
                <label for="modalConfirmPassword" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Konfirmasi Sandi Baru</label>
                <input type="password" id="modalConfirmPassword" required maxlength="72" autocomplete="new-password" placeholder="••••••••" class="<?= $kelas_isian ?>">
            </div>
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label for="modalOTPCode" class="block font-semibold text-slate-700 dark:text-slate-300">Kode OTP Verifikasi</label>
                    <button type="button" id="otp-kirim-btn" onclick="profilKirimOtp()" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium disabled:opacity-60 disabled:no-underline disabled:cursor-not-allowed">Kirim OTP</button>
                </div>
                <input type="text" id="modalOTPCode" required inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="Masukkan 6 digit kode OTP" class="<?= str_replace('border-slate-200', 'border-indigo-300', $kelas_isian) ?> tracking-widest font-mono">
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1.5">Kode dikirim ke email akun Anda dan berlaku 5 menit. Cek juga folder Spam.</p>
            </div>

            <div id="sandi-pesan" class="hidden p-3 rounded-xl text-xs font-semibold"></div>

            <div class="pt-3 flex items-center gap-3">
                <button type="button" onclick="profilModal(false)" class="flex-1 py-3 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-semibold transition">
                    Batal
                </button>
                <button type="submit" id="sandi-simpan-btn" class="flex-1 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold shadow-md transition disabled:opacity-70">
                    Verifikasi & Simpan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Toast -->
<div id="profilToast" class="fixed top-5 right-5 z-[120] bg-slate-900 text-white px-4 py-3 rounded-xl shadow-xl text-xs font-medium transform -translate-y-[200%] transition-transform duration-300 flex items-center gap-2 max-w-[90vw]" role="status" aria-live="polite">
    <i id="profilToastIkon" class="fa-solid fa-circle-check text-emerald-400"></i>
    <span id="profilToastPesan"></span>
</div>

<script>
    (function () {
        const URL_PROFIL = <?= json_encode($base_proyek . '/process/pengguna/profil_process.php', $json_aman) ?>;
        const CSRF = <?= json_encode($csrf_akses, $json_aman) ?>;
        let hitungMundur = null;
        let toastTimer = null;

        function el(id) { return document.getElementById(id); }

        async function kirim(aksi, data) {
            const fd = new FormData();
            fd.append('csrf', CSRF);
            fd.append('aksi', aksi);
            Object.keys(data || {}).forEach((k) => fd.append(k, data[k]));

            try {
                const res = await fetch(URL_PROFIL, { method: 'POST', body: fd, credentials: 'same-origin' });
                const teks = await res.text();
                try {
                    return JSON.parse(teks);
                } catch (err) {
                    console.error('Respon server mentah:', teks);
                    return { success: false, message: 'Respon server tidak valid. Coba lagi.' };
                }
            } catch (err) {
                return { success: false, message: 'Tidak bisa terhubung ke server. Periksa koneksi Anda.' };
            }
        }

        function toast(pesan, sukses) {
            const t = el('profilToast');
            el('profilToastPesan').textContent = pesan;
            el('profilToastIkon').className = sukses
                ? 'fa-solid fa-circle-check text-emerald-400'
                : 'fa-solid fa-circle-exclamation text-rose-400';
            t.classList.remove('-translate-y-[200%]');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => t.classList.add('-translate-y-[200%]'), 4000);
        }

        function pesanDi(idKotak, pesan, sukses) {
            const k = el(idKotak);
            k.className = 'p-3 rounded-xl text-xs font-semibold ' + (sukses
                ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800'
                : 'bg-red-100 text-red-700 border border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800');
            k.textContent = pesan;
        }

        function sembunyikan(idKotak) { el(idKotak).classList.add('hidden'); }

        function mulaiHitungMundur(detik) {
            const tombol = el('otp-kirim-btn');
            clearInterval(hitungMundur);
            let sisa = detik;
            tombol.disabled = true;
            tombol.textContent = 'Kirim ulang (' + sisa + 's)';
            hitungMundur = setInterval(() => {
                sisa -= 1;
                if (sisa <= 0) {
                    clearInterval(hitungMundur);
                    tombol.disabled = false;
                    tombol.textContent = 'Kirim OTP';
                    return;
                }
                tombol.textContent = 'Kirim ulang (' + sisa + 's)';
            }, 1000);
        }

        window.profilModal = function (tampil) {
            const m = el('passwordModal');
            if (tampil) {
                m.classList.remove('hidden');
                el('modalOldPassword').focus();
                return;
            }
            m.classList.add('hidden');
            el('sandi-form').reset();
            sembunyikan('sandi-pesan');
        };

        window.profilSimpan = async function (e) {
            e.preventDefault();
            const btn = el('profil-simpan-btn');
            sembunyikan('profil-pesan');
            btn.disabled = true;

            const hasil = await kirim('simpan', {
                nama: el('profilNama').value,
                no_telepon: el('profilPhone').value
            });

            btn.disabled = false;

            if (!hasil.success) {
                pesanDi('profil-pesan', hasil.message, false);
                el('profil-pesan').classList.remove('hidden');
                return;
            }

            if (hasil.nama) {
                el('profilNama').value = hasil.nama;
                el('profil-nama-tampil').textContent = hasil.nama;
                const kata = hasil.nama.trim().split(/\s+/);
                el('profil-inisial').textContent = (kata[0][0] + (kata.length > 1 ? kata[kata.length - 1][0] : '')).toUpperCase();
            }

            toast(hasil.message, true);
        };

        window.profilKirimOtp = async function () {
            const tombol = el('otp-kirim-btn');
            tombol.disabled = true;
            tombol.textContent = 'Mengirim...';
            sembunyikan('sandi-pesan');

            const hasil = await kirim('kirim_otp', {});

            if (hasil.success) {
                pesanDi('sandi-pesan', hasil.message, true);
                el('sandi-pesan').classList.remove('hidden');
                mulaiHitungMundur(hasil.tunggu || 45);
                el('modalOTPCode').focus();
                return;
            }

            pesanDi('sandi-pesan', hasil.message, false);
            el('sandi-pesan').classList.remove('hidden');

            if (hasil.tunggu) {
                mulaiHitungMundur(hasil.tunggu);
            } else {
                tombol.disabled = false;
                tombol.textContent = 'Kirim OTP';
            }
        };

        window.profilGantiSandi = async function (e) {
            e.preventDefault();
            sembunyikan('sandi-pesan');

            const baru = el('modalNewPassword').value;
            const konfirmasi = el('modalConfirmPassword').value;
            const kode = el('modalOTPCode').value.trim();

            if (baru.length < 6) {
                pesanDi('sandi-pesan', 'Kata sandi baru minimal 6 karakter.', false);
                el('sandi-pesan').classList.remove('hidden');
                return;
            }
            if (baru !== konfirmasi) {
                pesanDi('sandi-pesan', 'Konfirmasi sandi baru tidak sesuai!', false);
                el('sandi-pesan').classList.remove('hidden');
                return;
            }
            if (!/^\d{6}$/.test(kode)) {
                pesanDi('sandi-pesan', 'Masukkan 6 digit kode OTP. Tekan "Kirim OTP" bila belum menerimanya.', false);
                el('sandi-pesan').classList.remove('hidden');
                return;
            }

            const btn = el('sandi-simpan-btn');
            btn.disabled = true;

            const hasil = await kirim('ganti_sandi', {
                sandi_lama: el('modalOldPassword').value,
                sandi_baru: baru,
                konfirmasi: konfirmasi,
                kode: kode
            });

            btn.disabled = false;

            if (!hasil.success) {
                pesanDi('sandi-pesan', hasil.message, false);
                el('sandi-pesan').classList.remove('hidden');
                return;
            }

            clearInterval(hitungMundur);
            el('otp-kirim-btn').disabled = false;
            el('otp-kirim-btn').textContent = 'Kirim OTP';
            window.profilModal(false);
            toast(hasil.message, true);
        };

        document.addEventListener('keydown', (ev) => {
            if (ev.key === 'Escape' && !el('passwordModal').classList.contains('hidden')) {
                window.profilModal(false);
            }
        });
    })();
</script>

<?php require_once __DIR__ . '/../../include/halaman-owner/footer.php'; ?>
