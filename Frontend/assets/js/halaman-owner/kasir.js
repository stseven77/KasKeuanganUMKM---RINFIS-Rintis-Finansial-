/*
| assets/js/halaman-owner/kasir.js
|
| Pelengkap kasir.php (dimuat SESUDAH skrip utama halaman, memakai variabel globalnya:
| products, cart, renderCart, showModal, hideModal, rupiah, formatStock, getProduct, ...).
| Mengurus:
|   - stok yang tampil berkurang oleh pesanan "menunggu" + pembaruan tanpa refresh (polling ringan)
|   - lencana "Pesanan Pelanggan" (QR Order + bayar-nanti) dan daftarnya di modal
|   - mode "pesanan pelanggan": isi pesanan dimuat ke keranjang, kasir hanya membetulkan lalu menerima bayar
|   - bayar sekarang / bayar nanti lewat fetch (tanpa muat ulang halaman)
|   - penilaian pelanggan (bintang 1-5 + komentar), HANYA untuk pesanan kasir yang SELESAI dan LUNAS:
|       jendela "Pembayaran Berhasil" (bayar nanti: pesanan sudah selesai saat dibayar) atau daftar
|       "Panggil & Rating" (bayar di depan, tunggu selesai). Aksi `feedback`, `rating_daftar`, `rating_lewati`.
|     Pesanan QR Order tidak dinilai di sini: pelanggan menilai sendiri di halaman pesan.
|   - edit pesanan pelanggan: menunggu = bebas (boleh tambah produk); diproses = HANYA tambah (porsi / produk)
| Semua permintaan ke process/transaksi/kasir_process.php (JSON). Konfigurasi: window.KASIR_CFG.
*/
(function () {
    'use strict';

    const CFG = window.KASIR_CFG || {};
    let mode = null;          // pesanan pelanggan yang sedang dimuat ke keranjang, atau null
    let cadangan = null;      // {id: {harga, stok, fisik, tertahan}} sebelum mode pesanan dimulai
    let payMode = 'sekarang'; // 'sekarang' | 'nanti'
    let tanda = '';
    let daftar = [];
    let jumlahBelumBayar = null;
    let sedangBertanya = false;
    let rating = { daftar: [], siap: 0 }; // pesanan kasir lunas yang menunggu dipanggil / dinilai

    const $ = (id) => document.getElementById(id);
    const h = (v) => escapeHtml(v);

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
        let el = $('kasirToast');

        if (!el) {
            el = document.createElement('div');
            el.id = 'kasirToast';
            el.setAttribute('role', 'status');
            el.className = 'fixed left-1/2 -translate-x-1/2 top-4 z-[130] max-w-[92vw] px-4 py-2.5 rounded-xl text-white text-xs font-bold shadow-xl transition-opacity opacity-0 pointer-events-none';
            document.body.appendChild(el);
        }

        el.textContent = pesan;
        el.classList.toggle('bg-rose-600', !!galat);
        el.classList.toggle('bg-slate-900', !galat);
        el.classList.remove('opacity-0');
        clearTimeout(el._t);
        el._t = setTimeout(() => el.classList.add('opacity-0'), 3200);
    }

    function bunyi() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const c = new Ctx();
            const o = c.createOscillator();
            const g = c.createGain();
            o.type = 'sine';
            o.frequency.value = 880;
            g.gain.setValueAtTime(0.0001, c.currentTime);
            g.gain.exponentialRampToValueAtTime(0.15, c.currentTime + 0.02);
            g.gain.exponentialRampToValueAtTime(0.0001, c.currentTime + 0.35);
            o.connect(g);
            g.connect(c.destination);
            o.start();
            o.stop(c.currentTime + 0.4);
        } catch (e) { /* diam: browser memblokir suara sebelum ada interaksi */ }
    }

    /* ----------------------------------------------------------- STOK (kartu) */
    function labelStok(p) {
        let t = 'Stok: ' + formatStock(p.stok);
        if (Number(p.tertahan) > 0) t += ' · ' + formatStock(p.tertahan) + ' dipesan';
        return t;
    }

    function segarkanKartu(p) {
        const kartu = document.querySelector('.kasir-product-card[data-id="' + p.id + '"]');
        if (!kartu) return;

        const habis = Number(p.stok) <= 0;
        kartu.dataset.stok = p.stok;
        kartu.classList.toggle('kasir-disabled', habis);

        const lbl = kartu.querySelector('[data-stok-label]');
        if (lbl) {
            lbl.textContent = labelStok(p);
            lbl.classList.toggle('text-rose-500', habis);
            lbl.classList.toggle('text-slate-400', !habis);
        }

        const plus = kartu.querySelector('[data-plus]');
        const lewat = kartu.querySelector('[data-habis]');
        if (plus) plus.classList.toggle('hidden', habis);
        if (lewat) lewat.classList.toggle('hidden', !habis);
    }

    /** Terapkan {id: {stok, fisik, tertahan}} dari server ke data produk dan kartu. */
    function terapkanStok(peta) {
        const berkurang = [];

        products.forEach((p) => {
            const s = peta[p.id];
            const lama = Number(p.stok);

            p.stok = s ? Number(s.stok) : 0;
            p.fisik = s ? Number(s.fisik) : 0;
            p.tertahan = s ? Number(s.tertahan) : 0;
            segarkanKartu(p);

            if (lama > p.stok) {
                const baris = cart.find((x) => Number(x.produk_id) === Number(p.id));
                if (baris && baris.jumlah > p.stok) berkurang.push(p.nama);
            }
        });

        // Keranjang tidak boleh melebihi stok terbaru (pesanan lain baru masuk): turunkan jumlahnya.
        let diubah = false;
        cart = cart.filter((x) => {
            const p = getProduct(x.produk_id);
            if (!p || p.stok === null || p.stok === undefined) return true;
            if (x.jumlah > Number(p.stok)) {
                diubah = true;
                x.jumlah = Math.floor(Number(p.stok));
            }
            return x.jumlah > 0;
        });

        if (diubah) {
            renderCart();
            toast('Stok ' + berkurang.join(', ') + ' berkurang karena ada pesanan lain; keranjang disesuaikan.', true);
        }
    }

    /* ------------------------------------------------- LENCANA + DAFTAR PESANAN */
    function terapkanHitungan(hit) {
        if (!hit) return;
        const n = Number(hit.belum_bayar || 0);
        const badge = $('badgePesanan');

        if (badge) {
            badge.textContent = n > 99 ? '99+' : String(n);
            badge.classList.toggle('hidden', n === 0);
        }

        if (jumlahBelumBayar !== null && Number(hit.belum_bayar_qr || 0) > (CFG.qrTerakhir || 0)) {
            toast('Pesanan baru dari pelanggan masuk.');
            bunyi();
        }

        CFG.qrTerakhir = Number(hit.belum_bayar_qr || 0);
        jumlahBelumBayar = n;
    }

    const LABEL_STATUS = {
        menunggu: ['Menunggu', 'bg-amber-50 text-amber-600 border-amber-200'],
        diproses: ['Diproses', 'bg-blue-50 text-blue-600 border-blue-200'],
        selesai: ['Selesai', 'bg-emerald-50 text-emerald-600 border-emerald-200']
    };

    function renderDaftar() {
        const el = $('daftarPesananPelanggan');
        if (!el) return;

        $('pesananKosong').classList.toggle('hidden', daftar.length !== 0);

        el.innerHTML = daftar.map((o) => {
            const st = LABEL_STATUS[o.status] || LABEL_STATUS.menunggu;
            const ringkas = o.item.slice(0, 3).map((i) => i.jumlah + '× ' + h(i.nama)).join(', ') + (o.item.length > 3 ? ' +' + (o.item.length - 3) + ' lagi' : '');

            return '<button type="button" data-id="' + o.id + '" class="pesanan-kartu w-full text-left rounded-2xl border border-slate-200 dark:border-slate-700 hover:border-indigo-300 dark:hover:border-indigo-700 p-3 transition">' +
                '<div class="flex items-start justify-between gap-2">' +
                    '<div class="min-w-0"><div class="text-xs font-black text-slate-900 dark:text-white truncate">#' + o.antrian + ' · ' + h(o.nama) + '</div>' +
                    '<div class="text-[10px] text-slate-400 mt-0.5">' + (o.sumber === 'qr_order' ? '<span class="font-bold text-indigo-500">QR ORDER</span>' : 'Kasir (bayar nanti)') + (o.meja ? ' · <span class="font-bold text-emerald-600">' + h(o.meja) + '</span>' : '') + ' · ' + h(String(o.tanggal).slice(11, 16)) + '</div></div>' +
                    '<span class="px-2 py-1 rounded-lg text-[10px] font-bold border shrink-0 ' + st[1] + '">' + st[0] + '</span>' +
                '</div>' +
                '<div class="text-[11px] text-slate-500 dark:text-slate-400 mt-2 line-clamp-2">' + ringkas + '</div>' +
                '<div class="flex items-center justify-between mt-2"><span class="text-sm font-black text-indigo-600 dark:text-indigo-300">' + rupiah(o.total) + '</span>' +
                '<span class="text-[10px] font-bold text-slate-400">Ketuk untuk bayar <i class="fa-solid fa-chevron-right"></i></span></div></button>';
        }).join('');
    }

    async function bukaDaftar() {
        showModal('modalPesanan', 'modalPesananBox');
        renderDaftar();

        try {
            const r = await api('pesanan_belum_bayar');
            daftar = r.pesanan;
            terapkanHitungan(r.hitungan);
            renderDaftar();
        } catch (e) {
            toast(e.message, true);
        }
    }

    function tutupDaftar() {
        const m = $('modalPesanan');
        if (m && !m.classList.contains('hidden')) hideModal('modalPesanan', 'modalPesananBox');
    }

    /* --------------------------------------------------------- MODE PESANAN */
    function tampilBanner() {
        const el = $('editBanner');
        if (!el) return;

        el.classList.toggle('hidden', !mode);
        $('namaPelanggan').disabled = !!mode;
        $('nomorTelepon').disabled = !!mode;

        const kosongkan = document.querySelector('button[onclick="clearCart()"]');
        if (kosongkan) kosongkan.classList.toggle('hidden', !!mode);

        if (!mode) { el.innerHTML = ''; return; }

        el.innerHTML =
            '<div class="rounded-2xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50 dark:bg-indigo-950/30 p-3 mb-3">' +
                '<div class="flex items-start justify-between gap-2"><div class="min-w-0">' +
                    '<div class="text-xs font-black text-indigo-800 dark:text-indigo-200 truncate">Pesanan #' + mode.antrian + ' · ' + h(mode.nama) + '</div>' +
                    '<div class="text-[10px] text-indigo-700 dark:text-indigo-300 mt-0.5">' + (mode.sumber === 'qr_order' ? 'Dari QR Order' : 'Bayar nanti') + ' · ' + h((LABEL_STATUS[mode.status] || ['?'])[0]) + '</div></div>' +
                    '<button type="button" id="btnKeluarMode" class="text-[10px] font-bold text-indigo-700 dark:text-indigo-300 underline shrink-0">Tutup</button></div>' +
                '<div class="text-[10px] text-indigo-700 dark:text-indigo-300 mt-2 leading-relaxed">' +
                    (mode.terkunci ? 'Pesanan sudah selesai, isinya terkunci. Kasir hanya menerima pembayaran.'
                        : (mode.hanyaTambah ? 'Sebagian item sudah dikerjakan dapur: porsi itu hanya bisa DITAMBAH, tidak bisa dikurangi, dihapus, atau diubah catatannya. Item yang masih menunggu bebas diubah; tambahan masuk sebagai item baru dan stoknya berkurang saat diproses dapur.'
                                            : 'Betulkan jumlah / catatan, hapus atau tambah produk, lalu bayar atau simpan perubahan.')) + '</div>' +
                (mode.terkunci ? '' : '<div class="grid ' + (mode.hanyaTambah ? 'grid-cols-1' : 'grid-cols-2') + ' gap-2 mt-3">' +
                    '<button type="button" id="btnSimpanEdit" class="h-9 rounded-xl bg-white dark:bg-slate-800 border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-300 text-[11px] font-black">' + (mode.hanyaTambah ? 'Simpan Tambahan' : 'Simpan Perubahan') + '</button>' +
                    (mode.hanyaTambah ? '' : '<button type="button" id="btnBatalPesanan" class="h-9 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 text-rose-600 text-[11px] font-black">Batalkan Pesanan</button>') + '</div>') +
            '</div>';

        $('btnKeluarMode').onclick = () => keluarMode();
        if ($('btnSimpanEdit')) $('btnSimpanEdit').onclick = simpanPerubahan;
        if ($('btnBatalPesanan')) $('btnBatalPesanan').onclick = batalkanPesanan;
    }

    /**
     * Item pesanan digabung per PRODUK untuk keranjang. Server (PemesananService::keJson) sudah mengirim `item_kasir`;
     * bila tidak ada (payload lama), gabungkan dari baris `item` sendiri: pesanan diproses / selesai dianggap terkunci semua.
     */
    function itemKasir(o) {
        if (Array.isArray(o.item_kasir)) return o.item_kasir;

        const kunci = o.status === 'diproses' || o.status === 'selesai';
        const peta = {};

        (o.item || []).forEach((i) => {
            const k = Number(i.produk_id);
            peta[k] = peta[k] || { produk_id: k, nama: i.nama, jumlah: 0, terkunci: 0, harga: i.harga, catatan: i.catatan || '' };
            peta[k].jumlah += Number(i.jumlah);

            if (kunci) peta[k].terkunci += Number(i.jumlah);
        });

        return Object.keys(peta).map((k) => peta[k]);
    }

    async function muatPesanan(id) {
        try {
            const r = await api('pesanan', { pemesanan_id: id });
            const o = r.pesanan;

            if (!mode) {
                cadangan = {};
                products.forEach((p) => { cadangan[p.id] = { harga: p.harga, stok: p.stok, fisik: p.fisik, tertahan: p.tertahan }; });
            }

            // Stok & batas jumlah dihitung TANPA porsi pesanan ini sendiri (porsinya akan dipakai pesanan ini).
            products.forEach((p) => { if (r.stok[p.id]) { p.stok = Number(r.stok[p.id].stok); p.tertahan = 0; } });

            // 13-11-2026: kasir mengedit per PRODUK (item_kasir = baris detail yang digabung per produk). `terkunci` = porsi yang
            // sudah dikerjakan dapur (stoknya sudah berkurang): tidak boleh dikurangi / dihapus / diubah catatannya.
            const awal = {};

            cart = itemKasir(o).map((i) => {
                let p = getProduct(i.produk_id);

                if (!p) {
                    p = { id: Number(i.produk_id), nama: i.nama, harga: i.harga, foto: '', deskripsi: '', satuan: '', kategori: '', stok: i.jumlah };
                    products.push(p);
                }

                p.harga = i.harga; // harga saat pesanan dibuat
                awal[Number(i.produk_id)] = Number(i.terkunci) || 0;

                return { produk_id: Number(i.produk_id), jumlah: i.jumlah, catatan_item: i.catatan || '' };
            });

            // Batas jumlah per produk = porsi yang sudah dikerjakan (stoknya sudah berkurang) + stok yang masih tersedia.
            products.forEach((p) => { if (r.stok[p.id] && awal[p.id]) p.stok = Number(p.stok) + awal[p.id]; });

            mode = {
                id: o.id, antrian: o.antrian, nama: o.nama, sumber: o.sumber, status: o.status,
                terkunci: o.status === 'selesai',      // selesai: isi terkunci, kasir hanya menerima pembayaran
                hanyaTambah: o.ada_terkunci !== undefined ? !!o.ada_terkunci : o.status === 'diproses', // sebagian item sudah dikerjakan: porsi itu hanya bisa ditambah
                awal: awal, dibayar: o.dibayar
            };
            // Pesanan yang dimuat: tukar poin mengikuti yang tersimpan di pesanan itu, sampai kasir memilih sendiri.
            tukarDiskonId = null;
            $('namaPelanggan').value = o.nama;
            $('nomorTelepon').value = o.telepon || '';

            tutupDaftar();
            tampilBanner();
            renderCart();

            if (window.innerWidth < 1024) openCart();
        } catch (e) {
            toast(e.message, true);
        }
    }

    function keluarMode(tanyaDulu) {
        if (!mode) return;
        if (tanyaDulu !== false && !confirm('Tutup pesanan ini? Perubahan yang belum disimpan akan hilang.')) return;

        if (cadangan) {
            products.forEach((p) => { const c = cadangan[p.id]; if (c) { p.harga = c.harga; p.stok = c.stok; p.fisik = c.fisik; p.tertahan = c.tertahan; } });
            products.forEach(segarkanKartu);
        }

        mode = null;
        tukarDiskonId = 0;
        cadangan = null;
        cart = [];
        $('namaPelanggan').value = 'Pelanggan Umum';
        $('nomorTelepon').value = '';
        cekTerakhir = null;
        kosongkanStatusPelanggan();
        tampilBanner();
        renderCart();
        denyut(true);
    }

    async function simpanPerubahan() {
        if (!mode) return;

        try {
            const id = mode.id;
            await api('edit_pesanan', { pemesanan_id: id, items: JSON.stringify(cart) }, true);
            toast(mode.hanyaTambah ? 'Tambahan pesanan disimpan, item baru menunggu diproses dapur.' : 'Perubahan pesanan disimpan.');
            denyut(true);
            // Muat ulang dari server: batas minimum porsi (pesanan diproses) dan stok tersedia ikut menyesuaikan yang baru disimpan.
            if (mode && mode.id === id) await muatPesanan(id);
        } catch (e) {
            toast(e.message, true);
        }
    }

    async function batalkanPesanan() {
        if (!mode || !confirm('Batalkan pesanan #' + mode.antrian + ' (' + mode.nama + ')? Tindakan ini tidak bisa diurungkan.')) return;

        try {
            const r = await api('batalkan', { pemesanan_id: mode.id, alasan: 'Dibatalkan kasir' }, true);
            toast(r.pesan);
            keluarMode(false);
        } catch (e) {
            toast(e.message, true);
        }
    }

    /* ------------------------------------------------------ BAYAR (fetch) */
    function setPayMode(m) {
        payMode = m;
        document.querySelectorAll('#modePembayaran [data-mode]').forEach((b) => {
            const aktif = b.dataset.mode === m;
            b.classList.toggle('bg-indigo-600', aktif);
            b.classList.toggle('text-white', aktif);
            b.classList.toggle('bg-slate-100', !aktif);
            b.classList.toggle('dark:bg-slate-800', !aktif);
            b.classList.toggle('text-slate-600', !aktif);
        });

        // Nanti / hutang: tukar poin tidak berlaku (pembayaran belum terjadi), jadi pilihannya dikembalikan ke 0.
        if (m !== 'sekarang') {
            tukarDiskonId = 0;
            jadwalkanDiskon();
        }

        terapkanMode();
    }

    /** Sembunyikan / tampilkan kotak metode menurut mode bayar; dipanggil juga oleh selectPayment(). */
    function terapkanMode() {
        const nanti = payMode === 'nanti' && !mode;
        const hutang = payMode === 'hutang';
        const tanpaMetode = nanti || hutang;
        const sel = document.querySelector('.payment-method[data-id="' + selectedPaymentId + '"]');
        const tunai = sel && sel.dataset.type === 'tunai';

        $('methodSection').classList.toggle('hidden', tanpaMetode);
        $('cashBox').classList.toggle('hidden', tanpaMetode || !tunai);
        if (tanpaMetode) $('qrisBox').classList.add('hidden');

        // Pesanan pelanggan yang sudah ada: pilihannya hanya Bayar Sekarang / Berhutang (Bayar Nanti sudah terjadi).
        const tombolNanti = document.querySelector('#modePembayaran [data-mode="nanti"]');
        if (tombolNanti) tombolNanti.classList.toggle('hidden', !!mode);
        $('modePembayaran').classList.toggle('grid-cols-3', !mode);
        $('modePembayaran').classList.toggle('grid-cols-2', !!mode);

        const kotakHutang = $('hutangBox');
        if (kotakHutang) {
            kotakHutang.classList.toggle('hidden', !hutang);

            if (hutang) isiFormHutang();
        }

        $('submitPayment').textContent = hutang ? 'Catat Sebagai Piutang' : (nanti ? 'Simpan Pesanan (Bayar Nanti)' : (mode ? 'Terima Pembayaran' : 'Konfirmasi Pembayaran'));
        $('paymentSubtitle').textContent = hutang
            ? 'Pesanan dikerjakan, pembayarannya dicatat sebagai piutang'
            : (nanti
                ? 'Pesanan masuk ke dapur, dibayar saat selesai'
                : (mode ? 'Pesanan pelanggan #' + mode.antrian : 'Pesanan akan masuk sebagai menunggu'));

        perbaruiTukar();
    }

    /* ------------------------------------------------------ TUKAR POIN MEMBER (07-12-2026) */
    /**
     * Kotak "Tukar poin member" di modal bayar dan total modal. Hanya untuk Bayar Sekarang, dan hanya bila pelanggan
     * member punya promo tukar poin yang berlaku. Isinya dari pratinjau server (tukarInfo, kasir.php).
     */
    function perbaruiTukar() {
        const kotak = $('tukarBox');
        if (!kotak) return;

        const tampil = !!tukarInfo && tukarInfo.member && payMode === 'sekarang' && tukarInfo.tukar.length > 0 && cart.length > 0;
        kotak.classList.toggle('hidden', !tampil);

        if (tampil) {
            const pilih = $('tukarPilih');
            pilih.innerHTML = '<option value="0">Tidak menukar poin</option>' + tukarInfo.tukar.map((o) =>
                '<option value="' + o.id + '"' + (o.cukup ? '' : ' disabled') + '>' + h(o.nama) + ' · ' + o.poin_tukar + ' poin' +
                (o.cukup ? '' : ' (poin kurang)') + '</option>'
            ).join('');
            pilih.value = String(tukarDiskonId || 0);

            const dipakai = tukarInfo.tukar.find((o) => o.id === tukarInfo.tukar_id);
            $('tukarKeterangan').textContent = dipakai
                ? 'Dipakai: ' + dipakai.nama + ' (' + dipakai.poin_tukar + ' poin, dipotong saat dibayar). Poin member: ' + tukarInfo.poin + '.'
                : 'Poin member: ' + tukarInfo.poin + '.';
        }

        // Total modal ikut potongan tukar yang berlaku (sama dengan yang dihitung server saat pembayaran).
        $('paymentTotal').textContent = rupiah(cartTotal());
    }

    /** Isi awal formulir Berhutang dari nama / telepon di keranjang atau pesanan yang dimuat (hanya bila masih kosong). */
    function isiFormHutang() {
        const nama = $('namaPelanggan').value.trim();
        const telp = $('nomorTelepon').value.trim();

        if (!$('hutangNama').value.trim() && nama && nama !== 'Pelanggan Umum') $('hutangNama').value = nama;
        if (!$('hutangTelp').value.trim() && telp) $('hutangTelp').value = telp;

        if (!$('hutangTenggat').value) {
            const d = new Date();
            d.setDate(d.getDate() + 7);
            $('hutangTenggat').value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }
    }

    function siapkanBayar() {
        if (mode && payMode === 'nanti') payMode = 'sekarang';
        setPayMode(payMode);
    }

    /* ------------------------------------------------------- FEEDBACK PELANGGAN */
    const FB_LABEL = ['Pilih bintang', 'Buruk', 'Kurang', 'Cukup', 'Bagus', 'Sangat bagus'];
    let fbRef = null;      // pesanan yang dinilai: {invoice} (sudah dibayar) atau {pemesanan_id} (bayar nanti)
    let fbBintang = 0;
    let fbSibuk = false;

    function fbGambar() {
        document.querySelectorAll('#fbBintang [data-bintang]').forEach((b) => {
            const n = Number(b.dataset.bintang);
            const isi = n <= fbBintang;
            b.classList.toggle('text-amber-400', isi);
            b.classList.toggle('text-slate-300', !isi);
            b.classList.toggle('dark:text-slate-600', !isi);
            b.setAttribute('aria-checked', n === fbBintang ? 'true' : 'false');
        });

        $('fbLabel').textContent = FB_LABEL[fbBintang] || FB_LABEL[0];
        $('fbLabel').classList.toggle('text-amber-500', fbBintang > 0);
        $('fbLabel').classList.toggle('text-slate-400', fbBintang === 0);
        $('fbKirim').disabled = fbSibuk || fbBintang < 1;
        $('fbLewati').disabled = fbSibuk;
    }

    /** Siapkan formulir untuk pesanan yang baru dibayar / disimpan; tanpa rujukan pesanan, blok disembunyikan. */
    function fbMulai(ref) {
        fbRef = ref || null;
        fbBintang = 0;
        fbSibuk = false;
        $('fbKomentar').value = '';
        $('fbHitung').textContent = '0/1000';
        $('fbForm').classList.remove('hidden');
        $('fbTerima').classList.add('hidden');
        $('fbKirim').textContent = 'Kirim Penilaian';
        $('fbTerimaJudul').textContent = 'Penilaian tersimpan';
        $('fbKasir').classList.toggle('hidden', !fbRef);
        fbGambar();
    }

    async function fbKirim() {
        if (!fbRef || fbSibuk || fbBintang < 1) return;

        fbSibuk = true;
        $('fbKirim').textContent = 'Mengirim...';
        fbGambar();

        try {
            const data = { bintang: fbBintang, komentar: $('fbKomentar').value };

            if (fbRef.invoice) {
                data.invoice = fbRef.invoice;
            } else {
                data.pemesanan_id = fbRef.pemesanan_id;
            }

            await api('feedback', data, true);

            $('fbTerimaBintang').textContent = fbBintang + ' dari 5 bintang. Terima kasih sudah dicatat!';
            $('fbForm').classList.add('hidden');
            $('fbTerima').classList.remove('hidden');
            toast('Penilaian pelanggan tersimpan.');
            denyut(true); // pesanan ini keluar dari daftar "Panggil & Rating"
        } catch (err) {
            toast(err.message, true);
            $('fbKirim').textContent = 'Kirim Penilaian';
        } finally {
            fbSibuk = false;
            fbGambar();
        }
    }

    /** "Tidak ada rating": tutup rating pesanan ini (pelanggan tak mau / tak bisa menilai). Dicatat di riwayat pesanan. */
    async function fbLewati() {
        if (!fbRef || fbSibuk) return;

        fbSibuk = true;
        fbGambar();

        try {
            await api('rating_lewati', fbRef.invoice ? { invoice: fbRef.invoice } : { pemesanan_id: fbRef.pemesanan_id }, true);

            $('fbTerimaJudul').textContent = 'Ditutup tanpa rating';
            $('fbTerimaBintang').textContent = 'Pesanan ini tidak akan muncul lagi di daftar menunggu rating.';
            $('fbForm').classList.add('hidden');
            $('fbTerima').classList.remove('hidden');
            denyut(true);
        } catch (err) {
            toast(err.message, true);
        } finally {
            fbSibuk = false;
            fbGambar();
        }
    }

    /* ------------------------------------------- DAFTAR "PANGGIL & RATING" */
    function terapkanRating(r) {
        if (!r) return;

        rating = { daftar: r.daftar || [], siap: Number(r.siap || 0) };

        const badge = $('badgeRating');

        if (badge) {
            badge.textContent = rating.siap > 99 ? '99+' : String(rating.siap);
            badge.classList.toggle('hidden', rating.siap === 0);
        }

        const m = $('modalRating');
        if (m && !m.classList.contains('hidden')) renderRating();
    }

    function renderRating() {
        const el = $('daftarRating');
        if (!el) return;

        $('ratingKosong').classList.toggle('hidden', rating.daftar.length !== 0);

        el.innerHTML = rating.daftar.map((o) => {
            const st = LABEL_STATUS[o.status] || LABEL_STATUS.menunggu;
            const aksi = o.siap
                ? '<button type="button" data-rate-beri="' + o.id + '" class="h-10 flex-1 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-black"><i class="fa-solid fa-star mr-1.5"></i>Panggil &amp; Beri Rating</button>'
                : '<div class="flex-1 text-[11px] text-slate-400 flex items-center"><i class="fa-regular fa-clock mr-1.5"></i>Menunggu dapur menyelesaikan</div>';

            return '<div class="rounded-2xl border ' + (o.siap ? 'border-amber-300 dark:border-amber-700 bg-amber-50/40 dark:bg-amber-950/10' : 'border-slate-200 dark:border-slate-700') + ' p-3">' +
                '<div class="flex items-start justify-between gap-2">' +
                    '<div class="min-w-0"><div class="text-xs font-black text-slate-900 dark:text-white truncate">#' + o.antrian + ' · ' + h(o.nama) + '</div>' +
                    '<div class="text-[10px] text-slate-400 mt-0.5 truncate">' + h(o.invoice) + ' · ' + rupiah(o.total) + ' · ' + h(String(o.tanggal).slice(11, 16)) + '</div></div>' +
                    '<span class="px-2 py-1 rounded-lg text-[10px] font-bold border shrink-0 ' + st[1] + '">' + st[0] + '</span>' +
                '</div>' +
                '<div class="flex items-center gap-2 mt-3">' + aksi +
                    '<button type="button" data-rate-lewati="' + o.id + '" class="h-10 px-3 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800 text-[11px] font-bold shrink-0">Tidak ada rating</button>' +
                '</div></div>';
        }).join('');
    }

    async function bukaRating() {
        showModal('modalRating', 'modalRatingBox');
        renderRating();

        try {
            terapkanRating(await api('rating_daftar'));
        } catch (e) {
            toast(e.message, true);
        }
    }

    function tutupRating() {
        const m = $('modalRating');
        if (m && !m.classList.contains('hidden')) hideModal('modalRating', 'modalRatingBox');
    }

    async function klikRating(e) {
        const beri = e.target.closest('[data-rate-beri]');

        if (beri) {
            const o = rating.daftar.find((x) => x.id === Number(beri.dataset.rateBeri));

            if (o) {
                tutupRating();
                tampilBerhasil('Rating Pelanggan', '#' + o.antrian + ' · ' + o.nama, o.antrian, null, { pemesanan_id: o.id }, { hanyaRating: true });
            }

            return;
        }

        const lewat = e.target.closest('[data-rate-lewati]');

        if (lewat) {
            const o = rating.daftar.find((x) => x.id === Number(lewat.dataset.rateLewati));

            if (!o || !confirm('Tutup tanpa rating untuk #' + o.antrian + ' (' + o.nama + ')? Pesanan ini hilang dari daftar.')) return;

            try {
                await api('rating_lewati', { pemesanan_id: o.id }, true);
                toast('Ditutup tanpa rating.');
                denyut(true);
            } catch (err) {
                toast(err.message, true);
            }
        }
    }

    /** opsi: {hanyaRating: true} = jendela dipakai untuk memberi rating (bukan sukses bayar); {hint: teks} = petunjuk rating. */
    /**
     * QR struk digital (07-12-2026). Hanya untuk pesanan sumber 'kasir' yang sudah dibayar: QR menuju halaman-publik/struk.php
     * dengan kode pelacakan pesanan. Pesanan QR Order tidak menampilkan QR di sini (pelanggannya sudah punya halaman status).
     */
    function tampilQrStruk(struk) {
        const blok = $('successQr');
        const wadah = $('successQrWadah');
        wadah.replaceChildren();
        blok.classList.add('hidden');

        if (!struk || struk.sumber !== 'kasir' || !struk.kode_lacak || !window.RinfisQR || !CFG.strukPublik) return;

        const tautan = location.origin + CFG.strukPublik + '?kode=' + encodeURIComponent(struk.kode_lacak);
        const kanvas = window.RinfisQR.kanvas(tautan, 200);
        kanvas.style.width = '100%';
        kanvas.style.height = 'auto';
        kanvas.style.imageRendering = 'pixelated';
        kanvas.setAttribute('role', 'img');
        kanvas.setAttribute('aria-label', 'QR struk digital');
        wadah.appendChild(kanvas);
        $('successQrTautan').href = tautan;
        blok.classList.remove('hidden');
    }

    function tampilBerhasil(judul, sub, antrian, struk, ref, opsi) {
        opsi = opsi || {};
        $('successTitle').textContent = judul;
        $('successInvoice').textContent = sub;
        $('successQueue').textContent = 'Antrean #' + antrian;
        $('successIcon').className = 'fa-solid text-2xl ' + (opsi.hanyaRating ? 'fa-star' : 'fa-check');
        $('successHint').textContent = opsi.hint || '';
        $('successHint').classList.toggle('hidden', !opsi.hint);
        lastTransaction = struk || null;
        $('btnCetakStruk').classList.toggle('hidden', !struk);
        tampilQrStruk(struk);
        fbMulai(ref);

        const m = $('modalSuccess');
        m.classList.remove('hidden');
        requestAnimationFrame(() => m.classList.remove('opacity-0', 'pointer-events-none'));
    }

    async function kirimBayar(e) {
        e.preventDefault();
        if (!cart.length) return;

        const tombol = $('submitPayment');
        const teksAwal = tombol.textContent;
        const nama = $('namaPelanggan').value.trim() || 'Pelanggan Umum';
        const telp = $('nomorTelepon').value.trim();
        const sel = document.querySelector('.payment-method[data-id="' + selectedPaymentId + '"]');
        const tunai = sel && sel.dataset.type === 'tunai';
        const total = cartTotal();
        const bayar = tunai ? Number($('jumlahBayar').value || 0) : total;
        const nanti = payMode === 'nanti' && !mode;
        const hutang = payMode === 'hutang';

        if (!nanti && !hutang && tunai && bayar < total) {
            toast('Uang yang diterima masih kurang.', true);
            return;
        }

        if (hutang) {
            if (!$('hutangNama').value.trim()) { toast('Nama pelanggan wajib diisi untuk pesanan yang berhutang.', true); $('hutangNama').focus(); return; }
            if (!/^[0-9+\-\s()]{5,20}$/.test($('hutangTelp').value.trim())) { toast('Nomor telepon pelanggan wajib diisi (angka, 5 sampai 20 karakter).', true); $('hutangTelp').focus(); return; }
        }

        tombol.disabled = true;
        tombol.textContent = 'Memproses...';

        try {
            const items = JSON.stringify(cart);
            let r;

            if (hutang) {
                // Berhutang: pesanan baru (keranjang) atau pesanan pelanggan yang dimuat. Nama + telepon dari formulir.
                const dataHutang = {
                    pemesanan_id: mode ? mode.id : 0,
                    nama_pelanggan: $('hutangNama').value.trim(),
                    nomor_telepon: $('hutangTelp').value.trim(),
                    tenggat: $('hutangTenggat').value,
                    keterangan: $('hutangKet').value.trim()
                };
                if (!mode || !mode.terkunci) dataHutang.items = items;

                r = await api('berhutang', dataHutang, true);
                tampilBerhasil('Dicatat Berhutang', 'Piutang ' + r.hasil.nama + ' · tenggat ' + r.hasil.tenggat, r.hasil.nomor_antrian, null, null,
                    { hint: 'Pesanan dikerjakan seperti biasa. Terima pembayarannya nanti di halaman Tagihan (piutang).' });
                $('hutangNama').value = '';
                $('hutangTelp').value = '';
                $('hutangKet').value = '';
                $('hutangTenggat').value = '';
            } else if (mode) {
                const dataBayar = { pemesanan_id: mode.id, akun_pembayaran_id: selectedPaymentId, jumlah_bayar: bayar };
                if (!mode.terkunci) dataBayar.items = items;
                // Tukar poin yang tampil di layar. Belum ada pilihan (null) = server memakai yang tersimpan di pesanan.
                if (tukarDiskonId !== null) dataBayar.tukar_diskon_id = tukarDiskonId;
                r = await api('bayar_pesanan', dataBayar, true);
                // Rating di Kasir hanya untuk pesanan kasir yang SUDAH SELESAI saat dibayar (bayar nanti, dibayar setelah selesai).
                // Pesanan QR Order dinilai pelanggan sendiri; pesanan yang belum selesai muncul di daftar "Panggil & Rating".
                const siapNilai = mode.sumber === 'kasir' && r.struk.status === 'selesai';
                const hint = mode.sumber === 'qr_order'
                    ? 'Pesanan QR Order dinilai pelanggan sendiri di halaman pesan setelah pesanannya selesai.'
                    : (siapNilai ? '' : 'Rating bisa dicatat setelah pesanan selesai: buka tombol "Panggil & Rating".');
                tampilBerhasil('Pembayaran Berhasil', r.struk.invoice, r.struk.antrian, r.struk, siapNilai ? { invoice: r.struk.invoice } : null, { hint: hint });
            } else if (nanti) {
                r = await api('bayar_nanti', { nama_pelanggan: nama, nomor_telepon: telp, items: items }, true);
                tampilBerhasil('Pesanan Disimpan', 'Dibayar nanti, saat pesanan selesai', r.hasil.nomor_antrian, null, null, { hint: 'Rating pelanggan bisa dicatat setelah pesanan selesai dan dibayar.' });
            } else {
                r = await api('bayar', { nama_pelanggan: nama, nomor_telepon: telp, akun_pembayaran_id: selectedPaymentId, jumlah_bayar: bayar, items: items, tukar_diskon_id: tukarDiskonId }, true);
                tampilBerhasil('Pembayaran Berhasil', r.struk.invoice, r.struk.antrian, r.struk, null, { hint: 'Rating bisa dicatat setelah pesanan selesai: panggil pelanggan lewat tombol "Panggil & Rating".' });
            }

            closePayment();
            tukarDiskonId = 0;

            if (mode) {
                keluarMode(false);
            } else {
                cart = [];
                $('namaPelanggan').value = 'Pelanggan Umum';
                $('nomorTelepon').value = '';
                cekTerakhir = null;
                kosongkanStatusPelanggan();
                renderCart();
                if (window.innerWidth < 1024 && cartOpen) toggleCart();
            }

            denyut(true);
        } catch (err) {
            toast(err.message, true);
            denyut(true); // stok mungkin berubah: segarkan agar kasir melihat angka terbaru
        } finally {
            tombol.disabled = false;
            tombol.textContent = teksAwal;
        }
    }

    /* ------------------------------------- PELANGGAN: STATUS NOMOR TELEPON (10-12-2026) */
    let cekTimer = null;
    let cekTerakhir = null;

    function kosongkanStatusPelanggan() {
        const box = $('statusPelanggan');
        if (box) { box.classList.add('hidden'); box.innerHTML = ''; }
        const tombol = $('btnDaftarMember');
        if (tombol) tombol.classList.add('hidden');
    }

    /** Status nomor: member (poin & kode), pelanggan umum, atau belum terdaftar. Hanya untuk keranjang baru (bukan pesanan yang dimuat). */
    function tampilStatusPelanggan(p) {
        if (!p || mode) { kosongkanStatusPelanggan(); return; }

        const namaIsian = $('namaPelanggan').value.trim();
        let html;

        if (p.ada && p.jenis === 'member') {
            html = '<div class="font-black text-emerald-700 dark:text-emerald-300">Member: ' + h(p.nama) + '</div>' +
                '<div class="text-slate-500 dark:text-slate-400">Kode ' + h(p.kode_member) + ' · Poin ' + Number(p.poin || 0) + '</div>';
        } else if (p.ada) {
            html = '<div class="font-black text-slate-800 dark:text-slate-100">Pelanggan umum: ' + h(p.nama) + '</div>';
        } else {
            html = '<div class="font-black text-slate-800 dark:text-slate-100">Pelanggan baru (belum terdaftar)</div>';
        }

        // Nomor ini sudah tercatat atas nama lain: nama tersimpan yang dipakai (K2), kasir diberi tahu.
        if (p.ada && namaIsian && namaIsian !== 'Pelanggan Umum' && namaIsian !== p.nama) {
            html += '<div class="mt-1 font-bold text-amber-700 dark:text-amber-300">Nomor ini sudah terdaftar atas nama ' + h(p.nama) + '.</div>';
        }

        // Nama masih nilai bawaan: isi dengan nama yang tersimpan.
        if (p.ada && (!namaIsian || namaIsian === 'Pelanggan Umum')) {
            $('namaPelanggan').value = p.nama;
        }

        const box = $('statusPelanggan');
        box.innerHTML = html;
        box.classList.remove('hidden');
        $('btnDaftarMember').classList.toggle('hidden', p.jenis === 'member');
    }

    async function cekPelanggan() {
        const telp = $('nomorTelepon').value.trim();

        if (telp === cekTerakhir) return;
        cekTerakhir = telp;

        if (!telp || mode) { kosongkanStatusPelanggan(); jadwalkanDiskon(); return; }

        try {
            const r = await api('cek_pelanggan', { nomor_telepon: telp }, false);

            // Isian sudah berubah selama menunggu jawaban: jawaban lama dibuang.
            if (telp !== $('nomorTelepon').value.trim()) return;

            tampilStatusPelanggan(r.pelanggan);
            // Status member ikut menentukan potongan (promo khusus member, tukar poin): hitung ulang pratinjau.
            jadwalkanDiskon();
        } catch (err) {
            // Nomor belum lengkap atau tidak valid: status disembunyikan saja.
            kosongkanStatusPelanggan();
            jadwalkanDiskon();
        }
    }

    function jadwalCekPelanggan() {
        clearTimeout(cekTimer);
        cekTimer = setTimeout(cekPelanggan, 400);
    }

    async function daftarMember() {
        const telp = $('nomorTelepon').value.trim();
        const tombol = $('btnDaftarMember');

        if (!telp) { toast('Isi nomor telepon dulu untuk mendaftarkan member.', true); $('nomorTelepon').focus(); return; }

        tombol.disabled = true;

        try {
            const r = await api('daftar_member', { nama_pelanggan: $('namaPelanggan').value.trim() || 'Pelanggan Umum', nomor_telepon: telp }, true);
            toast(r.pesan);
            cekTerakhir = null;
            await cekPelanggan();
        } catch (err) {
            toast(err.message, true);
        } finally {
            tombol.disabled = false;
        }
    }

    /* ----------------------------------------------------- POLLING RINGAN */
    async function denyut(paksa) {
        if (sedangBertanya || (document.hidden && !paksa)) return;
        sedangBertanya = true;

        try {
            const r = await api('denyut', { tanda: paksa ? '' : tanda });
            tanda = r.tanda;

            if (r.berubah) {
                if (!mode) terapkanStok(r.stok);
                terapkanHitungan(r.hitungan);
                daftar = r.pesanan;

                const m = $('modalPesanan');
                if (m && !m.classList.contains('hidden')) renderDaftar();

                terapkanRating(r.rating);
            }
        } catch (e) {
            /* jaringan putus sebentar: coba lagi pada putaran berikutnya */
        } finally {
            sedangBertanya = false;
        }
    }

    /* ------------------------------------------------------------ PASANG */
    // Dipanggil renderCart() (kasir.php) tiap keranjang digambar ulang: kunci tombol sesuai status pesanan yang dimuat.
    //   selesai  : semua tombol keranjang terkunci
    //   diproses : baris pesanan lama tidak bisa dikurangi / dihapus / diubah catatannya; baris tambahan bebas
    window.kasirSetelahRender = function () {
        if (!mode) return;

        const kunci = (b) => { b.disabled = true; b.classList.add('opacity-40', 'cursor-not-allowed'); };

        if (mode.terkunci) {
            document.querySelectorAll('#cartItems button').forEach(kunci);
            return;
        }

        if (!mode.hanyaTambah) return;

        document.querySelectorAll('#cartItems .kasir-cart-item').forEach((row, idx) => {
            const it = cart[idx];
            const min = it ? (mode.awal[Number(it.produk_id)] || 0) : 0;

            if (!min) return; // produk tambahan: bebas

            row.querySelectorAll('button[onclick^="removeItem("], button[onclick^="openNote("]').forEach(kunci);

            if (Number(it.jumlah) <= min) {
                row.querySelectorAll('button[onclick$=",-1)"]').forEach(kunci);
            }
        });
    };

    // Dipanggil kasir.php setiap pratinjau diskon selesai (kotak tukar poin ikut diperbarui).
    window.KasirTukar = { perbarui: perbaruiTukar };

    window.KasirPesanan = {
        mode: () => mode,
        bolehTambah: () => !!mode && !mode.terkunci,
        batasMin: (produkId) => (mode && mode.hanyaTambah) ? (mode.awal[Number(produkId)] || 0) : 0,
        siapkanBayar: siapkanBayar,
        terapkanMode: terapkanMode,
        tutupDaftar: tutupDaftar
    };

    document.addEventListener('DOMContentLoaded', function () {
        $('paymentForm').addEventListener('submit', kirimBayar);
        $('nomorTelepon').addEventListener('input', jadwalCekPelanggan);
        $('nomorTelepon').addEventListener('change', cekPelanggan);
        $('namaPelanggan').addEventListener('change', () => { cekTerakhir = null; cekPelanggan(); });
        $('tukarPilih').addEventListener('change', () => {
            tukarDiskonId = Number($('tukarPilih').value) || 0;
            jadwalkanDiskon();
        });
        $('btnDaftarMember').addEventListener('click', daftarMember);
        $('btnPesananPelanggan').addEventListener('click', bukaDaftar);
        $('daftarPesananPelanggan').addEventListener('click', (e) => {
            const k = e.target.closest('.pesanan-kartu');
            if (k) muatPesanan(Number(k.dataset.id));
        });
        $('modalPesanan').addEventListener('click', (e) => { if (e.target === $('modalPesanan')) tutupDaftar(); });
        $('tutupPesanan').addEventListener('click', tutupDaftar);
        document.querySelectorAll('#modePembayaran [data-mode]').forEach((b) => b.addEventListener('click', () => setPayMode(b.dataset.mode)));

        document.querySelectorAll('#fbBintang [data-bintang]').forEach((b) => b.addEventListener('click', () => {
            if (fbSibuk) return;
            fbBintang = Number(b.dataset.bintang);
            fbGambar();
        }));
        $('fbKomentar').addEventListener('input', () => { $('fbHitung').textContent = $('fbKomentar').value.length + '/1000'; });
        $('fbKirim').addEventListener('click', fbKirim);
        $('fbLewati').addEventListener('click', fbLewati);

        $('btnRating').addEventListener('click', bukaRating);
        $('tutupRating').addEventListener('click', tutupRating);
        $('modalRating').addEventListener('click', (e) => { if (e.target === $('modalRating')) tutupRating(); });
        $('daftarRating').addEventListener('click', klikRating);

        terapkanHitungan(CFG.hitungan);
        denyut(true);
        setInterval(denyut, CFG.interval || 5000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) denyut(true); });
    });
})();
