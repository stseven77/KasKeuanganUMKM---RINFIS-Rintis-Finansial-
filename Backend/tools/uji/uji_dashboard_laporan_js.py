"""
tools/uji/uji_dashboard_laporan_js.py (21-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Jalankan dari folder proyek:  python3 tools/uji/uji_dashboard_laporan_js.py .

Menguji JS ASLI di Chromium dengan endpoint di-mock (tanpa PHP / database / internet):
  laporan.js       : tanggal bawaan + preset (bulan ini / bulan lalu / 7 / 30 hari, dari "hari ini" server), validasi sisi klien
                     (tanpa permintaan jaringan), parameter permintaan (format, dari, sampai, mode, toko_id, bagian[]), unduhan berkas
                     (nama dari Content-Disposition), pesan galat JSON tampil di modal, Escape / klik latar menutup, mode "semua"
                     tanpa toko_id.
  dashboard_toko.js: grafik memakai data tanam (7 hari), ganti metrik tanpa permintaan baru, ganti rentang meminta endpoint sekali lalu
                     memakai cache, galat endpoint tampil sebagai pesan, permintaan lama yang terlambat diabaikan.
Chart.js (CDN) tidak ada offline -> kelas Chart tiruan yang mencatat konfigurasi. Markup modal dibuat tangan dengan id / kelas yang SAMA
dengan include/halaman-owner/modal_laporan.php; uji juga memastikan id / kelas itu memang ada di berkas PHP (mendeteksi penyimpangan).
"""
import json
import re
import sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
LAPORAN_JS = open(ROOT + 'assets/js/halaman-owner/laporan.js', encoding='utf-8').read()
DASH_JS = open(ROOT + 'assets/js/halaman-owner/dashboard_toko.js', encoding='utf-8').read()
MODAL_PHP = open(ROOT + 'include/halaman-owner/modal_laporan.php', encoding='utf-8').read()

# ---- markup PHP harus memuat semua id / kelas yang dipakai laporan.js
for pola in ['id="modal-laporan"', 'id="laporan-sasaran"', 'laporan-format-btn', 'data-format="xlsx"', 'data-format="pdf"', 'data-preset="hari_ini"',
             'data-preset="7_hari"', 'data-preset="30_hari"', 'data-preset="bulan_ini"', 'data-preset="bulan_lalu"', 'id="laporan-dari"',
             'id="laporan-sampai"', 'class="laporan-topik', 'id="laporan-pesan"', 'id="laporan-unduh"', 'id="laporan-unduh-teks"',
             'onclick="unduhLaporan()"', 'onclick="tutupModalLaporan()"']:
    assert pola in MODAL_PHP, 'modal_laporan.php kehilangan: ' + pola
for fn in ['bukaModalLaporan', 'tutupModalLaporan', 'unduhLaporan']:
    assert 'window.' + fn in LAPORAN_JS, fn
for pola in ['data-rentang="hari_ini"', 'data-rentang="7_hari"', 'data-rentang="30_hari"', 'data-rentang="1_tahun"', 'id="select-metrik-grafik"', 'id="salesChart"', 'id="grafik-pesan"']:
    assert pola in open(ROOT + 'pages/halaman-owner/halaman-toko/dashboard.php', encoding='utf-8').read(), 'dashboard.php kehilangan: ' + pola
print('0. id / kelas yang dipakai JS ada di markup PHP asli')

HTML = """<!doctype html><html><head><meta charset="utf-8"><style>.hidden{display:none}</style></head><body>
<div id="modal-laporan" class="hidden">
  <p id="laporan-sasaran"></p>
  <button class="laporan-format-btn" data-format="xlsx"></button><button class="laporan-format-btn" data-format="pdf"></button>
  <button data-preset="hari_ini"></button><button data-preset="7_hari"></button><button data-preset="30_hari"></button>
  <button data-preset="bulan_ini"></button><button data-preset="bulan_lalu"></button>
  <input type="date" id="laporan-dari"><input type="date" id="laporan-sampai">
  <input type="checkbox" class="laporan-topik" value="riwayat_stok" checked>
  <input type="checkbox" class="laporan-topik" value="riwayat_transaksi" checked>
  <input type="checkbox" class="laporan-topik" value="mutasi_kas" checked>
  <input type="checkbox" class="laporan-topik" value="tagihan" disabled>
  <div id="laporan-pesan" class="hidden"></div>
  <button id="laporan-unduh"><span id="laporan-unduh-teks">Unduh</span></button>
</div>
<div id="cards"><select id="select-metrik-grafik"><option value="omzet">o</option><option value="transaksi">t</option></select>
<div id="filter-rentang"><button data-rentang="hari_ini"></button><button data-rentang="7_hari"></button><button data-rentang="30_hari"></button></div>
<canvas id="salesChart"></canvas><p id="grafik-pesan" class="hidden"></p></div>
<script>
window.$r = v => document.querySelector('[data-rentang="' + v + '"]');
window.$p = v => document.querySelector('[data-preset="' + v + '"]');
window.$f = v => document.querySelector('[data-format="' + v + '"]');
window.__charts = [];
class Chart { constructor(ctx, cfg){ this.cfg = cfg; this.data = cfg.data; this.options = cfg.options; window.__charts.push(this); }
  update(){ window.__updates = (window.__updates||0) + 1; } }
window.LAPORAN_CFG = {endpoint: 'http://rinfis.test/process/laporan/laporan_process.php', mode: 'toko', tokoId: 5, tokoNama: 'Toko Maju', hari: '2026-11-18'};
window.DASHBOARD_TOKO = {tokoId: 5, endpoint: 'http://rinfis.test/process/toko/dashboard_process.php',
  grafikAwal: {rentang:'7_hari', labels:['12 Nov','13 Nov'], omzet:[100,200], profit:[90,150], pengeluaran:[10,50], transaksi:[1,2], produk_terjual:[3,4]}};
</script>
<script>__LAPORAN__</script><script>__DASH__</script></body></html>""".replace('__LAPORAN__', LAPORAN_JS).replace('__DASH__', DASH_JS)

minta = []          # URL permintaan ke endpoint (urut)
perilaku = {'laporan': 'pdf', 'dashboard': 'ok', 'tunda_30': 0}


def tangani(route):
    req = route.request
    url = req.url
    if url.endswith('/halaman'):
        return route.fulfill(status=200, content_type='text/html', body=HTML)
    minta.append(url)
    if 'laporan_process.php' in url:
        if perilaku['laporan'] == 'galat':
            return route.fulfill(status=200, content_type='application/json; charset=UTF-8', body=json.dumps({'success': False, 'message': 'Akun Anda tidak memiliki akses ke topik Tagihan.'}))
        jenis = 'application/pdf' if 'format=pdf' in url else 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        ekst = 'pdf' if 'format=pdf' in url else 'xlsx'
        return route.fulfill(status=200, body=b'%PDF-1.4 palsu' if ekst == 'pdf' else b'PK palsu', headers={
            'Content-Type': jenis, 'Content-Disposition': 'attachment; filename="laporan-toko-maju-2026-11-01_2026-11-18.%s"' % ekst})
    if 'dashboard_process.php' in url:
        m = re.search(r'rentang=(\w+)', url)
        r = m.group(1)
        if perilaku['dashboard'] == 'galat':
            return route.fulfill(status=200, content_type='application/json', body=json.dumps({'success': False, 'message': 'Akun Anda tidak diizinkan membuka dashboard.'}))
        if r == '30_hari' and perilaku['tunda_30']:
            import time
            time.sleep(perilaku['tunda_30'])
        body = {'success': True, 'rentang': r, 'labels': ['a', 'b', 'c'], 'omzet': [1, 2, 3], 'profit': [1, 1, 1], 'pengeluaran': [0, 1, 2],
                'transaksi': [5, 6, 7], 'produk_terjual': [8, 9, 10]}
        return route.fulfill(status=200, content_type='application/json', body=json.dumps(body))
    route.fulfill(status=404, body='x')


with sync_playwright() as p:
    br = p.chromium.launch()
    ctx = br.new_context(viewport={'width': 1000, 'height': 800}, accept_downloads=True)
    pg = ctx.new_page()
    galat = []
    pg.on('pageerror', lambda e: galat.append(str(e)))
    pg.route('http://rinfis.test/**', tangani)
    pg.goto('http://rinfis.test/halaman')
    pg.wait_for_timeout(150)

    ev = pg.evaluate
    val = lambda sel: ev("document.querySelector('%s').value" % sel)  # noqa: E731
    pesan = lambda: ev("document.getElementById('laporan-pesan').textContent")  # noqa: E731
    tutup = lambda: ev("document.getElementById('modal-laporan').classList.contains('hidden')")  # noqa: E731

    # ---------------- laporan.js
    ev("bukaModalLaporan('pdf')")
    assert not tutup(), 'modal harus terbuka'
    assert (val('#laporan-dari'), val('#laporan-sampai')) == ('2026-11-01', '2026-11-18'), (val('#laporan-dari'), val('#laporan-sampai'))
    assert ev("document.getElementById('laporan-unduh-teks').textContent") == 'Unduh PDF'
    assert ev("document.getElementById('laporan-sasaran').textContent") == 'Toko Maju'
    assert ev("$f('pdf').classList.contains('border-indigo-600')")
    print('1. buka modal: bulan ini dari hari server (1-18 Nov), format PDF terpilih, sasaran = nama toko')

    for nama, harap in [('7_hari', ('2026-11-12', '2026-11-18')), ('30_hari', ('2026-10-20', '2026-11-18')), ('hari_ini', ('2026-11-18', '2026-11-18')),
                        ('bulan_lalu', ('2026-10-01', '2026-10-31')), ('bulan_ini', ('2026-11-01', '2026-11-18'))]:
        ev("$p('%s').click()" % nama)
        assert (val('#laporan-dari'), val('#laporan-sampai')) == harap, (nama, val('#laporan-dari'), val('#laporan-sampai'))
    ev("$f('xlsx').click()")
    assert ev("document.getElementById('laporan-unduh-teks').textContent") == 'Unduh Excel'
    print('2. preset periode benar (7 / 30 hari, hari ini, bulan lalu, bulan ini) dan label tombol mengikuti format')

    n0 = len(minta)
    ev("document.getElementById('laporan-dari').value = '2026-11-10'; document.getElementById('laporan-sampai').value = '2026-11-01'; unduhLaporan()")
    pg.wait_for_timeout(100)
    assert 'tidak boleh lebih awal' in pesan(), pesan()
    ev("document.getElementById('laporan-dari').value = '2025-01-01'; document.getElementById('laporan-sampai').value = '2026-11-18'; unduhLaporan()")
    pg.wait_for_timeout(100)
    assert 'paling lama 366 hari' in pesan(), pesan()
    ev("document.getElementById('laporan-dari').value = ''; unduhLaporan()")
    pg.wait_for_timeout(100)
    assert 'Isi tanggal' in pesan()
    ev("document.getElementById('laporan-dari').value = '2026-11-01'; document.getElementById('laporan-sampai').value = '2026-11-18'; document.querySelectorAll('.laporan-topik').forEach(c => c.checked = false); unduhLaporan()")
    pg.wait_for_timeout(100)
    assert 'minimal satu isi laporan' in pesan(), pesan()
    assert len(minta) == n0, 'validasi klien tidak boleh mengirim permintaan'
    print('3. validasi sisi klien: tanggal terbalik, > 366 hari, kosong, tanpa topik -> pesan, tidak ada permintaan jaringan')

    # unduh PDF sukses
    ev("document.querySelectorAll('.laporan-topik:not([disabled])').forEach(c => c.checked = true); $f('pdf').click()")
    with pg.expect_download() as dl:
        ev("unduhLaporan()")
    unduh = dl.value
    assert unduh.suggested_filename == 'laporan-toko-maju-2026-11-01_2026-11-18.pdf', unduh.suggested_filename
    pg.wait_for_timeout(100)
    url = minta[-1]
    for bagian in ['format=pdf', 'dari=2026-11-01', 'sampai=2026-11-18', 'mode=toko', 'toko_id=5',
                   'bagian%5B%5D=riwayat_stok', 'bagian%5B%5D=riwayat_transaksi', 'bagian%5B%5D=mutasi_kas']:
        assert bagian in url, (bagian, url)
    assert 'tagihan' not in url, 'topik terkunci (disabled) tidak boleh ikut terkirim'
    assert 'berhasil dibuat' in pesan() and not ev("document.getElementById('laporan-unduh').disabled")
    print('4. unduh PDF: permintaan benar (topik terkunci tidak terkirim), nama berkas dari Content-Disposition, tombol aktif kembali')

    ev("$f('xlsx').click()")
    with pg.expect_download() as dl:
        ev("unduhLaporan()")
    assert dl.value.suggested_filename.endswith('.xlsx') and 'format=xlsx' in minta[-1]
    print('5. unduh Excel: format=xlsx, berkas .xlsx')

    # galat JSON
    perilaku['laporan'] = 'galat'
    ev("unduhLaporan()")
    pg.wait_for_timeout(250)
    assert 'tidak memiliki akses ke topik Tagihan' in pesan(), pesan()
    assert not tutup() and not ev("document.getElementById('laporan-unduh').disabled"), 'modal tetap terbuka, tombol aktif kembali'
    perilaku['laporan'] = 'pdf'
    print('6. jawaban JSON galat ditampilkan di dalam modal; modal tetap terbuka')

    # mode semua
    ev("tutupModalLaporan(); bukaModalLaporan('xlsx', {mode: 'semua'})")
    assert ev("document.getElementById('laporan-sasaran').textContent") == 'Semua cabang milik Anda'
    with pg.expect_download():
        ev("unduhLaporan()")
    assert 'mode=semua' in minta[-1] and 'toko_id' not in minta[-1], minta[-1]
    print('7. mode semua cabang: mode=semua dan TIDAK mengirim toko_id')

    ev("tutupModalLaporan(); bukaModalLaporan('pdf')")
    pg.keyboard.press('Escape')
    assert tutup(), 'Escape menutup'
    ev("bukaModalLaporan('pdf')")
    ev("document.getElementById('modal-laporan').dispatchEvent(new MouseEvent('click', {bubbles: true}))")
    assert tutup(), 'klik latar menutup'
    print('8. Escape dan klik latar menutup modal')

    # ---------------- dashboard_toko.js
    ch = ev("window.__charts.length")
    assert ch == 1, 'satu grafik dibuat dari data tanam'
    d = ev("({labels: window.__charts[0].data.labels, data: window.__charts[0].data.datasets[0].data, label: window.__charts[0].data.datasets[0].label})")
    assert d['labels'] == ['12 Nov', '13 Nov'] and d['data'] == [100, 200] and 'Omzet' in d['label'], d
    n_minta = len(minta)
    ev("gantiMetrikGrafik('transaksi')")
    d = ev("({data: window.__charts[0].data.datasets[0].data, label: window.__charts[0].data.datasets[0].label})")
    assert d['data'] == [1, 2] and 'Transaksi' in d['label'] and len(minta) == n_minta, 'ganti metrik tanpa permintaan baru'
    ev("gantiMetrikGrafik('profit')")
    assert ev("window.__charts[0].data.datasets[0].data") == [90, 150]
    print('9. grafik: data tanam 7 hari tampil; ganti metrik (omzet -> transaksi -> profit) tanpa permintaan jaringan')

    ev("ubahFilterWaktuGrafik('30_hari', $r('30_hari'))")
    pg.wait_for_timeout(250)
    assert 'rentang=30_hari' in minta[-1] and 'toko_id=5' in minta[-1] and 'aksi=grafik' in minta[-1], minta[-1]
    assert ev("window.__charts[0].data.labels") == ['a', 'b', 'c'] and ev("window.__charts[0].data.datasets[0].data") == [1, 1, 1]  # metrik profit dipertahankan
    banyak = len(minta)
    ev("ubahFilterWaktuGrafik('7_hari', $r('7_hari'))")
    ev("ubahFilterWaktuGrafik('30_hari', $r('30_hari'))")
    pg.wait_for_timeout(150)
    assert len(minta) == banyak, 'rentang yang sudah dimuat dipakai dari cache'
    assert ev("$r('30_hari').className.includes('shadow-sm')") and not ev("$r('7_hari').className.includes('shadow-sm')")
    print('10. ganti rentang meminta endpoint sekali (toko_id + rentang), metrik terpilih dipertahankan, kunjungan ulang dari cache, tombol aktif bergaya')

    perilaku['dashboard'] = 'galat'
    ev("ubahFilterWaktuGrafik('hari_ini', $r('hari_ini'))")
    pg.wait_for_timeout(250)
    assert 'tidak diizinkan membuka dashboard' in ev("document.getElementById('grafik-pesan').textContent")
    assert not ev("document.getElementById('grafik-pesan').classList.contains('hidden')")
    perilaku['dashboard'] = 'ok'
    ev("ubahFilterWaktuGrafik('7_hari', $r('7_hari'))")
    assert ev("document.getElementById('grafik-pesan').classList.contains('hidden')") is True, 'pesan galat hilang saat data valid tampil'
    print('11. galat endpoint tampil sebagai pesan di area grafik dan hilang lagi saat data valid')

    # permintaan lama yang lambat (dan gagal) tidak boleh menimpa tampilan yang lebih baru
    ev("""(() => { const asli = window.fetch.bind(window);
        window.fetch = (u, o) => /rentang=hari_ini/.test(u)
          ? new Promise(res => { window.__lepasHariIni = () => res(new Response(JSON.stringify({success: false, message: 'GALAT TERLAMBAT'}), {headers: {'Content-Type': 'application/json'}})); })
          : asli(u, o); })()""")
    ev("void ubahFilterWaktuGrafik('hari_ini', $r('hari_ini'))")     # lambat, belum dijawab (void: evaluate tidak menunggu Promise-nya)
    ev("void ubahFilterWaktuGrafik('1_tahun', $r('1_tahun'))")        # baru, cepat
    pg.wait_for_timeout(250)
    assert ev("window.__charts[0].data.labels") == ['a', 'b', 'c'] and ev("document.getElementById('grafik-pesan').classList.contains('hidden')")
    ev("window.__lepasHariIni()")                                     # jawaban lama (galat) tiba terlambat
    pg.wait_for_timeout(250)
    assert ev("document.getElementById('grafik-pesan').classList.contains('hidden')") is True, 'jawaban lama yang terlambat menimpa pesan grafik'
    assert ev("window.__charts[0].data.labels") == ['a', 'b', 'c']
    print('12. permintaan lama yang terlambat dan gagal diabaikan; grafik dan pesan tetap milik permintaan terbaru')

    asing = [e for e in galat]
    assert not asing, 'galat JS: %r' % asing
    br.close()

print('\nSEMUA UJI JS DASHBOARD + LAPORAN LOLOS')
