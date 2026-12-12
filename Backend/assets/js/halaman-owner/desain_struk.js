// assets/js/halaman-owner/desain_struk.js
// Halaman Desain Struk (pages/halaman-owner/halaman-toko/transaksi/desain_struk.php): pratinjau langsung memakai assets/js/umum/struk.js (kode
// cetak yang sama), gaya siap pakai, simpan dan kembalikan ke bawaan. Simpan lewat process/transaksi/desain_struk_process.php; aturan, batas, dan
// hak akses diputuskan SERVER. Teks dari pengguna hanya masuk ke pratinjau lewat esc() di struk.js (tanpa innerHTML mentah).
(function () {
    'use strict';

    const cfg = window.DESAIN_STRUK_CFG || {};
    const $ = (id) => document.getElementById(id);
    const form = $('form-desain');
    const TOGGLE = ['tampil_logo', 'tampil_nama_toko', 'tampil_alamat', 'tampil_telepon', 'tampil_pelanggan', 'tampil_antrian', 'tampil_kasir', 'tampil_metode', 'tampil_catatan', 'tampil_hemat'];
    const SELECT = { lebar_kertas: 'ds-lebar', ukuran_huruf: 'ds-huruf', perataan: 'ds-rata', gaya_garis: 'ds-garis' };

    let kotor = false;
    let timerPratinjau = null;
    let sibuk = false;

    // ---------- toast
    let timerToast = null;
    function toast(teks, galat) {
        const el = $('dsToast');
        if (!el) return;
        $('dsToastPesan').textContent = teks;
        $('dsToastIkon').className = 'fa-solid ' + (galat ? 'fa-circle-exclamation text-rose-400' : 'fa-circle-check text-emerald-400');
        el.classList.remove('-translate-y-[200%]');
        clearTimeout(timerToast);
        timerToast = setTimeout(() => el.classList.add('-translate-y-[200%]'), 3200);
    }

    // ---------- baca / tulis formulir
    function bacaDesain() {
        const d = {};
        TOGGLE.forEach((k) => {
            const c = form.elements[k];
            d[k] = c && c.checked && !c.disabled ? 1 : 0;
        });
        d.judul = $('ds-judul').value.trim();
        d.teks_atas = $('ds-atas').value;
        d.teks_bawah = $('ds-bawah').value;
        Object.keys(SELECT).forEach((k) => { d[k] = $(SELECT[k]).value; });
        return d;
    }

    function isiFormulir(d) {
        TOGGLE.forEach((k) => {
            const c = form.elements[k];
            if (c && !c.disabled) c.checked = !!Number(d[k]);
        });
        $('ds-judul').value = d.judul || '';
        $('ds-atas').value = d.teks_atas || '';
        $('ds-bawah').value = d.teks_bawah || '';
        Object.keys(SELECT).forEach((k) => { if (d[k]) $(SELECT[k]).value = d[k]; });
    }

    // ---------- data contoh
    function dataContoh(d) {
        const sekarang = new Date();
        const dua = (n) => String(n).padStart(2, '0');
        const items = [
            { nama_produk: 'Nasi Goreng Spesial', jumlah: 2, harga_satuan: 30000, diskon: 6000, subtotal: 54000, catatan_item: 'Tidak pedas' },
            { nama_produk: 'Es Teh Manis', jumlah: 1, harga_satuan: 8000, diskon: 0, subtotal: 8000, catatan_item: '' },
            { nama_produk: 'Kerupuk', jumlah: 1, harga_satuan: 5000, diskon: 0, subtotal: 5000, catatan_item: '' }
        ];
        const total = items.reduce((s, i) => s + i.subtotal, 0);

        return {
            toko: cfg.toko.nama || 'Nama Toko Anda',
            alamat: cfg.toko.alamat || 'Jl. Contoh No. 1, Bandung',
            telepon_toko: cfg.toko.telepon || '022-1234567',
            logo: cfg.logo || '',
            kasir: cfg.kasir || 'Kasir',
            invoice: 'INV-' + sekarang.getFullYear() + dua(sekarang.getMonth() + 1) + dua(sekarang.getDate()) + '-000123',
            antrian: 12,
            pelanggan: 'Budi',
            telepon: '0812-3456-7890',
            tanggal: sekarang.getFullYear() + '-' + dua(sekarang.getMonth() + 1) + '-' + dua(sekarang.getDate()) + ' ' + dua(sekarang.getHours()) + ':' + dua(sekarang.getMinutes()),
            total: total,
            bayar: 100000,
            kembalian: 100000 - total,
            akun: 'Tunai',
            items: items,
            desain: d
        };
    }

    // ---------- pratinjau
    function gambarPratinjau() {
        const d = bacaDesain();
        const bingkai = $('ds-pratinjau');
        const mm = d.lebar_kertas === '58' ? '58mm' : '80mm';

        bingkai.style.width = mm;
        $('ds-ukuran').textContent = d.lebar_kertas + ' mm';
        bingkai.onload = function () {
            try {
                const dok = bingkai.contentDocument;
                if (dok && dok.body) bingkai.style.height = Math.max(dok.documentElement.scrollHeight, dok.body.scrollHeight) + 8 + 'px';
            } catch (e) { /* iframe tanpa akses: biarkan tinggi minimum */ }
        };
        bingkai.srcdoc = window.RinfisStruk.html(dataContoh(d));
    }

    function jadwalkanPratinjau() {
        clearTimeout(timerPratinjau);
        timerPratinjau = setTimeout(gambarPratinjau, 120);
    }

    function tandaiKotor() {
        kotor = true;
        $('ds-status').textContent = 'Belum disimpan';
        $('ds-status').className = 'text-xs font-semibold text-amber-600';
        jadwalkanPratinjau();
    }

    // ---------- gaya siap pakai
    const GAYA = {
        ringkas: { tampil_logo: 0, tampil_nama_toko: 1, tampil_alamat: 0, tampil_telepon: 0, tampil_pelanggan: 0, tampil_antrian: 1, tampil_kasir: 0, tampil_metode: 0, tampil_catatan: 0, tampil_hemat: 0,
                   judul: '', teks_atas: '', teks_bawah: 'Terima kasih', lebar_kertas: '58', ukuran_huruf: 'kecil', perataan: 'tengah', gaya_garis: 'putus' },
        standar: { tampil_logo: 1, tampil_nama_toko: 1, tampil_alamat: 1, tampil_telepon: 1, tampil_pelanggan: 1, tampil_antrian: 1, tampil_kasir: 1, tampil_metode: 1, tampil_catatan: 1, tampil_hemat: 1,
                   judul: 'Struk Pembayaran', teks_atas: '', teks_bawah: 'Terima kasih', lebar_kertas: '80', ukuran_huruf: 'normal', perataan: 'tengah', gaya_garis: 'putus' },
        lengkap: { tampil_logo: 1, tampil_nama_toko: 1, tampil_alamat: 1, tampil_telepon: 1, tampil_pelanggan: 1, tampil_antrian: 1, tampil_kasir: 1, tampil_metode: 1, tampil_catatan: 1, tampil_hemat: 1,
                   judul: 'Struk Pembayaran', teks_atas: 'Selamat menikmati!', teks_bawah: 'Terima kasih sudah berkunjung.\nSimpan struk ini sebagai bukti pembayaran.', lebar_kertas: '80', ukuran_huruf: 'besar', perataan: 'tengah', gaya_garis: 'solid' }
    };

    document.querySelectorAll('.gaya-tombol').forEach((tombol) => {
        tombol.addEventListener('click', () => {
            const g = GAYA[tombol.getAttribute('data-gaya')];
            if (!g) return;
            isiFormulir(g);
            tandaiKotor();
        });
    });

    // ---------- simpan / reset
    async function kirim(fd) {
        fd.append('csrf_token', cfg.csrf);
        fd.append('toko_id', String(cfg.tokoId));
        const res = await fetch(cfg.endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
        return res.json();
    }

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (sibuk) return;
        const d = bacaDesain();
        const fd = new FormData();
        fd.append('aksi', 'simpan');
        TOGGLE.forEach((k) => fd.append(k, String(d[k])));
        ['judul', 'teks_atas', 'teks_bawah'].forEach((k) => fd.append(k, d[k]));
        Object.keys(SELECT).forEach((k) => fd.append(k, d[k]));

        sibuk = true;
        $('ds-simpan').disabled = true;
        try {
            const hasil = await kirim(fd);
            toast(hasil.pesan || (hasil.ok ? 'Tersimpan.' : 'Gagal menyimpan.'), !hasil.ok);
            if (hasil.ok) {
                kotor = false;
                $('ds-status').textContent = 'Tersimpan';
                $('ds-status').className = 'text-xs font-semibold text-emerald-600';
            }
        } catch (err) {
            toast('Koneksi bermasalah. Coba lagi.', true);
        }
        sibuk = false;
        $('ds-simpan').disabled = false;
    });

    $('ds-reset').addEventListener('click', async () => {
        if (!window.confirm('Kembalikan desain struk toko ini ke bawaan?')) return;
        const fd = new FormData();
        fd.append('aksi', 'reset');
        try {
            const hasil = await kirim(fd);
            if (hasil.ok) { window.location.reload(); return; }
            toast(hasil.pesan || 'Gagal mengembalikan.', true);
        } catch (err) {
            toast('Koneksi bermasalah. Coba lagi.', true);
        }
    });

    // ---------- cetak / unduh contoh
    $('ds-cetak').addEventListener('click', () => {
        if (!window.RinfisStruk.cetak(dataContoh(bacaDesain()))) {
            toast('Jendela cetak diblokir browser. Izinkan pop-up untuk situs ini.', true);
        }
    });

    $('ds-png').addEventListener('click', () => {
        window.RinfisStruk.unduhPNG(dataContoh(bacaDesain()), 'contoh-struk').catch(() => toast('Gagal membuat gambar struk.', true));
    });

    form.addEventListener('input', tandaiKotor);
    form.addEventListener('change', tandaiKotor);
    window.addEventListener('beforeunload', (e) => { if (kotor) { e.preventDefault(); e.returnValue = ''; } });

    gambarPratinjau();
})();
