/*
|--------------------------------------------------------------------------
| Halaman SETUP Multi Cabang (produk, akun pembayaran, diskon, desain struk)
|--------------------------------------------------------------------------
| Skrip kecil bersama untuk atribut data-*:
|   data-sc-buka="idModal"   tombol pembuka modal            data-sc-tutup   tombol penutup (di dalam modal)
|   data-sc-semua="1|0"      centang / kosongkan semua cabang pada kotak cabang terdekat
|   data-sc-isi='{"nama":"nilai"}'  pada tombol: isi field form di modal tujuan (data-sc-buka) berdasarkan name
|   data-sc-cari="idWadah"   kolom cari yang menyaring label[data-nama] di dalam wadah
| Data besar (katalog cabang, desain struk) dipasang halaman pada window.SC_DATA; setiap halaman punya pengait kecil di bawah.
*/
(function () {
    'use strict';

    const $ = (id) => document.getElementById(id);

    function buka(id) {
        const m = $(id);
        if (!m) return;
        m.classList.remove('hidden');
        const f = m.querySelector('input:not([type=hidden]):not([type=checkbox]), select, textarea');
        if (f) f.focus();
    }

    function tutup(m) {
        m.classList.add('hidden');
    }

    document.querySelectorAll('[data-sc-buka]').forEach((b) => b.addEventListener('click', () => {
        const m = $(b.getAttribute('data-sc-buka'));
        const isi = b.getAttribute('data-sc-isi');

        if (m && isi) {
            let d = {};
            try { d = JSON.parse(isi); } catch (e) { d = {}; }
            Object.keys(d).forEach((nama) => {
                const els = m.querySelectorAll('[name="' + nama + '"]');
                els.forEach((el) => {
                    if (el.type === 'checkbox') el.checked = !!Number(d[nama]) || d[nama] === true;
                    else if (el.type === 'radio') el.checked = String(el.value) === String(d[nama]);
                    else el.value = d[nama] === null || d[nama] === undefined ? '' : d[nama];
                });
            });
        }

        buka(b.getAttribute('data-sc-buka'));
    }));

    document.querySelectorAll('[id^="sc-modal-"]').forEach((m) => {
        m.querySelectorAll('[data-sc-tutup]').forEach((b) => b.addEventListener('click', () => tutup(m)));
        m.addEventListener('click', (e) => { if (e.target === m) tutup(m); });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') document.querySelectorAll('[id^="sc-modal-"]').forEach(tutup);
    });

    document.querySelectorAll('[data-sc-semua]').forEach((b) => b.addEventListener('click', () => {
        const nilai = b.getAttribute('data-sc-semua') === '1';
        const kotak = b.closest('div.space-y-1');
        if (!kotak) return;
        kotak.querySelectorAll('[data-sc-cabang] input[type="checkbox"]').forEach((cb) => { cb.checked = nilai; });
    }));

    document.querySelectorAll('[data-sc-cari]').forEach((inp) => inp.addEventListener('input', () => {
        const wadah = $(inp.getAttribute('data-sc-cari'));
        if (!wadah) return;
        const q = (inp.value || '').trim().toLowerCase();
        wadah.querySelectorAll('label[data-nama]').forEach((l) => {
            l.classList.toggle('hidden', q !== '' && l.getAttribute('data-nama').indexOf(q) === -1);
        });
    }));

    // Konfirmasi tombol berbahaya: <form data-sc-konfirmasi="pesan">
    document.querySelectorAll('form[data-sc-konfirmasi]').forEach((f) => f.addEventListener('submit', (e) => {
        if (!window.confirm(f.getAttribute('data-sc-konfirmasi'))) e.preventDefault();
    }));

    const data = window.SC_DATA || {};
    const esc = (t) => String(t === null || t === undefined ? '' : t);

    // ---------- Produk & Inventaris: daftar centang dari katalog cabang sumber
    const selSumber = $('sc-salin-sumber');
    if (selSumber && data.katalog) {
        const rp = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
        const jenis = [['produk', 'nama'], ['kategori', 'nama'], ['bahan_baku', 'nama']];

        function isiKatalog() {
            const k = data.katalog[selSumber.value] || { produk: [], kategori: [], bahan_baku: [] };
            jenis.forEach(([j]) => {
                const w = $('sc-salin-' + j);
                w.innerHTML = '';
                const daftar = k[j] || [];
                if (!daftar.length) { w.innerHTML = '<p class="text-slate-400">Belum ada.</p>'; return; }
                daftar.forEach((d) => {
                    const l = document.createElement('label');
                    l.className = 'flex items-center gap-2 cursor-pointer min-w-0';
                    l.setAttribute('data-nama', esc(d.nama).toLowerCase());
                    const cb = document.createElement('input');
                    cb.type = 'checkbox'; cb.name = j + '[]'; cb.value = d.id;
                    cb.className = 'rounded border-slate-300 text-indigo-600 focus:ring-indigo-500';
                    const t = document.createElement('span');
                    t.className = 'truncate text-slate-700 dark:text-slate-200';
                    t.textContent = esc(d.nama) + (j === 'produk' ? ' · ' + rp(d.harga) : '') + (j === 'bahan_baku' ? ' · ' + esc(d.satuan) : '');
                    l.appendChild(cb); l.appendChild(t);
                    w.appendChild(l);
                });
            });
            // cabang sumber tidak boleh jadi tujuan
            document.querySelectorAll('#sc-modal-salin [data-sc-cabang] input').forEach((cb) => {
                const sama = cb.value === selSumber.value;
                cb.disabled = sama;
                if (sama) cb.checked = false;
            });
        }
        selSumber.addEventListener('change', isiKatalog);
        isiKatalog();
        const pilihSemua = $('sc-salin-pilih-semua');
        if (pilihSemua) pilihSemua.addEventListener('click', () => {
            document.querySelectorAll('#sc-modal-salin input[type="checkbox"][name$="[]"]:not([name="toko_terpilih[]"])').forEach((cb) => { cb.checked = true; });
        });
    }

    // ---------- Diskon: daftar centang diskon cabang sumber
    const selDiskon = $('sc-diskon-sumber');
    if (selDiskon && data.diskon) {
        function isiDiskon() {
            const w = $('sc-diskon-daftar');
            w.innerHTML = '';
            const daftar = data.diskon[selDiskon.value] || [];
            if (!daftar.length) { w.innerHTML = '<p class="text-slate-400">Cabang ini belum punya diskon.</p>'; return; }
            daftar.forEach((d) => {
                const l = document.createElement('label');
                l.className = 'flex items-center gap-2 cursor-pointer min-w-0';
                const cb = document.createElement('input');
                cb.type = 'checkbox'; cb.name = 'diskon_ids[]'; cb.value = d.id;
                cb.className = 'rounded border-slate-300 text-indigo-600 focus:ring-indigo-500';
                const t = document.createElement('span');
                t.className = 'truncate text-slate-700 dark:text-slate-200';
                t.textContent = esc(d.nama) + (d.sasaran ? ' · ' + esc(d.sasaran) : '');
                l.appendChild(cb); l.appendChild(t);
                w.appendChild(l);
            });
            document.querySelectorAll('#sc-modal-diskon-salin [data-sc-cabang] input').forEach((cb) => {
                const sama = cb.value === selDiskon.value;
                cb.disabled = sama;
                if (sama) cb.checked = false;
            });
        }
        selDiskon.addEventListener('change', isiDiskon);
        isiDiskon();
    }

    // ---------- Diskon baru: tampilan nilai menurut tipe
    const tipe = $('sc-diskon-tipe');
    if (tipe) {
        const jenisWrap = $('sc-diskon-jenis-wrap');
        function atur() {
            const paket = tipe.value === 'paket_harga';
            jenisWrap.classList.toggle('hidden', paket);
            if (paket) $('sc-diskon-jenis').value = 'harga_pas';
        }
        tipe.addEventListener('change', atur);
        atur();
    }

    // ---------- Desain struk: muat desain dari cabang
    const muat = $('sc-struk-muat');
    if (muat && data.struk) {
        muat.addEventListener('change', () => {
            const d = data.struk[muat.value];
            if (!d) return;
            const f = $('sc-form-struk');
            Object.keys(d).forEach((k) => {
                const el = f.querySelector('[name="' + k + '"]');
                if (!el) return;
                if (el.type === 'checkbox') el.checked = !!Number(d[k]);
                else el.value = d[k] === null ? '' : d[k];
            });
        });
    }
})();
