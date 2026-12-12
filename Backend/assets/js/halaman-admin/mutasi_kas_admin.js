// assets/js/halaman-admin/mutasi_kas_admin.js
// Halaman admin "Mutasi Kas Admin" (pages/halaman-admin/mutasi_kas_admin.php): riwayat, catat / ubah mutasi manual.
// Endpoint: process/admin/mutasi_kas_admin_process.php (POST + csrf; aksi simpan wajib pin). Mutasi dari Tagihan Admin
// (dari_tagihan) tidak punya tombol Ubah; server menolaknya juga. Konfigurasi dari PHP: window.KEUADM_CFG = { endpoint, csrf, siap }.
(function () {
    const cfg = window.KEUADM_CFG || {};
    const $ = (id) => document.getElementById(id);
    if (!cfg.siap || !$('isi-tabel')) return;

    const F = { jenis: '', q: '', halaman: 1 };
    let DATA = [];
    let SALDO = 0;
    let TOTAL_HAL = 1;

    const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const rp = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
    const waktu = (s) => {
        const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(s || '');
        return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5] : (s || '');
    };

    function toast(teks, galat) {
        const t = $('toast');
        t.textContent = teks;
        t.className = 'fixed bottom-5 right-5 z-[60] max-w-sm px-4 py-3 rounded-xl shadow-lg text-sm font-medium ' +
            (galat ? 'bg-red-600 text-white' : 'bg-gray-900 dark:bg-gray-100 text-white dark:text-gray-900');
        clearTimeout(toast.t);
        toast.t = setTimeout(() => { t.className += ' hidden'; }, 4500);
    }

    async function kirim(data) {
        const fd = new FormData();
        Object.keys(data).forEach((k) => { if (data[k] !== undefined && data[k] !== null) fd.append(k, data[k]); });
        fd.append('csrf', cfg.csrf);
        const res = await fetch(cfg.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
        return res.json();
    }

    function pesan(teks, galat) {
        const p = $('f-pesan');
        p.textContent = teks || '';
        p.className = 'text-xs min-h-[1rem] ' + (galat ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400');
    }

    async function muat() {
        try {
            const r = await kirim({ aksi: 'daftar', jenis: F.jenis, q: F.q, halaman: F.halaman });
            if (!r.success) { $('isi-tabel').innerHTML = '<tr><td colspan="6" class="py-10 text-center text-red-500">' + esc(r.message) + '</td></tr>'; return; }
            DATA = r.baris || [];
            SALDO = Number(r.ringkasan.total_saldo) || 0;
            TOTAL_HAL = r.total_halaman;
            F.halaman = r.halaman;
            $('kartu-saldo').textContent = rp(SALDO);
            $('kartu-masuk').textContent = rp(r.ringkasan.masuk_hari_ini);
            $('kartu-keluar').textContent = rp(r.ringkasan.keluar_hari_ini);
            $('info-halaman').textContent = r.total + ' mutasi · halaman ' + r.halaman + ' dari ' + r.total_halaman;
            $('hal-sebelum').disabled = r.halaman <= 1;
            $('hal-sesudah').disabled = r.halaman >= r.total_halaman;
            gambar();
        } catch (e) {
            $('isi-tabel').innerHTML = '<tr><td colspan="6" class="py-10 text-center text-red-500">Tidak dapat menghubungi server.</td></tr>';
        }
    }

    function gambar() {
        const tb = $('isi-tabel');
        if (!DATA.length) {
            tb.innerHTML = '<tr><td colspan="6" class="py-10 text-center text-gray-400">Belum ada mutasi yang cocok.</td></tr>';
            return;
        }
        tb.innerHTML = DATA.map((m) => {
            const masuk = m.jenis === 'masuk';
            const aksi = m.bisa_ubah
                ? '<button type="button" data-id="' + m.id + '" class="px-2.5 py-1 text-xs font-semibold rounded-lg text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700">Ubah</button>'
                : '<span class="text-gray-400 text-xs" title="Berasal dari Tagihan Admin; koreksi di sana"><i class="fa-solid fa-lock"></i></span>';
            return '<tr class="hover:bg-gray-50/60 dark:hover:bg-gray-700/30">' +
                '<td class="py-3 px-4 whitespace-nowrap"><div>' + waktu(m.tanggal) + '</div><div class="text-[11px] text-gray-400">' + esc(m.kode) + '</div></td>' +
                '<td class="py-3 px-4"><div class="text-gray-800 dark:text-gray-100">' + esc(m.keterangan) + '</div>' + (m.sub ? '<div class="text-[11px] text-gray-400">' + esc(m.sub) + '</div>' : '') + '</td>' +
                '<td class="py-3 px-4 text-gray-500 dark:text-gray-400">' + esc(m.oleh) + '</td>' +
                '<td class="py-3 px-4 text-right whitespace-nowrap text-green-600 dark:text-green-400 font-semibold">' + (masuk ? rp(m.nominal) : '') + '</td>' +
                '<td class="py-3 px-4 text-right whitespace-nowrap text-red-600 dark:text-red-400 font-semibold">' + (masuk ? '' : rp(m.nominal)) + '</td>' +
                '<td class="py-3 px-4 text-center">' + aksi + '</td></tr>';
        }).join('');
    }

    $('filter-jenis').addEventListener('change', (e) => { F.jenis = e.target.value; F.halaman = 1; muat(); });
    let timer = null;
    $('filter-q').addEventListener('input', (e) => { clearTimeout(timer); timer = setTimeout(() => { F.q = e.target.value.trim(); F.halaman = 1; muat(); }, 350); });
    $('hal-sebelum').addEventListener('click', () => { if (F.halaman > 1) { F.halaman--; muat(); } });
    $('hal-sesudah').addEventListener('click', () => { if (F.halaman < TOTAL_HAL) { F.halaman++; muat(); } });

    function buka() { const m = $('modal-form'); m.classList.remove('hidden'); m.classList.add('flex'); }
    function tutup() { const m = $('modal-form'); m.classList.add('hidden'); m.classList.remove('flex'); }

    function bukaForm(m) {
        $('f-id').value = m ? m.id : 0;
        $('form-judul').textContent = m ? 'Ubah Mutasi ' + m.kode : 'Catat Mutasi';
        $('f-jenis').value = m ? m.jenis : 'masuk';
        $('f-nominal').value = m ? Math.round(m.nominal) : '';
        $('f-keterangan').value = m ? m.keterangan : '';
        $('f-saldo').textContent = 'Saldo kas admin saat ini ' + rp(SALDO) + '. Uang keluar tidak boleh membuat saldo negatif.';
        $('f-pin').value = '';
        pesan('');
        buka();
    }

    $('tombol-tambah').addEventListener('click', () => bukaForm(null));
    $('tutup-form').addEventListener('click', tutup);
    $('batal-form').addEventListener('click', tutup);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') tutup(); });

    $('isi-tabel').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-id]');
        if (!b) return;
        const m = DATA.find((x) => x.id === parseInt(b.dataset.id, 10));
        if (m) bukaForm(m);
    });

    $('f-simpan').addEventListener('click', async () => {
        const pin = $('f-pin').value.trim();
        if (!pin) { pesan('Isi PIN admin.', true); return; }
        const tombol = $('f-simpan');
        tombol.disabled = true;
        try {
            const r = await kirim({ aksi: 'simpan', id: $('f-id').value, jenis: $('f-jenis').value, nominal: $('f-nominal').value, keterangan: $('f-keterangan').value, pin: pin });
            if (r.success) { tutup(); toast(r.message); muat(); } else { pesan(r.message || 'Gagal menyimpan.', true); }
        } catch (e) {
            pesan('Tidak dapat menghubungi server.', true);
        }
        tombol.disabled = false;
    });

    muat();
})();
