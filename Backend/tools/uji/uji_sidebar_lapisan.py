"""
tools/uji/uji_sidebar_lapisan.py (09-11-2026) - hanya untuk pengembangan, JANGAN diunggah ke hosting.
Menguji URUTAN LAPISAN sidebar HP: saat menu (3 garis) dibuka, sidebar + overlay harus di atas nav bawah dan di atas
panel keranjang Kasir. Tailwind tidak bisa dimuat offline, jadi memakai "shim" CSS kecil yang hanya menerjemahkan kelas
posisi / z-index / transform dari string kelas ASLI di header.php, footer.php, kasir.php.
Jalankan dari folder proyek:  python3 tools/uji/uji_sidebar_lapisan.py .
"""
import re, sys
from playwright.sync_api import sync_playwright

ROOT = (sys.argv[1] if len(sys.argv) > 1 else '.').rstrip('/') + '/'
header = open(ROOT + 'include/halaman-owner/header.php', encoding='utf-8').read()
footer = open(ROOT + 'include/halaman-owner/footer.php', encoding='utf-8').read()
kasir = open(ROOT + 'pages/halaman-owner/halaman-toko/transaksi/kasir.php', encoding='utf-8').read()
js = open(ROOT + 'assets/js/halaman-owner/dashboard.js', encoding='utf-8').read()

kelas_overlay = re.search(r'id="sidebar-overlay"[^>]*class="([^"]+)"', header).group(1)
kelas_aside = re.search(r'<aside id="mobile-sidebar" class="([^"]+)"', header).group(1)
kelas_nav = re.search(r'<nav class="(md:hidden fixed bottom-0[^"]+)"', footer).group(1)
css_keranjang = re.search(r'(\.kasir-cart-panel\{\s*position:fixed;.*?body\.kasir-lock\{\s*overflow:hidden;\s*\})', kasir, re.S).group(1)

def shim(kelas):
    """Terjemahkan kelas yang relevan ke aturan CSS (tanpa Tailwind)."""
    aturan = []
    for k in kelas.split():
        pre, _, inti = k.rpartition(':')
        css = None
        if inti == 'fixed': css = 'position:fixed'
        elif inti == 'hidden': css = 'display:none'
        elif inti == 'inset-0': css = 'inset:0'
        elif inti == 'inset-y-0': css = 'top:0;bottom:0'
        elif inti == 'left-0': css = 'left:0'
        elif inti == 'right-0': css = 'right:0'
        elif inti == 'bottom-0': css = 'bottom:0'
        elif inti == 'w-64': css = 'width:16rem'
        elif inti == 'max-w-[85vw]': css = 'max-width:85vw'
        elif inti == '-translate-x-full': css = 'transform:translateX(-100%)'
        elif inti == 'translate-x-0': css = 'transform:none'
        elif (m := re.fullmatch(r'z-\[(\d+)\]', inti)) or (m := re.fullmatch(r'z-(\d+)', inti)): css = f'z-index:{m.group(1)}'
        if not css: continue
        sel = '.' + re.sub(r'([^\w-])', r'\\\1', k)
        if pre == 'md': aturan.append(f'@media(min-width:768px){{{sel}{{{css}}}}}')
        else: aturan.append(f'{sel}{{{css}}}')
    return '\n'.join(aturan)

def halaman(lebar, jenis='biasa'):
    return f"""<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1">
<style>*{{box-sizing:border-box}}body{{margin:0;height:3000px}}
{shim(kelas_overlay)}
{shim(kelas_aside)}
{shim(kelas_nav)}
nav.nav{{display:flex;justify-content:space-around;align-items:center;height:64px;background:#fff}}
{'@media(max-width:1023px){' + css_keranjang + '}' if False else css_keranjang}
.overflow-hidden{{overflow:hidden}}
#modal{{position:fixed;inset:0;z-index:100;display:none}}
</style></head><body>
<div id="sidebar-overlay" onclick="toggleSidebar()" class="{kelas_overlay}"></div>
<aside id="mobile-sidebar" class="{kelas_aside}">menu</aside>
{'<aside id="cartPanel" class="kasir-cart-panel"><div style="height:200px">keranjang</div></aside>' if jenis == 'kasir' else ''}
{'<nav class="' + kelas_nav + ' nav"><a id="btnKasirNav" style="position:relative;top:-16px;width:48px;height:48px;background:#4f46e5;display:block;border-radius:50%">K</a></nav>' if jenis == 'biasa' else ''}
<div id="modal"></div>
<script>{js}</script></body></html>"""

def puncak(pg, sel):
    """id elemen paling atas di titik tengah elemen `sel` (atau titik x,y literal)."""
    return pg.evaluate("""(sel) => {
        const r = document.querySelector(sel).getBoundingClientRect();
        const e = document.elementFromPoint(r.left + r.width/2, r.top + r.height/2);
        return e ? (e.closest('[id]') || e).id : null;
    }""", sel)

with sync_playwright() as p:
    br = p.chromium.launch()

    # ---------- HP 390x844, halaman biasa (nav bawah + tombol Kasir bulat di tengah) ----------
    pg = br.new_page(viewport={'width': 390, 'height': 844})
    pg.set_content(halaman(390, 'biasa')); pg.wait_for_timeout(100)
    assert puncak(pg, '#btnKasirNav') == 'btnKasirNav', 'sebelum dibuka: tombol Kasir nav terlihat'
    pg.evaluate("toggleSidebar()"); pg.wait_for_timeout(450)   # buka, tunggu transisi
    # titik tengah tombol Kasir nav (x~195,y~812) sekarang harus tertutup sidebar, bukan tombol
    assert pg.evaluate("document.elementFromPoint(195, 812).closest('[id]').id") == 'mobile-sidebar', 'tombol Kasir nav menimpa sidebar!'
    # sisi kanan sidebar (x 300-390): nav harus TERTUTUP overlay (redup + tidak bisa diketuk)
    assert pg.evaluate("document.elementFromPoint(350, 820).closest('[id]').id") == 'sidebar-overlay', 'nav masih bisa diketuk saat menu terbuka'
    assert pg.evaluate("document.body.classList.contains('overflow-hidden')"), 'gulir halaman harus terkunci'
    print('OK  HP biasa: sidebar di atas tombol Kasir nav; sisa layar (termasuk nav) tertutup overlay; gulir terkunci')

    pg.keyboard.press('Escape'); pg.wait_for_timeout(450)
    assert pg.evaluate("document.getElementById('mobile-sidebar').classList.contains('-translate-x-full')")
    assert not pg.evaluate("document.body.classList.contains('overflow-hidden')")
    print('OK  HP: Esc menutup sidebar dan melepas kunci gulir')

    pg.evaluate("toggleSidebar()"); pg.wait_for_timeout(450)
    pg.evaluate("toggleSidebar()"); pg.wait_for_timeout(450)   # tutup lewat toggle (tombol 3 garis / overlay)
    assert pg.evaluate("document.getElementById('sidebar-overlay').classList.contains('hidden')")
    pg.evaluate("toggleSidebar()"); pg.set_viewport_size({'width': 1024, 'height': 800}); pg.wait_for_timeout(450)
    assert pg.evaluate("document.getElementById('sidebar-overlay').classList.contains('hidden')"), 'melebar ke desktop harus menutup overlay'
    assert not pg.evaluate("document.body.classList.contains('overflow-hidden')")
    print('OK  HP -> desktop: menu terbuka otomatis tertutup, overlay hilang, kunci gulir lepas')
    pg.close()

    # ---------- HP 390x844, halaman Kasir (keranjang z-60 menempel di dasar, tanpa nav) ----------
    pg = br.new_page(viewport={'width': 390, 'height': 844})
    pg.set_content(halaman(390, 'kasir')); pg.wait_for_timeout(100)
    assert pg.evaluate("document.elementFromPoint(195, 820).closest('[id]').id") == 'cartPanel', 'sebelum dibuka: bar keranjang terlihat'
    pg.evaluate("toggleSidebar()"); pg.wait_for_timeout(450)
    assert pg.evaluate("document.elementFromPoint(100, 820).closest('[id]').id") == 'mobile-sidebar', 'keranjang Kasir menimpa sidebar!'
    assert pg.evaluate("document.elementFromPoint(350, 820).closest('[id]').id") == 'sidebar-overlay', 'keranjang Kasir masih bisa diketuk saat menu terbuka'
    print('OK  HP Kasir: sidebar di atas bar keranjang; keranjang tertutup overlay selama menu terbuka')
    pg.close()

    # ---------- Desktop 1280x800: sidebar permanen tetap DI BAWAH modal (z-50 < 100) ----------
    pg = br.new_page(viewport={'width': 1280, 'height': 800})
    pg.set_content(halaman(1280, 'biasa')); pg.wait_for_timeout(100)
    z = pg.evaluate("getComputedStyle(document.getElementById('mobile-sidebar')).zIndex")
    assert z == '50', f'desktop: z-index sidebar harus 50, bukan {z}'
    pg.evaluate("document.getElementById('modal').style.display='block'")
    assert pg.evaluate("document.elementFromPoint(100, 400).id") == 'modal', 'desktop: modal harus menutupi sidebar permanen'
    print('OK  Desktop: sidebar permanen z-50 tetap di bawah modal (modal menggelapkan sidebar seperti semula)')
    br.close()
print('\nSEMUA UJI LAPISAN SIDEBAR LOLOS')
