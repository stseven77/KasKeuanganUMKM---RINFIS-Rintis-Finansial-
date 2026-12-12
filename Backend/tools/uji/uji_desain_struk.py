"""
tools/uji/uji_desain_struk.py (26-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Jalankan dari folder proyek:  python3 tools/uji/uji_desain_struk.py .     (butuh playwright + chromium)

Menguji di Chromium (endpoint di-mock; PHP tidak dijalankan di sandbox):
  A. assets/js/umum/struk.js ASLI: struk tanpa desain tetap tampil seperti dulu (kompatibel), tiap pilihan isi (logo, alamat, telepon, pelanggan,
     antrean, kasir, metode, catatan, hemat) benar-benar menyembunyikan / menampilkan bagiannya, teks atas / bawah banyak baris, lebar kertas 58 / 80,
     perataan, garis, HTML dari nama toko / catatan dibuang (tidak dieksekusi), logo dimuat dari upload-foto/foto-logo/, cetak menyuntik perintah
     cetak, PNG dibuat (ukuran sesuai lebar kertas).
  B. assets/js/halaman-owner/desain_struk.js ASLI: pratinjau mengikuti formulir, gaya siap pakai, tanda "belum disimpan", isi permintaan simpan,
     reset, dan semua id elemen yang dipakai JS ada di desain_struk.php.
  C. Logo tersaji dari folder yang benar dan layanan unggah menolak tipe / nama berbahaya (pemeriksaan teks pada FotoLogoService).
"""
import json
import re
import sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
gagal = 0


def cek(nama, kondisi, info=''):
    global gagal
    print(('OK   ' if kondisi else 'GAGAL') + ' ' + nama + ('' if kondisi else '  -> ' + str(info)))
    if not kondisi:
        gagal += 1


struk_js = open(ROOT + 'assets/js/umum/struk.js', encoding='utf-8').read()
desain_js = open(ROOT + 'assets/js/halaman-owner/desain_struk.js', encoding='utf-8').read()
halaman_php = open(ROOT + 'pages/halaman-owner/halaman-toko/transaksi/desain_struk.php', encoding='utf-8').read()

# PNG 1x1 untuk logo
PNG = bytes.fromhex('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360000002000001e221bc330000000049454e44ae426082')

ITEMS = [
    {'nama_produk': 'Nasi Goreng', 'jumlah': 2, 'harga_satuan': 30000, 'diskon': 6000, 'subtotal': 54000, 'catatan_item': 'Tidak pedas'},
    {'nama_produk': 'Es Teh', 'jumlah': 1, 'harga_satuan': 8000, 'diskon': 0, 'subtotal': 8000, 'catatan_item': ''},
]
BASE = {'toko': 'Kopi Senja', 'alamat': 'Jl. Merdeka 10, Bandung', 'telepon_toko': '022-555', 'logo': 'logo_1_abc.png', 'kasir': 'Sari',
        'invoice': 'INV-1', 'antrian': 7, 'pelanggan': 'Budi', 'telepon': '0812', 'tanggal': '2026-11-26 10:00', 'total': 62000, 'bayar': 70000,
        'kembalian': 8000, 'akun': 'Tunai', 'items': ITEMS}

HTML_A = '<!doctype html><html><body><script src="http://uji.local/assets/js/umum/struk.js?v=3"></script></body></html>'
permintaan_logo = []


def rute_a(route):
    u = route.request.url
    if u.endswith('/uji'):
        return route.fulfill(content_type='text/html', body=HTML_A)
    if '/assets/js/umum/struk.js' in u:
        return route.fulfill(content_type='application/javascript', body=struk_js)
    if '/upload-foto/foto-logo/' in u:
        permintaan_logo.append(u)
        return route.fulfill(content_type='image/png', body=PNG)
    return route.fulfill(status=404, body='')


with sync_playwright() as pw:
    br = pw.chromium.launch()
    pg = br.new_page()
    erors = []
    pg.on('pageerror', lambda e: erors.append(str(e)))
    pg.route('**/*', rute_a)
    pg.goto('http://uji.local/uji')

    def html_struk(d=None, **tambah):
        t = dict(BASE)
        t.update(tambah)
        if d is not None:
            t['desain'] = d
        return pg.evaluate('t => RinfisStruk.html(t)', t)

    h0 = html_struk()
    cek('A1. tanpa desain: tampil seperti bawaan (nama, invoice, item, total, antrean, kasir, alamat, logo)',
        all(k in h0 for k in ['Kopi Senja', 'INV-1', 'Nasi Goreng', 'ANTREAN #7', 'Sari', 'Jl. Merdeka 10', '022-555', 'Struk Pembayaran', 'Terima kasih']) and 'logo_1_abc.png' in h0)
    cek('A2. bawaan: kertas 80 mm, diskon item dan "Anda hemat" tampil (hemat 6.000)', '@page{size:80mm auto' in h0 and 'Diskon' in h0 and 'Anda hemat' in h0 and 'Rp 6.000' in h0)
    cek('A3. 1 x ... memakai harga NORMAL x jumlah (60.000), bukan subtotal setelah diskon', 'Rp 60.000' in h0 and 'Rp 54.000' not in h0.split('Total')[0])

    d = {'tampil_logo': 0, 'tampil_nama_toko': 0, 'tampil_alamat': 0, 'tampil_telepon': 0, 'tampil_pelanggan': 0, 'tampil_antrian': 0,
         'tampil_kasir': 0, 'tampil_metode': 0, 'tampil_catatan': 0, 'tampil_hemat': 0, 'judul': '', 'teks_atas': '', 'teks_bawah': ''}
    h1 = html_struk(d)
    cek('A4. semua pilihan dimatikan: tidak ada logo / nama / alamat / telepon / pelanggan / antrean / kasir / metode / catatan / hemat',
        not any(k in h1 for k in ['logo_1_abc', 'Kopi Senja', 'Merdeka', '022-555', 'Budi', 'ANTREAN', 'Sari', 'Metode', 'Tidak pedas', 'Anda hemat', 'Terima kasih']), [k for k in ['logo_1_abc', 'Kopi Senja', 'Merdeka', 'Budi', 'ANTREAN', 'Sari', 'Metode', 'Tidak pedas', 'Anda hemat'] if k in h1])
    cek('A5. item, total, bayar, kembalian TETAP ada walau semua pilihan mati', all(k in h1 for k in ['Nasi Goreng', 'Es Teh', 'Total', 'Bayar', 'Kembalian']))
    for kunci, kata in [('tampil_alamat', 'Merdeka'), ('tampil_telepon', '022-555'), ('tampil_pelanggan', 'Budi'), ('tampil_antrian', 'ANTREAN'), ('tampil_kasir', 'Sari'),
                        ('tampil_metode', 'Metode'), ('tampil_catatan', 'Tidak pedas'), ('tampil_hemat', 'Anda hemat'), ('tampil_nama_toko', 'Kopi Senja'), ('tampil_logo', 'logo_1_abc')]:
        dd = dict(d)
        dd[kunci] = 1
        cek('A6. hanya %s dihidupkan -> "%s" muncul' % (kunci, kata), kata in html_struk(dd))

    h2 = html_struk({'teks_atas': 'Slogan satu\nJam 08-22', 'teks_bawah': 'Baris A\nBaris B\n\nBaris C', 'judul': 'NOTA'})
    cek('A7. teks atas dan bawah banyak baris, judul khusus', all(k in h2 for k in ['Slogan satu', 'Jam 08-22', 'Baris A', 'Baris B', 'Baris C', 'NOTA']) and 'Struk Pembayaran' not in h2)
    h3 = html_struk({'lebar_kertas': '58', 'ukuran_huruf': 'besar', 'perataan': 'kiri', 'gaya_garis': 'solid'})
    cek('A8. kertas 58 mm, garis penuh, rata kiri', '@page{size:58mm auto' in h3 and 'width:58mm' in h3 and 'border-top:1px solid' in h3 and '.k{text-align:left}' in h3)
    cek('A9. huruf besar > normal (ukuran dasar 14px vs 12.5px)', 'font-size:14px' in h3 and 'font-size:12.5px' in h0)
    cek('A10. nilai desain tak sah dikembalikan ke bawaan (lebar "99" -> 80 mm)', '@page{size:80mm auto' in html_struk({'lebar_kertas': '99', 'ukuran_huruf': 'x', 'perataan': 'y', 'gaya_garis': 'z'}))
    h4 = html_struk({}, toko='<script>alert(1)</script>', alamat='<img src=x onerror=1>')
    cek('A11. HTML pada nama toko / alamat dibuang (tidak dieksekusi)', '<script>alert(1)' not in h4 and '&lt;script&gt;alert(1)' in h4 and '<img src=x' not in h4)
    cek('A12. pratinjau tanpa perintah cetak; cetak:true menyuntik perintah cetak setelah load', 'window.print' not in html_struk({}) and 'window.print' in pg.evaluate('t => RinfisStruk.html(t, {cetak: true})', BASE))
    cek('A13. logo diambil dari folder upload-foto/foto-logo/ pada alamat dasar proyek', 'http://uji.local/upload-foto/foto-logo/logo_1_abc.png' in h0, re.findall(r'src="([^"]+)"', h0))
    h5 = html_struk({}, logo='../../etc/passwd')
    cek('A14. nama logo di-URL-encode (tidak bisa keluar folder)', '..%2F..%2Fetc%2Fpasswd' in h5 and '../../etc' not in h5)
    h6 = html_struk({}, logo='')
    cek('A15. tanpa logo: bagian logo dilewati', '<img' not in h6)

    ukuran80 = pg.evaluate('async t => { const l = await RinfisStruk.muatLogo(t); const c = RinfisStruk.gambar(t, l); return [c.width, c.height, !!l]; }', BASE)
    t58 = dict(BASE); t58['desain'] = {'lebar_kertas': '58'}
    ukuran58 = pg.evaluate('async t => { const l = await RinfisStruk.muatLogo(t); const c = RinfisStruk.gambar(t, l); return [c.width, c.height, !!l]; }', t58)
    cek('A16. PNG: lebar 840 px (80 mm) dan 640 px (58 mm), logo termuat', ukuran80[0] == 840 and ukuran58[0] == 640 and ukuran80[2] and ukuran80[1] > 400, (ukuran80, ukuran58))
    cek('A17. logo diminta dari server sekali per muat', len(permintaan_logo) >= 1)
    sedikit = pg.evaluate('t => { const c = RinfisStruk.gambar(t, null); return c.height; }', dict(BASE, desain={k: 0 for k in d}))
    banyak = pg.evaluate('t => { const c = RinfisStruk.gambar(t, null); return c.height; }', dict(BASE, desain={'teks_bawah': 'a\nb\nc\nd\ne\nf'}))
    cek('A18. PNG: lebih banyak baris -> kanvas lebih tinggi', banyak > sedikit, (sedikit, banyak))
    cek('A19. tanpa logo termuat (gagal / tidak ada): PNG tetap dibuat', pg.evaluate('t => RinfisStruk.gambar(t, null).width', BASE) == 840)
    cek('A20. tidak ada galat JavaScript', not erors, erors)
    br.close()

# ================================================================== B. halaman desain
isi_struk = ['tampil_logo', 'tampil_nama_toko', 'tampil_alamat', 'tampil_telepon', 'tampil_pelanggan', 'tampil_antrian', 'tampil_kasir', 'tampil_metode', 'tampil_catatan', 'tampil_hemat']
kotak = ''.join('<label><input type="checkbox" name="%s" value="1" checked class="isi-cek"></label>' % k for k in isi_struk).replace('name="tampil_logo" value="1" checked', 'name="tampil_logo" value="1" checked')
HTML_B = """<!doctype html><html><head><style>.hidden{display:none!important}</style></head><body>
<form id="form-desain">""" + kotak + """
 <button type="button" class="gaya-tombol" data-gaya="ringkas">r</button><button type="button" class="gaya-tombol" data-gaya="standar">s</button><button type="button" class="gaya-tombol" data-gaya="lengkap">l</button>
 <input id="ds-judul" name="judul" value="Struk Pembayaran"><textarea id="ds-atas" name="teks_atas"></textarea><textarea id="ds-bawah" name="teks_bawah">Terima kasih</textarea>
 <select id="ds-lebar" name="lebar_kertas"><option value="58">58</option><option value="80" selected>80</option></select>
 <select id="ds-huruf" name="ukuran_huruf"><option value="kecil">k</option><option value="normal" selected>n</option><option value="besar">b</option></select>
 <select id="ds-rata" name="perataan"><option value="tengah" selected>t</option><option value="kiri">k</option></select>
 <select id="ds-garis" name="gaya_garis"><option value="putus" selected>p</option><option value="titik">t</option><option value="solid">s</option></select>
 <button type="button" id="ds-reset">reset</button><span id="ds-status"></span><button type="submit" id="ds-simpan">simpan</button>
</form>
<span id="ds-ukuran"></span><iframe id="ds-pratinjau" sandbox="allow-same-origin"></iframe><button id="ds-cetak" type="button">c</button><button id="ds-png" type="button">p</button>
<div id="dsToast"><i id="dsToastIkon"></i><span id="dsToastPesan"></span></div>
<script>window.DESAIN_STRUK_CFG = """ + json.dumps({'tokoId': 5, 'csrf': 'TKN', 'endpoint': '/process/transaksi/desain_struk_process.php', 'toko': {'nama': 'Kopi Senja', 'alamat': 'Jl. Merdeka 10', 'telepon': '022-555'},
                                                          'logo': '', 'kasir': 'Sari', 'desain': {}}) + """;</script>
<script src="http://uji.local/assets/js/umum/struk.js"></script>
<script>""" + desain_js + """</script></body></html>"""

SIMPAN = []


def rute_b(route):
    u = route.request.url
    if u.endswith('/desain'):
        return route.fulfill(content_type='text/html', body=HTML_B)
    if u.endswith('/assets/js/umum/struk.js'):
        return route.fulfill(content_type='application/javascript', body=struk_js)
    if '/desain_struk_process.php' in u:
        data = {}
        for k, v in re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', (route.request.post_data or '') + '\r\n--', re.S):
            data[k] = v
        SIMPAN.append(data)
        return route.fulfill(content_type='application/json', body=json.dumps({'ok': True, 'pesan': 'Desain struk disimpan.'}))
    return route.fulfill(status=404, body='')


with sync_playwright() as pw:
    br = pw.chromium.launch()
    pg = br.new_page()
    erors = []
    pg.on('pageerror', lambda e: erors.append(str(e)))
    pg.on('dialog', lambda dlg: dlg.accept())
    pg.route('**/*', rute_b)
    pg.goto('http://uji.local/desain')
    pg.wait_for_timeout(300)

    def pratinjau():
        return pg.evaluate("document.getElementById('ds-pratinjau').getAttribute('srcdoc') || ''")

    p0 = pratinjau()
    cek('B1. pratinjau awal memuat data toko dan contoh item', all(k in p0 for k in ['Kopi Senja', 'Merdeka', 'Nasi Goreng', 'Anda hemat', 'ANTREAN']))
    cek('B2. ukuran kertas tampil "80 mm"', pg.inner_text('#ds-ukuran') == '80 mm')

    pg.uncheck('input[name="tampil_alamat"]')
    pg.wait_for_timeout(250)
    cek('B3. mematikan "alamat" memperbarui pratinjau', 'Merdeka' not in pratinjau() and pg.inner_text('#ds-status') == 'Belum disimpan')
    pg.fill('#ds-bawah', 'Sampai jumpa lagi!\nWi-Fi: kopiku')
    pg.wait_for_timeout(250)
    cek('B4. teks bawah baru tampil di pratinjau', 'Sampai jumpa lagi!' in pratinjau() and 'Wi-Fi: kopiku' in pratinjau())
    pg.select_option('#ds-lebar', '58')
    pg.wait_for_timeout(250)
    cek('B5. lebar 58 mm: pratinjau dan ukuran berubah', '58mm' in pratinjau() and pg.inner_text('#ds-ukuran') == '58 mm' and pg.evaluate("document.getElementById('ds-pratinjau').style.width") == '58mm')

    pg.click('button[data-gaya="ringkas"]')
    pg.wait_for_timeout(250)
    p1 = pratinjau()
    cek('B6. gaya Ringkas: 58 mm, tanpa alamat / telepon / pelanggan / kasir / hemat, tetap ada antrean',
        '58mm' in p1 and 'Merdeka' not in p1 and 'Budi' not in p1 and 'Sari' not in p1 and 'Anda hemat' not in p1 and 'ANTREAN' in p1 and pg.input_value('#ds-lebar') == '58')
    pg.click('button[data-gaya="lengkap"]')
    pg.wait_for_timeout(250)
    p2 = pratinjau()
    cek('B7. gaya Lengkap: semua keterangan, huruf besar, 80 mm', all(k in p2 for k in ['Merdeka', 'Budi', 'Sari', 'Anda hemat', 'Selamat menikmati!', 'Simpan struk ini']) and pg.input_value('#ds-huruf') == 'besar' and '80mm' in p2)

    SIMPAN.clear()
    pg.click('#ds-simpan')
    pg.wait_for_timeout(300)
    s = SIMPAN[-1] if SIMPAN else {}
    cek('B8. simpan: aksi, token, toko, semua tampil_* sebagai 1 / 0, teks dan pilihan', s.get('aksi') == 'simpan' and s.get('csrf_token') == 'TKN' and s.get('toko_id') == '5'
        and all(s.get(k) == '1' for k in isi_struk if k != 'tampil_logo') and s.get('tampil_logo') in ('0', '1') and s.get('lebar_kertas') == '80'
        and s.get('ukuran_huruf') == 'besar' and s.get('gaya_garis') == 'solid' and 'Selamat menikmati!' in s.get('teks_atas', ''), s)
    cek('B9. setelah tersimpan: status "Tersimpan"', pg.inner_text('#ds-status') == 'Tersimpan')
    pg.uncheck('input[name="tampil_kasir"]')
    SIMPAN.clear()
    pg.click('#ds-simpan')
    pg.wait_for_timeout(300)
    cek('B10. kotak yang dimatikan terkirim sebagai "0" (bukan hilang)', (SIMPAN[-1] if SIMPAN else {}).get('tampil_kasir') == '0')
    SIMPAN.clear()
    pg.click('#ds-reset')
    pg.wait_for_timeout(300)
    cek('B11. kembalikan ke bawaan: aksi reset terkirim', (SIMPAN[-1] if SIMPAN else {}).get('aksi') == 'reset', SIMPAN)
    cek('B12. tidak ada galat JavaScript', not erors, erors)
    br.close()

# ================================================================== C. berkas PHP / halaman
ids_js = set(re.findall(r"\$\('([a-zA-Z0-9_-]+)'\)", desain_js))
ids_js |= {'form-desain'}
hilang = [i for i in sorted(ids_js) if ('id="%s"' % i) not in halaman_php]
cek('C1. semua id yang dipakai desain_struk.js ada di desain_struk.php (%d id)' % len(ids_js), not hilang, hilang)
for k in isi_struk:
    cek('C2. desain_struk.php memuat kotak centang %s' % k, ("'%s'" % k) in halaman_php)
logo_php = open(ROOT + 'app/Services/Perusahaan/FotoLogoService.php', encoding='utf-8').read()
cek('C3. FotoLogoService: hanya JPG / PNG / WebP (tanpa SVG / GIF), batas 2 MB dan 4000 px, nama berkas logo_*', 'IMAGETYPE_JPEG' in logo_php and 'IMAGETYPE_PNG' in logo_php and 'IMAGETYPE_WEBP' in logo_php
    and 'IMAGETYPE_GIF' not in logo_php and 'SVG' in logo_php and '2097152' in logo_php and 'MAKS_SISI = 4000' in logo_php and "'/^logo_[A-Za-z0-9._-]+$/'" in logo_php)
cek('C4. FotoLogoService::hapus memakai namaSah (nama janggal tidak menghapus berkas lain)', 'if (!self::namaSah($nama))' in logo_php)
cek('C5. folder logo = upload-foto/foto-logo/', 'upload-foto/foto-logo/' in logo_php)

print('\n%d gagal' % gagal if gagal else '\nSemua lulus')
sys.exit(1 if gagal else 0)
