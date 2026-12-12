"""
tools/uji/uji_tagihan_dapur.py (13-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Menguji di Chromium dengan markup ASLI dari PHP (tag PHP dibuang) dan endpoint di-mock:
  A. tagihan.php + tagihan.js : kartu ringkasan, saringan jenis, form hutang dengan "uang masuk ke akun", bayar piutang,
     piutang dari Kasir terkunci, detail riwayat uang
  B. daftar_pesanan.php + daftar_pesanan.js : tampilan Per Item & Per Pesanan, Proses / Selesai per item, Proses Semua,
     tombol Batalkan hanya bila belum ada item dikerjakan
Jalankan dari folder proyek:  python3 tools/uji/uji_tagihan_dapur.py .
"""
import re, json, sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'

def ambil_markup(path, awal, akhir_marker, ganti=None):
    t = open(ROOT + path, encoding='utf-8').read()
    a = t.index(awal); b = t.index(akhir_marker, a)
    isi = t[a:b]
    for k, v in (ganti or {}).items():
        isi = isi.replace(k, v)
    isi = re.sub(r'<\?php.*?\?>', '', isi, flags=re.S)
    isi = re.sub(r'<\?=.*?\?>', '', isi, flags=re.S)
    assert '<?' not in isi, path
    return isi

KELAS = 'w-full border rounded-xl px-3 py-2.5'
tagihan_html = ambil_markup('pages/halaman-owner/halaman-toko/keuangan/tagihan.php', '<main', '<script>', {'<?= $kelas_input ?>': KELAS})
tagihan_js = open(ROOT + 'assets/js/halaman-owner/tagihan.js', encoding='utf-8').read()
dapur_html = ambil_markup('pages/halaman-owner/halaman-toko/transaksi/daftar_pesanan.php', '<main', '<script>')
dapur_js = open(ROOT + 'assets/js/halaman-owner/daftar_pesanan.js', encoding='utf-8').read()

PAGE_TAGIHAN = f"""<!doctype html><html><body>{tagihan_html}
<script>window.TAGIHAN_CFG = {{tokoId: 1, csrf: 'TOK', endpoint: '/process/keuangan/tagihan_process.php', halamanAkun: '/akun'}};</script>
<script>{tagihan_js}</script></body></html>"""

PAGE_DAPUR = f"""<!doctype html><html><body>{dapur_html}
<script>window.DAFTAR_PESANAN_CFG = {{tokoId: 1, csrf: 'TOK', endpoint: '/process/transaksi/pesanan_process.php', interval: 600000}};</script>
<script>{dapur_js}</script></body></html>"""

# ------------------------------------------------------------------ mock tagihan
akun = [{'id': 7, 'nama': 'Kas Tunai', 'jenis': 'tunai', 'saldo': 500000.0, 'utama': True}, {'id': 8, 'nama': 'BCA', 'jenis': 'bank', 'saldo': 2000000.0, 'utama': False}]
def tg(i, jenis, nama, total, sisa, status, **kw):
    d = {'id': i, 'nama': nama, 'pihak': '', 'telepon': '', 'keterangan': '', 'jenis': jenis, 'total': total, 'sisa': sisa, 'dibayar': total - sisa, 'bunga': 0.0,
         'tenggat': '2026-11-20', 'status': status, 'frekuensi': 'sekali', 'dari_kasir': False, 'antrian': None, 'jumlah_bayar': 0, 'selisih_hari': 6, 'terlambat': False}
    d.update(kw); return d
TAG = [tg(1, 'hutang', 'Hutang Toko Makmur', 1000000.0, 1000000.0, 'belum_lunas', pihak='Toko Makmur', selisih_hari=-3, terlambat=True, tenggat='2026-11-10'),
       tg(2, 'piutang', 'Pesanan #8 - Sari', 40000.0, 40000.0, 'belum_lunas', pihak='Sari', telepon='0812', dari_kasir=True, antrian=8),
       tg(3, 'operasional', 'Listrik', 300000.0, 100000.0, 'sebagian', jumlah_bayar=1, frekuensi='bulanan')]
reqT = []

def rute_tagihan(route):
    req = route.request
    if req.url.endswith('/tagihan'):
        return route.fulfill(content_type='text/html', body=PAGE_TAGIHAN)
    if '/process/keuangan/tagihan_process.php' in req.url:
        ok = lambda d: route.fulfill(content_type='application/json', body=json.dumps(d))
        if req.method == 'POST':
            campur = dict(re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', (req.post_data or '') + '\r\n--', re.S)); reqT.append(campur)
            return ok({'ok': True, 'pesan': 'Berhasil.'})
        aksi = re.search(r'aksi=(\w+)', req.url).group(1); reqT.append({'GET': aksi, 'url': req.url})
        if aksi == 'daftar':
            jenis = re.search(r'jenis=(\w*)', req.url).group(1)
            daftar = [t for t in TAG if not jenis or t['jenis'] == jenis]
            return ok({'ok': True, 'skema_siap': True, 'bisa_kelola': True, 'tagihan': daftar, 'akun': akun,
                       'ringkasan': {'sisa_hutang': 1000000.0, 'sisa_piutang': 40000.0, 'sisa_operasional': 100000.0, 'lewat_tenggat': 1, 'n_hutang': 1, 'n_piutang': 1, 'n_operasional': 1}})
        if aksi == 'detail':
            return ok({'ok': True, 'tagihan': TAG[2], 'pembayaran': [{'id': 1, 'jenis': 'bayar', 'nominal': 200000.0, 'tanggal': '2026-11-12', 'keterangan': 'cicil', 'akun': 'Kas Tunai', 'oleh': 'Owner', 'waktu': ''}]})
    return route.fulfill(status=404, body='')

# ------------------------------------------------------------------ mock dapur
def it(i, nama, jml, st, tambahan=False, catatan=''):
    return {'id': i, 'produk_id': i, 'nama': nama, 'jumlah': jml, 'harga': 10000, 'subtotal': 10000 * jml, 'catatan': catatan, 'mode_stok': 'otomatis',
            'takaran_diedit': False, 'status': st, 'stok_terpotong': st != 'menunggu', 'tambahan': tambahan, 'diproses_pada': None, 'selesai_pada': None}
def hitung(items):
    h = {'menunggu': 0, 'diproses': 0, 'selesai': 0, 'batal': 0}
    for i in items: h[i['status']] += 1
    return h
def pes(i, antri, nama, status, items):
    return {'id': i, 'antrian': antri, 'nama': nama, 'telepon': '', 'sumber': 'qr_order', 'status': status, 'tanggal': '2026-11-13 10:00:00', 'diproses_pada': None, 'selesai_pada': None,
            'total': sum(x['subtotal'] for x in items), 'dibayar': False, 'invoice': '', 'metode': '', 'berhutang': False, 'piutang_id': 0, 'piutang_sisa': 0, 'piutang_status': '',
            'stok_terpotong': False, 'tambahan': 0, 'hitung_item': hitung(items), 'ada_terkunci': any(x['status'] != 'menunggu' for x in items), 'item': items, 'item_kasir': []}
DAP = {'pesanan': [pes(1, 5, 'Budi', 'menunggu', [it(11, 'Nasi Goreng', 2, 'menunggu'), it(12, 'Es Teh', 1, 'menunggu')]),
                   pes(2, 6, 'Sari', 'diproses', [it(21, 'Mie Ayam', 1, 'diproses'), it(22, 'Es Jeruk', 1, 'selesai'), it(23, 'Kerupuk', 1, 'menunggu', True)])]}
reqD = []

def rute_dapur(route):
    req = route.request
    if req.url.endswith('/dapur'):
        return route.fulfill(content_type='text/html', body=PAGE_DAPUR)
    if '/process/transaksi/pesanan_process.php' in req.url:
        ok = lambda d: route.fulfill(content_type='application/json', body=json.dumps(d))
        if req.method == 'POST':
            campur = dict(re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', (req.post_data or '') + '\r\n--', re.S)); reqD.append(campur)
            if campur['aksi'] == 'proses_item':
                for o in DAP['pesanan']:
                    for x in o['item']:
                        if x['id'] == int(campur['detail_id']): x['status'] = 'diproses'; x['stok_terpotong'] = True
                    o['hitung_item'] = hitung(o['item']); o['ada_terkunci'] = any(x['status'] != 'menunggu' for x in o['item'])
                    if o['hitung_item']['diproses'] and o['status'] == 'menunggu': o['status'] = 'diproses'
            return ok({'ok': True, 'pesan': 'ok'})
        aksi = re.search(r'aksi=(\w+)', req.url).group(1)
        if aksi == 'daftar':
            n = sum(o['hitung_item']['menunggu'] for o in DAP['pesanan']); d = sum(o['hitung_item']['diproses'] for o in DAP['pesanan'])
            return ok({'ok': True, 'berubah': True, 'tanda': str(len(reqD)) + 'x', 'pesanan': DAP['pesanan'],
                       'hitungan': {'menunggu': 1, 'diproses': 1, 'selesai_hari_ini': 0, 'belum_bayar': 2, 'belum_bayar_qr': 2, 'item_menunggu': n, 'item_diproses': d}})
        if aksi == 'detail': return ok({'ok': True, 'riwayat': [], 'takaran': []})
    return route.fulfill(status=404, body='')

with sync_playwright() as p:
    br = p.chromium.launch(); galat = []

    # ======================= A. TAGIHAN =======================
    pg = br.new_page(); pg.on('pageerror', lambda e: galat.append('tagihan: ' + str(e))); pg.on('dialog', lambda d: d.accept())
    pg.route('**/*', rute_tagihan); pg.goto('http://uji.local/tagihan'); pg.wait_for_timeout(500)
    assert pg.inner_text('#tgSisaHutang') == 'Rp 1.000.000' and pg.inner_text('#tgSisaPiutang') == 'Rp 40.000', 'kartu ringkasan'
    assert pg.locator('#tgTabel tr').count() == 3 and 'Lewat 3 hari' in pg.inner_text('#tgTabel') and 'Terlambat' in pg.inner_text('#tgTabel')
    assert 'DARI KASIR #8' in pg.inner_text('#tgTabel')
    assert pg.locator('#tgTabel [data-aksi="hapus"]').count() == 1, 'Hapus hanya untuk hutang tanpa pembayaran (bukan piutang Kasir / yang sudah dicicil)'
    print('OK  A1. ringkasan, 3 baris, terlambat, lencana DARI KASIR, Hapus hanya pada tagihan yang boleh dihapus')

    pg.click('.tg-jenis[data-jenis="piutang"]'); pg.wait_for_timeout(300)
    assert any(r.get('GET') == 'daftar' and 'jenis=piutang' in r['url'] for r in reqT) and pg.locator('#tgTabel tr').count() == 1
    pg.click('.tg-jenis[data-jenis=""]'); pg.wait_for_timeout(300)
    print('OK  A2. saringan jenis Piutang dikirim ke server')

    # form hutang baru dengan uang masuk ke akun
    pg.click('#tgTambah'); pg.wait_for_timeout(100)
    assert not pg.eval_on_selector('#tgKasBox', "e => e.classList.contains('hidden')"), 'hutang: kotak pergerakan kas tampil'
    assert 'MASUK' in pg.inner_text('#tgKasJudul')
    pg.click('.tg-pilih[data-pilih="operasional"]'); assert pg.eval_on_selector('#tgKasBox', "e => e.classList.contains('hidden')"), 'biaya: tidak ada pergerakan kas awal'
    pg.click('.tg-pilih[data-pilih="piutang"]'); assert 'KELUAR' in pg.inner_text('#tgKasJudul')
    pg.click('.tg-pilih[data-pilih="hutang"]')
    pg.fill('#tgNama', 'Pinjaman modal'); pg.fill('#tgPihak', 'Pak Andi'); pg.fill('#tgPokok', '1000000'); pg.fill('#tgBunga', '10')
    assert 'Rp 1.100.000' in pg.inner_text('#tgTotalHint'), pg.inner_text('#tgTotalHint')
    pg.check('#tgCatatKas'); assert not pg.eval_on_selector('#tgKasAkunWrap', "e => e.classList.contains('hidden')")
    pg.select_option('#tgKasAkun', '8')
    pg.click('#tgSimpan'); pg.wait_for_timeout(400)
    r = [x for x in reqT if x.get('aksi') == 'simpan'][-1]
    assert r['jenis'] == 'hutang' and r['pokok'] == '1000000' and r['bunga_persen'] == '10' and r['catat_kas'] == '1' and r['akun_pembayaran_id'] == '8' and r['id'] == '0', r
    print('OK  A3. form hutang: total dengan bunga 1.100.000, centang uang masuk ke akun BCA, payload simpan benar; biaya tanpa kas awal')

    # tanpa centang: tidak ada catat_kas
    pg.click('#tgTambah'); pg.fill('#tgNama', 'Beli bahan tempo'); pg.fill('#tgPokok', '50000'); pg.click('#tgSimpan'); pg.wait_for_timeout(300)
    r = [x for x in reqT if x.get('aksi') == 'simpan'][-1]
    assert 'catat_kas' not in r and 'akun_pembayaran_id' not in r, r
    print('OK  A4. tanpa centang kas: payload tidak membawa catat_kas / akun (kas tidak berubah)')

    # bayar piutang -> uang MASUK ; piutang kasir terkunci saat ubah
    pg.click('#tgTabel [data-aksi="bayar"][data-id="2"]'); pg.wait_for_timeout(100)
    assert 'Terima Cicilan' in pg.inner_text('#tgBayarJudul') and pg.input_value('#tgBayarNominal') == '40000'
    assert pg.input_value('#tgBayarAkun') == '7', 'akun utama terpilih'
    pg.fill('#tgBayarNominal', '15000'); pg.click('#tgBayarSimpan'); pg.wait_for_timeout(400)
    r = [x for x in reqT if x.get('aksi') == 'bayar'][-1]
    assert r['tagihan_id'] == '2' and r['nominal'] == '15000' and r['akun_pembayaran_id'] == '7', r
    print('OK  A5. terima cicilan piutang Kasir: judul Terima, nominal awal = sisa, akun utama default, "Tanpa akun" bisa dipilih')

    pg.click('#tgTabel [data-aksi="ubah"][data-id="2"]'); pg.wait_for_timeout(100)
    assert pg.is_disabled('#tgPokok') and 'pesanan Kasir' in pg.inner_text('#tgFormKunci')
    pg.click('#tgModal [data-tutup="tgModal"] >> nth=0')
    pg.click('#tgTabel [data-aksi="detail"][data-id="3"]'); pg.wait_for_timeout(300)
    assert 'Pembayaran' in pg.inner_text('#tgDetailIsi') and 'Rp 200.000' in pg.inner_text('#tgDetailIsi')
    print('OK  A6. piutang dari Kasir: nominal terkunci; detail menampilkan riwayat uang')
    pg.close()

    # ======================= B. DAPUR =======================
    pg = br.new_page(); pg.on('pageerror', lambda e: galat.append('dapur: ' + str(e))); pg.on('dialog', lambda d: d.accept())
    pg.route('**/*', rute_dapur); pg.goto('http://uji.local/dapur'); pg.wait_for_timeout(500)
    kartu = pg.locator('#dpGrid > div').count()
    assert kartu == 4, f'tampilan Per Item: 4 item aktif (2 menunggu Budi + 1 dimasak + 1 menunggu Sari), dapat {kartu}'
    assert 'Perlu dikerjakan sekarang' in pg.inner_text('#dpRingkasItem') and 'Nasi Goreng' in pg.inner_text('#dpRingkasItem')
    assert pg.inner_text('#cntAktif') == '4' and pg.inner_text('#dpSatuanHitung') == 'item'
    assert 'TAMBAHAN' in pg.inner_text('#dpGrid')
    print('OK  B1. Per Item: 4 kartu item, ringkasan "perlu dikerjakan", hitung 4 item, lencana TAMBAHAN')

    pg.click('#dpGrid [data-item-aksi="proses_item"][data-detail="11"]'); pg.wait_for_timeout(500)
    r = [x for x in reqD if x.get('aksi') == 'proses_item'][-1]
    assert r['detail_id'] == '11', r
    print('OK  B2. tombol Proses pada item mengirim proses_item + detail_id (tanpa konfirmasi)')

    pg.click('.dp-tampil[data-tampil="pesanan"]'); pg.wait_for_timeout(200)
    assert pg.locator('#dpGrid > div').count() == 2 and '2 dari 3' not in pg.inner_text('#dpGrid')
    teks = pg.inner_text('#dpGrid')
    assert '1 dari 3 item selesai' in teks and 'Budi' in teks and 'Sari' in teks and 'Mie Ayam' in teks, teks
    assert pg.inner_text('#cntAktif') == '2' and pg.inner_text('#dpSatuanHitung') == 'pesanan'
    print('OK  B3. Per Pesanan: 2 kartu (Budi, Sari) dengan rincian item + progres 1 dari 3 selesai')

    pg.click('#dpGrid [data-buka="1"]'); pg.wait_for_timeout(400)
    aksi = pg.inner_text('#dpDetailAksi')
    assert 'Proses Semua' in aksi and 'Selesaikan Semua' in aksi and 'Batalkan' not in aksi, aksi   # pesanan Budi: item 11 sudah diproses
    pg.keyboard.press('Escape'); pg.wait_for_timeout(300)
    pg.click('#dpGrid [data-buka="2"]'); pg.wait_for_timeout(400)
    assert 'Batalkan' not in pg.inner_text('#dpDetailAksi'), 'sebagian item sudah dikerjakan: tidak bisa dibatalkan'
    print('OK  B4. modal detail: Proses Semua / Selesaikan Semua sesuai status item; Batalkan tidak muncul setelah ada item dikerjakan')
    pg.close()

    assert not galat, galat
    br.close()
print('\nSEMUA UJI TAGIHAN & DAPUR LOLOS')
