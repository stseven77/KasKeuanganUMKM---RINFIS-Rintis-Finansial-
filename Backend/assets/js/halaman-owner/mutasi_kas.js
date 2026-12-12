/*
| assets/js/halaman-owner/mutasi_kas.js
|
| Halaman Keuangan > Mutasi Kas. Cari, filter jenis, dan halaman dikerjakan SERVER
| (process/keuangan/mutasi_kas_process.php), jadi tetap ringan untuk ribuan baris.
|
|   window.MUTASI_CFG { tokoId, csrf, endpoint, halamanAkun }
|
| Baris dari PENJUALAN (dari_transaksi = true) terkunci: tidak ada tombol ubah. Baris MANUAL punya
| tombol ubah bila server mengirim bisa_ubah = true (hanya owner). Server menegakkan aturan yang
| sama, jadi menyembunyikan tombol di sini hanya soal tampilan.
*/
(function () {
    'use strict';

    const CFG = window.MUTASI_CFG || {};
    const $ = (id) => document.getElementById(id);
    const h = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const angka = (n) => Number(n || 0).toLocaleString('id-ID');
    const rp = (n) => 'Rp ' + angka(n);

    const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const LABEL_JENIS_AKUN = { tunai: 'Tunai', bank: 'Bank', ewallet: 'E-Wallet', 'e-wallet': 'E-Wallet' };

    const F = { q: '', jenis: '', halaman: 1 };
    let permintaan = 0;
    let sibuk = false;
    let baris = {};      // id -> baris terakhir yang dimuat (untuk mengisi form ubah)
    let daftarAkun = []; // akun toko + saldo terbaru
    let bisaKelola = false;
    let kolomOk = true;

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
        const el = $('mkToast');
        $('mkToastPesan').textContent = pesan;
        $('mkToastIkon').className = 'fa-solid ' + (galat ? 'fa-circle-exclamation text-rose-400' : 'fa-circle-check text-emerald-400');
        el.classList.remove('-translate-y-[200%]');
        clearTimeout(el._t);
        el._t = setTimeout(() => el.classList.add('-translate-y-[200%]'), 4000);
    }

    /* -------------------------------------------------------------- FORMAT */
    // "2026-11-07 11:04:00" -> "7 Nov 2026, 11:04" (dibaca sebagai teks, tanpa konversi zona waktu)
    function waktu(t) {
        const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(t || ''));

        return m ? parseInt(m[3], 10) + ' ' + BULAN[parseInt(m[2], 10) - 1] + ' ' + m[1] + ', ' + m[4] + ':' + m[5] : '-';
    }

    function badgeJenis(j) {
        return j === 'masuk'
            ? '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 font-bold text-[10px]"><i class="fa-solid fa-arrow-down"></i> Masuk</span>'
            : '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-red-50 dark:bg-red-950/60 text-red-600 dark:text-red-400 font-bold text-[10px]"><i class="fa-solid fa-arrow-up"></i> Keluar</span>';
    }

    function nominal(b) {
        return b.jenis === 'masuk'
            ? '<span class="font-extrabold text-emerald-600 dark:text-emerald-400">+Rp ' + angka(b.nominal) + '</span>'
            : '<span class="font-extrabold text-red-600 dark:text-red-400">-Rp ' + angka(b.nominal) + '</span>';
    }

    function selAksi(b) {
        if (b.dari_transaksi) {
            const asal = b.dari_tagihan ? 'Berasal dari Tagihan (hutang / piutang / biaya), ubah lewat halaman Tagihan' : 'Berasal dari transaksi penjualan, tidak bisa diedit';

            return '<span class="inline-flex items-center gap-1 text-[10px] font-semibold text-slate-400 whitespace-nowrap" title="' + asal + '">' +
                '<i class="fa-solid fa-lock"></i> Terkunci</span>';
        }

        if (b.bisa_ubah) {
            return '<button type="button" data-ubah="' + b.id + '" class="h-8 px-3 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300 text-[11px] font-bold hover:bg-indigo-100 dark:hover:bg-indigo-950/70 transition whitespace-nowrap">' +
                '<i class="fa-solid fa-pen mr-1"></i>Ubah</button>';
        }

        return '<span class="text-slate-300 dark:text-slate-600">-</span>';
    }

    /* -------------------------------------------------------------- RENDER */
    function renderTabel(r) {
        const tbody = $('mkTabel');

        if (r.baris.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="py-6 text-center text-slate-400">Tidak ada riwayat mutasi kas yang ditemukan.</td></tr>';

            return;
        }

        tbody.innerHTML = r.baris.map((b) =>
            '<tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition">' +
                '<td class="py-3.5 px-4">' +
                    '<span class="font-semibold text-slate-900 dark:text-white block whitespace-nowrap">' + h(waktu(b.tanggal)) + '</span>' +
                    '<span class="text-[10px] text-slate-400 font-mono">' + h(b.kode) + '</span>' +
                '</td>' +
                '<td class="py-3.5 px-4 font-medium text-slate-800 dark:text-slate-200">' + h(b.akun) + '</td>' +
                '<td class="py-3.5 px-4 text-slate-600 dark:text-slate-400">' +
                    (b.keterangan !== '' ? h(b.keterangan) : '<span class="text-slate-300 dark:text-slate-600">(tanpa keterangan)</span>') +
                    (b.sub !== '' ? '<span class="block text-[10px] text-slate-400 mt-0.5">' + h(b.sub) + '</span>' : '') +
                '</td>' +
                '<td class="py-3.5 px-4 whitespace-nowrap text-slate-600 dark:text-slate-300">' +
                    (b.pelaku !== '' ? '<i class="fa-regular fa-user text-[10px] text-slate-400 mr-1"></i>' + h(b.pelaku) : '<span class="text-slate-300 dark:text-slate-600">-</span>') +
                '</td>' +
                '<td class="py-3.5 px-4">' + badgeJenis(b.jenis) + '</td>' +
                '<td class="py-3.5 px-4 text-right whitespace-nowrap">' + nominal(b) + '</td>' +
                '<td class="py-3.5 px-4 text-right">' + selAksi(b) + '</td>' +
            '</tr>'
        ).join('');
    }

    function renderRingkasan(s) {
        $('mkSaldo').textContent = rp(s.total_saldo);
        $('mkMasuk').textContent = '+Rp ' + angka(s.masuk_hari_ini);
        $('mkKeluar').textContent = '-Rp ' + angka(s.keluar_hari_ini);
    }

    function renderHalaman(r) {
        const dari = r.total === 0 ? 0 : (r.halaman - 1) * r.per_halaman + 1;
        const sampai = Math.min(r.total, r.halaman * r.per_halaman);

        $('mkHalaman').classList.toggle('hidden', r.total === 0);
        $('mkInfoHalaman').textContent = 'Menampilkan ' + dari + '-' + sampai + ' dari ' + r.total + ' mutasi';
        $('mkNomorHalaman').textContent = r.halaman + ' / ' + r.total_halaman;
        $('mkSebelum').disabled = r.halaman <= 1;
        $('mkSesudah').disabled = r.halaman >= r.total_halaman;
    }

    function renderTombol() {
        const t = $('mkTambah');

        t.classList.toggle('hidden', !bisaKelola);
        t.disabled = !kolomOk || daftarAkun.length === 0;
        t.title = !kolomOk
            ? 'Jalankan migrasi normalisasi 02-12-2026 (database/migrations/normalisasi) terlebih dahulu'
            : (daftarAkun.length === 0 ? 'Belum ada akun pembayaran. Tambahkan dulu di Akun Pembayaran.' : '');

        const p = $('mkPeringatan');
        p.classList.toggle('hidden', kolomOk);
    }

    async function muat() {
        const nomor = ++permintaan; // hanya jawaban permintaan terakhir yang dipakai
        sibuk = true;

        try {
            const r = await api('daftar', F);
            if (nomor !== permintaan) return;

            // Halaman melewati batas (data berkurang): mundur ke halaman terakhir.
            if (r.halaman > r.total_halaman) {
                F.halaman = r.total_halaman;
                return muat();
            }

            $('mkGalat').classList.add('hidden');

            baris = {};
            r.baris.forEach((b) => { baris[b.id] = b; });
            daftarAkun = r.akun || [];
            bisaKelola = !!r.bisa_kelola;
            kolomOk = !!r.kolom_keterangan;

            renderRingkasan(r.ringkasan);
            renderTabel(r);
            renderHalaman(r);
            renderTombol();
        } catch (e) {
            if (nomor !== permintaan) return;

            $('mkTabel').innerHTML = '';
            const g = $('mkGalat');
            g.textContent = e.message;
            g.classList.remove('hidden');
        } finally {
            if (nomor === permintaan) sibuk = false;
        }
    }

    /* --------------------------------------------------------------- MODAL */
    function modalTerbuka() {
        return !$('mkModal').classList.contains('hidden');
    }

    function bukaModal() {
        const m = $('mkModal');
        m.classList.remove('hidden');
        requestAnimationFrame(() => {
            m.classList.remove('opacity-0', 'pointer-events-none');
            $('mkModalBox').classList.remove('scale-95');
        });
        document.body.classList.add('overflow-hidden');
    }

    function tutupModal() {
        const m = $('mkModal');
        m.classList.add('opacity-0', 'pointer-events-none');
        $('mkModalBox').classList.add('scale-95');
        setTimeout(() => { if (m.classList.contains('opacity-0')) m.classList.add('hidden'); }, 250);
        document.body.classList.remove('overflow-hidden');
    }

    function galatForm(pesan) {
        const g = $('mkFormGalat');
        g.textContent = pesan || '';
        g.classList.toggle('hidden', !pesan);
    }

    function isiPilihanAkun(terpilih) {
        $('mkAkun').innerHTML = daftarAkun.map((a) =>
            '<option value="' + a.id + '">' + h(a.nama) + ' (' + h(LABEL_JENIS_AKUN[a.jenis] || a.jenis) + ')</option>'
        ).join('');

        if (terpilih && daftarAkun.some((a) => a.id === terpilih)) {
            $('mkAkun').value = String(terpilih);
        }

        petunjukSaldo();
    }

    function petunjukSaldo() {
        const a = daftarAkun.find((x) => String(x.id) === $('mkAkun').value);
        $('mkSaldoHint').textContent = a ? 'Saldo saat ini: ' + rp(a.saldo) : '';
    }

    function bukaTambah() {
        if (!bisaKelola || !kolomOk || daftarAkun.length === 0) return;

        $('mkForm').reset();
        galatForm('');
        $('mkId').value = '0';
        $('mkModalJudul').textContent = 'Catat Mutasi Kas Baru';
        $('mkSimpan').textContent = 'Simpan Mutasi';
        isiPilihanAkun(0);
        $('mkJenisInput').value = 'masuk';
        bukaModal();
        $('mkNominal').focus();
    }

    function bukaUbah(id) {
        const b = baris[id];

        if (!b || b.dari_transaksi || !b.bisa_ubah) return;

        $('mkForm').reset();
        galatForm('');
        $('mkId').value = String(b.id);
        $('mkModalJudul').textContent = 'Ubah Mutasi Kas (' + b.kode + ')';
        $('mkSimpan').textContent = 'Simpan Perubahan';
        isiPilihanAkun(b.akun_id);
        $('mkJenisInput').value = b.jenis;
        $('mkNominal').value = String(b.nominal);
        $('mkKeterangan').value = b.keterangan;
        bukaModal();
        $('mkNominal').focus();
    }

    async function kirimForm(e) {
        e.preventDefault();

        const akunId = $('mkAkun').value;
        const nom = $('mkNominal').value.trim();
        const ket = $('mkKeterangan').value.trim();
        const baru = Number($('mkId').value) === 0;

        if (!akunId) return galatForm('Pilih akun / dompet / laci kas terlebih dahulu.');
        if (nom === '' || !(Number(nom) > 0)) return galatForm('Nominal harus lebih dari 0.');
        if (ket === '') return galatForm('Keterangan wajib diisi.');

        galatForm('');
        $('mkSimpan').disabled = true;

        try {
            const r = await api('simpan', {
                id: $('mkId').value,
                akun_id: akunId,
                jenis: $('mkJenisInput').value,
                nominal: nom,
                keterangan: ket
            }, true);

            tutupModal();
            toast(r.pesan);

            if (baru) F.halaman = 1; // mutasi baru ada di paling atas

            muat();
        } catch (err) {
            galatForm(err.message);
        } finally {
            $('mkSimpan').disabled = false;
        }
    }

    /* ---------------------------------------------------------------- INIT */
    function ubah(nama, nilai) {
        F[nama] = nilai;
        F.halaman = 1;
        muat();
    }

    document.addEventListener('DOMContentLoaded', () => {
        let tunda;

        $('mkCari').addEventListener('input', (e) => {
            clearTimeout(tunda);
            tunda = setTimeout(() => ubah('q', e.target.value.trim()), 350);
        });
        $('mkFilterJenis').addEventListener('change', (e) => ubah('jenis', e.target.value));
        $('mkSebelum').addEventListener('click', () => { if (F.halaman > 1) { F.halaman--; muat(); } });
        $('mkSesudah').addEventListener('click', () => { F.halaman++; muat(); });

        $('mkTambah').addEventListener('click', bukaTambah);
        $('mkTabel').addEventListener('click', (e) => {
            const b = e.target.closest('[data-ubah]');
            if (b) bukaUbah(Number(b.dataset.ubah));
        });

        $('mkAkun').addEventListener('change', petunjukSaldo);
        $('mkForm').addEventListener('submit', kirimForm);
        $('mkTutup').addEventListener('click', tutupModal);
        $('mkBatal').addEventListener('click', tutupModal);
        $('mkModal').addEventListener('click', (e) => { if (e.target === $('mkModal')) tutupModal(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && modalTerbuka()) tutupModal(); });

        // Saldo dan mutasi bisa berubah dari tab lain (Kasir): segarkan saat tab dibuka lagi.
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && !sibuk && !modalTerbuka()) muat();
        });

        muat();
    });
})();
