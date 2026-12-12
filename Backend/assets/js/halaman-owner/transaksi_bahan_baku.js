/*
| assets/js/halaman-owner/transaksi_bahan_baku.js
|
| Halaman Produk & Inventaris > Transaksi Bahan Baku (10-12-2026). Daftar, filter periode, dan pencarian dikerjakan SERVER
| (process/produk-inventaris/transaksi_bahan_baku_process.php). Form nota dinamis: baris ditambah / dihapus, total dihitung
| di sini untuk tampilan, dan server MENGHITUNG ULANG total serta memvalidasi semua isian.
|
|   window.TBB_CFG { tokoId, csrf, endpoint, halamanBahan, halamanAkun, bisaKelola }
|
| Nota tidak bisa diubah atau dihapus. Tombol "Masukkan ke stok" hanya muncul untuk nota yang masih belum_masuk.
*/
(function () {
    'use strict';

    const CFG = window.TBB_CFG || {};
    const $ = (id) => document.getElementById(id);
    const h = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const angka = (n) => Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    const rp = (n) => 'Rp ' + angka(n);

    const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const LABEL_JENIS_AKUN = { tunai: 'Tunai', bank: 'Bank', ewallet: 'E-Wallet', 'e-wallet': 'E-Wallet' };
    const POLA_ANGKA = /^\d{1,13}(\.\d{1,2})?$/;
    const MAKS_BARIS = 100;

    const F = { q: '', periode: '', halaman: 1 };
    let permintaan = 0;
    let kirimSibuk = false; // hanya untuk aksi tulis (simpan / masuk stok), agar pemuatan daftar tidak menghalangi
    let bisaKelola = CFG.bisaKelola === true;
    let daftarAkun = [];
    let daftarBahan = [];
    let hariIni = '';
    let detailId = 0;

    /* ----------------------------------------------------------------- API */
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
        const el = $('tbbToast');
        $('tbbToastPesan').textContent = pesan;
        $('tbbToastIkon').className = 'fa-solid ' + (galat ? 'fa-circle-exclamation text-rose-400' : 'fa-circle-check text-emerald-400');
        el.classList.remove('-translate-y-[200%]');
        clearTimeout(el._t);
        el._t = setTimeout(() => el.classList.add('-translate-y-[200%]'), 4000);
    }

    function galatHalaman(pesan) {
        const g = $('tbbGalat');
        g.textContent = pesan || '';
        g.classList.toggle('hidden', !pesan);
    }

    function galatForm(pesan) {
        const g = $('tbbFormGalat');
        g.textContent = pesan || '';
        g.classList.toggle('hidden', !pesan);
    }

    /* -------------------------------------------------------------- FORMAT */
    // "2026-12-07" -> "7 Des 2026" (dibaca sebagai teks, tanpa konversi zona waktu)
    function tanggal(t) {
        const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(t || ''));

        return m ? parseInt(m[3], 10) + ' ' + BULAN[parseInt(m[2], 10) - 1] + ' ' + m[1] : '-';
    }

    // "2026-12-07 11:04:00" -> "7 Des 2026, 11:04"
    function waktu(t) {
        const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(t || ''));

        return m ? parseInt(m[3], 10) + ' ' + BULAN[parseInt(m[2], 10) - 1] + ' ' + m[1] + ', ' + m[4] + ':' + m[5] : '-';
    }

    function badgeStatus(s) {
        return s === 'sudah_masuk'
            ? '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 font-bold text-[10px] whitespace-nowrap"><i class="fa-solid fa-circle-check"></i> Sudah masuk</span>'
            : '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 font-bold text-[10px] whitespace-nowrap"><i class="fa-solid fa-hourglass-half"></i> Belum masuk</span>';
    }

    /* -------------------------------------------------------------- RENDER */
    function renderTabel(r) {
        const tbody = $('tbbTabel');

        if (r.baris.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="py-6 text-center text-slate-400">Belum ada transaksi bahan baku yang cocok.</td></tr>';

            return;
        }

        tbody.innerHTML = r.baris.map((b) => `
            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition">
                <td class="py-3.5 px-4 whitespace-nowrap">
                    <span class="font-mono font-semibold text-slate-900 dark:text-white block">${h(b.nomor_nota)}</span>
                    <span class="text-[10px] text-slate-400">${h(tanggal(b.tanggal))}</span>
                </td>
                <td class="py-3.5 px-4 text-slate-600 dark:text-slate-400">${b.pihak !== '' ? h(b.pihak) : '<span class="text-slate-300 dark:text-slate-600">-</span>'}</td>
                <td class="py-3.5 px-4 whitespace-nowrap text-slate-700 dark:text-slate-300">${b.akun !== '' ? h(b.akun) : '<span class="text-slate-300 dark:text-slate-600">-</span>'}</td>
                <td class="py-3.5 px-4 text-center">${h(b.jumlah_baris)}</td>
                <td class="py-3.5 px-4 text-right whitespace-nowrap font-extrabold text-slate-900 dark:text-white">${rp(b.total)}</td>
                <td class="py-3.5 px-4">${badgeStatus(b.status_stok)}</td>
                <td class="py-3.5 px-4 text-right">
                    <button type="button" data-detail="${h(b.id)}" class="h-8 px-3 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300 text-[11px] font-bold hover:bg-indigo-100 dark:hover:bg-indigo-950/70 transition whitespace-nowrap">
                        <i class="fa-solid fa-eye mr-1"></i>Detail
                    </button>
                </td>
            </tr>`).join('');
    }

    function renderHalaman(r) {
        const dari = r.total === 0 ? 0 : (r.halaman - 1) * r.per_halaman + 1;
        const sampai = Math.min(r.total, r.halaman * r.per_halaman);

        $('tbbHalaman').classList.toggle('hidden', r.total === 0);
        $('tbbInfoHalaman').textContent = 'Menampilkan ' + dari + '-' + sampai + ' dari ' + r.total + ' nota';
        $('tbbNomorHalaman').textContent = r.halaman + ' / ' + r.total_halaman;
        $('tbbSebelum').disabled = r.halaman <= 1;
        $('tbbSesudah').disabled = r.halaman >= r.total_halaman;
    }

    function renderTombol() {
        const t = $('tbbTambah');
        const tanpaAkun = daftarAkun.length === 0;
        const tanpaBahan = daftarBahan.length === 0;

        t.classList.toggle('hidden', !bisaKelola);
        t.disabled = tanpaAkun || tanpaBahan;
        t.title = tanpaAkun
            ? 'Belum ada akun pembayaran. Tambahkan dulu di Akun Pembayaran.'
            : (tanpaBahan ? 'Belum ada bahan baku aktif. Tambahkan dulu di Bahan Baku.' : '');
    }

    async function muat() {
        const nomor = ++permintaan; // hanya jawaban permintaan terakhir yang dipakai

        try {
            const r = await api('daftar', F);
            if (nomor !== permintaan) return;

            // Halaman melewati batas (data berkurang): mundur ke halaman terakhir.
            if (r.halaman > r.total_halaman) {
                F.halaman = r.total_halaman;

                return muat();
            }

            galatHalaman('');

            bisaKelola = !!r.bisa_kelola;
            daftarAkun = r.akun || [];
            daftarBahan = r.bahan || [];
            hariIni = r.hari_ini || '';

            renderTabel(r);
            renderHalaman(r);
            renderTombol();
        } catch (e) {
            if (nomor !== permintaan) return;

            $('tbbTabel').innerHTML = '';
            galatHalaman(e.message);
        }
    }

    /* --------------------------------------------------------------- MODAL */
    function bukaModal(id) {
        const m = $(id);
        m.classList.remove('hidden');
        requestAnimationFrame(() => {
            m.classList.remove('opacity-0', 'pointer-events-none');
            $(id + 'Box').classList.remove('scale-95');
        });
        document.body.classList.add('overflow-hidden');
    }

    function tutupModal(id) {
        const m = $(id);
        m.classList.add('opacity-0', 'pointer-events-none');
        $(id + 'Box').classList.add('scale-95');
        setTimeout(() => { if (m.classList.contains('opacity-0')) m.classList.add('hidden'); }, 250);
        document.body.classList.remove('overflow-hidden');
    }

    function modalTerbuka(id) {
        return !$(id).classList.contains('hidden');
    }

    /* ---------------------------------------------------------- FORM NOTA */
    function isiAkun() {
        $('tbbAkun').innerHTML = daftarAkun.map((a) =>
            '<option value="' + h(a.id) + '" data-saldo="' + h(a.saldo) + '">' + h(a.nama) + ' (' + h(LABEL_JENIS_AKUN[a.jenis] || a.jenis) + ')</option>'
        ).join('');
    }

    function akunTerpilih() {
        const el = $('tbbAkun');
        const opsi = el.options[el.selectedIndex];

        return opsi ? { id: Number(opsi.value), saldo: Number(opsi.dataset.saldo || 0) } : null;
    }

    function bacaAngka(el) {
        return String(el.value || '').trim();
    }

    function tambahBaris() {
        const baris = document.createElement('div');
        baris.className = 'grid grid-cols-12 gap-2 items-end p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700';

        baris.innerHTML = `
            <div class="col-span-12 sm:col-span-5">
                <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Bahan baku</label>
                <select data-f="bahan" class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg px-2.5 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">Pilih bahan...</option>
                    ${daftarBahan.map((b) => '<option value="' + h(b.id) + '" data-satuan="' + h(b.satuan) + '">' + h(b.nama) + '</option>').join('')}
                </select>
            </div>
            <div class="col-span-6 sm:col-span-2">
                <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Jumlah <span data-f="satuan" class="font-normal text-slate-400"></span></label>
                <input data-f="jumlah" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0" class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg px-2.5 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="col-span-6 sm:col-span-3">
                <label class="block text-[10px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Harga satuan (Rp)</label>
                <input data-f="harga" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0" data-rupiah="desimal" class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg px-2.5 py-2 text-xs text-slate-900 dark:text-white outline-none focus:ring-2 focus:ring-indigo-500">
            </div>
            <div class="col-span-7 sm:col-span-1 text-right text-[11px] font-bold text-slate-700 dark:text-slate-300 whitespace-nowrap" data-f="sub">Rp 0</div>
            <div class="col-span-5 sm:col-span-1 text-right">
                <button type="button" data-hapus-baris class="h-8 px-2.5 rounded-lg bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 text-[11px] font-bold hover:bg-rose-100 dark:hover:bg-rose-950/70 transition" aria-label="Hapus baris">
                    <i class="fa-solid fa-trash"></i>
                </button>
            </div>`;

        $('tbbBaris').appendChild(baris);

        // Format rupiah untuk harga (input dibuat JavaScript, jadi dipasang manual).
        if (window.Rupiah) window.Rupiah.pasang(baris.querySelector('[data-f="harga"]'));

        hitungTotal();
    }

    function nilaiBaris(baris) {
        const bahan = baris.querySelector('[data-f="bahan"]');
        const jumlah = bacaAngka(baris.querySelector('[data-f="jumlah"]'));
        const harga = bacaAngka(baris.querySelector('[data-f="harga"]'));

        return {
            bahan: bahan.value,
            satuan: bahan.options[bahan.selectedIndex] ? (bahan.options[bahan.selectedIndex].dataset.satuan || '') : '',
            jumlah: jumlah,
            harga: harga,
            sub: POLA_ANGKA.test(jumlah) && POLA_ANGKA.test(harga) ? Math.round(Number(jumlah) * Number(harga) * 100) / 100 : 0
        };
    }

    // Total untuk tampilan saja; server menghitung ulang dari baris yang dikirim.
    function hitungTotal() {
        const barisEl = Array.from($('tbbBaris').children);
        let total = 0;

        barisEl.forEach((el) => {
            const v = nilaiBaris(el);
            el.querySelector('[data-f="sub"]').textContent = rp(v.sub);
            el.querySelector('[data-f="satuan"]').textContent = v.satuan ? '(' + v.satuan + ')' : '';
            total += v.sub;
        });

        total = Math.round(total * 100) / 100;
        $('tbbTotal').textContent = rp(total);

        const akun = akunTerpilih();
        const hint = $('tbbAkunHint');

        if (akun && daftarAkun.length > 0) {
            const kurang = total > akun.saldo;
            hint.textContent = 'Saldo akun ' + rp(akun.saldo) + (kurang ? '. Saldo tidak cukup untuk total nota ini; pembelian akan ditolak.' : '.');
            hint.className = 'mt-1 text-[11px] ' + (kurang ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-400');
        }
    }

    function bukaForm() {
        if (!bisaKelola) return;

        $('tbbForm').reset();
        $('tbbTanggal').value = hariIni;
        isiAkun();
        $('tbbBaris').innerHTML = '';
        tambahBaris();
        hitungTotal();
        galatForm('');
        bukaModal('tbbModal');
    }

    // Periksa isian di klien. Pesan dibuat untuk pengguna; server tetap memeriksa ulang semuanya.
    function validasi() {
        const nomor = $('tbbNomor').value.trim();
        const tgl = $('tbbTanggal').value;
        const akun = akunTerpilih();
        const masukEl = document.querySelector('input[name="tbbMasuk"]:checked');
        const barisEl = Array.from($('tbbBaris').children);

        if (nomor === '') return { ok: false, pesan: 'Nomor nota wajib diisi.' };
        if (nomor.length > 100) return { ok: false, pesan: 'Nomor nota maksimal 100 karakter.' };
        if (!/^\d{4}-\d{2}-\d{2}$/.test(tgl)) return { ok: false, pesan: 'Tanggal nota wajib diisi.' };
        if (!akun || !akun.id) return { ok: false, pesan: 'Pilih akun pembayaran tempat uang keluar.' };
        if (!masukEl) return { ok: false, pesan: 'Pilih apakah bahan langsung masuk stok (Ya / Belum).' };
        if (barisEl.length === 0) return { ok: false, pesan: 'Tambahkan minimal satu baris bahan baku.' };
        if (barisEl.length > MAKS_BARIS) return { ok: false, pesan: 'Satu nota maksimal ' + MAKS_BARIS + ' baris.' };

        const items = [];

        for (let i = 0; i < barisEl.length; i++) {
            const no = i + 1;
            const v = nilaiBaris(barisEl[i]);

            if (!v.bahan) return { ok: false, pesan: 'Baris ke-' + no + ': pilih bahan baku.' };

            if (!POLA_ANGKA.test(v.jumlah) || Number(v.jumlah) <= 0) {
                return { ok: false, pesan: 'Baris ke-' + no + ': jumlah harus lebih dari 0 (maksimal 2 angka di belakang titik).' };
            }

            if (!POLA_ANGKA.test(v.harga)) {
                return { ok: false, pesan: 'Baris ke-' + no + ': isi harga satuan (0 bila barang bonus).' };
            }

            items.push({ bahan_baku_id: Number(v.bahan), jumlah: v.jumlah, harga_satuan: v.harga });
        }

        return {
            ok: true,
            nomor: nomor,
            pihak: $('tbbPihak').value.trim(),
            tanggal: tgl,
            catatan: $('tbbCatatan').value.trim(),
            akun: akun.id,
            masuk: masukEl.value,
            items: items
        };
    }

    async function kirimForm(e) {
        e.preventDefault();

        if (kirimSibuk) return;

        const v = validasi();

        if (!v.ok) {
            galatForm(v.pesan);

            return;
        }

        galatForm('');
        $('tbbSimpan').disabled = true;
        kirimSibuk = true;

        try {
            const r = await api('simpan', {
                nomor_nota: v.nomor,
                pihak: v.pihak,
                tanggal: v.tanggal,
                catatan: v.catatan,
                akun_id: v.akun,
                langsung_masuk: v.masuk,
                items: JSON.stringify(v.items)
            }, true);

            tutupModal('tbbModal');
            toast(r.pesan);
            await muat();
            await bukaDetail(r.id);
        } catch (err) {
            galatForm(err.message);
        } finally {
            $('tbbSimpan').disabled = false;
            kirimSibuk = false;
        }
    }

    /* ------------------------------------------------------------- DETAIL */
    async function bukaDetail(id) {
        detailId = Number(id);
        $('tbbDetailJudul').textContent = 'Detail Transaksi';
        $('tbbDetailIsi').innerHTML = '<p class="py-6 text-center text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat detail...</p>';
        $('tbbMasukStok').classList.add('hidden');
        bukaModal('tbbDetail');

        try {
            const r = await api('detail', { id: detailId }, false);
            renderDetail(r);
        } catch (e) {
            $('tbbDetailIsi').innerHTML = '<div class="p-3 rounded-xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-300">' + h(e.message) + '</div>';
        }
    }

    function renderDetail(r) {
        const n = r.nota;
        const sudah = n.status_stok === 'sudah_masuk';

        $('tbbDetailJudul').textContent = 'Nota ' + n.nomor_nota;

        const info = (label, isi) =>
            '<div><span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">' + label + '</span>' +
            '<span class="block mt-0.5 text-slate-800 dark:text-slate-200">' + isi + '</span></div>';

        const baris = r.baris.map((b, i) =>
            '<tr>' +
                '<td class="py-2.5 px-3 text-slate-400">' + (i + 1) + '</td>' +
                '<td class="py-2.5 px-3 font-medium text-slate-800 dark:text-slate-200">' + h(b.nama) +
                    (b.bahan_baku_id === null ? ' <span class="text-[10px] text-slate-400">(bahan sudah dihapus)</span>' : '') + '</td>' +
                '<td class="py-2.5 px-3 text-right whitespace-nowrap">' + angka(b.jumlah) + ' ' + h(b.satuan) + '</td>' +
                '<td class="py-2.5 px-3 text-right whitespace-nowrap">' + rp(b.harga_satuan) + '</td>' +
                '<td class="py-2.5 px-3 text-right whitespace-nowrap font-bold text-slate-900 dark:text-white">' + rp(b.subtotal) + '</td>' +
            '</tr>'
        ).join('');

        $('tbbDetailIsi').innerHTML =
            '<div class="grid grid-cols-2 gap-x-4 gap-y-3 p-4 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">' +
                info('Tanggal', h(tanggal(n.tanggal))) +
                info('Pemasok / Penjual', n.pihak !== '' ? h(n.pihak) : '-') +
                info('Dibayar dari', n.akun !== '' ? h(n.akun) : '-') +
                info('Total', '<span class="font-extrabold">' + rp(n.total) + '</span>') +
                info('Status stok', sudah
                    ? badgeStatus(n.status_stok) + '<span class="block text-[10px] text-slate-400 mt-1">' + h(waktu(n.masuk_stok_pada)) + '</span>'
                    : badgeStatus(n.status_stok)) +
                info('Catatan', n.catatan !== '' ? h(n.catatan) : '-') +
            '</div>' +
            '<div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">' +
                '<table class="w-full text-left text-xs min-w-[32rem]">' +
                    '<thead><tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-400 font-semibold uppercase tracking-wider text-[10px]">' +
                        '<th class="py-2.5 px-3">No</th><th class="py-2.5 px-3">Bahan Baku</th>' +
                        '<th class="py-2.5 px-3 text-right">Jumlah</th><th class="py-2.5 px-3 text-right">Harga Satuan</th>' +
                        '<th class="py-2.5 px-3 text-right">Subtotal</th>' +
                    '</tr></thead>' +
                    '<tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">' + baris + '</tbody>' +
                '</table>' +
            '</div>';

        const tombol = $('tbbMasukStok');
        tombol.classList.toggle('hidden', !(bisaKelola && !sudah));
        tombol.disabled = false;
    }

    async function masukkanStok() {
        if (!detailId || kirimSibuk) return;

        if (!window.confirm('Masukkan semua bahan dari nota ini ke stok? Tindakan ini hanya bisa dilakukan sekali.')) return;

        const tombol = $('tbbMasukStok');
        tombol.disabled = true;
        kirimSibuk = true;

        try {
            const r = await api('masuk_stok', { id: detailId }, true);
            toast(r.pesan);
        } catch (e) {
            toast(e.message, true);
        } finally {
            kirimSibuk = false;
            tombol.disabled = false;
        }

        await muat();
        await bukaDetail(detailId);
    }

    /* ---------------------------------------------------------------- INIT */
    function init() {
        if (CFG.endpoint === undefined) return;

        let tunda = null;

        $('tbbCari').addEventListener('input', (e) => {
            clearTimeout(tunda);
            tunda = setTimeout(() => { F.q = e.target.value.trim(); F.halaman = 1; muat(); }, 350);
        });

        $('tbbPeriode').addEventListener('change', (e) => { F.periode = e.target.value; F.halaman = 1; muat(); });
        $('tbbSebelum').addEventListener('click', () => { if (F.halaman > 1) { F.halaman--; muat(); } });
        $('tbbSesudah').addEventListener('click', () => { F.halaman++; muat(); });

        $('tbbTabel').addEventListener('click', (e) => {
            const b = e.target.closest('[data-detail]');
            if (b) bukaDetail(Number(b.dataset.detail));
        });

        $('tbbTambah').addEventListener('click', bukaForm);
        $('tbbTutupForm').addEventListener('click', () => tutupModal('tbbModal'));
        $('tbbBatal').addEventListener('click', () => tutupModal('tbbModal'));
        $('tbbForm').addEventListener('submit', kirimForm);
        $('tbbTambahBaris').addEventListener('click', () => {
            if ($('tbbBaris').children.length >= MAKS_BARIS) {
                galatForm('Satu nota maksimal ' + MAKS_BARIS + ' baris.');

                return;
            }

            tambahBaris();
        });

        // Delegasi untuk baris yang ditambah dinamis.
        $('tbbBaris').addEventListener('input', hitungTotal);
        $('tbbBaris').addEventListener('change', hitungTotal);
        $('tbbBaris').addEventListener('click', (e) => {
            const hapus = e.target.closest('[data-hapus-baris]');

            if (!hapus) return;

            const baris = hapus.closest('.grid');
            const semua = $('tbbBaris');

            if (semua.children.length <= 1) {
                // Baris terakhir dikosongkan, bukan dihapus: nota wajib punya minimal satu baris.
                baris.querySelectorAll('select').forEach((s) => { s.value = ''; });
                baris.querySelectorAll('input').forEach((i) => { i.value = ''; });
            } else {
                baris.remove();
            }

            hitungTotal();
        });
        $('tbbAkun').addEventListener('change', hitungTotal);

        $('tbbTutupDetail').addEventListener('click', () => tutupModal('tbbDetail'));
        $('tbbTutupDetail2').addEventListener('click', () => tutupModal('tbbDetail'));
        $('tbbMasukStok').addEventListener('click', masukkanStok);

        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;

            if (modalTerbuka('tbbDetail')) tutupModal('tbbDetail');
            else if (modalTerbuka('tbbModal')) tutupModal('tbbModal');
        });

        muat();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
