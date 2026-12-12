// assets/js/halaman-owner/target.js
// Modal target penjualan (include/halaman-owner/halaman-toko/modal_target.php), dipakai halaman Pengaturan Toko (toko.php) dan
// Daftar Cabang (multicabang.php). Menyimpan / menghapus = kirim formulir biasa ke process/toko/target_process.php
// (hasilnya dialihkan balik membawa ?status=&msg=). Pilihan produk / kategori / bahan baku dan daftar target satu cabang diambil lewat
// fetch GET (aksi=opsi, aksi=daftar) karena tiap cabang punya produk, kategori, dan bahan bakunya sendiri.
// Fungsi global: bukaFormTarget(tokoId, tokoNama, data|null), tutupFormTarget(), periksaFormTarget(e),
//               bukaDaftarTarget(tokoId, tokoNama), tutupDaftarTarget(), hapusTarget(tokoId, id, nama).
(function () {
    const cfg = Object.assign({ endpoint: '', hari: '', siap: true }, window.TARGET_CFG || {});
    const form = document.getElementById('form-target');
    if (!form) return;

    const $ = (id) => document.getElementById(id);
    const modalForm = $('modal-target-form');
    const modalDaftar = $('modal-target-daftar');
    const opsiCache = {};
    let tokoDaftar = null;

    // ---------- tanggal
    function dariTeks(t) {
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(t || '');
        return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : new Date();
    }
    function keTeks(d) {
        const p = (n) => String(n).padStart(2, '0');
        return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
    }
    function preset(nama) {
        const hari = dariTeks(cfg.hari);
        let a = hari;
        let b = hari;
        if (nama === 'mingguan') b = new Date(hari.getFullYear(), hari.getMonth(), hari.getDate() + 6);
        else if (nama === 'bulanan') {
            a = new Date(hari.getFullYear(), hari.getMonth(), 1);
            b = new Date(hari.getFullYear(), hari.getMonth() + 1, 0);
        }
        $('target-mulai').value = keTeks(a);
        $('target-selesai').value = keTeks(b);
    }
    form.querySelectorAll('[data-tpreset]').forEach((b) => b.addEventListener('click', () => preset(b.getAttribute('data-tpreset'))));

    // ---------- pesan
    function pesanForm(teks) {
        const el = $('target-form-pesan');
        el.textContent = teks || '';
        el.classList.toggle('hidden', !teks);
    }
    function rupiah(n) { return 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID'); }
    function tglPendek(t) {
        const d = dariTeks(t);
        return d.getDate() + ' ' + ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][d.getMonth()];
    }

    // ---------- cakupan
    const JENIS = ['produk', 'kategori', 'bahan_baku'];

    function tampilCakupan() {
        $('target-grup-sasaran').classList.toggle('hidden', $('target-cakupan').value !== 'sasaran');
    }
    $('target-cakupan').addEventListener('change', tampilCakupan);

    // Isi kotak centang satu jenis sasaran. terpilih = Set berisi "jenis:id".
    function isiCentang(jenis, daftar, kolom, terpilih) {
        const wadah = $('target-sasaran-' + jenis);
        wadah.innerHTML = '';
        if (!daftar.length) {
            const p = document.createElement('p');
            p.className = 'text-slate-400';
            p.textContent = 'Belum ada.';
            wadah.appendChild(p);
            return;
        }
        daftar.forEach((d) => {
            const label = document.createElement('label');
            label.className = 'flex items-center gap-2 cursor-pointer min-w-0';
            label.setAttribute('data-nama', String(d[kolom]).toLowerCase());
            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.name = 'sasaran[]';
            cb.value = jenis + ':' + d.id;
            cb.className = 'rounded border-slate-300 text-indigo-600 focus:ring-indigo-500';
            cb.checked = terpilih.has(cb.value);
            const teks = document.createElement('span');
            teks.className = 'truncate text-slate-700 dark:text-slate-200';
            teks.textContent = d[kolom];
            label.appendChild(cb);
            label.appendChild(teks);
            wadah.appendChild(label);
        });
    }

    function saringSasaran() {
        const q = ($('target-cari-sasaran').value || '').trim().toLowerCase();
        form.querySelectorAll('#target-daftar-sasaran label[data-nama]').forEach((l) => {
            l.classList.toggle('hidden', q !== '' && l.getAttribute('data-nama').indexOf(q) === -1);
        });
    }
    $('target-cari-sasaran').addEventListener('input', saringSasaran);

    async function muatOpsi(tokoId) {
        if (opsiCache[tokoId]) return opsiCache[tokoId];
        const res = await fetch(cfg.endpoint + '?aksi=opsi&toko_id=' + encodeURIComponent(tokoId), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const json = await res.json();
        if (!json || !json.success) throw new Error((json && json.message) || 'Pilihan produk, kategori, dan bahan baku gagal dimuat.');
        opsiCache[tokoId] = json;
        return json;
    }

    // ---------- formulir
    window.bukaFormTarget = async function (tokoId, tokoNama, data) {
        const ubah = !!(data && data.id);
        form.reset();
        pesanForm('');
        $('target-form-judul').textContent = ubah ? 'Ubah Target' : 'Target Baru';
        $('target-form-toko').textContent = tokoNama || '';
        $('target-toko-id').value = String(tokoId);
        $('target-id').value = ubah ? String(data.id) : '';
        $('target-nama').value = ubah ? data.nama : '';
        $('target-cakupan').value = ubah && data.cakupan === 'sasaran' ? 'sasaran' : 'toko';
        $('target-cari-sasaran').value = '';
        $('target-nominal').value = ubah && data.target_nominal > 0 ? String(Math.round(data.target_nominal)) : '';
        $('target-transaksi').value = ubah && data.target_transaksi > 0 ? String(data.target_transaksi) : '';

        if (ubah) {
            $('target-mulai').value = data.mulai;
            $('target-selesai').value = data.selesai;
        } else {
            preset('bulanan');
        }

        JENIS.forEach((j) => { $('target-sasaran-' + j).innerHTML = '<p class="text-slate-400">Memuat...</p>'; });
        tampilCakupan();
        modalForm.classList.remove('hidden');
        $('target-nama').focus();

        const terpilih = new Set(ubah && Array.isArray(data.sasaran) ? data.sasaran.map((s) => s.jenis + ':' + s.id) : []);

        try {
            const opsi = await muatOpsi(tokoId);
            isiCentang('produk', opsi.produk || [], 'nama_produk', terpilih);
            isiCentang('kategori', opsi.kategori || [], 'nama_kategori', terpilih);
            isiCentang('bahan_baku', opsi.bahan_baku || [], 'nama_item', terpilih);
        } catch (e) {
            pesanForm(e && e.message ? e.message : 'Tidak dapat menghubungi server.');
            JENIS.forEach((j) => { $('target-sasaran-' + j).innerHTML = '<p class="text-slate-400">-</p>'; });
        }
    };

    window.tutupFormTarget = function () { modalForm.classList.add('hidden'); };

    window.periksaFormTarget = function (e) {
        const nominal = Number($('target-nominal').value || 0);
        const transaksi = Number($('target-transaksi').value || 0);
        const mulai = $('target-mulai').value;
        const selesai = $('target-selesai').value;
        const c = $('target-cakupan').value;
        let galat = '';

        if (!cfg.siap) galat = 'Tabel target belum ada. Jalankan migrasi normalisasi 02-12-2026 dan migrasi lanjutan 03-12-2026 dulu.';
        else if (!$('target-nama').value.trim()) galat = 'Nama target wajib diisi.';
        else if (!mulai || !selesai) galat = 'Isi tanggal mulai dan tanggal selesai.';
        else if (selesai < mulai) galat = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.';
        else if (!(nominal > 0) && !(transaksi > 0)) galat = 'Isi target nominal dan / atau target jumlah transaksi (minimal salah satunya lebih dari 0).';
        else if (c === 'sasaran' && !form.querySelector('input[name="sasaran[]"]:checked')) galat = 'Centang minimal satu produk, kategori, atau bahan baku, atau pilih "Seluruh penjualan toko ini".';

        if (galat) {
            pesanForm(galat);
            if (e && e.preventDefault) e.preventDefault();
            return false;
        }

        $('target-simpan').disabled = true;
        return true;
    };

    // ---------- hapus
    window.hapusTarget = function (tokoId, id, nama) {
        if (!window.confirm('Hapus target "' + nama + '"? Tindakan ini tidak bisa dibatalkan.')) return;
        $('hapus-target-toko').value = String(tokoId);
        $('hapus-target-id').value = String(id);
        $('form-hapus-target').submit();
    };

    // ---------- daftar target satu cabang
    function baris(t, tokoId, tokoNama) {
        const tercapai = t.status === 'tercapai';
        const gagal = t.status === 'gagal';
        const kotak = document.createElement('div');
        kotak.className = 'p-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/40 space-y-2 min-w-0';

        const atas = document.createElement('div');
        atas.className = 'flex items-start justify-between gap-2';
        const kiri = document.createElement('div');
        kiri.className = 'min-w-0';
        const nama = document.createElement('div');
        nama.className = 'text-xs font-bold text-slate-900 dark:text-white truncate';
        nama.textContent = t.nama;
        const sub = document.createElement('div');
        sub.className = 'text-[10px] text-slate-500 dark:text-slate-400 truncate';
        sub.textContent = t.cakupan_label + ' | ' + tglPendek(t.mulai) + ' - ' + tglPendek(t.selesai);
        kiri.appendChild(nama);
        kiri.appendChild(sub);

        const lencana = document.createElement('span');
        lencana.className = 'shrink-0 text-[10px] font-bold px-2 py-0.5 rounded-full ' + (tercapai ? 'bg-emerald-50 text-emerald-700' : (gagal ? 'bg-red-50 text-red-700' : 'bg-indigo-50 text-indigo-700'));
        lencana.textContent = tercapai ? 'Tercapai' : (gagal ? 'Gagal' : 'Berjalan');
        atas.appendChild(kiri);
        atas.appendChild(lencana);
        if (t.dari_pusat) {
            const pusat = document.createElement('span');
            pusat.className = 'inline-block mt-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-violet-50 text-violet-700 border border-violet-200';
            pusat.textContent = 'Target Pusat';
            kiri.appendChild(pusat);
        }

        const angka = document.createElement('div');
        angka.className = 'text-[11px] text-slate-600 dark:text-slate-300';
        const bagian = [];
        if (t.target_nominal > 0) bagian.push(rupiah(t.nominal_capai) + ' / ' + rupiah(t.target_nominal));
        if (t.target_transaksi > 0) bagian.push(t.transaksi_capai + ' / ' + t.target_transaksi + ' transaksi');
        angka.textContent = bagian.join('  |  ') + '  (' + t.persen + '%)';

        const jalur = document.createElement('div');
        jalur.className = 'w-full h-2 rounded-full bg-slate-200 dark:bg-slate-700 overflow-hidden';
        const isi = document.createElement('div');
        isi.className = 'h-2 rounded-full ' + (tercapai ? 'bg-emerald-500' : (gagal ? 'bg-red-400' : 'bg-indigo-600'));
        isi.style.width = Math.max(0, Math.min(100, t.persen)) + '%';
        jalur.appendChild(isi);

        const aksi = document.createElement('div');
        aksi.className = 'flex gap-2 pt-1';
        const ubah = document.createElement('button');
        ubah.type = 'button';
        ubah.className = 'px-3 py-1.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-indigo-50 transition';
        ubah.innerHTML = '<i class="fa-solid fa-pen mr-1"></i> Ubah';
        ubah.addEventListener('click', () => window.bukaFormTarget(tokoId, tokoNama, t));
        const hapus = document.createElement('button');
        hapus.type = 'button';
        hapus.className = 'px-3 py-1.5 rounded-lg bg-white dark:bg-slate-900 border border-red-200 text-[11px] font-semibold text-red-600 hover:bg-red-50 transition';
        hapus.innerHTML = '<i class="fa-solid fa-trash mr-1"></i> Hapus';
        hapus.addEventListener('click', () => window.hapusTarget(tokoId, t.id, t.nama));
        if (t.dari_pusat) {
            // Target multi cabang sama di beberapa cabang: hanya diubah / dihapus dari Perusahaan & Target Pusat.
            const catatan = document.createElement('p');
            catatan.className = 'text-[11px] text-slate-500 dark:text-slate-400';
            catatan.textContent = 'Diatur dari pusat untuk beberapa cabang.';
            aksi.appendChild(catatan);
        } else {
            aksi.appendChild(ubah);
            aksi.appendChild(hapus);
        }

        kotak.appendChild(atas);
        kotak.appendChild(angka);
        kotak.appendChild(jalur);
        kotak.appendChild(aksi);
        return kotak;
    }

    window.bukaDaftarTarget = async function (tokoId, tokoNama) {
        if (!modalDaftar) return;
        tokoDaftar = { id: tokoId, nama: tokoNama };
        $('target-daftar-toko').textContent = tokoNama || '';
        const isi = $('target-daftar-isi');
        isi.innerHTML = '<p class="text-xs text-slate-500">Memuat target...</p>';
        $('target-daftar-tambah').onclick = () => window.bukaFormTarget(tokoId, tokoNama, null);
        modalDaftar.classList.remove('hidden');

        try {
            const res = await fetch(cfg.endpoint + '?aksi=daftar&toko_id=' + encodeURIComponent(tokoId), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const json = await res.json();
            if (!tokoDaftar || tokoDaftar.id !== tokoId) return;
            if (!json || !json.success) throw new Error((json && json.message) || 'Target gagal dimuat.');

            isi.innerHTML = '';
            if (!json.target.length) {
                const p = document.createElement('p');
                p.className = 'text-xs text-slate-500 dark:text-slate-400 py-4 text-center';
                p.textContent = 'Belum ada target untuk cabang ini. Tekan "Tambah Target" untuk membuat yang pertama.';
                isi.appendChild(p);
                return;
            }
            json.target.forEach((t) => isi.appendChild(baris(t, tokoId, tokoNama)));
        } catch (e) {
            isi.innerHTML = '';
            const p = document.createElement('p');
            p.className = 'text-xs text-red-600';
            p.textContent = e && e.message ? e.message : 'Tidak dapat menghubungi server.';
            isi.appendChild(p);
        }
    };

    window.tutupDaftarTarget = function () { if (modalDaftar) modalDaftar.classList.add('hidden'); tokoDaftar = null; };

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (modalForm && !modalForm.classList.contains('hidden')) window.tutupFormTarget();
        else if (modalDaftar && !modalDaftar.classList.contains('hidden')) window.tutupDaftarTarget();
    });
    [modalForm, modalDaftar].forEach((m) => {
        if (m) m.addEventListener('click', (e) => { if (e.target === m) (m === modalForm ? window.tutupFormTarget : window.tutupDaftarTarget)(); });
    });
})();
