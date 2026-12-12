"""
tools/uji/uji_kasir_berhutang.py (13-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Menguji opsi "Berhutang" di kasir.js (Chromium): markup hutangBox + tombol mode diambil dari kasir.php ASLI, endpoint di-mock.
  1. Berhutang untuk pesanan BARU: formulir tampil, nama + telepon wajib, permintaan 'berhutang' berisi items & pemesanan_id 0
  2. Berhutang untuk pesanan pelanggan yang sudah ada (selesai): Bayar Nanti disembunyikan, items tidak dikirim (terkunci)
  3. Penggabungan item per produk (item_kasir) dan batas minimum porsi terkunci
Jalankan dari folder proyek:  python3 tools/uji/uji_kasir_berhutang.py .
"""
import re, json, sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
kasir_php = open(ROOT + 'pages/halaman-owner/halaman-toko/transaksi/kasir.php', encoding='utf-8').read()
kasir_js = open(ROOT + 'assets/js/halaman-owner/kasir.js', encoding='utf-8').read()

def blok(awal, akhir):
    a = kasir_php.index(awal); b = kasir_php.index(akhir, a)
    t = kasir_php[a:b]; assert '<?' not in t, awal
    return t

def fungsi(nama):
    m = re.search(r'^function ' + nama + r'\(.*?^\}', kasir_php, re.S | re.M); assert m, nama
    return m.group(0)
fungsi_keranjang = '\n'.join(fungsi(n) for n in ('tambahProduk', 'changeQty', 'removeItem', 'openNote'))

mode_bayar = blok('<div id="modePembayaran"', '<div id="hutangBox"')
hutang_box = blok('<div id="hutangBox"', '<div id="methodSection"') if '<div id="methodSection"' in kasir_php else None
if hutang_box is None:
    # hutangBox berakhir sebelum elemen berikutnya di markup asli: ambil sampai penutup div terluar secara sederhana
    a = kasir_php.index('<div id="hutangBox"'); b = kasir_php.index('</div>\n\n</div>\n', a) + len('</div>\n\n</div>\n')
    hutang_box = kasir_php[a:b]
modal_success = blok('<div id="modalSuccess"', '<script>')
modal_rating = blok('<div id="modalRating"', '<div id="modalSuccess"')
tombol_rating = blok('<button type="button" id="btnRating"', '<button type="button" onclick="bukaModalInfoKasir()"')

HTML = f"""<!doctype html><html><body>
<div id="badgePesanan" class="hidden"></div><button id="btnPesananPelanggan"></button>
<div id="modalPesanan" class="hidden"><div id="modalPesananBox"></div></div><button id="tutupPesanan"></button><div id="daftarPesananPelanggan"></div>
<div id="pesananKosong" class="hidden"></div><div id="editBanner" class="hidden"></div><div id="cartItems"></div>
{mode_bayar}
{hutang_box}
<div id="methodSection"></div><div id="cashBox" class="hidden"></div><div id="qrisBox" class="hidden"></div>
<div id="paymentSubtitle"></div><div id="kasirToast" class="hidden"><span id="kasirToastPesan"></span></div>
<form id="paymentForm"><button id="submitPayment" type="submit">Konfirmasi Pembayaran</button></form>
<input id="namaPelanggan" value="Budi"><input id="nomorTelepon" value=""><input id="jumlahBayar" value="">
<div class="payment-method" data-id="7" data-type="ewallet"></div>
{tombol_rating}
{modal_rating}
{modal_success}
<script>
var KASIR_CFG = {{tokoId: 1, csrf: 'TOKEN123', endpoint: '/process/transaksi/kasir_process.php', hitungan: {{belum_bayar:0, belum_bayar_qr:0}}, interval: 600000}};
var cart = [{{produk_id:1, jumlah:2, catatan_item:''}}]; var selectedPaymentId = 7; var lastTransaction = null; var cartOpen = false;
var products = [{{id:1, nama:'Nasi Goreng', harga:20000, stok:5}}, {{id:2, nama:'Es Teh', harga:5000, stok:9}}];
function cartTotal(){{ return 40000; }} function closePayment(){{}}
function renderCart(){{ if (typeof kasirSetelahRender === 'function') kasirSetelahRender(); }}
function toggleCart(){{}} function openCart(){{}} function segarkanKartu(){{}}
function escapeHtml(v){{ return String(v); }} function formatStock(v){{ return v; }} function rupiah(v){{ return 'Rp' + v; }}
function getProduct(id){{ return products.find(p => Number(p.id) === Number(id)); }}
function showModal(id){{ document.getElementById(id).classList.remove('hidden'); }}
function hideModal(id){{ document.getElementById(id).classList.add('hidden'); }}
function printLast(){{}} function closeSuccess(){{ document.getElementById('modalSuccess').classList.add('hidden'); }}
</script>
<script>var selectedNoteIndex = -1;
{fungsi_keranjang}
{kasir_js}</script>
</body></html>"""

permintaan = []
S = {'pesanan': None}

def rute(route):
    req = route.request
    if req.url.endswith('/kasir'):
        return route.fulfill(content_type='text/html', body=HTML)
    if '/process/transaksi/kasir_process.php' in req.url:
        ok = lambda d: route.fulfill(content_type='application/json', body=json.dumps(d))
        if req.method == 'POST':
            campur = dict(re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', (req.post_data or '') + '\r\n--', re.S))
            permintaan.append(campur)
            if campur.get('aksi') == 'berhutang':
                return ok({'ok': True, 'pesan': 'dicatat', 'hasil': {'pemesanan_id': 90, 'nomor_antrian': 12, 'total': 40000,
                           'nama': campur.get('nama_pelanggan'), 'telepon': campur.get('nomor_telepon'), 'tagihan_id': 5, 'tenggat': '20-11-2026'}})
        else:
            aksi = re.search(r'aksi=(\w+)', req.url).group(1)
            if aksi == 'denyut': return ok({'ok': True, 'berubah': True, 'tanda': 't', 'stok': {'1': {'stok': 5, 'fisik': 5, 'tertahan': 0}, '2': {'stok': 9, 'fisik': 9, 'tertahan': 0}}, 'hitungan': {'belum_bayar': 0, 'belum_bayar_qr': 0}, 'pesanan': [], 'rating': {'daftar': [], 'siap': 0}})
            if aksi == 'pesanan_belum_bayar': return ok({'ok': True, 'pesanan': [S['pesanan']], 'hitungan': {'belum_bayar': 1, 'belum_bayar_qr': 0}})
            if aksi == 'pesanan': return ok({'ok': True, 'pesanan': S['pesanan'], 'stok': {'1': {'stok': 3, 'fisik': 3, 'tertahan': 0}, '2': {'stok': 9, 'fisik': 9, 'tertahan': 0}}})
    return route.fulfill(status=404, body='')

def pesanan_selesai():
    item = [{'id': 1, 'produk_id': 1, 'nama': 'Nasi Goreng', 'jumlah': 1, 'harga': 20000, 'subtotal': 20000, 'catatan': '', 'status': 'selesai', 'stok_terpotong': True, 'tambahan': False},
            {'id': 2, 'produk_id': 1, 'nama': 'Nasi Goreng', 'jumlah': 1, 'harga': 20000, 'subtotal': 20000, 'catatan': '', 'status': 'selesai', 'stok_terpotong': True, 'tambahan': True}]
    return {'id': 77, 'antrian': 8, 'nama': 'Sari', 'telepon': '0812', 'sumber': 'kasir', 'status': 'selesai', 'tanggal': '2026-11-13 10:00:00', 'total': 40000,
            'dibayar': False, 'berhutang': False, 'ada_terkunci': True, 'item': item,
            'item_kasir': [{'produk_id': 1, 'nama': 'Nasi Goreng', 'jumlah': 2, 'terkunci': 2, 'harga': 20000, 'catatan': '', 'mode_stok': 'otomatis'}]}

def pesanan_campur():
    # Nasi: 1 sudah dimasak (terkunci) + 1 masih menunggu; Es Teh 1 menunggu. Server menggabungkan per produk.
    item = [{'id': 1, 'produk_id': 1, 'nama': 'Nasi Goreng', 'jumlah': 1, 'harga': 20000, 'subtotal': 20000, 'catatan': '', 'status': 'diproses', 'stok_terpotong': True, 'tambahan': False},
            {'id': 2, 'produk_id': 1, 'nama': 'Nasi Goreng', 'jumlah': 1, 'harga': 20000, 'subtotal': 20000, 'catatan': '', 'status': 'menunggu', 'stok_terpotong': False, 'tambahan': True},
            {'id': 3, 'produk_id': 2, 'nama': 'Es Teh', 'jumlah': 1, 'harga': 5000, 'subtotal': 5000, 'catatan': '', 'status': 'menunggu', 'stok_terpotong': False, 'tambahan': False}]
    return {'id': 78, 'antrian': 9, 'nama': 'Dedi', 'telepon': '', 'sumber': 'kasir', 'status': 'diproses', 'tanggal': '2026-11-13 10:05:00', 'total': 45000,
            'dibayar': False, 'berhutang': False, 'ada_terkunci': True, 'item': item,
            'item_kasir': [{'produk_id': 1, 'nama': 'Nasi Goreng', 'jumlah': 2, 'terkunci': 1, 'harga': 20000, 'catatan': '', 'mode_stok': 'otomatis'},
                           {'produk_id': 2, 'nama': 'Es Teh', 'jumlah': 1, 'terkunci': 0, 'harga': 5000, 'catatan': '', 'mode_stok': 'otomatis'}]}

with sync_playwright() as p:
    br = p.chromium.launch(); pg = br.new_page(); galat = []
    pg.on('pageerror', lambda e: galat.append(str(e)))
    pg.on('dialog', lambda d: d.accept())
    pg.route('**/*', rute); pg.goto('http://uji.local/kasir'); pg.wait_for_timeout(250)
    vis = lambda sel: pg.eval_on_selector(sel, "e => !e.classList.contains('hidden')")
    kirim = lambda: pg.evaluate("document.getElementById('paymentForm').requestSubmit()")

    # ---- 1. pesanan BARU berhutang
    pg.evaluate("KasirPesanan.siapkanBayar()")
    pg.click('#modePembayaran [data-mode="hutang"]'); pg.wait_for_timeout(100)
    assert vis('#hutangBox') and not vis('#methodSection'), 'formulir hutang tampil, metode bayar disembunyikan'
    assert pg.inner_text('#submitPayment').strip() == 'Catat Sebagai Piutang'
    assert pg.input_value('#hutangNama') == 'Budi', 'nama terisi dari keranjang'
    assert re.fullmatch(r'\d{4}-\d{2}-\d{2}', pg.input_value('#hutangTenggat')), 'tenggat bawaan terisi'
    sebelum = len(permintaan)
    kirim(); pg.wait_for_timeout(200)
    assert len(permintaan) == sebelum, 'tanpa nomor telepon tidak boleh terkirim'
    pg.fill('#hutangTelp', '081234567890'); pg.fill('#hutangKet', 'teman kantor')
    kirim(); pg.wait_for_timeout(400)
    r = permintaan[-1]
    assert r['aksi'] == 'berhutang' and r['pemesanan_id'] == '0' and r['nama_pelanggan'] == 'Budi' and r['nomor_telepon'] == '081234567890' and r['keterangan'] == 'teman kantor', r
    assert json.loads(r['items']) == [{'produk_id': 1, 'jumlah': 2, 'catatan_item': ''}], r['items']
    assert vis('#modalSuccess') and 'Dicatat Berhutang' in pg.inner_text('#modalSuccess')
    print('OK  1. pesanan baru berhutang: nama + telepon wajib, tenggat bawaan, permintaan berhutang membawa items (pemesanan_id 0), jendela sukses')
    pg.evaluate('closeSuccess()')

    # ---- 2. pesanan pelanggan SELESAI -> berhutang (items tidak dikirim)
    S['pesanan'] = pesanan_selesai()
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    assert pg.evaluate("KasirPesanan.mode().terkunci === true")
    pg.evaluate("KasirPesanan.siapkanBayar()")
    assert not pg.eval_on_selector('#modePembayaran [data-mode="nanti"]', "e => getComputedStyle(e).display !== 'none' && !e.classList.contains('hidden')"), 'Bayar Nanti disembunyikan untuk pesanan yang sudah ada'
    pg.click('#modePembayaran [data-mode="hutang"]'); pg.wait_for_timeout(100)
    pg.fill('#hutangNama', 'Sari'); pg.fill('#hutangTelp', '0812-555-111')
    kirim(); pg.wait_for_timeout(400)
    r = permintaan[-1]
    assert r['aksi'] == 'berhutang' and r['pemesanan_id'] == '77' and 'items' not in r, r
    print('OK  2. pesanan pelanggan selesai berhutang: Bayar Nanti tersembunyi, pemesanan_id 77, items tidak dikirim (isi terkunci)')
    pg.evaluate('closeSuccess()')

    # ---- 3. item digabung per produk; porsi terkunci jadi batas minimum
    pg.evaluate("KasirPesanan.keluarMode ? KasirPesanan.keluarMode() : null")
    S['pesanan'] = pesanan_campur()
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    isi = pg.evaluate("cart.map(c => [c.produk_id, c.jumlah])")
    assert isi == [[1, 2], [2, 1]], isi
    assert pg.evaluate("[KasirPesanan.batasMin(1), KasirPesanan.batasMin(2)]") == [1, 0], 'hanya porsi yang sudah dimasak yang terkunci'
    assert pg.evaluate("KasirPesanan.mode().hanyaTambah === true")
    print('OK  3. item digabung per produk (Nasi 2 = 1 dimasak + 1 menunggu), batas minimum [1, 0]')

    assert not galat, galat
    br.close()
print('\nSEMUA UJI KASIR BERHUTANG LOLOS')
