"""
tools/uji/uji_diskon_ui.py (23-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Jalankan dari folder proyek:  python3 tools/uji/uji_diskon_ui.py .      (butuh playwright + chromium)

Menguji JavaScript diskon di Chromium, endpoint di-mock (PHP tidak dijalankan di sandbox):
  1. FUNGSI KERANJANG DISKON dari kasir.php ASLI (diekstrak, bukan salinan): total = normal - potongan server, potongan usang tidak dipakai
     saat keranjang berubah, balapan permintaan (hasil lama diabaikan), gagal = total normal, isi permintaan benar, penundaan 250 ms.
  2. FORMULIR diskon.js dengan markup modal dari diskon.php ASLI: empat jenis promo (target, porsi syarat, label), contoh hemat, validasi,
     isi permintaan simpan, isi awal saat ubah, nama produk berisi HTML tampil sebagai teks.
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


kasir_php = open(ROOT + 'pages/halaman-owner/halaman-toko/transaksi/kasir.php', encoding='utf-8').read()
diskon_php = open(ROOT + 'pages/halaman-owner/halaman-toko/transaksi/diskon.php', encoding='utf-8').read()
diskon_js = open(ROOT + 'assets/js/halaman-owner/diskon.js', encoding='utf-8').read()


def fungsi(nama):
    m = re.search(r'^function ' + nama + r'\(.*?^\}', kasir_php, re.S | re.M)
    assert m, 'fungsi tidak ada di kasir.php: ' + nama
    return m.group(0)


# potongan skrip diskon asli kasir.php: dari penanda blok sampai fungsi cartTotal
awal = kasir_php.index('let cartDiskon = {')
akhir = kasir_php.index('function cartCount(){')
blok_diskon = kasir_php[awal:akhir]
assert '<?' not in blok_diskon

# ================================================================== 1. keranjang kasir
HTML_KASIR = """<!doctype html><html><body><script>
var KASIR_CFG = {tokoId: 1, csrf: 'TOKEN123', endpoint: '/process/transaksi/kasir_process.php'};
var cart = [{produk_id:1, jumlah:1, catatan_item:''}, {produk_id:2, jumlah:1, catatan_item:''}];
var products = [{id:1, nama:'Nasi Goreng', harga:30000}, {id:2, nama:'Es Teh', harga:8000}];
function getProduct(id){ return products.find(p => Number(p.id) === Number(id)); }
window.renderCalls = 0;
function renderCart(){ window.renderCalls++; jadwalkanDiskon(); }
""" + blok_diskon + """
</script></body></html>"""

PERMINTAAN = []
RESP = {'mode': 'ok', 'tunda': 0}


def respon_kasir(route):
    req = route.request
    if req.url.endswith('/kasir'):
        return route.fulfill(content_type='text/html', body=HTML_KASIR)
    if '/kasir_process.php' in req.url:
        isi = (req.post_data or '')
        campur = dict(re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', isi + '\r\n--', re.S))
        PERMINTAAN.append(campur)
        if RESP['mode'] == 'gagal':
            return route.fulfill(status=500, content_type='application/json', body='{"ok":false,"pesan":"galat"}')
        items = json.loads(campur.get('items', '[]'))
        total = sum(i['jumlah'] for i in items) and 3000 if len(items) == 2 else 0
        body = {'ok': True, 'baris': {'1': {'diskon': 3000, 'diskon_id': 1, 'nama': 'Paket Hemat'}} if total else {}, 'diskon_total': total,
                'subtotal': 38000, 'total': 38000 - total, 'terpakai': [{'id': 1, 'nama': 'Paket Hemat', 'nominal': total}] if total else []}
        return route.fulfill(content_type='application/json', body=json.dumps(body))
    return route.fulfill(status=404, body='')


with sync_playwright() as pw:
    br = pw.chromium.launch()
    pg = br.new_page()
    pg.route('**/*', respon_kasir)
    erors = []
    pg.on('pageerror', lambda e: erors.append(str(e)))
    pg.goto('http://uji.local/kasir')

    cek('K1. sebelum hasil server: total = harga normal 38.000, potongan 0', pg.evaluate('cartTotal()') == 38000 and pg.evaluate('cartDiskonTotal()') == 0)
    pg.evaluate('segarkanDiskon()')
    pg.wait_for_timeout(300)
    cek('K2. setelah hasil server: total = 35.000 (38.000 - 3.000)', pg.evaluate('cartTotal()') == 35000, pg.evaluate('cartTotal()'))
    cek('K3. hasil server memicu render ulang', pg.evaluate('window.renderCalls') >= 1)
    cek('K4. baris menyimpan diskon per produk (produk 1 = 3.000)', pg.evaluate('diskonBaris(1).diskon') == 3000 and pg.evaluate('diskonBaris(2)') is None)
    p = PERMINTAAN[-1]
    cek('K5. permintaan: aksi diskon_pratinjau, toko_id, csrf_token, items [produk_id, jumlah] (tanpa harga dari browser)',
        p['aksi'] == 'diskon_pratinjau' and p['toko_id'] == '1' and p['csrf_token'] == 'TOKEN123'
        and json.loads(p['items']) == [{'produk_id': 1, 'jumlah': 1}, {'produk_id': 2, 'jumlah': 1}], p)

    pg.evaluate("cart[0].jumlah = 2")
    cek('K6. keranjang berubah: potongan lama TIDAK dipakai (total normal 68.000)', pg.evaluate('cartDiskonTotal()') == 0 and pg.evaluate('cartTotal()') == 68000, pg.evaluate('cartTotal()'))
    n0 = len(PERMINTAAN)
    pg.evaluate('renderCart()')
    pg.evaluate('renderCart()')
    pg.wait_for_timeout(80)
    cek('K7. penundaan: belum ada permintaan baru sebelum 250 ms', len(PERMINTAAN) == n0)
    pg.wait_for_timeout(500)
    cek('K8. satu permintaan setelah penundaan walau render dipanggil dua kali', len(PERMINTAAN) == n0 + 1, len(PERMINTAAN) - n0)
    cek('K9. hasil baru dipakai: total = 68.000 - 3.000', pg.evaluate('cartTotal()') == 65000, pg.evaluate('cartTotal()'))

    # balapan: permintaan lama selesai terlambat tidak boleh menimpa yang baru
    pg.evaluate("cartDiskon = {tanda:'', baris:{}, total:0, terpakai:[]}; cart = [{produk_id:1, jumlah:1}, {produk_id:2, jumlah:1}];")
    pg.evaluate('segarkanDiskon()')
    pg.evaluate("cart = [{produk_id:1, jumlah:1}]")
    pg.evaluate('segarkanDiskon()')
    pg.wait_for_timeout(400)
    cek('K10. balapan: hanya hasil permintaan TERAKHIR dipakai (1 produk -> tanpa diskon, total 30.000)', pg.evaluate('cartTotal()') == 30000 and pg.evaluate('cartDiskonTotal()') == 0, pg.evaluate('cartTotal()'))

    RESP['mode'] = 'gagal'
    pg.evaluate("cartDiskon = {tanda:'', baris:{}, total:0, terpakai:[]}; cart = [{produk_id:1, jumlah:1}, {produk_id:2, jumlah:1}];")
    pg.evaluate('segarkanDiskon()')
    pg.wait_for_timeout(300)
    cek('K11. server gagal: total tetap normal (38.000), tidak ada galat JavaScript', pg.evaluate('cartTotal()') == 38000 and not erors, erors)
    RESP['mode'] = 'ok'
    pg.evaluate("cart = []")
    pg.evaluate('jadwalkanDiskon()')
    cek('K12. keranjang kosong: potongan dibuang, total 0', pg.evaluate('cartTotal()') == 0 and pg.evaluate('cartDiskon.tanda') == '')
    br.close()

# ================================================================== 2. formulir diskon.js
a = diskon_php.index('<!-- MODAL FORM PROMO -->')
b = diskon_php.index('<script>\nwindow.DISKON_CFG')
markup = diskon_php[a:b]
# bagian PHP di dalam modal (kelas input, daftar hari) diganti nilai tetap
markup = re.sub(r'<\?=\s*\$kelas_input\s*\?>', 'w-full', markup)
nama_hari = {1: 'Sen', 2: 'Sel', 3: 'Rab', 4: 'Kam', 5: 'Jum', 6: 'Sab', 7: 'Min'}
markup = re.sub(r'<\?php foreach \(\$nama_hari as \$n => \$lbl\): \?>(.*?)<\?php endforeach; \?>',
                lambda m: ''.join(m.group(1).replace('<?= (int)$n ?>', str(n)).replace('<?= $h($lbl) ?>', l) for n, l in nama_hari.items()), markup, flags=re.S)
assert '<?' not in markup, re.findall(r'<\?.*?\?>', markup)[:3]

OPSI = {
    'produk': [{'id': 1, 'nama': 'Nasi Goreng', 'harga': 30000}, {'id': 2, 'nama': 'Es Teh', 'harga': 8000},
               {'id': 3, 'nama': 'Ayam Bakar', 'harga': 25000}, {'id': 4, 'nama': '<img src=x onerror="window.XSS=1">', 'harga': 1000}],
    'kategori': [{'id': 10, 'nama': 'Makanan'}, {'id': 12, 'nama': 'Camilan'}],
    'bahan': [{'id': 103, 'nama': 'Susu Segar', 'stok': 8.5, 'satuan': 'L'}],
}
CFG = {'tokoId': 1, 'csrf': 'TOKEN123', 'endpoint': '/process/transaksi/diskon_process.php', 'opsi': OPSI,
       'jenis': {'paket_harga': {'judul': 'Paket Harga'}, 'potongan_produk': {'judul': 'Potongan Produk'},
                 'potongan_kategori': {'judul': 'Diskon Kategori'}, 'bahan_baku_kritis': {'judul': 'Bahan Baku Hampir Habis'}}}
HTML_DISKON = '<!doctype html><html><head><style>.hidden{display:none !important}.flex{display:flex}.sr-only{position:absolute;width:1px;height:1px;overflow:hidden}</style></head><body>' + markup + '<script>window.DISKON_CFG = ' + json.dumps(CFG) + ';</script><script>' + diskon_js + '</script></body></html>'
SIMPAN = []


def respon_diskon(route):
    req = route.request
    if req.url.endswith('/diskon'):
        return route.fulfill(content_type='text/html', body=HTML_DISKON)
    if '/diskon_process.php' in req.url:
        campur = {}
        for k, v in re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', (req.post_data or '') + '\r\n--', re.S):
            campur.setdefault(k, []).append(v)
        SIMPAN.append(campur)
        # ok=False agar halaman TIDAK memuat ulang (muat ulang setelah sukses menghapus keadaan formulir yang sedang diuji)
        return route.fulfill(content_type='application/json', body=json.dumps({'ok': False, 'pesan': 'uji: permintaan diterima'}))
    return route.fulfill(status=404, body='')


with sync_playwright() as pw:
    br = pw.chromium.launch()
    pg = br.new_page()
    pg.route('**/*', respon_diskon)
    erors = []
    pg.on('pageerror', lambda e: erors.append(str(e)))
    pg.on('dialog', lambda d: d.accept())
    pg.goto('http://uji.local/diskon')
    # mencegah muat ulang setelah simpan menghapus bukti

    pg.evaluate("bukaDiskon('paket_harga', null)")
    cek('F1. paket: modal terbuka, judul memuat jenis, blok "Cara potongan" disembunyikan (harga pas otomatis)',
        pg.is_visible('#modal-diskon') and 'Paket Harga' in pg.inner_text('#dk-judul') and not pg.is_visible('#dk-blok-jenis'))
    cek('F2. paket: label nilai = Harga paket; empat produk tampil dengan kolom "porsi / paket"',
        'Harga paket' in pg.inner_text('#dk-nilai-label') and pg.locator('#dk-target label').count() == 4 and 'porsi / paket' in pg.inner_text('#dk-target'))
    cek('F3. nama produk berisi HTML tampil sebagai TEKS (tidak dieksekusi)', pg.evaluate('window.XSS') is None and '<img src=x' in pg.inner_text('#dk-target'))
    pg.locator('#dk-target label').nth(0).locator('input[type=checkbox]').check()
    pg.locator('#dk-target label').nth(1).locator('input[type=checkbox]').check()
    pg.fill('#dk-nilai', '35000')
    pg.wait_for_timeout(50)
    contoh = pg.inner_text('#dk-contoh')
    cek('F4. contoh paket: normal 38.000 -> 35.000, hemat 3.000', '38.000' in contoh and '35.000' in contoh and '3.000' in contoh, contoh)
    pg.fill('#dk-nilai', '40000')
    cek('F5. harga paket >= normal: peringatan di contoh', 'belum lebih murah' in pg.inner_text('#dk-contoh'), pg.inner_text('#dk-contoh'))
    pg.fill('#dk-nilai', '35000')

    pg.click('#dk-simpan')
    pg.wait_for_timeout(100)
    cek('F6. tanpa nama: pesan galat, tidak ada permintaan', 'Nama promo wajib' in pg.inner_text('#dk-pesan') and not SIMPAN)
    pg.fill('#dk-nama', 'Paket Hemat')
    pg.locator('.dk-hari-cek[value="6"]').check(force=True)
    pg.locator('.dk-hari-cek[value="7"]').check(force=True)
    pg.fill('#dk-mulai', '2026-11-28T00:00')
    pg.click('#dk-simpan')
    pg.wait_for_timeout(300)
    s = SIMPAN[-1] if SIMPAN else {}
    cek('F7. simpan paket: aksi, tipe, jenis harga_pas, nilai 35000, hari [6, 7], periode, token', s.get('aksi') == ['simpan'] and s.get('tipe_diskon') == ['paket_harga']
        and s.get('jenis_potongan') == ['harga_pas'] and s.get('nilai_potongan') == ['35000'] and s.get('hari[]') == ['6', '7']
        and s.get('waktu_mulai') == ['2026-11-28T00:00'] and s.get('csrf_token') == ['TOKEN123'] and s.get('toko_id') == ['1'], s)
    cek('F8. simpan paket: item_json = produk 1 dan 2 masing-masing 1 porsi', json.loads(s.get('item_json', ['[]'])[0]) == [{'id': 1, 'qty': 1}, {'id': 2, 'qty': 1}], s.get('item_json'))

    pg.evaluate("tutupDiskon()")
    pg.evaluate("bukaDiskon('potongan_produk', null)")
    cek('F9. potongan produk: blok "Cara potongan" tampil, label "min. porsi"', pg.is_visible('#dk-blok-jenis') and 'min. porsi' in pg.inner_text('#dk-target'))
    pg.locator('#dk-target label').nth(2).locator('input[type=checkbox]').check()
    pg.select_option('#dk-jenis', 'persen')
    pg.fill('#dk-nilai', '20')
    pg.wait_for_timeout(50)
    cek('F10. contoh persen: Ayam Bakar Rp 25.000 menjadi Rp 20.000', 'Ayam Bakar' in pg.inner_text('#dk-contoh') and '20.000' in pg.inner_text('#dk-contoh'), pg.inner_text('#dk-contoh'))
    pg.select_option('#dk-jenis', 'nominal')
    pg.fill('#dk-nilai', '5000')
    pg.wait_for_timeout(50)
    cek('F11. contoh nominal: 25.000 menjadi 20.000 per porsi', '20.000' in pg.inner_text('#dk-contoh'), pg.inner_text('#dk-contoh'))
    pg.locator('#dk-target label').nth(2).locator('input[type=number]').fill('3')
    pg.fill('#dk-cari', 'ayam')
    cek('F12. pencarian menyaring daftar tetapi pilihan tetap tersimpan', pg.locator('#dk-target label').count() == 1)
    pg.fill('#dk-cari', '')
    cek('F13. pilihan dan porsi syarat bertahan setelah daftar digambar ulang', pg.locator('#dk-target label').nth(2).locator('input[type=checkbox]').is_checked()
        and pg.locator('#dk-target label').nth(2).locator('input[type=number]').input_value() == '3')

    pg.evaluate("tutupDiskon()")
    pg.evaluate("bukaDiskon('potongan_kategori', null)")
    cek('F14. kategori: daftar kategori (Makanan, Camilan), bukan produk', pg.locator('#dk-target label').count() == 2 and 'Camilan' in pg.inner_text('#dk-target'))
    pg.evaluate("tutupDiskon()")
    pg.evaluate("bukaDiskon('bahan_baku_kritis', null)")
    cek('F15. bahan baku: stok tampil, tanpa kolom porsi syarat', 'Stok 8,5 L' in pg.inner_text('#dk-target') or 'Stok 8.5 L' in pg.inner_text('#dk-target'))
    cek('F16. bahan baku: tidak ada input jumlah', pg.locator('#dk-target input[type=number]').count() == 0)

    pg.evaluate("tutupDiskon()")
    pg.evaluate("""bukaDiskon(null, {id: 7, nama: 'Habiskan Susu', tipe: 'bahan_baku_kritis', jenis: 'nominal', nilai: 5000,
                  mulai: '', selesai: '2026-12-31T23:59', hari: [6, 7], item: [{id: 103, qty: 1}]})""")
    cek('F17. ubah: isian terisi (nama, nilai, cara, selesai, hari, target terpilih)', pg.input_value('#dk-nama') == 'Habiskan Susu' and pg.input_value('#dk-nilai') == '5000'
        and pg.input_value('#dk-jenis') == 'nominal' and pg.input_value('#dk-selesai') == '2026-12-31T23:59'
        and pg.locator('.dk-hari-cek[value="6"]').is_checked() and pg.locator('#dk-target input[type=checkbox]').first.is_checked() and 'Ubah promo' in pg.inner_text('#dk-judul'))
    SIMPAN.clear()
    pg.click('#dk-simpan')
    pg.wait_for_timeout(300)
    s = SIMPAN[-1] if SIMPAN else {}
    cek('F18. ubah: id promo ikut terkirim, tipe tetap', s.get('id') == ['7'] and s.get('tipe_diskon') == ['bahan_baku_kritis'] and s.get('jenis_potongan') == ['nominal'], s)
    cek('F19. tidak ada galat JavaScript selama pengujian', not erors, erors)
    br.close()

print('\n%d gagal' % gagal if gagal else '\nSemua lulus')
sys.exit(1 if gagal else 0)
