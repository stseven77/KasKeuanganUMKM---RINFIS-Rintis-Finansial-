/*
|--------------------------------------------------------------------------
| Impor produk & inventaris dari toko lain (modal-impor)
|--------------------------------------------------------------------------
| Markup: include/halaman-owner/halaman-toko/impor_inventaris.php. Konfigurasi: window.IMPOR_CFG {endpoint, tokoId, csrf}.
| GET  ?aksi=sumber&toko_id=&sumber_id=  -> katalog toko sumber (tiap baris ada sudah_ada)
| POST aksi=impor (kategori[], bahan_baku[], produk[], perbarui, csrf) -> {success, message, catatan[]}
| Stok hasil impor selalu nol (diatur server).
*/
(function () {
    'use strict';

    const cfg = window.IMPOR_CFG;
    const modal = document.getElementById('modal-impor');

    if (!cfg || !modal) return;

    const $ = (id) => document.getElementById(id);
    const JENIS = ['produk', 'kategori', 'bahan_baku'];
    const rp = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');

    function pesan(teks, galat) {
        const el = $('impor-pesan');
        el.textContent = teks || '';
        el.className = 'text-xs font-semibold ' + (teks ? (galat ? 'text-rose-600' : 'text-emerald-600') : 'hidden');
    }

    function buka(fokus) {
        pesan('');
        modal.classList.remove('hidden');
        // Jenis yang sedang dikerjakan di halaman tampil paling atas.
        const wadah = $('impor-isi');
        const grup = modal.querySelector('[data-impor-grup="' + fokus + '"]');
        if (grup && grup.parentNode === wadah) {
            const awal = wadah.querySelector('[data-impor-grup]');
            if (awal && awal !== grup) wadah.insertBefore(grup, awal);
        }
        $('impor-sumber').focus();
    }

    function tutup() {
        modal.classList.add('hidden');
    }

    function barisCentang(jenis, d) {
        const label = document.createElement('label');
        label.className = 'flex items-center gap-2 cursor-pointer min-w-0';
        label.setAttribute('data-nama', String(d.nama).toLowerCase());
        label.setAttribute('data-ada', d.sudah_ada ? '1' : '0');

        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.value = String(d.id);
        cb.setAttribute('data-jenis', jenis);
        cb.className = 'rounded border-slate-300 text-indigo-600 focus:ring-indigo-500';

        const teks = document.createElement('span');
        teks.className = 'truncate text-slate-700 dark:text-slate-200';
        let ket = '';
        if (jenis === 'produk') ket = ' · ' + rp(d.harga) + (Number(d.punya_resep) ? ' · resep' : '') + (d.bahan_baku_id ? ' · kelontong' : '');
        if (jenis === 'bahan_baku') ket = ' · ' + d.satuan + (Number(d.setengah_jadi) ? ' · setengah jadi' : '');
        teks.textContent = d.nama + ket;

        label.appendChild(cb);
        label.appendChild(teks);

        if (d.sudah_ada) {
            const badge = document.createElement('span');
            badge.className = 'ml-auto shrink-0 px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-500 text-[10px] font-bold';
            badge.textContent = 'sudah ada';
            label.appendChild(badge);
        }

        return label;
    }

    async function muatSumber() {
        const sumber = $('impor-sumber').value;
        pesan('');
        $('impor-kirim').disabled = true;

        if (!sumber) {
            $('impor-isi').classList.add('hidden');
            return;
        }

        try {
            const res = await fetch(cfg.endpoint + '?aksi=sumber&toko_id=' + encodeURIComponent(cfg.tokoId) + '&sumber_id=' + encodeURIComponent(sumber), {
                credentials: 'same-origin', headers: { Accept: 'application/json' }
            });
            const json = await res.json();

            if (!json || !json.success) throw new Error((json && json.message) || 'Katalog toko sumber gagal dimuat.');

            JENIS.forEach((j) => {
                const wadah = $('impor-daftar-' + j);
                wadah.innerHTML = '';
                const daftar = json.katalog[j] || [];

                if (!daftar.length) {
                    const p = document.createElement('p');
                    p.className = 'text-slate-400';
                    p.textContent = 'Belum ada.';
                    wadah.appendChild(p);
                    return;
                }

                daftar.forEach((d) => wadah.appendChild(barisCentang(j, d)));
            });

            $('impor-isi').classList.remove('hidden');
            $('impor-kirim').disabled = false;
        } catch (e) {
            $('impor-isi').classList.add('hidden');
            pesan(e && e.message ? e.message : 'Tidak dapat menghubungi server.', true);
        }
    }

    function saring() {
        const q = ($('impor-cari').value || '').trim().toLowerCase();
        modal.querySelectorAll('#impor-isi label[data-nama]').forEach((l) => {
            l.classList.toggle('hidden', q !== '' && l.getAttribute('data-nama').indexOf(q) === -1);
        });
    }

    async function kirim() {
        const data = new FormData();
        let jumlah = 0;

        data.append('aksi', 'impor');
        data.append('toko_id', cfg.tokoId);
        data.append('sumber_id', $('impor-sumber').value);
        data.append('csrf', cfg.csrf);
        if ($('impor-perbarui').checked) data.append('perbarui', '1');

        modal.querySelectorAll('#impor-isi input[type="checkbox"][data-jenis]:checked').forEach((cb) => {
            data.append(cb.getAttribute('data-jenis') + '[]', cb.value);
            jumlah++;
        });

        if (!jumlah) {
            pesan('Centang minimal satu kategori, bahan baku, atau produk.', true);
            return;
        }

        $('impor-kirim').disabled = true;
        pesan('Menyalin...', false);

        try {
            const res = await fetch(cfg.endpoint, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const json = await res.json();

            if (!json || !json.success) throw new Error((json && json.message) || 'Impor gagal.');

            pesan(json.message + (json.catatan && json.catatan.length ? ' Catatan: ' + json.catatan.join(' ') : ''), false);
            setTimeout(() => { window.location.reload(); }, 1600);
        } catch (e) {
            pesan(e && e.message ? e.message : 'Tidak dapat menghubungi server.', true);
            $('impor-kirim').disabled = false;
        }
    }

    document.querySelectorAll('[data-impor-buka]').forEach((b) => b.addEventListener('click', () => buka(b.getAttribute('data-impor-buka'))));
    modal.querySelectorAll('[data-impor-tutup]').forEach((b) => b.addEventListener('click', tutup));
    modal.addEventListener('click', (e) => { if (e.target === modal) tutup(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) tutup(); });
    $('impor-sumber').addEventListener('change', muatSumber);
    $('impor-cari').addEventListener('input', saring);
    $('impor-kirim').addEventListener('click', kirim);
    $('impor-kosongkan').addEventListener('click', () => {
        modal.querySelectorAll('#impor-isi input[type="checkbox"][data-jenis]').forEach((cb) => { cb.checked = false; });
    });
    $('impor-pilih-baru').addEventListener('click', () => {
        modal.querySelectorAll('#impor-isi label[data-ada="0"] input[type="checkbox"]').forEach((cb) => { cb.checked = true; });
    });
})();
