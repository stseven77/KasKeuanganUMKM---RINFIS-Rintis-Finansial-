// assets/js/halaman-owner/perusahaan.js
// Halaman Perusahaan (pages/halaman-owner/halaman-multicabang/perusahaan.php): simpan detail dan logo perusahaan. Semua permintaan ke process/perusahaan/perusahaan_process.php
// (PerusahaanController) dengan token CSRF; aturan dan izin diputuskan SERVER, skrip ini hanya tampilan.
(function () {
    'use strict';

    const cfg = window.PERUSAHAAN_CFG || {};
    const $ = (id) => document.getElementById(id);

    function tampil(el, teks, galat) {
        if (!el) return;
        el.textContent = teks;
        el.className = 'text-xs font-semibold rounded-lg px-3 py-2 ' + (galat
            ? 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300'
            : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300');
    }

    async function kirim(data) {
        const res = await fetch(cfg.endpoint, { method: 'POST', body: data, credentials: 'same-origin' });
        return res.json();
    }

    // ---------- logo: pratinjau + pemeriksaan cepat (server tetap memeriksa isi berkas)
    const inputLogo = $('p-logo');
    if (inputLogo) {
        inputLogo.addEventListener('change', () => {
            const f = inputLogo.files && inputLogo.files[0];
            const img = $('p-logo-pratinjau');
            const ikon = $('p-logo-ikon');
            if (!f) return;
            if (['image/jpeg', 'image/png', 'image/webp'].indexOf(f.type) === -1) {
                tampil($('p-pesan'), 'Format logo harus JPG, PNG, atau WebP.', true); inputLogo.value = ''; return;
            }
            if (f.size > 2097152) {
                tampil($('p-pesan'), 'Ukuran logo maksimal 2 MB.', true); inputLogo.value = ''; return;
            }
            img.src = URL.createObjectURL(f);
            img.classList.remove('hidden');
            if (ikon) ikon.classList.add('hidden');
            const hapus = $('p-hapus-logo');
            if (hapus) hapus.checked = false;
        });
    }

    // ---------- detail perusahaan
    const formPerusahaan = $('form-perusahaan');
    if (formPerusahaan) {
        formPerusahaan.addEventListener('submit', async (e) => {
            e.preventDefault();
            const tombol = $('p-simpan');
            tombol.disabled = true;
            try {
                const hasil = await kirim(new FormData(formPerusahaan));
                tampil($('p-pesan'), hasil.message || (hasil.success ? 'Tersimpan.' : 'Gagal menyimpan.'), !hasil.success);
                if (hasil.success) { setTimeout(() => window.location.reload(), 700); return; }
            } catch (err) {
                tampil($('p-pesan'), 'Koneksi bermasalah. Coba lagi.', true);
            }
            tombol.disabled = false;
        });
    }
})();
