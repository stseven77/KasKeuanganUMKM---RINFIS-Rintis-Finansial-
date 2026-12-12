<?php
// pages/halaman-autentifikasi/reset-password.php
// Lupa sandi, langkah 3: atur sandi baru. Hanya bisa dibuka setelah kode OTP dibenarkan di verify_otp.php
// (tanda ada di sesi server, berlaku 10 menit, sekali pakai). Prosesnya: process/autentifikasi/reset_password_process.php.
require_once __DIR__ . '/../../config/koneksi.php'; // memulai sesi
require_once __DIR__ . '/../../app/autoload.php';

$boleh_atur = \App\Http\Sesi::userLupaSandiTerverifikasi() > 0;
?>
<!DOCTYPE html>
<html lang="id" class="light" id="html-root">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atur Sandi Baru - RINFIS Kasir Modern</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/mobile.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        tailwind.config = { darkMode: 'class' }
    </script>
    <style> body { font-family: 'Inter', sans-serif; } </style>
</head>

<body class="bg-gradient-to-br from-indigo-50 via-purple-50 to-white dark:from-slate-950 dark:via-slate-900 dark:to-slate-900 text-slate-800 dark:text-slate-100 antialiased min-h-screen flex items-center justify-center p-4 sm:p-6 transition-colors duration-300">

    <div class="w-full max-w-md bg-white/85 dark:bg-slate-900/90 backdrop-blur-xl border border-indigo-100 dark:border-slate-800 shadow-2xl shadow-indigo-100/50 dark:shadow-none rounded-3xl p-8 sm:p-10 relative overflow-hidden transition-all duration-500">

        <div class="absolute -top-24 -right-24 w-48 h-48 bg-purple-400/20 dark:bg-purple-900/20 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-24 -left-24 w-48 h-48 bg-indigo-400/20 dark:bg-indigo-900/20 rounded-full blur-3xl pointer-events-none"></div>

        <div class="text-center mb-8 relative z-10">
            <a href="../halaman-landing-pages/index.html" class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-white dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 shadow-lg mb-4 hover:scale-105 transition-transform overflow-hidden p-2">
                <img src="../../assets/img/logo/rinfisunguawal.png" alt="Logo RINFIS" class="w-full h-full object-contain" onerror="this.src='https://via.placeholder.com/48'">
            </a>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">Atur Sandi Baru</h1>
            <?php if ($boleh_atur): ?>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1.5 leading-relaxed">Silakan masukkan kata sandi baru untuk akunmu. Pastikan kata sandimu kuat.</p>
            <?php endif; ?>
        </div>

        <?php if (!$boleh_atur): ?>
            <div class="text-center text-sm text-slate-600 dark:text-slate-300 space-y-4 relative z-10">
                <p>Sesi atur sandi tidak ditemukan atau sudah berakhir. Verifikasi kode OTP dulu untuk melanjutkan.</p>
                <a href="forgot_password.php" class="inline-block text-indigo-600 dark:text-indigo-400 font-semibold hover:underline">Mulai dari awal</a>
            </div>
        <?php else: ?>

            <div id="alert-box" class="hidden mb-4 p-3.5 rounded-xl text-xs font-semibold text-center relative z-10 transition-all duration-300"></div>

            <form id="reset-form" class="space-y-4 relative z-10">

                <div class="space-y-1.5">
                    <label for="sandi-baru" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider">Kata Sandi Baru</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 dark:text-slate-500">
                            <i class="fa-solid fa-lock text-sm"></i>
                        </span>
                        <input type="password" id="sandi-baru" required minlength="6" maxlength="72" autocomplete="new-password" placeholder="Minimal 6 karakter" class="w-full pl-11 pr-12 py-3.5 rounded-xl bg-indigo-50/40 dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 text-slate-900 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-600 focus:bg-white dark:focus:bg-slate-800 transition">
                        <button type="button" onclick="togglePassword('sandi-baru', 'eye-icon-1')" class="absolute inset-y-0 right-0 pr-4 flex items-center text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 focus:outline-none" aria-label="Tampilkan atau sembunyikan kata sandi">
                            <i id="eye-icon-1" class="fa-solid fa-eye text-sm"></i>
                        </button>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label for="sandi-konfirmasi" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider">Konfirmasi Kata Sandi</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 dark:text-slate-500">
                            <i class="fa-solid fa-lock text-sm"></i>
                        </span>
                        <input type="password" id="sandi-konfirmasi" required maxlength="72" autocomplete="new-password" placeholder="Masukkan ulang sandi baru" class="w-full pl-11 pr-12 py-3.5 rounded-xl bg-indigo-50/40 dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 text-slate-900 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-600 focus:bg-white dark:focus:bg-slate-800 transition">
                        <button type="button" onclick="togglePassword('sandi-konfirmasi', 'eye-icon-2')" class="absolute inset-y-0 right-0 pr-4 flex items-center text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 focus:outline-none" aria-label="Tampilkan atau sembunyikan konfirmasi">
                            <i id="eye-icon-2" class="fa-solid fa-eye text-sm"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" id="submit-btn" class="w-full mt-2 py-4 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm shadow-lg shadow-indigo-200 dark:shadow-none transition-all transform hover:-translate-y-0.5 active:translate-y-0 flex items-center justify-center space-x-2 disabled:opacity-70">
                    <span id="btn-text">Simpan Sandi Baru</span>
                    <i id="btn-icon" class="fa-solid fa-check text-xs"></i>
                </button>
            </form>

        <?php endif; ?>

        <div class="mt-8 text-center relative z-10 border-t border-indigo-50 dark:border-slate-800 pt-6">
            <a href="login.php" class="text-xs font-semibold text-slate-500 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition flex items-center justify-center gap-1.5">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Halaman Masuk
            </a>
        </div>
    </div>

    <?php if ($boleh_atur): ?>
    <script>
        const form = document.getElementById('reset-form');
        const sandiBaru = document.getElementById('sandi-baru');
        const sandiKonfirmasi = document.getElementById('sandi-konfirmasi');
        const submitBtn = document.getElementById('submit-btn');
        const btnText = document.getElementById('btn-text');
        const btnIcon = document.getElementById('btn-icon');
        const alertBox = document.getElementById('alert-box');

        function togglePassword(idIsian, idIkon) {
            const isian = document.getElementById(idIsian);
            const ikon = document.getElementById(idIkon);
            const tampil = isian.type === 'password';
            isian.type = tampil ? 'text' : 'password';
            ikon.classList.toggle('fa-eye', !tampil);
            ikon.classList.toggle('fa-eye-slash', tampil);
        }

        function tampilkan(pesan, sukses) {
            alertBox.className = sukses
                ? 'mb-4 p-3.5 rounded-xl text-xs font-semibold text-center bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800 relative z-10'
                : 'mb-4 p-3.5 rounded-xl text-xs font-semibold text-center bg-red-100 text-red-700 border border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800 relative z-10';
            alertBox.textContent = pesan;
            alertBox.classList.remove('hidden');
        }

        async function kirimJson(url, data) {
            const res = await fetch(url, { method: 'POST', body: data, credentials: 'same-origin' });
            const teks = await res.text();
            try {
                return JSON.parse(teks);
            } catch (err) {
                console.error('Respon server mentah:', teks);
                return { success: false, message: 'Respon server tidak valid. Coba lagi.' };
            }
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            alertBox.classList.add('hidden');

            if (sandiBaru.value.length < 6) {
                tampilkan('Kata sandi minimal harus 6 karakter!', false);
                return;
            }
            if (sandiBaru.value !== sandiKonfirmasi.value) {
                tampilkan('Konfirmasi kata sandi tidak cocok!', false);
                return;
            }

            submitBtn.disabled = true;
            btnIcon.className = 'fa-solid fa-circle-notch fa-spin text-xs';
            btnText.textContent = 'Menyimpan...';

            const data = new FormData();
            data.append('password', sandiBaru.value);
            data.append('konfirmasi', sandiKonfirmasi.value);

            const hasil = await kirimJson('../../process/autentifikasi/reset_password_process.php', data);

            if (hasil.success) {
                tampilkan(hasil.message, true);
                sandiBaru.disabled = true;
                sandiKonfirmasi.disabled = true;
                setTimeout(() => { window.location.href = hasil.redirect || 'login.php'; }, 2000);
                return;
            }

            tampilkan(hasil.message, false);

            // Sesi atur sandi habis: tidak ada gunanya mencoba lagi di halaman ini.
            if (hasil.redirect) {
                setTimeout(() => { window.location.href = hasil.redirect; }, 2500);
                return;
            }

            submitBtn.disabled = false;
            btnIcon.className = 'fa-solid fa-check text-xs';
            btnText.textContent = 'Simpan Sandi Baru';
        });
    </script>
    <?php endif; ?>
</body>

</html>
