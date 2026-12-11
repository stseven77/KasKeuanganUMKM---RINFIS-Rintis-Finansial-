/*
| assets/js/halaman-owner/riwayat_transaksi.js
|
| Riwayat Transaksi. Filter, urutan, dan halaman dikerjakan SERVER (process/transaksi/riwayat_process.php),
| jadi tetap ringan untuk ribuan transaksi. Detail memuat struk + riwayat pemesanan; struk bisa dicetak ulang
| (assets/js/umum/struk.js). Pembatalan hanya untuk pesanan yang belum dimasak (stok belum terpakai).
*/
(function () {
    'use strict';

    const CFG = window.RIWAYAT_CFG || {};
    const $ = (id) => document.getElementById(id);
    const h = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const rp = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');

    const F = { q: '', tanggal: 'hari_ini', mulai: '', akhir: '', akun: '', status: '', urut: 'terbaru', halaman: 1 };
    let sibuk = false;
    let permintaan = 0;
    let detailAktif = null;

    async function api(aksi, data, kirim) {
        let res;

        if (kirim) {
            const fd = new FormData();
            fd.append('aksi', aksi);
            fd.append('toko_id', CFG.tokoId);
            fd.append('csrf_token', CFG.csrf);
            Object.keys(data || {}).forEach((k) => fd.append(k, data[k]));
            res = await fetch(CFG.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
        } else {
            const q = new URLSearchParams(Object.assign({ aksi: aksi, toko_id: CFG.tokoId }, data || {}));
            res = await fetch(CFG.endpoint + '?' + q.toString(), { credentials: 'same-origin', cache: 'no-store' });
        }

        const json = await res.json().catch(() => null);

        if (!json) throw new Error('Respon server tidak valid. Coba lagi.');
        if (!json.ok) throw new Error(json.pesan || 'Terjadi kesalahan.');

        return json;
    }

    function toast(pesan, galat) {
        const el = $('rtToast');
        $('rtToastPesan').textContent = pesan;
        $('rtToastIkon').className = 'fa-solid ' + (galat ? 'fa-circle-exclamation text-rose-400' : 'fa-circle-check text-emerald-400');
        el.classList.remove('-translate-y-[200%]');
        clearTimeout(el._t);
        el._t = setTimeout(() => el.classList.add('-translate-y-[200%]'), 3500);
    }

    function waktu(t) {
        return t ? String(t).slice(8, 10) + '/' + String(t).slice(5, 7) + '/' + String(t).slice(0, 4) + ' ' + String(t).slice(11, 16) : '-';
    }

    function badgeStatus(s) {
        return s === 'dibatalkan'
            ? '<span class="inline-flex px-2.5 py-1 rounded-lg bg-rose-50 dark:bg-rose-950/30 text-rose-600 border border-rose-200 dark:border-rose-800 text-[10px] font-extrabold">Dibatalkan</span>'
            : '<span class="inline-flex px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600 border border-emerald-200 dark:border-emerald-800 text-[10px] font-extrabold">Berhasil</span>';
    }

    function ikonMetode(j) {
        return j === 'tunai' ? 'fa-money-bill-wave' : (j === 'ewallet' ? 'fa-wallet' : 'fa-building-columns');
    }

    /* --------------------------------------------------------------- DAFTAR */
    function render(r) {
        const s = r.ringkasan;
        $('rtSumTotal').textContent = Number(s.total_trx).toLocaleString('id-ID');
        $('rtSumJual').textContent = rp(s.total_penjualan);
        $('rtSumHariIni').textContent = Number(s.trx_hari_ini).toLocaleString('id-ID');
        $('rtSumTunai').textContent = Number(s.trx_tunai).toLocaleString('id-ID');

        $('rtMemuat').classList.add('hidden');
        $('rtKosong').classList.toggle('hidden', r.baris.length !== 0);
        $('rtHalaman').classList.toggle('hidden', r.total === 0);

        $('rtTabel').innerHTML = r.baris.map((b) =>
            '<tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">' +
                '<td class="px-5 py-3.5"><div class="font-black text-slate-800 dark:text-slate-100">' + h(b.invoice) + '</div><div class="text-[10px] text-slate-400">' + b.item + ' item · antrean #' + b.antrian + '</div></td>' +
                '<td class="px-5 py-3.5 text-slate-500 dark:text-slate-400 whitespace-nowrap">' + waktu(b.tanggal) + '</td>' +
                '<td class="px-5 py-3.5"><div class="font-bold text-slate-700 dark:text-slate-200">' + h(b.pelanggan) + '</div></td>' +
                '<td class="px-5 py-3.5 text-slate-600 dark:text-slate-300 whitespace-nowrap">' + ((b.kasir && b.kasir !== '-') ? '<i class="fa-regular fa-user text-[10px] text-slate-400 mr-1"></i>' + h(b.kasir) : '<span class="text-slate-300 dark:text-slate-600">-</span>') + '</td>' +
                '<td class="px-5 py-3.5 text-slate-600 dark:text-slate-300 whitespace-nowrap"><i class="fa-solid ' + ikonMetode(b.jenis) + ' text-slate-400 mr-1.5"></i>' + h(b.metode) + '</td>' +
                '<td class="px-5 py-3.5 text-right font-black text-slate-900 dark:text-white whitespace-nowrap' + (b.status === 'dibatalkan' ? ' line-through opacity-60' : '') + '">' + rp(b.total) + '</td>' +
                '<td class="px-5 py-3.5">' + badgeStatus(b.status) + '</td>' +
                '<td class="px-5 py-3.5 text-right"><button type="button" data-detail="' + b.pemesanan_id + '" class="h-8 px-3 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300 text-[11px] font-black hover:bg-indigo-100 transition">Detail</button></td>' +
            '</tr>'
        ).join('');

        $('rtKartu').innerHTML = r.baris.map((b) =>
            '<button type="button" data-detail="' + b.pemesanan_id + '" class="w-full text-left bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">' +
                '<div class="flex items-start justify-between gap-2"><div class="min-w-0"><div class="text-xs font-black text-slate-800 dark:text-slate-100 truncate">' + h(b.invoice) + '</div>' +
                '<div class="text-[10px] text-slate-400 mt-0.5">' + waktu(b.tanggal) + '</div></div>' + badgeStatus(b.status) + '</div>' +
                '<div class="mt-3 flex items-center justify-between gap-2"><div class="text-[11px] text-slate-500 truncate"><i class="fa-solid ' + ikonMetode(b.jenis) + ' mr-1.5 text-slate-400"></i>' + h(b.metode) + ' · ' + h(b.pelanggan) + '</div>' +
                '<div class="text-sm font-black text-slate-900 dark:text-white shrink-0' + (b.status === 'dibatalkan' ? ' line-through opacity-60' : '') + '">' + rp(b.total) + '</div></div>' +
            '</button>'
        ).join('');

        const dari = r.total === 0 ? 0 : (r.halaman - 1) * r.per_halaman + 1;
        const sampai = Math.min(r.total, r.halaman * r.per_halaman);
        $('rtInfoHalaman').textContent = 'Menampilkan ' + dari + '-' + sampai + ' dari ' + r.total + ' transaksi';
        $('rtNomorHalaman').textContent = r.halaman + ' / ' + r.total_halaman;
        $('rtSebelum').disabled = r.halaman <= 1;
        $('rtSesudah').disabled = r.halaman >= r.total_halaman;
    }

    async function muat() {
        const nomor = ++permintaan; // hanya jawaban permintaan terakhir yang dipakai
        sibuk = true;

        try {
            const r = await api('daftar', F);
            if (nomor !== permintaan) return;

            $('rtGalat').classList.add('hidden');

            // Halaman melewati batas (data berkurang): mundur ke halaman terakhir.
            if (r.halaman > r.total_halaman) {
                F.halaman = r.total_halaman;
                return muat();
            }

            render(r);
        } catch (e) {
            if (nomor !== permintaan) return;
            $('rtMemuat').classList.add('hidden');
            const g = $('rtGalat');
            g.textContent = e.message;
            g.classList.remove('hidden');
        } finally {
            if (nomor === permintaan) sibuk = false;
        }
    }

    /* --------------------------------------------------------------- DETAIL */
    function bukaModal() {
        const m = $('rtModal');
        m.classList.remove('hidden');
        requestAnimationFrame(() => m.classList.remove('opacity-0', 'pointer-events-none'));
        document.body.classList.add('overflow-hidden');
    }

    function tutupModal() {
        const m = $('rtModal');
        m.classList.add('opacity-0', 'pointer-events-none');
        setTimeout(() => m.classList.add('hidden'), 200);
        document.body.classList.remove('overflow-hidden');
        detailAktif = null;
    }

    async function buka(id) {
        try {
            const r = await api('detail', { pemesanan_id: id });
            const s = r.struk;
            detailAktif = { id: id, struk: s, bisaBatal: r.bisa_batal };

            $('rtDetailJudul').textContent = s.invoice;
            $('rtDetailSub').textContent = waktu(s.tanggal) + ' · antrean #' + s.antrian;

            const item = s.items.map((i) =>
                '<div class="flex items-start justify-between gap-3 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">' +
                    '<div class="min-w-0"><div class="font-bold text-slate-800 dark:text-slate-100">' + i.jumlah + '× ' + h(i.nama_produk) + '</div>' +
                    '<div class="text-[11px] text-slate-400">' + rp(i.harga_satuan) + ' / porsi</div>' +
                    (i.catatan_item ? '<div class="text-amber-600 dark:text-amber-400 mt-1"><i class="fa-solid fa-note-sticky mr-1"></i>' + h(i.catatan_item) + '</div>' : '') + '</div>' +
                    '<div class="font-bold text-slate-600 dark:text-slate-300 shrink-0">' + rp(i.subtotal) + '</div></div>'
            ).join('');

            const riwayat = r.riwayat.map((x) =>
                '<div class="flex gap-2"><span class="w-1.5 h-1.5 rounded-full bg-indigo-400 mt-1.5 shrink-0"></span><div><div class="text-slate-600 dark:text-slate-300">' + h(x.keterangan) + '</div>' +
                '<div class="text-[10px] text-slate-400">' + waktu(x.dibuat_pada) + (x.oleh ? ' · ' + h(x.oleh) : '') + '</div></div></div>'
            ).join('');

            const batal = s.status === 'batal';

            $('rtDetailIsi').innerHTML =
                '<div class="flex items-center justify-between gap-2"><div><div class="font-bold text-slate-800 dark:text-slate-100">' + h(s.pelanggan) + '</div>' +
                '<div class="text-[11px] text-slate-400">Kasir: ' + h(r.kasir || '-') + (s.telepon ? ' · ' + h(s.telepon) : '') + '</div></div>' + badgeStatus(batal ? 'dibatalkan' : 'berhasil') + '</div>' +
                '<div class="space-y-2">' + item + '</div>' +
                '<div class="space-y-1.5 pt-2 border-t border-slate-100 dark:border-slate-800">' +
                    '<div class="flex justify-between"><span class="text-slate-500">Total</span><span class="font-black text-slate-900 dark:text-white">' + rp(s.total) + '</span></div>' +
                    '<div class="flex justify-between"><span class="text-slate-500">Bayar (' + h(s.akun) + ')</span><span class="font-bold">' + rp(s.bayar) + '</span></div>' +
                    '<div class="flex justify-between"><span class="text-slate-500">Kembalian</span><span class="font-bold">' + rp(s.kembalian) + '</span></div></div>' +
                '<div><div class="text-[11px] font-black text-slate-500 uppercase tracking-wider mb-2">Riwayat Pemesanan</div><div class="space-y-2 text-[11px]">' + (riwayat || '<span class="text-slate-400">Belum ada catatan.</span>') + '</div></div>' +
                (!batal && !r.bisa_batal ? '<div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 text-[11px] text-slate-500">Pesanan sudah dimasak / selesai, jadi tidak bisa dibatalkan (bahan baku sudah terpakai).</div>' : '');

            $('rtDetailAksi').innerHTML =
                (r.bisa_batal && !batal ? '<button type="button" data-aksi="batal" class="h-10 px-4 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 text-rose-600 text-xs font-bold">Batalkan Transaksi</button>' : '') +
                '<button type="button" data-aksi="unduh" class="h-10 px-4 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold"><i class="fa-solid fa-download mr-1.5"></i>Unduh</button>' +
                '<button type="button" data-aksi="cetak" class="h-10 px-5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black"><i class="fa-solid fa-print mr-1.5"></i>Cetak Struk</button>';

            bukaModal();
        } catch (e) {
            toast(e.message, true);
        }
    }

    async function aksiDetail(e) {
        const b = e.target.closest('[data-aksi]');
        if (!b || !detailAktif) return;

        const s = detailAktif.struk;

        if (b.dataset.aksi === 'cetak') {
            if (!RinfisStruk.cetak(s)) toast('Popup cetak diblokir browser. Izinkan popup untuk halaman ini.', true);
            return;
        }

        if (b.dataset.aksi === 'unduh') {
            RinfisStruk.unduhPNG(s);
            return;
        }

        if (b.dataset.aksi === 'batal') {
            if (!confirm('Batalkan transaksi ' + s.invoice + '? Pembayaran akan dicatat sebagai uang keluar (saldo akun berkurang) dan pesanan dibatalkan.')) return;

            b.disabled = true;

            try {
                const r = await api('batalkan', { pemesanan_id: detailAktif.id, alasan: 'Dibatalkan dari Riwayat Transaksi' }, true);
                toast(r.pesan);
                tutupModal();
                muat();
            } catch (err) {
                toast(err.message, true);
                b.disabled = false;
            }
        }
    }

    /* ------------------------------------------------------------------ INIT */
    function ubah(nama, nilai) {
        F[nama] = nilai;
        F.halaman = 1;
        muat();
    }

    document.addEventListener('DOMContentLoaded', () => {
        let tunda;
        $('rtCari').addEventListener('input', (e) => { clearTimeout(tunda); tunda = setTimeout(() => ubah('q', e.target.value.trim()), 350); });
        $('rtTanggal').addEventListener('change', (e) => {
            $('rtRentangCustom').classList.toggle('hidden', e.target.value !== 'custom');
            if (e.target.value !== 'custom') ubah('tanggal', e.target.value);
            else { F.tanggal = 'custom'; }
        });
        ['rtMulai', 'rtAkhir'].forEach((id) => $(id).addEventListener('change', () => {
            F.mulai = $('rtMulai').value;
            F.akhir = $('rtAkhir').value;
            F.tanggal = 'custom';
            F.halaman = 1;
            muat();
        }));
        $('rtAkun').addEventListener('change', (e) => ubah('akun', e.target.value));
        $('rtStatus').addEventListener('change', (e) => ubah('status', e.target.value));
        $('rtUrut').addEventListener('change', (e) => ubah('urut', e.target.value === 'terbaru' ? '' : e.target.value));
        $('rtSegarkan').addEventListener('click', muat);
        $('rtSebelum').addEventListener('click', () => { if (F.halaman > 1) { F.halaman--; muat(); } });
        $('rtSesudah').addEventListener('click', () => { F.halaman++; muat(); });

        const klikDetail = (e) => {
            const b = e.target.closest('[data-detail]');
            if (b) buka(Number(b.dataset.detail));
        };
        $('rtTabel').addEventListener('click', klikDetail);
        $('rtKartu').addEventListener('click', klikDetail);

        $('rtDetailAksi').addEventListener('click', aksiDetail);
        $('rtTutup').addEventListener('click', tutupModal);
        $('rtModal').addEventListener('click', (e) => { if (e.target === $('rtModal')) tutupModal(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !$('rtModal').classList.contains('hidden')) tutupModal(); });
        document.addEventListener('visibilitychange', () => { if (!document.hidden && !sibuk) muat(); });

        muat();
    });
})();
