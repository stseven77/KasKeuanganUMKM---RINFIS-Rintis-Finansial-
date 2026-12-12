/*
| assets/js/umum/struk.js
|
| Struk pembayaran: dipakai Kasir (cetak), Riwayat Transaksi (cetak / unduh), halaman pelanggan (struk digital: unduh PNG), dan halaman
| Desain Struk (pratinjau + cetak contoh). Bentuk data struk sama dengan PembayaranService::struk():
|   { toko, alamat, telepon_toko, logo, kasir, invoice, antrian, pelanggan, telepon, tanggal, total, bayar, kembalian, akun, jenis_akun,
|     desain: { tampil_logo, tampil_nama_toko, tampil_alamat, tampil_telepon, tampil_pelanggan, tampil_antrian, tampil_kasir, tampil_metode,
|               tampil_catatan, tampil_hemat, judul, teks_atas, teks_bawah, lebar_kertas, ukuran_huruf, perataan, gaya_garis },
|     items: [{ nama_produk, jumlah, harga_satuan, diskon, subtotal, catatan_item }] }
| (26-11-2026: alamat, telepon_toko, logo, kasir, desain ditambahkan; semuanya OPSIONAL: tanpa `desain` struk tampil seperti bawaan toko,
|  dan tanpa logo / alamat bagian itu dilewati.)
| Tidak butuh pustaka luar: PNG digambar di <canvas>.
*/
(function (global) {
    'use strict';

    // Alamat dasar proyek diambil dari alamat skrip ini (…/assets/js/umum/struk.js) agar logo di upload-foto/foto-logo/ ketemu di semua halaman.
    const SKRIP = (document.currentScript && document.currentScript.src) || '';
    const BASIS = SKRIP.replace(/\/assets\/js\/umum\/struk\.js.*$/, '');

    const BAWAAN = {
        tampil_logo: 1, tampil_nama_toko: 1, tampil_alamat: 1, tampil_telepon: 1, tampil_pelanggan: 1, tampil_antrian: 1,
        tampil_kasir: 1, tampil_metode: 1, tampil_catatan: 1, tampil_hemat: 1,
        judul: 'Struk Pembayaran', teks_atas: '', teks_bawah: 'Terima kasih',
        lebar_kertas: '80', ukuran_huruf: 'normal', perataan: 'tengah', gaya_garis: 'putus'
    };

    const rp = (n) => 'Rp ' + Number(n || 0).toLocaleString('id-ID');

    const esc = (v) => String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');

    const aktif = (v) => v === true || v === 1 || v === '1';

    /** Desain efektif: bawaan + pengaturan toko (nilai tak dikenal diabaikan). */
    function desainDari(t) {
        const d = Object.assign({}, BAWAAN, (t && t.desain) || {});
        if (['58', '80'].indexOf(String(d.lebar_kertas)) === -1) d.lebar_kertas = '80';
        d.lebar_kertas = String(d.lebar_kertas);
        if (['kecil', 'normal', 'besar'].indexOf(d.ukuran_huruf) === -1) d.ukuran_huruf = 'normal';
        if (['tengah', 'kiri'].indexOf(d.perataan) === -1) d.perataan = 'tengah';
        if (['putus', 'solid', 'titik'].indexOf(d.gaya_garis) === -1) d.gaya_garis = 'putus';
        return d;
    }

    function logoUrl(t, d) {
        return (aktif(d.tampil_logo) && t.logo) ? BASIS + '/upload-foto/foto-logo/' + encodeURIComponent(t.logo) : '';
    }

    function totalHemat(t) {
        return (t.items || []).reduce((s, i) => s + (Number(i.diskon) || 0), 0);
    }

    /** Metode bayar di struk: "Tunai" atau "Non tunai" (bukan nama akun). Kosong bila belum ada akun pembayaran. */
    function metodeBayar(t) {
        if (t.jenis_akun === 'tunai') return 'Tunai';

        return (t.jenis_akun || t.akun) ? 'Non tunai' : '';
    }

    function barisTeks(teks) {
        return String(teks || '').split(/\r?\n/).map((x) => x.trim()).filter((x) => x !== '');
    }

    /** Daftar baris struk (dipakai gambar PNG): { t: teks kiri, r: teks kanan, gaya } */
    function susunBaris(t, d) {
        const b = [];
        const garis = () => b.push({ garis: true });
        const rataTengah = d.perataan === 'tengah';

        if (logoUrl(t, d)) b.push({ logo: true, tengah: rataTengah });
        if (aktif(d.tampil_nama_toko)) b.push({ t: t.toko || 'STRUK PEMBAYARAN', tengah: rataTengah, tebal: true, besar: true });
        barisTeks(d.teks_atas).forEach((x) => b.push({ t: x, tengah: rataTengah, kecil: true }));
        if (aktif(d.tampil_alamat) && t.alamat) b.push({ t: t.alamat, tengah: rataTengah, kecil: true });
        if (aktif(d.tampil_telepon) && t.telepon_toko) b.push({ t: 'Telp ' + t.telepon_toko, tengah: rataTengah, kecil: true });
        if (d.judul) b.push({ t: d.judul, tengah: rataTengah, kecil: true, tebal: true });
        garis();
        b.push({ t: 'Invoice', r: t.invoice });
        b.push({ t: 'Tanggal', r: t.tanggal });
        if (aktif(d.tampil_pelanggan)) {
            b.push({ t: 'Pelanggan', r: t.pelanggan });
            if (t.telepon) b.push({ t: 'Telepon', r: t.telepon });
        }
        if (aktif(d.tampil_kasir) && t.kasir) b.push({ t: 'Kasir', r: t.kasir });
        if (aktif(d.tampil_antrian)) b.push({ t: 'ANTREAN #' + t.antrian, tengah: true, tebal: true, besar: true });
        garis();

        (t.items || []).forEach((i) => {
            b.push({ t: i.nama_produk, tebal: true });
            b.push({ t: i.jumlah + ' x ' + rp(i.harga_satuan), r: rp(i.jumlah * i.harga_satuan), kecil: true });
            if (Number(i.diskon) > 0) b.push({ t: 'Diskon', r: '-' + rp(i.diskon), kecil: true });
            if (aktif(d.tampil_catatan) && i.catatan_item) b.push({ t: 'Catatan: ' + i.catatan_item, kecil: true, abu: true });
        });

        garis();
        b.push({ t: 'Total', r: rp(t.total), tebal: true });
        b.push({ t: 'Bayar', r: rp(t.bayar) });
        b.push({ t: 'Kembalian', r: rp(t.kembalian) });
        if (aktif(d.tampil_metode) && metodeBayar(t)) b.push({ t: 'Metode', r: metodeBayar(t) });
        if (aktif(d.tampil_hemat) && totalHemat(t) > 0) b.push({ t: 'Anda hemat', r: rp(totalHemat(t)), tebal: true });
        garis();
        barisTeks(d.teks_bawah).forEach((x) => b.push({ t: x, tengah: rataTengah, kecil: false }));

        return b;
    }

    /** Pecah teks panjang menjadi beberapa baris sesuai lebar kanvas. */
    function bungkus(ctx, teks, lebar) {
        const kata = String(teks).split(/\s+/);
        const hasil = [];
        let baris = '';

        kata.forEach((k) => {
            const coba = baris ? baris + ' ' + k : k;

            if (ctx.measureText(coba).width <= lebar || !baris) {
                baris = coba;
            } else {
                hasil.push(baris);
                baris = k;
            }
        });

        if (baris) hasil.push(baris);

        return hasil.length ? hasil : [''];
    }

    /** Muat gambar logo (Promise -> Image atau null bila tidak ada / gagal dimuat). */
    function muatLogo(t) {
        const url = logoUrl(t, desainDari(t));

        return new Promise((selesai) => {
            if (!url) { selesai(null); return; }
            const im = new Image();
            im.onload = () => selesai(im);
            im.onerror = () => selesai(null);
            im.src = url;
        });
    }

    /** Gambar struk ke <canvas> dan kembalikan canvas-nya. $logo: Image hasil muatLogo (opsional). */
    function gambar(t, logo) {
        const d = desainDari(t);
        const lebar = d.lebar_kertas === '58' ? 320 : 420;
        const pad = d.lebar_kertas === '58' ? 18 : 24;
        const dalam = lebar - pad * 2;
        const skala = 2;
        const faktor = d.ukuran_huruf === 'kecil' ? 0.86 : d.ukuran_huruf === 'besar' ? 1.15 : 1;
        const baris = susunBaris(t, d).filter((x) => !x.logo || logo);

        const ukur = document.createElement('canvas').getContext('2d');
        const ukuranFont = (b) => Math.round((b.besar ? 20 : b.kecil ? 12 : 14) * faktor);
        const font = (b) => (b.tebal ? '700 ' : '400 ') + ukuranFont(b) + 'px "Courier New", monospace';
        let tinggi = pad * 2;
        const tata = [];

        baris.forEach((b) => {
            if (b.garis) {
                tata.push({ b, h: 16, bagian: [] });
                tinggi += 16;
                return;
            }

            if (b.logo) {
                const maksLebar = dalam * 0.6;
                const maksTinggi = 90;
                const rasio = Math.min(maksLebar / logo.width, maksTinggi / logo.height, 1);
                const w = logo.width * rasio;
                const h = logo.height * rasio;
                tata.push({ b, h: h + 10, lw: w, lh: h, bagian: [] });
                tinggi += h + 10;
                return;
            }

            ukur.font = font(b);
            const kiriMaks = b.r ? dalam * 0.55 : dalam;
            const bagian = bungkus(ukur, b.t, kiriMaks);
            const lh = Math.round((b.besar ? 28 : b.kecil ? 17 : 21) * faktor);
            tata.push({ b, h: lh * bagian.length, lh, bagian });
            tinggi += lh * bagian.length;
        });

        const kanvas = document.createElement('canvas');
        kanvas.width = lebar * skala;
        kanvas.height = tinggi * skala;

        const ctx = kanvas.getContext('2d');
        ctx.scale(skala, skala);
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, lebar, tinggi);
        ctx.textBaseline = 'top';

        let y = pad;

        tata.forEach((x) => {
            if (x.b.garis) {
                ctx.strokeStyle = '#94a3b8';
                ctx.lineWidth = d.gaya_garis === 'solid' ? 1.2 : 1;
                ctx.setLineDash(d.gaya_garis === 'solid' ? [] : d.gaya_garis === 'titik' ? [1, 3] : [4, 4]);
                ctx.beginPath();
                ctx.moveTo(pad, y + 8);
                ctx.lineTo(lebar - pad, y + 8);
                ctx.stroke();
                y += x.h;
                return;
            }

            if (x.b.logo) {
                const px = x.b.tengah ? (lebar - x.lw) / 2 : pad;
                ctx.drawImage(logo, px, y, x.lw, x.lh);
                y += x.h;
                return;
            }

            ctx.font = font(x.b);
            ctx.fillStyle = x.b.abu ? '#64748b' : '#0f172a';

            x.bagian.forEach((teks, i) => {
                if (x.b.tengah) {
                    ctx.textAlign = 'center';
                    ctx.fillText(teks, lebar / 2, y + i * x.lh);
                } else {
                    ctx.textAlign = 'left';
                    ctx.fillText(teks, pad, y + i * x.lh);
                }
            });

            if (x.b.r) {
                ctx.textAlign = 'right';
                ctx.fillText(String(x.b.r), lebar - pad, y);
            }

            y += x.h;
        });

        return kanvas;
    }

    /** Unduh struk sebagai berkas PNG (menunggu logo selesai dimuat bila ada). */
    function unduhPNG(t, nama) {
        return muatLogo(t).then((logo) => {
            const kanvas = gambar(t, logo);
            const berkas = (nama || 'struk-' + String(t.invoice || 'rinfis')).replace(/[^A-Za-z0-9._-]+/g, '_') + '.png';

            const simpan = (url, bersihkan) => {
                const a = document.createElement('a');
                a.href = url;
                a.download = berkas;
                document.body.appendChild(a);
                a.click();
                a.remove();
                if (bersihkan) setTimeout(() => URL.revokeObjectURL(url), 2000);
            };

            if (kanvas.toBlob) {
                kanvas.toBlob((blob) => (blob ? simpan(URL.createObjectURL(blob), true) : simpan(kanvas.toDataURL('image/png'), false)), 'image/png');
            } else {
                simpan(kanvas.toDataURL('image/png'), false);
            }
        });
    }

    /**
     * HTML struk untuk dicetak / pratinjau, mengikuti desain toko. $opsi.cetak = true menambahkan perintah cetak otomatis setelah semua
     * gambar (logo) selesai dimuat; tanpa itu (pratinjau di halaman Desain Struk) hanya tampilan.
     */
    function html(t, opsi) {
        const d = desainDari(t);
        const mm = d.lebar_kertas === '58' ? 58 : 80;
        const dasar = (d.ukuran_huruf === 'kecil' ? 11 : d.ukuran_huruf === 'besar' ? 14 : 12.5);
        const rata = d.perataan === 'tengah' ? 'center' : 'left';
        const garis = d.gaya_garis === 'solid' ? 'solid' : d.gaya_garis === 'titik' ? 'dotted' : 'dashed';
        const url = logoUrl(t, d);

        const items = (t.items || []).map((i) => (
            '<div class="item"><div class="nm">' + esc(i.nama_produk) + '</div>' +
            '<div class="row"><span>' + esc(i.jumlah) + ' x ' + rp(i.harga_satuan) + '</span><b>' + rp(i.jumlah * i.harga_satuan) + '</b></div>' +
            (Number(i.diskon) > 0 ? '<div class="row dsk"><span>Diskon</span><b>-' + rp(i.diskon) + '</b></div>' : '') +
            (aktif(d.tampil_catatan) && i.catatan_item ? '<div class="cat">Catatan: ' + esc(i.catatan_item) + '</div>' : '') + '</div>'
        )).join('');

        const kepala =
            (url ? '<div class="lg"><img src="' + esc(url) + '" alt=""></div>' : '') +
            (aktif(d.tampil_nama_toko) ? '<div class="t">' + esc(t.toko || 'STRUK PEMBAYARAN') + '</div>' : '') +
            barisTeks(d.teks_atas).map((x) => '<div class="s">' + esc(x) + '</div>').join('') +
            (aktif(d.tampil_alamat) && t.alamat ? '<div class="s">' + esc(t.alamat) + '</div>' : '') +
            (aktif(d.tampil_telepon) && t.telepon_toko ? '<div class="s">Telp ' + esc(t.telepon_toko) + '</div>' : '') +
            (d.judul ? '<div class="s jd">' + esc(d.judul) + '</div>' : '');

        const info =
            '<div class="row"><span>Invoice</span><b>' + esc(t.invoice) + '</b></div>' +
            '<div class="row"><span>Tanggal</span><b>' + esc(t.tanggal) + '</b></div>' +
            (aktif(d.tampil_pelanggan) ? '<div class="row"><span>Pelanggan</span><b>' + esc(t.pelanggan) + '</b></div>' +
                (t.telepon ? '<div class="row"><span>Telepon</span><b>' + esc(t.telepon) + '</b></div>' : '') : '') +
            (aktif(d.tampil_kasir) && t.kasir ? '<div class="row"><span>Kasir</span><b>' + esc(t.kasir) + '</b></div>' : '');

        const hemat = totalHemat(t);
        const cetakOtomatis = opsi && opsi.cetak
            ? '<script>window.addEventListener("load",function(){setTimeout(function(){window.focus();window.print();},150)});<\/script>'
            : '';

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' + esc(t.invoice) + '</title><style>' +
            '@page{size:' + mm + 'mm auto;margin:0}*{box-sizing:border-box}' +
            'body{font-family:Arial,Helvetica,sans-serif;width:' + mm + 'mm;margin:0 auto;padding:4mm;color:#111;font-size:' + dasar + 'px}' +
            '.k{text-align:' + rata + '}.lg{margin-bottom:6px}.lg img{max-width:60%;max-height:24mm;object-fit:contain}' +
            '.t{font-size:' + (dasar + 6) + 'px;font-weight:700;margin-bottom:3px}.s{font-size:' + (dasar - 1) + 'px;color:#555;margin-bottom:2px}.jd{font-weight:700;color:#222;margin-top:4px}' +
            '.l{border-top:1px ' + garis + ' #000;margin:9px 0}.q{text-align:center;font-size:' + (dasar + 14) + 'px;font-weight:800;margin:10px 0}' +
            '.item{margin-bottom:9px}.nm{font-weight:700;margin-bottom:2px}.row{display:flex;justify-content:space-between;gap:10px;margin:3px 0}' +
            '.dsk{color:#047857}.cat{font-size:' + (dasar - 2) + 'px;color:#555;padding-left:8px}.f{margin-top:14px;font-size:' + (dasar - 0.5) + 'px}.f div{margin-bottom:2px}' +
            '</style></head><body>' +
            '<div class="k">' + kepala + '</div><div class="l"></div>' + info +
            (aktif(d.tampil_antrian) ? '<div class="q">ANTREAN #' + esc(t.antrian) + '</div>' : '') + '<div class="l"></div>' + items + '<div class="l"></div>' +
            '<div class="row"><span>Total</span><b>' + rp(t.total) + '</b></div>' +
            '<div class="row"><span>Bayar</span><b>' + rp(t.bayar) + '</b></div>' +
            '<div class="row"><span>Kembalian</span><b>' + rp(t.kembalian) + '</b></div>' +
            (aktif(d.tampil_metode) && metodeBayar(t) ? '<div class="row"><span>Metode</span><b>' + esc(metodeBayar(t)) + '</b></div>' : '') +
            (aktif(d.tampil_hemat) && hemat > 0 ? '<div class="row dsk"><span>Anda hemat</span><b>' + rp(hemat) + '</b></div>' : '') +
            '<div class="l"></div>' +
            '<div class="f k">' + barisTeks(d.teks_bawah).map((x) => '<div>' + esc(x) + '</div>').join('') + '</div>' + cetakOtomatis + '</body></html>';
    }

    /** Buka jendela cetak. @returns {boolean} false bila popup diblokir browser. */
    function cetak(t) {
        const win = window.open('', '_blank', 'width=400,height=700');

        if (!win) return false;

        win.document.open();
        win.document.write(html(t, { cetak: true }));
        win.document.close();

        return true;
    }

    global.RinfisStruk = { html, cetak, gambar, muatLogo, unduhPNG, rupiah: rp, bawaan: BAWAAN, desainDari };
})(window);
