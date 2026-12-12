#!/usr/bin/env python3
"""Periksa jalur berkas yang tidak dilihat phpscan.py:
  1. setiap jalur berbasis __DIR__ . '...' (require, folder unggahan, filemtime, dst.) harus menuju berkas / folder yang ada;
  2. setiap rujukan `process/....php` (form action, fetch, tautan, URL) harus menuju berkas di process/;
     untuk halaman di pages/ dengan awalan ../ , jalur relatifnya dipecahkan dari folder halaman itu;
  3. (19-11-2026) rujukan `../process/...` di assets/ dan include/ (JS dan modal): jalur relatif itu dipecahkan BROWSER dari
     folder halaman yang memuatnya, bukan dari folder berkas JS / modal. Jadi diperiksa terhadap SETIAP halaman di pages/
     yang menyebut nama berkas itu (script src / require). Kasus yang dulu lolos: path ../../../process/ di modal dan JS
     setelah halaman dipindah satu tingkat lebih dalam, sehingga form / fetch setengah jadi mengarah ke 404.
Pemakaian: python3 tools/jalur.py ."""
import os, re, sys

root = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else '.')
masalah, diketahui, diperiksa = [], [], 0

# Temuan yang sudah dicatat dan sengaja dibiarkan: (berkas, rujukan) -> alasan.
DIKETAHUI = {
    ('config/google_config.php', 'process/autentifikasi/google_callback.php'):
        'contoh URL callback Google di komentar; google_callback.php belum dibuat',
    ('app/Controllers/Autentifikasi/GoogleLoginController.php', '/../../../vendor/autoload.php'):
        'vendor/ (Composer) tidak ada di repo; kode sudah memeriksa file_exists. Login Google belum tersambung',
}

# teks semua halaman di pages/ (untuk mencari halaman yang memuat sebuah JS / modal)
halaman = {}
for dp, _, fns in os.walk(os.path.join(root, 'pages')):
    for fn in fns:
        if fn.endswith('.php'):
            halaman[os.path.join(dp, fn)] = open(os.path.join(dp, fn), encoding='utf-8', errors='replace').read()

# daftar berkas di process/
ada = set()
for dp, _, fns in os.walk(os.path.join(root, 'process')):
    for fn in fns:
        ada.add(os.path.relpath(os.path.join(dp, fn), root).replace(os.sep, '/'))

for base in ('app', 'pages', 'process', 'include', 'config', 'assets'):
    for dp, _, fns in os.walk(os.path.join(root, base)):
        for fn in fns:
            if not fn.endswith(('.php', '.js', '.html')):
                continue
            path = os.path.join(dp, fn)
            rel = os.path.relpath(path, root).replace(os.sep, '/')
            teks = open(path, encoding='utf-8', errors='replace').read()

            if fn.endswith('.php'):
                # SEMUA pemakaian __DIR__ . '...' (require, folder unggahan, filemtime, dst.)
                for m in re.finditer(r"__DIR__\s*\.\s*'([^']+)'", teks):
                    diperiksa += 1
                    tujuan = os.path.normpath(os.path.join(dp, m.group(1).lstrip('/')))
                    if not os.path.exists(tujuan):
                        pesan = f"{rel}:{teks[:m.start()].count(chr(10)) + 1}  jalur __DIR__ menuju berkas / folder yang tidak ada: {m.group(1)}"
                        if (rel, m.group(1)) in DIKETAHUI:
                            diketahui.append(f"{pesan}  [{DIKETAHUI[(rel, m.group(1))]}]")
                        else:
                            masalah.append(pesan)

            for m in re.finditer(r"((?:\.\./)*)process/([\w\-/]+\.php)", teks):
                diperiksa += 1
                naik, tail = m.group(1), 'process/' + m.group(2)
                baris = teks[:m.start()].count('\n') + 1
                if tail not in ada:
                    pesan = f"{rel}:{baris}  rujukan ke berkas yang tidak ada: {tail}"
                    if (rel, tail) in DIKETAHUI:
                        diketahui.append(f"{pesan}  [{DIKETAHUI[(rel, tail)]}]")
                    else:
                        masalah.append(pesan)
                elif naik and rel.startswith(('assets/', 'include/')):
                    # dipecahkan browser dari halaman pemuat: periksa terhadap setiap halaman yang menyebut berkas ini
                    # assets/: halaman pemuat = yang memuatnya lewat src="..."; menyebut namanya saja tidak cukup (21-11-2026: berkas JS
                    # assets/js/halaman-owner/produk.php bernama sama dengan halaman produk.php, jadi dashboard.php yang memuat tautan
                    # 'produk.php' salah dianggap memuat skrip itu). include/: cukup disebut (require / include).
                    if rel.startswith('assets/'):
                        pola = re.compile(r"src=[\"'][^\"'>]*" + re.escape(fn) + r"[\"'?]")
                        pemuat = [hp for hp, ht in halaman.items() if pola.search(ht)]
                    else:
                        pemuat = [hp for hp, ht in halaman.items() if fn in ht]
                    for hp in pemuat:
                        tujuan = os.path.normpath(os.path.join(os.path.dirname(hp), naik + tail))
                        if os.path.relpath(tujuan, root).replace(os.sep, '/') != tail:
                            masalah.append(f"{rel}:{baris}  jalur relatif salah ({naik}{tail}) bila dimuat dari {os.path.relpath(hp, root).replace(os.sep, '/')}")
                elif naik and rel.startswith('pages/'):
                    tujuan = os.path.normpath(os.path.join(dp, naik + tail))
                    if os.path.relpath(tujuan, root).replace(os.sep, '/') != tail:
                        masalah.append(f"{rel}:{baris}  jalur relatif salah ({naik}{tail}) dari folder halaman ini")

print(f"jalur diperiksa: {diperiksa}  | masalah: {len(masalah)}  | diketahui (dibiarkan): {len(diketahui)}")
for x in masalah:
    print('  -', x)
for x in diketahui:
    print('  (diketahui)', x)
sys.exit(1 if masalah else 0)
