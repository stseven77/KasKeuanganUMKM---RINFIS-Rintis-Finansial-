// assets/js/halaman-owner/diskon.js
// Halaman Diskon & Promo (pages/halaman-owner/halaman-toko/transaksi/diskon.php): formulir buat / ubah promo, nyalakan / matikan,
// hapus. Semua simpan lewat process/transaksi/diskon_process.php (DiskonController); aturan dan hak akses diputuskan SERVER,
// skrip ini hanya tampilan dan pratinjau contoh. Teks dari database selalu lewat textContent (tanpa innerHTML).
(function () {
    'use strict';

    const cfg = window.DISKON_CFG || {};
    const $ = (id) => document.getElementById(id);
    const rupiah = (n) => 'Rp ' + Math.round(n).toLocaleString('id-ID');

    const BANTUAN = {
        paket_harga: 'Pilih produk beserta jumlah porsinya per paket, lalu tentukan harga paket (harus lebih murah dari harga normal).',
        potongan_produk: 'Pilih satu atau beberapa produk, lalu tentukan potongannya. Isi "min. porsi" bila potongan hanya berlaku untuk pembelian beberapa porsi.',
        bahan_baku_kritis: 'Pilih bahan baku yang harus segera dihabiskan: semua menu yang resepnya memakai bahan itu otomatis dapat potongan.'
    };
    const LABEL_TARGET = {
        paket_harga: 'Produk dalam paket',
        potongan_produk: 'Produk yang dipotong',
        bahan_baku_kritis: 'Bahan baku yang perlu dihabiskan'
    };
    const LABEL_QTY = { paket_harga: 'porsi / paket', potongan_produk: 'min. porsi' };

    let tipe = '';
    let pilih = {};   // id target -> jumlah syarat
    let sibuk = false;

    function opsiAktif() {
        const o = cfg.opsi || {};
        if (tipe === 'bahan_baku_kritis') return o.bahan || [];
        return o.produk || [];
    }

    // ---------- toast & pesan
    let timerToast = null;
    function toast(teks, galat) {
        const el = $('dkToast');
        if (!el) return;
        $('dkToastPesan').textContent = teks;
        $('dkToastIkon').className = 'fa-solid ' + (galat ? 'fa-circle-exclamation text-rose-400' : 'fa-circle-check text-emerald-400');
        el.classList.remove('-translate-y-[200%]');
        clearTimeout(timerToast);
        timerToast = setTimeout(() => el.classList.add('-translate-y-[200%]'), 3200);
    }

    function pesanForm(teks, galat) {
        const el = $('dk-pesan');
        if (!teks) { el.className = 'hidden'; el.textContent = ''; return; }
        el.textContent = teks;
        el.className = 'text-xs font-semibold rounded-lg px-3 py-2 ' + (galat
            ? 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300'
            : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300');
    }

    async function kirim(data) {
        data.append('csrf_token', cfg.csrf);
        data.append('toko_id', String(cfg.tokoId));
        const res = await fetch(cfg.endpoint, { method: 'POST', body: data, credentials: 'same-origin' });
        return res.json();
    }

    // ---------- nilai
    function jenisAktif() { return tipe === 'paket_harga' ? 'harga_pas' : $('dk-jenis').value; }

    function nilaiAngka() {
        const t = $('dk-nilai').value;
        if (jenisAktif() === 'persen') return parseFloat(String(t).replace(',', '.').replace(/[^0-9.]/g, '')) || 0;
        return parseInt(String(t).replace(/[^0-9]/g, ''), 10) || 0;
    }

    function aturLabelNilai() {
        const j = jenisAktif();
        const label = tipe === 'paket_harga' ? 'Harga paket (Rp)'
            : j === 'persen' ? 'Persen potongan (1 sampai 100)'
            : j === 'nominal' ? 'Potongan per porsi (Rp)'
            : 'Harga jadi per porsi (Rp)';
        $('dk-nilai-label').textContent = label;
        // Persen = angka biasa; nominal / harga pas / harga paket = format rupiah (rupiah.js). Nilai yang dibaca tetap angka mentah.
        if (window.Rupiah) {
            window.Rupiah.mode($('dk-nilai'), j === 'persen' ? 'persen' : 'rupiah');
        } else {
            $('dk-nilai').inputMode = j === 'persen' ? 'decimal' : 'numeric';
        }
        $('dk-blok-jenis').classList.toggle('hidden', tipe === 'paket_harga');
    }

    // ---------- daftar target
    function renderTarget() {
        const kotak = $('dk-target');
        const kata = ($('dk-cari').value || '').trim().toLowerCase();
        kotak.textContent = '';
        const daftar = opsiAktif();

        if (!daftar.length) {
            const kosong = document.createElement('p');
            kosong.className = 'p-4 text-xs text-slate-500 dark:text-slate-400';
            kosong.textContent = tipe === 'bahan_baku_kritis' ? 'Belum ada bahan baku aktif di toko ini.'
                : 'Belum ada produk aktif di toko ini.';
            kotak.appendChild(kosong);
            return;
        }

        daftar.forEach((o) => {
            if (kata && String(o.nama).toLowerCase().indexOf(kata) === -1) return;

            const baris = document.createElement('label');
            baris.className = 'flex items-center gap-3 px-3 py-2 cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/60';

            const cek = document.createElement('input');
            cek.type = 'checkbox';
            cek.className = 'w-4 h-4 accent-indigo-600 shrink-0';
            cek.checked = Object.prototype.hasOwnProperty.call(pilih, o.id);

            const teks = document.createElement('span');
            teks.className = 'min-w-0 flex-1';
            const nama = document.createElement('span');
            nama.className = 'block text-xs font-semibold text-slate-800 dark:text-slate-100 truncate';
            nama.textContent = o.nama;
            teks.appendChild(nama);
            const sub = document.createElement('span');
            sub.className = 'block text-[11px] text-slate-400';
            sub.textContent = tipe === 'bahan_baku_kritis'
                ? 'Stok ' + Number(o.stok).toLocaleString('id-ID') + ' ' + (o.satuan || '')
                : (o.harga !== undefined ? rupiah(o.harga) : '');
            if (sub.textContent) teks.appendChild(sub);

            baris.appendChild(cek);
            baris.appendChild(teks);

            let qty = null;
            if (LABEL_QTY[tipe]) {
                const bungkus = document.createElement('span');
                bungkus.className = 'flex items-center gap-1 shrink-0';
                qty = document.createElement('input');
                qty.type = 'number';
                qty.min = '1';
                qty.max = '999';
                qty.className = 'w-14 px-2 py-1 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs text-slate-900 dark:text-white';
                qty.value = String(pilih[o.id] || 1);
                qty.disabled = !cek.checked;
                const ket = document.createElement('span');
                ket.className = 'text-[10px] text-slate-400';
                ket.textContent = LABEL_QTY[tipe];
                bungkus.appendChild(qty);
                bungkus.appendChild(ket);
                baris.appendChild(bungkus);

                qty.addEventListener('click', (e) => e.stopPropagation());
                qty.addEventListener('input', () => {
                    const v = Math.max(1, Math.min(999, parseInt(qty.value, 10) || 1));
                    if (Object.prototype.hasOwnProperty.call(pilih, o.id)) pilih[o.id] = v;
                    perbaruiContoh();
                });
            }

            cek.addEventListener('change', () => {
                if (cek.checked) pilih[o.id] = qty ? Math.max(1, parseInt(qty.value, 10) || 1) : 1;
                else delete pilih[o.id];
                if (qty) qty.disabled = !cek.checked;
                infoTarget();
                perbaruiContoh();
            });

            kotak.appendChild(baris);
        });

        if (!kotak.children.length) {
            const nihil = document.createElement('p');
            nihil.className = 'p-4 text-xs text-slate-500 dark:text-slate-400';
            nihil.textContent = 'Tidak ada yang cocok dengan pencarian.';
            kotak.appendChild(nihil);
        }
    }

    function infoTarget() {
        const n = Object.keys(pilih).length;
        $('dk-target-info').textContent = n ? n + ' dipilih' : 'Belum ada yang dipilih.';
    }

    // ---------- contoh hasil
    function hemat(harga, j, nilai) {
        if (j === 'persen') return Math.min(harga, Math.round(harga * Math.min(100, nilai) / 100));
        if (j === 'nominal') return Math.min(harga, nilai);
        return Math.max(0, harga - nilai);
    }

    function perbaruiContoh() {
        const el = $('dk-contoh');
        const nilai = nilaiAngka();
        const ids = Object.keys(pilih).map(Number);
        el.textContent = '';

        if (!ids.length || nilai <= 0) { el.className = 'hidden'; return; }

        let teks = '';
        const produk = (cfg.opsi && cfg.opsi.produk) || [];
        const cari = (id) => produk.find((p) => p.id === id);

        if (tipe === 'paket_harga') {
            let normal = 0;
            let porsi = 0;
            ids.forEach((id) => { const p = cari(id); if (p) { normal += p.harga * pilih[id]; porsi += pilih[id]; } });
            if (porsi < 2) teks = 'Paket harus berisi minimal 2 porsi.';
            else if (nilai >= normal) teks = 'Harga paket ' + rupiah(nilai) + ' belum lebih murah dari harga normal ' + rupiah(normal) + '.';
            else teks = 'Harga normal ' + rupiah(normal) + ' menjadi ' + rupiah(nilai) + ': pelanggan hemat ' + rupiah(normal - nilai) + ' tiap paket.';
        } else if (tipe === 'potongan_produk') {
            const p = cari(ids[0]);
            if (p) teks = 'Contoh: ' + p.nama + ' ' + rupiah(p.harga) + ' menjadi ' + rupiah(p.harga - hemat(p.harga, jenisAktif(), nilai)) + ' per porsi.';
        } else {
            teks = 'Setiap porsi menu yang memakai bahan terpilih ' + (jenisAktif() === 'persen' ? 'dipotong ' + nilai + '%.' : jenisAktif() === 'nominal' ? 'dipotong ' + rupiah(nilai) + '.' : 'menjadi ' + rupiah(nilai) + '.');
        }

        if (!teks) { el.className = 'hidden'; return; }
        el.textContent = teks;
        el.className = 'p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900 text-xs text-indigo-800 dark:text-indigo-200';
    }

    // ---------- hari
    window.pilihHari = function (daftar) {
        document.querySelectorAll('.dk-hari-cek').forEach((c) => { c.checked = daftar.indexOf(Number(c.value)) !== -1; });
    };

    // ---------- buka / tutup
    window.bukaDiskon = function (jenisBaru, data) {
        if (!$('modal-diskon')) return;
        tipe = data ? data.tipe : jenisBaru;
        pilih = {};
        (data ? data.item : []).forEach((i) => { pilih[i.id] = i.qty; });

        $('dk-id').value = data ? String(data.id) : '';
        $('dk-tipe').value = tipe;
        $('dk-judul').textContent = (data ? 'Ubah promo' : 'Promo baru') + ': ' + ((cfg.jenis && cfg.jenis[tipe]) ? cfg.jenis[tipe].judul : '');
        $('dk-bantuan').textContent = BANTUAN[tipe] || '';
        $('dk-target-label').textContent = LABEL_TARGET[tipe] || 'Target';
        $('dk-nama').value = data ? data.nama : '';
        $('dk-cari').value = '';
        $('dk-jenis').value = data && tipe !== 'paket_harga' ? data.jenis : 'persen';
        aturLabelNilai();   // pilih mode (persen / rupiah) SEBELUM mengisi nilai agar tampil sesuai jenisnya
        $('dk-nilai').value = data ? String(data.nilai) : '';
        $('dk-mulai').value = data ? data.mulai : '';
        $('dk-selesai').value = data ? data.selesai : '';
        $('dk-khusus').checked = !!(data && data.khusus);
        $('dk-poin-tukar').value = data && data.poin_tukar ? String(data.poin_tukar) : '0';
        window.pilihHari(data ? data.hari : []);
        pesanForm('', false);
        aturLabelNilai();
        renderTarget();
        infoTarget();
        perbaruiContoh();

        const m = $('modal-diskon');
        m.classList.remove('hidden');
        m.classList.add('flex');
        $('dk-nama').focus();
    };

    window.tutupDiskon = function () {
        const m = $('modal-diskon');
        if (!m) return;
        m.classList.add('hidden');
        m.classList.remove('flex');
    };

    // ---------- simpan
    const form = $('form-diskon');
    if (form) {
        $('dk-jenis').addEventListener('change', () => { aturLabelNilai(); perbaruiContoh(); });
        $('dk-nilai').addEventListener('input', perbaruiContoh);
        $('dk-cari').addEventListener('input', renderTarget);

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (sibuk) return;

            const ids = Object.keys(pilih).map(Number);
            if (!$('dk-nama').value.trim()) { pesanForm('Nama promo wajib diisi.', true); return; }
            if (!ids.length) { pesanForm('Pilih minimal satu target promo.', true); return; }
            if (nilaiAngka() <= 0) { pesanForm('Isi nilai potongan.', true); return; }

            const fd = new FormData();
            fd.append('aksi', 'simpan');
            fd.append('id', $('dk-id').value);
            fd.append('nama_diskon', $('dk-nama').value.trim());
            fd.append('tipe_diskon', tipe);
            fd.append('jenis_potongan', jenisAktif());
            fd.append('nilai_potongan', String(nilaiAngka()));
            fd.append('waktu_mulai', $('dk-mulai').value);
            fd.append('waktu_selesai', $('dk-selesai').value);
            fd.append('khusus_member', $('dk-khusus').checked ? '1' : '0');
            fd.append('poin_tukar', String(Math.max(0, Math.floor(Number($('dk-poin-tukar').value) || 0))));
            document.querySelectorAll('.dk-hari-cek:checked').forEach((c) => fd.append('hari[]', c.value));
            fd.append('item_json', JSON.stringify(ids.map((id) => ({ id: id, qty: pilih[id] || 1 }))));

            sibuk = true;
            $('dk-simpan').disabled = true;
            try {
                const hasil = await kirim(fd);
                if (hasil.ok) {
                    pesanForm(hasil.pesan || 'Tersimpan.', false);
                    setTimeout(() => window.location.reload(), 600);
                    return;
                }
                pesanForm(hasil.pesan || 'Gagal menyimpan.', true);
            } catch (err) {
                pesanForm('Koneksi bermasalah. Coba lagi.', true);
            }
            sibuk = false;
            $('dk-simpan').disabled = false;
        });
    }

    // ---------- nyalakan / matikan / hapus
    window.aktifkanDiskon = async function (id, nyala) {
        const fd = new FormData();
        fd.append('aksi', 'aktif');
        fd.append('id', String(id));
        fd.append('aktif', String(nyala));
        try {
            const hasil = await kirim(fd);
            if (hasil.ok) { window.location.reload(); return; }
            toast(hasil.pesan || 'Gagal mengubah status.', true);
        } catch (err) {
            toast('Koneksi bermasalah. Coba lagi.', true);
        }
    };

    window.hapusDiskon = async function (id, nama) {
        if (!window.confirm('Hapus promo "' + nama + '"? Promo yang sudah pernah dipakai tidak bisa dihapus (cukup dimatikan).')) return;
        const fd = new FormData();
        fd.append('aksi', 'hapus');
        fd.append('id', String(id));
        try {
            const hasil = await kirim(fd);
            if (hasil.ok) { window.location.reload(); return; }
            toast(hasil.pesan || 'Gagal menghapus.', true);
        } catch (err) {
            toast('Koneksi bermasalah. Coba lagi.', true);
        }
    };

    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') window.tutupDiskon(); });
})();
