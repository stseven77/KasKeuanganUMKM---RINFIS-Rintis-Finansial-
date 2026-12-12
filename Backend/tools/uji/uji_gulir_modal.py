"""
tools/uji/uji_gulir_modal.py (09-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Menguji penguncian gulir otomatis di dashboard.js: body 'overflow-hidden' tepat saat ada modal terbuka.
Tailwind tidak termuat offline -> shim CSS kecil untuk kelas hidden / pointer-events-none / opacity-0 / fixed / z-[n].
Jalankan dari folder proyek:  python3 tools/uji/uji_gulir_modal.py .
"""
import sys
from playwright.sync_api import sync_playwright
ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
js = open(ROOT + 'assets/js/halaman-owner/dashboard.js', encoding='utf-8').read()
HTML = f"""<!doctype html><html><head><style>
*{{box-sizing:border-box}} body{{margin:0;height:4000px}} .overflow-hidden{{overflow:hidden}}
.fixed{{position:fixed}} .inset-0{{inset:0}} .hidden{{display:none}} .pointer-events-none{{pointer-events:none}} .opacity-0{{opacity:0}}
.z-50{{z-index:50}} .z-\\[100\\]{{z-index:100}} .z-\\[90\\]{{z-index:90}} .md\\:hidden{{}}
</style></head><body>
<div id="a" class="fixed inset-0 z-50 hidden"></div>
<div id="b" class="fixed inset-0 z-[100] opacity-0 pointer-events-none"></div>
<div id="deko" class="fixed inset-0 pointer-events-none"></div>
<div id="sidebar-overlay" class="fixed inset-0 z-[90] hidden md:hidden"></div><aside id="mobile-sidebar" class="-translate-x-full"></aside>
<script>{js}</script></body></html>"""
with sync_playwright() as p:
    br = p.chromium.launch(); pg = br.new_page(viewport={'width': 390, 'height': 800}); galat = []
    pg.on('pageerror', lambda e: galat.append(str(e))); pg.set_content(HTML); pg.wait_for_timeout(100)
    kunci = lambda: pg.evaluate("document.body.classList.contains('overflow-hidden')")
    assert not kunci(), 'awal: tidak ada modal -> gulir bebas (elemen dekoratif pointer-events-none tidak dihitung)'
    pg.evaluate("document.getElementById('a').classList.remove('hidden')"); pg.wait_for_timeout(80)
    assert kunci(); print('OK  modal (hidden dilepas) terbuka -> gulir terkunci')
    pg.evaluate("document.getElementById('b').classList.remove('opacity-0','pointer-events-none')"); pg.wait_for_timeout(80)
    pg.evaluate("document.getElementById('a').classList.add('hidden')"); pg.wait_for_timeout(80)
    assert kunci(); print('OK  dua modal terbuka, satu ditutup -> tetap terkunci (modal kedua masih terbuka)')
    pg.evaluate("document.getElementById('b').classList.add('opacity-0','pointer-events-none')"); pg.wait_for_timeout(80)
    assert not kunci(); print('OK  semua modal tertutup (opacity-0 + pointer-events-none) -> gulir bebas lagi')
    pg.evaluate("toggleSidebar()"); pg.wait_for_timeout(80)
    assert kunci(); pg.evaluate("toggleSidebar()"); pg.wait_for_timeout(80)
    assert not kunci(); print('OK  sidebar HP buka / tutup tetap selaras dengan penguncian')
    pg.evaluate("const m=document.createElement('div'); m.id='dinamis'; m.className='fixed inset-0 z-50'; document.body.appendChild(m)"); pg.wait_for_timeout(80)
    assert kunci(); pg.evaluate("document.getElementById('dinamis').remove()"); pg.wait_for_timeout(80)
    assert not kunci(); print('OK  modal yang dibuat / dihapus dinamis ikut dikenali')
    # sisa dashboard.js (grafik dasbor butuh <canvas>; localStorage butuh origin) wajar gagal di halaman uji ini
    asing = [e for e in galat if 'getContext' not in e and 'localStorage' not in e]
    assert not asing, asing; br.close()
print('\nSEMUA UJI GULIR MODAL LOLOS')
