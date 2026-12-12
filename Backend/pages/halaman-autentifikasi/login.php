<?php
// pages/halaman-autentifikasi/login.php
require_once __DIR__ . '/../../config/koneksi.php';

// Pengalihan otomatis jika pengguna sudah memiliki sesi terautentikasi. Tujuannya sama dengan saat login
// (HalamanService::beranda): admin -> halaman admin, owner Bisnis / Enterprise -> multi cabang, karyawan -> kasir, dst.
// Dibaca dari database; akun yang sudah hilang / dinonaktifkan atau tanpa halaman tidak dialihkan (formulir login
// tampil) supaya tidak terjadi putaran pengalihan.
if (isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../../app/autoload.php';

    $profil_masuk = (new \App\Repositories\Autentifikasi\UserRepository($pdo))->profilAkses((int)$_SESSION['user_id']);

    if ($profil_masuk && $profil_masuk['status_akun'] !== 'nonaktif') {
        if ($profil_masuk['role'] === 'owner' && empty($profil_masuk['toko_id'])) {
            header("Location: setup.php");
            exit();
        }

        $tujuan_masuk = (new \App\Services\Akses\HalamanService($pdo, dirname(__DIR__, 2)))->beranda($profil_masuk);

        if ($tujuan_masuk !== null) {
            header("Location: ../" . $tujuan_masuk);
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="light" id="html-root">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk & Daftar - RINFIS Kasir Modern</title>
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

        <!-- Header -->
        <div class="text-center mb-8 relative z-10">
            <a href="../halaman-landing-pages/index.html" class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-white dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 shadow-lg mb-4 hover:scale-105 transition-transform overflow-hidden p-2">
                <img src="../../assets/img/logo/rinfisunguawal.png" alt="Logo RINFIS" class="w-full h-full object-contain" onerror="this.src='https://via.placeholder.com/48'">
            </a>
            <h1 id="form-title" class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">Selamat Datang Kembali</h1>
            <p id="form-subtitle" class="text-sm text-slate-500 dark:text-slate-400 mt-1.5">Masuk ke akun RINFIS untuk mengelola tokomu</p>
        </div>

        <!-- Tab Switcher -->
        <div class="flex p-1 bg-indigo-50/80 dark:bg-slate-800 rounded-2xl mb-6 relative z-10 border border-indigo-100/60 dark:border-slate-700/60">
            <button id="tab-login" type="button" onclick="switchMode('login')" class="flex-1 py-2.5 text-xs font-bold rounded-xl transition-all bg-indigo-600 text-white shadow-sm">
                Masuk
            </button>
            <button id="tab-register" type="button" onclick="switchMode('register')" class="flex-1 py-2.5 text-xs font-bold rounded-xl transition-all text-slate-600 dark:text-slate-300 hover:text-indigo-600">
                Daftar Baru
            </button>
        </div>

        <!-- Alert Box -->
        <div id="alert-box" class="hidden mb-4 p-3.5 rounded-xl text-xs font-semibold relative z-10 transition-all duration-300"></div>

        <!-- Form Autentikasi -->
        <form id="auth-form" class="space-y-4 relative z-10">

            <!-- Input Nama Lengkap (Register Only) -->
            <div id="name-field" class="hidden space-y-1.5 transition-all duration-300">
                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider">Nama Lengkap *</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 dark:text-slate-500">
                        <i class="fa-solid fa-user text-sm"></i>
                    </span>
                    <input type="text" id="fullname" name="nama_lengkap" placeholder="cth: Budi Santoso" class="w-full pl-11 pr-4 py-3.5 rounded-xl bg-indigo-50/40 dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 text-slate-900 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-600 transition">
                </div>
            </div>

            <!-- Input No Telepon (Register Only) -->
            <div id="phone-field" class="hidden space-y-1.5 transition-all duration-300">
                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider">No. Telepon / WhatsApp</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 dark:text-slate-500">
                        <i class="fa-solid fa-phone text-sm"></i>
                    </span>
                    <input type="tel" id="phone" name="telepon" placeholder="081234567890" class="w-full pl-11 pr-4 py-3.5 rounded-xl bg-indigo-50/40 dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 text-slate-900 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-600 transition">
                </div>
            </div>

            <!-- Input Email / Identity -->
            <div class="space-y-1.5">
                <label id="identity-label" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider">Email *</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 dark:text-slate-500">
                        <i class="fa-solid fa-envelope text-sm"></i>
                    </span>
                    <input type="text" id="email" name="identity" required placeholder="nama@email.com" class="w-full pl-11 pr-4 py-3.5 rounded-xl bg-indigo-50/40 dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 text-slate-900 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-600 transition">
                </div>
            </div>

            <!-- Input Password -->
            <div class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider">Kata Sandi *</label>
                    <a href="forgot_password.php" id="forgot-link" class="text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline">Lupa sandi?</a>
                </div>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400 dark:text-slate-500">
                        <i class="fa-solid fa-lock text-sm"></i>
                    </span>
                    <input type="password" id="password" name="password" required placeholder="••••••••" class="w-full pl-11 pr-12 py-3.5 rounded-xl bg-indigo-50/40 dark:bg-slate-800 border border-indigo-100 dark:border-slate-700 text-slate-900 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-indigo-600 transition">
                    <button type="button" onclick="togglePassword()" class="absolute inset-y-0 right-0 pr-4 flex items-center text-slate-400 hover:text-indigo-600 focus:outline-none">
                        <i id="eye-icon" class="fa-solid fa-eye text-sm"></i>
                    </button>
                </div>
            </div>

            <button type="submit" id="submit-btn" class="w-full mt-2 py-4 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm shadow-lg transition-all flex items-center justify-center space-x-2">
                <span id="btn-text">Masuk ke Dashboard</span>
                <i id="btn-icon" class="fa-solid fa-arrow-right text-xs"></i>
            </button>
        </form>

        <div class="mt-8 text-center relative z-10 border-t border-indigo-50 dark:border-slate-800 pt-6">
            <a href="../halaman-landing-pages/index.html" class="text-xs font-semibold text-slate-500 dark:text-slate-400 hover:text-indigo-600 transition flex items-center justify-center gap-1.5">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Beranda RINFIS
            </a>
        </div>
    </div>

    <script>
        let currentMode = 'login';

        window.addEventListener('DOMContentLoaded', () => {
            const urlParams = new URLSearchParams(window.location.search);
            const emailParam = urlParams.get('email');
            if (emailParam) {
                switchMode('register');
                document.getElementById('email').value = emailParam; // sudah ter-decode oleh URLSearchParams
            }
        });

        function switchMode(mode) {
            currentMode = mode;
            const tabLogin = document.getElementById('tab-login');
            const tabRegister = document.getElementById('tab-register');
            const nameField = document.getElementById('name-field');
            const phoneField = document.getElementById('phone-field');
            const formTitle = document.getElementById('form-title');
            const formSubtitle = document.getElementById('form-subtitle');
            const btnText = document.getElementById('btn-text');
            const forgotLink = document.getElementById('forgot-link');
            const alertBox = document.getElementById('alert-box');
            const identityLabel = document.getElementById('identity-label');

            alertBox.classList.add('hidden');

            if (mode === 'login') {
                tabLogin.className = "flex-1 py-2.5 text-xs font-bold rounded-xl transition-all bg-indigo-600 text-white shadow-sm";
                tabRegister.className = "flex-1 py-2.5 text-xs font-bold rounded-xl transition-all text-slate-600 dark:text-slate-300 hover:text-indigo-600";
                nameField.classList.add('hidden');
                phoneField.classList.add('hidden');
                identityLabel.textContent = "Email *";
                formTitle.textContent = "Selamat Datang Kembali";
                formSubtitle.textContent = "Masuk ke akun RINFIS untuk mengelola tokomu";
                btnText.textContent = "Masuk ke Dashboard";
                forgotLink.style.display = "block";
            } else {
                tabRegister.className = "flex-1 py-2.5 text-xs font-bold rounded-xl transition-all bg-indigo-600 text-white shadow-sm";
                tabLogin.className = "flex-1 py-2.5 text-xs font-bold rounded-xl transition-all text-slate-600 dark:text-slate-300 hover:text-indigo-600";
                nameField.classList.remove('hidden');
                phoneField.classList.remove('hidden');
                identityLabel.textContent = "Alamat Email *";
                formTitle.textContent = "Buat Akun RINFIS";
                formSubtitle.textContent = "Mulai kelola tokomu dengan mudah dan gratis";
                btnText.textContent = "Daftar Sekarang";
                forgotLink.style.display = "none";
            }
        }

        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eye-icon');
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                eyeIcon.classList.remove('fa-eye');
                eyeIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                eyeIcon.classList.remove('fa-eye-slash');
                eyeIcon.classList.add('fa-eye');
            }
        }

        document.getElementById('auth-form').addEventListener('submit', async function(e) {
            e.preventDefault();

            const btn = document.getElementById('submit-btn');
            const btnText = document.getElementById('btn-text');
            const btnIcon = document.getElementById('btn-icon');
            const alertBox = document.getElementById('alert-box');

            alertBox.classList.add('hidden');

            const fullnameVal = document.getElementById('fullname').value.trim();
            const phoneVal    = document.getElementById('phone').value.trim();
            const emailVal    = document.getElementById('email').value.trim();
            const passwordVal = document.getElementById('password').value;

            if (currentMode === 'register' && (!fullnameVal || !emailVal || !passwordVal)) {
                alertBox.className = "mb-4 p-3.5 rounded-xl text-xs font-semibold bg-red-100 text-red-700 border border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800";
                alertBox.textContent = "Harap isi Nama Lengkap, Email, dan Password!";
                alertBox.classList.remove('hidden');
                return;
            }

            btn.disabled = true;
            const originalText = btnText.textContent;
            btnText.textContent = 'Memproses...';
            btnIcon.className = 'fa-solid fa-spinner fa-spin text-xs';

            const payload = new FormData();
            payload.append('nama_lengkap', fullnameVal);
            payload.append('nama', fullnameVal);
            payload.append('telepon', phoneVal);
            payload.append('identity', emailVal);
            payload.append('email', emailVal);
            payload.append('password', passwordVal);

            // Alokasi endpoint yang tepat
            const targetUrl = (currentMode === 'login') 
                ? '../../process/autentifikasi/login_process.php' 
                : '../../process/autentifikasi/register_process.php';

            try {
                const response = await fetch(targetUrl, {
                    method: 'POST',
                    body: payload
                });

                const rawText = await response.text();
                let result;

                try {
                    result = JSON.parse(rawText);
                } catch (err) {
                    console.error("Respon Server Mentah:", rawText);
                    alertBox.className = "mb-4 p-3.5 rounded-xl text-xs font-semibold bg-red-100 text-red-700 border border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800";
                    alertBox.innerHTML = "<b>Error Server:</b> " + rawText.substring(0, 200);
                    alertBox.classList.remove('hidden');
                    return;
                }

                if (result.success) {
                    alertBox.className = "mb-4 p-3.5 rounded-xl text-xs font-semibold bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-300 dark:border-emerald-800";
                    alertBox.textContent = result.message || "Berhasil!";
                    alertBox.classList.remove('hidden');

                    setTimeout(() => {
                        window.location.replace(result.redirect);
                    }, 1000);
                } else {
                    alertBox.className = "mb-4 p-3.5 rounded-xl text-xs font-semibold bg-red-100 text-red-700 border border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800";
                    alertBox.textContent = result.message || "Gagal memproses permintaan.";
                    alertBox.classList.remove('hidden');
                }

            } catch (err) {
                console.error(err);
                alertBox.className = "mb-4 p-3.5 rounded-xl text-xs font-semibold bg-red-100 text-red-700 border border-red-200 dark:bg-red-900/30 dark:text-red-300 dark:border-red-800";
                alertBox.textContent = "Gagal terhubung ke server.";
                alertBox.classList.remove('hidden');
            } finally {
                btn.disabled = false;
                btnText.textContent = originalText;
                btnIcon.className = 'fa-solid fa-arrow-right text-xs';
            }
        });
    </script>
</body>
</html>