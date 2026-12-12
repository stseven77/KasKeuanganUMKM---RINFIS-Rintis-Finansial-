"""
tools/uji/uji_rifa_ui.py (13-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Menguji rifa-ai.js di Chromium dengan endpoint di-mock: jawaban (ringkas, poin, grafik, tabel, tautan, saran) tergambar,
teks dari server di-escape (anti-XSS), saran bisa diklik, konteks niat/periode terkirim, galat server tampil.
Jalankan dari folder proyek:  python3 tools/uji/uji_rifa_ui.py .
"""
import re, json, sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
js = open(ROOT + 'assets/js/halaman-owner/rifa-ai.js', encoding='utf-8').read()

HTML = f"""<!doctype html><html><body>
<section id="faq"><div id="rifaPesan"></div>
<div><button type="button" class="rifa-tanya" data-tanya="Ringkasan toko" id="cepat">Ringkasan toko</button></div>
<form id="rifaForm"><input id="rifaInput"><button id="rifaKirim" type="submit">kirim</button></form>
<button id="rifaReset" type="button">reset</button></section>
<script>window.RIFA_CFG = {{tokoId: 1, csrf: 'TOK', endpoint: '/process/bantuan/rifa_process.php', halaman: {{'tagihan.php': {{nama: 'Tagihan', url: '/pages/halaman-owner/halaman-toko/keuangan/tagihan.php'}}}}}};</script>
<script>{js}</script></body></html>"""

reqs = []
JAWAB = {
  'omzet': {'ok': True, 'niat': 'omzet', 'periode': '7_hari', 'jawaban': {
      'judul': 'Omzet 7 hari terakhir', 'ringkas': 'Penjualan 7 hari terakhir **Rp 1.234.000**, +12,5% <b>x</b>.',
      'poin': [{'t': 'Transaksi: **10**', 'k': 'baik'}, {'t': 'Perhatian <img src=x onerror=window.__xss=1>', 'k': 'perhatian'}, {'t': 'Buruk', 'k': 'buruk'}],
      'grafik': {'judul': 'Penjualan per hari', 'label': ['01/11', '02/11', '03/11'], 'nilai': [100000, 250000, 0], 'satuan': 'rp'},
      'tabel': {'kolom': ['#', 'Produk', 'Omzet'], 'rata': ['l', 'l', 'r'], 'baris': [['1', 'Nasi <script>window.__xss2=1</script>', 'Rp 5.000']]},
      'saran': ['Produk terlaris 7 hari terakhir'], 'tautan': ['tagihan.php', 'tidak_ada.php']}},
  'terlaris': {'ok': True, 'niat': 'produk_terlaris', 'periode': 'n_hari:30', 'jawaban': {'judul': 'Produk terlaris', 'ringkas': 'Nasi Goreng terlaris.', 'poin': [], 'grafik': None, 'tabel': None, 'saran': [], 'tautan': []}},
}
mode = {'k': 'omzet'}

def rute(route):
    req = route.request
    if req.url.endswith('/bantuan'):
        return route.fulfill(content_type='text/html', body=HTML)
    if '/process/bantuan/rifa_process.php' in req.url:
        campur = dict(re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', (req.post_data or '') + '\r\n--', re.S)); reqs.append(campur)
        if mode['k'] == 'galat':
            return route.fulfill(content_type='application/json', body=json.dumps({'ok': False, 'pesan': 'Pertanyaan terlalu panjang.'}))
        return route.fulfill(content_type='application/json', body=json.dumps(JAWAB[mode['k']]))
    return route.fulfill(status=404, body='')

with sync_playwright() as p:
    br = p.chromium.launch(); pg = br.new_page(); galat = []
    pg.on('pageerror', lambda e: galat.append(str(e)))
    pg.route('**/*', rute); pg.goto('http://uji.local/bantuan'); pg.wait_for_timeout(200)
    assert 'RIFA' in pg.inner_text('#rifaPesan') and pg.locator('#rifaPesan .rifa-tanya').count() == 4, 'sapaan awal dengan 4 saran'
    print('OK  1. sapaan awal + 4 tombol saran')

    pg.fill('#rifaInput', 'omzet minggu ini'); pg.click('#rifaKirim'); pg.wait_for_timeout(500)
    r = reqs[-1]
    assert r['aksi'] == 'tanya' and r['pesan'] == 'omzet minggu ini' and r['toko_id'] == '1' and r['csrf_token'] == 'TOK' and r['konteks_niat'] == '', r
    teks = pg.inner_text('#rifaPesan')
    assert 'Omzet 7 hari terakhir' in teks and 'Rp 1.234.000' in teks and 'Nasi' in teks and 'Produk terlaris 7 hari terakhir' in teks
    assert pg.locator('#rifaPesan strong').count() >= 2, '**tebal** menjadi <strong>'
    assert pg.locator('#rifaPesan table tbody tr').count() == 1 and pg.locator('#rifaPesan a[href*="tagihan.php"]').count() == 1
    assert pg.locator('#rifaPesan a[href*="tidak_ada"]').count() == 0, 'tautan ke halaman yang tidak boleh dibuka tidak ditampilkan'
    assert pg.evaluate('window.__xss === undefined && window.__xss2 === undefined'), 'teks server tidak boleh dieksekusi'
    assert pg.locator('#rifaPesan img').count() == 0 and pg.locator('#rifaPesan b').count() == 0, 'HTML dari server di-escape'
    print('OK  2. jawaban: judul, **tebal**, grafik, tabel, tautan terfilter, saran; HTML/skrip dari server di-escape')

    mode['k'] = 'terlaris'
    pg.click('#rifaPesan .rifa-tanya >> nth=-1'); pg.wait_for_timeout(500)
    r = reqs[-1]
    assert r['pesan'] == 'Produk terlaris 7 hari terakhir' and r['konteks_niat'] == 'omzet' and r['konteks_periode'] == '7_hari', r
    print('OK  3. tombol saran dikirim sebagai pertanyaan baru dengan konteks niat + periode jawaban sebelumnya')

    mode['k'] = 'galat'
    pg.fill('#rifaInput', 'x'); pg.click('#rifaKirim'); pg.wait_for_timeout(400)
    assert 'Pertanyaan terlalu panjang.' in pg.inner_text('#rifaPesan') and not pg.is_disabled('#rifaKirim')
    print('OK  4. galat server tampil sebagai gelembung galat, tombol kirim aktif lagi')

    pg.click('#rifaReset'); pg.wait_for_timeout(100)
    assert 'Percakapan di-reset' in pg.inner_text('#rifaPesan')
    mode['k'] = 'omzet'; pg.fill('#rifaInput', 'omzet'); pg.click('#rifaKirim'); pg.wait_for_timeout(400)
    assert reqs[-1]['konteks_niat'] == '', 'reset mengosongkan konteks'
    print('OK  5. reset menghapus percakapan dan konteks')

    assert not galat, galat
    br.close()
print('\nSEMUA UJI RIFA UI LOLOS')
