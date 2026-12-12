/*
| assets/js/halaman-owner/antrian_pesanan.js
| Antrian Pesanan (hanya baca): tab Proses / Berhasil / Gagal, filter tanggal + cari. Tab Proses dimuat ulang
| otomatis tiap CFG.polling ms selama halaman terlihat.
*/
(function () {
    'use strict';

    const CFG = window.ANTRIAN_CFG || {};
    const $ = (id) => document.getElementById(id);
    const h = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const WARNA = {
        antri: 'bg-amber-50 text-amber-700 border-amber-200',
        diproses: 'bg-sky-50 text-sky-700 border-sky-200',
        berhasil: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        gagal: 'bg-rose-50 text-rose-700 border-rose-200'
    };
    let tab = 'proses';
    let nomor = 0;
    let timer = null;

    function waktu(t) {
        return t ? String(t).slice(8, 10) + '/' + String(t).slice(5, 7) + ' ' + String(t).slice(11, 16) : '-';
    }

    function gayaTab() {
        document.querySelectorAll('.ap-tab').forEach((b) => {
            const aktif = b.dataset.tab === tab;
            b.className = 'ap-tab px-4 h-9 rounded-xl text-xs font-bold border ' + (aktif
                ? 'bg-indigo-600 text-white border-indigo-600'
                : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700');
        });
    }

    function render(r) {
        Object.keys(r.jumlah).forEach((k) => {
            const el = document.querySelector('[data-jml="' + k + '"]');
            if (el) el.textContent = r.jumlah[k];
        });

        $('apMemuat').classList.add('hidden');
        $('apKosong').classList.toggle('hidden', r.baris.length !== 0);
        $('apCatatan').classList.toggle('hidden', !r.terpotong);

        $('apTabel').innerHTML = r.baris.map((b) =>
            '<tr class="align-top hover:bg-slate-50/60 dark:hover:bg-slate-800/30">' +
            '<td class="px-4 py-3 whitespace-nowrap">' + waktu(b.waktu) + '</td>' +
            '<td class="px-4 py-3 font-mono font-bold text-indigo-600 dark:text-indigo-300">' + h(b.kode) + '</td>' +
            '<td class="px-4 py-3"><div class="font-bold text-slate-800 dark:text-slate-100">' + h(b.nama) + '</div>' +
            '<div class="text-[11px] text-slate-400">' + h(b.telepon || '-') + '</div></td>' +
            '<td class="px-4 py-3 text-right font-bold">' + h(b.jumlah_item) + '</td>' +
            '<td class="px-4 py-3 min-w-[14rem] max-w-xs break-words">' + h(b.isi) +
            (b.meja ? '<div class="text-[11px] text-slate-400 mt-0.5">Meja ' + h(b.meja) + '</div>' : '') + '</td>' +
            '<td class="px-4 py-3"><span class="inline-flex px-2.5 py-1 rounded-lg border text-[10px] font-extrabold ' + (WARNA[b.status] || '') + '">' + h(b.label_status) + '</span></td>' +
            '<td class="px-4 py-3 max-w-xs break-words text-slate-500">' + h(b.pesan || '-') + '</td>' +
            '<td class="px-4 py-3 whitespace-nowrap">' + (b.pemesanan_id ? '#' + b.pemesanan_id + (b.nomor_antrian ? ' (antrian ' + b.nomor_antrian + ')' : '') : '-') + '</td></tr>'
        ).join('');
    }

    async function muat(diam) {
        const ini = ++nomor;
        if (!diam) $('apMemuat').classList.remove('hidden');

        const q = new URLSearchParams({
            aksi: 'daftar', toko_id: CFG.tokoId, tab: tab,
            mulai: $('apMulai').value, akhir: $('apAkhir').value, q: $('apCari').value.trim()
        });

        try {
            const res = await fetch(CFG.endpoint + '?' + q.toString(), { credentials: 'same-origin', cache: 'no-store' });
            const json = await res.json().catch(() => null);

            if (ini !== nomor) return;
            if (!json) throw new Error('Respon server tidak valid. Coba lagi.');
            if (!json.ok) throw new Error(json.pesan || 'Terjadi kesalahan.');

            $('apGalat').classList.add('hidden');
            render(json);
        } catch (e) {
            if (ini !== nomor) return;
            $('apMemuat').classList.add('hidden');
            $('apGalat').textContent = e.message;
            $('apGalat').classList.remove('hidden');
        }
    }

    document.querySelectorAll('.ap-tab').forEach((b) => b.addEventListener('click', () => { tab = b.dataset.tab; gayaTab(); muat(false); }));
    $('apCari').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => muat(false), 300); });
    $('apMulai').addEventListener('change', () => muat(false));
    $('apAkhir').addEventListener('change', () => muat(false));
    $('apSegarkan').addEventListener('click', () => muat(false));

    setInterval(() => { if (!document.hidden) muat(true); }, CFG.polling || 25000);

    gayaTab();
    muat(false);
})();
