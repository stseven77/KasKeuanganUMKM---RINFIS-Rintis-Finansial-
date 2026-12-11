/*
| Logika halaman Feedback Website (pages/halaman-owner/feedback.php), dari desain feedback.html.
| Konfigurasi dari halaman: window.FEEDBACK_WEB_CFG = { endpoint, csrf, min, maks }.
| Rating dipilih lewat tombol 1-5 (bawaan 5); kirim lewat fetch ke process/pengguna/feedback_website_process.php.
*/
(function () {
    'use strict';

    const cfg = window.FEEDBACK_WEB_CFG || {};
    const form = document.getElementById('form-feedback-website');

    if (!form) return;

    const kolomRating = document.getElementById('selectedRating');
    const tombolRating = Array.from(document.querySelectorAll('.rating-btn'));
    const pesan = document.getElementById('feedbackPesan');
    const kategori = document.getElementById('feedbackKategori');
    const hitung = document.getElementById('feedbackHitung');
    const tombolKirim = document.getElementById('feedbackKirim');
    const galat = document.getElementById('feedbackGalat');

    function setRating(nilai) {
        kolomRating.value = String(nilai);

        tombolRating.forEach((btn, idx) => {
            const aktif = (idx + 1) <= nilai;
            btn.classList.toggle('bg-indigo-600', aktif);
            btn.classList.toggle('text-white', aktif);
            btn.classList.toggle('border-indigo-600', aktif);
            btn.classList.toggle('text-slate-600', !aktif);
            btn.classList.toggle('dark:text-slate-300', !aktif);
            btn.setAttribute('aria-pressed', aktif ? 'true' : 'false');
        });
    }

    function perbaruiHitung() {
        if (!hitung) return;
        const n = pesan.value.length;
        hitung.textContent = n + ' / ' + (cfg.maks || 1000);
        hitung.classList.toggle('text-red-500', n > (cfg.maks || 1000));
    }

    function tampilToast(teks, sukses) {
        const t = document.getElementById('toastAlert');
        const m = document.getElementById('toastMsg');
        const ikon = document.getElementById('toastIkon');
        if (!t || !m) { alert(teks); return; }

        m.textContent = teks;
        if (ikon) {
            ikon.className = sukses === false
                ? 'fa-solid fa-circle-exclamation text-red-400'
                : 'fa-solid fa-circle-check text-emerald-400';
        }
        t.classList.remove('translate-y-[-150%]');
        clearTimeout(tampilToast.tunda);
        tampilToast.tunda = setTimeout(() => t.classList.add('translate-y-[-150%]'), 3500);
    }

    function tampilGalat(teks) {
        if (!galat) return;
        galat.textContent = teks || '';
        galat.classList.toggle('hidden', !teks);
    }

    tombolRating.forEach((btn, idx) => btn.addEventListener('click', () => setRating(idx + 1)));
    pesan.addEventListener('input', perbaruiHitung);

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        tampilGalat('');

        const teks = pesan.value.trim();
        if (teks.length < (cfg.min || 5)) {
            tampilGalat('Pesan terlalu singkat. Tulis minimal ' + (cfg.min || 5) + ' karakter.');
            pesan.focus();
            return;
        }

        tombolKirim.disabled = true;
        tombolKirim.classList.add('opacity-60', 'cursor-not-allowed');

        try {
            const fd = new FormData();
            fd.append('aksi', 'kirim');
            fd.append('csrf', cfg.csrf || '');
            fd.append('kategori', kategori.value);
            fd.append('bintang', kolomRating.value);
            fd.append('pesan', teks);

            const res = await fetch(cfg.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
            const data = await res.json();

            if (data.success) {
                tampilToast(data.message || 'Feedback berhasil dikirim. Terima kasih!', true);
                pesan.value = '';
                perbaruiHitung();
                setRating(5);
                // Muat ulang agar "Riwayat masukan Anda" ikut menampilkan kiriman baru.
                setTimeout(() => window.location.reload(), 1200);
                return;
            }

            tampilGalat(data.message || 'Gagal mengirim feedback.');
        } catch (err) {
            tampilGalat('Tidak dapat menghubungi server. Periksa koneksi lalu coba lagi.');
        }

        tombolKirim.disabled = false;
        tombolKirim.classList.remove('opacity-60', 'cursor-not-allowed');
    });

    setRating(5);
    perbaruiHitung();
})();
