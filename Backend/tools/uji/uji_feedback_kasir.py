"""
tools/uji/uji_feedback_kasir.py (diperbarui 09-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Menguji kasir.js di Chromium: markup modalSuccess / modalRating / tombol Rating diambil dari kasir.php ASLI, endpoint di-mock.
Jalankan dari folder proyek:  python3 tools/uji/uji_feedback_kasir.py .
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

modal_rating = blok('<div id="modalRating"', '<div id="modalSuccess"')
modal_success = blok('<div id="modalSuccess"', '<script>')
tombol_rating = blok('<button type="button" id="btnRating"', '<button type="button" onclick="bukaModalInfoKasir()"')

HTML = f"""<!doctype html><html><body>
<div id="badgePesanan" class="hidden"></div><button id="btnPesananPelanggan"></button>
<div id="modalPesanan" class="hidden"><div id="modalPesananBox"></div></div><button id="tutupPesanan"></button><div id="daftarPesananPelanggan"></div>
<div id="pesananKosong" class="hidden"></div><div id="editBanner" class="hidden"></div><div id="cartItems"></div>
<div id="modePembayaran"><button data-mode="sekarang">Sekarang</button><button data-mode="nanti">Nanti</button></div>
<div id="methodSection"></div><div id="cashBox" class="hidden"></div><div id="qrisBox" class="hidden"></div>
<div id="paymentSubtitle"></div>
<form id="paymentForm"><button id="submitPayment" type="submit">Konfirmasi Pembayaran</button></form>
<input id="namaPelanggan" value="Budi"><input id="nomorTelepon" value=""><input id="jumlahBayar" value="">
<div class="payment-method" data-id="7" data-type="ewallet"></div>
{tombol_rating}
{modal_rating}
{modal_success}
<script>
var KASIR_CFG = {{tokoId: 1, csrf: 'TOKEN123', endpoint: '/process/transaksi/kasir_process.php', hitungan: {{belum_bayar:0, belum_bayar_qr:0}}, interval: 600000}};
var cart = [{{produk_id:1, jumlah:1, catatan_item:''}}]; var selectedPaymentId = 7; var lastTransaction = null; var cartOpen = false;
var products = [{{id:1, nama:'Nasi Goreng', harga:20000, stok:5}}, {{id:2, nama:'Es Teh', harga:5000, stok:9}}];
function cartTotal(){{ return 25000; }} function closePayment(){{}}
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
S = {'feedback': 'ok', 'rating': {'daftar': [], 'siap': 0}, 'pesanan': None, 'struk_status': 'menunggu'}

def rute(route):
    req = route.request
    if req.url.endswith('/kasir'):
        return route.fulfill(content_type='text/html', body=HTML)
    if '/process/transaksi/kasir_process.php' in req.url:
        if req.method == 'POST':
            campur = dict(re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', (req.post_data or '') + '\r\n--', re.S))
            permintaan.append(campur); aksi = campur.get('aksi')
            ok = lambda d: route.fulfill(content_type='application/json', body=json.dumps(d))
            if aksi == 'bayar': return ok({'ok': True, 'struk': {'invoice': 'INV-NEW', 'antrian': 5, 'status': 'menunggu'}})
            if aksi == 'bayar_nanti': return ok({'ok': True, 'hasil': {'pemesanan_id': 42, 'nomor_antrian': 6}})
            if aksi == 'bayar_pesanan': return ok({'ok': True, 'struk': {'invoice': 'INV-PAY', 'antrian': 8, 'status': S['struk_status']}})
            if aksi == 'feedback':
                return ok({'ok': True, 'pesan': 'ok'}) if S['feedback'] == 'ok' else ok({'ok': False, 'pesan': 'Penilaian bisa diberikan setelah pesanan selesai.'})
            if aksi == 'rating_lewati': return ok({'ok': True, 'pesan': 'Ditutup tanpa rating.'})
            if aksi == 'edit_pesanan': return ok({'ok': True, 'pesan': 'ok'})
        else:
            aksi = re.search(r'aksi=(\w+)', req.url).group(1)
            ok = lambda d: route.fulfill(content_type='application/json', body=json.dumps(d))
            if aksi == 'denyut': return ok({'ok': True, 'berubah': True, 'tanda': 't', 'stok': {}, 'hitungan': {'belum_bayar': 0, 'belum_bayar_qr': 0}, 'pesanan': [], 'rating': S['rating']})
            if aksi == 'rating_daftar': return ok({'ok': True, **S['rating']})
            if aksi == 'pesanan_belum_bayar': return ok({'ok': True, 'pesanan': [S['pesanan']], 'hitungan': {'belum_bayar': 1, 'belum_bayar_qr': 0}})
            if aksi == 'pesanan': return ok({'ok': True, 'pesanan': S['pesanan'], 'stok': {'1': {'stok': 3, 'fisik': 3, 'tertahan': 0}, '2': {'stok': 9, 'fisik': 9, 'tertahan': 0}}})
    return route.fulfill(status=404, body='')

def pesanan(status, sumber):
    return {'id': 77, 'antrian': 8, 'nama': 'Sari', 'telepon': '', 'sumber': sumber, 'status': status, 'tanggal': '2026-11-09 10:00:00', 'total': 40000,
            'dibayar': False, 'item': [{'id': 1, 'produk_id': 1, 'nama': 'Nasi Goreng', 'jumlah': 2, 'harga': 20000, 'subtotal': 40000, 'catatan': ''}]}

with sync_playwright() as p:
    br = p.chromium.launch(); pg = br.new_page(); galat = []
    pesan_dialog = []
    pg.on('pageerror', lambda e: galat.append(str(e))); pg.on('dialog', lambda d: (pesan_dialog.append(d.message), d.accept()))
    pg.route('**/*', rute); pg.goto('http://uji.local/kasir'); pg.wait_for_timeout(250)
    vis = lambda sel: pg.eval_on_selector(sel, "e => !e.classList.contains('hidden')")
    isi_cart = lambda: pg.evaluate("cart = [{produk_id:1, jumlah:1, catatan_item:''}]")
    kirim = lambda: pg.evaluate("document.getElementById('paymentForm').requestSubmit()")

    # ---- 1. bayar sekarang (pesanan baru, status menunggu): TIDAK ada rating, hanya petunjuk
    isi_cart(); kirim(); pg.wait_for_timeout(300)
    assert vis('#modalSuccess') and not vis('#fbKasir'), 'bayar sekarang: blok rating harus tersembunyi'
    assert 'Panggil & Rating' in pg.inner_text('#successHint') and vis('#successHint')
    print('OK  1. bayar sekarang: tidak ada rating, petunjuk "Panggil & Rating" tampil')
    pg.evaluate('closeSuccess()')

    # ---- 2. bayar nanti (simpan): tidak ada rating; petunjuk
    isi_cart(); pg.click('#modePembayaran [data-mode="nanti"]'); kirim(); pg.wait_for_timeout(300)
    assert vis('#modalSuccess') and not vis('#fbKasir') and 'selesai dan dibayar' in pg.inner_text('#successHint')
    print('OK  2. bayar nanti (disimpan): tidak ada rating')
    pg.evaluate('closeSuccess()'); pg.click('#modePembayaran [data-mode="sekarang"]')

    # ---- 3. daftar Panggil & Rating: lencana = jumlah SELESAI; daftar; beri rating dari daftar
    S['rating'] = {'siap': 1, 'daftar': [
        {'id': 50, 'antrian': 3, 'nama': 'Ani', 'status': 'selesai', 'tanggal': '2026-11-09 09:10:00', 'invoice': 'INV-50', 'total': 30000, 'siap': True},
        {'id': 51, 'antrian': 4, 'nama': 'Dodi', 'status': 'diproses', 'tanggal': '2026-11-09 09:20:00', 'invoice': 'INV-51', 'total': 15000, 'siap': False}]}
    pg.evaluate("document.dispatchEvent(new Event('visibilitychange'))"); pg.wait_for_timeout(300)
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(200); pg.evaluate("hideModal('modalPesanan')")   # memicu denyut(true) lewat muat awal; lanjut
    pg.evaluate("window.dispatchEvent(new Event('focus'))")
    pg.click('#btnRating'); pg.wait_for_timeout(400)
    assert vis('#modalRating') and pg.inner_text('#badgeRating') == '1' and vis('#badgeRating'), 'lencana harus 1 (yang selesai)'
    baris = pg.locator('#daftarRating > div'); assert baris.count() == 2
    assert pg.locator('[data-rate-beri]').count() == 1, 'tombol Beri Rating hanya untuk yang selesai'
    assert 'Menunggu dapur' in pg.inner_text('#daftarRating'), 'yang diproses menampilkan "menunggu dapur"'
    print('OK  3a. daftar Panggil & Rating: 2 baris, lencana 1, Beri Rating hanya untuk yang selesai')

    pg.click('[data-rate-beri="50"]'); pg.wait_for_timeout(200)
    assert not vis('#modalRating') and vis('#modalSuccess') and vis('#fbKasir')
    assert pg.inner_text('#successTitle') == 'Rating Pelanggan' and 'fa-star' in pg.get_attribute('#successIcon', 'class')
    pg.click('#fbBintang [data-bintang="5"]'); pg.fill('#fbKomentar', 'Mantap'); pg.click('#fbKirim'); pg.wait_for_timeout(300)
    fb = [x for x in permintaan if x.get('aksi') == 'feedback'][-1]
    assert fb['pemesanan_id'] == '50' and 'invoice' not in fb and fb['bintang'] == '5' and fb['komentar'] == 'Mantap', fb
    assert fb['csrf_token'] == 'TOKEN123' and fb['toko_id'] == '1'
    assert vis('#fbTerima') and pg.inner_text('#fbTerimaJudul') == 'Penilaian tersimpan'
    print('OK  3b. Panggil & Beri Rating: jendela mode rating (ikon bintang), kirim pemesanan_id + bintang + komentar')
    pg.evaluate('closeSuccess()')

    # ---- 4. "Tidak ada rating" dari daftar (konfirmasi diterima otomatis)
    pg.click('#btnRating'); pg.wait_for_timeout(300)
    pg.click('[data-rate-lewati="51"]'); pg.wait_for_timeout(300)
    lw = [x for x in permintaan if x.get('aksi') == 'rating_lewati'][-1]
    assert lw['pemesanan_id'] == '51' and 'invoice' not in lw and lw['csrf_token'] == 'TOKEN123', lw
    print('OK  4. "Tidak ada rating" dari daftar: rating_lewati dikirim dengan pemesanan_id')
    pg.evaluate("hideModal('modalRating')")

    # ---- 5. bayar pesanan KASIR yang SELESAI (bayar nanti, dilunasi): rating muncul (invoice)
    S['pesanan'] = pesanan('selesai', 'kasir'); S['struk_status'] = 'selesai'
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    assert pg.evaluate("KasirPesanan.mode().terkunci === true && KasirPesanan.bolehTambah() === false")
    kirim(); pg.wait_for_timeout(300)
    assert vis('#fbKasir') and 'fa-check' in pg.get_attribute('#successIcon', 'class')
    pg.click('#fbBintang [data-bintang="4"]'); pg.click('#fbKirim'); pg.wait_for_timeout(300)
    fb = [x for x in permintaan if x.get('aksi') == 'feedback'][-1]
    assert fb['invoice'] == 'INV-PAY' and 'pemesanan_id' not in fb, fb
    print('OK  5. kasir selesai lalu dibayar: rating muncul di jendela sukses, dikirim lewat invoice')
    pg.evaluate('closeSuccess()')

    # ---- 6. pesanan QR ORDER selesai dibayar di kasir: TIDAK ada rating di Kasir
    S['pesanan'] = pesanan('selesai', 'qr_order')
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    kirim(); pg.wait_for_timeout(300)
    assert not vis('#fbKasir') and 'dinilai pelanggan sendiri' in pg.inner_text('#successHint')
    print('OK  6. QR Order dibayar di kasir: tidak ada rating di Kasir (pelanggan menilai sendiri)')
    pg.evaluate('closeSuccess()')

    # ---- 7. kasir DIPROSES lalu dibayar: tanpa rating (belum selesai) + petunjuk
    S['pesanan'] = pesanan('diproses', 'kasir'); S['struk_status'] = 'diproses'
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    kirim(); pg.wait_for_timeout(300)
    assert not vis('#fbKasir') and 'Panggil & Rating' in pg.inner_text('#successHint')
    print('OK  7. kasir diproses lalu dibayar: tidak ada rating, petunjuk Panggil & Rating')
    pg.evaluate('closeSuccess()')

    # ---- 8. mode edit: aturan per status
    S['pesanan'] = pesanan('diproses', 'kasir')
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    r = pg.evaluate("({tambah: KasirPesanan.bolehTambah(), minNasi: KasirPesanan.batasMin(1), minTeh: KasirPesanan.batasMin(2), stokNasi: getProduct(1).stok, stokTeh: getProduct(2).stok})")
    assert r == {'tambah': True, 'minNasi': 2, 'minTeh': 0, 'stokNasi': 5, 'stokTeh': 9}, r   # stok Nasi = 2 (porsi sudah dikerjakan) + 3 tersedia
    banner = pg.inner_text('#editBanner')
    assert 'DITAMBAH' in banner and 'Simpan Tambahan' in banner and 'Batalkan Pesanan' not in banner, banner
    print('OK  8a. diproses: boleh tambah, porsi lama minimal 2, batas stok = porsi lama + tersedia (5), tombol Batalkan tidak ada')
    S['pesanan'] = pesanan('menunggu', 'kasir')
    pg.click('#btnKeluarMode'); pg.wait_for_timeout(200)
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    r = pg.evaluate("({tambah: KasirPesanan.bolehTambah(), minNasi: KasirPesanan.batasMin(1)})")
    assert r == {'tambah': True, 'minNasi': 0}, r
    assert 'Batalkan Pesanan' in pg.inner_text('#editBanner') and 'Simpan Perubahan' in pg.inner_text('#editBanner')
    print('OK  8b. menunggu: boleh tambah dan kurangi (batas min 0), tombol Batalkan ada')
    S['pesanan'] = pesanan('selesai', 'kasir')
    pg.click('#btnKeluarMode'); pg.wait_for_timeout(200)
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    assert pg.evaluate("KasirPesanan.bolehTambah()") is False
    print('OK  8c. selesai: terkunci (tidak boleh tambah)')

    # ---- 9. 'Tidak ada rating' dari jendela sukses (rating terbuka lalu ditutup)
    pg.click('#btnKeluarMode'); pg.wait_for_timeout(200)
    S['pesanan'] = pesanan('selesai', 'kasir'); S['struk_status'] = 'selesai'
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    kirim(); pg.wait_for_timeout(300)
    pg.click('#fbLewati'); pg.wait_for_timeout(300)
    lw = [x for x in permintaan if x.get('aksi') == 'rating_lewati'][-1]
    assert lw['invoice'] == 'INV-PAY' and vis('#fbTerima') and pg.inner_text('#fbTerimaJudul') == 'Ditutup tanpa rating', lw
    print('OK  9. "Tidak ada rating" di jendela sukses: rating_lewati lewat invoice, jendela menampilkan "Ditutup tanpa rating"')

    # ---- 10. ditolak server: pesan galat, formulir tetap
    S['feedback'] = 'tolak'; pg.evaluate('closeSuccess()')
    S['pesanan'] = pesanan('selesai', 'kasir')
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    kirim(); pg.wait_for_timeout(300)
    pg.click('#fbBintang [data-bintang="1"]'); pg.click('#fbKirim'); pg.wait_for_timeout(300)
    assert vis('#fbForm') and not pg.is_disabled('#fbKirim') and 'setelah pesanan selesai' in pg.inner_text('#kasirToast')
    print('OK  10. ditolak server: pesan tampil, formulir tetap, tombol aktif lagi')

    # ---- 11. PENJAGA keranjang (fungsi asli kasir.php): diproses = hanya tambah
    S['pesanan'] = pesanan('diproses', 'kasir')
    pg.evaluate("document.getElementById('btnKeluarMode') && document.getElementById('btnKeluarMode').click()"); pg.wait_for_timeout(200)
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    pesan_dialog.clear()
    assert pg.evaluate("cart.map(c => [c.produk_id, c.jumlah])") == [[1, 2]]
    pg.evaluate("changeQty(0, -1)")
    assert pg.evaluate("cart[0].jumlah") == 2 and 'tidak bisa dikurangi' in pesan_dialog[-1], 'porsi yang sudah dikerjakan tidak boleh dikurangi'
    pg.evaluate("removeItem(0)")
    assert pg.evaluate("cart.length") == 1 and 'tidak bisa dihapus' in pesan_dialog[-1], 'produk yang sudah dikerjakan tidak boleh dihapus'
    pg.evaluate("openNote(0)")
    assert 'catatan produk ini tidak bisa diubah' in pesan_dialog[-1], 'catatan baris lama terkunci'
    pg.evaluate("changeQty(0, 1)")
    assert pg.evaluate("cart[0].jumlah") == 3, 'menambah porsi boleh'
    pg.evaluate("changeQty(0, 1); changeQty(0, 1)")
    assert pg.evaluate("cart[0].jumlah") == 5, 'sampai batas: porsi lama (2) + stok tersedia (3) = 5'
    pg.evaluate("changeQty(0, 1)")
    assert pg.evaluate("cart[0].jumlah") == 5 and 'hanya tersedia' in pesan_dialog[-1], 'lewat batas stok ditolak'
    pg.evaluate("tambahProduk(2)")
    assert pg.evaluate("cart.map(c => [c.produk_id, c.jumlah])") == [[1, 5], [2, 1]], 'produk baru boleh ditambah'
    pg.evaluate("changeQty(1, -1)")
    assert pg.evaluate("cart.length") == 1, 'produk TAMBAHAN (baru) boleh dikurangi / dihapus lagi'
    # tombol keranjang: baris lama terkunci secara visual
    pg.evaluate("tambahProduk(2); document.getElementById('cartItems').innerHTML = '<div class=\"kasir-cart-item\"><button onclick=\"removeItem(0)\"></button><button onclick=\"changeQty(0,-1)\"></button><button onclick=\"changeQty(0,1)\"></button><button onclick=\"openNote(0)\"></button></div><div class=\"kasir-cart-item\"><button onclick=\"removeItem(1)\"></button><button onclick=\"changeQty(1,-1)\"></button></div>'; kasirSetelahRender()")
    dis = pg.evaluate("[...document.querySelectorAll('#cartItems button')].map(b => b.disabled)")
    assert dis == [True, False, False, True, False, False], dis   # baris 0 (porsi 5 > min 2): hapus+catatan terkunci, kurang masih boleh; baris 1 baru: bebas
    print('OK  11a. diproses: porsi lama tidak bisa dikurangi / dihapus / diubah catatannya, bisa ditambah sampai porsi lama + stok tersedia, produk baru bebas')

    S['pesanan'] = pesanan('menunggu', 'kasir')
    pg.click('#btnKeluarMode'); pg.wait_for_timeout(200)
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    pg.evaluate("changeQty(0, -1)"); assert pg.evaluate("cart[0].jumlah") == 1, 'menunggu: boleh dikurangi'
    pg.evaluate("tambahProduk(2)"); assert pg.evaluate("cart.length") == 2, 'menunggu: boleh tambah produk baru'
    pg.evaluate("removeItem(0)"); assert pg.evaluate("cart.length") == 1, 'menunggu: boleh hapus baris'
    print('OK  11b. menunggu: bebas kurangi, hapus, dan tambah produk baru')

    S['pesanan'] = pesanan('selesai', 'kasir')
    pg.click('#btnKeluarMode'); pg.wait_for_timeout(200)
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    pesan_dialog.clear(); pg.evaluate("tambahProduk(2)")
    assert 'sudah selesai' in pesan_dialog[-1] and pg.evaluate("cart.length") == 1, 'selesai: tidak boleh tambah produk'
    print('OK  11c. selesai: tambah produk ditolak')

    # ---- 12. Simpan Tambahan (diproses): items terkirim, lalu batas minimum menyesuaikan yang baru disimpan
    S['pesanan'] = pesanan('diproses', 'kasir')
    pg.click('#btnKeluarMode'); pg.wait_for_timeout(200)
    pg.click('#btnPesananPelanggan'); pg.wait_for_timeout(300); pg.click('.pesanan-kartu'); pg.wait_for_timeout(400)
    pg.evaluate("tambahProduk(2); changeQty(0, 1)")                       # +1 Es Teh (baru), Nasi 2 -> 3
    nasi_es = pesanan('diproses', 'kasir'); nasi_es['item'] = [
        {'id': 1, 'produk_id': 1, 'nama': 'Nasi Goreng', 'jumlah': 3, 'harga': 20000, 'subtotal': 60000, 'catatan': ''},
        {'id': 2, 'produk_id': 2, 'nama': 'Es Teh', 'jumlah': 1, 'harga': 5000, 'subtotal': 5000, 'catatan': ''}]
    S['pesanan'] = nasi_es                                                  # keadaan server SESUDAH disimpan
    pg.click('#btnSimpanEdit'); pg.wait_for_timeout(500)
    ed = [x for x in permintaan if x.get('aksi') == 'edit_pesanan'][-1]
    isi = json.loads(ed['items'])
    assert ed['pemesanan_id'] == '77' and [(i['produk_id'], i['jumlah']) for i in isi] == [(1, 3), (2, 1)], ed
    assert pg.evaluate("[KasirPesanan.batasMin(1), KasirPesanan.batasMin(2)]") == [3, 1], 'sesudah disimpan, porsi baru juga jadi batas minimum'
    assert 'item baru menunggu diproses' in pg.inner_text('#kasirToast')   # 13-11-2026: stok baru berkurang saat item diproses dapur
    print('OK  12. Simpan Tambahan: items dikirim, batas minimum diperbarui dari server (3 dan 1), toast menyebut item baru menunggu diproses (stok per item, 13-11-2026)')

    assert not galat, galat
    br.close()
print('\nSEMUA UJI KASIR LOLOS')
