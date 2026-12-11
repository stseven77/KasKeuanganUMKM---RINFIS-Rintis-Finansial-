/*
| assets/js/halaman-owner/daftar_pesanan.js
|
| Daftar Pesanan / Kitchen Display. Data dari process/transaksi/pesanan_process.php (JSON).
| - Polling ringan 5 detik: server hanya mengirim data penuh bila ada yang berubah.
| - 13-11-2026: dapur bekerja per ITEM. Dua tampilan dari data yang sama:
|     "Per Item"    : papan item makanan / minuman (siapa yang memesan, jumlah, catatan) dengan tombol Proses / Selesai
|                     per item, plus ringkasan "perlu dimasak" per produk;
|     "Per Pesanan" : kartu pesanan siapa saja beserta rincian itemnya (status tiap item + progres).
|   Stok (dan bahan resepnya) berkurang saat ITEM diproses; pesanan otomatis "diproses" begitu satu item diproses dan
|   "selesai" bila semua itemnya selesai. Pilihan tampilan diingat di browser.
| - Modal detail (isi pesanan + catatan, status bayar, riwayat), tombol Proses Semua / Selesaikan Semua / Batalkan.
| - Modal "Atur Bahan": takaran bahan per item yang MASIH menunggu (hanya produk stok otomatis).
| Konfigurasi: window.DAFTAR_PESANAN_CFG.
*/
(function () {
    'use strict';

    const CFG = window.DAFTAR_PESANAN_CFG || {};
    const $ = (id) => document.getElementById(id);
    const h = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const rp = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');
    const angka = (n) => Number(n).toLocaleString('id-ID', { maximumFractionDigits: 2 });

    const S = {
        tampil: 'item',        // 'item' | 'pesanan' (hanya tab aktif; riwayat selalu per pesanan)
        tab: 'aktif',          // 'aktif' | 'riwayat'
        saring: '',            // '' | 'menunggu' | 'diproses' (hanya tab aktif)
        sumber: '',
        q: '',
        rentang: 'hari_ini',
        pesanan: [],
        hitungan: {},
        tanda: '',
        terbuka: 0,            // id pesanan yang sedang dibuka di modal detail
        kenaiMasuk: null,      // jumlah menunggu sebelumnya (untuk notifikasi pesanan baru)
        sibuk: false,
        gagalBeruntun: 0
    };

    const STATUS = {
        menunggu: { label: 'Menunggu', kelas: 'bg-amber-50 dark:bg-amber-950/30 text-amber-600 border-amber-200 dark:border-amber-800', ikon: 'fa-hourglass-half' },
        diproses: { label: 'Diproses', kelas: 'bg-blue-50 dark:bg-blue-950/30 text-blue-600 border-blue-200 dark:border-blue-800', ikon: 'fa-fire-burner' },
        selesai: { label: 'Selesai', kelas: 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600 border-emerald-200 dark:border-emerald-800', ikon: 'fa-circle-check' },
        batal: { label: 'Dibatalkan', kelas: 'bg-rose-50 dark:bg-rose-950/30 text-rose-600 border-rose-200 dark:border-rose-800', ikon: 'fa-ban' }
    };

    // Status ITEM (baris detail pesanan).
    const STATUS_ITEM = {
        menunggu: { label: 'Menunggu', kelas: 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-300 border-slate-200 dark:border-slate-700', ikon: 'fa-regular fa-clock' },
        diproses: { label: 'Dimasak', kelas: 'bg-amber-50 dark:bg-amber-950/30 text-amber-600 border-amber-200 dark:border-amber-800', ikon: 'fa-solid fa-fire-burner' },
        selesai: { label: 'Selesai', kelas: 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600 border-emerald-200 dark:border-emerald-800', ikon: 'fa-solid fa-circle-check' },
        batal: { label: 'Batal', kelas: 'bg-rose-50 dark:bg-rose-950/30 text-rose-600 border-rose-200 dark:border-rose-800', ikon: 'fa-solid fa-ban' }
    };

    function chipItem(status) {
        const c = STATUS_ITEM[status] || STATUS_ITEM.menunggu;

        return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[10px] font-extrabold shrink-0 ' + c.kelas + '"><i class="' + c.ikon + ' text-[9px]"></i> ' + c.label + '</span>';
    }

    /* ------------------------------------------------------------------ API */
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
        const el = $('dpToast');
        $('dpToastPesan').textContent = pesan;
        $('dpToastIkon').className = 'fa-solid ' + (galat ? 'fa-circle-exclamation text-rose-400' : 'fa-circle-check text-emerald-400');
        el.classList.remove('-translate-y-[200%]');
        clearTimeout(el._t);
        el._t = setTimeout(() => el.classList.add('-translate-y-[200%]'), 3500);
    }

    function bunyi() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const c = new Ctx();
            const o = c.createOscillator();
            const g = c.createGain();
            o.frequency.value = 784;
            g.gain.setValueAtTime(0.0001, c.currentTime);
            g.gain.exponentialRampToValueAtTime(0.15, c.currentTime + 0.02);
            g.gain.exponentialRampToValueAtTime(0.0001, c.currentTime + 0.4);
            o.connect(g);
            g.connect(c.destination);
            o.start();
            o.stop(c.currentTime + 0.45);
        } catch (e) { /* diam */ }
    }

    /* ---------------------------------------------------------------- MODAL */
    function bukaModal(id) {
        const m = $(id);
        m.classList.remove('hidden');
        requestAnimationFrame(() => m.classList.remove('opacity-0', 'pointer-events-none'));
        document.body.classList.add('overflow-hidden');
    }

    function tutupModal(id) {
        const m = $(id);
        m.classList.add('opacity-0', 'pointer-events-none');
        setTimeout(() => m.classList.add('hidden'), 200);

        if (id === 'dpModalDetail') S.terbuka = 0;

        if (document.querySelectorAll('.dp-modal:not(.hidden):not(.opacity-0)').length <= 1) {
            document.body.classList.remove('overflow-hidden');
        }
    }

    /* --------------------------------------------------------------- DAFTAR */
    function jam(t) {
        return t ? String(t).slice(11, 16) : '-';
    }

    function tanggalPendek(t) {
        return t ? String(t).slice(8, 10) + '/' + String(t).slice(5, 7) + ' ' + String(t).slice(11, 16) : '-';
    }

    function labelBayar(o) {
        if (o.status === 'batal') return '';

        // Pesanan berhutang yang piutangnya sudah lunas = transaksi selesai (dibayar penuh lewat Tagihan, 23-11-2026).
        if (o.berhutang && o.dibayar && o.piutang_status === 'lunas') {
            return '<span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600 text-[10px] font-bold border border-emerald-200 dark:border-emerald-800"><i class="fa-solid fa-circle-check"></i> Lunas · dari piutang</span>';
        }

        if (o.berhutang) {
            return '<span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-violet-50 dark:bg-violet-950/30 text-violet-600 text-[10px] font-bold border border-violet-200 dark:border-violet-800"><i class="fa-solid fa-hand-holding-dollar"></i> Berhutang' + (o.piutang_status === 'lunas' ? ' · lunas' : ' · sisa ' + rp(o.piutang_sisa)) + '</span>';
        }

        return o.dibayar
            ? '<span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600 text-[10px] font-bold border border-emerald-200 dark:border-emerald-800"><i class="fa-solid fa-circle-check"></i> Lunas' + (o.metode ? ' · ' + h(o.metode) : '') + '</span>'
            : '<span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-300 text-[10px] font-bold border border-slate-200 dark:border-slate-700"><i class="fa-regular fa-clock"></i> Belum dibayar</span>';
    }

    function sumberBadge(o) {
        const sumber = o.sumber === 'qr_order'
            ? '<span class="px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300 text-[10px] font-extrabold">QR ORDER</span>'
            : '<span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[10px] font-extrabold">KASIR</span>';

        // Meja pelanggan (pemesanan.meja_id): dari QR meja atau dipilih kasir. Kosong = bawa pulang.
        const meja = o.meja
            ? ' <span class="px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-[10px] font-extrabold"><i class="fa-solid fa-chair mr-1"></i>' + h(o.meja) + '</span>'
            : '';

        return sumber + meja;
    }

    /** Kasir menambah porsi / produk saat pesanan sudah diproses (riwayat aksi 'ditambah'): dapur perlu melihatnya. */
    function tambahanBadge(o) {
        return o.tambahan > 0
            ? ' <span title="Kasir menambah porsi / produk setelah pesanan diproses" class="px-2 py-0.5 rounded-md bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 text-[10px] font-extrabold"><i class="fa-solid fa-plus mr-0.5"></i>TAMBAHAN</span>'
            : '';
    }

    /** Tombol kecil aksi satu item (Proses / Selesai / Atur Bahan) untuk papan per item dan rincian pesanan. */
    function tombolItem(o, i, besar) {
        const ukuran = besar ? 'h-9 px-4 text-xs' : 'h-8 px-3 text-[11px]';

        if (o.status === 'batal' || o.status === 'selesai') return '';

        if (i.status === 'menunggu') {
            return '<button type="button" data-item-aksi="proses_item" data-detail="' + i.id + '" class="' + ukuran + ' rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-black whitespace-nowrap"><i class="fa-solid fa-fire-burner mr-1"></i>Proses</button>';
        }

        if (i.status === 'diproses') {
            return '<button type="button" data-item-aksi="selesai_item" data-detail="' + i.id + '" class="' + ukuran + ' rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-black whitespace-nowrap"><i class="fa-solid fa-circle-check mr-1"></i>Selesai</button>';
        }

        return '';
    }

    function lencanaItem(i) {
        return (i.tambahan ? ' <span class="px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 text-[9px] font-extrabold">TAMBAHAN</span>' : '') +
            (i.takaran_diedit ? ' <span title="Takaran bahan diedit dapur" class="text-[10px] text-indigo-500"><i class="fa-solid fa-sliders"></i></span>' : '');
    }

    function progres(o) {
        const hi = o.hitung_item || {};
        const n = (hi.menunggu || 0) + (hi.diproses || 0) + (hi.selesai || 0);
        const selesai = hi.selesai || 0;
        const persen = n ? Math.round((selesai / n) * 100) : 0;

        return '<div class="mt-3"><div class="flex items-center justify-between text-[10px] font-bold text-slate-400 mb-1"><span>' + selesai + ' dari ' + n + ' item selesai</span><span>' + persen + '%</span></div>' +
            '<div class="h-1.5 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden"><div class="h-full rounded-full bg-emerald-500 transition-all" style="width:' + persen + '%"></div></div></div>';
    }

    /** Tampilan PER PESANAN: pesanan siapa saja, dengan rincian item + status tiap item. */
    /** Item yang dikerjakan dapur. Produk langsung (produk jadi / kelontong) tidak tampil di daftar pesanan. */
    function itemDapur(o) {
        return (o.item || []).filter((i) => !i.langsung);
    }

    /** Tukar poin member (pesanan belum dibayar): tampilkan pilihan diskon tukar poin, atau lepas. Hanya member yang melihatnya. */
    async function muatTukarPoin(o) {
        const wadah = document.getElementById('dpTukarPoin');

        if (!wadah) return;

        try {
            const d = await api('tukar_opsi', { pemesanan_id: o.id });

            if (!d.member || (!d.opsi.length && !d.tukar_id)) {
                wadah.innerHTML = '';
                return;
            }

            const tombol = d.opsi.map((op) => {
                const aktif = Number(d.tukar_id) === op.id;
                return '<button type="button" data-tukar="' + op.id + '"' + (op.cukup || aktif ? '' : ' disabled') +
                    ' class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg border text-xs font-bold disabled:opacity-50 ' +
                    (aktif ? 'bg-amber-500 border-amber-500 text-white' : 'bg-white dark:bg-slate-900 border-amber-200 text-amber-700 dark:text-amber-300') + '">' +
                    '<span class="truncate">' + h(op.nama) + '</span><span class="shrink-0">' + op.poin_tukar + ' poin' + (aktif ? ' · dipakai' : (op.cukup ? '' : ' · poin kurang')) + '</span></button>';
            }).join('');

            wadah.innerHTML = '<div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 space-y-2">' +
                '<div class="text-xs font-bold text-amber-800 dark:text-amber-200">Tukar poin member (poin: ' + d.poin + ')</div>' +
                (tombol || '<div class="text-[11px] text-amber-700 dark:text-amber-300">Belum ada diskon tukar poin yang berlaku.</div>') +
                (d.tukar_id ? '<button type="button" data-tukar="0" class="text-[11px] font-bold text-rose-600 hover:underline">Lepas tukar poin</button>' : '') +
                '<div class="text-[10px] text-amber-700 dark:text-amber-300">Poin dipotong saat pesanan dibayar.</div></div>';

            wadah.querySelectorAll('[data-tukar]').forEach((b) => {
                b.addEventListener('click', () => pakaiTukar(o, Number(b.dataset.tukar)));
            });
        } catch (e) {
            wadah.innerHTML = '';
        }
    }

    async function pakaiTukar(o, diskonId) {
        try {
            const r = await api('tukar_poin', { pemesanan_id: o.id, diskon_id: diskonId }, true);
            toast(r.pesan);
            await muatTukarPoin(o);
        } catch (e) {
            toast(e.message, true);
        }
    }

    /** Blok verifikasi stok produk langsung; hanya tampil bila pesanan memuatnya. */
    function blokLangsung(o) {
        const sl = o.stok_langsung;

        if (!sl || !sl.jumlah) return '';

        return '<div id="dpStokLangsung" class="p-3 rounded-xl bg-sky-50 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800 text-xs text-sky-800 dark:text-sky-200">' +
            '<div class="font-bold">Produk langsung (' + sl.jumlah + ' item)</div>' +
            '<div class="mt-1">' + (sl.terpotong >= sl.jumlah ? 'Stok sudah terpotong.' : 'Stok belum terpotong (' + sl.terpotong + ' dari ' + sl.jumlah + ' item).') + '</div>' +
            '<button type="button" data-stok-langsung="" class="mt-2 h-9 px-3 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold"><i class="fa-solid fa-clipboard-check mr-1.5"></i>Verifikasi stok</button>' +
        '</div>';
    }

    /** Menampilkan hasil verifikasi dan mengubah tombol: cek -> potong (bila belum) -> terverifikasi. */
    function tulisStokLangsung(hasil) {
        const blok = document.getElementById('dpStokLangsung');

        if (!blok) return;

        const sudah = hasil.semua_terpotong === true;
        blok.querySelector('.mt-1').textContent = sudah
            ? 'Stok sudah terpotong semua (' + hasil.terpotong + ' dari ' + hasil.jumlah + ' item).'
            : 'Stok belum terpotong (' + hasil.terpotong + ' dari ' + hasil.jumlah + ' item).';

        const tombol = blok.querySelector('[data-stok-langsung]');
        tombol.dataset.stokLangsung = sudah ? 'sudah' : 'potong';
        tombol.disabled = sudah;
        tombol.innerHTML = sudah
            ? '<i class="fa-solid fa-circle-check mr-1.5"></i>Terverifikasi'
            : '<i class="fa-solid fa-scissors mr-1.5"></i>Potong stok sekarang';
    }

    /** Klik pertama: cek stok. Bila belum terpotong, klik berikutnya memotongnya (dengan konfirmasi). */
    async function verifikasiStokLangsung(o) {
        const tombol = document.querySelector('#dpStokLangsung [data-stok-langsung]');

        if (!tombol) return;

        try {
            if (tombol.dataset.stokLangsung === 'potong') {
                if (!confirm('Potong stok produk langsung pesanan #' + o.antrian + ' sekarang? Stok bahan baku akan dikurangi.')) return;

                tombol.disabled = true;
                const r = await api('potong_stok_langsung', { pemesanan_id: o.id }, true);
                toast(r.pesan);
            }

            tulisStokLangsung(await api('cek_stok_langsung', { pemesanan_id: o.id }));
        } catch (e) {
            tombol.disabled = false;
            toast(e.message, true);
        }
    }

    function kartu(o, baru) {
        const st = STATUS[o.status] || STATUS.menunggu;
        const aktif = o.status === 'menunggu' || o.status === 'diproses';

        const baris = itemDapur(o).map((i) =>
            '<li class="flex items-start justify-between gap-2 text-xs">' +
                '<div class="min-w-0"><span class="font-bold text-slate-800 dark:text-slate-100">' + i.jumlah + '× ' + h(i.nama) + '</span>' + lencanaItem(i) +
                (i.catatan ? '<div class="text-[11px] text-amber-600 dark:text-amber-400 mt-0.5"><i class="fa-solid fa-note-sticky mr-1"></i>' + h(i.catatan) + '</div>' : '') + '</div>' +
                '<div class="flex items-center gap-1.5 shrink-0">' + chipItem(i.status) + (aktif ? tombolItem(o, i, false) : '') + '</div>' +
            '</li>'
        ).join('');

        return '<div class="dp-kartu bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-5 flex flex-col' + (baru ? ' dp-baru' : '') + '" data-id="' + o.id + '">' +
            '<div class="flex items-start justify-between gap-3">' +
                '<div class="min-w-0"><div class="flex items-center gap-2 flex-wrap"><span class="text-lg font-black text-slate-900 dark:text-white">#' + o.antrian + '</span>' + sumberBadge(o) + tambahanBadge(o) + '</div>' +
                '<div class="text-[11px] text-slate-400 mt-1">' + tanggalPendek(o.tanggal) + '</div></div>' +
                '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border text-[10px] font-extrabold shrink-0 ' + st.kelas + '"><i class="fa-solid ' + st.ikon + '"></i> ' + st.label + '</span>' +
            '</div>' +
            '<div class="mt-3 text-sm font-extrabold text-slate-800 dark:text-slate-100 truncate"><i class="fa-regular fa-user text-slate-400 mr-1.5"></i>' + h(o.nama) + '</div>' +
            '<ul class="mt-3 space-y-2.5 flex-1">' + baris + '</ul>' +
            (o.status !== 'batal' ? progres(o) : '') +
            '<div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">' + labelBayar(o) + '<span class="text-sm font-black text-slate-900 dark:text-white">' + rp(o.total) + '</span></div>' +
            '<button type="button" data-buka="' + o.id + '" class="mt-4 w-full h-10 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black transition">Kelola Pesanan</button>' +
        '</div>';
    }

    /** Tampilan PER ITEM: satu kartu = satu item makanan / minuman yang harus dikerjakan, dengan nama pemesannya. */
    function kartuItem(o, i, baru) {
        const dimasak = i.status === 'diproses';
        const hi = o.hitung_item || {};
        const n = (hi.menunggu || 0) + (hi.diproses || 0) + (hi.selesai || 0);
        const bahan = i.mode_stok === 'otomatis' && i.status === 'menunggu' && !i.stok_terpotong
            ? '<button type="button" data-item-aksi="takaran" data-pesanan="' + o.id + '" class="h-9 px-3 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-[11px] font-bold" title="Atur takaran bahan item ini"><i class="fa-solid fa-sliders"></i></button>'
            : '';

        return '<div class="dp-kartu bg-white dark:bg-slate-900 rounded-2xl border ' + (dimasak ? 'border-amber-300 dark:border-amber-800' : 'border-slate-200 dark:border-slate-800') + ' shadow-sm p-4 flex flex-col' + (baru ? ' dp-baru' : '') + '" data-id="' + o.id + '" data-detail-kartu="' + i.id + '">' +
            '<div class="flex items-start justify-between gap-2">' +
                '<div class="min-w-0 text-[11px] text-slate-400"><span class="font-black text-slate-700 dark:text-slate-200">#' + o.antrian + '</span> · ' + h(o.nama) + ' · ' + jam(o.tanggal) + '</div>' +
                chipItem(i.status) +
            '</div>' +
            '<div class="mt-2 flex items-baseline gap-2 flex-wrap"><span class="text-2xl font-black text-slate-900 dark:text-white leading-none">' + i.jumlah + '×</span>' +
                '<span class="text-base font-extrabold text-slate-800 dark:text-slate-100">' + h(i.nama) + '</span>' + lencanaItem(i) + '</div>' +
            (i.catatan ? '<div class="mt-2 text-xs text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/30 border border-amber-100 dark:border-amber-900/50 rounded-lg px-2.5 py-1.5"><i class="fa-solid fa-note-sticky mr-1"></i>' + h(i.catatan) + '</div>' : '') +
            '<div class="mt-3 flex items-center justify-between gap-2 text-[10px] text-slate-400"><span>' + sumberBadge(o) + ' <span class="ml-1">' + (hi.selesai || 0) + '/' + n + ' item pesanan selesai</span></span>' +
                '<button type="button" data-buka="' + o.id + '" class="font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Lihat pesanan</button></div>' +
            '<div class="mt-3 flex items-center gap-2">' + bahan + '<div class="flex-1 flex justify-end">' + tombolItem(o, i, true) + '</div></div>' +
        '</div>';
    }

    /** Ringkasan "perlu dimasak": jumlah per produk dari item yang masih menunggu / dimasak. */
    function ringkasItem(daftarItem) {
        const peta = {};

        daftarItem.forEach((x) => {
            const k = x.i.produk_id + '|' + x.i.nama;
            peta[k] = peta[k] || { nama: x.i.nama, menunggu: 0, diproses: 0 };
            peta[k][x.i.status] += x.i.jumlah;
        });

        const baris = Object.keys(peta).map((k) => peta[k]).sort((a, b) => (b.menunggu + b.diproses) - (a.menunggu + a.diproses));

        if (!baris.length) return '';

        return '<div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">' +
            '<div class="text-[11px] font-black text-slate-500 uppercase tracking-wider mb-2"><i class="fa-solid fa-list-check mr-1"></i>Perlu dikerjakan sekarang</div>' +
            '<div class="flex flex-wrap gap-2">' + baris.map((b) =>
                '<span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-800 text-xs font-bold text-slate-800 dark:text-slate-100">' +
                    h(b.nama) +
                    (b.menunggu ? '<span class="px-1.5 py-0.5 rounded-md bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-200 text-[10px]">' + b.menunggu + ' menunggu</span>' : '') +
                    (b.diproses ? '<span class="px-1.5 py-0.5 rounded-md bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300 text-[10px]">' + b.diproses + ' dimasak</span>' : '') +
                '</span>').join('') + '</div></div>';
    }

    function tampilkan(idBaru) {
        const grid = $('dpGrid');
        const perItem = S.tab === 'aktif' && S.tampil === 'item';
        let daftar = S.pesanan;
        let kosong;

        if (perItem) {
            // Item yang masih perlu dikerjakan (menunggu / dimasak), urut antrean pesanan lalu urutan item.
            let item = [];

            daftar.forEach((o) => {
                if (o.status !== 'menunggu' && o.status !== 'diproses') return;
                itemDapur(o).forEach((i) => {
                    if (i.status === 'menunggu' || i.status === 'diproses') item.push({ o: o, i: i });
                });
            });

            $('dpRingkasItem').innerHTML = ringkasItem(item);
            $('dpRingkasItem').classList.toggle('hidden', item.length === 0);

            if (S.saring) item = item.filter((x) => x.i.status === S.saring);

            kosong = item.length === 0;
            grid.className = 'grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-3 sm:gap-4';
            grid.innerHTML = item.map((x) => kartuItem(x.o, x.i, idBaru && idBaru.has(x.o.id))).join('');
        } else {
            if (S.tab === 'aktif' && S.saring) {
                daftar = daftar.filter((o) => o.status === S.saring);
            }

            $('dpRingkasItem').classList.add('hidden');
            kosong = daftar.length === 0;
            grid.className = 'grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6';
            grid.innerHTML = daftar.map((o) => kartu(o, idBaru && idBaru.has(o.id))).join('');
        }

        $('dpMemuat').classList.add('hidden');
        $('dpKosong').classList.toggle('hidden', !kosong);
        $('dpTampil').classList.toggle('hidden', S.tab !== 'aktif');

        const hit = S.hitungan || {};
        const pakaiItem = S.tampil === 'item';

        $('cntAktif').textContent = pakaiItem ? (hit.item_menunggu || 0) + (hit.item_diproses || 0) : (hit.menunggu || 0) + (hit.diproses || 0);
        $('cntMenunggu').textContent = pakaiItem ? (hit.item_menunggu || 0) : (hit.menunggu || 0);
        $('cntDiproses').textContent = pakaiItem ? (hit.item_diproses || 0) : (hit.diproses || 0);
        $('dpSatuanHitung').textContent = pakaiItem ? 'item' : 'pesanan';
    }

    async function ambil(paksa) {
        if (S.sibuk || (document.hidden && !paksa)) return;
        S.sibuk = true;

        try {
            const r = await api('daftar', {
                tab: S.tab, sumber: S.sumber, q: S.q, rentang: S.rentang,
                tanda: paksa ? '' : S.tanda
            });

            S.gagalBeruntun = 0;
            $('dpGalat').classList.add('hidden');
            setKoneksi(true);

            if (!r.berubah) return;

            const lama = new Set(S.pesanan.map((o) => o.id));
            S.tanda = r.tanda;
            S.pesanan = r.pesanan;
            S.hitungan = r.hitungan;

            const baru = new Set();

            if (S.kenaiMasuk !== null) {
                S.pesanan.forEach((o) => { if (!lama.has(o.id) && o.status === 'menunggu') baru.add(o.id); });
            }

            if (baru.size && S.tab === 'aktif') {
                toast(baru.size + ' pesanan baru masuk');
                bunyi();
            }

            S.kenaiMasuk = S.hitungan.menunggu || 0;
            tampilkan(baru);

            // Modal detail yang sedang terbuka ikut disegarkan agar tombolnya sesuai status terbaru.
            if (S.terbuka) {
                const o = S.pesanan.find((x) => x.id === S.terbuka);
                if (o) renderDetail(o, false); else tutupModal('dpModalDetail');
            }
        } catch (e) {
            S.gagalBeruntun++;
            setKoneksi(false);

            if (S.gagalBeruntun >= 2) {
                const g = $('dpGalat');
                g.textContent = e.message;
                g.classList.remove('hidden');
                $('dpMemuat').classList.add('hidden');
            }
        } finally {
            S.sibuk = false;
        }
    }

    function setKoneksi(ok) {
        const el = $('dpStatusKoneksi');
        el.className = 'shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-extrabold border ' +
            (ok ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20' : 'bg-rose-500/10 text-rose-600 border-rose-500/20');
        el.innerHTML = '<span class="w-1.5 h-1.5 rounded-full ' + (ok ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500') + '"></span> ' + (ok ? 'Langsung' : 'Terputus');
    }

    /* --------------------------------------------------------------- DETAIL */
    function renderDetail(o, muatRiwayat) {
        S.terbuka = o.id;
        const st = STATUS[o.status] || STATUS.menunggu;

        $('dpDetailJudul').textContent = 'Pesanan #' + o.antrian + ' · ' + o.nama;
        $('dpDetailSub').textContent = (o.sumber === 'qr_order' ? 'QR Order' : 'Kasir') + (o.meja ? ' · ' + o.meja : '') + ' · ' + tanggalPendek(o.tanggal) + (o.telepon ? ' · ' + o.telepon : '') + (o.tambahan > 0 ? ' · ada tambahan dari kasir (lihat riwayat)' : '');

        const aktif = o.status === 'menunggu' || o.status === 'diproses';

        const item = itemDapur(o).map((i) =>
            '<div class="flex items-start justify-between gap-3 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">' +
                '<div class="min-w-0"><div class="font-bold text-slate-800 dark:text-slate-100">' + i.jumlah + '× ' + h(i.nama) + lencanaItem(i) + '</div>' +
                (i.catatan ? '<div class="text-amber-600 dark:text-amber-400 mt-1"><i class="fa-solid fa-note-sticky mr-1"></i>' + h(i.catatan) + '</div>' : '') +
                '<div class="mt-1.5 flex items-center gap-2 flex-wrap">' + chipItem(i.status) +
                    (i.diproses_pada ? '<span class="text-[10px] text-slate-400">dimasak ' + jam(i.diproses_pada) + '</span>' : '') +
                    (i.selesai_pada ? '<span class="text-[10px] text-slate-400">selesai ' + jam(i.selesai_pada) + '</span>' : '') + '</div></div>' +
                '<div class="flex flex-col items-end gap-2 shrink-0"><div class="font-bold text-slate-600 dark:text-slate-300">' + rp(i.subtotal) + '</div>' + (Number(i.diskon) > 0 ? '<div class="text-[10px] font-bold text-emerald-600" title="' + h(i.diskon_nama || 'Diskon') + '">Diskon −' + rp(i.diskon) + '</div>' : '') + (aktif ? tombolItem(o, i, false) : '') + '</div>' +
            '</div>'
        ).join('');

        $('dpDetailIsi').innerHTML =
            '<div class="flex items-center justify-between gap-2 flex-wrap">' +
                '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border text-[10px] font-extrabold ' + st.kelas + '"><i class="fa-solid ' + st.ikon + '"></i> ' + st.label + '</span>' +
                labelBayar(o) + '</div>' +
            (o.status !== 'batal' ? progres(o) : '') +
            '<div class="space-y-2">' + item + '</div>' +
            blokLangsung(o) +
            '<div id="dpTukarPoin"></div>' +
            '<div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800"><span class="text-slate-500">Total</span><span class="text-base font-black text-slate-900 dark:text-white">' + rp(o.total) + '</span></div>' +
            (!o.dibayar && !o.berhutang && o.status !== 'batal' ? '<div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-amber-700 dark:text-amber-300">Belum dibayar. Pembayaran diterima kasir lewat tombol <strong>Pesanan Pelanggan</strong> di halaman Kasir.</div>' : '') +
            (o.berhutang && o.dibayar && o.status !== 'batal' ? '<div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300">Piutang pesanan ini sudah <strong>lunas</strong>, jadi transaksinya tercatat <strong>selesai</strong> (masuk Riwayat Transaksi).</div>' : '') +
            (o.berhutang && !o.dibayar && o.status !== 'batal' ? '<div class="p-3 rounded-xl bg-violet-50 dark:bg-violet-950/30 border border-violet-200 dark:border-violet-800 text-violet-700 dark:text-violet-300">Pesanan ini dicatat <strong>berhutang</strong>. Pembayarannya diterima lewat halaman <strong>Tagihan</strong> (piutang pelanggan).</div>' : '') +
            '<div><div class="text-[11px] font-black text-slate-500 uppercase tracking-wider mb-2">Riwayat Pemesanan</div><div id="dpRiwayat" class="space-y-2 text-[11px] text-slate-500">Memuat...</div></div>';

        if (!o.dibayar && o.status !== 'batal') {
            muatTukarPoin(o);
        }

        const tombolLangsung = document.querySelector('#dpStokLangsung [data-stok-langsung]');

        if (tombolLangsung) {
            tombolLangsung.addEventListener('click', () => verifikasiStokLangsung(o));
        }

        const hi = o.hitung_item || {};
        const aksi = [];

        // Batalkan hanya selama belum ada item dapur yang dikerjakan (bahan belum terpakai).
        // Pesanan yang hanya berisi produk langsung boleh dibatalkan; stoknya dikembalikan oleh server.
        const bisaBatal = o.status !== 'batal' && (itemDapur(o).length === 0 || (o.status === 'menunggu' && !o.ada_terkunci));

        if (bisaBatal) {
            aksi.push('<button type="button" data-aksi="batalkan" class="h-10 px-4 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 text-rose-600 text-xs font-bold">Batalkan</button>');
        }

        if (aktif && (hi.menunggu || 0) > 0) {
            aksi.push('<button type="button" data-aksi="takaran" class="h-10 px-4 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold"><i class="fa-solid fa-sliders mr-1.5"></i>Atur Bahan</button>');
            aksi.push('<button type="button" data-aksi="proses" class="h-10 px-5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black"><i class="fa-solid fa-fire-burner mr-1.5"></i>Proses Semua (' + hi.menunggu + ')</button>');
        }

        if (aktif && (hi.diproses || 0) > 0) {
            aksi.push('<button type="button" data-aksi="selesai" class="h-10 px-5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black"><i class="fa-solid fa-circle-check mr-1.5"></i>Selesaikan Semua (' + hi.diproses + ')</button>');
        }

        $('dpDetailAksi').innerHTML = aksi.join('') || '<span class="text-[11px] text-slate-400">Tidak ada tindakan untuk pesanan ini.</span>';

        bukaModal('dpModalDetail');

        if (muatRiwayat !== false) muatRiwayatDetail(o.id);
        else if (S.riwayatCache && S.riwayatCache.id === o.id) tulisRiwayat(S.riwayatCache.data);
    }

    function tulisRiwayat(daftar) {
        const el = $('dpRiwayat');
        if (!el) return;

        el.innerHTML = daftar.length ? daftar.map((r) =>
            '<div class="flex gap-2"><span class="w-1.5 h-1.5 rounded-full bg-indigo-400 mt-1.5 shrink-0"></span><div><div class="text-slate-600 dark:text-slate-300">' + h(r.keterangan) + '</div>' +
            '<div class="text-[10px] text-slate-400">' + tanggalPendek(r.dibuat_pada) + (r.oleh ? ' · ' + h(r.oleh) : '') + '</div></div></div>'
        ).join('') : '<div class="text-slate-400">Belum ada catatan.</div>';
    }

    async function muatRiwayatDetail(id) {
        try {
            const r = await api('detail', { pemesanan_id: id });
            S.riwayatCache = { id: id, data: r.riwayat };
            S.takaranCache = { id: id, data: r.takaran };
            if (S.terbuka === id) tulisRiwayat(r.riwayat);
        } catch (e) {
            const el = $('dpRiwayat');
            if (el) el.textContent = e.message;
        }
    }

    async function jalankan(aksi, o) {
        const hi = o.hitung_item || {};
        const teks = {
            proses: 'Proses SEMUA item yang menunggu pada pesanan #' + o.antrian + ' (' + (hi.menunggu || 0) + ' item)? Bahan baku semua item itu dikurangi dari stok sekarang.',
            selesai: 'Selesaikan semua item yang sedang dimasak pada pesanan #' + o.antrian + ' (' + (hi.diproses || 0) + ' item)?',
            batalkan: 'Batalkan pesanan #' + o.antrian + ' (' + o.nama + ')?' + (o.dibayar ? ' Pembayarannya akan dicatat sebagai uang keluar.' : '') + (o.berhutang ? ' Catatan piutangnya ikut dihapus.' : '')
        }[aksi];

        if (!confirm(teks)) return;

        const tombol = document.querySelectorAll('#dpDetailAksi button');
        tombol.forEach((b) => { b.disabled = true; b.classList.add('opacity-50'); });

        try {
            const r = await api(aksi, { pemesanan_id: o.id }, true);
            toast(r.pesan);
            tutupModal('dpModalDetail');
            await ambil(true);
        } catch (e) {
            toast(e.message, true);
            tombol.forEach((b) => { b.disabled = false; b.classList.remove('opacity-50'); });
            ambil(true);
        }
    }

    /** Proses / selesaikan SATU item. Tanpa konfirmasi supaya cepat di dapur; tombol dikunci selama permintaan berjalan. */
    async function jalankanItem(aksi, detailId, tombol) {
        if (tombol) {
            tombol.disabled = true;
            tombol.classList.add('opacity-50');
        }

        try {
            const r = await api(aksi, { detail_id: detailId }, true);
            toast(r.pesan);
            S.riwayatCache = null;
            S.takaranCache = null;
            await ambil(true);
        } catch (e) {
            toast(e.message, true);
            ambil(true);
        }
    }

    /* -------------------------------------------------------------- TAKARAN */
    function barisBahan(pilihan, b) {
        const opsi = pilihan.map((p) => '<option value="' + p.id + '"' + (Number(p.id) === Number(b.bahan_baku_id) ? ' selected' : '') + ' data-satuan="' + h(p.satuan) + '">' + h(p.nama) + '</option>').join('');

        return '<div class="tk-bahan flex items-center gap-2">' +
            '<select class="tk-pilih flex-1 min-w-0 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2 py-2 text-xs text-slate-900 dark:text-white outline-none">' + opsi + '</select>' +
            '<input type="number" min="0" step="0.01" value="' + h(b.jumlah) + '" class="tk-jumlah w-24 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2 py-2 text-xs text-right text-slate-900 dark:text-white outline-none">' +
            '<span class="tk-satuan w-12 text-[10px] text-slate-400 shrink-0">' + h(b.satuan) + '</span>' +
            '<button type="button" class="tk-hapus w-8 h-8 rounded-lg text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30 shrink-0" aria-label="Hapus bahan"><i class="fa-solid fa-trash-can text-xs"></i></button>' +
        '</div>';
    }

    function renderTakaran(o, data) {
        $('dpTakaranSub').textContent = 'Pesanan #' + o.antrian + ' · ' + o.nama;

        const kunci = !data.bisa_diubah;

        $('dpTakaranIsi').innerHTML = (kunci ? '<div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-amber-700 dark:text-amber-300 text-xs">Semua item pesanan ini sudah diproses; takaran tidak bisa diubah lagi.</div>' : '') +
            data.baris.map((b) => {
                if (!b.dapat_diedit) {
                    const sudah = b.status && b.status !== 'menunggu';

                    return '<div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800"><div class="flex items-center justify-between gap-2"><div class="text-xs font-bold text-slate-800 dark:text-slate-100">' + b.jumlah + '× ' + h(b.produk) + '</div>' + (b.status ? chipItem(b.status) : '') + '</div>' +
                        '<div class="text-[11px] text-slate-400 mt-1">' + (sudah ? 'Item ini sudah diproses, bahannya sudah dikurangi; takaran terkunci.' : 'Stok produk ini dicatat manual, tidak ada takaran bahan.') + '</div></div>';
                }

                const daftar = b.bahan.map((x) => barisBahan(data.pilihan_bahan, x)).join('');

                return '<div class="tk-baris p-4 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-3" data-detail="' + b.detail_id + '">' +
                    '<div class="flex items-center justify-between gap-2"><div class="text-xs font-black text-slate-800 dark:text-slate-100">' + b.jumlah + '× ' + h(b.produk) +
                    (b.diedit ? ' <span class="text-[10px] font-bold text-indigo-500">(diedit)</span>' : '') + '</div></div>' +
                    '<div class="tk-daftar space-y-2">' + (daftar || '<div class="tk-kosong text-[11px] text-slate-400">Produk ini belum punya resep. Tambahkan bahan bila perlu.</div>') + '</div>' +
                    (kunci ? '' : '<div class="flex flex-wrap items-center gap-2 pt-1">' +
                        '<button type="button" class="tk-tambah h-8 px-3 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-[11px] font-bold"><i class="fa-solid fa-plus mr-1"></i>Bahan</button>' +
                        '<button type="button" class="tk-reset h-8 px-3 rounded-lg text-slate-500 text-[11px] font-bold hover:bg-slate-100 dark:hover:bg-slate-800">Kembali ke resep</button>' +
                        '<button type="button" class="tk-simpan h-8 px-4 rounded-lg bg-indigo-600 text-white text-[11px] font-black ml-auto">Simpan</button></div>') +
                '</div>';
            }).join('');

        bukaModal('dpModalTakaran');
    }

    async function bukaTakaran(o) {
        try {
            let data = S.takaranCache && S.takaranCache.id === o.id ? S.takaranCache.data : null;

            if (!data) {
                data = (await api('detail', { pemesanan_id: o.id })).takaran;
            }

            S.takaranAktif = { id: o.id, data: data };
            renderTakaran(o, data);
        } catch (e) {
            toast(e.message, true);
        }
    }

    async function aksiTakaran(e) {
        const baris = e.target.closest('.tk-baris');
        if (!baris || !S.takaranAktif) return;

        const data = S.takaranAktif.data;
        const detailId = Number(baris.dataset.detail);

        if (e.target.closest('.tk-hapus')) {
            e.target.closest('.tk-bahan').remove();
            return;
        }

        if (e.target.closest('.tk-tambah')) {
            const daftar = baris.querySelector('.tk-daftar');
            const kosong = daftar.querySelector('.tk-kosong');
            if (kosong) kosong.remove();
            const p = data.pilihan_bahan[0];
            if (!p) { toast('Belum ada bahan aktif di toko ini.', true); return; }
            daftar.insertAdjacentHTML('beforeend', barisBahan(data.pilihan_bahan, { bahan_baku_id: p.id, jumlah: 0, satuan: p.satuan }));
            return;
        }

        const reset = e.target.closest('.tk-reset');
        const simpan = e.target.closest('.tk-simpan');
        if (!reset && !simpan) return;

        const tombol = reset || simpan;
        tombol.disabled = true;

        try {
            let r;

            if (reset) {
                r = await api('reset_takaran', { detail_id: detailId }, true);
            } else {
                const bahan = Array.from(baris.querySelectorAll('.tk-bahan')).map((x) => ({
                    bahan_baku_id: Number(x.querySelector('.tk-pilih').value),
                    jumlah: Number(x.querySelector('.tk-jumlah').value || 0)
                }));
                r = await api('simpan_takaran', { detail_id: detailId, bahan: JSON.stringify(bahan) }, true);
            }

            toast(r.pesan);
            S.takaranCache = null;
            tutupModal('dpModalTakaran');
            await ambil(true);
        } catch (err) {
            toast(err.message, true);
            tombol.disabled = false;
        }
    }

    /* ------------------------------------------------------------------ INIT */
    function aturTab() {
        document.querySelectorAll('.dp-tab').forEach((b) => {
            const aktif = b.dataset.tab === S.tab && b.dataset.saring === S.saring;
            b.className = 'dp-tab shrink-0 px-4 py-2.5 rounded-xl text-xs font-bold transition ' +
                (aktif ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300');
        });

        document.querySelectorAll('.dp-sumber').forEach((b) => {
            const aktif = b.dataset.sumber === S.sumber;
            b.className = 'dp-sumber shrink-0 px-3.5 py-2 rounded-xl text-xs font-semibold transition ' +
                (aktif ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400');
        });

        $('dpRentang').classList.toggle('hidden', S.tab !== 'riwayat');

        document.querySelectorAll('.dp-tampil').forEach((b) => {
            const aktif = b.dataset.tampil === S.tampil;
            b.className = 'dp-tampil px-3.5 py-2 rounded-lg text-xs font-bold transition ' +
                (aktif ? 'bg-white dark:bg-slate-700 text-indigo-600 dark:text-indigo-300 shadow-sm' : 'text-slate-500 dark:text-slate-400');
        });
    }

    function pasang() {
        document.querySelectorAll('.dp-tab').forEach((b) => b.addEventListener('click', () => {
            const pindahTab = S.tab !== b.dataset.tab;
            S.tab = b.dataset.tab;
            S.saring = b.dataset.saring;
            aturTab();

            if (pindahTab) {
                S.pesanan = [];
                $('dpGrid').innerHTML = '';
                $('dpMemuat').classList.remove('hidden');
                $('dpKosong').classList.add('hidden');
                S.kenaiMasuk = null;
                ambil(true);
            } else {
                tampilkan();
            }
        }));

        document.querySelectorAll('.dp-sumber').forEach((b) => b.addEventListener('click', () => {
            S.sumber = b.dataset.sumber;
            aturTab();
            ambil(true);
        }));

        $('dpRentang').addEventListener('change', (e) => { S.rentang = e.target.value; ambil(true); });

        let waktuCari;
        $('dpCari').addEventListener('input', (e) => {
            clearTimeout(waktuCari);
            waktuCari = setTimeout(() => { S.q = e.target.value.trim(); ambil(true); }, 350);
        });

        // Aksi per item (papan per item, kartu pesanan, dan rincian di modal): Proses / Selesai / Atur Bahan.
        const klikItem = (e) => {
            const t = e.target.closest('[data-item-aksi]');
            if (!t) return false;

            if (t.dataset.itemAksi === 'takaran') {
                const o = S.pesanan.find((x) => x.id === Number(t.dataset.pesanan));
                if (o) bukaTakaran(o);
            } else {
                jalankanItem(t.dataset.itemAksi, Number(t.dataset.detail), t);
            }

            return true;
        };

        $('dpGrid').addEventListener('click', (e) => {
            if (klikItem(e)) return;

            const b = e.target.closest('[data-buka]');
            if (!b) return;
            const o = S.pesanan.find((x) => x.id === Number(b.dataset.buka));
            if (o) renderDetail(o, true);
        });

        $('dpDetailIsi').addEventListener('click', klikItem);

        document.querySelectorAll('.dp-tampil').forEach((b) => b.addEventListener('click', () => {
            S.tampil = b.dataset.tampil;

            try { localStorage.setItem('dp_tampil', S.tampil); } catch (err) { /* diam */ }

            aturTab();
            tampilkan();
        }));

        $('dpDetailAksi').addEventListener('click', (e) => {
            const b = e.target.closest('[data-aksi]');
            const o = S.pesanan.find((x) => x.id === S.terbuka);
            if (!b || !o) return;
            if (b.dataset.aksi === 'takaran') bukaTakaran(o); else jalankan(b.dataset.aksi, o);
        });

        $('dpTakaranIsi').addEventListener('click', aksiTakaran);
        $('dpTakaranIsi').addEventListener('change', (e) => {
            const pilih = e.target.closest('.tk-pilih');
            if (!pilih) return;
            const opsi = pilih.options[pilih.selectedIndex];
            pilih.closest('.tk-bahan').querySelector('.tk-satuan').textContent = opsi ? opsi.dataset.satuan : '';
        });

        document.querySelectorAll('[data-tutup]').forEach((b) => b.addEventListener('click', () => tutupModal(b.dataset.tutup)));
        document.querySelectorAll('.dp-modal').forEach((m) => m.addEventListener('click', (e) => { if (e.target === m) tutupModal(m.id); }));
        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            if (!$('dpModalTakaran').classList.contains('hidden')) tutupModal('dpModalTakaran');
            else if (!$('dpModalDetail').classList.contains('hidden')) tutupModal('dpModalDetail');
        });

        document.addEventListener('visibilitychange', () => { if (!document.hidden) ambil(true); });
        setInterval(() => ambil(false), CFG.interval || 5000);
    }

    document.addEventListener('DOMContentLoaded', () => {
        try {
            const simpan = localStorage.getItem('dp_tampil');
            if (simpan === 'item' || simpan === 'pesanan') S.tampil = simpan;
        } catch (err) { /* diam */ }

        pasang();
        aturTab();
        ambil(true);
    });
})();
