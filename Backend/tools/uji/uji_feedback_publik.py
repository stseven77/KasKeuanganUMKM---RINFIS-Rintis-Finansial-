"""
Tools/uji/uji_feedback_publik.py (09-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Jalankan dari folder proyek:  python3 tools/uji/uji_feedback_publik.py .
"""
import re, json, sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
js = open(ROOT+'assets/js/halaman-publik/pesan_makanan.js', encoding='utf-8').read()
KODE = 'a' * 32

HTML = f"""<!doctype html><html><body>
<button id="tombolTema"><i id="ikonTema"></i></button>
<section id="panelLacak" class="hidden"></section>
<input id="cariMenu"><button id="hapusCari" class="hidden"></button>
<div id="gridMenu"></div><span id="jumlahMenu"></span><div id="menuKosong" class="hidden"></div>
<div id="panelBackdrop" class="hidden"></div>
<aside id="panelPesanan"><button id="tombolPanel"></button><span id="jumlahMobile"></span><span id="totalMobile"></span><i id="panelPanah"></i>
<div id="jumlahDesktop"></div><button id="kosongkanKeranjang"></button><div id="keranjangKosong"></div><div id="daftarKeranjang"></div>
<div id="kotakPelanggan" class="hidden"></div><input id="namaPelanggan"><input id="nomorTelepon"><input id="websiteJebakan">
<strong id="totalKeranjang"></strong><button id="tombolKirim"><span id="teksKirim"></span></button></aside>
<div id="modalCatatan"><div id="modalCatatanBox"></div><div id="namaProdukCatatan"></div><textarea id="isiCatatan"></textarea>
<button id="tutupCatatanX"></button><button id="batalCatatan"></button><button id="simpanCatatan"></button></div>
<div id="overlayAntri" class="hidden"></div><div id="toast"></div>
<script>window.MENU_DATA={{produk:[]}}; window.PESAN_CFG={{tokoId:1, endpoint:'/process/halaman-publik/pesan_process.php'}}; window.RinfisStruk={{unduhPNG(){{}}}};</script>
<script>{js}</script></body></html>"""

state = {'dibayar': False, 'fase': 'menunggu', 'tanda': 't0', 'feedback_balasan': 'ok', 'feedback_status': None}
kiriman = []

def status_json():
    st = {'kode': KODE, 'nama': 'Budi', 'tahap': 'menunggu' if state['fase'] == 'menunggu' else 'selesai',
          'antrian': 3, 'total': 25000, 'dibayar': state['dibayar'], 'metode': '', 'item': [{'nama': 'Nasi', 'jumlah': 1, 'harga': 25000, 'catatan': ''}], 'struk': None}
    if st['tahap'] == 'selesai':
        st['feedback'] = state['feedback_status']          # None = belum dinilai
    return {'ok': True, 'berubah': True, 'tanda': state['tanda'], 'status': st}

def rute(route):
    r = route.request
    if r.url.endswith('/halaman'):
        return route.fulfill(content_type='text/html', body=HTML)
    if 'pesan_process.php' in r.url:
        if r.method == 'POST':
            campur = dict(re.findall(r'name="([^"]+)"\r\n\r\n(.*?)\r\n--', (r.post_data or '') + '\r\n--', re.S))
            kiriman.append(campur)
            if campur.get('aksi') == 'feedback':
                if state['feedback_balasan'] == 'ok':
                    return route.fulfill(content_type='application/json', body=json.dumps({'ok': True, 'pesan': 'Terima kasih atas penilaian Anda!',
                        'feedback': {'bintang': int(campur['bintang']), 'komentar': campur.get('komentar') or None}}))
                return route.fulfill(content_type='application/json', body=json.dumps({'ok': False, 'pesan': 'Penilaian bisa diberikan setelah pesanan Anda selesai.'}))
        q = r.url
        if 'aksi=status' in q:
            if f"tanda={state['tanda']}" in q:    # sama seperti server: tidak berubah -> jawaban ringan
                return route.fulfill(content_type='application/json', body=json.dumps({'ok': True, 'berubah': False, 'tanda': state['tanda']}))
            return route.fulfill(content_type='application/json', body=json.dumps(status_json()))
        if 'aksi=stok' in q:
            return route.fulfill(content_type='application/json', body=json.dumps({'ok': True, 'berubah': False, 'tanda': 'x'}))
    return route.fulfill(status=404, body='')

INIT = f"""
const si = window.setInterval; window.setInterval = (f, t) => si(f, Math.min(t, 250));
if (!localStorage.getItem('rinfis_pesanan_1')) localStorage.setItem('rinfis_pesanan_1', JSON.stringify([{{kode: '{KODE}', t: Date.now()}}]));
"""

def baru(br):
    pg = br.new_page(); galat = []
    pg.on('pageerror', lambda e: galat.append(str(e)))
    pg.add_init_script(INIT); pg.route('**/*', rute)
    pg.goto('http://uji.local/halaman'); return pg, galat

def ada(pg, sel): return pg.locator(sel).count() > 0

with sync_playwright() as p:
    br = p.chromium.launch()

    # A. menunggu -> tidak ada formulir
    pg, galat = baru(br); pg.wait_for_timeout(700)
    assert 'Antrean #3' in pg.inner_text('#panelLacak')
    assert not ada(pg, '[data-bintang]'), 'formulir TIDAK boleh muncul sebelum pesanan selesai'
    print('OK  A. pesanan menunggu: tidak ada formulir penilaian')

    # A2. selesai tapi BELUM dibayar -> tidak ada formulir, hanya catatan
    state.update(fase='selesai', tanda='t0b'); pg.wait_for_timeout(900)
    assert not ada(pg, '[data-bintang]') and 'dibuka setelah pesanan dibayar' in pg.inner_text('#panelLacak')
    print('OK  A2. selesai tapi belum dibayar: tidak ada formulir, ada catatan "dibuka setelah pesanan dibayar"')

    # B. selesai DAN dibayar -> formulir muncul (5 bintang, tombol nonaktif)
    state.update(dibayar=True, tanda='t1'); pg.wait_for_timeout(900)
    assert pg.locator('[data-bintang]').count() == 5 and pg.is_disabled('[data-fb-kirim]')
    assert pg.inner_text('[data-fb-label]') == 'Pilih bintang' and pg.locator('[data-fb-lewati]').count() == 1
    print('OK  B. selesai + dibayar: formulir 5 bintang muncul, tombol kirim nonaktif, ada "Tidak ada rating"')

    # C. pilih bintang + ketik komentar, lalu status berubah (kartu digambar ulang) -> draf TIDAK hilang
    pg.click('[data-bintang="4"]'); pg.fill('[data-fb-komentar]', 'Rasanya mantap')
    assert not pg.is_disabled('[data-fb-kirim]') and pg.inner_text('[data-fb-label]') == 'Bagus'
    state.update(tanda='t2'); pg.wait_for_timeout(900)      # server melaporkan perubahan -> gambarLacak()
    assert pg.input_value('[data-fb-komentar]') == 'Rasanya mantap', 'komentar hilang saat kartu digambar ulang'
    isi = pg.eval_on_selector_all('[data-bintang]', "els => els.map(e => e.classList.contains('text-amber-400'))")
    assert isi == [True, True, True, True, False], isi
    print('OK  C. kartu digambar ulang (status berubah): bintang dan komentar yang diketik tetap ada')

    # D. kirim -> kartu "terima kasih" dengan 4 bintang + komentar; kiriman benar
    pg.click('[data-fb-kirim]'); pg.wait_for_timeout(500)
    fb = [k for k in kiriman if k.get('aksi') == 'feedback'][-1]
    assert fb['kode'] == KODE and fb['bintang'] == '4' and fb['komentar'] == 'Rasanya mantap', fb
    assert 'toko_id' not in fb, 'toko tidak boleh dikirim klien: server menurunkannya dari kode'
    txt = pg.inner_text('#panelLacak')
    assert 'Terima kasih atas penilaian Anda' in txt and 'Rasanya mantap' in txt and not ada(pg, '[data-bintang]')
    n_isi = pg.locator('#panelLacak i.fa-star.text-amber-400').count()
    assert n_isi == 4, n_isi
    print('OK  D. kirim: kode+bintang+komentar terkirim (tanpa toko_id), kartu "terima kasih" dengan 4 bintang')

    # E. polling lanjut -> tetap "terima kasih" (tidak kembali ke formulir)
    # E1. server sudah mencatat feedback dan status berubah lagi -> tetap kartu "terima kasih"
    state.update(tanda='t3', feedback_status={'bintang': 4, 'komentar': 'Rasanya mantap'}); pg.wait_for_timeout(900)
    assert not ada(pg, '[data-bintang]') and 'Rasanya mantap' in pg.inner_text('#panelLacak')
    # E2. server membalas feedback=None (tertinggal) padahal klien sudah mengirim -> formulir TIDAK boleh kembali
    state.update(tanda='t4', feedback_status=None); pg.wait_for_timeout(900)
    assert not ada(pg, '[data-bintang]') and 'Terima kasih atas penilaian Anda' in pg.inner_text('#panelLacak')
    print('OK  E. polling sesudah terkirim (server sudah mencatat / masih tertinggal): formulir tidak kembali')
    pg.close()

    # F. muat ulang halaman, server sudah punya feedback -> langsung "terima kasih", tanpa formulir
    state.update(fase='selesai', tanda='t9', feedback_status={'bintang': 5, 'komentar': '<img src=x onerror="window.__xss=1">Top'})
    pg, galat = baru(br); pg.wait_for_timeout(900)
    assert not ada(pg, '[data-bintang]') and 'Terima kasih atas penilaian Anda' in pg.inner_text('#panelLacak')
    assert pg.locator('#panelLacak img').count() == 0 and pg.evaluate('window.__xss') is None, 'XSS: komentar tidak di-escape!'
    assert '<img src=x' in pg.inner_text('#panelLacak'), 'komentar harus tampil sebagai teks apa adanya'
    assert pg.locator('#panelLacak i.fa-star.text-amber-400').count() == 5
    print('OK  F. dimuat ulang & sudah dinilai: tidak ada formulir lagi; komentar berisi HTML tampil sebagai teks (tidak dieksekusi)')
    assert not galat, galat; pg.close()

    # G. server menolak -> toast pesan, formulir tetap bisa dipakai
    state.update(fase='selesai', tanda='t10', feedback_status=None, feedback_balasan='tolak')
    pg, galat = baru(br); pg.wait_for_timeout(900)
    pg.click('[data-bintang="2"]'); pg.click('[data-fb-kirim]'); pg.wait_for_timeout(500)
    assert 'setelah pesanan Anda selesai' in pg.inner_text('#toast')
    assert ada(pg, '[data-bintang]') and not pg.is_disabled('[data-fb-kirim]') and pg.inner_text('[data-fb-kirim]') == 'Kirim Penilaian'
    assert pg.eval_on_selector_all('[data-bintang]', "els => els.filter(e => e.classList.contains('text-amber-400')).length") == 2, 'pilihan bintang harus bertahan'
    print('OK  G. ditolak server: pesan tampil, formulir & pilihan bintang bertahan, tombol aktif lagi')
    assert not galat, galat; pg.close()

    # H. "Tidak ada rating": formulir hilang, kartu pesanan tetap, pilihan bertahan setelah dimuat ulang
    state.update(fase='selesai', dibayar=True, tanda='t20', feedback_status=None, feedback_balasan='ok')
    pg, galat = baru(br); pg.wait_for_timeout(900)
    assert ada(pg, '[data-bintang]')
    pg.click('[data-fb-lewati]'); pg.wait_for_timeout(200)
    assert not ada(pg, '[data-bintang]') and 'Antrean #3' in pg.inner_text('#panelLacak')
    assert [k for k in kiriman if k.get('aksi') == 'feedback' and k.get('kode') == KODE and k.get('bintang') == '0'] == [], 'tidak ada kiriman ke server saat melewati'
    assert '"lewat":1' in pg.evaluate("localStorage.getItem('rinfis_pesanan_1')")
    pg.reload(); pg.wait_for_timeout(900)
    assert not ada(pg, '[data-bintang]') and 'Antrean #3' in pg.inner_text('#panelLacak'), 'setelah dimuat ulang formulir tidak muncul lagi'
    print('OK  H. "Tidak ada rating": formulir hilang, kartu tetap, bertahan setelah dimuat ulang (tanpa kiriman ke server)')
    assert not galat, galat
    br.close()
print('\nSEMUA UJI HALAMAN PELANGGAN LOLOS')
