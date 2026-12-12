/*
| assets/js/halaman-owner/rifa-ai.js
|
| Antarmuka chat RIFA (halaman Bantuan). Pertanyaan dikirim ke process/bantuan/rifa_process.php; server menjawab dengan
| analisis data toko (ringkas, poin, tabel, grafik, saran, tautan). Halaman ini hanya MENGGAMBAR jawaban:
|   - semua teks dari server di-escape dulu; satu-satunya markup yang dibuat adalah **tebal**;
|   - grafik berupa batang CSS (tanpa library);
|   - saran = tombol pertanyaan lanjutan; tautan = halaman terkait yang boleh dibuka akun ini (RIFA_CFG.halaman);
|   - konteks (niat + periode jawaban terakhir) ikut dikirim agar "bulan lalu?" dipahami sebagai lanjutan.
| Konfigurasi: window.RIFA_CFG { tokoId, csrf, endpoint, halaman }.
*/
(function () {
    'use strict';

    const CFG = window.RIFA_CFG || {};
    const $ = (id) => document.getElementById(id);
    const kotak = $('rifaPesan');
    const input = $('rifaInput');
    const tombolKirim = $('rifaKirim');
    let konteks = { niat: '', periode: '' };
    let sibuk = false;

    const AVATAR = '<div class="w-8 h-8 rounded-lg overflow-hidden bg-indigo-600 text-white flex-shrink-0 flex items-center justify-center text-xs shadow border border-indigo-100 dark:border-slate-700"><i class="fa-solid fa-robot"></i></div>';

    function esc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    /** Escape lalu ubah **teks** menjadi <strong>. */
    function format(teks) {
        return esc(teks).replace(/\*\*(.+?)\*\*/g, '<strong class="font-bold">$1</strong>');
    }

    function gulir() {
        kotak.scrollTop = kotak.scrollHeight;
    }

    /* --------------------------------------------------------------- BUBBLE */
    function bubbleUser(teks) {
        const el = document.createElement('div');
        el.className = 'flex items-start gap-3 flex-row-reverse';
        el.innerHTML = '<div class="w-8 h-8 rounded-lg bg-indigo-700 text-white flex-shrink-0 flex items-center justify-center text-xs shadow"><i class="fa-solid fa-user"></i></div>' +
            '<div class="bg-indigo-600 text-white p-3 rounded-2xl rounded-tr-none shadow-sm max-w-[85%] leading-relaxed text-xs sm:text-sm">' + esc(teks) + '</div>';
        kotak.appendChild(el);
        gulir();
    }

    function bubbleTeks(html, sebagaiGalat) {
        const el = document.createElement('div');
        el.className = 'flex items-start gap-3';
        el.innerHTML = AVATAR + '<div class="' + (sebagaiGalat ? 'bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800' : 'bg-white dark:bg-slate-800 text-slate-900 dark:text-white border-indigo-100 dark:border-slate-700') +
            ' p-3 rounded-2xl rounded-tl-none border shadow-sm max-w-[85%] leading-relaxed text-xs sm:text-sm">' + html + '</div>';
        kotak.appendChild(el);
        gulir();

        return el;
    }

    function mengetik() {
        const el = document.createElement('div');
        el.id = 'rifaMengetik';
        el.className = 'flex items-start gap-3';
        el.innerHTML = AVATAR + '<div class="bg-white dark:bg-slate-800 text-slate-400 p-3 rounded-2xl rounded-tl-none border border-indigo-100 dark:border-slate-700 shadow-sm text-xs italic">RIFA sedang membaca data toko<span class="animate-pulse">...</span></div>';
        kotak.appendChild(el);
        gulir();
    }

    /* --------------------------------------------------------------- GRAFIK */
    function nilaiGrafik(n, satuan) {
        if (satuan === 'rp') return 'Rp ' + Number(n).toLocaleString('id-ID', { maximumFractionDigits: 0 });
        if (satuan === 'mnt') return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' mnt';

        return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 1 });
    }

    function grafikHtml(g) {
        if (!g || !g.nilai || !g.nilai.length) return '';

        const maks = Math.max.apply(null, g.nilai.map((n) => Math.abs(n))) || 1;
        // Banyak titik (mis. 31 hari): batang vertikal ringkas; sedikit titik: batang mendatar dengan angka.
        if (g.nilai.length > 12) {
            const batang = g.nilai.map((n, i) => {
                const tinggi = Math.max(2, Math.round((Math.abs(n) / maks) * 100));

                return '<div class="flex-1 min-w-[6px] flex flex-col justify-end items-center gap-1" title="' + esc(g.label[i]) + ': ' + esc(nilaiGrafik(n, g.satuan)) + '">' +
                    '<div class="w-full rounded-t ' + (n < 0 ? 'bg-rose-400' : 'bg-indigo-500') + '" style="height:' + tinggi + '%"></div></div>';
            }).join('');

            const awal = g.label[0];
            const akhir = g.label[g.label.length - 1];

            return '<div class="mt-3"><div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">' + esc(g.judul) + '</div>' +
                '<div class="flex items-end gap-[2px] h-24 border-b border-slate-200 dark:border-slate-700">' + batang + '</div>' +
                '<div class="flex justify-between text-[10px] text-slate-400 mt-1"><span>' + esc(awal) + '</span><span>maks ' + esc(nilaiGrafik(maks, g.satuan)) + '</span><span>' + esc(akhir) + '</span></div></div>';
        }

        const baris = g.nilai.map((n, i) => {
            const lebar = Math.max(2, Math.round((Math.abs(n) / maks) * 100));

            return '<div class="flex items-center gap-2 text-[11px]"><div class="w-24 sm:w-32 shrink-0 truncate text-slate-600 dark:text-slate-300" title="' + esc(g.label[i]) + '">' + esc(g.label[i]) + '</div>' +
                '<div class="flex-1 h-3 rounded bg-slate-100 dark:bg-slate-700 overflow-hidden"><div class="h-full rounded ' + (n < 0 ? 'bg-rose-400' : 'bg-indigo-500') + '" style="width:' + lebar + '%"></div></div>' +
                '<div class="w-20 sm:w-24 text-right font-bold text-slate-700 dark:text-slate-200 shrink-0">' + esc(nilaiGrafik(n, g.satuan)) + '</div></div>';
        }).join('');

        return '<div class="mt-3 space-y-1.5"><div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">' + esc(g.judul) + '</div>' + baris + '</div>';
    }

    /* ---------------------------------------------------------------- TABEL */
    function tabelHtml(t) {
        if (!t || !t.baris || !t.baris.length) return '';

        const kepala = t.kolom.map((k, i) => '<th class="py-1.5 px-2 font-bold text-slate-500 dark:text-slate-400 ' + (t.rata[i] === 'r' ? 'text-right' : 'text-left') + ' whitespace-nowrap">' + esc(k) + '</th>').join('');
        const isi = t.baris.map((b) => '<tr class="border-t border-slate-100 dark:border-slate-700/60">' +
            b.map((c, i) => '<td class="py-1.5 px-2 ' + (t.rata[i] === 'r' ? 'text-right tabular-nums' : 'text-left') + ' text-slate-700 dark:text-slate-200 ' + (i === 0 || t.rata[i] === 'r' ? 'whitespace-nowrap' : '') + '">' + esc(c) + '</td>').join('') + '</tr>').join('');

        return '<div class="mt-3 overflow-x-auto rounded-xl border border-slate-100 dark:border-slate-700/60"><table class="w-full text-[11px]"><thead class="bg-slate-50 dark:bg-slate-900/50"><tr>' + kepala + '</tr></thead><tbody>' + isi + '</tbody></table></div>';
    }

    /* ----------------------------------------------------------------- POIN */
    const TITIK = {
        baik: 'bg-emerald-500',
        perhatian: 'bg-amber-500',
        buruk: 'bg-rose-500',
        info: 'bg-slate-300 dark:bg-slate-500'
    };

    function poinHtml(poin) {
        if (!poin || !poin.length) return '';

        return '<ul class="mt-2 space-y-1.5">' + poin.map((p) =>
            '<li class="flex items-start gap-2"><span class="mt-1.5 w-1.5 h-1.5 rounded-full shrink-0 ' + (TITIK[p.k] || TITIK.info) + '"></span><span class="min-w-0">' + format(p.t) + '</span></li>'
        ).join('') + '</ul>';
    }

    function jawabanHtml(j) {
        const tautan = (j.tautan || []).filter((b) => CFG.halaman && CFG.halaman[b]).map((b) =>
            '<a href="' + esc(CFG.halaman[b].url) + '" class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300 text-[11px] font-bold hover:underline"><i class="fa-solid fa-arrow-up-right-from-square text-[9px]"></i>' + esc(CFG.halaman[b].nama) + '</a>'
        ).join('');

        const saran = (j.saran || []).map((s) =>
            '<button type="button" data-tanya="' + esc(s) + '" class="rifa-tanya px-2.5 py-1 rounded-lg bg-white dark:bg-slate-700 text-slate-700 dark:text-slate-100 border border-indigo-100 dark:border-slate-600 hover:bg-indigo-600 hover:text-white text-[11px] font-medium transition">' + esc(s) + '</button>'
        ).join('');

        return (j.judul ? '<div class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-500 mb-1">' + esc(j.judul) + '</div>' : '') +
            '<div>' + format(j.ringkas) + '</div>' +
            poinHtml(j.poin) + grafikHtml(j.grafik) + tabelHtml(j.tabel) +
            (tautan ? '<div class="mt-3 flex flex-wrap gap-1.5">' + tautan + '</div>' : '') +
            (saran ? '<div class="mt-3 pt-2 border-t border-slate-100 dark:border-slate-700/60"><div class="text-[10px] text-slate-400 mb-1.5">Lanjutkan dengan:</div><div class="flex flex-wrap gap-1.5">' + saran + '</div></div>' : '');
    }

    /* ------------------------------------------------------------------ API */
    async function tanya(teks) {
        const fd = new FormData();
        fd.append('aksi', 'tanya');
        fd.append('toko_id', CFG.tokoId);
        fd.append('csrf_token', CFG.csrf);
        fd.append('pesan', teks);
        fd.append('konteks_niat', konteks.niat || '');
        fd.append('konteks_periode', konteks.periode || '');

        const res = await fetch(CFG.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json().catch(() => null);

        if (!json) throw new Error('Respon server tidak valid. Coba lagi.');
        if (!json.ok) throw new Error(json.pesan || 'Terjadi kesalahan.');

        return json;
    }

    async function kirim(teks) {
        teks = String(teks || '').trim();

        if (!teks || sibuk) return;

        sibuk = true;
        tombolKirim.disabled = true;
        input.value = '';
        bubbleUser(teks);
        mengetik();

        try {
            const r = await tanya(teks);
            const el = $('rifaMengetik');
            if (el) el.remove();

            konteks = { niat: r.niat || '', periode: r.periode || '' };
            bubbleTeks(jawabanHtml(r.jawaban));
        } catch (e) {
            const el = $('rifaMengetik');
            if (el) el.remove();

            bubbleTeks(esc(e.message || 'Tidak bisa terhubung ke server. Periksa koneksi lalu coba lagi.'), true);
        } finally {
            sibuk = false;
            tombolKirim.disabled = false;
            input.focus();
        }
    }

    function awal() {
        kotak.innerHTML = '';
        konteks = { niat: '', periode: '' };

        bubbleTeks(
            'Halo! Saya <strong>RIFA</strong>. Saya membaca data toko Anda untuk menjawab: penjualan, stok, kas, tagihan, dapur, pelanggan, juga cara memakai fitur. ' +
            'Ketik pertanyaan atau pilih salah satu di bawah.' +
            '<div class="mt-3 flex flex-wrap gap-1.5">' +
            ['Ringkasan toko', 'Omzet minggu ini', 'Stok yang akan habis', 'Apa yang bisa kamu lakukan?'].map((s) =>
                '<button type="button" data-tanya="' + esc(s) + '" class="rifa-tanya px-2.5 py-1 rounded-lg bg-white dark:bg-slate-700 text-slate-700 dark:text-slate-100 border border-indigo-100 dark:border-slate-600 hover:bg-indigo-600 hover:text-white text-[11px] font-medium transition">' + esc(s) + '</button>'
            ).join('') + '</div>'
        );
    }

    document.addEventListener('DOMContentLoaded', () => {
        awal();

        $('rifaForm').addEventListener('submit', (e) => {
            e.preventDefault();
            kirim(input.value);
        });

        $('rifaReset').addEventListener('click', () => {
            awal();
            bubbleTeks('Percakapan di-reset. Ada yang bisa RIFA bantu?');
        });

        // Tombol saran / topik (juga yang dibuat dinamis di dalam jawaban).
        document.addEventListener('click', (e) => {
            const t = e.target.closest('.rifa-tanya');

            if (t && t.dataset.tanya) {
                kirim(t.dataset.tanya);
                document.getElementById('faq').scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });

        input.focus();
    });
})();
