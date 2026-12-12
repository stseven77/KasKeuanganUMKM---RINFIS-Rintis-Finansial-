/*
| assets/js/halaman-owner/tagihan.js
|
| Halaman Keuangan > Tagihan (hutang, piutang, biaya operasional). Data lewat process/keuangan/tagihan_process.php (JSON).
|
|   window.TAGIHAN_CFG { tokoId, csrf, endpoint, halamanAkun }
|
| Aturan kas (ditegakkan SERVER di TagihanService; di sini hanya tampilan dan petunjuk):
|   hutang   : bila uangnya MASUK ke akun -> centang "uang masuk ke akun"; membayar = uang keluar dari akun.
|   piutang  : bila ada uang KELUAR dari akun -> centang; menerima cicilan = uang masuk ke akun.
|   biaya    : tidak ada uang bergerak saat dicatat; membayar = uang keluar dari akun.
|   Membayar / menerima SELALU lewat akun pembayaran (pelunasan_tagihan + mutasi_kas; tidak ada lagi "Tanpa akun").
| Piutang dari Kasir ("Berhutang") dibuat otomatis, membawa nama + nomor telepon pelanggan; nominalnya terkunci.
*/
(function () {
    'use strict';

    const CFG = window.TAGIHAN_CFG || {};
    const $ = (id) => document.getElementById(id);
    const h = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const angka = (n) => Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    const rp = (n) => 'Rp ' + angka(n);

    const JENIS = {
        hutang: { label: 'Hutang', kelas: 'bg-rose-50 dark:bg-rose-950/30 text-rose-600 border-rose-200 dark:border-rose-800', ikon: 'fa-arrow-up-right-from-square' },
        piutang: { label: 'Piutang', kelas: 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600 border-emerald-200 dark:border-emerald-800', ikon: 'fa-hand-holding-dollar' },
        operasional: { label: 'Biaya', kelas: 'bg-amber-50 dark:bg-amber-950/30 text-amber-600 border-amber-200 dark:border-amber-800', ikon: 'fa-file-invoice-dollar' }
    };

    const STATUS = {
        belum_lunas: { label: 'Belum Lunas', kelas: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300' },
        sebagian: { label: 'Sebagian', kelas: 'bg-blue-50 dark:bg-blue-950/30 text-blue-600' },
        lunas: { label: 'Lunas', kelas: 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600' }
    };

    const F = { jenis: '', status: 'aktif', q: '', tenggat: '' };
    let data = {};          // id -> tagihan
    let daftarAkun = [];
    let bisaKelola = false;
    let permintaan = 0;
    let jenisForm = 'hutang';

    /* ----------------------------------------------------------------- API */
    async function api(aksi, isi, kirim) {
        let res;

        if (kirim) {
            const fd = new FormData();
            fd.append('aksi', aksi);
            fd.append('toko_id', CFG.tokoId);
            fd.append('csrf_token', CFG.csrf);
            Object.keys(isi || {}).forEach((k) => fd.append(k, isi[k]));
            res = await fetch(CFG.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
        } else {
            const q = new URLSearchParams(Object.assign({ aksi: aksi, toko_id: CFG.tokoId }, isi || {}));
            res = await fetch(CFG.endpoint + '?' + q.toString(), { credentials: 'same-origin', cache: 'no-store' });
        }

        const json = await res.json().catch(() => null);

        if (!json) throw new Error('Respon server tidak valid. Coba lagi.');
        if (!json.ok) throw new Error(json.pesan || 'Terjadi kesalahan.');

        return json;
    }

    function toast(pesan, galat) {
        const el = $('tgToast');
        $('tgToastPesan').textContent = pesan;
        $('tgToastIkon').className = 'fa-solid ' + (galat ? 'fa-circle-exclamation text-rose-400' : 'fa-circle-check text-emerald-400');
        el.classList.remove('-translate-y-[200%]');
        clearTimeout(el._t);
        el._t = setTimeout(() => el.classList.add('-translate-y-[200%]'), 4200);
    }

    /* --------------------------------------------------------------- MODAL */
    function buka(id) {
        $(id).classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function tutup(id) {
        $(id).classList.add('hidden');

        if (!document.querySelector('.tg-modal:not(.hidden)')) document.body.classList.remove('overflow-hidden');
    }

    /* -------------------------------------------------------------- FORMAT */
    function tglID(t) {
        if (!t) return '-';
        const [y, m, d] = String(t).slice(0, 10).split('-');

        return d + '/' + m + '/' + y;
    }

    function infoTenggat(t) {
        if (t.status === 'lunas') return '<span class="text-slate-400">Selesai</span>';

        const s = t.selisih_hari;

        if (s === null || s === undefined) return '';
        if (s < 0) return '<span class="font-bold text-rose-600">Lewat ' + Math.abs(s) + ' hari</span>';
        if (s === 0) return '<span class="font-bold text-amber-600">Hari ini</span>';
        if (s <= 7) return '<span class="font-bold text-amber-600">' + s + ' hari lagi</span>';

        return '<span class="text-slate-400">' + s + ' hari lagi</span>';
    }

    const LABEL_FREK = { sekali: '', harian: 'Setiap hari', mingguan: 'Setiap minggu', bulanan: 'Setiap bulan', enam_bulan: 'Setiap 6 bulan', tahunan: 'Setiap tahun' };

    /* -------------------------------------------------------------- RENDER */
    function ringkasan(r) {
        $('tgSisaHutang').textContent = rp(r.sisa_hutang);
        $('tgSisaPiutang').textContent = rp(r.sisa_piutang);
        $('tgSisaOps').textContent = rp(r.sisa_operasional);
        $('tgNHutang').textContent = r.n_hutang + ' tagihan aktif';
        $('tgNPiutang').textContent = r.n_piutang + ' tagihan aktif';
        $('tgNOps').textContent = r.n_operasional + ' tagihan aktif';
        $('tgLewat').textContent = r.lewat_tenggat + ' tagihan';
        $('tgLewat').className = 'text-lg sm:text-xl font-extrabold mt-2 ' + (r.lewat_tenggat > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white');
    }

    function tombol(aksi, id, label, ikon, kelas) {
        return '<button type="button" data-aksi="' + aksi + '" data-id="' + id + '" class="h-8 px-2.5 rounded-lg text-[11px] font-bold whitespace-nowrap transition ' + kelas + '"><i class="fa-solid ' + ikon + ' mr-1"></i>' + label + '</button>';
    }

    function baris(t) {
        const j = JENIS[t.jenis] || JENIS.operasional;
        const st = STATUS[t.status] || STATUS.belum_lunas;
        const persen = t.total > 0 ? Math.min(100, Math.round((t.dibayar / t.total) * 100)) : 0;
        const aksi = [];

        if (t.status !== 'lunas') {
            aksi.push(t.jenis === 'piutang'
                ? tombol('bayar', t.id, 'Terima', 'fa-hand-holding-dollar', 'bg-emerald-600 hover:bg-emerald-700 text-white')
                : tombol('bayar', t.id, 'Bayar', 'fa-money-bill-wave', 'bg-emerald-600 hover:bg-emerald-700 text-white'));
        }

        aksi.push(tombol('detail', t.id, 'Detail', 'fa-eye', 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'));

        if (bisaKelola) {
            aksi.push(tombol('ubah', t.id, 'Ubah', 'fa-pen', 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300 hover:bg-indigo-100'));

            if (!t.dari_kasir && t.jumlah_bayar === 0) {
                aksi.push(tombol('hapus', t.id, 'Hapus', 'fa-trash-can', 'bg-rose-50 dark:bg-rose-950/30 text-rose-600 hover:bg-rose-100'));
            }
        }

        const pihak = [t.pihak, t.telepon].filter(Boolean).map(h).join(' · ');

        return '<tr class="align-top">' +
            '<td class="py-3.5 px-4 min-w-[14rem]"><div class="font-bold text-slate-900 dark:text-white">' + h(t.nama) + '</div>' +
                (pihak ? '<div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">' + pihak + '</div>' : '') +
                (t.keterangan && !t.dari_kasir ? '<div class="text-[11px] text-slate-400 mt-0.5">' + h(t.keterangan) + '</div>' : '') +
                (t.dari_kasir ? '<div class="mt-1"><span class="px-1.5 py-0.5 rounded bg-violet-50 dark:bg-violet-950/40 text-violet-600 text-[9px] font-extrabold">DARI KASIR #' + h(t.antrian) + '</span></div>' : '') +
            '</td>' +
            '<td class="py-3.5 px-4"><span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border text-[10px] font-extrabold ' + j.kelas + '"><i class="fa-solid ' + j.ikon + '"></i> ' + j.label + '</span>' +
                (LABEL_FREK[t.frekuensi] ? '<div class="text-[10px] text-slate-400 mt-1"><i class="fa-solid fa-rotate mr-1"></i>' + LABEL_FREK[t.frekuensi] + '</div>' : '') + '</td>' +
            '<td class="py-3.5 px-4 whitespace-nowrap"><div class="font-semibold">' + tglID(t.tenggat) + '</div><div class="text-[11px]">' + infoTenggat(t) + '</div></td>' +
            '<td class="py-3.5 px-4 text-right whitespace-nowrap"><div class="font-extrabold text-slate-900 dark:text-white">' + rp(t.sisa) + '</div>' +
                '<div class="text-[10px] text-slate-400">dari ' + rp(t.total) + (t.bunga > 0 ? ' (bunga ' + angka(t.bunga) + '%)' : '') + '</div>' +
                '<div class="mt-1.5 h-1 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden w-24 ml-auto"><div class="h-full bg-emerald-500" style="width:' + persen + '%"></div></div></td>' +
            '<td class="py-3.5 px-4"><span class="inline-flex px-2 py-1 rounded-lg text-[10px] font-bold ' + st.kelas + '">' + st.label + '</span>' +
                (t.terlambat ? '<div class="text-[10px] font-bold text-rose-600 mt-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i>Terlambat</div>' : '') + '</td>' +
            '<td class="py-3.5 px-4"><div class="flex flex-wrap justify-end gap-1.5">' + aksi.join('') + '</div></td>' +
        '</tr>';
    }

    function render(r) {
        data = {};
        r.tagihan.forEach((t) => { data[t.id] = t; });
        daftarAkun = r.akun || [];
        bisaKelola = !!r.bisa_kelola;
        $('tgTambah').classList.toggle('hidden', !bisaKelola || r.skema_siap === false);
        $('tgSkema').classList.toggle('hidden', r.skema_siap !== false);

        if (r.skema_siap !== false) ringkasan(r.ringkasan);

        $('tgTabel').innerHTML = r.tagihan.length
            ? r.tagihan.map(baris).join('')
            : '<tr><td colspan="6" class="py-8 text-center text-slate-400">' + (r.skema_siap === false ? 'Migrasi belum dijalankan.' : 'Tidak ada tagihan yang cocok dengan saringan ini.') + '</td></tr>';
    }

    async function muat() {
        const nomor = ++permintaan;

        try {
            const r = await api('daftar', F);

            if (nomor !== permintaan) return;

            $('tgGalat').classList.add('hidden');
            render(r);
        } catch (e) {
            if (nomor !== permintaan) return;

            $('tgGalat').textContent = e.message;
            $('tgGalat').classList.remove('hidden');
        }
    }

    function aturSaringan() {
        document.querySelectorAll('.tg-jenis').forEach((b) => {
            const aktif = b.dataset.jenis === F.jenis;
            b.className = 'tg-jenis shrink-0 px-4 py-2 rounded-xl text-xs font-bold transition ' +
                (aktif ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300');
        });
    }

    /* ------------------------------------------------------ FORM TAMBAH/UBAH */
    function opsiAkun() {
        return daftarAkun.map((a) =>
            '<option value="' + a.id + '"' + (a.utama ? ' selected' : '') + '>' + h(a.nama) + ' · saldo ' + rp(a.saldo) + '</option>'
        ).join('');
    }

    function totalHint() {
        const pokok = Number($('tgPokok').value || 0);
        const bunga = Number($('tgBunga').value || 0);
        const total = Math.round(pokok * (1 + bunga / 100));

        $('tgTotalHint').textContent = pokok > 0 ? 'Total yang harus dilunasi: ' + rp(total) + (bunga > 0 ? ' (pokok ' + rp(pokok) + ' + bunga flat ' + angka(bunga) + '%)' : '') : '';
    }

    function aturJenisForm(j) {
        jenisForm = j;

        document.querySelectorAll('.tg-pilih').forEach((b) => {
            const aktif = b.dataset.pilih === j;
            b.className = 'tg-pilih h-10 rounded-xl text-[11px] font-bold border transition ' +
                (aktif ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700');
        });

        $('tgPihakLabel').textContent = j === 'hutang' ? 'Kepada siapa (kreditur)' : (j === 'piutang' ? 'Siapa yang berutang' : 'Penerima tagihan');

        const baru = Number($('tgId').value) === 0;
        const adaKas = baru && (j === 'hutang' || j === 'piutang');
        $('tgKasBox').classList.toggle('hidden', !adaKas);

        if (j === 'hutang') {
            $('tgKasJudul').textContent = 'Uang hutang ini MASUK ke akun pembayaran';
            $('tgKasKet').textContent = 'Centang bila uang pinjaman benar-benar masuk ke rekening / laci kas. Kosongkan bila bukan uang (mis. belanja barang dengan tempo): kas tidak berubah.';
        } else if (j === 'piutang') {
            $('tgKasJudul').textContent = 'Ada uang KELUAR dari akun pembayaran';
            $('tgKasKet').textContent = 'Centang bila kita meminjamkan uang dari rekening / laci kas. Kosongkan bila tidak ada uang keluar (mis. barang diambil dulu): kas tidak berubah.';
        }

        if (!adaKas) {
            $('tgCatatKas').checked = false;
            $('tgKasAkunWrap').classList.add('hidden');
        }
    }

    function bukaForm(t) {
        $('tgForm').reset();
        $('tgFormGalat').classList.add('hidden');
        $('tgFormKunci').classList.add('hidden');
        $('tgId').value = t ? t.id : 0;
        $('tgModalJudul').textContent = t ? 'Ubah Tagihan' : 'Tambah Tagihan';
        $('tgKasAkun').innerHTML = opsiAkun(false);
        $('tgKasAkunWrap').classList.add('hidden');

        // Nominal pokok dihitung balik dari total / (1 + bunga) agar form ubah menampilkan angka yang diketik dulu.
        const pokok = t ? Math.round(t.total / (1 + (t.bunga || 0) / 100)) : '';

        $('tgNama').value = t ? t.nama : '';
        $('tgPihak').value = t ? t.pihak : '';
        $('tgTelp').value = t ? t.telepon : '';
        $('tgKet').value = t ? t.keterangan : '';
        $('tgPokok').value = pokok;
        $('tgBunga').value = t ? t.bunga : 0;
        $('tgFrekuensi').value = t ? t.frekuensi : 'sekali';

        const d = new Date();
        d.setDate(d.getDate() + 7);
        $('tgTenggat').value = t ? t.tenggat : d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');

        aturJenisForm(t ? t.jenis : 'hutang');

        // Jenis tidak bisa diganti setelah dibuat. Nominal terkunci bila sudah ada pembayaran / dari Kasir.
        document.querySelectorAll('.tg-pilih').forEach((b) => { b.disabled = !!t; b.classList.toggle('opacity-50', !!t); });

        const kunci = t && (t.dari_kasir || t.jumlah_bayar > 0);
        ['tgPokok', 'tgBunga', 'tgFrekuensi'].forEach((id) => { $(id).disabled = !!kunci; });

        if (kunci) {
            $('tgFormKunci').textContent = t.dari_kasir
                ? 'Piutang ini berasal dari pesanan Kasir: nominalnya sama dengan total pesanan dan tidak bisa diubah. Nama, nomor telepon, keterangan, dan tenggat masih bisa diperbarui.'
                : 'Sudah ada pembayaran, jadi nominal tidak bisa diubah. Catatan dan tenggat masih bisa diperbarui.';
            $('tgFormKunci').classList.remove('hidden');
        }

        totalHint();
        buka('tgModal');
        setTimeout(() => $('tgNama').focus(), 60);
    }

    async function kirimForm(e) {
        e.preventDefault();

        const tombolSimpan = $('tgSimpan');
        const galat = $('tgFormGalat');
        galat.classList.add('hidden');

        const id = Number($('tgId').value);
        const isi = {
            id: id,
            jenis: jenisForm,
            nama_tagihan: $('tgNama').value.trim(),
            pihak: $('tgPihak').value.trim(),
            nomor_telepon: $('tgTelp').value.trim(),
            keterangan: $('tgKet').value.trim(),
            pokok: $('tgPokok').value,
            bunga_persen: $('tgBunga').value || 0,
            tenggat_waktu: $('tgTenggat').value,
            frekuensi: $('tgFrekuensi').value
        };

        if (id === 0 && $('tgCatatKas').checked) {
            isi.catat_kas = 1;
            isi.akun_pembayaran_id = $('tgKasAkun').value;
        }

        tombolSimpan.disabled = true;

        try {
            const r = await api('simpan', isi, true);
            tutup('tgModal');
            toast(r.pesan);
            await muat();
        } catch (err) {
            galat.textContent = err.message;
            galat.classList.remove('hidden');
        } finally {
            tombolSimpan.disabled = false;
        }
    }

    /* ------------------------------------------------------------ BAYAR */
    function bukaBayar(t) {
        const masuk = t.jenis === 'piutang';

        $('tgFormBayar').reset();
        $('tgBayarGalat').classList.add('hidden');
        $('tgBayarId').value = t.id;
        $('tgBayarJudul').textContent = masuk ? 'Terima Cicilan Piutang' : (t.jenis === 'hutang' ? 'Bayar Hutang' : 'Bayar Tagihan');
        $('tgBayarNominalLabel').textContent = masuk ? 'Nominal yang diterima (Rp)' : 'Nominal yang dibayar (Rp)';
        $('tgBayarAkunLabel').textContent = masuk ? 'Uang masuk ke akun' : 'Dibayar dari akun';
        $('tgBayarSimpan').textContent = masuk ? 'Catat Penerimaan' : 'Catat Pembayaran';
        $('tgBayarAkun').innerHTML = opsiAkun();
        $('tgBayarAkun').value = daftarAkun.length ? String((daftarAkun.find((a) => a.utama) || daftarAkun[0]).id) : '';
        $('tgBayarAkunHint').textContent = masuk
            ? 'Pilih akun tempat uang diterima. Penerimaan dicatat di Mutasi Kas.'
            : 'Saldo akun akan berkurang dan pembayaran dicatat di Mutasi Kas.';
        $('tgBayarNominal').value = Math.round(t.sisa);
        $('tgBayarNominal').max = Math.round(t.sisa);
        $('tgBayarTanggal').value = new Date().toISOString().slice(0, 10);

        $('tgBayarRingkas').innerHTML =
            '<div class="font-bold text-slate-900 dark:text-white">' + h(t.nama) + '</div>' +
            (t.pihak ? '<div class="text-slate-500">' + h(t.pihak) + (t.telepon ? ' · ' + h(t.telepon) : '') + '</div>' : '') +
            '<div class="flex justify-between pt-1"><span class="text-slate-400">Sisa tagihan</span><span class="font-extrabold text-slate-900 dark:text-white">' + rp(t.sisa) + '</span></div>';

        buka('tgModalBayar');
        setTimeout(() => $('tgBayarNominal').select(), 60);
    }

    async function kirimBayar(e) {
        e.preventDefault();

        const tombolSimpan = $('tgBayarSimpan');
        const galat = $('tgBayarGalat');
        galat.classList.add('hidden');
        tombolSimpan.disabled = true;

        try {
            const r = await api('bayar', {
                tagihan_id: $('tgBayarId').value,
                nominal: $('tgBayarNominal').value,
                akun_pembayaran_id: $('tgBayarAkun').value,
                tanggal: $('tgBayarTanggal').value,
                keterangan: $('tgBayarKet').value.trim()
            }, true);

            tutup('tgModalBayar');
            toast(r.pesan);
            await muat();
        } catch (err) {
            galat.textContent = err.message;
            galat.classList.remove('hidden');
        } finally {
            tombolSimpan.disabled = false;
        }
    }

    /* ----------------------------------------------------------- DETAIL */
    async function bukaDetail(id) {
        $('tgDetailJudul').textContent = 'Memuat...';
        $('tgDetailIsi').innerHTML = '<div class="text-slate-400"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat...</div>';
        buka('tgModalDetail');

        try {
            const r = await api('detail', { id: id });
            const t = r.tagihan;
            const j = JENIS[t.jenis] || JENIS.operasional;

            $('tgDetailJudul').textContent = t.nama;

            const bayar = r.pembayaran.length ? r.pembayaran.map((b) =>
                '<div class="flex items-start justify-between gap-3 p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-100 dark:border-slate-800">' +
                    '<div class="min-w-0"><div class="font-bold text-slate-800 dark:text-slate-100">' + (b.jenis === 'awal' ? (t.jenis === 'hutang' ? 'Hutang diterima' : 'Piutang diberikan') : (t.jenis === 'piutang' ? 'Penerimaan' : 'Pembayaran')) + '</div>' +
                    '<div class="text-[11px] text-slate-400">' + tglID(b.tanggal) + (b.akun ? ' · ' + h(b.akun) : '') + (b.oleh ? ' · ' + h(b.oleh) : '') + '</div>' +
                    (b.keterangan ? '<div class="text-[11px] text-slate-500 mt-0.5">' + h(b.keterangan) + '</div>' : '') + '</div>' +
                    '<div class="font-extrabold shrink-0 ' + (b.jenis === 'awal' ? 'text-slate-500' : 'text-emerald-600') + '">' + rp(b.nominal) + '</div></div>'
            ).join('') : '<div class="text-slate-400">Belum ada pembayaran.</div>';

            $('tgDetailIsi').innerHTML =
                '<div class="flex items-center gap-2 flex-wrap"><span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border text-[10px] font-extrabold ' + j.kelas + '"><i class="fa-solid ' + j.ikon + '"></i> ' + j.label + '</span>' +
                    '<span class="inline-flex px-2 py-1 rounded-lg text-[10px] font-bold ' + (STATUS[t.status] || STATUS.belum_lunas).kelas + '">' + (STATUS[t.status] || STATUS.belum_lunas).label + '</span>' +
                    (t.dari_kasir ? '<span class="px-1.5 py-0.5 rounded bg-violet-50 dark:bg-violet-950/40 text-violet-600 text-[9px] font-extrabold">DARI KASIR #' + h(t.antrian) + '</span>' : '') + '</div>' +
                '<div class="grid grid-cols-2 gap-3">' +
                    '<div><div class="text-[10px] text-slate-400">Total</div><div class="font-extrabold text-slate-900 dark:text-white">' + rp(t.total) + '</div></div>' +
                    '<div><div class="text-[10px] text-slate-400">Sisa</div><div class="font-extrabold text-slate-900 dark:text-white">' + rp(t.sisa) + '</div></div>' +
                    '<div><div class="text-[10px] text-slate-400">Tenggat</div><div class="font-semibold">' + tglID(t.tenggat) + ' · ' + infoTenggat(t) + '</div></div>' +
                    '<div><div class="text-[10px] text-slate-400">Pihak</div><div class="font-semibold">' + (h(t.pihak) || '-') + (t.telepon ? '<div class="text-[11px] text-slate-500">' + h(t.telepon) + '</div>' : '') + '</div></div>' +
                '</div>' +
                (t.keterangan ? '<div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 text-slate-600 dark:text-slate-300">' + h(t.keterangan) + '</div>' : '') +
                '<div><div class="text-[11px] font-black text-slate-500 uppercase tracking-wider mb-2">Riwayat Uang</div><div class="space-y-2">' + bayar + '</div></div>';
        } catch (e) {
            $('tgDetailIsi').textContent = e.message;
        }
    }

    async function hapus(t) {
        if (!confirm('Hapus tagihan "' + t.nama + '"? Bila tagihan ini sempat menggerakkan kas saat dibuat, gerakan itu dibalik otomatis.')) return;

        try {
            const r = await api('hapus', { id: t.id }, true);
            toast(r.pesan);
            await muat();
        } catch (e) {
            toast(e.message, true);
        }
    }

    /* ------------------------------------------------------------- PASANG */
    function pasang() {
        document.querySelectorAll('.tg-jenis').forEach((b) => b.addEventListener('click', () => {
            F.jenis = b.dataset.jenis;
            aturSaringan();
            muat();
        }));

        $('tgStatus').addEventListener('change', (e) => { F.status = e.target.value; F.tenggat = ''; muat(); });

        $('tgKartuLewat').addEventListener('click', () => {
            F.tenggat = F.tenggat === 'lewat' ? '' : 'lewat';
            F.status = 'aktif';
            $('tgStatus').value = 'aktif';
            toast(F.tenggat === 'lewat' ? 'Menampilkan tagihan yang lewat tenggat.' : 'Saringan tenggat dimatikan.');
            muat();
        });

        let waktuCari;
        $('tgCari').addEventListener('input', (e) => {
            clearTimeout(waktuCari);
            waktuCari = setTimeout(() => { F.q = e.target.value.trim(); muat(); }, 300);
        });

        $('tgTambah').addEventListener('click', () => bukaForm(null));
        $('tgForm').addEventListener('submit', kirimForm);
        $('tgFormBayar').addEventListener('submit', kirimBayar);
        $('tgBayarLunas').addEventListener('click', () => {
            const t = data[Number($('tgBayarId').value)];
            if (t) $('tgBayarNominal').value = Math.round(t.sisa);
        });

        document.querySelectorAll('.tg-pilih').forEach((b) => b.addEventListener('click', () => aturJenisForm(b.dataset.pilih)));
        ['tgPokok', 'tgBunga'].forEach((id) => $(id).addEventListener('input', totalHint));

        $('tgCatatKas').addEventListener('change', (e) => {
            $('tgKasAkunWrap').classList.toggle('hidden', !e.target.checked);

            if (e.target.checked) {
                const sel = (daftarAkun.find((a) => a.utama) || daftarAkun[0]);
                if (sel) $('tgKasAkun').value = String(sel.id);
                $('tgKasSaldo').textContent = daftarAkun.length ? '' : 'Belum ada akun pembayaran. Tambahkan dulu di Akun Pembayaran.';
            }
        });

        $('tgTabel').addEventListener('click', (e) => {
            const b = e.target.closest('[data-aksi]');
            if (!b) return;

            const t = data[Number(b.dataset.id)];
            if (!t) return;

            if (b.dataset.aksi === 'bayar') bukaBayar(t);
            else if (b.dataset.aksi === 'detail') bukaDetail(t.id);
            else if (b.dataset.aksi === 'ubah') bukaForm(t);
            else if (b.dataset.aksi === 'hapus') hapus(t);
        });

        document.querySelectorAll('[data-tutup]').forEach((b) => b.addEventListener('click', () => tutup(b.dataset.tutup)));
        document.querySelectorAll('.tg-modal').forEach((m) => m.addEventListener('mousedown', (e) => { if (e.target === m) tutup(m.id); }));
        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            document.querySelectorAll('.tg-modal:not(.hidden)').forEach((m) => tutup(m.id));
        });

        // Segarkan saat tab kembali aktif (piutang Kasir bisa bertambah dari perangkat lain).
        document.addEventListener('visibilitychange', () => { if (!document.hidden) muat(); });
    }

    document.addEventListener('DOMContentLoaded', () => {
        pasang();
        aturSaringan();
        muat();
    });
})();
