<?php
// pages/halaman-autentifikasi/verify_otp.php
// Lupa sandi, langkah 2: masukkan kode OTP 6 digit.
// Data tujuan (sudah disamarkan) dan status tahap berasal dari sesi server, bukan dari URL.
require_once __DIR__ . '/../../config/koneksi.php'; // memulai sesi
require_once __DIR__ . '/../../app/autoload.php';

$tahap = \App\Http\Sesi::lupaSandi();
$tersamar = isset($tahap['tersamar']) ? (string)$tahap['tersamar'] : '';
$ada_tahap = $tersamar !== '';
?>
<!DOCTYPE html>
<html lang="id" class="light" id="html-root">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi OTP - RINFIS</title>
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

    <div class="w-full max-w-md bg-white/85 dark:bg-slate-900/90 backdrop-blur-xl border border-indigo-100 dark:border-slate-800 shadow-2xl shadow-indigo-100/50 dark:shadow-none rounded-3xl p-8 sm:p-10 relative overflow-hidden">

        <div class="text-center mb-8">
            <a href="../halaman-landing-pages/index.html" class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-white dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 shadow-lg mb-4 hover:scale-105 transition-transform overflow-hidden p-2">
                <img src="../../assets/img/logo/rinfisunguawal.png" alt="Logo RINFIS" class="w-full h-full object-contain" onerror="this.src='https://via.placeholder.com/48'">
            </a>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Verifikasi OTP</h1>

            <?php if ($ada_tahap): ?>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-2">
                    Masukkan 6 digit kode verifikasi yang dikirim ke
                    <span class="font-semibold text-slate-700 dark:text-slate-300"><?= htmlspecialchars($tersamar, ENT_QUOTES, 'UTF-8') ?></span>
                </p>
                <p class="text-xs text-slate-400 dark:text-slate-500 mt-1.5">Belum masuk? Periksa juga folder Spam atau Promosi.</p>
            <?php endif; ?>
        </div>

        <?php if (!$ada_tahap): ?>
            <div class="text-center text-sm text-slate-600 dark:text-slate-300 space-y-4">
                <p>Tidak ada permintaan lupa sandi yang sedang berjalan.</p>
                <a href="forgot_password.php" class="inline-block text-indigo-600 dark:text-indigo-400 font-semibold hover:underline">Mulai dari awal</a>
            </div>
        <?php else: ?>

            <div id="alert-box" class="hidden mb-4 p-3.5 rounded-xl text-xs font-semibold text-center transition-all duration-300"></div>

            <form id="otp-form" class="space-y-6">
                <div class="flex justify-between gap-2" id="otp-container">
                    <?php for ($i = 0; $i < 6; $i++): ?>
                        <input type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="1" data-index="<?= $i ?>" class="otp-input w-12 h-12 text-center text-xl font-bold bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 dark:focus:ring-indigo-400 dark:focus:border-indigo-400 outline-none transition-all" required>
                    <?php endfor; ?>
                </div>

                <button type="submit" id="submit-btn" class="w-full py-3 px-4 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl shadow-lg shadow-indigo-600/20 transition-all disabled:opacity-70">
                    Verifikasi Sekarang
                </button>
            </form>

            <div class="text-center mt-6 text-sm text-slate-500 dark:text-slate-400">
                Tidak menerima kode?
                <span id="resend-timer">Kirim ulang dalam <span id="countdown" class="font-semibold text-slate-700 dark:text-slate-300">00:45</span></span>
                <a href="#" id="resend-link" class="hidden text-indigo-600 dark:text-indigo-400 font-semibold hover:underline">Kirim Ulang</a>
            </div>

        <?php endif; ?>

        <div class="text-center mt-4">
            <a href="forgot_password.php" class="text-xs font-medium text-slate-500 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition inline-flex items-center gap-1.5">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    <?php if ($ada_tahap): ?>
    <script>
        const inputs = Array.from(document.querySelectorAll('.otp-input'));
        const form = document.getElementById('otp-form');
        const submitBtn = document.getElementById('submit-btn');
        const alertBox = document.getElementById('alert-box');
        const resendTimer = document.getElementById('resend-timer');
        const resendLink = document.getElementById('resend-link');
        const countdown = document.getElementById('countdown');
        const URL_PERIKSA = '../../process/autentifikasi/verify_otp_process.php';
        const URL_KIRIM_ULANG = '../../process/autentifikasi/forgot_password_process.php';
        let timer = null;

        function tampilkan(pesan, sukses) {
            alertBox.className = sukses
                ? 'mb-4 p-3.5 rounded-xl text-xs font-semibold text-center bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800'
                : 'mb-4 p-3.5 rounded-xl text-xs font-semibold text-center bg-red-100 text-red-700 border border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800';
            alertBox.textContent = pesan;
            alertBox.classList.remove('hidden');
        }

        function tandai(kelas) {
            inputs.forEach(i => {
                i.classList.remove('border-emerald-500', 'bg-emerald-50', 'text-emerald-600', 'dark:bg-emerald-950/30', 'border-rose-500', 'bg-rose-50', 'text-rose-600', 'dark:bg-rose-950/30');
                if (kelas) i.classList.add(...kelas);
            });
        }

        function mulaiHitungMundur(detik) {
            clearInterval(timer);
            let sisa = detik;
            const tampil = () => { countdown.textContent = '00:' + String(sisa).padStart(2, '0'); };
            tampil();
            resendTimer.classList.remove('hidden');
            resendLink.classList.add('hidden');
            timer = setInterval(() => {
                sisa -= 1;
                if (sisa <= 0) {
                    clearInterval(timer);
                    resendTimer.classList.add('hidden');
                    resendLink.classList.remove('hidden');
                    return;
                }
                tampil();
            }, 1000);
        }

        async function kirimJson(url, data) {
            const res = await fetch(url, { method: 'POST', body: data });
            const teks = await res.text();
            try {
                return JSON.parse(teks);
            } catch (err) {
                console.error('Respon server mentah:', teks);
                return { success: false, message: 'Respon server tidak valid. Coba lagi.' };
            }
        }

        inputs.forEach((input, index) => {
            input.addEventListener('input', (e) => {
                e.target.value = e.target.value.replace(/\D/g, '').slice(-1);
                tandai(null);
                alertBox.classList.add('hidden');
                if (e.target.value && index < inputs.length - 1) inputs[index + 1].focus();
            });

            input.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && input.value === '' && index > 0) {
                    inputs[index - 1].focus();
                    inputs[index - 1].value = '';
                }
            });

            // Tempel 6 digit sekaligus (dari email) langsung mengisi semua kotak.
            input.addEventListener('paste', (e) => {
                const teks = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6);
                if (!teks) return;
                e.preventDefault();
                teks.split('').forEach((c, k) => { inputs[k].value = c; });
                inputs[Math.min(teks.length, inputs.length - 1)].focus();
            });
        });

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const kode = inputs.map(i => i.value).join('');

            if (kode.length !== 6) {
                tampilkan('Masukkan 6 digit kode.', false);
                return;
            }

            submitBtn.disabled = true;
            const data = new FormData();
            data.append('kode', kode);
            const hasil = await kirimJson(URL_PERIKSA, data);

            if (hasil.success) {
                tandai(['border-emerald-500', 'bg-emerald-50', 'text-emerald-600', 'dark:bg-emerald-950/30']);
                tampilkan(hasil.message, true);
                inputs.forEach(i => { i.disabled = true; });
                submitBtn.classList.add('hidden');
                clearInterval(timer);
                resendTimer.classList.add('hidden');
                resendLink.classList.add('hidden');
                // Kode benar: lanjut ke halaman atur sandi baru.
                setTimeout(() => { window.location.href = hasil.redirect || 'reset-password.php'; }, 1000);
                return;
            }

            tandai(['border-rose-500', 'bg-rose-50', 'text-rose-600', 'dark:bg-rose-950/30']);
            tampilkan(hasil.message, false);
            submitBtn.disabled = false;
        });

        resendLink.addEventListener('click', async (e) => {
            e.preventDefault();
            const data = new FormData();
            data.append('aksi', 'ulang');
            const hasil = await kirimJson(URL_KIRIM_ULANG, data);
            tampilkan(hasil.message, hasil.success);

            // Jawabannya seragam (tidak membedakan jeda / galat), jadi hitung mundur selalu dimulai ulang.
            mulaiHitungMundur(45);
        });

        mulaiHitungMundur(45);
    </script>
    <?php endif; ?>
</body>

</html>
