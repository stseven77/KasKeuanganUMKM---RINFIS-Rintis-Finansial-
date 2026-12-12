"""
tools/uji/uji_tata_letak_hp.py (26-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Jalankan dari folder proyek:  python3 tools/uji/uji_tata_letak_hp.py . [folder_versi_lama]   (butuh playwright + chromium)

Tailwind CDN tidak ada di sandbox, jadi utilitas yang dipakai ditulis ulang secukupnya (perilaku CSS yang sama) di bawah; yang diuji adalah
CSS KASIR ASLI dari kasir.php dan TEMPLATE BARIS RESEP ASLI dari produk.php / assets/js/halaman-owner/produk.php.

  A. Kasir (layar lebar): panel produk TIDAK memotong produk (semua produk terlihat dengan menggulir halaman, seperti halaman pesan makanan),
     keranjang menempel di layar dan hanya isinya yang menggulir. Dibandingkan dengan CSS lama (bila folder versi lama diberikan): versi lama memotong.
  B. Baris resep di modal tambah / edit produk pada lebar HP 360 px: pilihan bahan selebar baris, tombol hapus terlihat, tidak ada gulir mendatar,
     jumlah + satuan dan konversi tersusun ke bawah. Dibandingkan dengan template lama: pilihan bahan terhimpit.
"""
import re
import sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
LAMA = (sys.argv[2].rstrip('/') + '/') if len(sys.argv) > 2 else None
gagal = 0


def cek(nama, kondisi, info=''):
    global gagal
    print(('OK   ' if kondisi else 'GAGAL') + ' ' + nama + ('' if kondisi else '  -> ' + str(info)))
    if not kondisi:
        gagal += 1


# ---------------------------------------------------------------- utilitas Tailwind secukupnya
SHIM = """
*,*::before,*::after{box-sizing:border-box}body{margin:0;font-family:sans-serif;font-size:14px}
.hidden{display:none!important}.flex{display:flex}.grid{display:grid}.flex-col{flex-direction:column}.flex-wrap{flex-wrap:wrap}.flex-1{flex:1 1 0%}
.items-end{align-items:flex-end}.items-center{align-items:center}.items-start{align-items:flex-start}.justify-between{justify-content:space-between}
.shrink-0{flex-shrink:0}.min-w-0{min-width:0}.w-full{width:100%}.w-10{width:2.5rem}.h-10{height:2.5rem}.w-20{width:5rem}
.gap-2{gap:.5rem}.gap-3{gap:.75rem}.gap-x-3{column-gap:.75rem}.gap-y-2{row-gap:.5rem}.space-y-3>*+*{margin-top:.75rem}
.p-3{padding:.75rem}.px-3{padding-left:.75rem;padding-right:.75rem}.py-2\\.5{padding-top:.625rem;padding-bottom:.625rem}.px-2\\.5{padding-left:.625rem;padding-right:.625rem}.py-1\\.5{padding-top:.375rem;padding-bottom:.375rem}
.mb-1{margin-bottom:.25rem}.block{display:block}.inline-flex{display:inline-flex}.whitespace-nowrap{white-space:nowrap}.rounded-xl{border-radius:.75rem}.rounded-2xl{border-radius:1rem}
.border{border:1px solid #cbd5e1}.text-xs{font-size:.75rem}.grid-cols-1{grid-template-columns:repeat(1,minmax(0,1fr))}.grid-cols-2{grid-template-columns:repeat(2,minmax(0,1fr))}
.min-h-\\[2\\.5rem\\]{min-height:2.5rem}.overflow-hidden{overflow:hidden}.bg-white{background:#fff}
@media(min-width:640px){.sm\\:grid-cols-2{grid-template-columns:repeat(2,minmax(0,1fr))}.sm\\:p-4{padding:1rem}.sm\\:grid-cols-3{grid-template-columns:repeat(3,minmax(0,1fr))}}
"""


def template_resep(js_teks):
    """Ambil innerHTML template baris resep dari createResepRow dan isi placeholder ${...} dengan nilai contoh."""
    a = js_teks.index('div.innerHTML = `')
    b = js_teks.index('`;', a)
    t = js_teks[a + len('div.innerHTML = `'):b]
    t = re.sub(r'\$\{getResepBahanOptions\(\)\}', '<option>-- Pilih Bahan Baku --</option><option>Tepung Terigu Segitiga Biru Premium (kg)</option>', t)
    t = re.sub(r"\$\{konversiAktif \? '1' : '0'\}", '0', t)
    t = re.sub(r"\$\{konversiAktif \? 'checked' : ''\}", '', t)
    t = re.sub(r"\$\{konversiAktif \? '' : 'hidden'\}", 'hidden', t)
    t = re.sub(r'\$\{escapeHtml\([^)]*\)\}', '', t)
    return t


with sync_playwright() as pw:
    br = pw.chromium.launch()

    # ========================================================= A. kasir
    def halaman_kasir(php):
        css = re.search(r'<style>(.*?)</style>', php[php.index('.kasir-layout'):] if False else php, re.S)
        blok = re.findall(r'<style[^>]*>(.*?)</style>', php, re.S)
        css = '\n'.join(b for b in blok if 'kasir-layout' in b)
        kartu = ''.join('<div class="kartu" style="height:150px;border:1px solid #ddd">Produk %d</div>' % i for i in range(1, 81))
        return ('<!doctype html><html><head><style>' + SHIM + """
        .lgkolom{display:grid;grid-template-columns:minmax(0,1fr) 24rem;gap:1rem;padding:1rem}
        #hdr{position:sticky;top:0;height:4rem;background:#eee;z-index:5}
        </style><style>""" + css + """</style></head><body>
        <div id="hdr">header</div>
        <div class="kasir-layout lgkolom">
          <section class="kasir-product-panel" style="overflow:hidden;border:1px solid #ccc">
            <div style="padding:1rem">filter</div>
            <div id="produkGrid" class="grid" style="grid-template-columns:repeat(4,minmax(0,1fr));gap:.75rem;padding:1rem">""" + kartu + """</div>
          </section>
          <aside class="kasir-cart-panel flex flex-col" style="border:1px solid #ccc;background:#fff">
            <div style="padding:1rem">Keranjang</div>
            <div class="kasir-cart-scroll flex-1" id="isiKeranjang">""" + ''.join('<div style="height:60px">item %d</div>' % i for i in range(1, 30)) + """</div>
            <div id="bayar" style="padding:1rem;border-top:1px solid #ccc">Bayar</div>
          </aside>
        </div></body></html>""")

    baru = open(ROOT + 'pages/halaman-owner/halaman-toko/transaksi/kasir.php', encoding='utf-8').read()
    pg = br.new_page(viewport={'width': 1366, 'height': 768})
    pg.set_content(halaman_kasir(baru))
    panel = pg.evaluate("""() => { const p = document.querySelector('.kasir-product-panel'); const g = document.getElementById('produkGrid');
        const k = g.lastElementChild.getBoundingClientRect(); const pr = p.getBoundingClientRect();
        return {panelTinggi: pr.height, scroll: p.scrollHeight, client: p.clientHeight, akhirKartu: k.bottom, akhirPanel: pr.bottom, viewport: innerHeight}; }""")
    cek('A1. panel produk setinggi isinya: tidak ada yang terpotong (scrollHeight = clientHeight)', panel['scroll'] <= panel['client'] + 1, panel)
    cek('A2. kartu produk TERAKHIR berada di dalam panel (terlihat penuh dengan menggulir halaman)', panel['akhirKartu'] <= panel['akhirPanel'] + 1, panel)
    cek('A3. panel lebih tinggi dari layar (halaman yang menggulir, seperti halaman pesan makanan)', panel['panelTinggi'] > panel['viewport'], panel)
    pg.evaluate('window.scrollTo(0, document.body.scrollHeight)')
    pg.wait_for_timeout(100)
    kr = pg.evaluate("""() => { const c = document.querySelector('.kasir-cart-panel'); const r = c.getBoundingClientRect(); const s = getComputedStyle(c);
        return {posisi: s.position, atas: r.top, bawah: r.bottom, tinggiLayar: innerHeight, maks: s.maxHeight, scrollY: scrollY}; }""")
    cek('A4. keranjang menempel (sticky) dan tetap penuh di layar setelah halaman digulir ke bawah', kr['posisi'] == 'sticky' and kr['atas'] >= -1 and kr['bawah'] <= kr['tinggiLayar'] + 1 and kr['scrollY'] > 300, kr)
    isi = pg.evaluate("() => { const e = document.getElementById('isiKeranjang'); return [e.scrollHeight, e.clientHeight, getComputedStyle(e).overflowY]; }")
    cek('A5. isi keranjang yang panjang menggulir di dalamnya (overflow-y auto), tombol Bayar tetap terlihat', isi[2] == 'auto' and isi[0] > isi[1], isi)
    bayar = pg.evaluate("() => { const r = document.getElementById('bayar').getBoundingClientRect(); return [r.top >= 0, r.bottom <= innerHeight + 1]; }")
    cek('A6. tombol Bayar berada dalam layar', all(bayar), bayar)
    pg.close()

    if LAMA:
        lama = open(LAMA + 'pages/halaman-owner/halaman-toko/transaksi/kasir.php', encoding='utf-8').read()
        pg = br.new_page(viewport={'width': 1366, 'height': 768})
        pg.set_content(halaman_kasir(lama))
        panel_lama = pg.evaluate("""() => { const p = document.querySelector('.kasir-product-panel'); const g = document.getElementById('produkGrid');
            return {scroll: p.scrollHeight, client: p.clientHeight, akhirKartu: g.lastElementChild.getBoundingClientRect().bottom, akhirPanel: p.getBoundingClientRect().bottom}; }""")
        cek('A7. (pembanding) CSS LAMA memang memotong: isi lebih tinggi dari panel / kartu terakhir di luar panel',
            panel_lama['scroll'] > panel_lama['client'] + 1 or panel_lama['akhirKartu'] > panel_lama['akhirPanel'] + 1, panel_lama)
        pg.close()

    # ========================================================= B. baris resep di HP
    def halaman_resep(js_teks):
        return ('<!doctype html><html><head><style>' + SHIM + '</style></head><body><div style="width:360px;padding:12px" id="modal">'
                '<div class="resep-row p-3 sm:p-4 rounded-2xl border space-y-3" id="baris">' + template_resep(js_teks) + '</div></div></body></html>')

    js_baru = open(ROOT + 'assets/js/halaman-owner/produk.php', encoding='utf-8').read()
    pg = br.new_page(viewport={'width': 360, 'height': 740})
    pg.set_content(halaman_resep(js_baru))
    ukur = pg.evaluate("""() => { const q = (s) => document.querySelector(s).getBoundingClientRect(); const baris = document.getElementById('baris');
        return {select: q('.select-bahan-mentah').width, hapus: q('button[title="Hapus bahan"]'), jumlah: q('.resep-jumlah-dasar').width, satuan: q('.resep-satuan-dasar').width,
                kontainer: baris.getBoundingClientRect().width, gulir: baris.scrollWidth > baris.clientWidth + 1, tombolKonversi: q('button[title^="Tambah / atur"]'),
                dok: document.documentElement.scrollWidth, layar: innerWidth}; }""")
    cek('B1. HP 360 px: pilihan bahan lebar (>= 220 px), tidak terhimpit tombol lain', ukur['select'] >= 220, ukur)
    cek('B2. tombol hapus terlihat penuh di dalam baris', ukur['hapus']['right'] <= ukur['kontainer'] + 12 + 1 and ukur['hapus']['width'] >= 38, ukur['hapus'])
    cek('B3. jumlah dasar lega (>= 100 px) dan satuan 80 px', ukur['jumlah'] >= 100 and abs(ukur['satuan'] - 80) < 2, (ukur['jumlah'], ukur['satuan']))
    cek('B4. tidak ada gulir mendatar (baris maupun dokumen)', not ukur['gulir'] and ukur['dok'] <= ukur['layar'], ukur)
    cek('B5. tombol "Atur Konversi" tetap di dalam baris', ukur['tombolKonversi']['right'] <= ukur['kontainer'] + 13, ukur['tombolKonversi'])
    atas = pg.evaluate("""() => { const q = (s) => document.querySelector(s).getBoundingClientRect(); return [q('.select-bahan-mentah').bottom <= q('.resep-jumlah-dasar').top + 1, q('.resep-jumlah-dasar').bottom <= q('.resep-konversi-check').bottom + 40]; }""")
    cek('B6. susunan ke bawah: pilihan bahan -> jumlah / satuan -> konversi', all(atas), atas)
    pg.evaluate("document.querySelector('.resep-konversi-area').classList.remove('hidden')")
    area = pg.evaluate("""() => { const a = document.querySelector('.resep-konversi-area').getBoundingClientRect(); const b = document.getElementById('baris').getBoundingClientRect();
        return {kanan: a.right, kontainer: b.right, kiri: a.left, k0: b.left, lebarJ: document.querySelector('.resep-konversi-jumlah').getBoundingClientRect().width}; }""")
    cek('B7. area konversi terbuka: dua kolom, tetap di dalam baris', area['kanan'] <= area['kontainer'] + 1 and area['lebarJ'] >= 100, area)
    pg.close()

    if LAMA:
        js_lama = open(LAMA + 'assets/js/halaman-owner/produk.php', encoding='utf-8').read()
        if 'Atur Konversi' not in js_lama:
            pg = br.new_page(viewport={'width': 360, 'height': 740})
            a = js_lama.index('div.innerHTML = `')
            b = js_lama.index('`;', a)
            t = js_lama[a + len('div.innerHTML = `'):b]
            t = re.sub(r'\$\{getResepBahanOptions\(\)\}', '<option>-- Pilih Bahan Baku --</option>', t)
            t = re.sub(r"\$\{[^}]*\}", '', t)
            pg.set_content('<!doctype html><html><head><style>' + SHIM + '</style></head><body><div style="width:360px;padding:12px"><div class="resep-row p-3 rounded-2xl border space-y-3" id="baris">' + t + '</div></div></body></html>')
            lebar_lama = pg.evaluate("() => document.querySelector('.select-bahan-mentah').getBoundingClientRect().width")
            cek('B8. (pembanding) template LAMA: pilihan bahan jauh lebih sempit dari yang baru (%.0f px vs %.0f px)' % (lebar_lama, ukur['select']), lebar_lama < ukur['select'] - 60, (lebar_lama, ukur['select']))
            pg.close()
    br.close()

print('\n%d gagal' % gagal if gagal else '\nSemua lulus')
sys.exit(1 if gagal else 0)
